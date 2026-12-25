<?php

namespace App\Domains\Statistics\Private\Services;

use App\Domains\Comment\Public\Api\CommentPublicApi;
use App\Domains\Statistics\Private\Support\MemberStatistics;
use App\Domains\Statistics\Private\Support\TimeSeriesResampler;
use App\Domains\Statistics\Public\DTOs\TimeSeriesPoint;
use App\Domains\Story\Public\Api\StoryPublicApi;
use Carbon\Carbon;

/**
 * A member's figures, counted on read from Story's and Comment's own data.
 * Nothing is stored; the figures are the same for every viewer.
 */
class MemberStatisticsService
{
    private const CHAPTER = 'chapter';

    public function __construct(
        private readonly StoryPublicApi $stories,
        private readonly CommentPublicApi $comments,
        private readonly TimeSeriesResampler $resampler,
    ) {
    }

    public function forMember(int $userId): MemberStatistics
    {
        $chapters = $this->stories->getVisibleChaptersByAuthor($userId);

        $chapterIds = array_map(fn ($c) => $c->id, $chapters);
        $storyIds = array_unique(array_map(fn ($c) => $c->storyId, $chapters));
        $words = array_sum(array_map(fn ($c) => $c->wordCount, $chapters));

        $received = $this->comments->getDailyRootCountsOn(self::CHAPTER, $chapterIds, $userId);

        $rows = $this->comments->getDailyCountsByAuthor(self::CHAPTER, $userId);
        $counted = array_flip($this->stories->filterVisibleChapterIds(array_values(array_unique(
            array_map(fn ($r) => $r->entityId, $rows)
        ))));

        $writtenByDay = [];
        $roots = 0;
        $total = 0;
        foreach ($rows as $row) {
            if (! isset($counted[$row->entityId])) {
                continue;
            }
            $roots += $row->roots;
            $total += $row->total;
            if ($row->roots > 0) {
                $writtenByDay[$row->day] = ($writtenByDay[$row->day] ?? 0) + $row->roots;
            }
        }

        return new MemberStatistics(
            stories: count($storyIds),
            chapters: count($chapters),
            words: (int) $words,
            rootCommentsWritten: $roots,
            totalCommentsWritten: $total,
            rootCommentsReceived: (int) array_sum($received),
            writtenSeries: $this->series($writtenByDay),
            receivedSeries: $this->series($received),
        );
    }

    /**
     * @param  array<string, int>  $byDay  day => count
     * @return TimeSeriesPoint[]
     */
    private function series(array $byDay): array
    {
        if ($byDay === []) {
            return [];
        }

        ksort($byDay);
        $points = [];
        foreach ($byDay as $day => $count) {
            $points[] = new TimeSeriesPoint(Carbon::parse($day), 'daily', $count, null);
        }

        $from = Carbon::parse(array_key_first($byDay))->startOfDay();
        $to = Carbon::parse(array_key_last($byDay))->startOfDay();
        $today = now()->startOfDay();

        return $this->resampler->resample($points, $from, $to->gt($today) ? $to : $today, 48, true);
    }
}
