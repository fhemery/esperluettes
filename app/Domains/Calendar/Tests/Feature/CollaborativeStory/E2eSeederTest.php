<?php

declare(strict_types=1);

use App\Domains\Auth\Database\Seeders\E2eAccountsSeeder;
use App\Domains\Calendar\Database\Seeders\E2eCollaborativeStorySeeder;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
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
        expect($counts[0])->toBe(4);
        expect(CollaborativeStorySettings::whereNotNull('base_story_id')->count())->toBe(3);
        expect(app(CollaborativeStoryConfigService::class)->gardenUserId())
            ->toBe((int) DB::table('users')->where('email', E2eAccountsSeeder::AUTHOR_EMAIL)->value('id'));
    });
});
