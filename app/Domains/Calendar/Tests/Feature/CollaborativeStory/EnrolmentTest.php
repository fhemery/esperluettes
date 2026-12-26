<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story enrolment', function () {

    it('a confirmed member signs up, edits and withdraws', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);

        $this->actingAs($alice)
            ->post(route('collaborative-story.participants.store', $cs->id), ['availability' => 'Le soir'])
            ->assertRedirect()
            ->assertSessionHas('success');
        expect(collaborativeStoryParticipantRow($cs->id, $alice->id)->availability)->toBe('Le soir');

        $this->actingAs($alice)
            ->put(route('collaborative-story.participants.update', $cs->id), ['availability' => 'Le week-end'])
            ->assertRedirect()
            ->assertSessionHas('success');
        expect(collaborativeStoryParticipantRow($cs->id, $alice->id)->availability)->toBe('Le week-end');

        $this->actingAs($alice)
            ->delete(route('collaborative-story.participants.destroy', $cs->id))
            ->assertRedirect()
            ->assertSessionHas('success');
        expect(collaborativeStoryParticipantRow($cs->id, $alice->id))->toBeNull();
    });

    it('signing up twice keeps one row', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);

        $this->actingAs($alice)->post(route('collaborative-story.participants.store', $cs->id), ['availability' => 'Premier']);
        $this->actingAs($alice)->post(route('collaborative-story.participants.store', $cs->id), ['availability' => 'Second']);

        $rows = CollaborativeStoryParticipant::query()->where('user_id', $alice->id)->get();
        expect($rows)->toHaveCount(1);
        expect($rows->first()->availability)->toBe('Second');
    });

    it('requires availability and refuses more than 1000 characters', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);
        $url = route('collaborative-story.participants.store', $cs->id);

        $this->actingAs($alice)->post($url, ['availability' => ''])->assertSessionHasErrors('availability');
        $this->actingAs($alice)->post($url, ['availability' => '   '])->assertSessionHasErrors('availability');
        $this->actingAs($alice)->post($url, ['availability' => str_repeat('a', 1001)])->assertSessionHasErrors('availability');
        expect(collaborativeStoryParticipantRow($cs->id, $alice->id))->toBeNull();

        $this->actingAs($alice)->post($url, ['availability' => str_repeat('a', 1000)])->assertSessionHasNoErrors();
        expect(collaborativeStoryParticipantRow($cs->id, $alice->id))->not->toBeNull();

        $this->actingAs($alice)->put(route('collaborative-story.participants.update', $cs->id), ['availability' => str_repeat('a', 1001)])
            ->assertSessionHasErrors('availability');
    });

    it('every write is refused after the deadline and once the activity has ended', function (string $closedBy) {
        $alice = alice($this);
        $bob = bob($this);

        if ($closedBy === 'deadline') {
            $cs = createCollaborativeStory($this, settings: ['registration_ends_at' => now()->subMinute()]);
        } else {
            $cs = createCollaborativeStory($this, [
                'preview_starts_at' => now()->subDays(10),
                'active_starts_at' => now()->subDays(5),
                'active_ends_at' => now()->subDay(),
            ], ['registration_ends_at' => now()->subDays(2)]);
        }
        joinCollaborativeStory($cs->id, $alice->id, 'Figé');

        $this->actingAs($bob)->post(route('collaborative-story.participants.store', $cs->id), ['availability' => 'Trop tard'])->assertStatus(403);
        $this->actingAs($alice)->put(route('collaborative-story.participants.update', $cs->id), ['availability' => 'Tentative'])->assertStatus(403);
        $this->actingAs($alice)->delete(route('collaborative-story.participants.destroy', $cs->id))->assertStatus(403);

        expect(collaborativeStoryParticipantRow($cs->id, $bob->id))->toBeNull();
        expect(collaborativeStoryParticipantRow($cs->id, $alice->id)->availability)->toBe('Figé');
    })->with(['deadline', 'ended']);

    it('every write is refused when role restrictions exclude the member', function () {
        $cs = createCollaborativeStory($this, ['role_restrictions' => [Roles::ADMIN]]);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id, 'Intouchable');

        $this->actingAs($alice)->post(route('collaborative-story.participants.store', $cs->id), ['availability' => 'x'])->assertStatus(404);
        $this->actingAs($alice)->put(route('collaborative-story.participants.update', $cs->id), ['availability' => 'x'])->assertStatus(404);
        $this->actingAs($alice)->delete(route('collaborative-story.participants.destroy', $cs->id))->assertStatus(404);

        expect(collaborativeStoryParticipantRow($cs->id, $alice->id)->availability)->toBe('Intouchable');
    });

    it('an activity of another type is refused', function () {
        $other = createPreviewSecretGift($this);
        $alice = alice($this);

        $this->actingAs($alice)->post(route('collaborative-story.participants.store', $other->id), ['availability' => 'x'])->assertStatus(404);
        $this->actingAs($alice)->put(route('collaborative-story.participants.update', $other->id), ['availability' => 'x'])->assertStatus(404);
        $this->actingAs($alice)->delete(route('collaborative-story.participants.destroy', $other->id))->assertStatus(404);

        expect(CollaborativeStoryParticipant::query()->count())->toBe(0);
    });

    it('a non-confirmed user and a guest are redirected and nothing is written', function () {
        $cs = createCollaborativeStory($this);
        $plain = alice($this, roles: [Roles::USER]);
        joinCollaborativeStory($cs->id, $plain->id, 'Intouchable');

        $this->actingAs($plain)->post(route('collaborative-story.participants.store', $cs->id), ['availability' => 'x'])->assertRedirect();
        $this->actingAs($plain)->put(route('collaborative-story.participants.update', $cs->id), ['availability' => 'x'])->assertRedirect();
        $this->actingAs($plain)->delete(route('collaborative-story.participants.destroy', $cs->id))->assertRedirect();
        expect(collaborativeStoryParticipantRow($cs->id, $plain->id)->availability)->toBe('Intouchable');

        CollaborativeStoryParticipant::query()->delete();
        $this->actingAs($plain)->post(route('collaborative-story.participants.store', $cs->id), ['availability' => 'x'])->assertRedirect();
        expect(CollaborativeStoryParticipant::query()->count())->toBe(0);

        Auth::logout();
        $this->post(route('collaborative-story.participants.store', $cs->id), ['availability' => 'x'])->assertRedirect(route('login'));
        $this->put(route('collaborative-story.participants.update', $cs->id), ['availability' => 'x'])->assertRedirect(route('login'));
        $this->delete(route('collaborative-story.participants.destroy', $cs->id))->assertRedirect(route('login'));
        expect(CollaborativeStoryParticipant::query()->count())->toBe(0);
    });

    it('editing without being signed up is refused', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);

        $this->actingAs($alice)
            ->put(route('collaborative-story.participants.update', $cs->id), ['availability' => 'x'])
            ->assertStatus(403);

        expect(CollaborativeStoryParticipant::query()->count())->toBe(0);
    });
});
