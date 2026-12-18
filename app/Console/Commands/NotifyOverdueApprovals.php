<?php

namespace App\Console\Commands;

use App\Enums\ApprovalStatus;
use App\Models\ApprovalRequest;
use App\Support\Approvals\ApprovalNotifier;
use App\Support\Tenancy\CurrentCustomer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('warepro:notify-overdue-approvals')]
#[Description('Email the escalation role about approval steps that ran past their time limit')]
class NotifyOverdueApprovals extends Command
{
    /**
     * Each overdue step is announced once; the step number is remembered on the request.
     */
    public function handle(ApprovalNotifier $notifier, CurrentCustomer $currentCustomer): int
    {
        $announced = 0;

        $pending = ApprovalRequest::query()
            ->withoutGlobalScopes()
            ->where('status', ApprovalStatus::Pending)
            ->where(fn ($query) => $query->whereNull('overdue_notified_step')->orWhereColumn('overdue_notified_step', '!=', 'current_step'))
            ->lazyById();

        foreach ($pending as $request) {
            if (! $request->isOverdue()) {
                continue;
            }

            $currentCustomer->runAs($request->customer_id, function () use ($notifier, $request, &$announced): void {
                if ($notifier->stepOverdue($request)) {
                    $announced++;
                }
                $request->newQueryWithoutScopes()->whereKey($request->id)->update(['overdue_notified_step' => $request->current_step]);
            });
        }

        $this->components->info("Overdue approvals announced: {$announced}.");

        return self::SUCCESS;
    }
}
