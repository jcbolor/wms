<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\CurrentCustomer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentCustomer
{
    public function __construct(private CurrentCustomer $currentCustomer) {}

    /**
     * Act as the signed-in user's customer for the rest of the request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user?->is_active && $user->customer?->is_active, Response::HTTP_FORBIDDEN, 'This account is not active.');

        $this->currentCustomer->set($user->customer_id);

        return $next($request);
    }
}
