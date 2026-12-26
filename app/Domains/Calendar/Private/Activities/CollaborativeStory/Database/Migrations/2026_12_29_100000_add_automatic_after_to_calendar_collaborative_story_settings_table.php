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
            // Mise en service of automatic publication: dates up to it stay manual. Null: all automatic.
            $table->dateTime('automatic_after')->nullable()->after('writing_started_at');
        });

        // The activities that exist now were published by hand only. Query builder: `updated_at` untouched.
        DB::table('calendar_collaborative_story_settings')->update(['automatic_after' => now()]);
    }

    public function down(): void
    {
        Schema::table('calendar_collaborative_story_settings', function (Blueprint $table) {
            $table->dropColumn('automatic_after');
        });
    }
};
