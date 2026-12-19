<?php

namespace App\Notifications;

use App\Notifications\Concerns\ReachesPeople;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * An approval step is waiting for the recipient, or has run past its time limit and is now
 * the recipient's to decide as the escalation role.
 *
 * It carries plain values rather than models, so the queued email does not depend on the
 * customer context the request was made in.
 */
class ApprovalWaiting extends Notification implements ShouldQueue
{
    use Queueable, ReachesPeople;

    public function __construct(
        public string $actionLabel,
        public string $summary,
        public string $requesterName,
        public string $stepLabel,
        public bool $overdue = false,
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
            ($this->overdue ? 'Overdue: ' : 'Approval needed: ').Str::lcfirst($this->actionLabel),
            "{$this->summary} · from {$this->requesterName}",
            '/approvals',
            'approvals',
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(($this->overdue ? 'Overdue approval: ' : 'Approval needed: ').$this->actionLabel)
            ->greeting("Hello {$notifiable->name},");

        $message = $this->overdue
            ? $message->line("This {$this->stepLabel} has waited longer than its time limit, so you can now decide it.")
            : $message->line('This '.Str::lcfirst($this->actionLabel)." is waiting for your approval ({$this->stepLabel}).");

        return $message
            ->line("**{$this->summary}**")
            ->line("Requested by {$this->requesterName}.")
            ->action('Open approvals', url('/approvals'));
    }
}
