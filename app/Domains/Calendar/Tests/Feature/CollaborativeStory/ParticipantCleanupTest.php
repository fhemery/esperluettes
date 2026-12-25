<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Events\UserDeactivated;
use App\Domains\Auth\Public\Events\UserDeleted;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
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
});
