<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Console;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAlerts;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAutoPublisher;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPublicationService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Publishes the due chapter of each open collaborative-story activity, every 5 minutes,
 * then sends « chapitre retenu » (N5) and « écriture ouverte » (N2).
 *
 * Every rule and lock lives in `CollaborativeStoryAutoPublisher` and `CollaborativeStoryAlerts`.
 * Each call has its own `try`/`report()`: a mention or a notification that keeps failing never
 * blocks a publication, and one activity never blocks another. `settle()` runs outside
 * `publishDue()`'s transaction.
 */
class PublishCollaborativeChaptersCommand extends Command
{
    protected $signature = 'calendar:collaborative-story-publish';

    protected $description = 'Publish the planned chapters of collaborative-story activities whose date has been reached';

    public function handle(
        CollaborativeStoryAutoPublisher $publisher,
        CollaborativeStoryPublicationService $publication,
        CollaborativeStoryAlerts $alerts,
    ): int {
        $published = 0;
        $failures = 0;

        foreach ($publisher->openActivityIds() as $activityId) {
            $steps = [
                fn () => $publication->settle($activityId),
                function () use ($publisher, $activityId, &$published) {
                    if ($publisher->publishDue($activityId)) {
                        $published++;
                    }
                },
                fn () => $alerts->notifyHeld($activityId),
                fn () => $alerts->notifyOpening($activityId),
            ];

            foreach ($steps as $step) {
                try {
                    $step();
                } catch (Throwable $e) {
                    $failures++;
                    report($e);
                }
            }
        }

        $this->info("Published {$published} chapter(s), {$failures} failure(s).");

        return self::SUCCESS;
    }
}
