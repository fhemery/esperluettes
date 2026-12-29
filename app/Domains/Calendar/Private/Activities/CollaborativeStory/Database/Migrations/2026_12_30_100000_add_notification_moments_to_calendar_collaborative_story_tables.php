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
        Schema::table('calendar_collaborative_story_settings', function (Blueprint $table) {
            // Mise en service of the notifications: nothing is sent for what happened up to it. Null: all notified.
            $table->dateTime('notifications_after')->nullable()->after('automatic_after');
        });

        Schema::table('calendar_collaborative_story_chapter_writers', function (Blueprint $table) {
            // This plume's last « texte enregistré » notification on this chapter.
            $table->dateTime('text_notified_at')->nullable();
        });

        // The activities that exist now are not notified of what already happened. Query builder: `updated_at` untouched.
        DB::table('calendar_collaborative_story_settings')->update(['notifications_after' => now()]);
    }

    public function down(): void
    {
        Schema::table('calendar_collaborative_story_chapter_writers', function (Blueprint $table) {
            $table->dropColumn('text_notified_at');
        });

        Schema::table('calendar_collaborative_story_settings', function (Blueprint $table) {
            $table->dropColumn('notifications_after');
        });
    }
};
