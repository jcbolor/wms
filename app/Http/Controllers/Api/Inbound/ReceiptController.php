<?php

namespace App\Http\Controllers\Api\Inbound;

use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReceiptResource;
use App\Models\Customer;
use App\Models\DocumentSequence;
use App\Models\Receipt;
use App\Models\Sku;
use App\Models\SkuUnit;
use App\Models\Supplier;
use App\Rules\StatusList;
use App\Support\Receiving\ReceivingService;
use App\Support\Search\WordSearch;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReceiptController extends Controller
{
    public function __construct(private ReceivingService $receiving) {}

    public function index(Request $request, WordSearch $wordSearch): AnonymousResourceCollection
    {
        $this->authorizeViewing();

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:200', new StatusList(ReceiptStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $receipts = Receipt::query()
            ->with('warehouse')
            ->withCount('lines')
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->whereIn('status', StatusList::values($status)))
            ->when($filters['search'] ?? null, function ($query, string $search) use ($wordSearch) {
                // One lookup per field, as the top bar's search does, so each can use its index.
                $term = $wordSearch->startingWith($search);
                $query->whereIn('id', Receipt::query()->select('id')->whereLike('receipt_no', $term)
                    ->union(Receipt::query()->select('id')->whereLike('reference', $term))
                    ->union(Receipt::query()->select('id')->whereLike('supplier_name', $term))
                    ->union($wordSearch->whereWordsStart(Receipt::query()->select('id'), ['reference', 'supplier_name'], $wordSearch->words($search))));
            })
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25)
            ->withQueryString();

        return ReceiptResource::collection($receipts);
    }

    public function show(Receipt $receipt): ReceiptResource
    {
        $this->authorizeViewing();

        return new ReceiptResource($this->loaded($receipt));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        if (! $request->boolean('confirm_duplicate')) {
            $this->refuseLikelyDuplicate($data);
        }

        $receipt = DB::transaction(function () use ($data): Receipt {
            $receipt = Receipt::create([
                ...collect($data)->except('lines')->all(),
                'receipt_no' => DocumentSequence::next('receipt'),
                'status' => ReceiptStatus::Draft,
            ]);
            $receipt->lines()->createMany($this->lines($data['lines']));

            return $receipt;
        });

        return (new ReceiptResource($this->loaded($receipt)))->response()->setStatusCode(201);
    }

    /**
     * @throws ValidationException
     */
    public function update(Request $request, Receipt $receipt): ReceiptResource
    {
        if ($receipt->status !== ReceiptStatus::Draft) {
            throw ValidationException::withMessages(['receipt' => 'Only a receipt that has not been counted yet can be edited.']);
        }

        $data = $this->validated($request);

        DB::transaction(function () use ($receipt, $data): void {
            $receipt->update(collect($data)->except(['lines', 'warehouse_id'])->all());
            $receipt->lines()->delete();
            $receipt->lines()->createMany($this->lines($data['lines']));
        });

        return new ReceiptResource($this->loaded($receipt));
    }

    public function count(Request $request, Receipt $receipt): ReceiptResource
    {
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.received_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'lines.*.rejected_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'lines.*.reject_reason' => ['nullable', 'string', 'max:255', 'required_with:lines.*.rejected_quantity'],
        ]);

        return new ReceiptResource($this->loaded($this->receiving->recordCount($receipt->load('lines'), $request->user(), $data['lines'])));
    }

    public function check(Request $request, Receipt $receipt): ReceiptResource
    {
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.checked_quantity' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'lines.*.rejected_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,4'],
            'lines.*.reject_reason' => ['nullable', 'string', 'max:255'],
        ]);

        return new ReceiptResource($this->loaded($this->receiving->recordCheck($receipt->load('lines'), $request->user(), $data['lines'])));
    }

    /**
     * @throws ValidationException
     */
    public function cancel(Receipt $receipt): Response
    {
        if (! in_array($receipt->status, [ReceiptStatus::Draft, ReceiptStatus::Counted], true)) {
            throw ValidationException::withMessages(['receipt' => 'A receipt waiting for approval or already posted cannot be cancelled.']);
        }

        $receipt->update(['status' => ReceiptStatus::Cancelled]);

        return response()->noContent();
    }

    private function authorizeViewing(): void
    {
        abort_unless(Gate::any([Permission::ReceivingPerform->value, Permission::ReceivingCheck->value, Permission::StockView->value]), Response::HTTP_FORBIDDEN);
    }

    private function loaded(Receipt $receipt): Receipt
    {
        return $receipt->load(['warehouse', 'receiver', 'checker', 'lines.sku.product', 'lines.unit', 'approvalRequest.decisions.user', 'approvalRequest.requester']);
    }

    /**
     * The same delivery entered twice would be counted into stock twice. One purchase order can
     * arrive in several deliveries, so this only asks: the person confirms with `confirm_duplicate`.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function refuseLikelyDuplicate(array $data): void
    {
        $days = (int) Customer::query()->findOrFail(app(CurrentCustomer::class)->id())->setting('duplicate_reference_days');
        $reference = trim((string) ($data['reference'] ?? ''));

        if ($days === 0 || $reference === '') {
            return;
        }

        $earlier = Receipt::query()
            ->where('reference', $reference)
            ->when(isset($data['supplier_id']), fn ($query) => $query->where('supplier_id', $data['supplier_id']), fn ($query) => $query->whereNull('supplier_id'))
            ->where('status', '!=', ReceiptStatus::Cancelled)
            ->where('created_at', '>=', now()->subDays($days))
            ->latest('id')
            ->limit(3)
            ->get();

        if ($earlier->isEmpty()) {
            return;
        }

        $from = isset($data['supplier_name']) ? " from {$data['supplier_name']}" : '';
        $list = $earlier->map(fn (Receipt $receipt) => "{$receipt->receipt_no} ({$receipt->status->label()}, {$receipt->created_at->diffForHumans()})")->join(', ');

        throw ValidationException::withMessages([
            'duplicate_reference' => "Reference {$reference}{$from} is already on {$list}. If this is the same delivery, it would be counted into stock twice.",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $customerId = app(CurrentCustomer::class)->id();
        $canCost = $request->user()->can(Permission::CostsView->value);

        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('customer_id', $customerId)],
            'reference' => ['nullable', 'string', 'max:100'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('customer_id', $customerId)->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.sku_id' => ['required', 'integer', Rule::exists('skus', 'id')->where('customer_id', $customerId)],
            'lines.*.uom_id' => ['required', 'integer'],
            'lines.*.expected_quantity' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'lines.*.lot_no' => ['nullable', 'string', 'max:60'],
            'lines.*.expiry_date' => ['nullable', 'date'],
            'lines.*.unit_cost' => $canCost ? ['nullable', 'numeric', 'min:0', 'decimal:0,4'] : ['prohibited'],
        ], [
            'lines.required' => 'Add at least one line.',
            'lines.*.unit_cost.prohibited' => 'You do not have permission to enter costs.',
        ]);

        $skus = Sku::query()->whereIn('id', collect($data['lines'])->pluck('sku_id'))->get()->keyBy('id');
        $errors = [];
        foreach ($data['lines'] as $index => $line) {
            $sku = $skus[$line['sku_id']];
            if (! SkuUnit::query()->where('sku_id', $sku->id)->where('uom_id', $line['uom_id'])->exists()) {
                $errors["lines.{$index}.uom_id"] = "{$sku->code} has no such pack level.";
            }
            if ($sku->track_lot && blank($line['lot_no'] ?? null)) {
                $errors["lines.{$index}.lot_no"] = "{$sku->code} is tracked by lot: enter the lot number.";
            }
            if ($sku->track_expiry && blank($line['expiry_date'] ?? null)) {
                $errors["lines.{$index}.expiry_date"] = "{$sku->code} is tracked by expiry: enter the expiry date.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // The receipt keeps the supplier's name as it was when the goods arrived.
        $data['supplier_name'] = isset($data['supplier_id']) ? Supplier::query()->findOrFail($data['supplier_id'])->name : null;

        return $data;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function lines(array $lines): array
    {
        return array_map(fn (array $line) => [
            ...$line,
            'factor' => SkuUnit::query()->where('sku_id', $line['sku_id'])->where('uom_id', $line['uom_id'])->value('factor'),
        ], $lines);
    }
}
