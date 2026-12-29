<?php

use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Public\Api\StoryPublicApi;
use App\Domains\Story\Public\Contracts\ChapterDraftDto;
use App\Domains\Story\Public\Contracts\ChapterDraftException;
use App\Domains\Story\Public\Contracts\ChapterDraftRefusal;
use App\Domains\Story\Public\Events\ChapterUpdated;
use App\Domains\Story\Public\Notifications\CoAuthorChapterCreatedNotification;
use App\Domains\Story\Public\Notifications\CoAuthorChapterUpdatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('saveChapterDraft: creation', function () {
    it('creates an unpublished chapter at the end of the story without spending any credit', function () {
        $owner = alice($this);
        $plume = bob($this);
        $story = publicStory('Jardin', $owner->id);
        $existing = createPublishedChapter($this, $story, $owner);
        $credits = draftApi()->getAvailableChapterCredits($owner->id);
        $plumeCredits = draftApi()->getAvailableChapterCredits($plume->id);

        $dto = draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, null, 'Chapitre deux', '<p>Il était une fois</p>', null, null);

        expect($dto)->toBeInstanceOf(ChapterDraftDto::class)
            ->and($dto->title)->toBe('Chapitre deux')
            ->and($dto->content)->toBe('<p>Il était une fois</p>')
            ->and($dto->authorNote)->toBeNull()
            ->and($dto->isBlockDocument)->toBeFalse()
            ->and($dto->fingerprint)->not->toBe('');

        $chapter = Chapter::findOrFail($dto->id);
        expect($chapter->story_id)->toBe($story->id)
            ->and($chapter->status)->toBe(Chapter::STATUS_NOT_PUBLISHED)
            ->and($chapter->first_published_at)->toBeNull()
            ->and($chapter->publish_at)->toBeNull()
            ->and($chapter->sort_order)->toBeGreaterThan($existing->sort_order);

        expect(draftApi()->getAvailableChapterCredits($owner->id))->toBe($credits)
            ->and(draftApi()->getAvailableChapterCredits($plume->id))->toBe($plumeCredits);
    });

    it('creates a chapter for an owner who has no credit left', function () {
        $owner = alice($this);
        $plume = bob($this);
        $story = publicStory('Jardin', $owner->id);
        setAvailableCredits($owner->id, 0);
        setAvailableCredits($plume->id, 0);

        $dto = draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, null, 'Titre', '<p>Texte</p>', null, null);

        expect(Chapter::whereKey($dto->id)->exists())->toBeTrue()
            ->and(draftApi()->getAvailableChapterCredits($owner->id))->toBe(0);
    });
});

describe('saveChapterDraft: update', function () {
    it('updates the draft and keeps the publish_at set by the story account', function () {
        $owner = alice($this);
        $plume = bob($this);
        $story = publicStory('Jardin', $owner->id);
        $created = draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, null, 'Titre', '<p>Un</p>', null, null);
        $publishAt = now()->addDays(3)->startOfMinute();
        Chapter::whereKey($created->id)->update(['publish_at' => $publishAt]);

        $dto = draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, $created->id, 'Titre 2', '<p>Deux</p>', '<p>Note</p>', $created->fingerprint);

        $chapter = Chapter::findOrFail($created->id);
        expect($chapter->title)->toBe('Titre 2')
            ->and($chapter->content)->toBe('<p>Deux</p>')
            ->and($chapter->author_note)->toBe('<p>Note</p>')
            ->and($chapter->status)->toBe(Chapter::STATUS_NOT_PUBLISHED)
            ->and($chapter->publish_at?->toDateTimeString())->toBe($publishAt->toDateTimeString())
            ->and($dto->fingerprint)->not->toBe($created->fingerprint);

        $read = draftApi()->getChapterDraft($story->id, $owner->id, $created->id);
        expect($read->fingerprint)->toBe($dto->fingerprint)
            ->and($read->content)->toBe('<p>Deux</p>');
    });
});

