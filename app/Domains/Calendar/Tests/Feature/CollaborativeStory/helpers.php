<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\ChapterHeldNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlannedChapterPublishedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlanningChangedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\TextSavedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WithoutWriterNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WritingOpenNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAlerts;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAutoPublisher;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryNotifier;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Listeners\RecordPlannedChapterPublication;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryParticipantService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPublicationService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryWritingService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPlanningReader;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPlanningService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\Planning;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Story\Public\Api\StoryPublicApi;
use App\Domains\Story\Public\Contracts\ChapterDraftDto;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Create a collaborative-story activity with its settings row, in PREVIEW with an
 * open sign-up window by default. `createActivity()` bypasses `persistConfig()`,
 * so the row the admin form would write is created here.
 * Returns { id, url, activity, settings }.
 */
function createCollaborativeStory(TestCase $t, array $overrides = [], array $settings = [], ?int $actorUserId = null): object
{
    $id = createActivity($t, overrides: array_merge([
        'name' => 'Écriture collaborative',
        'activity_type' => CollaborativeStoryRegistration::ACTIVITY_TYPE,
        'preview_starts_at' => now()->subDay(),
        'active_starts_at' => now()->addDays(7),
        'active_ends_at' => now()->addDays(14),
    ], $overrides), actorUserId: $actorUserId);

    $activity = Activity::findOrFail($id);

    $settingsRow = CollaborativeStorySettings::create(array_merge([
        'activity_id' => $id,
        'registration_ends_at' => now()->addDays(3),
    ], $settings));

    return (object) [
        'id' => $id,
        'url' => route('calendar.activities.show', $activity->slug),
        'activity' => $activity,
        'settings' => $settingsRow,
    ];
}

/** The activity create form payload for a collaborative-story activity. */
function collaborativeStoryFormPayload(array $overrides = [], array $config = []): array
{
    return array_merge([
        'name' => 'Écriture collaborative',
        'activity_type' => CollaborativeStoryRegistration::ACTIVITY_TYPE,
        'preview_starts_at' => '2026-09-01T10:00',
        'active_starts_at' => '2026-10-01T10:00',
        'active_ends_at' => '2026-10-15T10:00',
        'collaborative_story' => array_merge([
            'registration_ends_at' => '2026-09-20T10:00',
        ], $config),
    ], $overrides);
}

/**
 * Submit the activity edit form for `$cs` (from createCollaborativeStory) as
 * `$actor`, keeping its dates and deadline; `$config` adds panel fields and
 * `$extra` top-level fields.
 */
function updateCollaborativeStory(TestCase $t, object $cs, $actor, array $config = [], array $extra = [])
{
    $activity = $cs->activity->fresh();

    return $t->actingAs($actor)->put(route('calendar.admin.activities.update', $activity), array_merge([
        'name' => $activity->name,
        'preview_starts_at' => $activity->preview_starts_at?->format('Y-m-d\TH:i'),
        'active_starts_at' => $activity->active_starts_at?->format('Y-m-d\TH:i'),
        'active_ends_at' => $activity->active_ends_at?->format('Y-m-d\TH:i'),
        'collaborative_story' => array_merge([
            'registration_ends_at' => $cs->settings->registration_ends_at->format('Y-m-d\TH:i'),
        ], $config),
    ], $extra));
}

/** Set the site's official « Le Jardin » account (null: not defined). */
function setCollaborativeStoryGarden(?int $userId): void
{
    setParameterValue(
        CollaborativeStoryConfigService::GARDEN_PARAMETER,
        CollaborativeStoryConfigService::CONFIG_DOMAIN,
        $userId ?? 0,
    );
    Cache::forget('config_parameters:values');
}

/** Sign `$userId` up to a collaborative-story activity, bypassing the routes. */
function joinCollaborativeStory(int $activityId, int $userId, string $availability = 'Les soirs de semaine.'): CollaborativeStoryParticipant
{
    return CollaborativeStoryParticipant::create([
        'activity_id' => $activityId,
        'user_id' => $userId,
        'availability' => $availability,
    ]);
}

/** The participant row of `$userId` on the activity, if any. */
function collaborativeStoryParticipantRow(int $activityId, int $userId): ?CollaborativeStoryParticipant
{
    return CollaborativeStoryParticipant::query()
        ->where('activity_id', $activityId)
        ->where('user_id', $userId)
        ->first();
}

