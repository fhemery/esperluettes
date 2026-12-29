<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Api\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => app()->setLocale('fr'));

/** A previewed activity whose members alice and bob signed up; the creator is an admin. */
function planningNotificationSetup(TestCase $t, array $overrides = []): object
{
    $cs = createCollaborativeStory($t, array_merge(['active_ends_at' => now()->addDays(60)], $overrides));
    $cs->alice = alice($t);
    $cs->bob = bob($t);
    joinCollaborativeStory($cs->id, $cs->alice->id);
    joinCollaborativeStory($cs->id, $cs->bob->id);
    $cs->admin = $cs->activity->created_by_user_id;

    return $cs;
}

function newPlanningRow(array $userIds, int $days = 9): array
{
    return planningRow(now()->addDays($days), now()->addDays($days + 1), $userIds);
}

describe('Planning changed notification (N1)', function () {

    it('tells a plume they were added, taken off, re-dated or that their chapter was removed', function () {
        $cs = planningNotificationSetup($this);
        $added = planChapter($cs);
        $taken = planChapter($cs, [], [$cs->alice->id]);
        $moved = planChapter($cs, [], [$cs->alice->id, $cs->bob->id]);
        $gone = planChapter($cs, [], [$cs->bob->id]);

        savePlanning($cs, [
            $added->id => planningRow($added->writing_ends_at, $added->publishes_at, [$cs->alice->id]),
            $taken->id => planningRow($taken->writing_ends_at, $taken->publishes_at, []),
            $moved->id => planningRow($moved->writing_ends_at->copy()->addDay(), $moved->publishes_at->copy()->addDay(), [$cs->alice->id, $cs->bob->id]),
        ], [$gone->id], actorId: $cs->admin);

        $byUser = [];
        foreach (collaborativeNotifications('planning_changed') as $n) {
            $byUser[$n['users'][0]] = $n['data']['changes'];
        }
        expect($byUser[$cs->alice->id])->toBe([
            ['kind' => 'added', 'number' => 1],
            ['kind' => 'removed', 'number' => 2],
            ['kind' => 'dates', 'number' => 3],
        ])->and($byUser[$cs->bob->id])->toBe([
            ['kind' => 'dates', 'number' => 3],
            ['kind' => 'withdrawn', 'number' => 4],
        ]);
    });

    it('sends one notification per person listing all their changes in chapter order', function () {
        $cs = planningNotificationSetup($this);

        savePlanning($cs, [
            'new-1' => newPlanningRow([$cs->alice->id], 9),
            'new-2' => newPlanningRow([$cs->alice->id], 11),
            'new-3' => newPlanningRow([$cs->alice->id], 13),
        ], actorId: $cs->admin);

        $sent = collaborativeNotifications('planning_changed');
        expect($sent)->toHaveCount(1)
            ->and($sent[0]['users'])->toBe([$cs->alice->id])
            ->and(array_column($sent[0]['data']['changes'], 'number'))->toBe([1, 2, 3]);
        expect($sent[0]['html'])->toContain('Chapitre 1 : vous en êtes plume.<br>Chapitre 2 : vous en êtes plume.<br>Chapitre 3')
            ->toContain($cs->activity->slug);
    });

    it('gives a new plume no dates line, and nothing for a renumbering or an unchanged save', function () {
        $cs = planningNotificationSetup($this);
        $first = planChapter($cs, [], [$cs->bob->id]);
        $second = planChapter($cs, [], [$cs->alice->id]);

        // A new plume on a chapter whose dates change: « added » only.
        savePlanning($cs, [
            $first->id => planningRow($first->writing_ends_at->copy()->addHour(), $first->publishes_at->copy()->addHour(), [$cs->bob->id, $cs->alice->id]),
        ], actorId: $cs->admin);
        $forAlice = collect(collaborativeNotifications('planning_changed'))->first(fn ($n) => $n['users'] === [$cs->alice->id]);
        expect($forAlice['data']['changes'])->toBe([['kind' => 'added', 'number' => 1]]);

        DB::table('notifications')->delete();

        // Removing the first chapter renumbers the second: no line for its plume; the unchanged save is silent.
        savePlanning($cs, [], [$first->id], actorId: $cs->admin);
        $byUser = [];
        foreach (collaborativeNotifications('planning_changed') as $n) {
            $byUser[$n['users'][0]] = $n['data']['changes'];
        }
        // Only the withdrawal: the renumbering of the second chapter gives no line.
        expect($byUser)->toBe([
            $cs->alice->id => [['kind' => 'withdrawn', 'number' => 1]],
            $cs->bob->id => [['kind' => 'withdrawn', 'number' => 1]],
        ]);
        DB::table('notifications')->delete();
        savePlanning($cs, [], actorId: $cs->admin);
        expect(collaborativeNotifications('planning_changed'))->toBe([]);
        expect($second->fresh()->position)->toBe(2);
    });

    it('numbers a removed chapter as before the save and the others as after', function () {
        $cs = planningNotificationSetup($this);
        $first = planChapter($cs, [], [$cs->bob->id]);
        $second = planChapter($cs, [], [$cs->alice->id]);

        savePlanning($cs, [
            $second->id => planningRow($second->writing_ends_at, $second->publishes_at, []),
            'new-1' => newPlanningRow([$cs->bob->id], 20),
        ], [$first->id], actorId: $cs->admin);

        $byUser = [];
        foreach (collaborativeNotifications('planning_changed') as $n) {
            $byUser[$n['users'][0]] = $n['data']['changes'];
        }
        // After the save the list is: second (now 1), new (now 2).
        expect($byUser[$cs->alice->id])->toBe([['kind' => 'removed', 'number' => 1]])
            ->and($byUser[$cs->bob->id])->toBe([['kind' => 'added', 'number' => 2], ['kind' => 'withdrawn', 'number' => 1]]);
    });

    it('does not notify the gestionnaire who saves, nor in draft', function () {
        $cs = planningNotificationSetup($this);
        $mod = moderator($this, ['name' => 'Modo', 'email' => 'modo@example.com']);
        joinCollaborativeStory($cs->id, $mod->id);

        savePlanning($cs, ['new-1' => newPlanningRow([$mod->id, $cs->alice->id])], actorId: $mod->id);
        expect(array_map(fn ($n) => $n['users'], collaborativeNotifications('planning_changed')))->toBe([[$cs->alice->id]]);

        DB::table('notifications')->delete();
        $draft = planningNotificationSetup($this, ['name' => 'Brouillon', 'preview_starts_at' => now()->addDay(), 'active_starts_at' => now()->addDays(7)]);
        $draft->activity->refresh();
        savePlanning($draft, ['new-1' => newPlanningRow([$cs->alice->id])], actorId: $cs->admin);
        expect(collaborativeNotifications('planning_changed'))->toBe([]);
    });

    it('sends in preview', function () {
        $cs = planningNotificationSetup($this);
        expect($cs->activity->state)->toBe('preview');

        savePlanning($cs, ['new-1' => newPlanningRow([$cs->alice->id])], actorId: $cs->admin);

        expect(collaborativeNotifications('planning_changed'))->toHaveCount(1);
    });

    it('leaves out a plume who is deactivated, no longer confirmed or outside the activity roles, and still tells the others', function () {
        $cs = planningNotificationSetup($this, ['role_restrictions' => [Roles::USER, Roles::USER_CONFIRMED]]);
        $carol = carol($this);
        $dave = alice($this, ['name' => 'Dave', 'email' => 'dave@example.com'], roles: [Roles::USER]);
        $erin = alice($this, ['name' => 'Erin', 'email' => 'erin@example.com']);
        foreach ([$carol, $dave, $erin] as $u) {
            joinCollaborativeStory($cs->id, $u->id);
        }
        deactivateAccount($carol->id);
        joinCollaborativeStory($cs->id, $carol->id);
        // $erin holds the role but the activity is restricted to nobody she has.
        DB::table('calendar_activities')->where('id', $cs->id)->update(['role_restrictions' => json_encode([Roles::USER_CONFIRMED])]);

        savePlanning($cs, ['new-1' => newPlanningRow([$cs->alice->id, $carol->id, $dave->id, $erin->id])], actorId: $cs->admin);

        $told = array_merge(...array_map(fn ($n) => $n['users'], collaborativeNotifications('planning_changed')));
        expect($told)->toEqualCanonicalizing([$cs->alice->id, $erin->id]);
    });

    it('sends nothing when the save is refused or rolled back', function () {
        $cs = planningNotificationSetup($this);

        planningRefusal($cs, ['new-1' => planningRow(now()->addDays(9), now()->addDays(8), [$cs->alice->id])]);
        expect(collaborativeNotifications('planning_changed'))->toBe([]);

        try {
            DB::transaction(function () use ($cs) {
                savePlanning($cs, ['new-1' => newPlanningRow([$cs->alice->id])], actorId: $cs->admin);
                throw new RuntimeException('outer');
            });
        } catch (RuntimeException) {
        }
        expect(collaborativeNotifications('planning_changed'))->toBe([]);
    });

    it('saves the planning when the notification fails', function () {
        Exceptions::fake();
        $cs = planningNotificationSetup($this);
        failCollaborativeStoryNotifications();

        savePlanning($cs, ['new-1' => newPlanningRow([$cs->alice->id])], actorId: $cs->admin);

        expect(DB::table('calendar_collaborative_story_chapters')->where('activity_id', $cs->id)->count())->toBe(1);
        expect(collaborativeNotifications('planning_changed'))->toBe([]);
        Exceptions::assertReported(RuntimeException::class);
    });

    it('escapes the activity name and stores no availability', function () {
        $cs = planningNotificationSetup($this, ['name' => '<script>x</script> Collab']);

        savePlanning($cs, ['new-1' => newPlanningRow([$cs->alice->id])], actorId: $cs->admin);

        $sent = collaborativeNotifications('planning_changed')[0];
        expect($sent['html'])->not->toContain('<script>')->toContain('&lt;script&gt;');
        expect(json_encode($sent['data']))->not->toContain('soirs de semaine');
        expect(array_keys($sent['data']))->toBe(['activity_name', 'activity_slug', 'changes']);
    });
});
