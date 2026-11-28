<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LoginResponse;

class RoleBasedLoginResponse implements LoginResponse
{
    public function toResponse($request)
    {
        $user = $request->user();

        if (! $user?->is_active) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account is inactive. Contact your school administrator.']);
        }

        $path = match ($user?->role) {
            'platform_admin' => route('developer.dashboard', absolute: false),
            'school_admin' => route('admin.dashboard', absolute: false),
            default => route('dashboard', absolute: false),
        };

        $request->session()->forget('url.intended');

        return redirect($path);
    }
}