describe('refusals of read and save', function () {
    it('refuses to read or save when the given owner is not an author of the story', function () {
        $owner = alice($this);
        $other = bob($this);
        $story = publicStory('Jardin', $owner->id);
        addCollaborator($story->id, $other->id, 'beta-reader');
        $chapter = createUnpublishedChapter($this, $story, $owner);
        $before = chapterRow($chapter->id);
        $fp = draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id)->fingerprint;

        expect(draftApi()->getChapterDraft($story->id, $other->id, $chapter->id))->toBeNull();
        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $other->id, $other->id, $chapter->id, 'X', '<p>X</p>', null, $fp), ChapterDraftRefusal::StoryUnavailable);
        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $other->id, $other->id, null, 'X', '<p>X</p>', null, null), ChapterDraftRefusal::StoryUnavailable);

        expect(chapterRow($chapter->id))->toBe($before)
            ->and(Chapter::where('story_id', $story->id)->count())->toBe(1);
    });

    it('refuses to read or save a chapter of another story', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $otherStory = publicStory('Autre', $owner->id);
        $chapter = createUnpublishedChapter($this, $otherStory, $owner);
        $before = chapterRow($chapter->id);
        $fp = draftApi()->getChapterDraft($otherStory->id, $owner->id, $chapter->id)->fingerprint;

        expect(draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id))->toBeNull()
            ->and(draftApi()->getChapterDraft($story->id, $owner->id, 999999))->toBeNull();
        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, $chapter->id, 'X', '<p>X</p>', null, $fp), ChapterDraftRefusal::ChapterMissing);

        expect(chapterRow($chapter->id))->toBe($before);
    });

    it('refuses to read or save a chapter that is published', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createPublishedChapter($this, $story, $owner);
        $before = chapterRow($chapter->id);

        expect(draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id))->toBeNull();
        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, $chapter->id, 'X', '<p>X</p>', null, 'any'), ChapterDraftRefusal::AlreadyPublished);

        expect(chapterRow($chapter->id))->toBe($before);
    });

    it('refuses to read or save a chapter that was published once and withdrawn', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createPublishedChapter($this, $story, $owner);
        updateChapter($this, $story, $chapter, ['published' => '0'])->assertRedirect();
        $chapter->refresh();
        expect($chapter->status)->toBe(Chapter::STATUS_NOT_PUBLISHED);
        $before = chapterRow($chapter->id);

        expect(draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id))->toBeNull();
        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, $chapter->id, 'X', '<p>X</p>', null, 'any'), ChapterDraftRefusal::AlreadyPublished);

        expect(chapterRow($chapter->id))->toBe($before);
    });

    it('refuses to read or save when the story is soft deleted', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        $fp = draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id)->fingerprint;
        $story->delete();
        $before = chapterRow($chapter->id);

        expect(draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id))->toBeNull();
        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, $chapter->id, 'X', '<p>X</p>', null, $fp), ChapterDraftRefusal::StoryUnavailable);
        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, null, 'X', '<p>X</p>', null, null), ChapterDraftRefusal::StoryUnavailable);

        expect(chapterRow($chapter->id))->toBe($before)
            ->and(Chapter::withTrashed()->where('story_id', $story->id)->count())->toBe(1);
    });

    it('refuses to save a chapter made of blocks and leaves its blocks unchanged', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        Chapter::whereKey($chapter->id)->update([
            'content_blocks' => json_encode([['type' => 'text', 'html' => '<p>Bloc</p>']]),
        ]);
        $before = chapterRow($chapter->id);
        $draft = draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id);
        expect($draft->isBlockDocument)->toBeTrue();

        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, $chapter->id, 'X', '<p>X</p>', null, $draft->fingerprint), ChapterDraftRefusal::BlockDocument);

        expect(chapterRow($chapter->id))->toBe($before);
    });

    it('refuses a save made from an old fingerprint and changes nothing', function () {
        $owner = alice($this);
        $plume = bob($this);
        $story = publicStory('Jardin', $owner->id);
        $first = draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, null, 'Titre', '<p>Un</p>', null, null);
        draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, $first->id, 'Titre', '<p>Deux</p>', null, $first->fingerprint);
        $before = chapterRow($first->id);

        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, $first->id, 'Titre', '<p>Trois</p>', null, $first->fingerprint), ChapterDraftRefusal::Stale);

        expect(chapterRow($first->id))->toBe($before);
    });

    it('refuses a save without fingerprint when the chapter exists', function () {
        $owner = alice($this);
        $plume = bob($this);
        $story = publicStory('Jardin', $owner->id);
        $first = draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, null, 'Titre', '<p>Un</p>', null, null);
        $before = chapterRow($first->id);

        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, $first->id, 'Titre', '<p>Deux</p>', null, null), ChapterDraftRefusal::Stale);

        expect(chapterRow($first->id))->toBe($before);
    });

    it('changes the fingerprint when the author edits the chapter in the normal form', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        $fp = draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id)->fingerprint;

        updateChapter($this, $story, $chapter, ['content' => '<p>Changé par le compte</p>'])->assertRedirect();

        expect(draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id)->fingerprint)->not->toBe($fp);
        expectDraftRefusal(fn () => draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, $chapter->id, 'X', '<p>X</p>', null, $fp), ChapterDraftRefusal::Stale);
    });
});

