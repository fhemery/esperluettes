<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_collaborative_story_chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('calendar_activities')->cascadeOnDelete();
            // Only grows; « Chapitre N » is the rank, never this value.
            $table->unsignedInteger('position');
            $table->dateTime('writing_ends_at');
            $table->dateTime('publishes_at');
            // The Story chapter: another domain, so no foreign key.
            $table->unsignedBigInteger('chapter_id')->nullable()->unique('cs_chapters_chapter');
            // First publication; set once, never cleared.
            $table->dateTime('published_at')->nullable();
            // The mention des plumes was added.
            $table->dateTime('credited_at')->nullable();
            $table->timestamps();

            $table->unique(['activity_id', 'position'], 'cs_chapters_position');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_collaborative_story_chapters');
    }
};
