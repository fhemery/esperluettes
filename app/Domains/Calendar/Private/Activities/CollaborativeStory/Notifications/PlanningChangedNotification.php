<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications;

use App\Domains\Notification\Public\Contracts\NotificationContent;

/**
 * « Le planning a changé pour vous » (N1): one per person and planning save, one line
 * per chapter. Carries the chapter numbers and nothing else of the chapters: no text,
 * note or availability. Everything stored is escaped on display, the list prints HTML.
 */
class PlanningChangedNotification implements NotificationContent
{
    /** @param list<array{kind: string, number: int}> $changes */
    public function __construct(
        public readonly string $activityName,
        public readonly string $activitySlug,
        public readonly array $changes,
    ) {
    }

    public static function type(): string
    {
        return 'calendar.collaborative_story.planning_changed';
    }

    public function toData(): array
    {
        return [
            'activity_name' => $this->activityName,
            'activity_slug' => $this->activitySlug,
            'changes' => $this->changes,
        ];
    }

    public static function fromData(array $data): static
    {
        $changes = [];
        foreach ((array) ($data['changes'] ?? []) as $change) {
            $changes[] = ['kind' => (string) ($change['kind'] ?? ''), 'number' => (int) ($change['number'] ?? 0)];
        }

        return new static(
            activityName: (string) ($data['activity_name'] ?? ''),
            activitySlug: (string) ($data['activity_slug'] ?? ''),
            changes: $changes,
        );
    }

    public function display(): string
    {
        $url = $this->activitySlug !== '' ? route('calendar.activities.show', $this->activitySlug) : '';
        $lang = 'collaborative-story::collaborative-story.notification.planning_changed.';

        $lines = [__($lang . 'display', ['activity_name' => e($this->activityName), 'activity_url' => $url])];
        foreach ($this->changes as $change) {
            if (in_array($change['kind'], ['added', 'removed', 'dates', 'withdrawn'], true)) {
                $lines[] = __($lang . 'line.' . $change['kind'], ['number' => $change['number']]);
            }
        }

        return implode('<br>', $lines);
    }
}