/**
 * Insert a planned chapter on an activity, bypassing the planning service.
 * Dates default to a valid slot inside the default active period; `$writerIds`
 * become its plumes.
 *
 * @param array<string,mixed> $attributes
 * @param list<int> $writerIds
 */
function planChapter(object $cs, array $attributes = [], array $writerIds = []): PlannedChapter
{
    $position = (int) PlannedChapter::query()->where('activity_id', $cs->id)->max('position') + 1;

    $chapter = PlannedChapter::create(array_merge([
        'activity_id' => $cs->id,
        'position' => $position,
        'writing_ends_at' => now()->addDays(7 + $position * 2)->startOfMinute(),
        'publishes_at' => now()->addDays(8 + $position * 2)->startOfMinute(),
    ], $attributes));

    foreach ($writerIds as $userId) {
        PlannedChapterWriter::create(['planned_chapter_id' => $chapter->id, 'user_id' => $userId]);
    }

    return $chapter;
}

/**
 * One row of the planning form, as the service takes it.
 *
 * @param list<int> $userIds
 * @return array{writing_ends_at: mixed, publishes_at: mixed, user_ids: list<int>}
 */
function planningRow(DateTimeInterface|string|null $ends, DateTimeInterface|string|null $publishes, array $userIds = []): array
{
    return ['writing_ends_at' => $ends, 'publishes_at' => $publishes, 'user_ids' => $userIds];
}

/** Save a planning through the service. */
function savePlanning(object $cs, array $rows, array $removedIds = [], ?int $actorId = null): void
{
    app(CollaborativeStoryPlanningService::class)->save($cs->id, $rows, $removedIds, $actorId);
}

/**
 * Run a planning save that must be refused; the messages by key, in the
 * `planning` error bag.
 *
 * @return array<string, list<string>>
 */
function planningRefusal(object $cs, array $rows, array $removedIds = []): array
{
    try {
        savePlanning($cs, $rows, $removedIds);
    } catch (ValidationException $e) {
        expect($e->errorBag)->toBe('planning');

        return $e->errors();
    }
    test()->fail('Expected the planning save to be refused.');
}

/** Every planned-chapter and writer row, to prove a refused save changed nothing. */
function planningSnapshot(int $activityId): array
{
    return [
        DB::table('calendar_collaborative_story_chapters')->where('activity_id', $activityId)->orderBy('id')->get()->all(),
        DB::table('calendar_collaborative_story_chapter_writers')->orderBy('id')->get()->all(),
    ];
}

/** An activity that is active now, for statuses that depend on the turn. */
function activeCollaborativeStory(TestCase $t): object
{
    return createCollaborativeStory($t, [
        'preview_starts_at' => now()->subDays(10),
        'active_starts_at' => now()->subDays(5),
        'active_ends_at' => now()->addDays(30),
    ]);
}

/** A Story chapter ('published' or draft) by a fresh author; returns the Chapter model. */
function storyChapterFor(TestCase $t, string $kind, string $text = '<p>Un texte.</p>')
{
    static $n = 0;
    ++$n;
    $author = carol($t, ['name' => 'Auteur' . $n, 'email' => 'auteur' . $n . '@example.com']);
    $story = publicStory('Histoire ' . $n, $author->id);

    return $kind === 'published'
        ? createPublishedChapter($t, $story, $author, ['content' => $text])
        : createUnpublishedChapter($t, $story, $author, ['content' => $text]);
}

/** A planned chapter whose Story chapter is published. */
function publishedPlannedChapter(TestCase $t, object $cs, array $attributes = [], array $writerIds = []): PlannedChapter
{
    return planChapter($cs, array_merge([
        'chapter_id' => storyChapterFor($t, 'published')->id,
        'published_at' => now()->subHour(),
    ], $attributes), $writerIds);
}

/** The planning of an activity as the reader gives it. */
function readPlanning(object $cs): Planning
{
    return app(CollaborativeStoryPlanningReader::class)->read($cs->activity->fresh());
}

/** The activity row and its settings row, raw, to prove a refused save changed nothing. */
function activityAndSettingsRows(int $activityId): array
{
    return [
        DB::table('calendar_activities')->where('id', $activityId)->first(),
        DB::table('calendar_collaborative_story_settings')->where('activity_id', $activityId)->first(),
    ];
}

