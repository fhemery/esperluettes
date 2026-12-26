<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Models;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPlanningReader;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\PlannedChapterStatus;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use App\Domains\Story\Public\Api\StoryPublicApi;

/** Turns the planning into what one viewer may see (§2.3.8). */
class PlanningViewBuilder
{
    public function __construct(
        private readonly CollaborativeStoryPlanningReader $reader,
        private readonly CollaborativeStoryConfigService $config,
        private readonly ProfilePublicApi $profiles,
        private readonly StoryPublicApi $stories,
    ) {}

    /** @return list<PlannedChapterView> */
    public function for(Activity $activity, int $viewerId, bool $isManager): array
    {
        $planning = $this->reader->read($activity);
        if ($planning->isEmpty()) {
            return [];
        }

        $story = $this->config->baseStoryFor($this->config->settingsFor($activity->id));
        $mayRead = $story !== null && $this->stories->canRead($viewerId > 0 ? $viewerId : null, $story->id);

        $userIds = [];
        foreach ($planning->chapters as $state) {
            array_push($userIds, ...$state->writerIds);
        }
        $profiles = $userIds === [] ? [] : $this->profiles->getPublicProfiles(array_values(array_unique($userIds)));

        $views = [];
        foreach ($planning->chapters as $state) {
            $names = [];
            foreach ($state->writerIds as $id) {
                if (isset($profiles[$id])) {
                    $names[] = $profiles[$id]->display_name;
                }
            }

            $showPublished = $mayRead && $state->status === PlannedChapterStatus::Published && $state->story !== null;
            $showDraft = $isManager && $story !== null && ! $state->isPublished && $state->story !== null;

            $views[] = new PlannedChapterView(
                number: $state->number,
                plumes: $names,
                writingEndsAt: $state->chapter->writing_ends_at,
                publishesAt: $state->chapter->publishes_at,
                status: $state->status,
                mine: in_array($viewerId, $state->writerIds, true),
                title: $showPublished ? $state->story->title : null,
                url: $showPublished ? route('chapters.show', ['storySlug' => $story->slug, 'chapterSlug' => $state->story->slug]) : null,
                draftUrl: $showDraft ? route('chapters.show', ['storySlug' => $story->slug, 'chapterSlug' => $state->story->slug]) : null,
                noPlume: $isManager && $state->isInTurn && $state->writerIds === [],
                isPublished: $state->isPublished,
            );
        }

        return $views;
    }
}