describe('saveChapterDraft: sanitising and validation', function () {
    it('sanitises text and note like the chapter form', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $html = '<p>Bonjour <script>alert(1)</script><img src="https://evil.test/x.png"> <a href="https://evil.test">lien</a></p>';

        $dto = draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, null, '  Titre  ', $html, $html, null);

        $chapter = Chapter::findOrFail($dto->id);
        foreach ([$chapter->content, $chapter->author_note] as $stored) {
            expect($stored)->not->toContain('<script')
                ->and($stored)->not->toContain('alert(1)')
                ->and($stored)->not->toContain('<img')
                ->and($stored)->not->toContain('evil.test')
                ->and($stored)->toContain('lien')
                ->and($stored)->toContain('Bonjour');
        }
        expect($chapter->title)->toBe('Titre');
    });

    it('refuses a blank text, a blank title, a title over 255 and a note over 1000 characters', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $first = draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, null, 'Titre', '<p>Un</p>', null, null);
        $before = chapterRow($first->id);

        $cases = [
            'content' => ['Titre', "<p>&nbsp; \u{00A0}</p><p><br></p>", null],
            'title' => [" &nbsp;\u{00A0} ", '<p>Texte</p>', null],
            'title ' => [str_repeat('a', 256), '<p>Texte</p>', null],
            'author_note' => ['Titre', '<p>Texte</p>', '<p>' . str_repeat('n', 1001) . '</p>'],
        ];
        foreach ($cases as $key => [$title, $content, $note]) {
            try {
                draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, $first->id, $title, $content, $note, $first->fingerprint);
                $this->fail('Expected a validation error on ' . $key);
            } catch (ValidationException $e) {
                expect(array_keys($e->errors()))->toBe([trim($key)]);
            }
        }

        expect(chapterRow($first->id))->toBe($before)
            ->and(Chapter::where('story_id', $story->id)->count())->toBe(1);

        // A note of exactly 1000 characters passes.
        draftApi()->saveChapterDraft($story->id, $owner->id, $owner->id, $first->id, 'Titre', '<p>Texte</p>', '<p>' . str_repeat('n', 1000) . '</p>', $first->fingerprint);
    });

    it('notifies the authors in the name of the acting user', function () {
        $owner = alice($this);
        $coauthor = carol($this);
        $plume = bob($this, ['name' => 'Bruno']);
        $story = publicStory('Jardin', $owner->id);
        addCollaborator($story->id, $coauthor->id, 'author');

        $first = draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, null, 'Titre', '<p>Un</p>', null, null);
        $created = getLatestNotificationByKey(CoAuthorChapterCreatedNotification::type());
        expect($created)->not->toBeNull()
            ->and($created->source_user_id)->toBe($plume->id)
            ->and(getNotificationTargetUserIds($created->id))->toEqualCanonicalizing([$owner->id, $coauthor->id]);

        draftApi()->saveChapterDraft($story->id, $owner->id, $plume->id, $first->id, 'Titre', '<p>Deux</p>', null, $first->fingerprint);
        $updated = getLatestNotificationByKey(CoAuthorChapterUpdatedNotification::type());
        expect($updated)->not->toBeNull()
            ->and($updated->source_user_id)->toBe($plume->id)
            ->and(getNotificationTargetUserIds($updated->id))->toEqualCanonicalizing([$owner->id, $coauthor->id]);
    });
});