/**
 * A planned chapter whose Story chapter is a draft of a fresh story, by a fresh
 * author, with `$writerIds` as its plumes. Returns { planned, chapter, story, author }.
 *
 * @param list<int> $writerIds
 */
function plannedDraft(TestCase $t, object $cs, array $writerIds = []): object
{
    static $n = 0;
    ++$n;
    $author = alice($t, ['name' => 'Jardin' . $n, 'email' => 'jardin' . $n . '@example.com']);
    $story = publicStory('Histoire planifiée ' . $n, $author->id);
    $chapter = createUnpublishedChapter($t, $story, $author);
    $planned = planChapter($cs, ['chapter_id' => $chapter->id], $writerIds);

    return (object) compact('planned', 'chapter', 'story', 'author');
}

/** Publish a planned draft through the ordinary chapter form, as its author. */
function publishPlannedDraft(TestCase $t, object $draft): TestResponse
{
    $t->actingAs($draft->author);

    return updateChapter($t, $draft->story, $draft->chapter->refresh(), ['published' => '1']);
}

/** The author note of a planned draft's Story chapter, as stored. */
function plannedNote(object $draft): ?string
{
    return DB::table('story_chapters')->where('id', $draft->chapter->id)->value('author_note');
}

/** Make every `appendChapterCredit()` call throw, the rest of `StoryPublicApi` unchanged. */
function failChapterCredits(): void
{
    $parameters = (new ReflectionClass(StoryPublicApi::class))->getConstructor()->getParameters();
    $mock = Mockery::mock(StoryPublicApi::class, array_map(fn ($p) => app($p->getType()->getName()), $parameters))->makePartial();
    $mock->shouldReceive('appendChapterCredit')->andThrow(new RuntimeException('credit failed'));
    app()->instance(StoryPublicApi::class, $mock);
}

/**
 * Record the SQL of the first transaction opened from now on, savepoints left out.
 * Returns a closure giving the queries recorded so far.
 *
 * @return Closure(): list<string>
 */
function firstTransactionQueries(): Closure
{
    $state = (object) ['started' => false, 'queries' => []];
    Event::listen(TransactionBeginning::class, function () use ($state) {
        $state->started = true;
    });
    DB::listen(function ($query) use ($state) {
        if ($state->started && ! str_contains(strtolower($query->sql), 'savepoint')) {
            $state->queries[] = $query->sql;
        }
    });

    return fn (): array => $state->queries;
}

/**
 * Bind a partial reader and a partial config service that record whether the
 * planned chapters and the settings row were read with a lock.
 * Returns { reads, settings }: lists of the `lock` arguments passed.
 */
function spyLockedReads(): object
{
    $seen = (object) ['reads' => [], 'settings' => []];

    $reader = Mockery::mock(CollaborativeStoryPlanningReader::class, [app(StoryPublicApi::class)])->makePartial();
    $reader->shouldReceive('read')->andReturnUsing(function (Activity $activity, bool $lock = false) use ($seen) {
        $seen->reads[] = $lock;

        return (new CollaborativeStoryPlanningReader(app(StoryPublicApi::class)))->read($activity, $lock);
    });
    app()->instance(CollaborativeStoryPlanningReader::class, $reader);

    $config = app(CollaborativeStoryConfigService::class);
    $spy = Mockery::mock($config)->makePartial();
    $spy->shouldReceive('settingsFor')->andReturnUsing(function (int $activityId, bool $lock = false) use ($seen, $config) {
        $seen->settings[] = $lock;

        return $config->settingsFor($activityId, $lock);
    });
    app()->instance(CollaborativeStoryConfigService::class, $spy);

    return $seen;
}

/**
 * An active activity whose base story belongs to a moderator (the story account),
 * already holding one published chapter, with Alice signed up and plume of chapter 1.
 * Returns { cs, owner, story, alice, planned }.
 */
function writingActivity(TestCase $t): object
{
    $owner = moderator($t, ['name' => 'Compte histoire', 'email' => 'compte-histoire@example.com']);
    $story = publicStory('Histoire collaborative', $owner->id);
    createPublishedChapter($t, $story, $owner);
    $cs = createCollaborativeStory($t, [
        'preview_starts_at' => now()->subDays(10),
        'active_starts_at' => now()->subDays(5),
        'active_ends_at' => now()->addDays(30),
    ], ['base_story_id' => $story->id, 'base_story_owner_id' => $owner->id]);
    $alice = alice($t, ['name' => 'Alice']);
    joinCollaborativeStory($cs->id, $alice->id);
    $planned = planChapter($cs, [], [$alice->id]);

    return (object) compact('cs', 'owner', 'story', 'alice', 'planned');
}

