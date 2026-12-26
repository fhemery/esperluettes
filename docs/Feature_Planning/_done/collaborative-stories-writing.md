# Calendar — collaborative writing: chapter planning, writing form and credit

**Status:** DONE — 2026-12-26 · **Domain(s):** `Calendar` (CollaborativeStory plugin), `Story`

## What it does

Slice 2 of 3 of *Écriture collaborative* (slice 1: [`collaborative-stories-activities`](./collaborative-stories-activities.md)).
Gestionnaires plan the chapters on the activity's edit page (plumes, writing deadline, indicative
publication date). A plume writes the chapter in turn from the activity page; the text is saved as
an unpublished chapter of the base story. The story account publishes by hand from the usual chapter
form; the plumes are then credited once in the author note. Story gains a narrow draft API so that
Calendar never touches `Story\Private`.

## Key behaviour

- **Who sees the planning:** confirmed participants and gestionnaires (moderator, admin, tech-admin).
  Everyone else gets nothing, not even the chapter count.
- **Who gets a draft's text/title/slug:** current plumes of the chapter in turn (via `WritingPanel`),
  gestionnaires and story authors. `PlannedChapterView` has no field for them. A plume opening the
  draft at its normal address gets 404.
- **Turn:** the first never-published chapter, only while the activity is active. One chapter open at a time.
- **Statuses** (first that applies): Publié/Dépublié, En retard, À venir, Écrit, En cours d'écriture.
  Computed only in `CollaborativeStoryPlanningReader::read()`. « En retard » beats « À venir ».
- **Dates never shift by themselves.** Deadline > previous publication (real one once published);
  publication ≥ deadline; all inside the active period; new/changed dates in the future; ≤ 50 chapters.
- **Published chapters are frozen** (plumes, dates). A chapter without plume waits; gestionnaires see « sans plume ».
- **Base story:** locked from the first saved text (`writing_started_at`, kept even if the story is deleted).
  One unfinished collaborative activity per story; existing sharers keep it, get a warning, cannot save a planning.
- **Date observer** refuses an end/archive before an unpublished planned publication, a start after a deadline,
  and reopening a finished activity whose story is used elsewhere.
- **Withdrawal / deactivation / deletion** unassigns the plume from unpublished chapters (text stays).
- **Stale writes:** Story's fingerprint (SHA-256 of title, text, note, blocks). A save from an old (or null
  with existing chapter) fingerprint is refused once; the plume sees both versions. After a conflict the form
  carries the current fingerprint; after any other error the posted one (null included, tested with `array_key_exists`).
- **Mention:** « Chapitre écrit par Alice, Bruno et Chloé. », alphabetical ignoring case/accents, plumes at
  publication, escaped, added once after commit (`credited_at`), even beyond 1000 chars, never restored.
  A failure never undoes the publication; `settle()` (first thing in each planning save) repairs it.
- **Note limit** for plumes: `max(1, 1000 − mention length)` (`maxstripped:0` would accept anything).
- **Edit page tabs** (Calendar, generic): Planning, Inscriptions (staff only, count badge), Paramètres. First tab:
  Paramètres with no sign-up; Inscriptions while sign-ups run with no planning; Planning after; the tab with the error after a refusal.

## Where the code lives

`CS/` = `app/Domains/Calendar/Private/Activities/CollaborativeStory/`

