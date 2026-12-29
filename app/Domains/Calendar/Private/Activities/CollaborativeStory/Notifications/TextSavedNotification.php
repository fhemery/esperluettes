<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications;

use App\Domains\Notification\Public\Contracts\NotificationContent;

/**
 * « {pseudo} a enregistré le texte du chapitre n » (N3), to the other plumes of the
 * chapter. Carries the number and the pseudonym only: no title, text or note.
 */
class TextSavedNotification implements NotificationContent
{
    public function __construct(
        public readonly string $activityName,
        public readonly string $activitySlug,
        public readonly int $number,
        public readonly string $writerName,
    ) {
    }

    public static function type(): string
    {
        return 'calendar.collaborative_story.text_saved';
    }

    public function toData(): array
    {
        return [
            'activity_name' => $this->activityName,
            'activity_slug' => $this->activitySlug,
            'number' => $this->number,
            'writer_name' => $this->writerName,
        ];
    }

    public static function fromData(array $data): static
    {
        return new static(
            activityName: (string) ($data['activity_name'] ?? ''),
            activitySlug: (string) ($data['activity_slug'] ?? ''),
            number: (int) ($data['number'] ?? 0),
            writerName: (string) ($data['writer_name'] ?? ''),
        );
    }

    public function display(): string
    {
        return __('collaborative-story::collaborative-story.notification.text_saved.display', [
            'writer_name' => e($this->writerName),
            'number' => $this->number,
            'activity_name' => e($this->activityName),
            'activity_url' => $this->activitySlug !== '' ? route('calendar.activities.show', $this->activitySlug) : '',
        ]);
    }
}
