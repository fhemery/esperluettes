<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function isCollaborativeStoryOpen(int $id): bool
{
    return app(CollaborativeStoryConfigService::class)->isRegistrationOpen(Activity::findOrFail($id));
}

describe('Collaborative story sign-up window', function () {

    it('is open in preview and in active before the deadline', function () {
        $preview = createCollaborativeStory($this);
        $active = createCollaborativeStory($this, [
            'name' => 'Active',
            'preview_starts_at' => now()->subDays(2),
            'active_starts_at' => now()->subDay(),
            'active_ends_at' => now()->addDays(14),
        ], ['registration_ends_at' => now()->addDays(3)]);

        expect(isCollaborativeStoryOpen($preview->id))->toBeTrue()
            ->and(isCollaborativeStoryOpen($active->id))->toBeTrue();
    });

    it('is closed at the deadline, when ended, and without a settings row', function () {
        $past = createCollaborativeStory($this, settings: ['registration_ends_at' => now()->subSecond()]);
        $ended = createCollaborativeStory($this, [
            'name' => 'Ended',
            'preview_starts_at' => now()->subDays(5),
            'active_starts_at' => now()->subDays(4),
            'active_ends_at' => now()->subHour(),
        ], ['registration_ends_at' => now()->addDay()]);
        $none = createCollaborativeStory($this, ['name' => 'None']);
        CollaborativeStorySettings::query()->where('activity_id', $none->id)->delete();

        expect(isCollaborativeStoryOpen($past->id))->toBeFalse()
            ->and(isCollaborativeStoryOpen($ended->id))->toBeFalse()
            ->and(isCollaborativeStoryOpen($none->id))->toBeFalse();
    });
});
