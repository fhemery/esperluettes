<?php

namespace App\Domains\Statistics\Private\Support;

use App\Domains\Statistics\Public\DTOs\TimeSeriesPoint;

final readonly class MemberStatistics
{
    /**
     * @param  TimeSeriesPoint[]  $writtenSeries  cumulative root comments written, [] when none
     * @param  TimeSeriesPoint[]  $receivedSeries  cumulative root comments received, [] when none
     */
    public function __construct(
        public int $stories,
        public int $chapters,
        public int $words,
        public int $rootCommentsWritten,
        public int $totalCommentsWritten,
        public int $rootCommentsReceived,
        public array $writtenSeries,
        public array $receivedSeries,
    ) {
    }
}
