<?php

namespace App\Providers;

use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureOrganizationMember;
use App\Http\Middleware\SetTenantContext;
use App\Listeners\RecordLogin;
use App\Models\Expense;
use App\Models\Task;
use App\Models\User;
use App\Support\Demo\DemoAccount;
use App\Support\Tenant;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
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
        // Nothing is ever emailed to the demo's people (addresses under the reserved .invalid domain).
        Event::listen(MessageSending::class, function (MessageSending $event) {
            $to = [...$event->message->getTo(), ...$event->message->getCc(), ...$event->message->getBcc()];

            if ($to !== [] && collect($to)->every(fn ($address) => str_ends_with(strtolower($address->getAddress()), '@'.DemoAccount::DOMAIN))) {
                return false;
            }
        });

        // Ids in URLs must look like ids, so junk never reaches a bigint query.
        foreach (['organization', 'project', 'task', 'user', 'invitation', 'milestone', 'comment', 'attachment', 'savedFilter', 'label', 'budgetCategory', 'expense', 'reportExport', 'invoice', 'risk', 'automation'] as $parameter) {
            Route::pattern($parameter, '[0-9]{1,18}');
        }

        // Short, stable names in polymorphic columns instead of PHP class names.
        Relation::morphMap(['task' => Task::class, 'user' => User::class, 'expense' => Expense::class]);

        // Each module keeps its own translations in lang/parts/{module}/{locale}.json.
        foreach (glob(lang_path('parts/*'), GLOB_ONLYDIR) ?: [] as $directory) {
            $this->loadJsonTranslationsFrom($directory);
        }

        // A Livewire update is posted to /livewire/update, not to the page's own
        // address. Livewire re-runs these checks against the original page on every
        // update, so the tenant is set (and membership, email verification and the
        // write limit are enforced) exactly as on a normal request.
        Livewire::addPersistentMiddleware([
            SetTenantContext::class,
            EnsureEmailIsVerified::class,
            EnsureOrganizationMember::class,
        ]);

        Event::listen(Login::class, RecordLogin::class);

        // Per signed-in user. Reads are not limited; anything that changes data is.
        RateLimiter::for('writes', fn (Request $request) => $request->isMethodSafe()
            ? Limit::none()
            : Limit::perMinute(60)->by('writes:'.($request->user()?->getKey() ?? $request->ip())));

        // The public API: per access token.
        RateLimiter::for('api-token', fn (Request $request) => Limit::perMinute(120)->by('api:'.($request->attributes->get('api_token')?->getKey() ?? $request->ip())));

        // Adding people sends email, so it gets a tighter limit of its own.
        RateLimiter::for('invitations', fn (Request $request) => Limit::perMinute(5)->by('invitations:'.($request->user()?->getKey() ?? $request->ip())));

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
