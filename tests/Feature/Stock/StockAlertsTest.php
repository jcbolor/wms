<?php

use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\StockTransactionType;
use App\Models\Location;
use App\Models\Sku;
use App\Notifications\WorkAlert;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\StockPoster;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->staff = userWithPermissions([]);
    $this->customer = $this->staff->customer;
    $this->manager = userWithPermissions([Permission::AlertsStock, Permission::AlertsMovements], $this->customer);
    $this->watcher = userWithPermissions([Permission::AlertsMovements], $this->customer);
    $this->bystander = userWithPermissions([Permission::StockView], $this->customer);
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->customer);
    $this->other = asCustomer($this->customer, fn () => Location::factory()->for($this->warehouse)->create(['code' => 'B-01-01']));
    stockUp($this->staff, $this->bin, $this->sku, '12');
    Notification::fake();
    $this->actingAs($this->staff);
});

/** Post as the staff member: a move between bins, or a correction against the adjustments location. */
function postAs(StockTransactionType $type, Location $to, string $quantity, ?Location $from = null): void
{
    asCustomer(test()->customer, function () use ($type, $to, $quantity, $from) {
        $line = new LedgerLine($to, test()->sku->id, $quantity);
        app(StockPoster::class)->post($type, test()->warehouse, [$line, $line->opposite($from ?? test()->warehouse->locationOfKind(LocationKind::Adjustment))], (string) Str::uuid(), null, 'Damaged');
    });
}

/** @return list<string> titles of the alerts a user received */
function alertTitles($user): array
{
    return Notification::sent($user, WorkAlert::class)->pluck('title')->all();
}

it('tells movement watchers about every movement, but never the person who made it', function () {
    postAs(StockTransactionType::Transfer, $this->other, '5', $this->bin);

    Notification::assertSentTo($this->watcher, WorkAlert::class, fn (WorkAlert $alert) => $alert->title === 'Bin transfer'
        && $alert->body === "5 × {$this->sku->code}: A-01-01 → B-01-01");
    Notification::assertNotSentTo([$this->staff, $this->bystander], WorkAlert::class);
    expect(alertTitles($this->manager))->not->toContain('Stock corrected');
});

it('tells stock-alert holders when stock is corrected', function () {
    postAs(StockTransactionType::Adjustment, $this->bin, '-2');

    Notification::assertSentTo($this->manager, WorkAlert::class, fn (WorkAlert $alert) => $alert->title === 'Stock corrected'
        && str_contains($alert->body, "2 × {$this->sku->code}: A-01-01 → ADJUSTMENT") && str_contains($alert->body, '(Damaged)'));
    expect(alertTitles($this->watcher))->not->toContain('Stock corrected');
});

it('tells stock-alert holders once when a SKU drops below its minimum', function () {
    asCustomer($this->customer, fn () => Sku::query()->whereKey($this->sku->id)->update(['min_quantity' => 10]));

    postAs(StockTransactionType::Adjustment, $this->bin, '-2');   // 12 → 10: not below
    postAs(StockTransactionType::Transfer, $this->other, '5', $this->bin); // moves within the warehouse
    postAs(StockTransactionType::Adjustment, $this->bin, '-3');   // 10 → 7: crosses below
    postAs(StockTransactionType::Adjustment, $this->bin, '-1');   // 7 → 6: already below

    $low = Notification::sent($this->manager, WorkAlert::class)->filter(fn (WorkAlert $alert) => str_starts_with($alert->title, 'Low stock'));
    expect($low)->toHaveCount(1)
        ->and($low->first()->body)->toStartWith('7 left in')
        ->and($low->first()->body)->toContain('(minimum 10)');
    expect(alertTitles($this->watcher))->not->toContain("Low stock: {$this->sku->code}");
});

it('sends a summary of yesterday each morning, and nothing after a quiet day', function () {
    postAs(StockTransactionType::Adjustment, $this->bin, '-2');
    $this->travel(1)->days();

    $this->artisan('warepro:daily-stock-summary')->assertSuccessful();

    Notification::assertSentTo($this->manager, WorkAlert::class, fn (WorkAlert $alert) => $alert->title === 'Yesterday in the warehouse'
        && str_contains($alert->body, '1 correction (-2 units)'));
    expect(alertTitles($this->watcher))->not->toContain('Yesterday in the warehouse');

    $this->travel(1)->days();
    $this->artisan('warepro:daily-stock-summary')->assertSuccessful();
    expect(collect(alertTitles($this->manager))->filter(fn ($title) => $title === 'Yesterday in the warehouse'))->toHaveCount(1);
});
