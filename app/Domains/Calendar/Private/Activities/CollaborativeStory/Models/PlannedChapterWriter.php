<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('calendar_collaborative_story_chapter_writers')]
#[Fillable(['planned_chapter_id', 'user_id'])]
class PlannedChapterWriter extends Model
{
    public function plannedChapter(): BelongsTo
    {
        return $this->belongsTo(PlannedChapter::class, 'planned_chapter_id');
    }
}
