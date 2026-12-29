<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications;

use App\Domains\Notification\Public\Contracts\NotificationContent;

/**
 * « Le chapitre n, dont vous êtes plume, est publié » (N4). A plume who cannot read the
 * story gets no title and no chapter link (the three story fields empty); an archived
 * activity has no page, so its slug is empty and its name is plain text.
 */
class PlannedChapterPublishedNotification implements NotificationContent
{
    public function __construct(
        public readonly string $activityName,
        public readonly string $activitySlug,
        public readonly int $number,
        public readonly string $chapterTitle,
        public readonly string $storySlug,
        public readonly string $chapterSlug,
    ) {
    }

    public static function type(): string
    {
        return 'calendar.collaborative_story.chapter_published';
    }

    public function toData(): array
    {
        return [
            'activity_name' => $this->activityName,
            'activity_slug' => $this->activitySlug,
            'number' => $this->number,
            'chapter_title' => $this->chapterTitle,
            'story_slug' => $this->storySlug,
            'chapter_slug' => $this->chapterSlug,
        ];
    }

    public static function fromData(array $data): static
    {
        return new static(
            activityName: (string) ($data['activity_name'] ?? ''),
            activitySlug: (string) ($data['activity_slug'] ?? ''),
            number: (int) ($data['number'] ?? 0),
            chapterTitle: (string) ($data['chapter_title'] ?? ''),
            storySlug: (string) ($data['story_slug'] ?? ''),
            chapterSlug: (string) ($data['chapter_slug'] ?? ''),
        );
    }

    public function display(): string
    {
        $lang = 'collaborative-story::collaborative-story.notification.chapter_published.';
        $name = e($this->activityName);
        $activity = $this->activitySlug !== ''
            ? '<a href="' . route('calendar.activities.show', $this->activitySlug) . '">' . $name . '</a>'
            : $name;

        $readable = $this->storySlug !== '' && $this->chapterSlug !== '';
        if (! $readable) {
            return __($lang . 'display_no_title', ['number' => $this->number, 'activity' => $activity]);
        }

        return __($lang . 'display', [
            'number' => $this->number,
            'activity' => $activity,
            'chapter_title' => e($this->chapterTitle),
            'chapter_url' => route('chapters.show', ['storySlug' => $this->storySlug, 'chapterSlug' => $this->chapterSlug]),
        ]);
    }
}
