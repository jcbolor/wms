<?php

use App\Contracts\Approvable;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\Concerns\BelongsToCustomer;
use App\Models\Concerns\HasApprovalRequest;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Notifications\ApprovalDecided;
use App\Notifications\ApprovalWaiting;
use App\Support\Approvals\ApprovalWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * A stand-in for anything that needs approval (a transfer, an adjustment...).
 */
class ApprovalProbe extends Model implements Approvable
{
    use BelongsToCustomer, HasApprovalRequest;

    protected $table = 'approval_probes';

    protected $guarded = [];

    public function approvalAction(): ApprovalAction
    {
        return ApprovalAction::BinTransfer;
    }

    public function approvalQuantity(): string
    {
        return (string) $this->quantity;
    }

    public function approvalValue(): ?string
    {
        return null;
    }

    public function approvalSummary(): string
    {
        return "Move {$this->quantity}";
    }

    public function approvalGranted(ApprovalRequest $request): void
    {
        $this->update(['outcome' => 'granted']);
    }

    public function approvalRejected(ApprovalRequest $request): void
    {
        $this->update(['outcome' => 'rejected']);
    }
}

beforeEach(function () {
    Schema::create('approval_probes', function (Blueprint $table) {
        $table->id();
        $table->forCustomer();
        $table->decimal('quantity', 18, 4);
        $table->string('outcome')->nullable();
        $table->timestamps();
    });
    Relation::morphMap(['approval_probe' => ApprovalProbe::class]);

    $this->customer = Customer::factory()->create();
    [$this->leaderRole, $this->managerRole] = asCustomer($this->customer, fn () => Role::factory()->count(2)->create()->all());
    $this->requester = User::factory()->for($this->customer)->create();
    $this->leader = User::factory()->for($this->customer)->create();
    $this->leader->roles()->attach($this->leaderRole);
    $this->manager = User::factory()->for($this->customer)->create();
    $this->manager->roles()->attach($this->managerRole);

    asCustomer($this->customer, function () {
        $rule = ApprovalRule::factory()->create(['action' => ApprovalAction::BinTransfer, 'auto_approve_max_quantity' => '5']);
        $rule->steps()->create(['sequence' => 1, 'role_id' => $this->leaderRole->id, 'sla_minutes' => 60, 'escalate_to_role_id' => $this->managerRole->id]);
        $rule->steps()->create(['sequence' => 2, 'role_id' => $this->managerRole->id]);
    });

    $this->workflow = app(ApprovalWorkflow::class);
});

function submitProbe(string $quantity): array
{
    return asCustomer(test()->customer, function () use ($quantity) {
        $probe = ApprovalProbe::create(['quantity' => $quantity]);

        return [$probe, test()->workflow->submit($probe, test()->requester)];
    });
}

it('approves at once within the rule\'s limit', function () {
    [$probe, $request] = submitProbe('5');

    expect($request->status)->toBe(ApprovalStatus::AutoApproved)
        ->and($probe->fresh()->outcome)->toBe('granted');
});

it('walks the steps in order and grants on the last approval', function () {
    [$probe, $request] = submitProbe('8');

    asCustomer($this->customer, function () use ($probe, $request) {
        $request = $this->workflow->decide($request, $this->leader, true);
        expect($request->status)->toBe(ApprovalStatus::Pending)
            ->and($request->current_step)->toBe(2)
            ->and($probe->fresh()->outcome)->toBeNull();

        $request = $this->workflow->decide($request, $this->manager, true);
        expect($request->status)->toBe(ApprovalStatus::Approved)
            ->and($probe->fresh()->outcome)->toBe('granted');
    });
});

it('stops at the first rejection', function () {
    [$probe, $request] = submitProbe('8');

    asCustomer($this->customer, fn () => $this->workflow->decide($request, $this->leader, false, 'Wrong bin'));

    expect($probe->fresh()->outcome)->toBe('rejected')
        ->and($request->fresh()->status)->toBe(ApprovalStatus::Rejected);
});

it('refuses a decision from someone outside the step\'s role', function () {
    [, $request] = submitProbe('8');

    asCustomer($this->customer, fn () => $this->workflow->decide($request, $this->manager, true));
})->throws(ValidationException::class);

it('refuses approving your own request, even with the role', function () {
    $this->requester->roles()->attach($this->leaderRole);
    [, $request] = submitProbe('8');

    asCustomer($this->customer, fn () => $this->workflow->decide($request, $this->requester, true));
})->throws(ValidationException::class);

