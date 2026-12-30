<?php

use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Exceptions\StockException;
use App\Listeners\FillBackorders;
use App\Listeners\SendStockAlerts;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockTransaction;
use App\Notifications\LedgerCheckFailed;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\StockPoster;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->user = userWithPermissions([]);
    ['warehouse' => $this->warehouse, 'bin' => $this->bin, 'sku' => $this->sku] = stockSetup($this->user->customer);
    $this->other = asCustomer($this->user->customer, fn () => Location::factory()->for($this->warehouse)->create(['code' => 'B-01-01']));
    $this->poster = app(StockPoster::class);
    $this->actingAs($this->user);
});

function balanceOf(Location $location, int $skuId, StockStatus $status = StockStatus::Available): string
{
    return (string) (StockBalance::query()->where('location_id', $location->id)->where('sku_id', $skuId)->where('stock_status', $status)->value('quantity') ?? '0.0000');
}

function moveLines(Location $from, Location $to, int $skuId, string $quantity): array
{
    $line = new LedgerLine($to, $skuId, $quantity);

    return [$line, $line->opposite($from)];
}

it('moves stock between bins and keeps balances equal to the ledger', function () {
    stockUp($this->user, $this->bin, $this->sku, '10');

    asCustomer($this->user->customer, fn () => $this->poster->post(StockTransactionType::Transfer, $this->warehouse, moveLines($this->bin, $this->other, $this->sku->id, '4'), 'move-1'));

    asCustomer($this->user->customer, function () {
        expect(balanceOf($this->bin, $this->sku->id))->toBe('6.0000')
            ->and(balanceOf($this->other, $this->sku->id))->toBe('4.0000');
    });

    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('refuses to take more than a bin holds', function () {
    stockUp($this->user, $this->bin, $this->sku, '3');

    asCustomer($this->user->customer, fn () => $this->poster->post(StockTransactionType::Transfer, $this->warehouse, moveLines($this->bin, $this->other, $this->sku->id, '5'), 'too-much'));
})->throws(StockException::class, 'Not enough available stock');

it('refuses lines that do not add up to zero', function () {
    asCustomer($this->user->customer, fn () => $this->poster->post(StockTransactionType::Adjustment, $this->warehouse, [new LedgerLine($this->bin, $this->sku->id, '5')], 'unbalanced'));
})->throws(StockException::class, 'must add up to zero');

it('lets virtual locations go negative, since they stand for the outside world', function () {
    stockUp($this->user, $this->bin, $this->sku, '7');

    $adjustment = asCustomer($this->user->customer, fn () => $this->warehouse->locationOfKind(LocationKind::Adjustment));

    expect(asCustomer($this->user->customer, fn () => balanceOf($adjustment, $this->sku->id)))->toBe('-7.0000');
});

it('posts a retried confirmation only once', function () {
    stockUp($this->user, $this->bin, $this->sku, '10');

    $first = asCustomer($this->user->customer, fn () => $this->poster->post(StockTransactionType::Transfer, $this->warehouse, moveLines($this->bin, $this->other, $this->sku->id, '2'), 'scan-123'));
    $retry = asCustomer($this->user->customer, fn () => $this->poster->post(StockTransactionType::Transfer, $this->warehouse, moveLines($this->bin, $this->other, $this->sku->id, '2'), 'scan-123'));

    expect($retry->id)->toBe($first->id)
        ->and(asCustomer($this->user->customer, fn () => balanceOf($this->bin, $this->sku->id)))->toBe('8.0000');
});

it('reverses a transaction exactly once', function () {
    stockUp($this->user, $this->bin, $this->sku, '10');
    $move = asCustomer($this->user->customer, fn () => $this->poster->post(StockTransactionType::Transfer, $this->warehouse, moveLines($this->bin, $this->other, $this->sku->id, '4'), 'move-2'));

    asCustomer($this->user->customer, fn () => $this->poster->reverse($move, 'undo-1'));

    asCustomer($this->user->customer, function () use ($move) {
        expect(balanceOf($this->bin, $this->sku->id))->toBe('10.0000')
            ->and(fn () => $this->poster->reverse($move, 'undo-2'))->toThrow(StockException::class, 'already been reversed');
    });
});

it('requires a lot for lot-tracked SKUs', function () {
    asCustomer($this->user->customer, fn () => $this->sku->update(['track_lot' => true]));

    stockUp($this->user, $this->bin, $this->sku, '5');
})->throws(StockException::class, 'tracked by lot');

it('never lets a posted transaction be edited', function () {
    stockUp($this->user, $this->bin, $this->sku, '5');

    asCustomer($this->user->customer, fn () => StockTransaction::query()->firstOrFail()->update(['note' => 'changed']));
})->throws(LogicException::class);

it('reports a balance that drifted from the ledger, and rebuilds it', function () {
    stockUp($this->user, $this->bin, $this->sku, '5');
    StockBalance::withoutGlobalScopes()->where('location_id', $this->bin->id)->update(['quantity' => 99]);

    $this->artisan('warepro:verify-ledger')->assertFailed();
    $this->artisan('warepro:rebuild-balances')->assertSuccessful();
    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('emails the affected company\'s settings managers when the scheduled check fails', function () {
    Notification::fake();
    $admin = userWithPermissions([Permission::SettingsManage], $this->user->customer);
    $otherAdmin = userWithPermissions([Permission::SettingsManage]);
    stockUp($this->user, $this->bin, $this->sku, '5');
    StockBalance::withoutGlobalScopes()->where('location_id', $this->bin->id)->update(['quantity' => 99]);

    $this->artisan('warepro:verify-ledger')->assertFailed();
    Notification::assertNothingSent();

    $this->artisan('warepro:verify-ledger --notify')->assertFailed();
    Notification::assertSentTo($admin, LedgerCheckFailed::class, fn ($mail) => $mail->problemCount === 1);
    Notification::assertNotSentTo([$otherAdmin, $this->user], LedgerCheckFailed::class);
});

it('queues backorder filling and stock alerts instead of running them during the posting', function () {
    Queue::fake([CallQueuedListener::class]);

    $line = new LedgerLine($this->bin, $this->sku->id, '5', StockStatus::Available);
    asCustomer($this->user->customer, fn () => $this->poster->post(
        StockTransactionType::OpeningBalance,
        $this->warehouse,
        [$line, $line->opposite($this->warehouse->locationOfKind(LocationKind::Adjustment))],
        'queued-listeners',
    ));

    Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === FillBackorders::class);
    Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job) => $job->class === SendStockAlerts::class);
});
