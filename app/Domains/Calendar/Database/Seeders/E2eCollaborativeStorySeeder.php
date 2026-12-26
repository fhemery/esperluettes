<?php

namespace App\Domains\Calendar\Database\Seeders;

use App\Domains\Auth\Database\Seeders\E2eAccountsSeeder;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Config\Public\Services\ConfigParameterService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Four *Écriture collaborative* activities for the E2E environment, mirrored in
 * `e2e/support/fixtures.ts`. `author` is set as the site's « Le Jardin » account and their
 * public story is the base story. `confirmed` is the reader every spec drives.
 *
 * Sign-up state comes from the clock alone, so each state needs its own activity.
 * Settings rows are written directly: `CalendarPublicApi::create()` does not.
 */
class E2eCollaborativeStorySeeder extends Seeder
{
    /** Open, `confirmed` not signed up — the join form. */
    public const OPEN_SLUG = 'ecriture-collaborative-ouverte';
    /** Open, `confirmed` signed up — edit form and withdrawal. */
    public const JOINED_SLUG = 'ecriture-collaborative-inscrit';
    /** Deadline passed, `confirmed` signed up — read-only. */
    public const CLOSED_SLUG = 'ecriture-collaborative-close';
    /** Open, no story attached — « to be announced ». */
    public const NO_STORY_SLUG = 'ecriture-collaborative-sans-histoire';

    /** `author` and `admin` availability, listed on the edit page of the open activity. */
    public const AUTHOR_AVAILABILITY = 'Disponible le week-end';
    public const CONFIRMED_AVAILABILITY = 'Plutôt le soir';

    /** Slug of the public story of `author` used as base story (E2eStorySeeder story 1). */
    private const BASE_STORY_SLUG = 'histoire-e2e-1';

    public function run(): void
    {
        if (Activity::where('slug', self::OPEN_SLUG)->exists()) {
            return;
        }

        $users = DB::table('users')
            ->where('email', 'like', '%@e2e.test')
            ->pluck('id', 'email')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (! isset($users[E2eAccountsSeeder::CONFIRMED_EMAIL])) {
            $this->command?->warn('E2e accounts missing. Run E2eAccountsSeeder first.');
            return;
        }

        $confirmed = $users[E2eAccountsSeeder::CONFIRMED_EMAIL];
        $author = $users[E2eAccountsSeeder::AUTHOR_EMAIL];
        $admin = $users[E2eAccountsSeeder::ADMIN_EMAIL];
        $storyId = DB::table('stories')->where('slug', self::BASE_STORY_SLUG)->value('id');

        $dates = [
            'preview_starts_at' => now()->subDays(2),
            'active_starts_at' => now()->addDays(10),
            'active_ends_at' => now()->addDays(30),
        ];
        $story = $storyId ? ['base_story_id' => (int) $storyId, 'base_story_owner_id' => $author] : [];

        $this->designateGarden($admin, $author);

        $open = $this->activity(self::OPEN_SLUG, 'Écriture collaborative — inscriptions ouvertes', $admin, $dates,
            ['registration_ends_at' => now()->addDays(5)] + $story);
        $this->join($open, $author, self::AUTHOR_AVAILABILITY);

        $joined = $this->activity(self::JOINED_SLUG, 'Écriture collaborative — déjà inscrit', $admin, $dates,
            ['registration_ends_at' => now()->addDays(5)] + $story);
        $this->join($joined, $confirmed, self::CONFIRMED_AVAILABILITY);
        $this->join($joined, $author, self::AUTHOR_AVAILABILITY);

        $closed = $this->activity(self::CLOSED_SLUG, 'Écriture collaborative — inscriptions closes', $admin, $dates,
            ['registration_ends_at' => now()->subDay()] + $story);
        $this->join($closed, $confirmed, self::CONFIRMED_AVAILABILITY);

        $this->activity(self::NO_STORY_SLUG, 'Écriture collaborative — histoire à annoncer', $admin, $dates,
            ['registration_ends_at' => now()->addDays(5)]);
    }

    /** The site parameter only an admin may set: act as `admin` for that one write. */
    private function designateGarden(int $admin, int $garden): void
    {
        Auth::onceUsingId($admin);
        app(ConfigParameterService::class)->setParameterValue(
            CollaborativeStoryConfigService::GARDEN_PARAMETER,
            CollaborativeStoryConfigService::CONFIG_DOMAIN,
            $garden,
        );
        Auth::forgetUser();
    }

    private function activity(string $slug, string $name, int $creator, array $dates, array $settings): Activity
    {
        $activity = Activity::create(array_merge([
            'name' => $name,
            'slug' => $slug,
            'description' => '<p>Écrivons une histoire à plusieurs mains.</p>',
            'activity_type' => CollaborativeStoryRegistration::ACTIVITY_TYPE,
            'role_restrictions' => [Roles::USER_CONFIRMED, Roles::MODERATOR, Roles::ADMIN],
            'created_by_user_id' => $creator,
        ], $dates));

        CollaborativeStorySettings::create(['activity_id' => $activity->id] + $settings);

        return $activity;
    }

    private function join(Activity $activity, int $userId, string $availability): void
    {
        CollaborativeStoryParticipant::create([
            'activity_id' => $activity->id,
            'user_id' => $userId,
            'availability' => $availability,
        ]);
    }
}
