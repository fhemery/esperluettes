# Collaborative writing: automatic publication at the planned date — context

> The task's single working file. Every agent reads **§0 Handoff first**, then
> only the sections it needs, and writes its own section plus one Handoff entry
> before it finishes. WRAP compacts the whole thing into `README.md` and the
> folder is archived (see `.agents/loop/README.md`).
>
> A section still reading `_Not written yet._` has not been done — that is how
> `/continue-task` knows where the task stands.

**Complexity:** 3/5 · **Mode:** interactive

## 0. Handoff

What the next agent needs that the sections below do not say: a trap found, the
assumption most likely to be reversed, something deliberately left out, what to
double-check. Newest entry first; 3–8 lines each; never a summary of the
section you just wrote.

### BUILD phase 3 → VERIFY/WRAP (2026-12-26)

- The `CollaborativeStory/README.md` now has an « Automatic publication » section; the domain docs carry no link to planning. The e2e seed is untouched (§3.2 checks use the command by hand). `APP_LOCALE=fr` in production is still an open item (§3.3).

### BUILD phase 2 → phase 3 (2026-12-26)

- `publishDue()` lets a `QueryException` through (unknown `automatic_after` on MySQL before the migration): the command's per-activity `try`/`report()` is what keeps the others going.
- `openActivityIds()` loads every activity of the type and filters in PHP with the same predicate as `publishDue()`; no SQL window, on purpose (one predicate).
- `publishDue()` also refuses an activity of another type, so the command may pass any id.

### BUILD phase 1 → phase 2 (2026-12-26)

