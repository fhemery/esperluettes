<?php

declare(strict_types=1);

use App\Domains\Auth\Database\Seeders\E2eAccountsSeeder;
use App\Domains\Calendar\Database\Seeders\E2eCollaborativeStorySeeder;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryWritingService;
use App\Domains\Profile\Database\Seeders\E2eProfilesSeeder;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story e2e seeder', function () {

    it('runs twice without duplicates and attaches the base story', function () {
        $this->seed(E2eAccountsSeeder::class);
        // E2eStorySeeder needs story reference data: stand in for its story 1.
        publicStory('Histoire E2E', (int) DB::table('users')->where('email', E2eAccountsSeeder::AUTHOR_EMAIL)->value('id'), ['slug' => 'histoire-e2e-1']);

        $this->seed(E2eCollaborativeStorySeeder::class);
        $counts = [Activity::count(), CollaborativeStorySettings::count(), CollaborativeStoryParticipant::count()];
        $this->seed(E2eCollaborativeStorySeeder::class);

        expect([Activity::count(), CollaborativeStorySettings::count(), CollaborativeStoryParticipant::count()])->toBe($counts);
        expect($counts[0])->toBe(6);
        expect(CollaborativeStorySettings::whereNotNull('base_story_id')->count())->toBe(5);
        expect(app(CollaborativeStoryConfigService::class)->gardenUserId())
            ->toBe((int) DB::table('users')->where('email', E2eAccountsSeeder::AUTHOR_EMAIL)->value('id'));
    });

    it('seeds two active activities with a planning on their own stories', function () {
        $this->seed(E2eAccountsSeeder::class);
        publicStory('Histoire E2E', (int) DB::table('users')->where('email', E2eAccountsSeeder::AUTHOR_EMAIL)->value('id'), ['slug' => 'histoire-e2e-1']);
        $this->seed(E2eCollaborativeStorySeeder::class);

        $read = function (string $slug) {
            $activity = Activity::where('slug', $slug)->firstOrFail();

            return readPlanning((object) ['id' => $activity->id, 'activity' => $activity])->chapters;
        };
        $confirmed = (int) DB::table('users')->where('email', E2eAccountsSeeder::CONFIRMED_EMAIL)->value('id');

        $turn = $read(E2eCollaborativeStorySeeder::TURN_SLUG);
        expect($turn[0]->isInTurn)->toBeTrue()->and($turn[0]->hasText)->toBeFalse()
            ->and($turn[0]->writerIds)->toBe([$confirmed]);

        $done = $read(E2eCollaborativeStorySeeder::PUBLISHED_SLUG);
        expect($done[0]->isPublished)->toBeTrue()
            ->and($done[1]->hasText)->toBeTrue()->and($done[1]->isInTurn)->toBeTrue()
            ->and($done[2]->writerIds)->toBe([]);

        $storyIds = CollaborativeStorySettings::whereIn('activity_id', Activity::whereIn('slug', [
            E2eCollaborativeStorySeeder::TURN_SLUG, E2eCollaborativeStorySeeder::PUBLISHED_SLUG,
        ])->pluck('id'))->pluck('base_story_id');
        expect($storyIds->unique()->count())->toBe(2)->and($storyIds->contains(1))->toBeFalse();
    });

    it('leaves nothing due', function () {
        $this->seed(E2eAccountsSeeder::class);
        publicStory('Histoire E2E', (int) DB::table('users')->where('email', E2eAccountsSeeder::AUTHOR_EMAIL)->value('id'), ['slug' => 'histoire-e2e-1']);
        $this->seed(E2eCollaborativeStorySeeder::class);

        foreach (Activity::pluck('id') as $id) {
            expect(autoPublisher()->publishDue((int) $id))->toBeFalse();
        }
    });

    it('sends no notification on the first run', function () {
        $this->seed(E2eAccountsSeeder::class);
        // The plumes must be able to receive: their profiles, as the full e2e seed makes them.
        $this->seed(E2eProfilesSeeder::class);
        publicStory('Histoire E2E', (int) DB::table('users')->where('email', E2eAccountsSeeder::AUTHOR_EMAIL)->value('id'), ['slug' => 'histoire-e2e-1']);
        $this->seed(E2eCollaborativeStorySeeder::class);
        $turn = Activity::where('slug', E2eCollaborativeStorySeeder::TURN_SLUG)->firstOrFail();
        expect(app(CollaborativeStoryWritingService::class)->panelFor($turn, (int) DB::table('users')->where('email', E2eAccountsSeeder::CONFIRMED_EMAIL)->value('id')))->not->toBeNull()->refusal->toBeNull();

        runCollaborativeStoryCommand();

        expect(anyCollaborativeNotificationCount())->toBe(0);
    });
});
