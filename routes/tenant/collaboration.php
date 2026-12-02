<?php

use App\Http\Controllers\Collaboration\AttachmentController;
use App\Http\Controllers\Collaboration\CommentController;
use Illuminate\Support\Facades\Route;

// Comments and files on tasks. Required inside the /orgs/{organization} group:
// {comment} resolves through its task, {attachment} through the organization.

// Every member, viewers included: read.
Route::get('/projects/{project}/files', [AttachmentController::class, 'index'])->name('projects.files');
Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

// Everyone except viewers. Who may edit or delete which comment or file is
// decided in the controllers.
Route::middleware('can:write,organization')->group(function () {
    Route::post('/projects/{project}/tasks/{task}/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::put('/projects/{project}/tasks/{task}/comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
    Route::delete('/projects/{project}/tasks/{task}/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

    Route::post('/projects/{project}/tasks/{task}/attachments', [AttachmentController::class, 'store'])->middleware('throttle:20,1')->name('attachments.store');
    Route::post('/projects/{project}/tasks/{task}/attachments/link', [AttachmentController::class, 'storeLink'])->middleware('throttle:20,1')->name('attachments.link');
    Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
});
