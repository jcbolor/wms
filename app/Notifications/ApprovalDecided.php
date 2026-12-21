<?php

namespace App\Notifications;

use App\Notifications\Concerns\ReachesPeople;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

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
        return [
            'title' => ucfirst($this->actionLabel).($this->approved ? ' approved' : ' rejected').($this->deciderName ? " by {$this->deciderName}" : ''),
            'body' => $this->summary.($this->comment ? " · “{$this->comment}”" : ''),
            'path' => $this->path,
            'tag' => "decided-{$this->path}",
        ];
    }
}
