<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Change the signed-in user's own password. The current password is required.
     */
    public function update(Request $request, AuditLogger $auditLogger): Response
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => $validated['password']])->saveQuietly();

        $auditLogger->record('auth.password_changed', $user->customer_id, $user);

        return response()->noContent();
    }
}
