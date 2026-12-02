<?php

use App\Http\Controllers\Projects\SharedProjectController;
use Illuminate\Support\Facades\Route;

// Projects shared with the signed-in person as a guest (see SharedProjectController).
Route::get('/shared/invitations/{token}', [SharedProjectController::class, 'showInvitation'])->where('token', '[A-Za-z0-9]{48}')->name('shared.invitations.show');
Route::post('/shared/invitations/{token}', [SharedProjectController::class, 'acceptInvitation'])->where('token', '[A-Za-z0-9]{48}')->name('shared.invitations.accept');

Route::middleware('verified')->group(function () {
    Route::get('/shared', [SharedProjectController::class, 'index'])->name('shared.index');
    Route::get('/shared/{projectId}', [SharedProjectController::class, 'show'])->whereNumber('projectId')->name('shared.show');
    Route::get('/shared/{projectId}/tasks/{taskId}', [SharedProjectController::class, 'task'])->whereNumber(['projectId', 'taskId'])->name('shared.task');
    Route::post('/shared/{projectId}/tasks/{taskId}/comments', [SharedProjectController::class, 'comment'])->whereNumber(['projectId', 'taskId'])->middleware('throttle:writes')->name('shared.comment');
    Route::get('/shared/{projectId}/docs/{documentId}', [SharedProjectController::class, 'document'])->whereNumber(['projectId', 'documentId'])->name('shared.document');
    Route::get('/shared/{projectId}/files/{attachmentId}', [SharedProjectController::class, 'file'])->whereNumber(['projectId', 'attachmentId'])->name('shared.file');
});
