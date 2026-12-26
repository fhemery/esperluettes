<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Story\Private\Models\Chapter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Automatic publication: mise en service', function () {

    it('keeps dates already past at the release manual, then and later', function () {
        $w = dueChapter($this);
        releaseAutomaticPublication();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse();

        $this->travel(1)->weeks();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    });

    it('holds the following chapters behind a manual one', function () {
        $w = dueChapter($this);
        $second = nextPlannedDraft($this, $w, [
            'writing_ends_at' => now()->addMinutes(30)->startOfMinute(),
            'publishes_at' => now()->addHour()->startOfMinute(),
        ], [$w->alice->id]);
        releaseAutomaticPublication();
        $this->travel(2)->hours();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED)
            ->and(plannedStoryStatus($second))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    });

    it('publishes a chapter planned before the release for a date after it', function () {
        $w = dueChapter($this);
        $w->planned->update(['publishes_at' => now()->addHour()->startOfMinute()]);
        releaseAutomaticPublication();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse();

        $this->travel(2)->hours();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED);
    });

    it('publishes a manual chapter at the new date given to it', function () {
        $w = dueChapter($this);
        releaseAutomaticPublication();
        $this->travel(1)->minutes();

        savePlanning($w->cs, [
            $w->planned->id => planningRow($w->planned->fresh()->writing_ends_at, now()->addHour()->startOfMinute(), [$w->alice->id]),
        ]);
        $this->travel(2)->hours();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED);
    });

    it('keeps a date equal to the release moment manual', function () {
        $this->freezeSecond();
        $w = dueChapter($this);
        $w->planned->update(['publishes_at' => now()]);
        releaseAutomaticPublication();

        expect(CollaborativeStorySettings::query()->where('activity_id', $w->cs->id)->first()->automatic_after->equalTo($w->planned->fresh()->publishes_at))->toBeTrue();

        $this->travel(1)->minutes();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    });

    it('leaves activities created after the release automatic', function () {
        releaseAutomaticPublication();
        $w = dueChapter($this);

        expect(CollaborativeStorySettings::query()->where('activity_id', $w->cs->id)->value('automatic_after'))->toBeNull()
            ->and(autoPublisher()->publishDue($w->cs->id))->toBeTrue();
    });

    it('marks every existing row and leaves updated_at alone', function () {
        $w = dueChapter($this);
        $updatedAt = DB::table('calendar_collaborative_story_settings')->where('activity_id', $w->cs->id)->value('updated_at');
        $this->travel(1)->hours();
        releaseAutomaticPublication();

        $row = DB::table('calendar_collaborative_story_settings')->where('activity_id', $w->cs->id)->first();
        expect($row->automatic_after)->not->toBeNull()
            ->and($row->updated_at)->toBe($updatedAt);
    });

    it('keeps the moment when the activity settings are saved', function () {
        $w = dueChapter($this);
        releaseAutomaticPublication();
        $moment = DB::table('calendar_collaborative_story_settings')->where('activity_id', $w->cs->id)->value('automatic_after');
        $this->travel(1)->hours();

        updateCollaborativeStory($this, $w->cs, admin($this))->assertSessionHasNoErrors();

        expect(DB::table('calendar_collaborative_story_settings')->where('activity_id', $w->cs->id)->value('automatic_after'))->toBe($moment);
    });

    it('publishes nothing while the column does not exist', function () {
        $w = dueChapter($this);
        automaticAfterMigration()->down();
        expect(Schema::hasColumn('calendar_collaborative_story_settings', 'automatic_after'))->toBeFalse();

        try {
            autoPublisher()->publishDue($w->cs->id);
        } catch (QueryException) {
            // MySQL refuses the unknown column: nothing published either.
        }

        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);
        automaticAfterMigration()->up();
    });
});