| Concern | Path |
|---------|------|
| Story draft API | `Story/Public/Api/StoryPublicApi` (`getChapterDraft`, `saveChapterDraft`, `appendChapterCredit`), `Story/Private/Services/ChapterDraftService`, `Public/Contracts/ChapterDraft*` |
| Story shared saves | `Story/Private/Support/ChapterHtml`, `ChapterFields`, `ChapterService::persistNewChapter/persistChapterChanges` |
| Planning | `CS/Services/CollaborativeStoryPlanningReader`, `…PlanningService`, `CS/Support/Planning*`, `ActivityLock` |
| Writing | `CS/Services/CollaborativeStoryWritingService` (`refusalFor`, `noteLimit`, `save`, `panelFor`), `CS/Support/WritingRefusal` |
| Mention | `CS/Services/CollaborativeStoryPublicationService`, `CS/Listeners/RecordPlannedChapterPublication`, `CS/Support/WritersCredit` |
| Guards | `CS/Observers/GuardCollaborativeActivityDates`, `CollaborativeStoryConfigService` |
| Routes | `PUT /admin/calendar/collaborative-story/{activity}/planning`; `PUT /calendar/collaborative-story/{activity}/chapters/{plannedChapterId}` (`collaborative-story.chapters.update`) |
| Views | `CS/Resources/views/partials/_planning*`, `_writing`, `_typed-text`; `CS/View/Models/*`; Calendar `admin-tab` / `admin-tab-panel` components |
| Tests | `app/Domains/Calendar/Tests/Feature/CollaborativeStory/`, `Story/Tests/Feature/StoryPublicApiChapterDraftTest` |
| Migrations | `CS/Database/Migrations/2026_12_28_*` |
| Seeder | `Calendar/Database/Seeders/E2eCollaborativeStorySeeder` (two planned activities) |

## Extension points used

- Event bus: `Story::ChapterPublished` → `RecordPlannedChapterPublication`; `UserDeleted`/`UserDeactivated` release plumes.
- Eloquent observer on `Activity` (this type only); Calendar edit-page stacks `activity-admin-tabs`, `activity-admin-tab-panels`, `activity-config-extras`.

## Decisions worth remembering

- **Lock order: activity row, then chapter row**, the activity lock as the first statement of the transaction.
  Where the activity form already read, planning/settings are read `lockForUpdate()`. `releaseWriter()` takes the
  already-locked activity; `removeUser()` reads activity ids before its transaction (A33). `settle()` runs before
  the save's transaction, so « lock first » holds for the transaction only (A32).
- **Planned date lives in Calendar**, not in Story's `publish_at` (a plume's save keeps the row's own `publish_at`).
- **Narrow API instead of making plumes collaborators**: collaborators can edit every chapter. Story re-checks
  everything (owner among authors, same story, never published once, no blocks, fingerprint) even if Calendar errs.
  Story locks only the chapter row (never the story row: deadlock with publish).
- **Draft is created at first save**, not at assignment; two first saves → the second finds `chapter_id`, gets `Stale`.
- **Code differs from plan:** `panelFor()` reads the first *unpublished* chapter, not `inTurn()` (so `not_active` can show);
  a chapter of a later turn gets no panel. Title/link use the base story's slug (planned chapter assumed in that story).
  The mention's tab opening rule and sign-up cards were added at try-out, not planned.
- Block-document chapter: `getChapterDraft()` returns it (`isBlockDocument`), only the save refuses it.
- Tests must `setLocale('fr')` for the mention; helpers in `CST/helpers.php`.

## Not done

- **Non-goals:** publishing automatically at the planned date; notifications and reminders; advanced mode, images,
  autosave, history in the plume's form; reordering/inserting chapters; shifting dates in one click; approval before
  publication; removing a participant; Discord publication.
- **Rows in BACKLOG:** [`collaborative-stories-publication`](../collaborative-stories-publication/00-request.md),
  [`collaborative-stories-notifications`](../collaborative-stories-notifications/00-request.md) (already there).
- **Unverified:** two parallel first saves and the after-commit mention transactions on MySQL; the whole
  plume-writes → author-publishes → mention loop in one browser run (covered piecewise by PHP and the spec).
- **Risks accepted:** the story account's own chapter form is not stale-protected; a note over 1000 chars (note +
  mention) is refused by the ordinary form at the account's next edit; two activities attached to one story at the
  same instant can both pass (planning save re-checks); `getChaptersByIds()` loads full texts for each planning display.
- **E2E:** the feature spec `collaborative-stories-writing.spec.ts` (15 tests), `CollaborativeStoryPage` and `COLLAB`
  fixtures were deleted; the `tab()`/`tabPanel()` members of `AdminActivityFormPage` too (no caller). The paginated walk of
  `gotoEditByName` stays (used by `confirm-modal.spec.ts`). Browser-only checks of this feature are therefore no longer
  automated; none was judged to guard something used across the app.
