<?php

namespace App\Http\Controllers\Api\Settings;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\DocumentSequence;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The current customer's operating settings and document number prefixes.
 */
class SettingsController extends Controller
{
    public function __construct(private CurrentCustomer $currentCustomer) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->customer())]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'allocation_strategy' => ['required', Rule::in(['fifo', 'fefo'])],
            'over_receipt_tolerance_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'require_receiving_check' => ['required', 'boolean'],
            'require_pack_verification' => ['required', 'boolean'],
            'create_backorders' => ['required', 'boolean'],
            'duplicate_reference_days' => ['required', 'integer', 'min:0', 'max:365'],
            'email_notifications' => ['required', 'boolean'],
            'notification_history_days' => ['required', 'integer', 'min:7', 'max:3650'],
            'document_prefixes' => ['array'],
            'document_prefixes.*' => ['required', 'string', 'max:10', 'alpha_dash'],
        ]);

        $customer = $this->customer();

        DB::transaction(function () use ($customer, $data): void {
            $before = $customer->settings ?? [];
            $customer->update(['settings' => collect($data)->except('document_prefixes')->all()]);

            foreach ($data['document_prefixes'] ?? [] as $type => $prefix) {
                if (array_key_exists($type, config('warepro.document_prefixes'))) {
                    DocumentSequence::query()->updateOrCreate(['type' => $type], ['prefix' => strtoupper($prefix)]);
                }
            }

            app(AuditLogger::class)->record('settings.updated', $customer->id, $customer, $before, $customer->settings);
        });

        return response()->json(['data' => $this->payload($customer->fresh())]);
    }

    private function customer(): Customer
    {
        return Customer::query()->findOrFail($this->currentCustomer->id());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Customer $customer): array
    {
        $saved = DocumentSequence::query()->pluck('prefix', 'type');

        return [
            ...collect(config('warepro.settings'))->keys()->mapWithKeys(fn (string $key) => [$key => $customer->setting($key)])->all(),
            'document_prefixes' => collect(config('warepro.document_prefixes'))->map(fn (string $default, string $type) => $saved[$type] ?? $default)->all(),
        ];
    }
}
