<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story activity date guard', function () {

    it('refuses an end before a planned publication', function () {
        $cs = createCollaborativeStory($this);
        planChapter($cs, ['writing_ends_at' => now()->addDays(8), 'publishes_at' => now()->addDays(10)]);
        $before = activityAndSettingsRows($cs->id);

        updateCollaborativeStory($this, $cs, moderator($this), extra: ['active_ends_at' => now()->addDays(9)->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('active_ends_at');
        expect(activityAndSettingsRows($cs->id))->toEqual($before);

        updateCollaborativeStory($this, $cs, moderator($this), extra: ['active_ends_at' => now()->addDays(11)->format('Y-m-d\TH:i')])
            ->assertSessionHasNoErrors();
    });

    it('refuses an archiving before a planned publication', function () {
        $cs = createCollaborativeStory($this);
        planChapter($cs, ['writing_ends_at' => now()->addDays(8), 'publishes_at' => now()->addDays(10)]);

        updateCollaborativeStory($this, $cs, moderator($this), extra: ['archived_at' => now()->addDays(9)->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('archived_at');
    });

    it('refuses a start after a planned deadline', function () {
        $cs = createCollaborativeStory($this);
        planChapter($cs, ['writing_ends_at' => now()->addDays(8), 'publishes_at' => now()->addDays(10)]);

        updateCollaborativeStory($this, $cs, moderator($this), extra: ['active_starts_at' => now()->addDays(9)->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('active_starts_at');
        expect($cs->activity->fresh()->active_starts_at->equalTo($cs->activity->active_starts_at))->toBeTrue();
    });

    it('reads the planning and the settings row with a lock, the form having read the activity first', function () {
        $cs = createCollaborativeStory($this, [
            'preview_starts_at' => now()->subDays(20),
            'active_starts_at' => now()->subDays(15),
            'active_ends_at' => now()->subDay(),
        ]);
        planChapter($cs, ['writing_ends_at' => now()->addDays(8), 'publishes_at' => now()->addDays(10)]);
        $seen = spyLockedReads();

        updateCollaborativeStory($this, $cs, moderator($this), extra: ['active_ends_at' => now()->addDays(11)->format('Y-m-d\TH:i')])
            ->assertSessionHasNoErrors();

        // The observer's reads: one planning read and one settings read (reopening), both locked.
        expect($seen->reads)->toContain(true)->not->toContain(false);
        expect($seen->settings)->toContain(true);
    });

    it('ignores published chapters', function () {
        $cs = createCollaborativeStory($this);
        publishedPlannedChapter($this, $cs, ['writing_ends_at' => now()->addDays(8), 'publishes_at' => now()->addDays(10)]);

        updateCollaborativeStory($this, $cs, moderator($this), extra: [
            'active_starts_at' => now()->addDays(9)->format('Y-m-d\TH:i'),
            'active_ends_at' => now()->addDays(9)->addHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
    });

    it('does not concern other activity types', function () {
        $id = createActivity($this, overrides: [
            'activity_type' => 'jardino',
            'preview_starts_at' => now()->subDay(),
            'active_starts_at' => now()->addDays(7),
            'active_ends_at' => now()->addDays(14),
        ]);
        $other = createCollaborativeStory($this);
        planChapter($other, ['publishes_at' => now()->addDays(13)]);
        $activity = Activity::findOrFail($id);

        $activity->active_ends_at = now()->addDays(8);
        $activity->save();

        expect($activity->fresh()->active_ends_at->isBefore(now()->addDays(9)))->toBeTrue()
            ->and(CollaborativeStoryRegistration::ACTIVITY_TYPE)->not->toBe($activity->activity_type);
    });
});