describe('appendChapterCredit', function () {
    it('appends an escaped credit line after the note, or as the whole note', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $withNote = createPublishedChapter($this, $story, $owner, ['author_note' => '<p>Ma note</p>']);
        $withoutNote = createPublishedChapter($this, $story, $owner);

        expect(draftApi()->appendChapterCredit($story->id, $withNote->id, 'Chapitre écrit par <b>x</b>.'))->toBeTrue()
            ->and(draftApi()->appendChapterCredit($story->id, $withoutNote->id, 'Chapitre écrit par Alice et Bruno.'))->toBeTrue();

        expect($withNote->fresh()->author_note)->toBe('<p>Ma note</p><p>Chapitre écrit par &lt;b&gt;x&lt;/b&gt;.</p>')
            ->and($withoutNote->fresh()->author_note)->toBe('<p>Chapitre écrit par Alice et Bruno.</p>');
    });

    it('does not append a credit to a never published chapter or to a chapter of another story', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $otherStory = publicStory('Autre', $owner->id);
        $draft = createUnpublishedChapter($this, $story, $owner);
        $foreign = createPublishedChapter($this, $otherStory, $owner);
        $draftBefore = chapterRow($draft->id);
        $foreignBefore = chapterRow($foreign->id);

        expect(draftApi()->appendChapterCredit($story->id, $draft->id, 'Chapitre écrit par Alice.'))->toBeFalse()
            ->and(draftApi()->appendChapterCredit($story->id, $foreign->id, 'Chapitre écrit par Alice.'))->toBeFalse()
            ->and(draftApi()->appendChapterCredit($story->id, 999999, 'Chapitre écrit par Alice.'))->toBeFalse();

        expect(chapterRow($draft->id))->toBe($draftBefore)
            ->and(chapterRow($foreign->id))->toBe($foreignBefore);
    });

    it('emits no event and keeps last_edited_at when appending a credit', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createPublishedChapter($this, $story, $owner);
        $lastEdited = chapterRow($chapter->id)['last_edited_at'];
        $updates = countEvents(ChapterUpdated::name());
        $this->travel(5)->minutes();

        expect(draftApi()->appendChapterCredit($story->id, $chapter->id, 'Chapitre écrit par Alice.'))->toBeTrue();

        expect(chapterRow($chapter->id)['last_edited_at'])->toBe($lastEdited)
            ->and(countEvents(ChapterUpdated::name()))->toBe($updates);
    });
});

describe('getChapterDraft: isBlank', function () {
    it('says a draft is blank exactly when publication refuses it for its text', function (string $content, ?array $blocks, bool $blank) {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        $update = ['content' => $content];
        if ($blocks !== null) {
            $update['content_blocks'] = json_encode($blocks);
        }
        Chapter::whereKey($chapter->id)->update($update);

        $draft = draftApi()->getChapterDraft($story->id, $owner->id, $chapter->id);
        $published = draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id);

        expect($draft->isBlank)->toBe($blank)->and($published)->toBe(! $blank);
    })->with([
        'text' => ['<p>Il était une fois</p>', null, false],
        'empty' => ['', null, true],
        'nbsp entity' => ['<p>&nbsp;</p>', null, true],
        'raw nbsp' => ["<p>\u{00A0}\u{00A0}</p>", null, true],
        'image alone' => ['<figure><img src="a.png"></figure>', [['type' => 'image', 'src' => 'a.png']], true],
        'image with a caption' => ['<figure><img src="a.png"><figcaption>Un jardin</figcaption></figure>', [['type' => 'image', 'src' => 'a.png', 'caption' => 'Un jardin']], false],
    ]);
});
