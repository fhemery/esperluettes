<?php

use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Settings\Public\Api\SettingsPublicApi;
use App\Domains\Statistics\Public\Providers\StatisticsServiceProvider;
use App\Domains\Story\Public\Providers\StoryServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    app()->setLocale('fr');
});

describe('Statistics profile tab', function () {
    it('shows the six figures to a confirmed member', function () {
        [$author] = seedStatisticsAuthor($this);

        $html = $this->actingAs(carol($this))->get(statisticsTabUrl($author))
            ->assertOk()
            ->assertSee(STATISTICS_TAB_MARKER, false)
            ->getContent();

        expect(statisticsFigure($html, 'stat-stories'))->toBe('1')
            ->and(statisticsFigure($html, 'stat-chapters'))->toBe('2')
            ->and(statisticsFigure($html, 'stat-words'))->toBe('5')
            ->and(statisticsFigure($html, 'stat-comments-written'))->toBe('1')
            ->and(statisticsFigure($html, 'stat-comments-total'))->toBe('2')
            ->and(statisticsFigure($html, 'stat-comments-received'))->toBe('1');
    });

    it('lists the figures in order, with their labels', function () {
        [$author] = seedStatisticsAuthor($this);

        $response = $this->actingAs(carol($this))->get(statisticsTabUrl($author))->assertOk();
        $html = $response->getContent();

        $positions = array_map(fn (string $id) => strpos($html, "data-test-id=\"{$id}\""), [
            'stat-stories', 'stat-chapters', 'stat-words',
            'stat-comments-written', 'stat-comments-total', 'stat-comments-received',
        ]);
        expect($positions)->not->toContain(false);
        $sorted = $positions;
        sort($sorted);
        expect($positions)->toBe($sorted);

        $response->assertSeeInOrder([
            'Histoires', 'Chapitres', 'Mots',
            'Commentaires écrits', 'Commentaires et réponses écrits', 'Commentaires reçus',
        ]);
        $response->assertDontSee('Total commentaires');
    });

    it('shows the same figures to the owner and to another member', function () {
        [$author] = seedStatisticsAuthor($this);
        $ids = ['stat-stories', 'stat-chapters', 'stat-words', 'stat-comments-written', 'stat-comments-total', 'stat-comments-received'];

        $own = $this->actingAs($author)->get(statisticsTabUrl($author))->assertOk()->getContent();
        $other = $this->actingAs(carol($this))->get(statisticsTabUrl($author))->assertOk()->getContent();

        $ownFigures = array_map(fn ($id) => statisticsFigure($own, $id), $ids);
        expect($ownFigures)->toBe(array_map(fn ($id) => statisticsFigure($other, $id), $ids))
            ->and($ownFigures)->toBe(['1', '2', '5', '1', '2', '1']);
    });

    it('shows zeros on an empty profile', function () {
        $owner = daniel($this);

        $html = $this->actingAs(carol($this))->get(statisticsTabUrl($owner))
            ->assertOk()
            ->assertSee(STATISTICS_TAB_MARKER, false)
            ->getContent();

        foreach (['stat-stories', 'stat-chapters', 'stat-words', 'stat-comments-written', 'stat-comments-total', 'stat-comments-received'] as $id) {
            expect(statisticsFigure($html, $id))->toBe('0');
        }
    });

    it('redirects a guest to login and hides the tab from the strip', function () {
        $owner = alice($this);

        $this->get(statisticsTabUrl($owner))->assertRedirect(route('login'));

        $response = $this->get(route('profile.show', statisticsProfileSlug($owner)))->assertOk();
        expect(statisticsStripKeys($response))->not->toContain('statistics');
    });

    it("sends a non-confirmed member back to the default tab of someone else's profile", function () {
        $owner = alice($this);
        $viewer = daniel($this, [], true, [Roles::USER]);

        $this->actingAs($viewer)->get(statisticsTabUrl($owner))
            ->assertRedirect(route('profile.show', statisticsProfileSlug($owner)));

        $response = $this->actingAs($viewer)->get(route('profile.show', statisticsProfileSlug($owner)))->assertOk();
        expect(statisticsStripKeys($response))->not->toContain('statistics');
    });

    it('shows a non-confirmed member their own tab', function () {
        $owner = daniel($this, [], true, [Roles::USER]);

        $response = $this->actingAs($owner)->get(statisticsTabUrl($owner))
            ->assertOk()
            ->assertSee(STATISTICS_TAB_MARKER, false)
            ->assertSee('Mes statistiques');
        expect(statisticsStripKeys($response))->toContain('statistics');
    });

    it('hides the tab from confirmed members once the owner hides it', function () {
        $owner = alice($this);
        $viewer = carol($this);

        $response = $this->actingAs($viewer)->get(route('profile.show', statisticsProfileSlug($owner)))->assertOk();
        expect(statisticsStripKeys($response))->toContain('statistics');

        hideStatisticsTab($owner);

        $this->actingAs($viewer)->get(statisticsTabUrl($owner))
            ->assertRedirect(route('profile.show', statisticsProfileSlug($owner)));
        $response = $this->actingAs($viewer)->get(route('profile.show', statisticsProfileSlug($owner)))->assertOk();
        expect(statisticsStripKeys($response))->not->toContain('statistics');
    });

    it('keeps a hidden tab visible to its owner, moderators, admins and tech admins', function () {
        $owner = alice($this);
        hideStatisticsTab($owner);

        foreach ([$owner, moderator($this), admin($this), techAdmin($this)] as $viewer) {
            $this->actingAs($viewer)->get(statisticsTabUrl($owner))
                ->assertOk()
                ->assertSee(STATISTICS_TAB_MARKER, false);
        }
    });

    it('keeps the comment figures when the comments tab is hidden, and the comments tab when statistics are hidden', function () {
        [$author] = seedStatisticsAuthor($this);
        $viewer = carol($this);
        $settings = app(SettingsPublicApi::class);

        $settings->setValue($author->id, StoryServiceProvider::TAB_PROFILE, StoryServiceProvider::KEY_HIDE_COMMENTS_SECTION, true);

        $html = $this->actingAs($viewer)->get(statisticsTabUrl($author))->assertOk()->getContent();
        expect(statisticsFigure($html, 'stat-comments-written'))->toBe('1')
            ->and(statisticsFigure($html, 'stat-comments-total'))->toBe('2')
            ->and(statisticsFigure($html, 'stat-comments-received'))->toBe('1');

        $settings->setValue($author->id, StoryServiceProvider::TAB_PROFILE, StoryServiceProvider::KEY_HIDE_COMMENTS_SECTION, false);
        hideStatisticsTab($author);

        $slug = statisticsProfileSlug($author);
        $this->actingAs($viewer)->get(route('profile.show.tab', [$slug, 'comments']))->assertOk();
        $this->actingAs($viewer)->get(statisticsTabUrl($author))->assertRedirect(route('profile.show', $slug));
    });

    it('registers the preference, off by default, in the profile privacy section', function () {
        $parameter = app(SettingsPublicApi::class)->getParameter(
            StatisticsServiceProvider::TAB_PROFILE,
            StatisticsServiceProvider::KEY_HIDE_STATISTICS_TAB,
        );

        expect($parameter)->not->toBeNull()
            ->and($parameter->sectionId)->toBe(StatisticsServiceProvider::SECTION_PRIVACY)
            ->and($parameter->default)->toBeFalse()
            ->and(__($parameter->nameKey))->toBe('Masquer mes statistiques');

        $owner = alice($this);
        expect(app(SettingsPublicApi::class)->getValue(
            $owner->id,
            StatisticsServiceProvider::TAB_PROFILE,
            StatisticsServiceProvider::KEY_HIDE_STATISTICS_TAB,
        ))->toBeFalse();
    });

    it('tells the owner whether the tab is visible to others', function () {
        $owner = alice($this);

        $html = $this->actingAs($owner)->get(statisticsTabUrl($owner))
            ->assertOk()
            ->assertSee('data-test-id="profile-tab-visibility"', false)
            ->getContent();
        expect($html)->not->toContain('visibility_off');

        // Another owner: Settings memoises values per user for the request, and the
        // test app reuses the profile controller across requests.
        $hiding = daniel($this);
        hideStatisticsTab($hiding);
        $this->actingAs($hiding)->get(statisticsTabUrl($hiding))->assertOk()->assertSee('visibility_off');

        $other = bob($this);
        $viewer = carol($this);
        $this->actingAs($viewer)->get(statisticsTabUrl($other))
            ->assertOk()
            ->assertDontSee('data-test-id="profile-tab-visibility"', false);
    });

    it('comes last in the tab strip', function () {
        $owner = alice($this);

        $response = $this->actingAs(moderator($this))->get(route('profile.show', statisticsProfileSlug($owner)))->assertOk();
        $keys = statisticsStripKeys($response);

        expect(end($keys))->toBe('statistics')
            ->and($keys)->toContain('fanarts');
    });
});
