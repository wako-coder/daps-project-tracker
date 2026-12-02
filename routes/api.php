<?php

use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Billing\ChapaController;
use App\Http\Controllers\Integrations\ScheduledJobsController;
use App\Http\Controllers\Integrations\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

/*
 * The public API. Each request carries an organization's access token
 * ("Authorization: Bearer pt_..."); the token decides the organization.
 * Described for developers at /developers.
 */
// The hourly trigger for recurring jobs on hosts without a scheduler (see ScheduledJobsController).
Route::post('/internal/run-scheduled-jobs', ScheduledJobsController::class)->middleware('throttle:10,1')->name('scheduled-jobs.run');

// Chapa tells us a payment happened; both only name the payment, which is then checked with Chapa's verify API.
Route::match(['get', 'post'], '/chapa/callback', [ChapaController::class, 'callback'])->middleware('throttle:60,1')->name('chapa.callback');
Route::post('/chapa/webhook', [ChapaController::class, 'webhook'])->middleware('throttle:60,1')->name('chapa.webhook');

// Messages to the Telegram bot, from Telegram (see TelegramWebhookController).
Route::post('/telegram/{secret}', TelegramWebhookController::class)->middleware('throttle:120,1')->name('telegram.webhook');

Route::prefix('v1')->middleware(['api.token', 'throttle:api-token'])->group(function () {
    Route::get('/organization', [ApiController::class, 'organizationInfo'])->name('api.organization');
    Route::get('/projects', [ApiController::class, 'projects'])->name('api.projects');
    Route::get('/projects/{projectId}', [ApiController::class, 'showProject'])->whereNumber('projectId')->name('api.projects.show');
    Route::get('/projects/{projectId}/budget', [ApiController::class, 'budget'])->whereNumber('projectId')->name('api.projects.budget');
    Route::get('/projects/{projectId}/tasks', [ApiController::class, 'tasks'])->whereNumber('projectId')->name('api.tasks');
    Route::post('/projects/{projectId}/tasks', [ApiController::class, 'createTask'])->whereNumber('projectId')->name('api.tasks.store');
    Route::patch('/projects/{projectId}/tasks/{taskId}', [ApiController::class, 'updateTask'])->whereNumber(['projectId', 'taskId'])->name('api.tasks.update');
    Route::get('/expenses', [ApiController::class, 'expenses'])->name('api.expenses');
});
