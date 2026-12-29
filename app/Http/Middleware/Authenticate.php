<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('login');
    }

    /**
     * Akun nonaktif langsung dikeluarkan, termasuk dari sesi dan cookie "ingat saya" yang masih hidup.
     */
    protected function authenticate($request, array $guards)
    {
        parent::authenticate($request, $guards);

        $user = $request->user();
        if (! $user->is_active) {
            LogAccessAttempts::record('AKUN_NONAKTIF');
            Auth::guard('web')->logout();
            parent::unauthenticated($request, $guards);
        }
    }

    protected function unauthenticated($request, array $guards)
    {
        LogAccessAttempts::record('TANPA_LOGIN');
        parent::unauthenticated($request, $guards);
    }
}
