<?php

namespace App\Notifications;

use App\Notifications\Concerns\ReachesPeople;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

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
        public bool $email = true,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable, $this->email);
    }

    public function toWebPush(object $notifiable, mixed $notification): WebPushMessage
    {
        return $this->push(
            "{$this->requestNo} is on the way",
            "{$this->storeName} · {$this->dispatchNo} · driver {$this->driverName}, {$this->vehiclePlate}",
            "/outbound/requests/{$this->stockRequestId}",
            "dispatched-{$this->stockRequestId}",
        );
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
