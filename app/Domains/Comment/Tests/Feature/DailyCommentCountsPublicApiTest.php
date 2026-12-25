<?php

declare(strict_types=1);

use App\Domains\Comment\Private\Models\Comment;
use App\Domains\Comment\Public\Api\CommentPublicApi;
use App\Domains\Comment\Public\Api\Contracts\CommentDailyCountDto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('CommentPublicApi::getDailyCountsByAuthor', function () {
    it('counts a member\'s roots and total per entity and day', function () {
        $alice = alice($this);
        $bob = bob($this);

        $this->actingAs($bob);
        $bobRoot = createComment('chapter', 101, generateDummyText(150));

        $this->actingAs($alice);
        $r1 = createComment('chapter', 101, generateDummyText(150));
        $reply = createComment('chapter', 101, generateDummyText(150), $bobRoot);
        $r2 = createComment('chapter', 202, generateDummyText(150));
        $r3 = createComment('chapter', 303, generateDummyText(150));

        Comment::whereKey([$r1, $reply])->update(['created_at' => '2026-03-01 10:00:00']);
        Comment::whereKey($r2)->update(['created_at' => '2026-03-01 23:30:00']);
        Comment::whereKey($r3)->update(['created_at' => '2026-03-04 08:00:00']);

        $result = app(CommentPublicApi::class)->getDailyCountsByAuthor('chapter', $alice->id);

        expect($result)->each->toBeInstanceOf(CommentDailyCountDto::class);
        $rows = array_map(fn (CommentDailyCountDto $d) => [$d->entityId, $d->day, $d->roots, $d->total], $result);
        expect($rows)->toHaveCount(3)
            ->and(array_slice($rows, 0, 2))->toEqualCanonicalizing([
                [101, '2026-03-01', 1, 2],
                [202, '2026-03-01', 1, 1],
            ])
            ->and($rows[2])->toBe([303, '2026-03-04', 1, 1]);
    });

    it('leaves out other entity types and soft-deleted comments', function () {
        $alice = alice($this);
        $this->actingAs($alice);

        createComment('default', 101, generateDummyText(150));
        $deleted = createComment('chapter', 101, generateDummyText(150));
        Comment::whereKey($deleted)->first()->delete();

        expect(app(CommentPublicApi::class)->getDailyCountsByAuthor('chapter', $alice->id))->toBe([]);
    });
});

describe('CommentPublicApi::getDailyRootCountsOn', function () {
    it('counts roots by others on the given entities per day, without replies', function () {
        $alice = alice($this);
        $bob = bob($this);
        $carol = carol($this);

        $this->actingAs($bob);
        $b1 = createComment('chapter', 101, generateDummyText(150));
        $b2 = createComment('chapter', 202, generateDummyText(150));
        $elsewhere = createComment('chapter', 303, generateDummyText(150));
        $otherType = createComment('default', 101, generateDummyText(150));

        $this->actingAs($carol);
        $c1 = createComment('chapter', 101, generateDummyText(150));
        $reply = createComment('chapter', 101, generateDummyText(150), $b1);

        Comment::whereKey([$b1, $b2, $reply, $elsewhere, $otherType])->update(['created_at' => '2026-03-01 10:00:00']);
        Comment::whereKey($c1)->update(['created_at' => '2026-03-02 10:00:00']);

        $result = app(CommentPublicApi::class)->getDailyRootCountsOn('chapter', [101, 202], $alice->id);

        expect($result)->toBe(['2026-03-01' => 2, '2026-03-02' => 1]);
    });

    it('leaves out the excluded author and comments of deleted members', function () {
        $alice = alice($this);
        $bob = bob($this);

        $this->actingAs($alice);
        createComment('chapter', 101, generateDummyText(150));

        $this->actingAs($bob);
        $orphan = createComment('chapter', 101, generateDummyText(150));
        Comment::whereKey($orphan)->update(['author_id' => null]);

        $this->actingAs(carol($this));
        $deleted = createComment('chapter', 101, generateDummyText(150));
        Comment::whereKey($deleted)->first()->delete();

        expect(app(CommentPublicApi::class)->getDailyRootCountsOn('chapter', [101], $alice->id))->toBe([]);
    });

    it('returns nothing for no entity', function () {
        $alice = alice($this);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = app(CommentPublicApi::class)->getDailyRootCountsOn('chapter', [], $alice->id);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        expect($result)->toBe([])
            ->and($queries)->toBe([]);
    });
});
