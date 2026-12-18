<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The nightly ledger check found stock figures that do not add up.
 */
class LedgerCheckFailed extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $problems  the first few problems found, as sentences
     */
    public function __construct(
        public int $problemCount,
        public array $problems,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->error()
            ->subject('Stock ledger check failed')
            ->greeting("Hello {$notifiable->name},")
            ->line("Tonight's check of the stock ledger found {$this->problemCount} ".($this->problemCount === 1 ? 'problem' : 'problems').'. Stock figures on screen may be wrong until it is fixed.');

        foreach ($this->problems as $problem) {
            $message->line("- {$problem}");
        }

        return $message
            ->line('Please pass this email to your system administrator. They can run `php artisan warepro:verify-ledger` on the server for the full list.');
    }
}