/** A plume's save of a planned chapter through the writing route, as `$user`. */
function saveChapterText(TestCase $t, object $cs, int $plannedChapterId, $user, array $fields = []): TestResponse
{
    return $t->actingAs($user)->put(
        route('collaborative-story.chapters.update', ['activity' => $cs->id, 'plannedChapterId' => $plannedChapterId]),
        array_merge(['title' => 'Mon chapitre', 'content' => '<p>Il était une fois.</p>', 'author_note' => null, 'base_fingerprint' => null], $fields),
    );
}

/** The current draft of a planned chapter, read in the story account's name. */
function plannedChapterDraft(object $w): ?ChapterDraftDto
{
    $chapterId = PlannedChapter::query()->whereKey($w->planned->id)->value('chapter_id');

    return $chapterId === null ? null : app(StoryPublicApi::class)->getChapterDraft($w->story->id, $w->owner->id, (int) $chapterId);
}

/** Every chapter row of a story and every credits row, raw, to prove a refusal changed nothing. */
function storySnapshot(int $storyId): array
{
    return [
        DB::table('story_chapters')->where('story_id', $storyId)->orderBy('id')->get()->all(),
        DB::table('story_chapter_credits')->orderBy('user_id')->get()->all(),
    ];
}

/**
 * `writingActivity()` whose chapter 1 is due: a text saved by the story account,
 * Alice as plume, its writing deadline and publication date just passed.
 * Returns the same object plus { chapter } (the Story chapter).
 */
function dueChapter(TestCase $t, string $content = '<p>Il était une fois.</p>'): object
{
    $w = writingActivity($t);
    $w->chapter = createUnpublishedChapter($t, $w->story, $w->owner, ['content' => $content]);
    $w->planned->update([
        'chapter_id' => $w->chapter->id,
        'writing_ends_at' => now()->subMinutes(10)->startOfMinute(),
        'publishes_at' => now()->subMinute()->startOfSecond(),
    ]);

    return $w;
}

/** A Story chapter with a text, by the story account, planned after the others with `$writerIds`. */
function nextPlannedDraft(TestCase $t, object $w, array $attributes = [], array $writerIds = []): PlannedChapter
{
    $chapter = createUnpublishedChapter($t, $w->story, $w->owner, ['content' => '<p>La suite.</p>']);

    return planChapter($w->cs, array_merge(['chapter_id' => $chapter->id], $attributes), $writerIds);
}

/** The collaborative-story auto-publisher. */
function autoPublisher(): CollaborativeStoryAutoPublisher
{
    return app(CollaborativeStoryAutoPublisher::class);
}

/** The Story status of a planned chapter's chapter ('published', 'not_published') or null. */
function plannedStoryStatus(PlannedChapter $planned): ?string
{
    $chapterId = PlannedChapter::query()->whereKey($planned->id)->value('chapter_id');

    return $chapterId === null ? null : DB::table('story_chapters')->where('id', $chapterId)->value('status');
}

/** The migration that records the mise en service of automatic publication. */
function automaticAfterMigration(): object
{
    return require base_path('app/Domains/Calendar/Private/Activities/CollaborativeStory/Database/Migrations/2026_12_29_100000_add_automatic_after_to_calendar_collaborative_story_settings_table.php');
}

/** Run the mise en service again, as on a database holding the current activities. */
function releaseAutomaticPublication(): void
{
    $migration = automaticAfterMigration();
    $migration->down();
    $migration->up();
}

