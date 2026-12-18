<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

function auditEvents(User $user): array
{
    return asCustomer($user->customer, fn () => AuditLog::query()->where('auditable_id', $user->id)->pluck('event')->all());
}

it('changes the signed-in user\'s password when the current one is right', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->putJson('/api/user/password', [
        'current_password' => 'password',
        'password' => 'a-new-password',
        'password_confirmation' => 'a-new-password',
    ])->assertNoContent();

    expect(Hash::check('a-new-password', $user->fresh()->password))->toBeTrue()
        ->and(auditEvents($user))->toContain('auth.password_changed');
});

it('refuses a password change with the wrong current password', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->putJson('/api/user/password', [
        'current_password' => 'not-my-password',
        'password' => 'a-new-password',
        'password_confirmation' => 'a-new-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('emails a reset link to an active user only, with the same answer for anyone', function () {
    Notification::fake();
    $active = User::factory()->create();
    $blocked = User::factory()->inactive()->create();

    foreach ([$active->email, $blocked->email, 'nobody@example.test'] as $email) {
        $this->postJson('/forgot-password', ['email' => $email])
            ->assertOk()
            ->assertJsonPath('message', 'If that email belongs to an active account, a reset link is on its way. The link works for 60 minutes.');
    }

    Notification::assertSentTo($active, ResetPassword::class, function (ResetPassword $notification) use ($active) {
        return str_ends_with($notification->toMail($active)->actionUrl, "/reset-password/{$notification->token}");
    });
    Notification::assertNotSentTo($blocked, ResetPassword::class);
});

it('resets a password with a valid token and records it', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->postJson('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'a-new-password',
        'password_confirmation' => 'a-new-password',
    ])->assertOk();

    expect(Hash::check('a-new-password', $user->fresh()->password))->toBeTrue()
        ->and(auditEvents($user))->toContain('auth.password_reset');
});

it('refuses a reset with a wrong token', function () {
    $user = User::factory()->create();

    $this->postJson('/reset-password', [
        'token' => 'not-a-real-token',
        'email' => $user->email,
        'password' => 'a-new-password',
        'password_confirmation' => 'a-new-password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});
