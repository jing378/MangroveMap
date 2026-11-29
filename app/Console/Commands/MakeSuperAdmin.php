<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Console\Command;

/**
 * Makes an existing account a super administrator. This is how the first one is set up (nobody in the
 * app can grant the role until one exists); after that, super admins can also do it on the Users page.
 */
class MakeSuperAdmin extends Command
{
    protected $signature = 'users:make-super-admin {email : Email address of an existing account}';

    protected $description = 'Give an existing account the super administrator role';

    public function handle(): int
    {
        $user = User::where('email', (string) $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No account uses that email address. The person must sign up first.');

            return self::FAILURE;
        }

        if ($user->isSuperAdmin()) {
            $this->info($user->name.' is already a super administrator.');

            return self::SUCCESS;
        }

        $from = $user->roleLabel();
        $user->forceFill(['role' => User::ROLE_SUPER_ADMIN])->save();
        UserActivity::record($user, 'Made super administrator from the command line (was '.$from.')', 'User Management');

        $this->info($user->name.' is now a super administrator (was '.$from.').');

        return self::SUCCESS;
    }
}
