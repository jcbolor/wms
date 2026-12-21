<?php

namespace App\Notifications;

use App\Notifications\Concerns\ReachesPeople;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Tells the requester their stock is on the way, so the store can expect it and confirm receipt.
 */
class StockRequestDispatched extends Notification implements ShouldQueue
{
    use Queueable, ReachesPeople;

    public function __construct(
        public int $stockRequestId,
        public string $requestNo,
        public string $storeName,
        public string $dispatchNo,
        public string $driverName,
        public string $vehiclePlate,
        public int $packageCount,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable);
    }

    protected function message(): array
    {
        $packages = $this->packageCount === 1 ? '1 package' : "{$this->packageCount} packages";

        return [
            'title' => "{$this->requestNo} is on the way",
            'body' => "{$this->storeName} · {$this->dispatchNo}, {$packages} · driver {$this->driverName}, {$this->vehiclePlate}",
            'path' => "/outbound/requests/{$this->stockRequestId}",
            'tag' => "dispatched-{$this->stockRequestId}",
        ];
    }
}
