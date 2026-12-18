<?php

use App\Exceptions\CustomerMismatch;
use App\Exceptions\MissingCustomerContext;
use App\Models\Concerns\BelongsToCustomer;
use App\Models\Customer;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A stand-in for any customer-owned table, so isolation is tested before real ones exist.
 */
class IsolationProbe extends Model
{
    use BelongsToCustomer;

    protected $table = 'isolation_probes';

    protected $guarded = [];
}

beforeEach(function () {
    Schema::create('isolation_probes', function (Blueprint $table) {
        $table->id();
        $table->forCustomer();
        $table->string('label');
        $table->timestamps();
    });

    $this->customerA = Customer::factory()->create();
    $this->customerB = Customer::factory()->create();
    $this->context = app(CurrentCustomer::class);
});

it('only returns the current customer\'s rows', function () {
    $this->context->runAs($this->customerA->id, fn () => IsolationProbe::create(['label' => 'A stock']));
    $this->context->runAs($this->customerB->id, fn () => IsolationProbe::create(['label' => 'B stock']));

    $seenByA = $this->context->runAs($this->customerA->id, fn () => IsolationProbe::pluck('label')->all());
    $seenByB = $this->context->runAs($this->customerB->id, fn () => IsolationProbe::pluck('label')->all());

    expect($seenByA)->toBe(['A stock'])
        ->and($seenByB)->toBe(['B stock']);
});

it('cannot find another customer\'s row by id', function () {
    $bRow = $this->context->runAs($this->customerB->id, fn () => IsolationProbe::create(['label' => 'B stock']));

    $found = $this->context->runAs($this->customerA->id, fn () => IsolationProbe::find($bRow->id));

    expect($found)->toBeNull();
});

it('stamps new rows with the current customer', function () {
    $row = $this->context->runAs($this->customerA->id, fn () => IsolationProbe::create(['label' => 'A stock']));

    expect($row->customer_id)->toBe($this->customerA->id);
});

it('refuses to save a row under a different customer', function () {
    $this->context->runAs(
        $this->customerA->id,
        fn () => IsolationProbe::create(['label' => 'sneaky', 'customer_id' => $this->customerB->id]),
    );
})->throws(CustomerMismatch::class);

it('refuses to read customer data with no customer context', function () {
    IsolationProbe::count();
})->throws(MissingCustomerContext::class);

it('refuses to write customer data with no customer context', function () {
    IsolationProbe::create(['label' => 'orphan']);
})->throws(MissingCustomerContext::class);

it('restores the previous context after runAs', function () {
    $this->context->set($this->customerA->id);

    $this->context->runAs($this->customerB->id, fn () => null);

    expect($this->context->id())->toBe($this->customerA->id);
});
