<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_collaborative_story_settings', function (Blueprint $table) {
            // First text ever saved: locks the base story. Kept when the chapter goes away.
            $table->dateTime('writing_started_at')->nullable()->after('base_story_owner_id');
            // The one-story lookup.
            $table->index('base_story_id', 'cs_settings_base_story');
        });
    }

    public function down(): void
    {
        Schema::table('calendar_collaborative_story_settings', function (Blueprint $table) {
            $table->dropIndex('cs_settings_base_story');
            $table->dropColumn('writing_started_at');
        });
    }
};
