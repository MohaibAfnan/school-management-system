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

        $workspaceRoute = $user->workspaceRoute();
        if (! $workspaceRoute) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account has no active workspace role. Contact your administrator.']);
        }

        $request->session()->forget('url.intended');

        return redirect()->route($workspaceRoute);
    }
}
