<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** The planning form's date format (UTC, as the datetime component posts it). */
function planningFormDate(int $days): string
{
    return now()->addDays($days)->startOfMinute()->format('Y-m-d\TH:i');
}

describe('Planning form on the edit page', function () {

    it('lets a moderator, an admin and a tech admin save the planning', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);

        foreach ([moderator($this), admin($this), techAdmin($this)] as $i => $actor) {
            $response = $this->actingAs($actor)->put(route('calendar.admin.collaborative-story.planning.update', $cs->activity), [
                'chapters' => ['new-1' => [
                    'writing_ends_at' => planningFormDate(8 + 2 * $i),
                    'publishes_at' => planningFormDate(9 + 2 * $i),
                    'user_ids' => [$alice->id],
                ]],
            ]);

            $response->assertSessionHasNoErrors()->assertRedirect(route("calendar.admin.activities.edit", $cs->activity->id));
            expect(PlannedChapter::query()->where('activity_id', $cs->id)->count())->toBe($i + 1);
        }
    });

    it('refuses a confirmed member and a guest, and saves nothing', function () {
        $cs = createCollaborativeStory($this);
        $payload = ['chapters' => ['new-1' => ['writing_ends_at' => planningFormDate(8), 'publishes_at' => planningFormDate(9)]]];

        $this->actingAs(alice($this))
            ->put(route('calendar.admin.collaborative-story.planning.update', $cs->activity), $payload)
            ->assertRedirect();

        auth()->logout();
        $this->put(route('calendar.admin.collaborative-story.planning.update', $cs->activity), $payload)
            ->assertRedirect(route('login'));

        expect(PlannedChapter::query()->count())->toBe(0);
    });

    it('answers 404 for another activity type', function () {
        $other = createActivity($this);

        $this->actingAs(moderator($this))
            ->put(route('calendar.admin.collaborative-story.planning.update', $other), [
                'chapters' => ['new-1' => ['writing_ends_at' => planningFormDate(8), 'publishes_at' => planningFormDate(9)]],
            ])
            ->assertNotFound();

        expect(PlannedChapter::query()->count())->toBe(0);
    });

    it('saving the activity form does not touch the planning, and the reverse', function () {
        $cs = createCollaborativeStory($this);
        $chapter = planChapter($cs);
        $before = planningSnapshot($cs->id);
        $moderator = moderator($this);

        updateCollaborativeStory($this, $cs, $moderator)->assertSessionHasNoErrors();
        expect(planningSnapshot($cs->id))->toEqual($before);

        $name = $cs->activity->fresh()->name;
        $this->actingAs($moderator)->put(route('calendar.admin.collaborative-story.planning.update', $cs->activity), [
            'chapters' => [$chapter->id => [
                'writing_ends_at' => planningFormDate(12),
                'publishes_at' => planningFormDate(13),
            ]],
        ])->assertSessionHasNoErrors();
        expect($cs->activity->fresh()->name)->toBe($name);
    });

    it('shows errors on the chapter concerned and keeps what was typed, new chapters included', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        $existing = planChapter($cs);
        $moderator = moderator($this);
        $edit = route('calendar.admin.activities.edit', $cs->activity);

        $typedEnds = planningFormDate(10);
        $response = $this->actingAs($moderator)->from($edit)->put(route('calendar.admin.collaborative-story.planning.update', $cs->activity), [
            'chapters' => [
                $existing->id => ['writing_ends_at' => planningFormDate(8), 'publishes_at' => planningFormDate(9)],
                'new-3' => ['writing_ends_at' => $typedEnds, 'publishes_at' => planningFormDate(9)],
            ],
        ]);
        $response->assertRedirect($edit)->assertSessionHasErrorsIn('planning', ['chapters.new-3.publishes_at']);

        $this->actingAs($moderator)->get($edit)
            ->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.planning.error.publishes_before_deadline'))
            ->assertSee('name="chapters[new-3][writing_ends_at]"', false)
            ->assertSee('value="' . $typedEnds . '"', false)
            ->assertSee('x-data="{', false)
            ->assertSee('next: 4', false);

        expect(PlannedChapter::query()->count())->toBe(1);
    });

    it('lists only participants as possible plumes', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        $alice = alice($this);
        $bob = bob($this);
        joinCollaborativeStory($cs->id, $alice->id);
        planChapter($cs, [], [$alice->id]);

        $html = $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->getContent();

        expect($html)->toMatch('/value="' . $alice->id . '"\s+checked/');

        expect($html)->not->toContain('value="' . $bob->id . '"');
    });

    it('shows a published chapter without inputs', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        $published = publishedPlannedChapter($this, $cs);
        $open = planChapter($cs);

        $html = $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('data-testid="cs-planning-frozen"', false)
            ->assertSee(__('collaborative-story::collaborative-story.planning.status.published'))
            ->getContent();

        expect($html)->not->toContain('name="chapters[' . $published->id . ']')
            ->and($html)->toContain('name="chapters[' . $open->id . '][writing_ends_at]"');
    });

    it('says that removing a written chapter leaves its text in the story', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        planChapter($cs, ['chapter_id' => storyChapterFor($this, 'draft')->id]);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('data-testid="cs-planning-remove-text"', false)
            ->assertSee('reste dans l\'histoire');
    });

    it('does not mention a text when the chapter has none', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        planChapter($cs);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertDontSee('data-testid="cs-planning-remove-text"', false);
    });

    it('marks the chapter in turn without plume', function () {
        app()->setLocale('fr');
        $cs = activeCollaborativeStory($this);
        planChapter($cs);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('data-testid="cs-planning-no-plume"', false);
    });

    it('does not mark a chapter that is not in turn, or that has a plume', function () {
        app()->setLocale('fr');
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);
        planChapter($cs, [], [$alice->id]);
        planChapter($cs);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertDontSee('data-testid="cs-planning-no-plume"', false);
    });

    it('says that planned dates are indicative', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('Dates indicatives : les chapitres sont publiés à la main par le compte de l\'histoire.');
    });

    it('offers to prepare a planning when there is none, and links the draft of a chapter', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.planning.form.prepare'))
            ->assertSee('cs_planning_count', false);
    });

    it('hides the prepare box from a reactive row count, not from $refs', function () {
        $cs = createCollaborativeStory($this);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('rowCount: 0,', false)
            ->assertSee('x-show="rowCount === 0"', false)
            ->assertSee('rowCount--;', false)
            ->assertDontSee('$refs.rows.children', false);
    });

    it('is not shown on the create page', function () {
        app()->setLocale('fr');

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.create'))
            ->assertOk()
            ->assertDontSee('data-testid="cs-planning"', false);
    });

    it('refuses a payload that is not the expected shape, and saves nothing', function () {
        $cs = createCollaborativeStory($this);

        $this->actingAs(moderator($this))
            ->from(route('calendar.admin.activities.edit', $cs->activity))
            ->put(route('calendar.admin.collaborative-story.planning.update', $cs->activity), [
                'chapters' => ['new-1' => 'x'],
                'removed' => ['abc'],
            ])
            ->assertSessionHasErrorsIn('planning', ['chapters.new-1', 'removed.0']);

        expect(DB::table('calendar_collaborative_story_chapters')->count())->toBe(0);
    });
});
