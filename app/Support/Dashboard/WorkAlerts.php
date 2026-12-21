<?php

namespace App\Support\Dashboard;

use App\Enums\CycleCountStatus;
use App\Enums\PackageStatus;
use App\Enums\Permission;
use App\Enums\ReceiptStatus;
use App\Enums\RequestStatus;
use App\Enums\ReturnStatus;
use App\Enums\StockRequestStatus;
use App\Models\CycleCount;
use App\Models\Package;
use App\Models\Receipt;
use App\Models\StockRequest;
use App\Models\StockReturn;
use App\Models\TransferRequest;
use App\Models\User;
use App\Notifications\WorkAlert;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Tells the people who do new floor work (pushed, and kept on their Notifications page) the moment a document reaches the status
 * that puts it in their work queue (see WorkQueue, which lists the same work in the bell).
 * The person who did the step is never alerted, nor anyone the work queue would leave out.
 */
class WorkAlerts
{
    /**
     * @return list<class-string<Model>>
     */
    public static function watchedModels(): array
    {
        return [Receipt::class, TransferRequest::class, StockRequest::class, Package::class, CycleCount::class, StockReturn::class];
    }

    public function saved(Model $model): void
    {
        if (! $model->wasRecentlyCreated && ! $model->wasChanged('status')) {
            return;
        }

        $alert = $this->alertFor($model);
        if ($alert === null) {
            return;
        }

        [$permission, $title, $body, $path, $notMine] = $alert;

        $recipients = User::query()
            ->where('customer_id', $model->customer_id)
            ->where('is_active', true)
            ->whereHas('roles.permissions', fn ($query) => $query->where('key', $permission->value))
            ->whereKeyNot(array_values(array_filter([Auth::id(), $notMine ? $model->{$notMine} : null])))
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new WorkAlert($title, $body, $path, Str::snake(class_basename($model)).'-'.$model->getKey()));
        }
    }

    /**
     * @return array{Permission, string, string, string, string|null}|null permission, title, body, page, column naming who did the first step
     */
    private function alertFor(Model $model): ?array
    {
        $status = $model->status instanceof BackedEnum ? $model->status : null;

        return match (true) {
            $model instanceof Receipt && $status === ReceiptStatus::Draft => [Permission::ReceivingPerform, 'Delivery to count', $this->receiptBody($model), "/inbound/receipts/{$model->id}", null],
            $model instanceof Receipt && $status === ReceiptStatus::Counted => [Permission::ReceivingCheck, 'Delivery to recount', $this->receiptBody($model), "/inbound/receipts/{$model->id}", 'received_by'],
            $model instanceof Receipt && $status === ReceiptStatus::Completed => [Permission::PutawayPerform, 'Stock on the dock to put away', $this->receiptBody($model), '/inbound/putaway', null],
            $model instanceof TransferRequest && $status === RequestStatus::Approved => [Permission::TransfersPerform, 'Transfer to carry out', $model->approvalSummary(), '/inventory/transfers', null],
            $model instanceof StockRequest && $status === StockRequestStatus::Allocated => [Permission::PickingPerform, 'Request to pick', $this->requestBody($model), "/outbound/requests/{$model->id}", null],
            $model instanceof StockRequest && $status === StockRequestStatus::Picked => [Permission::PackingPerform, 'Request to pack', $this->requestBody($model), "/outbound/requests/{$model->id}", null],
            $model instanceof StockRequest && $status === StockRequestStatus::Packed => [Permission::DispatchPerform, 'Ready to dispatch', $this->requestBody($model), "/outbound/requests/{$model->id}", null],
            $model instanceof Package && $status === PackageStatus::Sealed => [Permission::PackingVerify, 'Box to verify', "{$model->package_no} · ".$model->stockRequest()->value('request_no'), "/outbound/requests/{$model->stock_request_id}", 'packed_by'],
            $model instanceof CycleCount && $status === CycleCountStatus::Open => [Permission::CountsPerform, 'Count to do', $model->count_no, "/inventory/counts/{$model->id}", null],
            $model instanceof CycleCount && $status === CycleCountStatus::Recount => [Permission::CountsPerform, 'Recount to do', $model->count_no, "/inventory/counts/{$model->id}", 'counted_by'],
            $model instanceof StockReturn && $status === ReturnStatus::AwaitingDisposition => [Permission::ReturnsReceive, 'Return to decide', $model->return_no, '/returns', null],
            default => null,
        };
    }

    private function receiptBody(Receipt $receipt): string
    {
        return $receipt->receipt_no.($receipt->supplier_name ? " · {$receipt->supplier_name}" : '');
    }

    private function requestBody(StockRequest $request): string
    {
        return $request->request_no.' · '.$request->store()->value('name');
    }
}
