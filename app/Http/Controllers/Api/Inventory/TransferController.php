<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Enums\ApprovalStatus;
use App\Enums\LocationKind;
use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\StockStatus;
use App\Enums\StockTransactionType;
use App\Http\Controllers\Controller;
use App\Http\Resources\TransferRequestResource;
use App\Models\DocumentSequence;
use App\Models\Location;
use App\Models\TransferRequest;
use App\Rules\StatusList;
use App\Support\Approvals\ApprovalWorkflow;
use App\Support\Stock\AvailableStock;
use App\Support\Stock\LedgerLine;
use App\Support\Stock\Qty;
use App\Support\Stock\StockPoster;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransferController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless(Gate::any([Permission::TransfersRequest->value, Permission::TransfersPerform->value, Permission::StockView->value]), Response::HTTP_FORBIDDEN);

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:200', new StatusList(RequestStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        return TransferRequestResource::collection(
            TransferRequest::query()
                ->with(['fromLocation', 'toLocation', 'sku.product', 'lot', 'requester', 'performer'])
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->whereIn('status', StatusList::values($status)))
                ->orderByDesc('id')
                ->paginate($filters['per_page'] ?? 25)
                ->withQueryString(),
        );
    }

    /**
     * Request a move. It is checked against what the source bin can spare, then sent for approval.
     *
     * @throws ValidationException
     */
    public function store(Request $request, ApprovalWorkflow $workflow, AvailableStock $available): JsonResponse
    {
        $customerId = app(CurrentCustomer::class)->id();
        $data = $request->validate([
            'from_location_id' => ['required', 'integer', Rule::exists('locations', 'id')->where('customer_id', $customerId)],
            'to_location_id' => ['required', 'integer', 'different:from_location_id', Rule::exists('locations', 'id')->where('customer_id', $customerId)],
            'sku_id' => ['required', 'integer', Rule::exists('skus', 'id')->where('customer_id', $customerId)],
            'lot_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['to_location_id.different' => 'Choose a different bin to move to.']);

        $from = Location::query()->findOrFail($data['from_location_id']);
        $to = Location::query()->findOrFail($data['to_location_id']);
        if ($from->kind !== LocationKind::Bin || $to->kind !== LocationKind::Bin || $from->warehouse_id !== $to->warehouse_id || ! $to->is_active) {
            throw ValidationException::withMessages(['to_location_id' => 'Transfers move stock between active bins of the same warehouse.']);
        }

        $spare = $available->atLocation($from->id, $data['sku_id'], $data['lot_id'] ?? null);
        if (bccomp(Qty::of($data['quantity']), $spare, 4) > 0) {
            throw ValidationException::withMessages(['quantity' => "Only {$this->format($spare)} can be moved from {$from->code}."]);
        }

        $transfer = DB::transaction(function () use ($data, $from, $request, $workflow): TransferRequest {
            $transfer = TransferRequest::create([
                ...$data,
                'warehouse_id' => $from->warehouse_id,
                'transfer_no' => DocumentSequence::next('transfer'),
                'status' => RequestStatus::PendingApproval,
                'requested_by' => $request->user()->id,
            ]);
            $workflow->submit($transfer, $request->user());

            return $transfer;
        });

        return (new TransferRequestResource($this->loaded($transfer)))->response()->setStatusCode(201);
    }

    /**
     * Carry out an approved transfer. Both bins must be scanned and match the request.
     *
     * @throws ValidationException
     */
    public function perform(Request $request, TransferRequest $transfer, StockPoster $poster): TransferRequestResource
    {
        $data = $request->validate([
            'scanned_from_location_id' => ['required', 'integer'],
            'scanned_to_location_id' => ['required', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        if ($transfer->status !== RequestStatus::Approved) {
            throw ValidationException::withMessages(['transfer' => "This transfer is {$transfer->status->label()}."]);
        }
        if ($data['scanned_from_location_id'] !== $transfer->from_location_id || $data['scanned_to_location_id'] !== $transfer->to_location_id) {
            throw ValidationException::withMessages(['transfer' => 'The scanned bins do not match this transfer.']);
        }

        DB::transaction(function () use ($transfer, $poster, $data, $request): void {
            $transfer->loadMissing(['fromLocation', 'toLocation', 'warehouse']);
            $in = new LedgerLine($transfer->toLocation, $transfer->sku_id, Qty::of($transfer->quantity), StockStatus::Available, $transfer->lot_id);
            $poster->post(StockTransactionType::Transfer, $transfer->warehouse, [$in, $in->opposite($transfer->fromLocation)], $data['idempotency_key'], $transfer);
            $transfer->forceFill(['status' => RequestStatus::Completed, 'performed_by' => $request->user()->id, 'performed_at' => now()])->save();
        });

        return new TransferRequestResource($this->loaded($transfer));
    }

    /**
     * @throws ValidationException
     */
    public function cancel(Request $request, TransferRequest $transfer): Response
    {
        if (! in_array($transfer->status, [RequestStatus::PendingApproval, RequestStatus::Approved], true)) {
            throw ValidationException::withMessages(['transfer' => 'Only an open transfer can be cancelled.']);
        }

        $transfer->update(['status' => RequestStatus::Cancelled]);
        $transfer->approvalRequest?->update(['status' => ApprovalStatus::Cancelled]);

        return response()->noContent();
    }

    private function loaded(TransferRequest $transfer): TransferRequest
    {
        return $transfer->fresh(['fromLocation', 'toLocation', 'sku.product', 'lot', 'requester', 'performer', 'approvalRequest.decisions.user', 'approvalRequest.requester']);
    }

    private function format(string $quantity): string
    {
        return Qty::format($quantity);
    }
}
