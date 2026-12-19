<?php

use App\Enums\ApprovalAction;
use App\Models\ApprovalRule;
use App\Models\Customer;
use App\Models\DocumentSequence;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockTransaction;
use App\Models\User;
use App\Support\Approvals\SaveApprovalRule;
use Database\Seeders\DatabaseSeeder;

/** The team accounts as `db:seed --force` creates them on the server, with starter approval rules. */
beforeEach(function () {
    $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();
    $this->company = Customer::query()->where('code', config('warepro.seed.company_code'))->sole();

    asCustomer($this->company, function () {
        $manager = Role::query()->where('code', 'warehouse_manager')->sole();
        foreach (ApprovalAction::cases() as $action) {
            app(SaveApprovalRule::class)->handle(new ApprovalRule, ['action' => $action->value, 'name' => $action->label(), 'steps' => [['role_id' => $manager->id]]]);
        }
    });
});

/** @return list<string> */
function waitingFor(string $email): array
{
    $user = User::query()->where('email', $email)->sole();

    return collect(test()->actingAs($user)->getJson('/api/notifications')->assertOk()->json('data.items'))->pluck('key')->sort()->values()->all();
}

it('fills the company with demo activity and leaves work waiting for every role', function () {
    $this->artisan('warepro:demo-data', ['--force' => true])->assertSuccessful();

    expect(waitingFor('manager@warepro.com'))->toContain('approvals')
        ->and(waitingFor('leader@warepro.com'))->toContain('to_check', 'to_verify', 'counts')
        ->and(waitingFor('staff@warepro.com'))->toContain('to_count', 'dock', 'to_pick')
        ->and(waitingFor('requestor@warepro.com'))->toContain('to_confirm');
    expect($this->company->fresh()->setting('email_notifications'))->toBeTrue();
    $this->artisan('warepro:verify-ledger')->assertSuccessful();
});

it('refuses to load demo data twice', function () {
    $this->artisan('warepro:demo-data', ['--force' => true])->assertSuccessful();

    $this->artisan('warepro:demo-data', ['--force' => true])
        ->expectsOutputToContain('Run `php artisan warepro:reset-data` first')
        ->assertFailed();
});

it('resets the company to a clean slate, keeping accounts and approval rules', function () {
    $this->artisan('warepro:demo-data', ['--force' => true])->assertSuccessful();

    $this->artisan('warepro:reset-data')
        ->expectsQuestion('Type the company code ('.$this->company->code.') to continue', $this->company->code)
        ->assertSuccessful();

    asCustomer($this->company, function () {
        expect(StockTransaction::query()->count())->toBe(0)
            ->and(Product::query()->count())->toBe(0)
            ->and(ApprovalRule::query()->count())->toBe(count(ApprovalAction::cases()))
            ->and(DocumentSequence::next('stock_request'))->toBe(config('warepro.document_prefixes.stock_request').'-000001');
    });
    expect(User::query()->where('customer_id', $this->company->id)->count())->toBe(5);
    $this->artisan('warepro:demo-data', ['--force' => true])->assertSuccessful();
});

it('deletes nothing unless the company code is typed', function () {
    $this->artisan('warepro:demo-data', ['--force' => true])->assertSuccessful();

    $this->artisan('warepro:reset-data')
        ->expectsQuestion('Type the company code ('.$this->company->code.') to continue', 'yes')
        ->assertFailed();

    expect(asCustomer($this->company, fn () => StockTransaction::query()->count()))->toBeGreaterThan(0);
});
