<?php

namespace App\Providers;

use App\Listeners\RecordLogin;
use App\Support\Tenant;
use Illuminate\Auth\Events\Login;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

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

        Event::listen(Login::class, RecordLogin::class);

        Mail::extend('brevo', fn () => (new BrevoTransportFactory)->create(
            new Dsn('brevo+api', 'default', (string) config('services.brevo.key')),
        ));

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
