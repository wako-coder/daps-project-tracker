<?php

namespace App\Providers;

use App\Support\Tenant;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Ids in URLs must look like ids, so junk never reaches a bigint query.
        foreach (['organization', 'project', 'task', 'user', 'invitation'] as $parameter) {
            Route::pattern($parameter, '[0-9]{1,18}');
        }

        // Migrations and seeders work across every organization by nature.
        // Nothing else run from the console gets this: a queued job must name
        // its organization with Tenant::run().
        Event::listen(function (CommandStarting $event) {
            if (preg_match('/^(migrate|db:seed|db:wipe)/', (string) $event->command)) {
                Tenant::enableBypass();
            }
        });
    }
}
