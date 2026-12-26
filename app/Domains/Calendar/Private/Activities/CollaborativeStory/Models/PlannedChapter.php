<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Models;

use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('calendar_collaborative_story_chapters')]
#[Fillable(['activity_id', 'position', 'writing_ends_at', 'publishes_at', 'chapter_id', 'published_at', 'credited_at'])]
class PlannedChapter extends Model
{
    protected $casts = [
        'writing_ends_at' => 'datetime',
        'publishes_at' => 'datetime',
        'published_at' => 'datetime',
        'credited_at' => 'datetime',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function writers(): HasMany
    {
        return $this->hasMany(PlannedChapterWriter::class, 'planned_chapter_id');
    }
}
