<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the requester their stock is on the way, so the store can expect it and confirm receipt.
 */
class StockRequestDispatched extends Notification implements ShouldQueue
{
    use Queueable;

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
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $packages = $this->packageCount === 1 ? '1 package' : "{$this->packageCount} packages";

        return (new MailMessage)
            ->subject("{$this->requestNo} is on the way to {$this->storeName}")
            ->greeting("Hello {$notifiable->name},")
            ->line("Stock request {$this->requestNo} left the warehouse under {$this->dispatchNo}: {$packages}.")
            ->line("Driver {$this->driverName}, vehicle {$this->vehiclePlate}.")
            ->line('When it arrives, count each package and confirm what was received.')
            ->action('Open the request', url("/outbound/requests/{$this->stockRequestId}"));
    }
}
