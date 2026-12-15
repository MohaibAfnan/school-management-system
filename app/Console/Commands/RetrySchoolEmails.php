<?php

namespace App\Console\Commands;

use App\Models\SchoolEmailDelivery;
use App\Services\SchoolEmailDeliveryService;
use Illuminate\Console\Command;

class RetrySchoolEmails extends Command
{
    protected $signature = 'school-mail:retry';

    protected $description = 'Retry up to 20 pending school emails, with backoff and a five-attempt limit';

    public function handle(SchoolEmailDeliveryService $mail): int
    {
        // A crashed sender can leave an uncertain delivery. Require manual review to avoid duplicate mail.
        SchoolEmailDelivery::where('status', 'sending')->where('attempted_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'attempts' => 5, 'next_attempt_at' => null,
                'last_error' => 'Delivery was interrupted. Check whether the email arrived before retrying.']);

        $deliveries = SchoolEmailDelivery::where('attempts', '<', 5)->where(function ($query) {
            $query->where('status', 'pending')->orWhere(fn ($q) => $q->where('status', 'failed')->where('next_attempt_at', '<=', now()));
        })->oldest()->limit(20)->get();
        foreach ($deliveries as $delivery) {
            $mail->send($delivery);
        }
        $this->info('Processed '.$deliveries->count().' pending email deliveries.');

        return self::SUCCESS;
    }
}
