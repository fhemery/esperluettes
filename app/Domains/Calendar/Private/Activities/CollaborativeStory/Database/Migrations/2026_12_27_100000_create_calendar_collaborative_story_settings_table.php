<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_collaborative_story_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->unique()->constrained('calendar_activities')->cascadeOnDelete();
            $table->dateTime('registration_ends_at');
            // The « Le Jardin » designation: another domain's table, so no foreign key.
            $table->unsignedBigInteger('garden_user_id')->nullable();
            // The base story, and the account that made it acceptable; both null together.
            $table->unsignedBigInteger('base_story_id')->nullable();
            $table->unsignedBigInteger('base_story_owner_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_collaborative_story_settings');
    }
};
