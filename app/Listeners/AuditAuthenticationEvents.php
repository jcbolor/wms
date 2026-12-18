<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Records sign-ins, sign-outs, failed sign-ins and password resets in the user's customer audit log.
 *
 * A failed attempt for an email that matches no user has no customer to log against,
 * so it is only rate limited, not recorded.
 *
 * Registered by Laravel's listener discovery from the handle* method signatures.
 */
class AuditAuthenticationEvents
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        $this->auditLogger->record('auth.login', $event->user->customer_id, $event->user, userId: $event->user->id);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->auditLogger->record('auth.logout', $event->user->customer_id, $event->user, userId: $event->user->id);
        }
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $this->auditLogger->record('auth.password_reset', $event->user->customer_id, $event->user, userId: $event->user->id);
        }
    }

    public function handleFailed(Failed $event): void
    {
        if ($event->user instanceof User) {
            $this->auditLogger->record('auth.failed', $event->user->customer_id, $event->user, userId: $event->user->id);
        }
    }
}
