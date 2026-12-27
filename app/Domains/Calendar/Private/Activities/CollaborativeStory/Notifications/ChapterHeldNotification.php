<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications;

use App\Domains\Notification\Public\Contracts\NotificationContent;

/**
 * « Le chapitre n'a pas été publié à la date prévue » (N5), to the activity's creator,
 * once per chapter and publication date. `reason`: `text`, `writer` or `both`.
 */
class ChapterHeldNotification implements NotificationContent
{
    public const REASONS = ['text', 'writer', 'both'];

    public function __construct(
        public readonly string $activityName,
        public readonly int $activityId,
        public readonly int $number,
        public readonly string $reason,
    ) {
    }

    public static function type(): string
    {
        return 'calendar.collaborative_story.chapter_held';
    }

    public function toData(): array
    {
        return [
            'activity_name' => $this->activityName,
            'activity_id' => $this->activityId,
            'number' => $this->number,
            'reason' => $this->reason,
        ];
    }

    public static function fromData(array $data): static
    {
        return new static(
            activityName: (string) ($data['activity_name'] ?? ''),
            activityId: (int) ($data['activity_id'] ?? 0),
            number: (int) ($data['number'] ?? 0),
            reason: (string) ($data['reason'] ?? ''),
        );
    }

    public function display(): string
    {
        $lang = 'collaborative-story::collaborative-story.notification.chapter_held.';
        $reason = in_array($this->reason, self::REASONS, true) ? $this->reason : 'both';

        return __($lang . 'display', [
            'number' => $this->number,
            'activity_name' => e($this->activityName),
            'activity_url' => $this->activityId > 0 ? route('calendar.admin.activities.edit', $this->activityId) : '',
            'reason' => __($lang . 'reason.' . $reason),
        ]);
    }
}
