<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPublicationService;
use App\Domains\Story\Private\Models\Chapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => app()->setLocale('fr'));

/** `dueChapter()` with Bob as a second plume. */
function dueWithBob(TestCase $t): object
{
    $w = dueChapter($t);
    $w->bob = bob($t, ['name' => 'Bob']);
    joinCollaborativeStory($w->cs->id, $w->bob->id);
    PlannedChapterWriter::create(['planned_chapter_id' => $w->planned->id, 'user_id' => $w->bob->id]);

    return $w;
}

function publishedUsers(): array
{
    $users = [];
    foreach (collaborativeNotifications('chapter_published') as $n) {
        $users = array_merge($users, $n['users']);
    }
    sort($users);

    return $users;
}

describe('Chapter published notification (N4)', function () {

    it('tells the plumes when the command publishes, when the account publishes by hand and when Story\'s schedule publishes', function (string $how) {
        $w = dueWithBob($this);
        $w->planned->update(['publishes_at' => now()->addDay()]);
        $ids = [$w->alice->id, $w->bob->id];
        sort($ids);

        match ($how) {
            'command' => (function () use ($w) {
                $w->planned->update(['publishes_at' => now()->subMinute()->startOfSecond()]);
                Artisan::call('calendar:collaborative-story-publish');
            })(),
            'hand' => (function () use ($w) {
                $this->actingAs($w->owner);
                updateChapter($this, $w->story, $w->chapter->refresh(), ['published' => '1']);
            })(),
            'schedule' => (function () use ($w) {
                DB::table('story_chapters')->where('id', $w->chapter->id)->update(['publish_at' => now()->subMinute()]);
                Artisan::call('story:publish-scheduled-chapters');
            })(),
        };

        $sent = collaborativeNotifications('chapter_published');
        expect(publishedUsers())->toBe($ids)
            ->and($sent[0]['data']['number'])->toBe(1)
            ->and($sent[0]['html'])->toContain('Le chapitre 1')->toContain('dont vous êtes plume, est publié')
            ->toContain(route('calendar.activities.show', $w->cs->activity->slug))
            ->toContain($w->chapter->fresh()->slug);
    })->with(['command', 'hand', 'schedule']);

    it('sends once when recorded twice, settled, or withdrawn then republished', function () {
        $w = dueWithBob($this);
        Artisan::call('calendar:collaborative-story-publish');
        $count = count(collaborativeNotifications('chapter_published'));

        app(CollaborativeStoryPublicationService::class)->record($w->planned->id);
        app(CollaborativeStoryPublicationService::class)->settle($w->cs->id);
        $this->actingAs($w->owner);
        updateChapter($this, $w->story, $w->chapter->refresh(), ['published' => '0']);
        updateChapter($this, $w->story, $w->chapter->refresh(), ['published' => '1']);

        expect($count)->toBe(1)->and(count(collaborativeNotifications('chapter_published')))->toBe(1);
    });

    it('leaves out the authors of the story and a deactivated plume, and still tells the others', function () {
        $w = dueWithBob($this);
        $carol = carol($this, ['name' => 'Carol']);
        joinCollaborativeStory($w->cs->id, $carol->id);
        PlannedChapterWriter::create(['planned_chapter_id' => $w->planned->id, 'user_id' => $carol->id]);
        addCollaborator($w->story->id, $w->bob->id);
        deactivateAccount($carol->id);

        Artisan::call('calendar:collaborative-story-publish');

        expect(publishedUsers())->toBe([$w->alice->id]);
    });

    it('gives no title and no chapter link to a plume who cannot read the story', function () {
        $w = dueWithBob($this);
        setStoryVisibility($w->story->id, 'private');

        Artisan::call('calendar:collaborative-story-publish');

        $sent = collaborativeNotifications('chapter_published');
        expect($sent)->not->toBe([]);
        foreach ($sent as $n) {
            expect($n['data']['chapter_title'])->toBe('')->and($n['data']['story_slug'])->toBe('')->and($n['data']['chapter_slug'])->toBe('')
                ->and($n['html'])->not->toContain('chapters')->not->toContain($w->chapter->title);
        }
    });

    it('links no archived activity', function () {
        $w = dueChapter($this);
        Artisan::call('calendar:collaborative-story-publish');
        DB::table('notifications')->delete();
        $w->planned->update(['published_at' => null]);
        DB::table('calendar_activities')->where('id', $w->cs->id)->update([
            'preview_starts_at' => now()->subDays(100), 'active_starts_at' => now()->subDays(90), 'active_ends_at' => now()->subDays(60),
            'archived_at' => now()->subDays(30),
        ]);
        expect($w->cs->activity->fresh()->state)->toBe('archived');

        app(CollaborativeStoryPublicationService::class)->record($w->planned->id);

        $sent = collaborativeNotifications('chapter_published');
        expect($sent)->toHaveCount(1)->and($sent[0]['data']['activity_slug'])->toBe('')
            ->and($sent[0]['html'])->toContain($w->cs->activity->name)->not->toContain(route('calendar.activities.show', $w->cs->activity->slug));
    });

    it('sends nothing in draft', function () {
        $w = dueChapter($this);
        DB::table('calendar_activities')->where('id', $w->cs->id)->update(['preview_starts_at' => null, 'active_starts_at' => null, 'active_ends_at' => null]);
        expect($w->cs->activity->fresh()->state)->toBe('draft');

        Artisan::call('calendar:collaborative-story-publish');
        app(CollaborativeStoryPublicationService::class)->record($w->planned->id);

        expect(collaborativeNotifications('chapter_published'))->toBe([]);
    });

    it('sends when the mention fails', function () {
        $w = dueChapter($this);
        Exceptions::fake();
        failChapterCredits();
        app()->forgetInstance(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAutoPublisher::class);

        Artisan::call('calendar:collaborative-story-publish');

        expect(collaborativeNotifications('chapter_published'))->toHaveCount(1)
            ->and($w->planned->fresh()->published_at)->not->toBeNull();
    });

    it('publishes and records when the notification fails', function () {
        $w = dueChapter($this);
        Exceptions::fake();
        failCollaborativeStoryNotifications();
        app()->forgetInstance(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAutoPublisher::class);

        Artisan::call('calendar:collaborative-story-publish');

        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED)
            ->and($w->planned->fresh()->published_at)->not->toBeNull()
            ->and($w->planned->fresh()->credited_at)->not->toBeNull()
            ->and(collaborativeNotifications('chapter_published'))->toBe([]);
        Exceptions::assertReported(RuntimeException::class);
    });

    it('sends nothing when the publication is rolled back', function () {
        $w = dueChapter($this);

        try {
            DB::transaction(function () use ($w) {
                DB::table('story_chapters')->where('id', $w->chapter->id)->update(['status' => 'published', 'first_published_at' => now()]);
                app(CollaborativeStoryPublicationService::class)->record($w->planned->id);
                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException) {
        }

        expect(collaborativeNotifications('chapter_published'))->toBe([])
            ->and($w->planned->fresh()->published_at)->toBeNull();
    });

    it('sends when a missed recording is settled, for a publication after the release', function () {
        $w = dueChapter($this);
        releaseCollaborativeStoryNotifications();
        $this->travel(1)->minute();
        DB::table('story_chapters')->where('id', $w->chapter->id)->update(['status' => 'published', 'first_published_at' => now()]);

        app(CollaborativeStoryPublicationService::class)->settle($w->cs->id);

        expect(publishedUsers())->toBe([$w->alice->id]);
    });

    it('sends nothing for a publication before the release settled later', function () {
        $w = dueChapter($this);
        DB::table('story_chapters')->where('id', $w->chapter->id)->update(['status' => 'published', 'first_published_at' => now()->subMinutes(5)]);
        releaseCollaborativeStoryNotifications();
        $this->travel(1)->hour();

        app(CollaborativeStoryPublicationService::class)->settle($w->cs->id);

        expect(collaborativeNotifications('chapter_published'))->toBe([])
            ->and($w->planned->fresh()->published_at)->not->toBeNull();
    });

    it('sends nothing for a missed recording of a chapter withdrawn since', function () {
        $w = dueChapter($this);
        DB::table('story_chapters')->where('id', $w->chapter->id)->update(['status' => 'not_published', 'first_published_at' => now()->subMinute()]);

        app(CollaborativeStoryPublicationService::class)->settle($w->cs->id);

        expect(collaborativeNotifications('chapter_published'))->toBe([]);
    });

    it('notifies in activities created after the release', function () {
        $w = dueChapter($this);
        DB::table('calendar_collaborative_story_settings')->where('activity_id', $w->cs->id)->update(['notifications_after' => null]);

        Artisan::call('calendar:collaborative-story-publish');

        expect(publishedUsers())->toBe([$w->alice->id]);
    });

    it('escapes the title and the activity name', function () {
        $w = dueChapter($this);
        DB::table('story_chapters')->where('id', $w->chapter->id)->update(['title' => '<i>Titre</i>']);
        DB::table('calendar_activities')->where('id', $w->cs->id)->update(['name' => '<b>Nom</b>']);

        Artisan::call('calendar:collaborative-story-publish');

        $html = collaborativeNotifications('chapter_published')[0]['html'];
        expect($html)->toContain('&lt;i&gt;Titre')->not->toContain('<i>')->not->toContain('<b>');
    });
});