it('lets the escalation role act once the time limit passes', function () {
    [, $request] = submitProbe('8');

    expect(asCustomer($this->customer, fn () => $this->workflow->canDecide($this->manager, $request->fresh('decisions'))))->toBeFalse();

    $this->travel(61)->minutes();

    asCustomer($this->customer, function () use ($request) {
        $request = $this->workflow->decide($request, $this->manager, true);
        expect($request->decisions->first()->escalated)->toBeTrue();
    });
});

it('keeps the steps a request was submitted under, even if the rule changes', function () {
    [, $request] = submitProbe('8');
    asCustomer($this->customer, fn () => ApprovalRule::query()->firstOrFail()->steps()->delete());

    asCustomer($this->customer, function () use ($request) {
        expect($this->workflow->decide($request, $this->leader, true)->current_step)->toBe(2);
    });
});

it('shows each person only the requests waiting for them', function () {
    submitProbe('8');

    expect(asCustomer($this->customer, fn () => $this->workflow->inboxFor($this->leader)))->toHaveCount(1)
        ->and(asCustomer($this->customer, fn () => $this->workflow->inboxFor($this->manager)))->toHaveCount(0);
});

it('emails each step\'s approvers in turn, then tells the requester the outcome', function () {
    Notification::fake();
    $this->requester->roles()->attach($this->leaderRole);

    [, $request] = submitProbe('8');
    Notification::assertSentTo($this->leader, ApprovalWaiting::class, fn ($mail) => str_starts_with($mail->summary, 'Move 8') && ! $mail->overdue);
    Notification::assertNotSentTo([$this->requester, $this->manager], ApprovalWaiting::class);

    asCustomer($this->customer, fn () => $this->workflow->decide($request, $this->leader, true));
    Notification::assertSentTo($this->manager, ApprovalWaiting::class);
    Notification::assertNotSentTo($this->requester, ApprovalDecided::class);

    asCustomer($this->customer, fn () => $this->workflow->decide($request, $this->manager, true, 'Fine'));
    Notification::assertSentTo($this->requester, ApprovalDecided::class, fn ($mail) => $mail->approved && $mail->deciderName === $this->manager->name && $mail->comment === 'Fine');
});

it('tells the requester about a rejection, and sends nothing for an automatic approval', function () {
    Notification::fake();

    submitProbe('5');
    Notification::assertNothingSent();

    [, $request] = submitProbe('8');
    asCustomer($this->customer, fn () => $this->workflow->decide($request, $this->leader, false, 'Wrong bin'));
    Notification::assertSentTo($this->requester, ApprovalDecided::class, fn ($mail) => ! $mail->approved && $mail->comment === 'Wrong bin');
});

it('emails nobody about approvals except an overdue step, and then only when the company sends email', function () {
    Notification::fake();
    $noMail = fn ($notification, array $channels) => ! in_array('mail', $channels, true);

    [, $request] = submitProbe('8');
    Notification::assertSentTo($this->leader, ApprovalWaiting::class, $noMail);
    asCustomer($this->customer, fn () => $this->workflow->decide($request, $this->leader, false));
    Notification::assertSentTo($this->requester, ApprovalDecided::class, $noMail);

    submitProbe('9');
    $this->travel(61)->minutes();
    $this->artisan('warepro:notify-overdue-approvals')->assertSuccessful();
    Notification::assertSentTo($this->manager, ApprovalWaiting::class, fn ($notification, array $channels) => $notification->overdue && in_array('mail', $channels, true));

    $this->customer->update(['settings' => ['email_notifications' => false]]);
    submitProbe('10');
    $this->travel(61)->minutes();
    $this->artisan('warepro:notify-overdue-approvals')->assertSuccessful();
    expect(Notification::sent($this->manager, ApprovalWaiting::class)->filter(fn ($notification) => $notification->overdue && $notification->summary === 'Move 10'))->toHaveCount(1)
        ->and(Notification::sent($this->manager, ApprovalWaiting::class)->last()->via($this->manager))->not->toContain('mail');
});

it('emails the escalation role once when a step runs past its time limit', function () {
    Notification::fake();
    submitProbe('8');
    submitProbe('9');

    $this->artisan('warepro:notify-overdue-approvals')->assertSuccessful();
    Notification::assertNotSentTo($this->manager, ApprovalWaiting::class);

    $this->travel(61)->minutes();
    $this->artisan('warepro:notify-overdue-approvals')->assertSuccessful();
    $this->artisan('warepro:notify-overdue-approvals')->assertSuccessful();

    Notification::assertSentToTimes($this->manager, ApprovalWaiting::class, 2);
    Notification::assertSentTo($this->manager, ApprovalWaiting::class, fn ($mail) => $mail->overdue);
});
