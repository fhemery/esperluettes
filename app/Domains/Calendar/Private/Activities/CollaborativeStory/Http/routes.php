<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Controllers\CollaborativeStoryParticipantController;
use Illuminate\Support\Facades\Route;

// Sign-up. No PATCH: the production front-end resets that verb.
Route::middleware(['web', 'auth', 'compliant', 'role:user-confirmed'])
    ->prefix('/calendar/collaborative-story/{activity}/participants')
    ->name('collaborative-story.participants.')
    ->group(function () {
        Route::post('/', [CollaborativeStoryParticipantController::class, 'store'])->name('store');
        Route::put('/', [CollaborativeStoryParticipantController::class, 'update'])->name('update');
        Route::delete('/', [CollaborativeStoryParticipantController::class, 'destroy'])->name('destroy');
    });
