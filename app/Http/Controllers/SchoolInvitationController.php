<?php

namespace App\Http\Controllers;

use App\Models\SchoolAdminInvitation;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class SchoolInvitationController extends Controller
{
    public function show(string $token): Response
    {
        $invitation = $this->invitation($token);
        abort_if(User::where('email', $invitation->email)->exists(), 409, 'An account already exists for this email. Please sign in.');

        return Inertia::render('school-application/AcceptInvitation', ['email' => $invitation->email, 'name' => $invitation->name, 'school' => $invitation->school->name, 'token' => $token]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->invitation($token);
        abort_if(User::where('email', $invitation->email)->exists(), 409, 'An account already exists for this email.');
        $data = $request->validate(['password' => ['required', 'string', 'min:10', 'confirmed']]);
        $user = null;
        DB::transaction(function () use ($token, $data, &$user) {
            $invitation = SchoolAdminInvitation::where('token_hash', hash('sha256', $token))->lockForUpdate()->firstOrFail();
            abort_if($invitation->accepted_at || $invitation->expires_at->isPast(), 410, 'This invitation has expired or was already used.');
            abort_if(User::where('email', $invitation->email)->exists(), 409, 'An account already exists for this email.');
            $invitation->update(['accepted_at' => now()]);
            $user = User::create([
                'name' => $invitation->name, 'email' => $invitation->email, 'password' => Hash::make($data['password']),
                'school_id' => $invitation->school_id, 'is_active' => true, 'email_verified_at' => now(),
            ]);
            $user->schoolMemberships()->create(['school_id' => $invitation->school_id, 'role' => 'school_admin', 'is_active' => true]);
        });
        event(new Registered($user));
        auth()->login($user);
        $request->session()->regenerate();

        return redirect()->route('admin.dashboard');
    }

    private function invitation(string $token): SchoolAdminInvitation
    {
        $invitation = SchoolAdminInvitation::with('school')
            ->where('token_hash', hash('sha256', $token))->firstOrFail();
        abort_if($invitation->accepted_at || $invitation->expires_at->isPast(), 410, 'This invitation has expired or was already used. Contact Eduminio support for a new invitation.');

        return $invitation;
    }
}
