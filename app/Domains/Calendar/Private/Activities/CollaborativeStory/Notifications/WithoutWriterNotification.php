<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications;

use App\Domains\Notification\Public\Contracts\NotificationContent;

/**
 * « Le chapitre n'a plus de plume » (N6), to the activity's creator. It never names
 * the person who left.
 */
class WithoutWriterNotification implements NotificationContent
{
    /** @param list<int> $numbers */
    public function __construct(
        public readonly string $activityName,
        public readonly int $activityId,
        public readonly array $numbers,
    ) {
    }

    public static function type(): string
    {
        return 'calendar.collaborative_story.without_writer';
    }

    public function toData(): array
    {
        return [
            'activity_name' => $this->activityName,
            'activity_id' => $this->activityId,
            'numbers' => $this->numbers,
        ];
    }

    public static function fromData(array $data): static
    {
        return new static(
            activityName: (string) ($data['activity_name'] ?? ''),
            activityId: (int) ($data['activity_id'] ?? 0),
            numbers: array_values(array_map('intval', (array) ($data['numbers'] ?? []))),
        );
    }

    public function display(): string
    {
        $lang = 'collaborative-story::collaborative-story.notification.';
        $url = $this->activityId > 0 ? route('calendar.admin.activities.edit', $this->activityId) : '';

        $numbers = array_map('strval', $this->numbers);
        $last = array_pop($numbers);
        $list = $numbers === [] ? (string) $last : implode(', ', $numbers) . __($lang . 'list_and') . $last;

        return trans_choice($lang . 'without_writer.display', count($this->numbers), [
            'numbers' => $list,
            'activity_name' => e($this->activityName),
            'activity_url' => $url,
        ]);
    }
}
