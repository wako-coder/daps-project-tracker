<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Staff access is given from the server's command line only; no page or form can set it. */
class GrantPlatformAdmin extends Command
{
    protected $signature = 'platform:admin {email : The account to change} {--revoke : Take the access away instead}';

    protected $description = 'Give or take away access to the service admin pages';

    public function handle(): int
    {
        $user = User::where('email', strtolower(trim((string) $this->argument('email'))))->first();

        if ($user === null) {
            $this->error('No account uses that email.');

            return self::FAILURE;
        }

        $user->forceFill(['is_platform_admin' => ! $this->option('revoke')])->save();

        $this->info($this->option('revoke')
            ? "{$user->email} can no longer open the service admin pages."
            : "{$user->email} can open the service admin pages once two-factor login is on.");

        return self::SUCCESS;
    }
}
