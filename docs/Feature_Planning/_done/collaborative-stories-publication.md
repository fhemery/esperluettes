# Collaborative writing: automatic publication at the planned date

**Status:** DONE — 2026-12-26 · **Domain(s):** `Calendar` (CollaborativeStory plugin), `Story`

## What it does

A command runs every 5 minutes. For each open « Écriture collaborative » activity it
publishes the planning's first never-published chapter once its date is reached and it is
ready. The publication goes through a new `StoryPublicApi` method and then behaves like
Story's own scheduled publication (notification to the authors, reading list, credit of
the plumes, mention, next chapter opens). Dates stay in Calendar; Story's `publish_at` is
not used. The « Dates indicatives » sentence is gone.

## Key behaviour

- **Ready means:** date reached; text not blank (tags, spaces and non-breaking spaces
  ignored; a block document with an image or caption counts); at least one plume; story
  available and the story account among its authors; the chapter has no own `publish_at`.
- **One chapter per activity per check:** only `Planning::firstUnpublished()`. A held
  chapter holds all the ones after it, even if one was published by hand out of order.
- **Window:** activity active, or ended/archived less than 24 h ago (earlier of the two
  dates). Draft or not-yet-started: nothing.
- **Held chapter:** just « En retard » (and « sans plume » to gestionnaires, existing
  rule). No new label. It leaves the state on a plume, new dates, removal, hand
  publication, or when the obstacle goes (story restored): published at the next check.
- **Ever published = never again:** `first_published_at` set or status published/withdrawn
  is refused; a withdrawn or deleted chapter is never republished or recreated.
- **Account's own date wins:** a chapter with its own `publish_at` is left to
  `story:publish-scheduled-chapters`; Story's `publish()` refuses it.
- **Dates past at the release stay manual (D4):** `calendar_collaborative_story_settings.automatic_after`
  is set by the migration, once, to « now » on every existing row; `null` on rows created
  later. A chapter is automatic only if `automatic_after` is null or strictly earlier than
  its date. Equal date = manual. Compared in SQL only, so a check running before the
  migration publishes nothing. Not fillable; saving settings keeps it. A chapter re-dated
  through `savePlanning()` after the release becomes automatic.
- **Failure isolation:** `settle()` then `publishDue()` per activity, each in its own
  `try`/`report()`; the command prints counts and always returns success.
- Every chapter reads « En retard » from its date to the next check (≤ 5 min).
- A chapter form opened before the publication and saved after it, without « publié »,
  withdraws the chapter (already true with Story's schedule; not fixed here).
- Moving the end of a finished activity later resumes automatic publication at once.

## Where the code lives

| Concern | Path |
|---------|------|
| Story API | `app/Domains/Story/Public/Api/StoryPublicApi.php` → `publishChapterDraft(storyId, ownerId, chapterId): bool` |
| Story service | `app/Domains/Story/Private/Services/ChapterDraftService.php` → `publish()` (transaction, row lock, refusals, then the unchanged `ChapterService::publishScheduledChapter()`) |
| Auto-publisher | `app/Domains/Calendar/Private/Activities/CollaborativeStory/Services/CollaborativeStoryAutoPublisher.php` (`openActivityIds()`, `publishDue()`) |
| Command | `…/CollaborativeStory/Console/PublishCollaborativeChaptersCommand.php` (`calendar:collaborative-story-publish`), registered in `CollaborativeStoryServiceProvider` |
| Schedule | `bootstrap/app.php`, after `story:publish-scheduled-chapters` |
| Planning helper | `…/Support/Planning.php::firstUnpublished()` (also used by `panelFor()`) |
| Migration | `…/Database/Migrations/2026_12_29_100000_add_automatic_after_…` |
| Tests | `…/Tests/Feature/CollaborativeStory/{AutoPublisherTest,AutomaticPublicationReleaseTest,PublishCollaborativeChaptersCommandTest}.php`, `app/Domains/Story/Tests/Feature/StoryPublicApiPublishDraftTest.php`; helpers `dueChapter()`, `otherDueChapter()` in `helpers.php` |

## Extension points used

None new. No deptrac edge, no route, no permission, no event, no notification type: the
existing `ChapterPublished` and Story's « publié automatiquement » notification.

## Decisions worth remembering

- **Lock order:** `ActivityLock` is the first statement of the transaction, the chapter
  row is locked later (inside Story). `settle()` stays outside the locking transaction.
- **`ChapterService` is unchanged:** it trusts the model it gets, so `publish()` hands it
  the freshly locked one; works in a savepoint, and the post-commit listener runs after
  the outer commit. Hence no checkpoint on Story's schedule.
- **Release moment per row, not global (A16):** the test is on the chapter's current date,
  not on when the planning was saved. Rejected: a site-wide date, or comparing with
  `updated_at`.
- **Calendar decides date, plume, window and `automatic_after`; Story's `publish()` decides
  the rest** (author, chapter of the story, ever published, own `publish_at`, blank text)
  and returns false without a trace. Blank text is tested once, in Story.
- **No switch per activity (A8)**, no label for the reasons (A7, A12).
- SQLite ignores row locks: the tests prove query order and sequential outcomes only.

## Not done

- **Non-goals:** notifications to plumes and gestionnaires → next task
  [`collaborative-stories-notifications`](../collaborative-stories-notifications/00-request.md);
  fixing the stale-form withdrawal (A14); a lock on the ordinary chapter form (A18: two
  notifications are possible if it publishes at the very instant of the check).
- **No e2e spec** was added (nothing browser-only); nothing to retire.
- **Visual QA** ran on the e2e app. Confirmed non-participant row only covered by PHP
  tests (no such seeded account).
- **Open, not pushed to the backlog:** the admin planning still shows « Chapitre publié :
  ses plumes et ses dates ne changent plus. » on a withdrawn chapter (pre-existing).
- Reversible assumptions most likely to change: A2 (account's own date wins), A3 (24 h),
  A4/A17 (images count as text), A15.
