<?php

namespace App\Domains\Calendar\Database\Seeders;

use App\Domains\Auth\Database\Seeders\E2eAccountsSeeder;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Config\Public\Services\ConfigParameterService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Six *Écriture collaborative* activities for the E2E environment, mirrored in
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
    /** Active, own story, chapter 1 in turn without text, `confirmed` its plume. */
    public const TURN_SLUG = 'ecriture-collaborative-chapitre-en-cours';
    /** Active, own story, chapter 1 published, 2 written, 3 without plume. */
    public const PUBLISHED_SLUG = 'ecriture-collaborative-chapitre-publie';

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

        $this->seedPlannedActivities($admin, $author, $confirmed);
    }

    /**
     * Two active activities on their own new stories of `author`, `confirmed` being a plume.
     * Stories take free ids: the pinned ones of E2eStorySeeder are left alone.
     */
    private function seedPlannedActivities(int $admin, int $author, int $confirmed): void
    {
        $template = DB::table('stories')->where('slug', self::BASE_STORY_SLUG)->first();
        if ($template === null) {
            return;
        }

        $dates = [
            'preview_starts_at' => now()->subDays(10),
            'active_starts_at' => now()->subDays(5),
            'active_ends_at' => now()->addDays(40),
        ];

        // Chapter 1 in turn, nobody has written yet.
        $turn = $this->activity(self::TURN_SLUG, 'Écriture collaborative — chapitre en cours', $admin, $dates,
            ['registration_ends_at' => now()->subDays(6)] + $this->ownStory($template, $author, 'Histoire collaborative en cours'));
        $this->join($turn, $confirmed, self::CONFIRMED_AVAILABILITY);
        $this->join($turn, $author, self::AUTHOR_AVAILABILITY);
        $open = $this->plan($turn, 1, [$confirmed], 2, 4);
        // Already open: its plume is seeded as told, as the release migration marks such a chapter.
        DB::table('calendar_collaborative_story_chapter_writers')
            ->where('planned_chapter_id', $open->id)
            ->update(['opening_notified_at' => now()]);
        $this->plan($turn, 2, [$author], 6, 8);

        // Chapter 1 published, chapter 2 written, chapter 3 without plume.
        $done = $this->activity(self::PUBLISHED_SLUG, 'Écriture collaborative — premier chapitre publié', $admin, $dates,
            ['registration_ends_at' => now()->subDays(6)] + ($settings = $this->ownStory($template, $author, 'Histoire collaborative avancée')));
        $this->join($done, $confirmed, self::CONFIRMED_AVAILABILITY);
        $this->join($done, $author, self::AUTHOR_AVAILABILITY);
        $storyId = (int) $settings['base_story_id'];
        $first = $this->plan($done, 1, [$confirmed], -3, -2);
        $first->update(['chapter_id' => $this->chapter($storyId, 1, true), 'published_at' => now()->subDays(2)]);
        $second = $this->plan($done, 2, [$author], -1, 5);
        $second->update(['chapter_id' => $this->chapter($storyId, 2, false)]);
        $this->plan($done, 3, [], 8, 10);
    }

    /** A public story of `$author` with its own id; returns the settings that attach it. */
    private function ownStory(object $template, int $author, string $title): array
    {
        $row = (array) $template;
        unset($row['id']);
        $id = (int) DB::table('stories')->insertGetId(array_merge($row, [
            'title' => $title,
            'slug' => 'tmp-' . uniqid(),
            'last_chapter_published_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        DB::table('stories')->where('id', $id)->update(['slug' => 'histoire-collaborative-' . $id]);
        DB::table('story_collaborators')->insert([
            'story_id' => $id,
            'user_id' => $author,
            'role' => 'author',
            'invited_by_user_id' => $author,
            'invited_at' => now(),
            'accepted_at' => now(),
        ]);

        return ['base_story_id' => $id, 'base_story_owner_id' => $author];
    }

    private function chapter(int $storyId, int $order, bool $published): int
    {
        $id = (int) DB::table('story_chapters')->insertGetId([
            'story_id' => $storyId,
            'title' => 'Chapitre ' . $order,
            'slug' => 'tmp-' . uniqid(),
            'content' => '<p>Un texte écrit à plusieurs mains.</p>',
            'sort_order' => $order,
            'status' => $published ? 'published' : 'not_published',
            'first_published_at' => $published ? now()->subDays(2) : null,
            'word_count' => 7,
            'character_count' => 38,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('story_chapters')->where('id', $id)->update(['slug' => 'chapitre-collaboratif-' . $id]);
        if ($published) {
            DB::table('stories')->where('id', $storyId)->update(['last_chapter_published_at' => now()->subDays(2)]);
        }

        return $id;
    }

    /** @param list<int> $writers */
    private function plan(Activity $activity, int $position, array $writers, int $endsInDays, int $publishesInDays): PlannedChapter
    {
        $chapter = PlannedChapter::create([
            'activity_id' => $activity->id,
            'position' => $position,
            'writing_ends_at' => now()->addDays($endsInDays)->startOfMinute(),
            'publishes_at' => now()->addDays($publishesInDays)->startOfMinute(),
        ]);
        foreach ($writers as $userId) {
            PlannedChapterWriter::create(['planned_chapter_id' => $chapter->id, 'user_id' => $userId]);
        }

        return $chapter;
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
