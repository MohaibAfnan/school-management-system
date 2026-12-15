<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakePlatformAdmin extends Command
{
    protected $signature = 'eduminio:make-platform-admin {email : Email address of an existing user account}';

    protected $description = 'Grant platform administrator access to an existing Eduminio account';

    public function handle(): int
    {
        $user = User::where('email', strtolower($this->argument('email')))->first();
        if (! $user) {
            $this->error('No account exists for that email. Create and verify the account first, then run this command.');

            return self::FAILURE;
        }

        $user->schoolMemberships()->delete();
        $user->forceFill(['system_role' => 'platform_admin', 'school_id' => null, 'is_active' => true])->save();
        $this->info("{$user->email} is now a platform administrator. Sign in at /developer/login.");

        return self::SUCCESS;
    }
}
