<?php

namespace App\Services;

use App\Models\SchoolAdminInvitation;
use App\Models\SchoolApplication;
use App\Models\SchoolEmailDelivery;
use Illuminate\Support\Facades\Mail;

class SchoolEmailDeliveryService
{
    public function applicationReceived(SchoolApplication $application): bool
    {
        return $this->send($this->record('application_review', config('school.owner_email'),
            'Eduminio payment review: '.$application->school_name,
            "A school submitted a payment for manual review.\nReference: {$application->reference}\nSchool: {$application->school_name}\nReview: ".route('developer.dashboard'),
            ['school_application_id' => $application->id]));
    }

    public function invitation(SchoolAdminInvitation $invitation, string $token): bool
    {
        $delivery = $this->record('admin_invitation', $invitation->email, 'Your Eduminio school admin invitation',
            'Your school workspace is ready. Create your administrator login using this one-time link (expires in 7 days): '.route('school-invitation.accept', ['token' => $token]),
            ['school_id' => $invitation->school_id, 'school_application_id' => $invitation->school_application_id,
                'school_admin_invitation_id' => $invitation->id], ['token_hash' => hash('sha256', $token)]);

        return $this->send($delivery);
    }

    public function record(string $kind, string $recipient, string $subject, string $body, array $references = [], array $metadata = []): SchoolEmailDelivery
    {
        return SchoolEmailDelivery::create([...$references, 'kind' => $kind, 'recipient' => $recipient,
            'subject' => $subject, 'payload' => ['body' => $body, ...$metadata], 'status' => 'pending']);
    }

    public function send(SchoolEmailDelivery $delivery): bool
    {
        // An atomic claim prevents a retry button and the scheduler sending together.
        $claimed = SchoolEmailDelivery::whereKey($delivery->id)->whereIn('status', ['pending', 'failed'])
            ->update(['status' => 'sending', 'attempted_at' => now()]);
        if (! $claimed) {
            return false;
        }

        $delivery->refresh();
        $delivery->increment('attempts');
        try {
            if ($delivery->school_admin_invitation_id) {
                $invitation = SchoolAdminInvitation::find($delivery->school_admin_invitation_id);
                if (! $invitation || $invitation->accepted_at || $invitation->expires_at->isPast()
                    || ! hash_equals($invitation->token_hash, $delivery->payload['token_hash'] ?? '')) {
                    $delivery->update(['status' => 'cancelled', 'last_error' => 'Invitation used, expired, or replaced. Issue a new link if needed.', 'next_attempt_at' => null]);

                    return false;
                }
            }

            // Log/array mailers cannot deliver inbox messages. Tests explicitly fake Mail.
            if (! app()->runningUnitTests() && in_array(config('mail.default'), ['log', 'array'])) {
                throw new \RuntimeException('An inbox mail transport is required.');
            }
            Mail::raw($delivery->payload['body'], function ($message) use ($delivery) {
                $message->to($delivery->recipient)->subject($delivery->subject);
            });
            $delivery->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null, 'next_attempt_at' => null]);

            return true;
        } catch (\Throwable $exception) {
            report($exception);
            $delivery->update(['status' => 'failed', 'last_error' => 'The mail server did not accept this message. Check mail settings and retry.',
                'next_attempt_at' => $delivery->attempts < 5 ? now()->addMinutes(min(60, 5 ** $delivery->attempts)) : null]);

            return false;
        }
    }
}
