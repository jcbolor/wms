<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Tells the person who asked that their request was approved or rejected.
 */
class ApprovalDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $actionLabel,
        public string $summary,
        public bool $approved,
        public ?string $deciderName,
        public ?string $comment,
        public string $path,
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
