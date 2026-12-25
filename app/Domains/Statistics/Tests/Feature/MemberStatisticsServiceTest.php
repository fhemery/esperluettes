<?php

use App\Domains\Comment\Private\Models\Comment;
use App\Domains\Comment\Private\Services\CommentService;
use App\Domains\Statistics\Private\Services\MemberStatisticsService;
use App\Domains\Statistics\Private\Support\MemberStatistics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

function memberStats(int $userId): MemberStatistics
{
    return app(MemberStatisticsService::class)->forMember($userId);
}

/** Post a comment as $user on a chapter; returns the comment id. */
function commentAs($t, $user, object $chapter, ?int $parent = null): int
{
    $t->actingAs($user);

    return createComment('chapter', $chapter->id, generateDummyText(150), $parent);
}

function lastOf(array $series): float
{
    return $series === [] ? 0.0 : (float) end($series)->cumulativeValue;
}

describe('MemberStatisticsService', function () {
    it('gives zeros and empty series to a member with no activity', function () {
        $alice = alice($this);

        $s = memberStats($alice->id);

        expect($s->stories)->toBe(0)
            ->and($s->chapters)->toBe(0)
            ->and($s->words)->toBe(0)
            ->and($s->rootCommentsWritten)->toBe(0)
            ->and($s->totalCommentsWritten)->toBe(0)
            ->and($s->rootCommentsReceived)->toBe(0)
            ->and($s->writtenSeries)->toBe([])
            ->and($s->receivedSeries)->toBe([]);
    });

    it('counts stories, chapters and words of published chapters in visible stories only', function () {
        $alice = alice($this);
        $pub = publicStory('Pub', $alice->id);
        $com = communityStory('Com', $alice->id);
        $priv = privateStory('Priv', $alice->id);
        createPublishedChapter($this, $pub, $alice, ['content' => '<p>one two three</p>']);
        createPublishedChapter($this, $pub, $alice, ['content' => '<p>four five</p>']);
        createPublishedChapter($this, $com, $alice, ['content' => '<p>six</p>']);
        createPublishedChapter($this, $priv, $alice, ['content' => '<p>seven eight</p>']);
        createUnpublishedChapter($this, $pub, $alice, ['content' => '<p>draft draft draft</p>']);

        $s = memberStats($alice->id);

        expect($s->stories)->toBe(2)
            ->and($s->chapters)->toBe(3)
            ->and($s->words)->toBe(6);
    });

    it('does not count a visible story without a published chapter', function () {
        $alice = alice($this);
        $story = publicStory('Empty', $alice->id);
        createUnpublishedChapter($this, $story, $alice);
        publicStory('Nothing', $alice->id);

        expect(memberStats($alice->id)->stories)->toBe(0);
    });

    it('follows chapter publication, unpublication and word count changes', function () {
        $alice = alice($this);
        $story = publicStory('Pub', $alice->id);
        $chapter = createUnpublishedChapter($this, $story, $alice, ['content' => '<p>one two</p>']);

        expect(memberStats($alice->id)->chapters)->toBe(0);

        $this->actingAs($alice);
        updateChapter($this, $story, $chapter, ['published' => '1'])->assertRedirect();
        $s = memberStats($alice->id);
        expect($s->stories)->toBe(1)->and($s->chapters)->toBe(1)->and($s->words)->toBe(2);

        updateChapter($this, $story, $chapter->fresh(), ['content' => '<p>one two three four</p>'])->assertRedirect();
        expect(memberStats($alice->id)->words)->toBe(4);

        updateChapter($this, $story, $chapter->fresh(), ['published' => '0'])->assertRedirect();
        $s = memberStats($alice->id);
        expect($s->stories)->toBe(0)->and($s->chapters)->toBe(0)->and($s->words)->toBe(0);
    });

    it('drops and restores everything when a story goes private and back, for author and commenters', function () {
        $alice = alice($this);
        $bob = bob($this);
        $story = publicStory('Pub', $alice->id);
        $chapter = createPublishedChapter($this, $story, $alice);
        commentAs($this, $bob, $chapter);

        setStoryVisibility($story->id, 'private');
        $a = memberStats($alice->id);
        $b = memberStats($bob->id);
        expect($a->stories)->toBe(0)->and($a->chapters)->toBe(0)->and($a->words)->toBe(0)
            ->and($a->rootCommentsReceived)->toBe(0)->and($a->receivedSeries)->toBe([])
            ->and($b->rootCommentsWritten)->toBe(0)->and($b->totalCommentsWritten)->toBe(0)
            ->and($b->writtenSeries)->toBe([]);

        setStoryVisibility($story->id, 'community');
        expect(memberStats($alice->id)->rootCommentsReceived)->toBe(1)
            ->and(memberStats($alice->id)->stories)->toBe(1)
            ->and(memberStats($bob->id)->rootCommentsWritten)->toBe(1);
    });

    it('credits every current co-author, and stops when one is removed', function () {
        $alice = alice($this);
        $bob = bob($this);
        $carol = carol($this);
        $story = publicStory('Pub', $alice->id);
        addCollaborator($story->id, $bob->id, 'author');
        addCollaborator($story->id, $carol->id, 'beta-reader');
        $chapter = createPublishedChapter($this, $story, $alice, ['content' => '<p>one two</p>']);
        commentAs($this, $carol, $chapter);

        expect(memberStats($alice->id)->words)->toBe(2)
            ->and(memberStats($bob->id)->words)->toBe(2)
            ->and(memberStats($bob->id)->rootCommentsReceived)->toBe(1)
            ->and(memberStats($carol->id)->stories)->toBe(0);

        DB::table('story_collaborators')->where('story_id', $story->id)->where('user_id', $bob->id)->delete();

        $s = memberStats($bob->id);
        expect($s->stories)->toBe(0)->and($s->words)->toBe(0)->and($s->rootCommentsReceived)->toBe(0)
            ->and(memberStats($alice->id)->words)->toBe(2);
    });

    it('counts roots and replies written separately, and only on chapters', function () {
        $alice = alice($this);
        $bob = bob($this);
        $story = publicStory('Pub', $alice->id);
        $c1 = createPublishedChapter($this, $story, $alice);
        $c2 = createPublishedChapter($this, $story, $alice);
        $aliceRoot = commentAs($this, carol($this), $c1);
        $bobRoot = commentAs($this, $bob, $c1);
        commentAs($this, $bob, $c2);
        commentAs($this, $bob, $c1, $aliceRoot);
        commentAs($this, $bob, $c1, $aliceRoot);
        $this->actingAs($bob);
        createComment('default', 1, generateDummyText(150));

        $s = memberStats($bob->id);

        expect($s->rootCommentsWritten)->toBe(2)->and($s->totalCommentsWritten)->toBe(4);
    });

    it('counts received roots by others, not replies nor the member\'s own', function () {
        $alice = alice($this);
        $bob = bob($this);
        $carol = carol($this);
        $story = publicStory('Pub', $alice->id);
        $c1 = createPublishedChapter($this, $story, $alice);
        $c2 = createPublishedChapter($this, $story, $alice);
        $own = commentAs($this, $bob, $c2);
        Comment::whereKey($own)->update(["author_id" => $alice->id]); // authors cannot post roots through the API
        commentAs($this, $bob, $c1);
        commentAs($this, $carol, $c1);
        commentAs($this, $bob, $c2);
        commentAs($this, $carol, $c2, $own);

        $s = memberStats($alice->id);

        expect($s->rootCommentsReceived)->toBe(3)
            ->and($s->rootCommentsWritten)->toBe(1)
            ->and($s->totalCommentsWritten)->toBe(1);
    });

    it('drops comments removed by moderation for writer and recipient', function () {
        $alice = alice($this);
        $bob = bob($this);
        $carol = carol($this);
        $story = publicStory('Pub', $alice->id);
        $chapter = createPublishedChapter($this, $story, $alice);
        $root = commentAs($this, $bob, $chapter);
        commentAs($this, $carol, $chapter, $root);

        expect(memberStats($alice->id)->rootCommentsReceived)->toBe(1);

        app(CommentService::class)->deleteByModeration($root);

        expect(memberStats($alice->id)->rootCommentsReceived)->toBe(0)
            ->and(memberStats($bob->id)->rootCommentsWritten)->toBe(0)
            ->and(memberStats($carol->id)->totalCommentsWritten)->toBe(0);
    });

    it('keeps counting a comment emptied by moderation', function () {
        $alice = alice($this);
        $bob = bob($this);
        $carol = carol($this);
        $story = publicStory('Pub', $alice->id);
        $chapter = createPublishedChapter($this, $story, $alice);
        $root = commentAs($this, $bob, $chapter);
        $reply = commentAs($this, $carol, $chapter, $root);

        app(CommentService::class)->emptyContentByModeration($root);
        app(CommentService::class)->emptyContentByModeration($reply);

        $b = memberStats($bob->id);
        expect(memberStats($alice->id)->rootCommentsReceived)->toBe(1)
            ->and(lastOf(memberStats($alice->id)->receivedSeries))->toBe(1.0)
            ->and($b->rootCommentsWritten)->toBe(1)
            ->and($b->totalCommentsWritten)->toBe(1)
            ->and(memberStats($carol->id)->totalCommentsWritten)->toBe(1);
    });

    it('does not change any figure when a story switches between public and community', function () {
        $alice = alice($this);
        $bob = bob($this);
        $story = publicStory('Pub', $alice->id);
        $chapter = createPublishedChapter($this, $story, $alice, ['content' => '<p>one two</p>']);
        $root = commentAs($this, $bob, $chapter);
        commentAs($this, $alice, $chapter, $root);

        $alicePublic = memberStats($alice->id);
        $bobPublic = memberStats($bob->id);
        expect($alicePublic->stories)->toBe(1)->and($bobPublic->rootCommentsWritten)->toBe(1);

        setStoryVisibility($story->id, 'community');
        expect(memberStats($alice->id))->toEqual($alicePublic)
            ->and(memberStats($bob->id))->toEqual($bobPublic);

        setStoryVisibility($story->id, 'public');
        expect(memberStats($alice->id))->toEqual($alicePublic)
            ->and(memberStats($bob->id))->toEqual($bobPublic);
    });

    it('follows a chapter unpublished by moderation', function () {
        $alice = alice($this);
        $bob = bob($this);
        $story = publicStory('Pub', $alice->id);
        $chapter = createPublishedChapter($this, $story, $alice, ['content' => '<p>one two</p>']);
        commentAs($this, $bob, $chapter);

        app(\App\Domains\Story\Private\Services\ChapterService::class)->unpublishBySlug($chapter->slug);

        $a = memberStats($alice->id);
        $b = memberStats($bob->id);
        expect($a->stories)->toBe(0)->and($a->chapters)->toBe(0)->and($a->words)->toBe(0)
            ->and($a->rootCommentsReceived)->toBe(0)
            ->and($b->rootCommentsWritten)->toBe(0)->and($b->writtenSeries)->toBe([]);
    });

    it('follows a story made private by moderation', function () {
        $alice = alice($this);
        $bob = bob($this);
        $story = publicStory('Pub', $alice->id);
        $chapter = createPublishedChapter($this, $story, $alice, ['content' => '<p>one two</p>']);
        commentAs($this, $bob, $chapter);

        app(\App\Domains\Story\Private\Services\StoryService::class)->makePrivate($story->slug);

        $a = memberStats($alice->id);
        $b = memberStats($bob->id);
        expect($a->stories)->toBe(0)->and($a->chapters)->toBe(0)->and($a->words)->toBe(0)
            ->and($a->rootCommentsReceived)->toBe(0)
            ->and($b->rootCommentsWritten)->toBe(0)->and($b->totalCommentsWritten)->toBe(0);
    });

    it('drops commenters\' comments on stories of a deactivated author with no other active author, and restores them', function () {
        $alice = alice($this);
        $bob = bob($this);
        $carol = carol($this);
        $solo = publicStory('Solo', $alice->id);
        $shared = publicStory('Shared', $alice->id);
        addCollaborator($shared->id, $carol->id, 'author');
        $soloChapter = createPublishedChapter($this, $solo, $alice);
        $sharedChapter = createPublishedChapter($this, $shared, $alice);
        commentAs($this, $bob, $soloChapter);
        commentAs($this, $bob, $sharedChapter);

        expect(memberStats($bob->id)->rootCommentsWritten)->toBe(2);

        deactivateUser($alice->fresh());
        $b = memberStats($bob->id);
        expect($b->rootCommentsWritten)->toBe(1)->and($b->totalCommentsWritten)->toBe(1)
            ->and(lastOf($b->writtenSeries))->toBe(1.0)
            ->and(memberStats($carol->id)->stories)->toBe(1)
            ->and(memberStats($carol->id)->rootCommentsReceived)->toBe(1);

        app(\App\Domains\Auth\Private\Services\UserService::class)->activateUser($alice->fresh());
        $b = memberStats($bob->id);
        expect($b->rootCommentsWritten)->toBe(2)->and($b->totalCommentsWritten)->toBe(2)
            ->and(memberStats($alice->id)->stories)->toBe(2);
    });

    it('follows deactivation, reactivation and deletion of a commenter', function () {
        $alice = alice($this);
        $bob = bob($this);
        $carol = carol($this);
        $story = publicStory('Pub', $alice->id);
        $chapter = createPublishedChapter($this, $story, $alice);
        commentAs($this, $bob, $chapter);
        commentAs($this, $carol, $chapter);

        expect(memberStats($alice->id)->rootCommentsReceived)->toBe(2);

        deactivateUser($bob->fresh());
        expect(memberStats($alice->id)->rootCommentsReceived)->toBe(1);

        app(\App\Domains\Auth\Private\Services\UserService::class)->activateUser($bob->fresh());
        expect(memberStats($alice->id)->rootCommentsReceived)->toBe(2);

        deleteUser($this, $carol);
        expect(memberStats($alice->id)->rootCommentsReceived)->toBe(1);
    });

    it('drops a commenter\'s comments on a story removed with its author', function () {
        $alice = alice($this);
        $bob = bob($this);
        $story = publicStory('Pub', $alice->id);
        $chapter = createPublishedChapter($this, $story, $alice);
        commentAs($this, $bob, $chapter);

        expect(memberStats($bob->id)->rootCommentsWritten)->toBe(1);

        deleteUser($this, $alice);

        $s = memberStats($bob->id);
        expect($s->rootCommentsWritten)->toBe(0)->and($s->totalCommentsWritten)->toBe(0)
            ->and($s->writtenSeries)->toBe([]);
    });

    it('ends each series at the matching headline figure', function () {
        $alice = alice($this);
        $bob = bob($this);
        $story = publicStory('Pub', $alice->id);
        $chapters = [];
        foreach (range(1, 4) as $i) {
            $chapters[] = createPublishedChapter($this, $story, $alice);
        }
        $ids = [];
        foreach ($chapters as $i => $chapter) {
            $ids[] = commentAs($this, $bob, $chapter);
            commentAs($this, $alice, $chapter, end($ids));
        }
        Comment::whereKey($ids[0])->update(['created_at' => now()->subDays(100)]);
        Comment::whereKey($ids[1])->update(['created_at' => now()->subDays(40)]);
        Comment::whereKey($ids[2])->update(['created_at' => now()->subDays(40)]);

        $s = memberStats($bob->id);

        expect($s->rootCommentsWritten)->toBe(4)
            ->and(count($s->writtenSeries))->toBeLessThanOrEqual(48)
            ->and(lastOf($s->writtenSeries))->toBe((float) $s->rootCommentsWritten)
            ->and($s->writtenSeries[0]->cumulativeValue)->toBe(1.0);

        $a = memberStats($alice->id);
        expect($a->rootCommentsReceived)->toBe(4)
            ->and(lastOf($a->receivedSeries))->toBe((float) $a->rootCommentsReceived)
            ->and(lastOf($a->writtenSeries))->toBe((float) $a->rootCommentsWritten);
    });

    it('runs the same number of queries for one story and for five', function () {
        $alice = alice($this);
        $bob = bob($this);

        $make = function (int $stories) use ($alice, $bob) {
            foreach (range(1, $stories) as $i) {
                $story = publicStory("S{$stories}-{$i}", $alice->id);
                $chapter = createPublishedChapter($this, $story, $alice);
                commentAs($this, $bob, $chapter);
            }
        };
        $count = function () use ($alice) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            memberStats($alice->id);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $make(1);
        $one = $count();
        $make(4);
        $five = $count();

        expect($five)->toBe($one)->and($five)->toBeLessThanOrEqual(4);
    });
});
