<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Models;

use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('calendar_collaborative_story_settings')]
#[Fillable(['activity_id', 'registration_ends_at','base_story_id', 'base_story_owner_id', 'writing_started_at'])]
class CollaborativeStorySettings extends Model
{
    protected $casts = [
        'registration_ends_at' => 'datetime',
        'writing_started_at' => 'datetime',
        // Written by its migration only, compared in SQL only (CollaborativeStoryAutoPublisher).
        'automatic_after' => 'datetime',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }
}