/** A second activity, on its own story by the same account, with a due chapter written by the same plume as `$w`'s. */
function otherDueChapter(TestCase $t, object $w): object
{
    $story = publicStory('Autre histoire collaborative', $w->owner->id);
    createPublishedChapter($t, $story, $w->owner);
    $cs = createCollaborativeStory($t, [
        'name' => 'Autre écriture collaborative',
        'preview_starts_at' => now()->subDays(10),
        'active_starts_at' => now()->subDays(5),
        'active_ends_at' => now()->addDays(30),
    ], ['base_story_id' => $story->id, 'base_story_owner_id' => $w->owner->id]);
    joinCollaborativeStory($cs->id, $w->alice->id);
    $chapter = createUnpublishedChapter($t, $story, $w->owner, ['content' => '<p>Autre texte.</p>']);
    $planned = planChapter($cs, [
        'chapter_id' => $chapter->id,
        'writing_ends_at' => now()->subMinutes(10)->startOfMinute(),
        'publishes_at' => now()->subMinute()->startOfSecond(),
    ], [$w->alice->id]);

    return (object) compact('cs', 'story', 'chapter', 'planned');
}

/**
 * Deactivate an account through its event, as the site does: profile soft-deleted and sign-ups
 * removed. The event is named by string: this file is analysed by deptrac, and Calendar tests
 * may not name Auth's event class.
 */
function deactivateAccount(int $userId): void
{
    $event = 'App\\Domains\\Auth\\Public\\Events\\UserDeactivated';
    dispatchEvent(new $event($userId));
}

/**
 * The notifications of one collaborative-story type (`planning_changed`, ...), oldest first:
 * their recipients, stored payload and rendered text.
 *
 * @return list<array{users: list<int>, data: array<string,mixed>, html: string}>
 */
function collaborativeNotifications(string $suffix): array
{
    $class = [
        'planning_changed' => PlanningChangedNotification::class,
        'without_writer' => WithoutWriterNotification::class,
        'text_saved' => TextSavedNotification::class,
        'chapter_published' => PlannedChapterPublishedNotification::class,
        'writing_open' => WritingOpenNotification::class,
        'chapter_held' => ChapterHeldNotification::class,
    ][$suffix];

    return DB::table('notifications')->where('content_key', "calendar.collaborative_story.$suffix")->orderBy('id')->get()
        ->map(fn ($row) => [
            'users' => getNotificationTargetUserIds((int) $row->id),
            'data' => json_decode($row->content_data, true),
            'html' => $class::fromData(json_decode($row->content_data, true))->display(),
        ])->all();
}

/**
 * Make every send of the plugin's notifications throw: the notifier is its only caller of
 * the Notification domain, and Story's own sends (inside the publication) are untouched.
 */
function failCollaborativeStoryNotifications(): void
{
    $parameters = (new ReflectionClass(CollaborativeStoryNotifier::class))->getConstructor()->getParameters();
    $mock = Mockery::mock(CollaborativeStoryNotifier::class, array_map(fn ($p) => app($p->getType()->getName()), $parameters))->makePartial();
    $mock->shouldReceive('send')->andThrow(new RuntimeException('notification failed'));
    app()->instance(CollaborativeStoryNotifier::class, $mock);
    app()->forgetInstance(CollaborativeStoryPlanningService::class);
    app()->forgetInstance(CollaborativeStoryParticipantService::class);
    app()->forgetInstance(CollaborativeStoryWritingService::class);
    app()->forgetInstance(CollaborativeStoryPublicationService::class);
    app()->forgetInstance(RecordPlannedChapterPublication::class);
    app()->forgetInstance(CollaborativeStoryAlerts::class);
}

/** The migration that records the mise en service of the notifications. */
function notificationMomentsMigration(): object
{
    return require base_path('app/Domains/Calendar/Private/Activities/CollaborativeStory/Database/Migrations/2026_12_30_100000_add_notification_moments_to_calendar_collaborative_story_tables.php');
}

/** The migration that adds the « told » marks of N2 and N5, with its backfill. */
function notifiedMarksMigration(): object
{
    return require base_path('app/Domains/Calendar/Private/Activities/CollaborativeStory/Database/Migrations/2026_12_30_100100_add_notified_marks_to_calendar_collaborative_story_tables.php');
}

/** Run the mise en service again, as on a database holding the current activities. */
function releaseCollaborativeStoryNotifications(): void
{
    $marks = notifiedMarksMigration();
    $moments = notificationMomentsMigration();
    $marks->down();
    $moments->down();
    $moments->up();
    $marks->up();
}

