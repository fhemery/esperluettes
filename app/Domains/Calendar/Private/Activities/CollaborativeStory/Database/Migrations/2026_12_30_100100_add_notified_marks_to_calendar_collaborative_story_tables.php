<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_collaborative_story_chapter_writers', function (Blueprint $table) {
            // This plume was told that writing is open (« écriture ouverte »). Lost with the row.
            $table->dateTime('opening_notified_at')->nullable();
        });

        Schema::table('calendar_collaborative_story_chapters', function (Blueprint $table) {
            // The `publishes_at` for which « chapitre retenu » was handled.
            $table->dateTime('held_notified_for')->nullable();
        });

        $this->markOpenChaptersAsTold();
    }

    public function down(): void
    {
        Schema::table('calendar_collaborative_story_chapters', function (Blueprint $table) {
            $table->dropColumn('held_notified_for');
        });

        Schema::table('calendar_collaborative_story_chapter_writers', function (Blueprint $table) {
            $table->dropColumn('opening_notified_at');
        });
    }

    /**
     * The plumes of a chapter already open at the mise en service are considered told: for each
     * active activity with a base story, its first unrecorded chapter, if its deadline is ahead.
     * Same date rules as `Activity::state`. Query builder only: `updated_at` untouched.
     */
    private function markOpenChaptersAsTold(): void
    {
        $now = now();

        $activityIds = DB::table('calendar_activities as a')
            ->join('calendar_collaborative_story_settings as s', 's.activity_id', '=', 'a.id')
            ->where('a.activity_type', 'collaborative-story')
            ->whereNotNull('s.base_story_id')
            ->where('a.preview_starts_at', '<=', $now)
            ->where('a.active_starts_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('a.archived_at')->orWhere('a.archived_at', '>', $now))
            ->where(fn ($q) => $q->whereNull('a.active_ends_at')->orWhere('a.active_ends_at', '>', $now))
            ->pluck('a.id');

        foreach ($activityIds as $activityId) {
            $chapter = DB::table('calendar_collaborative_story_chapters')
                ->where('activity_id', $activityId)
                ->whereNull('published_at')
                ->orderBy('position')
                ->first(['id', 'writing_ends_at']);
            if ($chapter === null || $chapter->writing_ends_at <= $now->toDateTimeString()) {
                continue;
            }

            DB::table('calendar_collaborative_story_chapter_writers')
                ->where('planned_chapter_id', $chapter->id)
                ->update(['opening_notified_at' => $now]);
        }
    }
};
