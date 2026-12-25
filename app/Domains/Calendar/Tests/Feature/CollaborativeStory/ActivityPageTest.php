<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story activity page', function () {

    it('the page opens for a confirmed member and shows the deadline', function () {
        // The test locale carries no translations: render in French to read real text.
        app()->setLocale('fr');
        $deadline = now()->addDays(3)->setTime(18, 30);
        $cs = createCollaborativeStory($this, settings: ['registration_ends_at' => $deadline]);

        $this->actingAs(alice($this))
            ->get($cs->url)
            ->assertOk()
            ->assertSee(trans('collaborative-story::collaborative-story.registration_open_until', [
                'date' => $deadline->copy()->locale('fr')->isoFormat('LLL'),
            ]));
    });

    it('says sign-up is closed once the deadline has passed', function () {
        $cs = createCollaborativeStory($this, settings: ['registration_ends_at' => now()->subHour()]);

        $this->actingAs(alice($this))
            ->get($cs->url)
            ->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.registration_closed'));
    });
});