- `StoryPublicApi::publishChapterDraft()` is in: it locks the chapter inside its own transaction (nests as a savepoint under Calendar's outer one). It does not check order or date; Calendar must.
- Blank test uses the stored `content` column (rendered HTML), so a block document of images only is refused, a caption counts.

### DESIGN+PLAN → BUILD (2026-12-26)

- **Riskiest: phase 2.** A wrong publication notifies readers and cannot be taken back. The whole D4 rule is one SQL comparison on `automatic_after`; keep it in SQL (§2.2: a check that runs after the code is deployed but before the migration must publish nothing).
- Checked in the code: `publishScheduledChapter()` works unchanged inside an outer transaction (savepoint) when given a freshly locked model, and `RecordPlannedChapterPublication` runs after the *outer* commit. So Story's schedule is untouched and there is no checkpoint row. If a phase finds it must change that method, stop and add one.
- `phpunit.xml` runs with the `en` locale: any test reading the mention needs `app()->setLocale('fr')`.
- SQLite ignores row locks: tests prove query order and sequential outcomes only.
- Likeliest reversed: A2, A3, A14 (a chapter form opened before the publication and saved after it withdraws the chapter; existing behaviour, not fixed here).
- §1 corrected by DESIGN: rows A13, A14 and A15, and the texts that point to them.

### REFINE → DESIGN+PLAN (2026-12-26)

- **Ready for DESIGN: Q1 is answered (D4): dates already past at the release stay manual.** DESIGN picks how the release moment is recorded. The test is on the chapter's current publication date, not on when the planning was saved or the activity created; publication by hand and the next chapter's turn are unaffected.
- Likeliest reversed: A2 (the story account's own date wins), A3 (24 h after the end), A4 (images only = no text).
- Request vs shipped code: « En retard » and « sans plume » already exist (`CollaborativeStoryPlanningReader::statusOf`, `PlanningViewBuilder`); « sans plume » only shows for the chapter in turn while the activity is active. A late chapter cannot take a new plume without a new publication date, and in practice a new writing deadline; no planning change at all after the end.
- `ChapterService::publishScheduledChapter()` sends the authors' « publié automatiquement » notification and emits `ChapterPublished`; it re-checks only « status is published », so a withdrawn chapter would be republished: the new Story method must test `first_published_at`.
- Parked for DESIGN: the request's design constraints (dates stay in Calendar, one `StoryPublicApi` method, lock activity then chapter, `settle()`, one failure does not stop others, no new deptrac edge). `settle()` must stay outside the locking transaction. Calendar needs a way to know whether a chapter has its own Story `publish_at` (A2).
- `CollaborativeStory/README.md` (« Not built », « Not done ») and the `form.indicative` lang key and its two views must be updated.

## 1. Functional spec

> REFINE. **What** the feature does, never **how**. Everything here is either
> confirmed by the user or a recorded assumption (§4).

### 1.1 Overview

In an « Écriture collaborative » activity, a planned chapter is published by itself at its
planned publication date, so that nobody has to be there. A chapter that cannot be
published waits, and the following ones wait behind it.

### 1.2 Vocabulary

| Term | Meaning |
|------|---------|
| Compte de l'histoire | The account (author of the base story) recorded when the story was attached. |
| Plume | Participant assigned to a planned chapter. |
| Publication prévue | The planned publication date; from now on the chapter is published at that date. |
| En retard | Existing status: unpublished, with the publication date passed, or the writing deadline passed with no text. |
| Chapitre retenu | A chapter whose date has passed and which cannot be published yet. No new label: it shows « En retard ». |
| Mise en service | The single moment the version with automatic publication is first put into service on the site. Later deployments and restarts do not move it. |

### 1.3 Roles & visibility

Nothing changes in who sees or does what. The planning stays visible to confirmed
participants and gestionnaires only.

| Role | Can see | Can do |
|------|---------|--------|
| Guest | No planning; a published chapter as the story's visibility allows | Nothing |
| `user` (non-confirmed) | Same as guest | Nothing |
| `user-confirmed`, participant | Planning and statuses | Writes their chapter in turn (unchanged) |
| `user-confirmed`, not participant | No planning | Nothing new |
| Compte de l'histoire / story authors | As today, plus Story's « publié automatiquement » notification | Publish earlier by hand, or set their own date in the chapter form |
| Moderator, admin, tech-admin (gestionnaires) | Planning, « En retard », « sans plume » | Unblock a held chapter by editing the planning (unchanged rules) |

### 1.4 Functional requirements

#### Publication at the date

1. Every 5 minutes, each activity's first never-published planned chapter is examined.
2. It is published when all of these hold:
   - its publication date is reached, and that date is later than the mise en service (see
     « Dates already past at the mise en service »);
   - it has a text: something other than tags and spaces, non-breaking ones included;
   - it has at least one plume;
   - the base story is available and the story account is among its authors;
   - the story account has not set its own publication date on the chapter (A2);
   - the activity is active, or ended or archived less than 24 hours ago (A3).
3. The text is published as last saved, without approval.
4. It then behaves like a chapter published by the scheduled publication of Story: visible
   according to the story's visibility, library, comments, quotes, reading-list
   notifications, « publié automatiquement » notification to the story's authors, no
   chapter credit spent.
5. The mention des plumes is added once and the next chapter opens for writing, as today.
6. At most one chapter per activity is published per check.

#### Held chapter

1. If a condition fails, the chapter is not published and the following ones wait.
2. The planning shows « En retard » (as today). Gestionnaires also see « sans plume » when
   the chapter in turn has no plume (as today). Other reasons get no specific label (A7).
   A chapter that is about to be published normally also reads « En retard » between its
   date and the next check, 5 minutes at most (A13).
3. It leaves this state when:
   - the story account publishes it by hand (it may have no plume, then nobody is credited);
   - gestionnaires remove it: the next chapter becomes the first unpublished one;
   - gestionnaires give a plume or new dates, under the existing planning rules (A6);
   - the obstacle disappears by itself (story restored, account author again): published at
     the next check, within the limit of step 2 of the previous flow.
4. A chapter with a saved text but no plume is held (its writer left); it is published
   automatically once a plume is assigned and its date reached, crediting the plumes
   assigned then.
5. Late chapters never shift later dates. If the next chapter's writing deadline has passed
   when the late one is published, the next one is held too until gestionnaires give it new
   dates.

#### Unblocking a late chapter

The planning rules are the shipped ones, so assigning someone is often not enough. In one
save of the planning, gestionnaires:

1. **Give a new publication date, in the future.** Required to add a plume to a chapter whose
   date has passed, and to make a date from before the mise en service automatic. If the
   chapter already has a text and a plume, nothing else is needed on it.
2. **Also give a new writing deadline, in the future,** if the text is still to be written
   (writing is closed once the deadline has passed). It cannot be after the publication date.
3. **Assign a plume** if it has none.
4. **Move the following chapters** whose writing deadline no longer comes after the new
   publication date; otherwise the save is refused.

All dates must be within the active period: if there is no room left, extend the activity's
end first. Once the activity has ended, the planning cannot be saved unless the end date is
moved later (refused if the story is used by another activity). The story account can
publish by hand at any time instead. A new planning date does not override a date the story
account set in the chapter form (A2).

#### Dates already past at the mise en service

1. A chapter whose publication date is not later than the mise en service is never published
   automatically, even once it has a text and a plume or an obstacle disappears.
2. The story account publishes it by hand, or gestionnaires give it a new date as above.
   The following chapters wait behind it.
3. The planning shows it like any late chapter: « En retard », and « sans plume » to
   gestionnaires under the existing rule. No specific label or sentence (A12).
4. A planned date later than the mise en service is automatic, whether the planning was
   saved before or after it. A planning saved before and re-dated after follows the new date.

#### Acceptance

- At the mise en service, no chapter whose date is already past is published by a check, the
  first or any later one.
- Such a chapter, ready in every other way, holds the following ones even if their dates have
  been reached.
- Given a new future date, it is published at that date.
- A planning saved before the mise en service with a date after it is published at that date.
- A later deployment does not make a date that was automatic become manual.

#### Publication by hand

The story account keeps all its rights: it publishes earlier from the chapter form, or sets
its own date there. A chapter published by hand is never published again by this feature.

If the account opened the chapter form before the automatic publication and saves it after,
without ticking « publié », the save withdraws the chapter, as it already does with Story's own
schedule. It is then not republished automatically; the account publishes it again by hand (A14).

#### Screens

« Dates indicatives : les chapitres sont publiés à la main par le compte de l'histoire. »
is removed from the activity page and the edit page, with no replacement sentence (A9).

### 1.5 Lifecycle

| Event | Effect |
|-------|--------|
| Chapter withdrawn or deleted after publication | Never republished or recreated; the planning is unchanged |
| Draft deleted by the story account before the date | No text: held |
| Planned chapter removed | Never published by this feature; its draft stays an ordinary draft of the story |
| Activity deleted | Nothing unpublished gets published; drafts stay ordinary drafts (a date set by the account in the chapter form still applies) |
| Activity put back in draft or not yet active | Nothing is published meanwhile (A5) |
| Story deleted, or soft-deleted with its account | Held; if restored, published at the next check within the limit of A3 |
| Plume withdraws, is deactivated or deleted | Unassigned as today; with no plume left, held. Reactivation does not reassign |
| Finished activity reopened (end moved later) | Automatic publication resumes: a held chapter that is otherwise ready is published at the next check, even before it gets a new date (A15) |

A failure on one activity does not stop the publications of the others; it is logged and
retried at the next check.

### 1.6 Cross-cutting concerns

| Concern | Decision |
|---------|----------|
| Roles | No change (§1.3); no new route or permission |
| Visibility / privacy | Publication makes the text visible per the story's visibility; the planning stays restricted |
| Settings | N/A — no preference; automatic publication is not optional per activity (A8) |
| Notifications | Existing ones only (reading list, authors' « publié automatiquement »); plumes and gestionnaires are the next task |
| Domain events | Existing chapter published / updated events; no new event |
| Statistics | N/A — existing chapter statistics apply |
| Moderation | An unpublished-by-moderation chapter is never republished |
| Lifecycle / cascade | §1.5 |
| Media | N/A — no new media |
| Search | N/A — nothing new to index |
| i18n | French; one sentence removed |
| Mobile | N/A — no new surface |
| Accessibility | N/A — no new control |

### 1.7 Out of scope

- Notifications and reminders to plumes and gestionnaires (`collaborative-stories-notifications`).
- Approval before publication; shifting dates automatically; Discord publication.
- A « publish now » button, a per-activity switch, a label for each reason of holding.
- Changing the planning rules, or allowing planning changes after the end.
- Changing the behaviour of Story's own scheduled publication.

### 1.8 Open questions

None. Q1 (activities under way when this ships) is closed by D4. Judgement calls are the
assumptions in §4.

## 2. Architecture

> DESIGN. **How** it is built: **shape and contracts, not a change list** —
> signatures, data shapes, enforcement points, deptrac edges. The file-by-file
> edits belong to §3 only, so the two cannot drift.

### 2.1 Domain placement

- **Calendar** (CollaborativeStory plugin) owns the dates and decides *when*: one service, one
  scheduled command, one column.
- **Story** decides *whether this chapter may be published* and does it: one new
  `StoryPublicApi` method. Its own schedule is not changed.

### 2.2 Data model

One column on `calendar_collaborative_story_settings`:

| Column | Type | Meaning |
|--------|------|---------|
| `automatic_after` | `dateTime`, nullable | Publication dates up to and including this moment stay manual (D4). `null`: every date is automatic |

The migration adds it and, in the same `up()`, sets it to `now()` on **every existing row**.
That moment is the mise en service. Nothing else ever writes it.

- *Fixed once*: a migration runs once per database, so later deployments and restarts do not
  move it.
- *Activities created later*: `null`. *Chapters added later to an existing activity*: a new
  date cannot be in the past, so it is after the moment. The planning save needs no change.
- *Fresh database, tests, e2e seed*: no row exists when the migration runs, so `null`
  everywhere: automatic. Tests of D4 set the column.
- *Compared in SQL*, never on a loaded model: before the migration, a model without the column
  would read `null`, « automatic », and publish everything. In SQL the unknown column makes
  the check fail or match nothing.
- Rolling back then re-running the migration marks the rows again, at the new moment.

No index: one row per activity, read by `activity_id`.

### 2.3 PHP architecture

#### 2.3.1 Story

`StoryPublicApi::publishChapterDraft(int $storyId, int $ownerId, int $chapterId): bool`,
delegating to `ChapterDraftService::publish()`. True when this call published it; false when
refused, with nothing changed. In one transaction:

1. lock and re-read the chapter row;
2. refuse when: the story is missing or soft-deleted, `$ownerId` is not among its authors, the
   chapter is missing or of another story, it was ever published (`first_published_at` set, or
   published now), it has its own `publish_at` (past or future, A2), or its `content` is blank
   by the service's existing `isBlank()`;
3. call the existing `ChapterService::publishScheduledChapter()` with the **locked** model.

A block document is accepted: `content` is its rendered HTML, so images alone are blank and a
caption counts as text (A4). The `publish_at` refusal lives here, so Calendar needs no new field
in `StoryChapterDto`.

#### 2.3.2 Calendar: `CollaborativeStoryAutoPublisher`

- `openActivityIds(): list<int>`: activities of this type inside the window, by id.
- `publishDue(int $activityId): bool`: publishes the activity's due chapter, if there is one.

**Window**, one private predicate used by both: preview and active starts are set and passed;
the earliest of the end and archive dates is absent, in the future, or less than 24 hours ago
(A3, A5). `Activity::state` alone cannot say « ended less than 24 hours ago ».

`publishDue()` runs in one transaction, in this order:

1. `ActivityLock` as the first statement; stop if the activity is gone or outside the window;
2. `CollaborativeStoryPlanningReader::read()`, then the **first never-published** chapter
   (new `Planning::firstUnpublished()`; `inTurn()` is null once the activity has ended). It
   needs `publishes_at` reached, a `chapter_id` and at least one plume. Never look further
   down the list (A10);
3. the settings row, fetched with the condition `automatic_after` null or before the chapter's
   `publishes_at`; stop if there is none, or no base story or owner;
4. `StoryPublicApi::publishChapterDraft()` with the story and owner of that row.

The mention and the next turn come from `ChapterPublished`, after commit, as today.

#### 2.3.3 Command

`calendar:collaborative-story-publish`, every 5 minutes, after `story:publish-scheduled-chapters`
in `bootstrap/app.php`. For each open activity: `CollaborativeStoryPublicationService::settle()`,
then `publishDue()`. Each call has its own `try`/`report()`, so a mention that keeps failing
never blocks a publication, and one activity never blocks another. `settle()` stays outside
`publishDue()`'s transaction. One call to `publishDue()` per activity gives « one chapter per
check ».

#### 2.3.4 Races

Lock order everywhere: activity row, Story chapter row, story row.

| Against | Outcome |
|---------|---------|
| Another run of the command | Waits on the activity lock, then sees the chapter as published |
| Plume's save, planning save, withdrawal, activity dates or deletion | All take the activity row: whoever is second re-reads. A plume saving second gets « already published » |
| Story account publishes, sets its date, or deletes the chapter first | The chapter lock waits and re-reads: refused |
| Story account's form read the chapter, then the command publishes, then the form writes | Not closed: that form does not lock. See §2.8 |
| `story:publish-scheduled-chapters` | Disjoint sets: it takes chapters with a `publish_at`, Calendar only those without |

### 2.4 Frontend

The « Dates indicatives » sentence and its lang key go. Nothing is added.

### 2.5 Deptrac

No new edge: `CalendarPrivate → StoryPublic` exists.

### 2.6 Testing strategy

Pest feature tests for everything. Concurrency is covered by the query order (existing helper
`firstTransactionQueries()`) and by sequential outcomes; real MySQL concurrency stays untested,
as in the previous slice. VERIFY sees the published chapter and the planning in the browser.

### 2.7 Tradeoffs locked

| # | Question | Options considered | Chosen | Why / what would flip it |
|---|----------|--------------------|--------|--------------------------|
| 1 | Where the mise en service is kept | (a) column per activity set by the migration; (b) flag per chapter, cleared on re-dating; (c) site Config parameter; (d) date constant in the code | (a) | (b) needs a planning-save change; (c) shows a technical value admins could change, and must be written once by someone; (d) is unknown until the release |
| 2 | What the Story method returns | boolean; enum of reasons | Boolean | No caller uses the reason (A7). The notifications slice may add one |
| 3 | Guarding against withdrawn chapters | in the new method; in `publishScheduledChapter()` | New method | The story account may legitimately re-schedule a withdrawn chapter through Story |
| 4 | Lock in the ordinary chapter form | add; leave | Leave | Re-reading there would turn a rare double notification into a withdrawal; the form has many users |

### 2.8 Risks acknowledged

- **Chapter form submitted at the very moment of the check** (loaded server-side just before,
  written just after). If it publishes, reading-list notifications may go out twice; if it sets
  a date, the published chapter keeps a useless `publish_at`. Same as Story's schedule today.
  Revisit if it is ever reported.
- **Chapter form left open across the publication** withdraws the chapter on save (A14).
  Revisit if it happens once: the fix belongs to the chapter form, for both schedules.
- **Reading**: each check loads every chapter text of each open activity. Fine for a handful of
  activities of at most 50 chapters.

## 3. Plan

> PLAN. BUILD reads **one phase at a time** plus §0 and the architecture
> sections that phase names — so each phase must stand alone: name the §2
> sections it needs, and state what earlier phases left behind.

### 3.1 Phase index

| # | Phase | Size | Depends on | Status |
|---|-------|------|------------|--------|
| 1 | Story: publish a draft for another domain | S | — | DONE |
| 2 | Calendar: which chapter is due, and the mise en service — **risky** | M | 1 | TODO |
| 3 | Calendar: scheduled command, sentence removed, docs | S | 2 | TODO |

No checkpoint: no phase reshapes existing code with consumers (`publishScheduledChapter()` and
Story's command are not edited).

S ≈ half a day, M ≈ 1–2 days, anything larger is split. Status: `TODO` ·
`WIP` · `DONE`; BUILD updates it (it is what lets `WIP:BUILD (3/7)` resume).
Checkpoint rows (`2v` — see `plan-phases`) are run by `visual-verifier` and
change no code: `| 2v | Checkpoint — <existing consumers> | S | 2 | TODO |`.

Working agreement: one phase = one commit; failing test first; no phase N+1
before N's acceptance holds; re-ordering is surfaced, not taken silently.

`CS/` = `app/Domains/Calendar/Private/Activities/CollaborativeStory/`,
`CST/` = `app/Domains/Calendar/Tests/Feature/CollaborativeStory/`.

### Phase 1 — Story: publish a draft for another domain

**Goal.** `StoryPublicApi` can publish a never-published chapter for its story account, and
refuses everything else by itself. **Reads.** §2.3.1.

**Deliverables.**
- `app/Domains/Story/Private/Services/ChapterDraftService.php`: `publish(int $storyId, int $ownerId, int $chapterId): bool`, reusing `availableStory()`, `wasEverPublished()` and `isBlank()`.
- `app/Domains/Story/Public/Api/StoryPublicApi.php`: `publishChapterDraft()` with the same signature. Its doc block says what makes it return false, that it does not check order or date, and that `$ownerId` never comes from a request.
- `app/Domains/Story/AGENTS.md`: a row in the public API table; the method added to the « draft methods never touch the text of a chapter published once » rule.
- Not touched: `ChapterService::publishScheduledChapter()`, `PublishScheduledChaptersCommand`.

**Tests.** New `app/Domains/Story/Tests/Feature/StoryPublicApiPublishDraftTest.php` (helpers `draftApi()`, `chapterRow()`, `addToReadList()` exist):
- `publishes a draft like a scheduled publication`: true; published, `first_published_at` set, story's `last_chapter_published_at` set, `ChapterPublished` emitted once, `story.chapter.scheduled_published` sent to the authors, `readlist.chapter.published` to a reading-list subscriber.
- `spends no chapter credit`.
- `publishes a block document that has text`.
- `refuses a blank text`: dataset `''`, `<p></p>`, `<p>&nbsp;</p>`, a raw U+00A0, a block document holding one image.
- `refuses a chapter published and then withdrawn`.
- `refuses a chapter already published, and notifies nobody a second time`.
- `refuses a chapter with its own publish_at`: dataset past and future.
- `refuses when the account is not an author`, `… when the story is soft deleted`, `… a chapter of another story`, `… a missing chapter`.

Each refusal expects false, an unchanged `chapterRow()` (where the chapter exists) and no notification.

**Acceptance.**
- ✅ A chapter with `first_published_at` set is never published by this method.
- ✅ The row is read with `lockForUpdate()` inside the transaction, and that model is the one published.
- ✅ `PublishScheduledChaptersCommandTest` passes and `ChapterService.php` has no diff.
- ✅ `pnpm run gate` green.

### Phase 2 — Calendar: which chapter is due, and the mise en service (risky)

**Goal.** A service publishes the due chapter of one activity under the activity lock, and
dates from before the release stay manual. Nothing calls it yet. **Reads.** §2.2, §2.3.2,
§2.3.4, §1.4.

**Starts from.** Phase 1 added `StoryPublicApi::publishChapterDraft(storyId, ownerId, chapterId): bool`, which refuses by itself a blank text, a chapter ever published, one with its own `publish_at`, an unavailable story and an account that is not an author.

**Deliverables.**
- `CS/Database/Migrations/2026_12_29_100000_add_automatic_after_to_calendar_collaborative_story_settings_table.php`: `up()` adds nullable `automatic_after` and sets it to `now()` on all rows through the query builder (`updated_at` unchanged); `down()` drops it. The date prefix must follow the `2026_12_28_*` migrations.
- `CS/Models/CollaborativeStorySettings.php`: cast `automatic_after` to `datetime`. Not in `#[Fillable]`: only the migration writes it.
- `CS/Support/Planning.php`: `firstUnpublished(): ?PlannedChapterState`; `CollaborativeStoryWritingService::panelFor()` uses it instead of its own loop.
- `CS/Services/CollaborativeStoryAutoPublisher.php`: `openActivityIds()`, `publishDue()`, as in §2.3.2. The doc block explains why `automatic_after` is compared in SQL.
- `CST/helpers.php`: `dueChapter(TestCase $t, …)`, built on `writingActivity()`: chapter 1 has a text and a plume, and its date has just passed.

**Tests.** `CST/AutoPublisherTest.php`:
- `publishes the due chapter, credits its plumes once and opens the next turn` (`setLocale('fr')`).
- `does not publish before the date`.
- `holds a chapter without plume, and publishes it once one is assigned`.
- `holds a chapter without text, and the chapters after it`: the second one is due and has a text.
- `holds a chapter for which the story account set its own date`.
- `holds while the story is deleted, and publishes once it is restored`.
- `holds while the account is not an author`.
- `never republishes a withdrawn chapter`, `never recreates a deleted published chapter`: also when `published_at` was not recorded for the withdrawn one.
- `publishes one chapter per call`: two ready chapters, two calls.
- `publishes nothing more when called twice for one chapter`: one notification, one mention.
- `follows the activity window`: dataset draft, preview, active, ended 23 h ago, ended 25 h ago, archived 23 h ago, archived 25 h ago, archived 25 h ago with an end 23 h ago; checks `openActivityIds()` and `publishDue()`.
- `publishes nothing for a deleted activity or a removed planned chapter`.
- `locks the activity before any other query`: with `firstTransactionQueries()`; the Story chapter is locked after it.

`CST/AutomaticPublicationReleaseTest.php` (requires the migration file and runs `down()` then `up()`, as `SeedAnnotationOtherReasonMigrationTest` requires its own):
- `keeps dates already past at the release manual, then and later`: also with `travel()` one week on.
- `holds the following chapters behind a manual one`.
- `publishes a chapter planned before the release for a date after it`.
- `publishes a manual chapter at the new date given to it`: through `savePlanning()`.
- `keeps a date equal to the release moment manual`.
- `leaves activities created after the release automatic`: `automatic_after` is null.
- `keeps the moment when the activity settings are saved`: through `updateCollaborativeStory()`.
- `publishes nothing while the column does not exist`: run `down()`, call `publishDue()`, tolerate a `QueryException`; the chapter stays unpublished. SQLite may read an unknown quoted column as a string instead of failing, so assert the outcome, not the exception.

`CST/E2eSeederTest.php`: `leaves nothing due`: `publishDue()` returns false for every seeded activity.

**Acceptance.**
- ✅ `ActivityLock` is the first statement of `publishDue()`'s transaction; the Story chapter is locked later.
- ✅ Only the first never-published chapter can be published.
- ✅ `automatic_after` is written by the migration only, and compared in SQL only.
- ✅ No chapter with a date at or before the release is published, whatever happens later, unless it gets a new date.
- ✅ Existing `WritingFormTest`, `WritingEndpointTest` and `PlanningSaveTest` pass unedited.
- ✅ `pnpm run gate` green.

### Phase 3 — Calendar: scheduled command, sentence removed, docs

**Goal.** The publication runs every 5 minutes, and the site no longer says it is done by
hand. **Reads.** §2.3.3, §2.4.

**Starts from.** Phase 2 added `CollaborativeStoryAutoPublisher` (`openActivityIds(): list<int>`, `publishDue(int): bool`), which holds every rule and lock, and the test helper `dueChapter()`. `CollaborativeStoryPublicationService::settle(int $activityId)` exists: it adds a mention that failed earlier.

**Deliverables.**
- `CS/Console/PublishCollaborativeChaptersCommand.php`: signature `calendar:collaborative-story-publish`; the loop of §2.3.3; prints the number published and the number of failures; returns success.
- `CS/CollaborativeStoryServiceProvider.php`: registers it, as `QuoteContestServiceProvider` does.
- `bootstrap/app.php`: `->cron('*/5 * * * *')`, on the line after `story:publish-scheduled-chapters`.
- `CS/Resources/lang/fr/collaborative-story.php`: remove `planning.form.indicative`; remove its paragraph from `CS/Resources/views/partials/_planning.blade.php` and `_planning-form.blade.php`.
- `CS/README.md`: the introduction, a short « Automatic publication » section (conditions, 24 hours, `automatic_after`, a held chapter, the account's own date wins, a form left open), the settings table, and « Not done » without this feature. `app/Domains/Calendar/README.md`: the list of commands. `app/Domains/Calendar/AGENTS.md`: automatic publication in the lock rule, and « `automatic_after` is written by the migration only and compared in SQL ». No link to the planning folder.

**Tests.** `CST/PublishCollaborativeChaptersCommandTest.php`:
- `publishes the due chapter of each activity`: two activities, one run.
- `publishes nothing on a second run`: one notification.
- `goes on after a failure on one activity, and retries it at the next run`: `StoryPublicApi` partial mock that throws for one story; the error is reported.
- `adds a mention that failed at the publication on the next run`: with `failChapterCredits()`, `setLocale('fr')`.
- `publishes even when settling the mentions fails`.
- `leaves a chapter with its own date to Story's command`: both commands run; Calendar's publishes nothing, Story's publishes it once.
- `is scheduled every five minutes`: through `schedule:list`.

`CST/PlanningAdminTest.php`: replace `says that planned dates are indicative` with `no longer says that planned dates are indicative`. `CST/PlanningPageTest.php`: the same change in `shows the whole planning to a participant`. Both look for « Dates indicatives », not for the removed key.

**Acceptance.**
- ✅ `schedule:list` shows the command every 5 minutes.
- ✅ An exception on one activity leaves the others published, and appears in the log.
- ✅ `grep -ri "indicative" app/Domains/Calendar` finds only the two tests.
- ✅ `PublishScheduledChaptersCommandTest` passes unedited.
- ✅ `pnpm run gate` green.

### 3.2 Visual QA checklist

Written now, while the flows are fresh. VERIFY fills it in its reply, not here.

Run the check by hand with `./vendor/bin/sail artisan calendar:collaborative-story-publish --env=e2e`.
Seeded activity `ecriture-collaborative-chapitre-publie`: chapter 2 has a text and a plume, and is
due in 5 days; chapter 3 has no plume. To make chapter 2 due, set its publication to the current
minute on the edit page: the form accepts the current minute.

| Surface | Check | OK? |
|---------|-------|-----|
| Edit page, admin | No « Dates indicatives » sentence; the title and the form keep their spacing | |
| Activity page, participant | Same, in desktop and mobile widths | |
| Activity page, participant | Chapter 2 made due, before the check: « En retard ». After it: « Publié », with title and link | |
| Chapter page, guest | The published chapter opens, with « Chapitre écrit par … » in the author note, once | |
| Story account | « Publié automatiquement » notification received, once | |
| Edit page, admin | After the check: chapter 2 frozen; chapter 3 in turn, « sans plume » | |
| Activity page, participant | The same planning shows no « sans plume » | |
| Second check | Nothing changes, no new notification | |
| Withdrawn chapter | The account withdraws chapter 2: « Dépublié »; another check does not republish it | |
| Activity `ecriture-collaborative-chapitre-en-cours` | Chapter 1 made due without a text (give it a new writing deadline and publication, both at the current minute): held, « En retard », chapter 2 not opened | |
| Activity page, confirmed non-participant | Still no planning | |

### 3.3 Open items

- **Before release, not for BUILD:** the scheduled command needs `APP_LOCALE` (or the fallback)
  set to `fr` in production, as in `.env.example`; otherwise the mention shows the raw
  translation key. A mention added after Story's own schedule already depends on it.
- The order « deploy the code » / « run the migrations » does not matter (§2.2). Between the two,
  the log may show one database error per activity and per check.

## 4. Decisions

Append-only. Every question the user arbitrated, as given. BUILD reads this
before asking anything already settled. Never edit a row — add one that
supersedes it.

| # | Date | Step | Question | Decision | Supersedes |
|---|------|------|----------|----------|------------|
| D1 | 2026-12-26 | Request | Chapter in turn with nobody assigned | It waits, gestionnaires see « sans plume », later chapters wait until they assign someone or remove it | |
| D2 | 2026-12-26 | Request | Who sees the planning | All participants and gestionnaires, nobody else | |
| D3 | 2026-12-26 | Request | Activities sharing a story | One unfinished collaborative activity per story | |
| D4 | 2026-12-26 | REFINE | Chapters whose date is already past at the release | Leave them manual: only dates later than the release publish automatically. Older chapters are published by the story account, or by giving them a new date. Following chapters wait behind them | |

### Assumptions made without asking

Each is a decision the user may want to reverse — WRAP surfaces them.

| # | Assumption | Made at | Reversible? |
|---|------------|---------|-------------|
| A1 | From earlier refinements: without a plume nothing is published automatically, even with a saved text; an empty chapter is held and blocks the next ones; late chapters never shift later dates; the story account keeps all its rights | Request | Yes |
| A2 | A publication date set by the story account in the chapter form, earlier or later than the planned one, wins: Calendar leaves that chapter to Story (whose schedule does not check text or order). It is how the account holds a chapter back | REFINE | Yes |
| A3 | A chapter is published automatically up to 24 hours after the activity's end or archiving, never later (covers a check just after the end and a short outage). After that only the story account publishes | REFINE | Yes |
| A4 | A block document holding only images has no text: held, the story account publishes it by hand (same blank-text test everywhere) | REFINE | Yes |
| A5 | Nothing is published while the activity is in draft or before its active start | REFINE | Yes |
| A6 | Planning rules are unchanged: adding a plume to a passed-date chapter requires a new publication date; writing again requires a new writing deadline; following chapters may have to be re-dated by hand; after the end nothing can be edited | REFINE | Yes |
| A7 | Only « En retard » and the existing « sans plume » are shown; no label for missing text or unavailable story | REFINE | Yes |
| A8 | Automatic publication applies to every activity of this type, with no switch | REFINE | Yes |
| A9 | The « Dates indicatives » sentence is removed without a replacement | REFINE | Yes |
| A10 | Only the first never-published chapter of a planning is ever considered; a later one published by hand out of order does not let the ones after it overtake a held chapter | REFINE | Yes |
| A11 | Automatic publication sends the authors Story's existing « publié automatiquement » notification | REFINE | Yes |
| A12 | A chapter left manual by D4 gets no specific label or sentence: it shows like any late chapter | REFINE | Yes |
| A13 | Correction of §1.4: every chapter reads « En retard » from its date to the next check, 5 minutes at most, even when all is well. The status rule is not changed | DESIGN+PLAN | Yes |
| A14 | Correction of §1.4: a chapter form opened before the automatic publication and saved after it withdraws the chapter (already true with Story's schedule). Not fixed here: the fix belongs to the ordinary chapter form | DESIGN+PLAN | Yes |
| A15 | Correction of §1.5: moving the end of a finished activity later resumes automatic publication at once, so a held chapter that is ready may be published before gestionnaires give it a new date | DESIGN+PLAN | Yes |
| A16 | The mise en service is the moment the migration runs, kept per existing activity (`automatic_after`); activities created later are fully automatic. No admin can see or change it | DESIGN+PLAN | Yes |
| A17 | In a block document, an image caption counts as text (completes A4) | DESIGN+PLAN | Yes |
| A18 | The ordinary chapter form gets no lock: if it publishes at the very moment of the check, readers may be notified twice (§2.8) | DESIGN+PLAN | Yes |

## 5. Build & verify log

One line per phase or checkpoint as it lands (commit sha, gate result,
anything that contradicted the plan), then VERIFY's result block. Checkpoint
results go here too, under their id.

- Phase 1 DONE: `publishChapterDraft()`, 11 tests in `StoryPublicApiPublishDraftTest`, gate green. No deviation.
- Phase 2 built: `CollaborativeStoryAutoPublisher`, `automatic_after` migration, `Planning::firstUnpublished()`; `AutoPublisherTest`, `AutomaticPublicationReleaseTest`, `E2eSeederTest` « leaves nothing due » (39 tests), gate green. No deviation; extra tests for no base story, another activity type, a later chapter not overtaking a held one.
- Phase 3 built: `calendar:collaborative-story-publish` (every 5 min, after Story's command), « Dates indicatives » sentence and lang key removed, READMEs/AGENTS updated; `PublishCollaborativeChaptersCommandTest` (7 tests) and the two reworded planning tests; gate green. Added helper `otherDueChapter()` (a second activity) for the multi-activity tests. No deviation.
