<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Controllers\CollaborativeStoryParticipantController;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Controllers\CollaborativeStoryPlanningController;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Controllers\CollaborativeStoryWritingController;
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

// A plume's text. `{plannedChapterId}` is a plain id, not a bound model: a chapter
// removed while they type brings them back to the page with their text, not to a 404.
Route::middleware(['web', 'auth', 'compliant', 'role:user-confirmed'])
    ->put('/calendar/collaborative-story/{activity}/chapters/{plannedChapterId}', [CollaborativeStoryWritingController::class, 'update'])
    ->whereNumber('plannedChapterId')
    ->name('collaborative-story.chapters.update');

// Planning of one activity, saved as a whole by the gestionnaires (same staff set as
// the Calendar admin).
Route::middleware(['web', 'auth', 'role:' . Roles::ADMIN . ',' . Roles::TECH_ADMIN . ',' . Roles::MODERATOR])
    ->prefix('/admin/calendar/collaborative-story/{activity}')
    ->name('calendar.admin.collaborative-story.')
    ->group(function () {
        Route::put('/planning', [CollaborativeStoryPlanningController::class, 'update'])->name('planning.update');
    });
