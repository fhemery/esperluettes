<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Models;

use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('calendar_collaborative_story_participants')]
#[Fillable(['activity_id', 'user_id', 'availability'])]
class CollaborativeStoryParticipant extends Model
{
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }
}
