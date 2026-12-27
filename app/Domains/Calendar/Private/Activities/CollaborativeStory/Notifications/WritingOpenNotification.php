<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications;

use App\Domains\Notification\Public\Contracts\NotificationContent;

/**
 * « Vous pouvez écrire le chapitre » (N2), to the plumes of the chapter whose writing
 * opened. Sent by the 5-minute command only, once per assignment.
 */
class WritingOpenNotification implements NotificationContent
{
    public function __construct(
        public readonly string $activityName,
        public readonly string $activitySlug,
        public readonly int $number,
    ) {
    }

    public static function type(): string
    {
        return 'calendar.collaborative_story.writing_open';
    }

    public function toData(): array
    {
        return [
            'activity_name' => $this->activityName,
            'activity_slug' => $this->activitySlug,
            'number' => $this->number,
        ];
    }

    public static function fromData(array $data): static
    {
        return new static(
            activityName: (string) ($data['activity_name'] ?? ''),
            activitySlug: (string) ($data['activity_slug'] ?? ''),
            number: (int) ($data['number'] ?? 0),
        );
    }

    public function display(): string
    {
        return __('collaborative-story::collaborative-story.notification.writing_open.display', [
            'number' => $this->number,
            'activity_name' => e($this->activityName),
            'activity_url' => $this->activitySlug !== '' ? route('calendar.activities.show', $this->activitySlug) : '',
        ]);
    }
}
