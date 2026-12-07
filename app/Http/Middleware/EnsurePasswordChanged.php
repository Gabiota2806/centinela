<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user !== null
            && $user->must_change_password
            && ! $request->routeIs(
                'password.force.edit',
                'password.force.update',
                'two-factor.recovery-codes',
                'two-factor.recovery-codes.acknowledge',
                'logout',
            )
        ) {
            return redirect()->route('password.force.edit');
        }

        return $next($request);
    }
}
