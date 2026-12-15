<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class EmailVerificationNotificationController
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            $destination = match ($user->role) {
                'platform_admin' => 'developer.dashboard',
                'school_admin' => 'admin.dashboard',
                default => 'dashboard',
            };

            return redirect()->intended(route($destination))->with('status', 'email-already-verified');
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            $reference = (string) Str::uuid();
            $message = $exception->getMessage();
            $mailer = config('mail.default');
            $mailConfig = config("mail.mailers.{$mailer}", []);

            foreach (array_filter([$mailConfig['username'] ?? null, $mailConfig['password'] ?? null]) as $secret) {
                $message = str_replace($secret, '[redacted]', $message);
            }

            Log::error('Verification email delivery failed.', [
                'reference' => $reference,
                'user_id' => $user->getAuthIdentifier(),
                'mailer' => $mailer,
                'exception' => $exception::class,
                'message' => Str::limit($message, 500),
            ]);

            return back()->with('mail_error', [
                'reference' => $reference,
            ]);
        }

        return back()->with('status', 'verification-link-sent');
    }
}