/** Undo `failCollaborativeStoryNotifications()`: the next resolutions get the real notifier. */
function restoreCollaborativeStoryNotifications(): void
{
    app()->forgetInstance(CollaborativeStoryNotifier::class);
    app()->forgetInstance(CollaborativeStoryAlerts::class);
    app()->forgetInstance(CollaborativeStoryWritingService::class);
    app()->forgetInstance(CollaborativeStoryPublicationService::class);
    app()->forgetInstance(RecordPlannedChapterPublication::class);
}

/** One run of the 5-minute command. */
function runCollaborativeStoryCommand(int $times = 1): void
{
    for ($i = 0; $i < $times; $i++) {
        Artisan::call('calendar:collaborative-story-publish');
    }
}

/**
 * Every recipient of one collaborative-story type, over all its notifications, sorted.
 *
 * @return list<int>
 */
function collaborativeRecipients(string $suffix): array
{
    $users = [];
    foreach (collaborativeNotifications($suffix) as $n) {
        $users = array_merge($users, $n['users']);
    }
    sort($users);

    return $users;
}

/** `opening_notified_at` of a plume on a planned chapter, read in SQL. */
function openingNotifiedAt(int $plannedChapterId, int $userId): ?string
{
    return DB::table('calendar_collaborative_story_chapter_writers')
        ->where('planned_chapter_id', $plannedChapterId)->where('user_id', $userId)->value('opening_notified_at');
}

/** `held_notified_for` of a planned chapter, read in SQL. */
function heldNotifiedFor(int $plannedChapterId): ?string
{
    return DB::table('calendar_collaborative_story_chapters')->where('id', $plannedChapterId)->value('held_notified_for');
}

/**
 * `dueChapter()` held at its date: `$text` is the content of its Story chapter (null: no
 * chapter at all), `$withWriter` false takes Alice off. Returns the same object plus
 * { creator } (the activity creator's id).
 */
function heldChapter(TestCase $t, ?string $text = '', bool $withWriter = true): object
{
    $w = dueChapter($t);
    if ($text === null) {
        $w->planned->update(['chapter_id' => null]);
    } else {
        // Raw: the chapter form refuses a blank text.
        DB::table('story_chapters')->where('id', $w->chapter->id)->update(['content' => $text]);
    }
    if (! $withWriter) {
        PlannedChapterWriter::query()->where('planned_chapter_id', $w->planned->id)->delete();
    }
    $w->creator = (int) $w->cs->activity->created_by_user_id;

    return $w;
}

/** Sign `$userId` up to the activity of `$w` and make them plume of a planned chapter. */
function addPlume(object $w, int $plannedChapterId, int $userId): void
{
    joinCollaborativeStory($w->cs->id, $userId);
    PlannedChapterWriter::create(['planned_chapter_id' => $plannedChapterId, 'user_id' => $userId]);
}

/** A planning save keeping a chapter's dates (or the given ones) with `$userIds` as its plumes, by the creator. */
function replanChapter(object $w, PlannedChapter $planned, array $userIds, ?DateTimeInterface $ends = null, ?DateTimeInterface $publishes = null): void
{
    $planned->refresh();
    savePlanning($w->cs, [
        $planned->id => planningRow($ends ?? $planned->writing_ends_at, $publishes ?? $planned->publishes_at, $userIds),
    ], actorId: (int) $w->cs->activity->created_by_user_id);
}

/**
 * Another running activity of `$w`'s story account, on its own story (with one published
 * chapter), with Alice signed up and plume of its chapter 1 (open, not written).
 * Returns { cs, story, planned }.
 */
function otherRunningActivity(TestCase $t, object $w, string $name): object
{
    $story = publicStory('Histoire de ' . $name, $w->owner->id);
    createPublishedChapter($t, $story, $w->owner);
    $cs = createCollaborativeStory($t, [
        'name' => $name,
        'preview_starts_at' => now()->subDays(10),
        'active_starts_at' => now()->subDays(5),
        'active_ends_at' => now()->addDays(30),
    ], ['base_story_id' => $story->id, 'base_story_owner_id' => $w->owner->id], actorUserId: (int) $w->cs->activity->created_by_user_id);
    joinCollaborativeStory($cs->id, $w->alice->id);
    $planned = planChapter($cs, [], [$w->alice->id]);

    return (object) compact('cs', 'story', 'planned');
}

/** Every notification of the plugin, whatever its type. */
function anyCollaborativeNotificationCount(): int
{
    return DB::table('notifications')->where('content_key', 'like', 'calendar.collaborative_story.%')->count();
}
