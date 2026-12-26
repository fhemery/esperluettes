<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Events\UserDeactivated;
use App\Domains\Auth\Public\Events\UserDeleted;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story participant cleanup', function () {

    it('a deactivated or deleted user is removed from every collaborative activity, others stay', function (string $event) {
        $first = createCollaborativeStory($this, ['name' => 'Première']);
        $second = createCollaborativeStory($this, ['name' => 'Seconde']);
        $alice = alice($this);
        $bob = bob($this);
        joinCollaborativeStory($first->id, $alice->id);
        joinCollaborativeStory($second->id, $alice->id);
        joinCollaborativeStory($first->id, $bob->id);

        dispatchEvent(new $event($alice->id));

        expect(CollaborativeStoryParticipant::query()->where('user_id', $alice->id)->count())->toBe(0);
        expect(CollaborativeStoryParticipant::query()->where('user_id', $bob->id)->count())->toBe(1);
    })->with([UserDeactivated::class, UserDeleted::class]);

    it('unassigns a withdrawn, deactivated or deleted member from unpublished chapters only', function (string $how) {
        $cs = createCollaborativeStory($this, ['name' => 'Première']);
        $other = createCollaborativeStory($this, ['name' => 'Seconde']);
        $alice = alice($this);
        $bob = bob($this);
        joinCollaborativeStory($cs->id, $alice->id);
        joinCollaborativeStory($cs->id, $bob->id);
        joinCollaborativeStory($other->id, $alice->id);
        $published = publishedPlannedChapter($this, $cs, [], [$alice->id, $bob->id]);
        $draft = planChapter($cs, [], [$alice->id, $bob->id]);
        $elsewhere = planChapter($other, [], [$alice->id]);

        match ($how) {
            'leave' => $this->actingAs($alice)->delete(route('collaborative-story.participants.destroy', $cs->id))->assertRedirect(),
            default => dispatchEvent(new $how($alice->id)),
        };

        $writers = fn (PlannedChapter $c) => $c->writers()->pluck('user_id')->all();
        expect($writers($published))->toEqualCanonicalizing([$alice->id, $bob->id])
            ->and($writers($draft))->toBe([$bob->id]);
        // Leaving one activity keeps the other; losing the account loses both.
        expect($writers($elsewhere))->toBe($how === 'leave' ? [$alice->id] : []);
    })->with(['leave', UserDeactivated::class, UserDeleted::class]);

    it('locks the activity as the first query of the withdrawal, even with no chapter', function (string $how) {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);
        $queries = firstTransactionQueries();

        match ($how) {
            'leave' => $this->actingAs($alice)->delete(route('collaborative-story.participants.destroy', $cs->id))->assertRedirect(),
            default => dispatchEvent(new $how($alice->id)),
        };

        expect($queries())->not->toBeEmpty()
            ->and($queries()[0])->toContain('calendar_activities');
        expect(CollaborativeStoryParticipant::query()->where('user_id', $alice->id)->exists())->toBeFalse();
    })->with(['leave', UserDeactivated::class, UserDeleted::class]);
});
