<?php

namespace App\Notifications;

use App\Notifications\Concerns\ReachesPeople;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * New floor work for the recipient (a delivery to count, a request to pick, a box to verify...),
 * pushed to their devices only: floor work is not emailed.
 */
class WorkAlert extends Notification implements ShouldQueue
{
    use Queueable, ReachesPeople;

    public function __construct(
        public string $title,
        public string $body,
        public string $path,
        public string $tag,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels($notifiable);
    }

    protected function message(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'path' => $this->path, 'tag' => $this->tag];
    }
}
