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
 * Tells the person who asked that their request was approved or rejected.
 */
class ApprovalDecided extends Notification implements ShouldQueue
{
    use Queueable, ReachesPeople;

    public function __construct(
        public string $actionLabel,
        public string $summary,
        public bool $approved,
        public ?string $deciderName,
        public ?string $comment,
        public string $path,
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
            ucfirst($this->actionLabel).($this->approved ? ' approved' : ' rejected'),
            $this->summary.($this->comment ? " · “{$this->comment}”" : ''),
            $this->path,
            "decided-{$this->path}",
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $outcome = $this->approved ? 'approved' : 'rejected';

        $message = (new MailMessage)
            ->subject(ucfirst($this->actionLabel)." {$outcome}")
            ->greeting("Hello {$notifiable->name},")
            ->line('Your '.Str::lcfirst($this->actionLabel)." was {$outcome}".($this->deciderName ? " by {$this->deciderName}." : '.'))
            ->line("**{$this->summary}**");

        if ($this->comment) {
            $message->line("Comment: “{$this->comment}”");
        }

        return $message->action('Open it', url($this->path));
    }
}
