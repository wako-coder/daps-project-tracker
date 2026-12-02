<?php

use App\Http\Controllers\Public\DemoController;
use App\Http\Controllers\Account\LocaleController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Integrations\CalendarFeedController;
use App\Http\Controllers\Organizations\AuditLogController;
use App\Http\Controllers\Organizations\InvitationController;
use App\Http\Controllers\Organizations\MemberController;
use App\Http\Controllers\Organizations\OrganizationController;
use App\Http\Controllers\Organizations\OrganizationSettingsController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Public\IntakeController;
use App\Http\Controllers\Public\PublicController;
use App\Http\Controllers\Public\VersionController;
use App\Http\Controllers\Tasks\TaskController;
use Illuminate\Support\Facades\Route;

// The public pages: what the service is, its plans, and the legal texts.
Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/terms', [PublicController::class, 'terms'])->name('legal.terms');
Route::get('/privacy', [PublicController::class, 'privacy'])->name('legal.privacy');
Route::view('/developers', 'developers')->name('developers');

// Which commit is live. The deploy pipeline polls this to confirm a release.
Route::get('/version', VersionController::class)->name('version');

// Calendar feeds for calendar apps: no login, the long token in the address is the key.
Route::get('/calendar/{token}.ics', [CalendarFeedController::class, 'person'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('calendar.person');
Route::get('/calendar/project/{token}.ics', [CalendarFeedController::class, 'project'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('calendar.project');

// Public intake forms: anyone with the link creates a task. Limited per address against abuse.
Route::get('/f/{token}', [IntakeController::class, 'show'])->where('token', '[a-z0-9]{32}')->name('intake.show');
Route::post('/f/{token}', [IntakeController::class, 'store'])->where('token', '[a-z0-9]{32}')->middleware('throttle:6,1')->name('intake.submit');

// The language switch, for guests and signed-in users alike.
Route::post('/locale', LocaleController::class)->name('locale.update');

// Single sign-on through a company's own identity provider (see SingleSignOn).
Route::middleware('guest')->group(function () {
    Route::get('/sso', [SsoController::class, 'show'])->name('sso.show');
    Route::post('/sso', [SsoController::class, 'start'])->middleware('throttle:10,1')->name('sso.start');

    // "Try the demo": the shared demo account, when DEMO_ENABLED is set.
    Route::post('/demo', DemoController::class)->middleware('throttle:10,1')->name('demo.login');
});
Route::get('/sso/callback', [SsoController::class, 'callback'])->middleware('throttle:20,1')->name('sso.callback');

// Login, registration, password reset, email verification and two-factor
// routes are registered by Fortify (app/Providers/FortifyServiceProvider.php).

Route::middleware('auth')->group(function () {
    // Routes for the signed-in user that are not inside one organization.
    foreach (glob(base_path('routes/account/*.php')) ?: [] as $routes) {
        require $routes;
    }

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::delete('/profile/sessions', [ProfileController::class, 'logoutOtherSessions'])->name('profile.sessions.destroy');

    // Lists only the signed-in user's organizations (queried through their memberships).
    Route::get('/orgs', [OrganizationController::class, 'index'])->middleware('verified')->name('organizations.index');
    Route::post('/orgs', [OrganizationController::class, 'store'])->middleware(['verified', 'throttle:writes'])->name('organizations.store');

    // Opening an emailed invitation. Not under /orgs/{organization}: the
    // invited person is not a member yet. Access comes from the secret token
    // in the link plus being signed in with the invited email address.
    Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('/invitations/{token}', [InvitationController::class, 'accept'])->name('invitations.accept');

    /*
     * Everything that belongs to one organization lives in this group.
     *
     *  - `member` (EnsureOrganizationMember) returns 404 unless the signed-in
     *    user is a member of {organization}.
     *  - scopeBindings() resolves {project} through $organization->projects()
     *    and {task} through $project->tasks(), so an id from another
     *    organization is a 404 even for someone who belongs to both.
     *
     * tests/Feature/TenantIsolationTest.php fails if a route is added under
     * /orgs/{organization} without the `member` middleware.
     */
    Route::prefix('/orgs/{organization}')
        ->middleware(['verified', 'member', 'throttle:writes'])
        ->scopeBindings()
        ->group(function () {
            // Each module adds its own routes here, inside the tenant group. A
            // file wraps what it needs in can:write,organization or
            // can:manage,organization itself; anything outside those is readable
            // by every member, viewers included.
            foreach (glob(base_path('routes/tenant/*.php')) ?: [] as $routes) {
                require $routes;
            }

            // Everyone in the organization, viewers included: read.
            Route::get('/', [OrganizationController::class, 'show'])->name('organizations.show');
            // Chosen in the sidebar switcher: becomes the default, opened after every log-in.
            Route::post('/switch', [OrganizationController::class, 'switch'])->name('organizations.switch');
            Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');

            // Everyone except viewers: work on tasks.
            Route::middleware('can:write,organization')->group(function () {
                Route::post('/projects/{project}/tasks', [TaskController::class, 'store'])->name('tasks.store');
                Route::get('/projects/{project}/tasks/{task}/edit', [TaskController::class, 'edit'])->name('tasks.edit');
                Route::put('/projects/{project}/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
                Route::delete('/projects/{project}/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
            });

            // The owner only.
            Route::middleware('can:own,organization')->group(function () {
                Route::post('/settings/transfer-ownership', [OrganizationSettingsController::class, 'transferOwnership'])->name('organizations.transfer');
                Route::delete('/', [OrganizationSettingsController::class, 'destroy'])->name('organizations.destroy');
            });

            // The owner and admins: members, settings, and projects with their budgets.
            Route::middleware('can:manage,organization')->group(function () {
                Route::get('/settings', [OrganizationSettingsController::class, 'edit'])->name('organizations.settings');
                Route::put('/settings', [OrganizationSettingsController::class, 'update'])->name('organizations.settings.update');
                Route::get('/settings/audit-log', AuditLogController::class)->name('organizations.audit-log');

                Route::post('/members', [MemberController::class, 'store'])->middleware('throttle:invitations')->name('members.store');
                Route::put('/members/{user}', [MemberController::class, 'update'])->name('members.update');
                Route::delete('/members/{user}', [MemberController::class, 'destroy'])->name('members.destroy');
                Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

                Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
                Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
                Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
                Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
                Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
            });
        });
});
