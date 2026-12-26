<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_collaborative_story_chapter_writers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('planned_chapter_id')
                ->constrained('calendar_collaborative_story_chapters', indexName: 'cs_writers_chapter_fk')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->timestamps();

            $table->unique(['planned_chapter_id', 'user_id'], 'cs_writers_unique');
            $table->index('user_id', 'cs_writers_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_collaborative_story_chapter_writers');
    }
};
