<?php

namespace App\Notifications;

use App\Notifications\Concerns\ReachesPeople;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * The nightly ledger check found stock figures that do not add up.
 */
class LedgerCheckFailed extends Notification implements ShouldQueue
{
    use Queueable, ReachesPeople;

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
        return $this->channels($notifiable);
    }

    protected function message(): array
    {
        return [
            'title' => 'Stock ledger check failed',
            'body' => "{$this->problemCount} ".($this->problemCount === 1 ? 'problem' : 'problems').' found tonight, e.g. '.($this->problems[0] ?? '').' Stock figures may be wrong until it is fixed: ask your system administrator to run warepro:verify-ledger.',
            'path' => '/dashboard',
            'tag' => 'ledger-check',
        ];
    }
}
