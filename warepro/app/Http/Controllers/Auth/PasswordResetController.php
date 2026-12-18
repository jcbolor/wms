<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    /**
     * Email a reset link. The answer is the same whether or not the email belongs to anyone,
     * so the form cannot be used to find out who has an account.
     */
    public function sendLink(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'email']]);

        Password::sendResetLink($request->only('email'), function (User $user, string $token): void {
            // A blocked user or company could not sign in with a new password anyway.
            if ($user->is_active && $user->customer?->is_active) {
                $user->sendPasswordResetNotification($token);
            }
        });

        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return response()->json(['message' => "If that email belongs to an active account, a reset link is on its way. The link works for {$minutes} minutes."]);
    }

    /**
     * Set a new password with the token from the emailed link.
     *
     * @throws ValidationException
     */
    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->saveQuietly();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => 'Your password has been changed. Sign in with the new one.']);
    }
}
