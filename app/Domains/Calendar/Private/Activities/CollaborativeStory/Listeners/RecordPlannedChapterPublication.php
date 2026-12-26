<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Listeners;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPublicationService;
use App\Domains\Story\Public\Events\ChapterPublished;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A planned chapter published for the first time, by the form or by Story's
 * schedule, is recorded and credited once the publication has committed. Errors
 * are reported, never thrown: the mention must not stop a publication.
 */
final class RecordPlannedChapterPublication
{
    public function __construct(
        private readonly CollaborativeStoryPublicationService $publications,
    ) {}

    public function handle(ChapterPublished $event): void
    {
        try {
            $plannedId = PlannedChapter::query()
                ->where('chapter_id', $event->chapter->id)
                ->whereNull('published_at')
                ->value('id');
            if ($plannedId === null) {
                return;
            }

            DB::afterCommit(function () use ($plannedId) {
                try {
                    $this->publications->record((int) $plannedId);
                } catch (Throwable $e) {
                    report($e);
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
