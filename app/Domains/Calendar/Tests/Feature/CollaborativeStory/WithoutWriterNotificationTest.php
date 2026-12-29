<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Events\UserDeactivated;
use App\Domains\Auth\Public\Events\UserDeleted;
use App\Domains\Notification\Public\Services\NotificationFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use App\Domains\Auth\Private\Models\User;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => app()->setLocale('fr'));

function withoutWriterSetup(TestCase $t, array $overrides = []): object
{
    $cs = createCollaborativeStory($t, array_merge(['active_ends_at' => now()->addDays(60)], $overrides));
    $cs->alice = alice($t);
    $cs->bob = bob($t);
    joinCollaborativeStory($cs->id, $cs->alice->id);
    joinCollaborativeStory($cs->id, $cs->bob->id);
    $cs->admin = (int) $cs->activity->created_by_user_id;

    return $cs;
}

function depart(TestCase $t, object $cs, $user, string $how): void
{
    match ($how) {
        'leave' => $t->actingAs($user)->delete(route('collaborative-story.participants.destroy', $cs->id))->assertRedirect(),
        default => dispatchEvent(new $how($user->id)),
    };
}

describe('Without-writer notification (N6)', function () {

    it('tells the creator when the only plume withdraws, is deactivated or is deleted', function (string $how) {
        $cs = withoutWriterSetup($this);
        planChapter($cs, [], [$cs->alice->id]);

        depart($this, $cs, $cs->alice, $how);

        $sent = collaborativeNotifications('without_writer');
        expect($sent)->toHaveCount(1)
            ->and($sent[0]['users'])->toBe([$cs->admin])
            ->and($sent[0]['data']['numbers'])->toBe([1]);
        $this->actingAs(User::find($cs->admin))->get(route('calendar.admin.activities.edit', $cs->id))->assertOk();
        expect($sent[0]['html'])->toContain(route('calendar.admin.activities.edit', $cs->id));
    })->with(['leave', UserDeactivated::class, UserDeleted::class]);

    it('lists several chapters in one notification per activity, singular and plural', function () {
        $cs = withoutWriterSetup($this);
        planChapter($cs, [], [$cs->alice->id]);
        planChapter($cs, [], [$cs->alice->id, $cs->bob->id]);
        planChapter($cs, [], [$cs->alice->id]);
        planChapter($cs, [], [$cs->alice->id]);

        depart($this, $cs, $cs->alice, UserDeleted::class);

        $sent = collaborativeNotifications('without_writer');
        expect($sent)->toHaveCount(1)->and($sent[0]['data']['numbers'])->toBe([1, 3, 4]);
        expect($sent[0]['html'])->toContain('Les chapitres 1, 3 et 4 de')->toContain('n\'ont plus de plume');

        DB::table('notifications')->delete();
        $one = withoutWriterSetup($this, ['name' => 'Seconde']);
        planChapter($one, [], [$one->alice->id]);
        depart($this, $one, $one->alice, UserDeleted::class);
        expect(collaborativeNotifications('without_writer')[0]['html'])->toContain('Le chapitre 1 de')->toContain('n\'a plus de plume');
    });

    it('says nothing for a chapter that keeps a plume or is published', function () {
        $cs = withoutWriterSetup($this);
        planChapter($cs, [], [$cs->alice->id, $cs->bob->id]);
        publishedPlannedChapter($this, $cs, [], [$cs->alice->id]);

        depart($this, $cs, $cs->alice, UserDeleted::class);

        expect(collaborativeNotifications('without_writer'))->toBe([]);
    });

    it('says nothing when a gestionnaire\'s save empties a chapter', function () {
        $cs = withoutWriterSetup($this);
        $chapter = planChapter($cs, [], [$cs->alice->id]);

        savePlanning($cs, [$chapter->id => planningRow($chapter->writing_ends_at, $chapter->publishes_at, [])], actorId: $cs->admin);

        expect(collaborativeNotifications('without_writer'))->toBe([]);
    });

    it('tells nobody when the creator leaves, is deactivated, has no staff role or is not recorded', function (string $case) {
        $cs = withoutWriterSetup($this);
        planChapter($cs, [], [$cs->alice->id]);
        $creator = User::find($cs->admin);
        match ($case) {
            'creator leaves' => joinCollaborativeStory($cs->id, $creator->id),
            'deactivated' => deactivateAccount($creator->id),
            'no staff role' => DB::table('role_user')->where('user_id', $creator->id)->delete(),
            'not recorded' => DB::table('calendar_activities')->where('id', $cs->id)->update(['created_by_user_id' => null]),
        };
        if ($case === 'creator leaves') {
            planChapter($cs, [], [$creator->id]);
            depart($this, $cs, $creator, 'leave');
        } else {
            depart($this, $cs, $cs->alice, UserDeleted::class);
        }

        expect(collaborativeNotifications('without_writer'))->toBe([]);
    })->with(['creator leaves', 'deactivated', 'no staff role', 'not recorded']);

    it('says nothing in draft, ended or archived', function (string $case) {
        $cs = withoutWriterSetup($this);
        planChapter($cs, [], [$cs->alice->id]);
        DB::table('calendar_activities')->where('id', $cs->id)->update(match ($case) {
            'draft' => ['preview_starts_at' => now()->addDay(), 'active_starts_at' => now()->addDays(7)],
            'ended' => ['preview_starts_at' => now()->subDays(10), 'active_starts_at' => now()->subDays(8), 'active_ends_at' => now()->subDay()],
            'archived' => ['archived_at' => now()->subHour()],
        });

        depart($this, $cs, $cs->alice, UserDeleted::class);

        expect(collaborativeNotifications('without_writer'))->toBe([]);
    })->with(['draft', 'ended', 'archived']);

    it('does not name the person who left', function () {
        $cs = withoutWriterSetup($this);
        planChapter($cs, [], [$cs->alice->id]);

        depart($this, $cs, $cs->alice, 'leave');

        $sent = collaborativeNotifications('without_writer')[0];
        expect(array_keys($sent['data']))->toBe(['activity_name', 'activity_id', 'numbers']);
        expect($sent['html'])->not->toContain('Alice');
        expect(DB::table('notifications')->where('content_key', 'calendar.collaborative_story.without_writer')->value('source_user_id'))->toBeNull();
    });

    it('releases the plume when the notification fails', function (string $how) {
        Exceptions::fake();
        $cs = withoutWriterSetup($this);
        $chapter = planChapter($cs, [], [$cs->alice->id]);
        failCollaborativeStoryNotifications();

        depart($this, $cs, $cs->alice, $how);

        expect($chapter->writers()->count())->toBe(0);
        expect(collaborativeStoryParticipantRow($cs->id, $cs->alice->id))->toBeNull();
        expect(collaborativeNotifications('without_writer'))->toBe([]);
        Exceptions::assertReported(RuntimeException::class);
    })->with(['leave', UserDeactivated::class, UserDeleted::class]);

    it('is offered in the preferences to staff only', function () {
        $definition = app(NotificationFactory::class)->getTypeDefinition('calendar.collaborative_story.without_writer');
        expect($definition->visibleToRoles)->toBe(['moderator', 'admin', 'tech-admin']);
        expect(app(NotificationFactory::class)->getTypeDefinition('calendar.collaborative_story.planning_changed')->visibleToRoles)->toBeNull();
    });
});
