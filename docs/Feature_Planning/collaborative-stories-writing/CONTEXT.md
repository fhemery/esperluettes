# Calendar — collaborative writing: assignment, writing, publication, credit — context

> The task's single working file. Every agent reads **§0 Handoff first**, then
> only the sections it needs, and writes its own section plus one Handoff entry
> before it finishes. WRAP compacts the whole thing into `README.md` and the
> folder is archived (see `.agents/loop/README.md`).
>
> A section still reading `_Not written yet._` has not been done — that is how
> `/continue-task` knows where the task stands.

**Complexity:** 4/5 (two domains, new tables, new write operations on `StoryPublicApi`, a no-behaviour-change extraction in `ChapterService` and a cross-domain listener; it was 5/5 before automatic publication was split off) · **Mode:** interactive

## 0. Handoff

What the next agent needs that the sections below do not say: a trap found, the
assumption most likely to be reversed, something deliberately left out, what to
double-check. Newest entry first; 3–8 lines each; never a summary of the
section you just wrote.

### FIX try-out → WRAP (2026-12-26)

The try-out asked for tabs on the admin edit page and a clearer sign-up list. The edit page
now has two generic stacks, `activity-admin-tabs` / `activity-admin-tab-panels`, with
`<x-calendar::admin-tab>` and `<x-calendar::admin-tab-panel>`; the form is rendered into a
buffer first so the tabs it pushes come above it. Order: Planning, Inscriptions (count badge),
Paramètres. Opened first (my reading of « depending on when available »): Paramètres while nobody
has signed up, Inscriptions while registration runs and no chapter is planned, Planning after; a
refused planning save opens Planning, a refused activity save Paramètres. Other types: no tabs.
The sign-up tab shows cards (profile link, sign-up date, chapters attributed, labelled
availability) and where registration stands. Feature spec gained 2 tab tests.

### VERIFY (specs) → WRAP (2026-12-26)

`e2e/tests/features/collaborative-stories-writing.spec.ts` (7 tests, temporary: delete at WRAP),
page objects `CollaborativeStoryPage.ts`, fixtures `COLLAB`. Covered in a browser: « Préparer »
(box hides, add, in-place removal), refused save on shared story 1 keeps rows, wrong date shown on its
chapter then fixed and saved in local time, removal confirmation by keyboard with the written-chapter
sentence, Quill writing form save and reload, two-session conflict, 375 px writing form, no planning
for a non-member. Not automated: MySQL parallel first saves, deadline passed while typing, advanced
mode, deleted story, dark theme, publication loop and mention (looked at by the judging step).
`gotoEditByName` now walks the paginated activity list.

### BUILD phase 9 → WRAP (2026-12-26)

- `panelFor()` looks at the first *unpublished* chapter (not `inTurn()`), so a closed activity still shows the reason `not_active`. A chapter of a later turn gives no panel.
- The posted fingerprint is tested with `array_key_exists` on `session()->getOldInput()`: `hasOldInput()` treats null as absent.
- Not checked in a browser: the Quill fields, 375 px, dark theme, the conflict side-by-side layout (§3.2).

### BUILD phase 8 → next (2026-12-26)

- Session after a save: `cs_writing_refusal` = the `WritingRefusal` value (string),
  `cs_writing_conflict` = the planned chapter id; both with old input. Validation errors go to
  the **default** error bag. Phase 9 reads these; after a conflict it must render the form with
  the *current* draft's fingerprint, not `old('base_fingerprint')` (A35).
- `refusalFor()` does not read the draft: `BlockDocument` and `ChapterMissing` only come from
  Story at save. Phase 9 must check `isBlockDocument` on the draft it shows (handoff phase 2).
- `noteLimit(array $writerIds)` takes the plumes' ids, not a state: the page can pass
  `PlannedChapterState::$writerIds`. Locale-dependent (the mention's wording).
- `save()` rethrows Story's `Stale` `ChapterDraftException` unchanged; every other Story refusal
  becomes a `WritingRefusedException`.

### BUILD phase 7 → next (2026-12-26)

- `PlanningViewBuilder::for()` returns `[]` for « no planning » and the component passes `null`
  when the viewer may not see it; Phase 9 can reuse the viewer's own `PlannedChapterView` (`mine`).
- Title and URL of a chapter are built from the **base story's** slug: a planned chapter is
  assumed to belong to the activity's base story. « sans plume » is for gestionnaires when
  the chapter is in turn; everyone else (and a plume with no profile left) reads « À attribuer ».
- The seeded planned activities use raw inserts with auto ids (no pinned story ids); their
  stories are `histoire-collaborative-N`. `e2e/support/fixtures.ts` was not extended.
- Not checked in a browser: layout, 375 px, dark theme (§3.2).

### BUILD phase 6 → next (2026-12-26)

- The mention is built with the app locale (`planning.credit.*`): tests must `setLocale('fr')`.
- A published chapter without plume keeps `credited_at` null, so each `settle()` replays it
  (two small locked transactions, nothing written). Phase 8 must not read `credited_at` null
  as « not published »: use the reader's `isPublished`.
- The listener resolves the service when the event fires; `failChapterCredits()` (CST helpers)
  binds a partial `StoryPublicApi` whose `appendChapterCredit()` throws.
- Not checked on MySQL: the two after-commit transactions under real row locks (§3.2).

### BUILD phase 5 → next (2026-12-26)

- The planning form is its own `<form>` pushed from the config component, edit page only. New rows
  are cloned from a `<template>` (`__KEY__` → `new-N`); the lang group is `planning.form.*`
  and `planning.flash.saved`. The indicative-dates sentence is `planning.form.indicative`:
  Phase 7 can reuse it or move it.
- A finished activity shows the rows read-only with no buttons. Dates of frozen rows are
  formatted client-side (`DateUtils.formatDateTime`).
- Participants offered as plumes come from `participantsForManagers()` (its profile `user_id`).
- Not tested in a browser: the Alpine add / « Préparer » / removal confirmation are
  unchecked beyond the server-rendered HTML.

### BUILD phase 4 → next (2026-12-26)

- `writing_started_at` is read-only here: nothing sets it yet. Phase 8 must set it under the
  activity lock at the first saved text.
- The date observer locks the activity itself and reads the planning through the reader. The
  reopening check uses the settings row's *old* story (the form's new story is checked by
  `saveSettings()` afterwards), so reopening while swapping story at once is refused: stricter.
- Tests run with a locale that prints lang keys, not French: assert on keys / test ids.

### BUILD phase 3 → next (2026-12-26)

- `CollaborativeStoryPlanningReader::read()` is the only place statuses are computed; a
  deadline passed without text, or a publication date passed, is « Late » even for a
  chapter not yet in turn (A24). `PlannedChapterState::publicationMoment()` is the real
  first publication (`published_at`, else Story's `firstPublishedAt`), else the planned date.
- `save()` takes `$rows` keyed by planned-chapter id (int or string) or `new-N`; dates are
  parsed with `Carbon::parse` as the registration deadline is, and cut to the minute. A
  « future » date may be the current minute. Errors: error bag `planning`.
- `releaseWriter(Activity $locked, int $userId)` expects the caller to hold the activity
  lock and reads the planning with `lockForUpdate()` (A33). `leave()` always locks the
  activity first; `removeUser()` reads its activity ids (sign-ups and `activityIdsOf()`)
  before its transaction, then locks them in ascending order. Both delete the sign-up rows
  in the same transaction.
- `CollaborativeStoryPlanningReader::read($activity, lock: true)` and
  `settingsFor($id, lock: true)` are for a transaction that read before the activity lock
  (the date observer, §2.3.4 rule 2).
- `storyChapterFor()` (CST/helpers.php) gives each Story chapter a fresh author
  (`auteurN@example.com`), so tests can still create `alice`, `bob` and `carol` freely.

### BUILD phase 2 → next (2026-12-26)

- `saveChapterDraft()` with `chapterId = null` ignores `baseFingerprint`: Calendar decides
  when a create is right (A28: after `ChapterMissing`, retry with null).
- `getChapterDraft()` returns a block document too (`isBlockDocument = true`, `content` =
  derived HTML); only the save refuses it. Phase 9 must not offer the form for it.
- The fingerprint hashes title, text, note and blocks — so Phase 6's credit line changes it,
  harmless since the chapter is published by then.
- Story re-checks under a lock on the **chapter** row only (no story-row lock: the ordinary
  publish updates chapter then story, so locking story first could deadlock). A create takes
  no lock in Story: Calendar's activity-row lock (§2.7 #5) serialises creates.
- New lang key `story::validation.chapter.title.max`.

### BUILD phase 1 → next (2026-12-26)

- `persistNewChapter()` / `persistChapterChanges()` open **no** transaction of their own:
  the caller (Phase 2's draft service) must wrap them in `DB::transaction`.
- They take `ChapterFields` already sanitised: call `ChapterHtml::clean()` /
  `cleanNote()` first. They notify co-authors with `$actorId` as the author of the change.
- `persistChapterChanges()` still writes `publish_at` from its argument (null clears it):
  to keep the row's own date, pass `$chapter->publish_at`.

### DESIGN+PLAN → BUILD (2026-12-26)

**Scope.** Split: publishing at the planned date went to `collaborative-stories-publication`.
`00-request.md` still asks for it; §1 decides. Here the story account publishes by hand.

**Riskiest phase: 2.** It is the only door by which a member who is not an author changes
a chapter. Its checks must hold even if Calendar's are wrong.

**Likeliest reversals:** A20 (the story account can replace a plume's text unknowingly), A5,
A24.

**Traps read in the code:**
- `maxstripped:0` accepts any length: the note limit has a floor of 1.
- `persistConfig()` sees the activity already updated: old dates exist only in the observer.
- If nothing changed in the activity form, Eloquent sends no UPDATE, so no lock is held:
  `saveSettings()` must take the lock itself.
- A chapter's slug contains its title: a draft's URL is as private as its title.
- The `rich-text` component reads `old()` itself: `content` and `author_note` need no value
  after an error, `base_fingerprint` does (Phase 9).
- Three seeded e2e activities already share story 1. That is the « already sharing » case.

### REFINE → DESIGN+PLAN (2026-12-26)

No blocking question is left: the user answered the request's three (§4, 1–3).
Likeliest reversals: A1 (a chapter with saved text but no plume left is held too),
A3 (dates never shift by themselves), A5 (base story locked once a text is saved),
A7 (a removed chapter's draft stays in the story).

**Seams.** Recommended split: **(1)** planning + one-story rule + writing form +
mention des plumes, with publication by the story account; **(2)** automatic
publication at the planned date and the holding rules (§1.4 E). Put the mention
in (1): it hangs on `ChapterPublished`, which a hand publication emits too. If it
waited for (2), chapters published in between would stay uncredited for good. In (1) the
screens must say that the publication date is indicative and that the story account
publishes. Planning alone is not an honest slice: no status could ever change.

**Code checked today** (the request's findings hold; read its « Found in the code »):
- `CollaborativeStoryConfigService::saveSettings()` runs inside the activity's
  transaction but *after* the activity row is updated, so « this save reopens a
  finished activity » (§1.4 A) cannot be read from the row there. It also keeps
  an unchanged story without any check today.
- The admin edit page is one `<form>`; the planning needs its own, through the
  `activity-config-extras` stack. That page needs only a gestionnaire role, while the
  activity page applies `role_restrictions` with no admin bypass.
- `updateChapter()` rewrites `publish_at` at each save. A plume's save must leave a
  `publish_at` set by the story account as it is.
- `emptyContentBySlug()` (moderation) empties a draft: « has text » must be read
  from Story each time, not remembered in Calendar.
- `getStory()` returns null for a soft-deleted story (owner deactivated) as well as
  for a deleted one; the first can come back, with its chapters.
- `StoryChapterDto` carries title and note of unpublished chapters: filter before
  anything reaches a participant's page.
- `ChapterCreated` is the only event when a chapter is created already published;
  it does not concern plumes' chapters, which always start as drafts.

## 1. Functional spec

> REFINE. **What** the feature does, never **how**. Everything here is either
> confirmed by the user or a recorded assumption (§4).

### 1.1 Overview

In an « Écriture collaborative » activity, gestionnaires plan the chapters to come:
who writes each one, until when, and when it should be published. Each writer writes
only their own chapter, in the activity page, once the previous one is published. The
story account then publishes the chapter from the usual chapter form, and its writers
are credited in the author note.

*Split at DESIGN: publishing by itself at the planned date is the next task,
`collaborative-stories-publication`. Here the planned publication date is indicative,
and every screen that shows it says so.*

### 1.2 Vocabulary

| Term | Meaning |
|------|---------|
| Gestionnaire | Moderator, admin or tech-admin |
| Participant | Confirmed member signed up to the activity (first slice) |
| Plume | Participant assigned to a planned chapter |
| Compte de l'histoire (story account) | The account that authors the attached story: the gestionnaire's own, or « Le Jardin » |
| Planning | Ordered list of the activity's planned chapters: plumes, writing deadline, publication date, status |
| Planned chapter (« Chapitre N ») | An entry of the planning. N counts from 1 within the activity, whatever the story already contains |
| Turn (window) | The time during which the plumes of a chapter may write |
| Mention des plumes | The line crediting the plumes in the chapter's author note |
| Unfinished activity | A collaborative activity that is not archived and whose end date is not reached, or that has none; drafts included |

### 1.3 Roles & visibility

| Role | Can see | Can do |
|------|---------|--------|
| Guest | Nothing (login required, unchanged) | — |
| `user` (non-confirmed) | The activity page as today, without the planning | — |
| `user-confirmed`, not a participant | The activity page as today, without the planning (not even the number of chapters) | Sign up (unchanged) |
| Participant | The whole planning | — |
| Plume | The planning, and the saved title, text and note of their own chapters until publication | Write their chapters, each in its turn |
| Gestionnaire | The planning with « sans plume » alerts; any saved text, through the chapter's normal address | Create and change the planning |
| Story account and its co-authors | The chapters of their story, as for any story | Everything an author can do today (§1.4 G) |

- Unpublished title, text and note reach only the chapter's current plumes, the
  gestionnaires and the story's authors. Other participants, including plumes of
  other chapters, never receive them; the planning shows them « Chapitre N ».
- Co-plumes of a chapter share the same text: each sees the last saved version.
- A published chapter appears with its title and a link, only to viewers who may
  read the story.
- A plume who opens a draft at its normal address gets a 404, even for their own
  chapter: they go through the activity page.
- The activity's `role_restrictions` apply as today, on the page and on every write.

### 1.4 Functional requirements

**A. One story, one unfinished activity**
1. The attached story may already have chapters, published or not. They are not in
   the planning, block nothing, and new chapters are added after them.
2. Attaching a story already used by another unfinished collaborative activity is
   refused when the activity is saved: « Cette histoire est déjà utilisée par
   l'activité « … ». ». Nothing is saved.
3. The same refusal applies when a save would make a finished activity unfinished
   again (end date moved later or removed, archiving undone) while its story is used
   elsewhere.
4. Activities already sharing a story when this ships keep it, and can still be
   saved. Both edit pages show a warning naming the other. Neither can save a
   planning until only one of them uses the story, or the other is finished.

**B. Planning** (activity's edit page, gestionnaires)
1. A gestionnaire chooses a number of chapters, then can add chapters at the end or
   remove one that is not published. The planning can be prepared before a story is
   attached and while sign-ups are still open.
2. Each chapter has a writing deadline and a publication date (date and time, both
   required) and zero, one or several plumes, chosen among the participants. A
   participant may have several chapters. A gestionnaire who wants to write signs up.
3. Dates: publication date equal to or later than the writing deadline; each writing
   deadline later than the previous chapter's publication date (the real one once that
   chapter is published, so that a chapter published early frees the calendar); all
   within the activity's active period. A new or changed date must be in the future.
   Errors appear on the chapter concerned, and nothing is saved.
4. The planning is saved as a whole, so several chapters can be moved at once.
5. Plumes and dates can change until the chapter is published, then they are frozen.
   A chapter published while the form was open keeps its values.
6. **Dates never shift by themselves.** If chapter N is late, chapter N+1 keeps its
   dates. Giving N dates that overlap N+1 is refused until N+1 is moved too.
7. Assigning a plume to a chapter whose publication date has passed requires new
   dates, so that the new plume has time to write.
8. Removing an unpublished chapter asks for confirmation. If it has a saved text,
   the confirmation says so: the text stays in the story as an ordinary unpublished
   chapter, that the story account can use or delete, and the plumes lose access to
   it. The following chapters move up; if it was the chapter in turn, the next one's
   turn comes at once.
9. The activity's end (or its archiving) cannot be moved before the publication date of
   an unpublished planned chapter, nor its start after the writing deadline of one; the
   message says to change the planning first.
10. The planning of a finished activity cannot be changed.

**C. Planning on the activity page** (participants and gestionnaires)
1. For each chapter: number, plumes by current pseudonym, writing deadline,
   publication date, status. The viewer's own chapters stand out.
2. Statuses, the first that applies:
   - « Publié », or « Dépublié » if it was withdrawn afterwards;
   - « En retard »: writing deadline passed without text, or publication date passed
     without publication (also for a chapter still waiting for the previous one);
   - « À venir »: the previous chapter is not published yet, or the activity has not
     started;
   - « Écrit »: writing deadline passed, text saved, publication date to come;
   - « En cours d'écriture »: its turn has come.

   The date is headed « Publication prévue », with one sentence for the whole planning:
   « Dates indicatives : les chapitres sont publiés à la main par le compte de
   l'histoire. ». Gestionnaires read the same sentence on the edit page.
3. A chapter without plume shows « À attribuer » to participants. For gestionnaires,
   when its turn has come, it is marked « sans plume », here and on the edit page.
4. No planning yet: participants read « Le planning n'est pas encore établi. »;
   gestionnaires get the link to the edit page.

**D. Writing** (activity page, plumes)
1. The turn of chapter 1 comes when the activity becomes active; that of chapter N,
   when chapter N-1 is published for the first time.
2. Plumes can write when their turn has come, the writing deadline is not reached,
   the chapter is not published, the activity is active, and the story exists with
   the story account still among its authors. Otherwise the page says which condition
   is missing. Moving the deadline later reopens writing.
3. Fields: title (required, 255 characters), text (required, rich text, no images,
   not blank once formatting is removed), author note (optional). Same external-link
   rules as the ordinary chapter form. They can save as often as they like.
4. The author note is limited to 1000 characters less the length of the mention for
   the current plumes. The form says that the mention will be added at publication.
5. The first save creates the unpublished chapter at the end of the story; the next
   ones update it. No chapter credit is needed or spent, by the plume or the story
   account. A publication date set by the story account on that chapter is kept.
6. If the text changed since the form was loaded (co-plume, second tab, story
   account), the save is refused once: the plume keeps what they typed, sees the
   current version beside it, and can save again to replace it. Two first saves at
   the same time create one chapter only.
7. If writing closes while they type (deadline, publication, unassignment), nothing
   is saved, the page says why, and what they typed stays on screen to be copied.
8. If the story account turned the chapter into a block document (advanced mode), the
   plume's save is refused with a message to contact the team, and nothing changes.
9. Between the deadline and publication, plumes can read their saved text, not
   change it.

**E. Publication**
1. The story account publishes the chapter from the usual chapter form (or schedules it
   there). The chapter then behaves like any chapter: library, comments, quotes,
   reading-list notifications. Nothing is published by itself at the planned date
   (`collaborative-stories-publication`).
2. Until then the following chapters wait, whatever their dates. The planning shows a
   chapter whose date has passed « En retard », and « sans plume » to gestionnaires when
   nobody is assigned.
3. A chapter without plume can be published by hand; it gets no mention.

**F. Mention des plumes**
1. When a planned chapter is published for the first time, by the chapter form or by the
   date the story account set there, a line is added to its author note: « Chapitre écrit par Alice. », « Chapitre écrit
   par Alice et Bruno. », « Chapitre écrit par Alice, Bruno et Chloé. ».
2. It names the plumes assigned at that moment, by current pseudonym, in plain text
   without links. No plume at that moment (published by hand): no line, then or later.
3. It is a separate paragraph after the existing note, or the whole note if there was
   none. It is added even if the note then exceeds 1000 characters.
4. It is added once: not on republication or later saves, and not restored if the
   story account edits or removes it. A failure to add it never prevents publication;
   a mention missed that way is added at the next save of the planning.

**G. What the story account does meanwhile**

| Action | Effect on the activity |
|--------|------------------------|
| Adds a chapter of its own | None: not in the planning, blocks nothing |
| Reorders the story's chapters | None: turns follow the planning's order |
| Edits a planned draft | Allowed; the plume's next save is refused once (D6), or blocked in advanced mode (D8). The story account's own save is not checked: as between co-authors today, it replaces what a plume saved while its form was open |
| Publishes a planned draft, or schedules it itself | Counts as its publication: writing closes, plumes and dates freeze, the mention is added, the next turn comes |
| Unpublishes a published planned chapter (or moderation does) | « Dépublié »; never republished automatically; the next turn stays open |
| Deletes a planned draft (or moderation empties it) | The chapter has no text any more; plumes can write again if their turn is open, otherwise it is late |
| Deletes a published planned chapter | Stays « Publié » in the planning, without title or link; not recreated |

**H. Changing the base story**
1. While no planned chapter has ever had a saved text, the story can be changed or
   detached as today; the planning is kept. Without a story, nobody can write and the
   page says so.
2. From the first saved text on, the field is locked: « Des chapitres ont déjà été
   écrits pour cette histoire : elle ne peut plus être changée. ». This still holds if
   the story is deleted; continuing elsewhere means creating a new activity.

### 1.5 Lifecycle

- **Plume deactivated or deleted**: unassigned from unpublished chapters; the saved
  text stays. A chapter left without plume is marked « sans plume » (C3). Reactivation restores neither
  the sign-up (as today) nor the assignments.
- **Participant withdrawing** before the sign-up deadline: same effect; the
  confirmation says so when they have chapters.
- **Plume losing the confirmed role**: can no longer see the planning or write; the
  assignment stays until a gestionnaire changes it.
- **Pseudonym changed**: the planning follows; a mention already published does not.
- **Activity deleted**: planning and assignments go; the story and its chapters stay;
  what was not published stays unpublished.
- **Activity ended**: planning readable, not editable; no more writing. **Archived**:
  page unavailable, as today. Moving the end later makes both possible again, subject to the refusal of §1.4 A, step 3.
- **Story deleted, or its owner deactivated**: the page says « Cette histoire n'est plus
  disponible. » and writing stops. It resumes if the story comes back.
- **Story account no longer an author of the story**: writing stops, and the page says so
  to plumes and gestionnaires. The story's remaining authors can still publish, and the
  mention is still added.
- **Story made private**: nothing stops; the existing warning on the edit page stays.
- **« Le Jardin » parameter changed**: no effect on stories already attached (as today).

### 1.6 Cross-cutting concerns

One line per item of
[`../references/cross-cutting-checklist.md`](../../../.agents/loop/references/cross-cutting-checklist.md);
inapplicable ones as "N/A — <reason>".

| Concern | Decision |
|---------|----------|
| Roles | §1.3. Planning: moderator, admin, tech-admin. Writing: confirmed participants assigned to the chapter. Every rule is checked on the server for each write |
| Visibility / privacy | §1.3. Tests: a plume of another chapter, another participant and a non-participant each receive neither the draft nor its title; a non-participant receives nothing of the planning |
| Settings | N/A — no user preference |
| Notifications | None new (next task). Existing ones stay: at each save, the story's authors get the co-author notification naming the plume; readers get the reading-list one at publication |
| Domain events | No new one required. Story's chapter events are emitted as for any chapter. Calendar reacts to `ChapterPublished`, `UserDeactivated`, `UserDeleted` |
| Statistics | No new metric. Chapters and words count for the story's authors, not the plumes (existing behaviour) |
| Moderation | Published chapters are reported and moderated like any other, under the story account's name; the mention tells who wrote. Gestionnaires can already open drafts |
| Lifecycle / cascade | §1.5 |
| Media | N/A — no image in the plume's form |
| Search | N/A — drafts are not searchable; published chapters behave as today |
| i18n | French only, lang files; plural and « et » in the mention; dates and times in the viewer's time zone, like the other activity dates |
| Mobile | Planning readable at 375 px without horizontal scroll; the writing form is usable on a phone |
| Accessibility | Status given by text, not colour alone; labelled fields; errors linked to their chapter |
| Performance | Plumes' profiles and the story's chapters are loaded in one batch each, not per chapter |
| Existing data | Activities from the first slice have no planning: the page shows the « pas encore établi » state |

### 1.7 Out of scope

- Publishing by itself at the planned date, and the rules for a chapter that is due but
  cannot be published: `collaborative-stories-publication`, the next task.
- Notifications to plumes and gestionnaires, and reminders: `collaborative-stories-notifications`.
- Detecting, in the ordinary chapter form, that a plume saved in the meantime.
- Word-count constraints, automatic assignment, structured availability.
- Shifting the following dates in one click; inserting or reordering planned chapters.
- Approval of a text by a gestionnaire before publication.
- Images, advanced mode, autosave, version history and simultaneous live editing in the plume's form.
- Plumes editing a chapter after publication, or the story's title, summary or cover.
- Adding plumes as collaborators of the story, or a separate per-chapter signature.
- Removing a participant from the activity; Discord publication; contact outside the site.

### 1.8 Open questions

None. The split recommended in §0 was made (§4, A19).

## 2. Architecture

> DESIGN. **How** it is built: **shape and contracts, not a change list** —
> signatures, data shapes, enforcement points, deptrac edges. The file-by-file
> edits belong to §3 only, so the two cannot drift.

### 2.1 Domain placement

- **Calendar** (the `CollaborativeStory` activity plugin) owns the planning, the plumes,
  the turns, the writing form and the wording of the mention.
- **Story** keeps owning chapters. It gains three operations on `StoryPublicApi` (read a
  draft, save a draft, append a credit line). Direct calls, no extension point: there is
  one consumer. Story knows nothing of plumes or turns; it guards its own invariants.

### 2.2 Data model

**`calendar_collaborative_story_settings`** is in production: a new migration, never an
edit of the shipped one.

| Column added | Type | Meaning |
|---|---|---|
| `writing_started_at` | dateTime, nullable | First text ever saved. Non-null locks the base story (§1.4 H). Kept when the chapter is removed or deleted |
| index on `base_story_id` | | The one-story lookup |

**`calendar_collaborative_story_chapters`** (model `PlannedChapter`)

| Column | Type | Notes |
|---|---|---|
| `activity_id` | foreignId, cascade | |
| `position` | unsignedInteger | Only grows (max + 1). « Chapitre N » is the rank, never this value. Unique with `activity_id` |
| `writing_ends_at`, `publishes_at` | dateTime | UTC, to the minute |
| `chapter_id` | unsignedBigInteger, nullable, unique | Story's chapter; no FK (other domain) |
| `published_at` | dateTime, nullable | First publication. Set once, never cleared, even if the chapter is then withdrawn or deleted |
| `credited_at` | dateTime, nullable | The mention was added. The « once » guard |

**`calendar_collaborative_story_chapter_writers`** (model `PlannedChapterWriter`):
`planned_chapter_id` (foreignId, cascade), `user_id` (no FK, indexed), unique together.

« Has a text » is never stored: moderation or the story account can empty or delete a
draft. It is read from Story (`StoryChapterDto::characterCount > 0`).

### 2.3 PHP architecture

#### 2.3.1 Story: shared part of the chapter saves

`ChapterService::createChapter()` / `updateChapter()` keep the reading of the request, the
credits and the media. What they do after spending credits becomes two methods taking
plain values, without `ChapterRequest`, called inside the caller's transaction:

```php
persistNewChapter(Story $story, ChapterFields $fields, bool $published, ?Carbon $publishAt, int $actorId): Chapter
persistChapterChanges(Story $story, Chapter $chapter, ChapterFields $fields, bool $published, ?Carbon $publishAt, int $actorId): Chapter
```

`ChapterFields` (readonly): `title`, `authorNote`, `content`, `contentBlocks`. The
sanitising of text and note leaves `ChapterRequest` for one class, `ChapterHtml`, used by
the request and by the draft service.

#### 2.3.2 Story: draft operations on `StoryPublicApi`

```php
getChapterDraft(int $storyId, int $ownerId, int $chapterId): ?ChapterDraftDto
saveChapterDraft(int $storyId, int $ownerId, int $actingUserId, ?int $chapterId,
    string $title, string $content, ?string $authorNote, ?string $baseFingerprint): ChapterDraftDto
appendChapterCredit(int $storyId, int $chapterId, string $line): bool
```

`ChapterDraftDto`: `id`, `title`, `content`, `authorNote`, `fingerprint`,
`isBlockDocument`. It is the only DTO carrying an unpublished text.

What Story refuses whatever the caller checked (`ChapterDraftException`, with a
`ChapterDraftRefusal` reason):

| Reason | When |
|---|---|
| `StoryUnavailable` | story deleted (soft or not), or `$ownerId` not among its authors |
| `ChapterMissing` | chapter gone, or not of this story |
| `AlreadyPublished` | published now **or ever** (`first_published_at`): these methods can never read or change a text that readers have had |
| `BlockDocument` | non-empty `content_blocks` |
| `Stale` | `$baseFingerprint` differs from the current one, `null` included |

- `getChapterDraft()` returns `null` in the first three cases.
- The caller passes `$ownerId` from the settings row, never from a request.
- `saveChapterDraft()` locks and re-reads the chapter row, then checks, then sanitises
  (`ChapterHtml`), refuses a blank title or text, a title over 255 or a note over 1000
  (`ValidationException`, keys `title`, `content`, `author_note`), then writes through
  §2.3.1 with `published = false` and **the row's own `publish_at`**. No credit is read or
  spent. Chapter events and co-author notifications follow, with the plume as actor.
- Fingerprint: hash of title, text and note, as stored. Computed by Story only.
- `appendChapterCredit()` takes plain text, escapes it and wraps it in one paragraph
  itself. It only accepts a chapter of that story already published once; false otherwise.
  It changes nothing but the note: no event, no `last_edited_at`. It does not ask for an
  owner: a remaining co-author may have published (§1.5).

#### 2.3.3 Calendar: services

| Class | Role |
|---|---|
| `ActivityLock` | Locks and re-reads the activity row. The one mutex of the plugin |
| `CollaborativeStoryPlanningReader` | Builds the `Planning` value of an activity: ranks, dates, plumes, statuses, chapter in turn. Every screen and every check asks it |
| `CollaborativeStoryPlanningService` | Saves the planning; releases a plume from unpublished chapters |
| `CollaborativeStoryPublicationService` | Records a first publication, adds the mention, repairs a missed one |
| `CollaborativeStoryWritingService` | Who may write now (`?WritingRefusal`), the plume's draft, the save |
| `CollaborativeStoryConfigService` (exists) | One-story rule, base-story lock |

**Published** = `published_at` set, or Story says `firstPublishedAt`: the second covers a
missed recording. **In turn** = the first chapter never published, if the activity is
active. So one chapter at most is open at a time. Status order: §1.4 C2.

#### 2.3.4 Locking rules

1. Order: **activity row, then chapter row**. Never the reverse.
2. The lock is the first statement of the transaction. MySQL fixes a transaction's
   snapshot at its first ordinary read, so an ordinary read before the lock would keep
   showing old data after it. Where that is out of our hands (the activity form's
   transaction already read the activity), read planning and settings rows with
   `lockForUpdate()`.
3. Planning save, plume save, publication recording, withdrawal and the activity form's
   type settings all take the activity lock. So: two first saves make one chapter (the
   second finds `chapter_id` set, passes a null fingerprint, gets `Stale`), and a plume
   cannot save on a planning being changed.

#### 2.3.5 First publication and mention

Calendar subscribes to `ChapterPublished`, emitted inside the publishing transaction by
both the form and Story's schedule. The listener looks the chapter up in the planning and
defers the work with `DB::afterCommit()`, errors caught and reported:

1. transaction 1: lock, set `published_at` if null;
2. transaction 2: lock, stop if `credited_at` is set or no plume, build the line from the
   current pseudonyms (alphabetical), `appendChapterCredit()`, set `credited_at`.

`settle(int $activityId)` replays both for chapters Story knows as published; the planning
save calls it first. Assignments of a published chapter are frozen, so a late mention
names the right people.

#### 2.3.6 Changing the activity itself

An observer on `Activity` (`updating`, this type only) refuses, with a
`ValidationException` on the date field: reopening a finished activity whose story is
used elsewhere (§1.4 A3), and dates that would leave an unpublished planned chapter
outside the active period (B9). It is the only place that sees the old and the new dates:
`persistConfig()` runs after the row is updated.

#### 2.3.7 Routes and authorization

| Route | Middleware | Then checked |
|---|---|---|
| `PUT /admin/calendar/collaborative-story/{activity}/planning` | `web, auth, role:` admin, tech-admin, moderator | type (404); the rest in the service |
| `PUT /calendar/collaborative-story/{activity}/chapters/{plannedChapterId}` | `web, auth, compliant, role:user-confirmed` | type (404), `role_restrictions` (404), then `WritingRefusal` |

`{plannedChapterId}` is a plain id, not a bound model: a chapter removed while the plume
types must bring them back to the page with their text, not to a 404. An unknown id, a
chapter of another activity and someone else's chapter give the same answer
(`NotAssigned`), which says nothing.

#### 2.3.8 Who receives what

Filtering happens in PHP, before Blade. `PlannedChapterView` holds number, plumes, dates,
status, « mine », and a title with its URL only when the chapter is published now and
the viewer may read the story. The draft's URL (its slug contains the title) and « sans
plume » are filled for gestionnaires only. The draft's text reaches a view through
`CollaborativeStoryWritingService` alone, for a current plume of the chapter in turn.

### 2.4 Frontend

- Edit page: planning form in the `activity-config-extras` stack, with its own error bag
  `planning`. Rows are server-rendered; adding clones a `<template>` with inline Alpine.
  No new JS file, no Vite entry. Dates: `<x-shared::datetime-local-input>`.
- Activity page: planning as a list of cards; dates through `DateUtils.formatDateTime`.
- Writing form: `<x-editor::rich-text>` for text (`links` toolbar) and note (`narrative`),
  as in the ordinary form. Neither toolbar has images, and the sanitiser drops them.

### 2.5 Deptrac

No new edge. `CalendarPrivate → StoryPublic`, `→ EventsPublic` and `→ Shared` (profiles)
exist. Calendar never names `Chapter`, `ChapterService` or `ChapterHtml`.

### 2.6 Testing strategy

Feature tests by default. PHP tests run on SQLite, where row locks do nothing: they
prove the *outcome* of the second save, not the lock. The lock is checked on the MySQL dev
app with two parallel requests (§3.2). Adding rows and what stays on screen after a
refusal are for the browser.

### 2.7 Tradeoffs locked

| # | Question | Options considered | Chosen | Why / what would flip it |
|---|----------|--------------------|--------|--------------------------|
| 1 | Where the planned date lives | Story's `publish_at`; Calendar | Calendar | Story's schedule publishes empty chapters and ignores order. Would flip if Story gained holding rules |
| 2 | When a draft exists in the story | at assignment; at first save | First save | No empty chapter in the story; the order follows by itself |
| 3 | Detecting a stale save | counter in Calendar; fingerprint by Story | Fingerprint | Also sees the story account's edits |
| 4 | When the mention is added | inside the publishing transaction; after commit | After commit | A failure cannot undo the publication, and the lock order holds. Cost: a crash in between leaves it to `settle()` |
| 5 | What serialises saves | lock per planned chapter; one per activity | Activity row | One order to reason about; contention is a few people. Would flip with several chapters open at once |
| 6 | Editing through the API | give plumes a collaborator role; narrow API | Narrow API | A9: collaborators can edit every chapter |
| 7 | Seeing old and new dates | widen `persistConfig()`; observer | Observer | No change to the other three activity types |

### 2.8 Risks acknowledged

- **The story account's own form is not protected.** If a plume saves while it is open,
  the story account's save replaces the text without warning, as between co-authors
  today. Small once the writing deadline has passed, since plumes cannot write any more.
  Revisit if a text is lost: the fingerprint would then go into the ordinary form.
- **A note over 1000 characters** (note plus mention) is refused by the ordinary form at
  the story account's next edit, until shortened. Plumes' limit prevents it; only a note
  lengthened by the story account can cause it.
- **Two activities attached to one story at the same instant** can both pass. The
  planning save re-checks and refuses, so no text can be mixed.
- **`getChaptersByIds()` loads whole texts** for each planning display. Fine for tens of
  chapters.

## 3. Plan

> PLAN. BUILD reads **one phase at a time** plus §0 and the architecture
> sections that phase names — so each phase must stand alone: name the §2
> sections it needs, and state what earlier phases left behind.

### 3.1 Phase index

| # | Phase | Size | Depends on | Status |
|---|-------|------|------------|--------|
| 1 | Refactor — chapter saves without the request (Story) — **risky** | M | — | TODO |
| 1v | Checkpoint — chapter create and edit pages | S | 1 | TODO |
| 2 | Story draft API: read, save, credit line — **risky** | M | 1 | TODO |
| 3 | Planning tables, statuses and save rules (Calendar) | M | — | TODO |
| 4 | One activity per story, base-story lock, date guards | M | 3 | TODO |
| 5 | Planning form on the edit page | M | 3, 4 | DONE |
| 6 | First publication and mention des plumes — **risky** | S | 2, 3 | TODO |
| 7 | Planning on the activity page | M | 3, 6 | DONE |
| 8 | Writing endpoint — **risky** | M | 2, 3, 4, 6 | TODO |
| 9 | Writing form on the activity page | M | 7, 8 | TODO |

Paths: `CS/` = `app/Domains/Calendar/Private/Activities/CollaborativeStory/`,
`CST/` = `app/Domains/Calendar/Tests/Feature/CollaborativeStory/`,
`ST/` = `app/Domains/Story/Tests/Feature/`.

S ≈ half a day, M ≈ 1–2 days, anything larger is split. Status: `TODO` ·
`WIP` · `DONE`; BUILD updates it (it is what lets `WIP:BUILD (3/7)` resume).
Checkpoint rows (`2v` — see `plan-phases`) are run by `visual-verifier` and
change no code: `| 2v | Checkpoint — <existing consumers> | S | 2 | TODO |`.

Working agreement: one phase = one commit; failing test first; no phase N+1
before N's acceptance holds; re-ordering is surfaced, not taken silently.

### Phase 1 — Refactor: chapter saves without the request (Story) — **risky**

**Goal.** Make creating and updating a chapter callable without `ChapterRequest` or
credits, with no behaviour change. **Reads.** §2.3.1.

**Deliverables.** Under `app/Domains/Story/Private/`:
- `Support/ChapterHtml.php`: `clean(?string $html): string` and
  `cleanNote(?string $html): ?string` (null when blank without tags). Exactly today's code
  of `ChapterRequest::prepareForValidation()`: Purifier `strict-with-links`, then
  `HtmlLinkUtils::stripExternalLinks()`.
- `Http/Requests/ChapterRequest.php` calls it for the note and, in simple mode, the text.
  Advanced mode still leaves its blocks to `ChapterContentResolver`.
- `Support/ChapterFields.php`: readonly `title`, `authorNote`, `content`, `contentBlocks`.
- `Services/ChapterService.php`: `persistNewChapter()` and `persistChapterChanges()`,
  public, holding everything `createChapter()` / `updateChapter()` do after
  `credits->trySpend()`. The order stays: balance check, `resolve()`, transaction,
  `trySpend()` first, then the new method.

**Tests.** Write these first, green on the code as it is, then refactor:
- `ST/Chapters/EditChapterTest.php`: `clears publish_at when the form is saved without it`,
  `keeps first_published_at when a chapter is unpublished then republished`,
  `emits ChapterPublished then ChapterUpdated on first publication`;
- `ST/Chapters/CreateChapterTest.php`: `strips external links and disallowed tags from the
  text and the note`, `stores a null note when it holds only empty tags`.

Skip one that already exists under another name, and say so.

**Acceptance.**
- ✅ No existing test of `app/Domains/Story/Tests` is edited; all pass.
- ✅ `persistNewChapter()` and `persistChapterChanges()` use neither the request nor
  `ChapterCreditService`.
- ✅ `pnpm run gate` green.

### Checkpoint 1v — chapter create and edit pages

Existing behaviour only, as the seeded story `author`, on `/stories/histoire-e2e-1/…`:
- create in normal mode, published; create as a draft with a planned date; create in
  advanced mode with an image;
- edit: change title, text and note; publish; unpublish; set, change and clear the planned
  date; reopen a chapter in advanced mode and save it unchanged (blocks kept);
- a note and a text with an external link: the link goes, its text stays;
- the credit counter and the remaining credits after each creation; creation refused at 0;
- the validation error for an empty text keeps what was typed.

Specs: `e2e/tests/core/editor.spec.ts`, `e2e/tests/core/multi-editor.spec.ts`,
`e2e/tests/features/chapter-image-credits.spec.ts`. Screenshots in `shots/checkpoint-1v/`.

### Phase 2 — Story draft API: read, save, credit line — **risky**

**Goal.** Let another domain write an unpublished chapter for a story account, safely even
if that domain checks badly. **Reads.** §2.3.2. Phase 1 left `ChapterHtml`, `ChapterFields`
and `ChapterService::persistNewChapter()` / `persistChapterChanges()`.

**Deliverables.** Under `app/Domains/Story/`:
- `Public/Contracts/ChapterDraftDto.php`, `Public/Contracts/ChapterDraftRefusal.php` (enum),
  `Public/Contracts/ChapterDraftException.php` (holds the reason);
- `Private/Services/ChapterDraftService.php`: `read()`, `save()`, `appendCredit()`;
- `Public/Api/StoryPublicApi.php`: the three methods, delegating;
- `AGENTS.md`: the three rows of the API table, and the invariant « these methods never
  touch the text of a chapter published once ».

In `save()`: transaction, `lockForUpdate()` on the chapter, checks in the order of the
table of §2.3.2, sanitise, validate, write. Validate **after** sanitising; blank = nothing
left after `strip_tags`, entity decoding and trimming spaces **and U+00A0**. Reuse the
messages of `story::validation.chapter`; add only the missing ones. An update passes
`$chapter->publish_at` back. In `appendCredit()`: same lock, `e($line)` in one `<p>` after
the note, `last_edited_at` untouched.

**Tests.** `ST/StoryPublicApiChapterDraftTest.php`:
- `creates an unpublished chapter at the end of the story without spending any credit`
- `creates a chapter for an owner who has no credit left`
- `updates the draft and keeps the publish_at set by the story account`
- `refuses to read or save when the given owner is not an author of the story`
- `refuses to read or save a chapter of another story`
- `refuses to read or save a chapter that is published`
- `refuses to read or save a chapter that was published once and withdrawn`
- `refuses to read or save when the story is soft deleted`
- `refuses to save a chapter made of blocks and leaves its blocks unchanged`
- `refuses a save made from an old fingerprint and changes nothing`
- `refuses a save without fingerprint when the chapter exists`
- `changes the fingerprint when the author edits the chapter in the normal form`
- `sanitises text and note like the chapter form` (script, image, external link)
- `refuses a blank text, a blank title, a title over 255 and a note over 1000 characters`
- `notifies the authors in the name of the acting user`
- `appends an escaped credit line after the note, or as the whole note`
- `does not append a credit to a never published chapter or to a chapter of another story`
- `emits no event and keeps last_edited_at when appending a credit`

**Acceptance.**
- ✅ Every refusal leaves the `story_chapters` row identical.
- ✅ A pseudonym `<b>x</b>` in a credit line is stored escaped.
- ✅ No existing `StoryPublicApi` method or DTO changes.
- ✅ `pnpm run gate` green.

### Phase 3 — Planning tables, statuses and save rules (Calendar)

**Goal.** Store a planning, compute its statuses, and enforce its rules on save. No screen
yet. **Reads.** §1.4 B and C2, §2.2, §2.3.3, §2.3.4.

**Deliverables.**
- `CS/Database/Migrations/`: `2026_12_28_100000_add_writing_columns_to_calendar_collaborative_story_settings_table.php`,
  `2026_12_28_100100_create_calendar_collaborative_story_chapters_table.php`,
  `2026_12_28_100200_create_calendar_collaborative_story_chapter_writers_table.php`. The
  shipped ones are dated 2026_12_27 and must not be edited. Short explicit names for
  the indexes (MySQL's limit is 64 characters). `down()` drops index, then column.
- `CS/Models/PlannedChapter.php` (`writers()`), `CS/Models/PlannedChapterWriter.php`;
  `writing_started_at` in `CollaborativeStorySettings` (fillable, datetime cast).
- `CS/Support/ActivityFinished.php`: `check(?Carbon $endsAt, ?Carbon $archivedAt): bool`,
  finished when either has passed. Not `Activity::state`: it answers « draft » first.
- `CS/Support/ActivityLock.php`, `CS/Support/PlannedChapterStatus.php` (enum),
  `CS/Support/Planning.php` and `CS/Support/PlannedChapterState.php` (readonly values:
  planned chapter, number, writer ids, Story's DTO or null, `isPublished`, `hasText`,
  `isInTurn`, `status`).
- `CS/Services/CollaborativeStoryPlanningReader.php`: `read(Activity $activity): Planning`.
  One `getChaptersByIds()` call.
- `CS/Services/CollaborativeStoryPlanningService.php`:
  `save(int $activityId, array $rows, array $removedIds): void` and
  `releaseWriter(int $userId, ?int $activityId = null): void`.
- `CS/Services/CollaborativeStoryParticipantService.php`: `leave()` and `removeUser()`
  release the plume in the same transaction (activity locks in ascending id order).

`save()`, under the activity lock: `$rows` is keyed by planned-chapter id or `new-N`, in
order, each `writing_ends_at`, `publishes_at`, `user_ids`. Ignore rows and removals for a
published chapter or an unknown id. Keep unpublished chapters absent from both
arguments. Append new rows. Then check the **resulting** list: both dates present;
publication ≥ deadline; deadline > previous publication (`published_at` if published,
else its planned date); within the active period (an unset bound is no bound); each new or
changed date in the future (compare to the minute); an added plume is a participant and,
if the stored publication date has passed, that date changed too. At most 50 chapters.
Refuse everything when the activity is finished. Errors: one `ValidationException`, error
bag `planning`, keys `chapters.<key>.<field>`, or `planning` for the whole.

Lang: `CS/Resources/lang/fr/collaborative-story.php`, new `planning` group (statuses,
errors).

**Tests.** `CST/PlanningSaveTest.php`:
- `saves chapters with dates and several plumes`, `prepares a planning without a story`
- `refuses a publication date before the deadline`
- `refuses a deadline not later than the previous publication date`
- `uses the real publication moment of a published previous chapter`
- `refuses dates outside the active period`, `refuses a new date in the past`
- `accepts an unchanged past date`, `moves several chapters in one save`
- `refuses a plume who is not a participant`
- `refuses a new plume on a chapter whose publication date has passed unless it moves`
- `keeps dates and plumes of a published chapter whatever is sent`
- `removes an unpublished chapter and renumbers the next ones`
- `keeps an unpublished chapter that the form did not send`
- `ignores a chapter of another activity`, `refuses to change the planning of a finished activity`

`CST/PlanningStatusTest.php`: one test per status of §1.4 C2, plus
`shows a waiting chapter late once its date has passed`,
`keeps a deleted chapter published`, `reads a chapter published in Story but not recorded as published`,
`opens the first chapter only when the activity is active`.
`CST/ParticipantCleanupTest.php`: `unassigns a withdrawn, deactivated or deleted member from
unpublished chapters only`.

Statuses need Story chapters: use the helpers of `app/Domains/Story/Tests/helpers.php`, and
add `planChapter()` to `CST/helpers.php`.

**Acceptance.**
- ✅ `migrate`, `migrate:rollback`, `migrate` succeed on the MySQL dev database with an
  existing settings row, which keeps its values.
- ✅ A refused save changes no row.
- ✅ The activity lock is the first query of `save()`'s transaction.
- ✅ `pnpm run gate` green.

### Phase 4 — One activity per story, base-story lock, date guards

**Goal.** Refuse what would mix two activities in one story or strand a planned chapter.
**Reads.** §1.4 A, B9, B10, H; §2.3.4, §2.3.6. Phase 3 left the planning tables,
`ActivityLock`, `ActivityFinished::check()` (use it for « unfinished » everywhere), `writing_started_at` and `CollaborativeStoryPlanningService::save()`.

**Deliverables.**
- `CS/Services/CollaborativeStoryConfigService.php`: `otherActivityUsing(int $storyId, int
  $exceptActivityId): ?Activity` (unfinished ones); in `saveSettings()`, take the activity
  lock, read the settings row with `lockForUpdate()`, refuse a **changed** story used
  elsewhere, and refuse any change or detachment once `writing_started_at` is set. An
  unchanged story is never refused.
- `CS/Observers/GuardCollaborativeActivityDates.php`, registered in
  `CollaborativeStoryServiceProvider`: on `updating`, for this type and only if a date
  changed. Errors on the changed field (`active_ends_at`, `archived_at` or
  `active_starts_at`).
- `CollaborativeStoryPlanningService::save()` refuses while the story is shared.
- `CS/Resources/views/components/collaborative-story-config.blade.php`: warning naming the
  other activity; once writing has started, the title and the reason replace the radios
  and selects (an absent `base_story_id` already means « keep »).

**Tests.** `CST/OneStoryRuleTest.php`:
- `refuses a story used by another unfinished activity and saves nothing`
- `counts drafts and activities without end as unfinished`
- `accepts a story whose other activity is finished or archived`
- `refuses to reopen a finished activity whose story is used elsewhere`
- `still saves two activities that already share a story, and warns on both`
- `refuses to save a planning while the story is shared`
- `accepts a story that already has chapters`

`CST/BaseStoryLockTest.php`: `changes the story while nothing was written`,
`refuses to change or detach the story once a text was saved, even by a forged request`,
`keeps the lock when the story is deleted`.
`CST/ActivityDateGuardTest.php`: `refuses an end before a planned publication`,
`refuses a start after a planned deadline`, `ignores published chapters`,
`does not concern other activity types`.

**Acceptance.**
- ✅ A refused activity save leaves activity and settings rows unchanged.
- ✅ Existing `BaseStoryConfigTest` and `AdminConfigTest` pass unedited.
- ✅ `pnpm run gate` green.

### Phase 5 — Planning form on the edit page

**Goal.** Gestionnaires create and change the planning. **Reads.** §1.4 B, C2 (the sentence
on dates), C3; §2.3.7, §2.4. Phases 3–4 left `CollaborativeStoryPlanningReader::read()` and
`CollaborativeStoryPlanningService::save(int $activityId, array $rows, array $removedIds)`,
with error bag `planning`.

**Deliverables.**
- `CS/Http/routes.php`: `PUT /admin/calendar/collaborative-story/{activity}/planning`, name
  `calendar.admin.collaborative-story.planning.update`, middleware `web, auth, role:` admin,
  tech-admin, moderator (as `calendar.admin.quote-contest.`).
- `CS/Http/Requests/SavePlanningRequest.php`: shape only (`chapters` array, `chapters.*`
  dates and `user_ids`, `removed` integers), error bag `planning`.
- `CS/Http/Controllers/CollaborativeStoryPlanningController.php`: type check (404), call,
  back to the edit page.
- `CS/Resources/views/partials/_planning-form.blade.php`, `_planning-row.blade.php`, pushed
  to `activity-config-extras` from the config component, on edit only.

Form: « Nombre de chapitres » and « Préparer » without a planning, then « Ajouter un
chapitre ». Per chapter: number, status, « sans plume », two dates, participants as
checkboxes, a link to the draft (`chapters.show`) when there is one. Published chapters are
text, without inputs. « Retirer » asks in place, says when a text exists and what becomes of
it, then marks the row; it takes effect on save. New rows: clone a `<template>` rendered
with key `__KEY__`, replaced by `new-N`; after a refusal, rebuild them from `old('chapters')`
and continue N after the highest. Dates post UTC, so `old()` goes back unchanged. No
HTML `required` in the template.

**Tests.** `CST/PlanningAdminTest.php`:
- `lets a moderator, an admin and a tech admin save the planning`
- `refuses a confirmed member and a guest, and saves nothing`
- `answers 404 for another activity type`
- `shows errors on the chapter concerned and keeps what was typed, new chapters included`
- `lists only participants as possible plumes`
- `shows a published chapter without inputs`
- `says that removing a written chapter leaves its text in the story`
- `marks the chapter in turn without plume`, `says that planned dates are indicative`

**Acceptance.**
- ✅ Saving the activity form does not touch the planning, and the reverse.
- ✅ The create page shows no planning form.
- ✅ `pnpm run gate` green.

### Phase 6 — First publication and mention des plumes — **risky**

**Goal.** Record a planned chapter's first publication and credit its plumes exactly once.
**Reads.** §1.4 F, §2.3.4, §2.3.5. Phase 2 left
`StoryPublicApi::appendChapterCredit(int $storyId, int $chapterId, string $line): bool`
(plain text; Story escapes it). Phase 3 left `PlannedChapter` (`chapter_id`,
`published_at`, `credited_at`), its writers and `ActivityLock`.

**Deliverables.**
- `CS/Support/WritersCredit.php`: `line(array $names): ?string`. Alphabetical, « , » then
  « et »; lang keys in the `planning` group.
- `CS/Services/CollaborativeStoryPublicationService.php`: `record(int $plannedChapterId)`,
  `settle(int $activityId)`.
- `CS/Listeners/RecordPlannedChapterPublication.php`, subscribed to `ChapterPublished` in
  `CollaborativeStoryServiceProvider`: one lookup by `chapter_id` with `published_at` null,
  then `DB::afterCommit()`, `try` / `report()`.
- `CollaborativeStoryPlanningService::save()` calls `settle()` before its own transaction.

The story id is `getStoryIdByChapterId()`'s answer. `published_at` is Story's
`firstPublishedAt`. When `appendChapterCredit()` returns false, leave `credited_at` null.

**Tests.** `CST/WritersCreditTest.php`:
- `credits one, two and three plumes in the author note when the author publishes`
- `credits when Story publishes at the date set by the author`
- `adds the line after the existing note, even beyond 1000 characters`
- `credits once when the chapter is withdrawn and published again`
- `does not restore a mention the author removed`
- `adds no line without plume, then or later`
- `escapes the pseudonym`, `names the plumes assigned at publication, not earlier ones`
- `publishes even when the mention fails, and adds it at the next planning save`
- `records nothing when the publication is rolled back`
- `ignores chapters outside any planning`
- `freezes plumes and opens the next turn`

**Acceptance.**
- ✅ Publishing through the ordinary form and through `story:publish-scheduled-chapters`
  give the same note.
- ✅ An exception in the listener does not reach the publishing request.
- ✅ `pnpm run gate` green.

### Phase 7 — Planning on the activity page

**Goal.** Participants and gestionnaires read the planning; nobody else learns anything.
**Reads.** §1.3, §1.4 C, §1.5, §2.3.8, §2.4. Earlier phases left
`CollaborativeStoryPlanningReader::read()` (statuses, chapter in turn) and the planning
form of the edit page.

**Deliverables.**
- `CS/View/Models/PlannedChapterView.php` and `CS/View/Models/PlanningViewBuilder.php`:
  `for(Activity $activity, int $viewerId, bool $isManager): array`. One
  `getPublicProfiles()` call. A plume without public profile is left out.
- `CS/View/Components/CollaborativeStoryComponent.php`: builds it only for a confirmed
  participant or a gestionnaire (moderator, admin, tech-admin); passes null otherwise.
- `CS/Resources/views/partials/_planning.blade.php`, included in `collaborative-story.blade.php`.
- Same component: the withdrawal confirmation says so when the member has unpublished
  chapters.
- `app/Domains/Calendar/Database/Seeders/E2eCollaborativeStorySeeder.php`: two active
  activities on their own new stories of `author`, `confirmed` being a plume: one with chapter
  1 in turn without text, one with chapter 1 published, chapter 2 written, chapter 3 without
  plume. The seeded activities that share story 1 stay: they show the warning.

**Tests.** `CST/PlanningPageTest.php`:
- `shows the whole planning to a participant`
- `shows nothing of the planning to a confirmed member who is not a participant`
- `shows nothing of the planning to a participant who lost the confirmed role`
- `shows the planning to a gestionnaire who is not a participant`
- `never sends a draft title, slug or text to a participant or to a plume of another chapter`
- `links a published chapter only for a viewer who may read the story`
- `hides the title of a withdrawn chapter`
- `shows « sans plume » to gestionnaires and « À attribuer » to participants`
- `says when no planning exists, with the edit link for gestionnaires only`
- `loads profiles and chapters in one query each` (same query count with 2 and 6 chapters)

`CST/E2eSeederTest.php`: the two new activities.

**Acceptance.**
- ✅ The « never sends » test looks at the raw HTML, with a draft titled with a unique word.
- ✅ Existing `ActivityPageTest` and `EnrolmentPageTest` pass unedited.
- ✅ `pnpm run gate` green.

### Phase 8 — Writing endpoint — **risky**

**Goal.** A plume, and only a plume, saves the text of the chapter in turn. No form yet.
**Reads.** §1.4 D, §2.3.2, §2.3.4, §2.3.7. Earlier phases left
`StoryPublicApi::getChapterDraft()` / `saveChapterDraft()` with `ChapterDraftException`,
`CollaborativeStoryPlanningReader::read()`, `ActivityLock`, `WritersCredit::line()` and
`writing_started_at`.

**Deliverables.**
- `CS/Support/WritingRefusal.php` (enum): `NotAssigned`, `NotActive`, `PreviousNotPublished`,
  `DeadlinePassed`, `AlreadyPublished`, `NoStory`, `StoryUnavailable`, `OwnerNotAuthor`,
  `BlockDocument`, `ChapterMissing`; `CS/Support/WritingRefusedException.php`.
- `CS/Services/CollaborativeStoryWritingService.php`:
  - `refusalFor(Activity $activity, int $plannedChapterId, int $userId): ?WritingRefusal`,
    `NotAssigned` first;
  - `noteLimit(...)`: `max(1, 1000 − length of the mention)`. **Never 0**: `maxstripped:0`
    accepts everything;
  - `save(...)`: transaction, activity lock, `refusalFor()` again, note limit, draft save,
    then `chapter_id` and `writing_started_at` (if null). `chapter_id` pointing to a chapter
    that no longer exists, while the story does, is a first save.
- `CS/Http/Requests/SaveChapterTextRequest.php`: `title` (`required_trimmed`, max 255),
  `content` (required), `author_note` (`maxstripped:1000`), `base_fingerprint` (nullable).
- `CS/Http/Controllers/CollaborativeStoryWritingController.php` and the route
  `PUT /calendar/collaborative-story/{activity}/chapters/{plannedChapterId}`, name
  `collaborative-story.chapters.update`, middleware `web, auth, compliant, role:user-confirmed`.
  Always redirect to the activity's page, not `back()`. Refusal: old input and the reason in
  the session (`cs_writing_refusal`). `Stale`: old input and `cs_writing_conflict`.

**Tests.** `CST/WritingEndpointTest.php`:
- `creates the draft at the end of the story on the first save and locks the base story`
- `updates the same draft on the next save, without credit`
- `refuses a plume of another chapter, another participant and a gestionnaire who is not a plume`
- `redirects a non-confirmed user and a guest`, `answers 404 outside role_restrictions`
- `gives the same answer for an unknown chapter and for someone else's`
- one test per other refusal, each checking that Story is unchanged
- `refuses the second of two first saves and creates one chapter only`
- `refuses once a save made before a co-plume's, then accepts it from the new version`
- `refuses once a save made before the story account's edit`
- `refuses to overwrite a chapter turned into blocks`
- `keeps the publication date set by the story account`
- `limits the note to 1000 characters less the mention`
- `writes again after the story account deleted the draft`
- `keeps the typed text in the session after a refusal`

**Acceptance.**
- ✅ No request field chooses the story, the owner account or the Story chapter.
- ✅ Nothing in Calendar names a class of `Story\Private`.
- ✅ `pnpm run gate` green.

### Phase 9 — Writing form on the activity page

**Goal.** Plumes write, see why they cannot, and never lose what they typed. **Reads.** §1.4
D, §1.6 (mobile, accessibility), §2.3.8, §2.4. Phase 8 left the route
`collaborative-story.chapters.update` (fields `title`, `content`, `author_note`,
`base_fingerprint`), `refusalFor()`, `noteLimit()`, and the session keys
`cs_writing_refusal` and `cs_writing_conflict` with old input. Phase 7 left the planning on
the page.

**Deliverables.**
- `CollaborativeStoryWritingService::panelFor(Activity $activity, int $userId): ?WritingPanel`
  (`CS/View/Models/WritingPanel.php`): for a current plume of the chapter in turn, the draft
  and either the form or the reason it is closed; null for anyone else.
- `CS/Resources/views/partials/_writing.blade.php`: form with
  `<x-editor::rich-text name="content" toolbar="links">` and `name="author_note"
  toolbar="narrative"`, the note's limit and « la mention des plumes sera ajoutée à la
  publication »; the saved text, read-only, when closed; the message for a block document.
- `CS/Resources/views/partials/_typed-text.blade.php`: what was typed, to copy, whenever a
  refusal comes back and the form is not shown, **even to someone who no longer sees the
  planning**. It prints old input: pass it through Purifier `strict-with-links`.
- Lang: `writing` group, one sentence per refusal.
- `CS/README.md`, `app/Domains/Calendar/AGENTS.md` (invariants: lock order, one-story rule,
  who receives a draft; `ChapterPublished` under « Listens To »), `app/Domains/Calendar/README.md`.

**`base_fingerprint` rule.** After `cs_writing_conflict`: the fingerprint of the version
shown beside the form. After any other error: the one that was posted, null included
(test the key's presence, `old()` alone does not tell). Otherwise the draft's, or empty.
Taking the current one after a plain validation error would let an old text silently
replace a co-plume's.

**Tests.** `CST/WritingFormTest.php`:
- `shows the form with the saved text to the plume of the chapter in turn`
- `shows a co-plume the last saved text`
- `shows neither form nor text to other participants, other plumes and gestionnaires`
- `says why writing is closed` (dataset of refusals)
- `shows the saved text without form after the deadline`
- `shows both versions after a conflict and carries the new fingerprint`
- `keeps the posted fingerprint after a validation error`, `keeps an empty one too`
- `gives back the typed text to a plume unassigned meanwhile, sanitised`
- `shows a message instead of the form for a block document`

**Acceptance.**
- ✅ After a refusal, the typed title, text and note are in the page.
- ✅ A plume opening the draft at its normal address still gets a 404 (test it).
- ✅ `pnpm run gate` green.

### 3.2 Visual QA checklist

Written now, while the flows are fresh. VERIFY fills it in its reply, not here.

| Surface | Check | OK? |
|---------|-------|-----|
| Edit page, no planning | Choose 3 chapters, « Préparer », fill dates and plumes, save; add a fourth; dates come back in local time | |
| Edit page, errors | A wrong date shows on its chapter; new chapters and checked plumes are kept | |
| Edit page, removal | Confirmation in place, by keyboard too; different text when the chapter is written | |
| Edit page, locked story | Title and reason instead of the choice | |
| Edit page, shared story | Seeded activities on story 1: warning naming another; planning refused | |
| Activity page, participant | All statuses readable without colour; own chapters stand out; dates local; « Dates indicatives » | |
| Activity page, member not signed up, and non-confirmed | No trace of the planning | |
| Activity page, gestionnaire | « sans plume », link to the draft opens it | |
| Whole loop | Plume writes and saves; `author` publishes from the usual form; mention in the note; chapter 2 opens | |
| Mention | One, two and three plumes; note already present; read by a reader | |
| Conflict | Two browsers on one chapter: second save refused, both versions visible, next save accepted | |
| Simultaneous first saves (MySQL dev app) | Two parallel PUT requests by two co-plumes: one chapter, one refusal, no 500 | |
| Deadline passed while typing | Reason shown, typed text on screen and copyable | |
| Advanced mode | `author` converts the draft: the plume sees the message, blocks intact | |
| Story deleted, or owner deactivated | « Cette histoire n'est plus disponible. », no form | |
| 375 px | Planning without horizontal scroll; writing form usable; planning form usable | |
| Dark theme | Planning, writing form, warnings | |

### 3.3 Open items

- Phase 5: `<x-shared::datetime-local-input>` inside a cloned `<template>` has no precedent.
  It should start by itself when inserted (Alpine watches the DOM). If not, call
  `Alpine.initTree()` on the row. PHP tests cannot see it: try it in the browser in the phase.
- Phase 6: `DB::afterCommit()` is not used elsewhere in the project. Laravel runs it under
  `RefreshDatabase` as if the test's own transaction were not there; the first test of the
  phase proves it.
- Phase 7: seeded stories need free pinned ids; read `E2eStorySeeder` first.

## 4. Decisions

Append-only. Every question the user arbitrated, as given. BUILD reads this
before asking anything already settled. Never edit a row — add one that
supersedes it.

| # | Date | Step | Question | Decision | Supersedes |
|---|------|------|----------|----------|------------|
| D1 | before 2026-12-26 (first slice) | REFINE | Which account authors the story? | The managing gestionnaire's own account, or the account designated as « Le Jardin » (since the first slice's try-out, one account for the whole site, set by admins) | |
| D2 | before 2026-12-26 (first slice) | REFINE | How are the writers credited? | Automatically, in the chapter's author note; no separate per-chapter signature | |
| 1 | 2026-12-26 | REFINE | Can the attached story already have chapters, and can two activities share one story? | Chapters yes: new ones are added after them. Sharing no: only one unfinished collaborative activity per story | |
| 2 | 2026-12-26 | REFINE | Who sees the planning (which member writes which chapter, writing deadline, publication date)? | All participants, and gestionnaires. Other members do not see it | |
| 3 | 2026-12-26 | REFINE | A chapter's turn has come but nobody is assigned to it (never assigned, or its writer left): what happens? | It waits. Gestionnaires see it marked « sans plume », and later chapters wait until they assign someone or remove the chapter | |

### Assumptions made without asking

Each is a decision the user may want to reverse — WRAP surfaces them.

| # | Assumption | Made at | Reversible? |
|---|------------|---------|-------------|
| A1 | Decision 3 also applies when the departed writer left a saved text: it is not published automatically without a plume. The story account can still publish it by hand, uncredited | REFINE | Yes |
| A2 | « One unfinished activity per story » is refused when the story is attached or a finished activity is reopened. Activities already sharing a story keep it, with a warning, but cannot save a planning until it is resolved. Draft activities count as unfinished | REFINE | Yes |
| A3 | Late chapters never shift later dates; gestionnaires move them, several at once if needed | REFINE | Yes |
| A4 | A chapter's writing deadline must be later than the previous chapter's publication date (stricter than « both dates increase »), or its turn could be empty | REFINE | Yes |
| A5 | The base story is locked from the first saved text, even if the story is then deleted | REFINE | Yes |
| A6 | The story account keeps all its rights on its story during the activity; effects in §1.4 G. A hand publication counts as the chapter's publication; an unpublication or deletion afterwards does not close the next turn | REFINE | Yes |
| A7 | Removing a planned chapter leaves its saved text in the story as an ordinary draft, rather than deleting it | REFINE | Yes, but texts deleted under the opposite rule would be lost |
| A8 | Participants see neither the unpublished text nor the title of a chapter that is not theirs; co-plumes share one text; gestionnaires read all of them | REFINE | Yes, though a text once shown cannot be hidden again |
| A9 | Plumes are not story collaborators, because collaborators with the author role can edit every chapter | REFINE (first slice) | Costly |
| A10 | An empty chapter is held and blocks the next ones; a text present at the date is published as is, without approval | REFINE (first slice) | Yes |
| A11 | Writing deadline and publication date are two required fields, with times, within the activity's active period. The activity's end cannot be moved before a date still planned | REFINE | Yes |
| A12 | Assigning someone to a chapter whose publication date has passed requires new dates | REFINE | Yes |
| A13 | The mention names the plumes assigned at publication. Someone who wrote and was then replaced, or whose account is gone, is not named | REFINE | Yes, before publication |
| A14 | Plumes count as readers for comments on their own chapter: they can comment and annotate it, and earn the usual chapter credit for a comment; the story account gets the author's side | REFINE (first slice) | Yes |
| A15 | The story's authors get the existing co-author notification at every save by a plume | REFINE | Yes |
| A16 | Two gestionnaires saving the planning at the same time: the last save wins, except on chapters already published | REFINE | Yes |
| A17 | A finished story needs no new lock | REFINE (first slice) | Yes |
| A18 | Planned chapters are numbered from 1 in the activity, even if the story already has chapters | REFINE | Yes |
| A19 | Split into 2 tasks: this one, then `collaborative-stories-publication` (publishing at the planned date, chapters that wait). Until it ships, A1 and A10 describe that task only: here nothing is published by itself | DESIGN | Yes |
| A20 | The story account's own chapter form is not protected against a plume's save made while it was open | DESIGN | Yes, but a text replaced that way is lost |
| A21 | An archived activity counts as finished for the one-story rule | DESIGN | Yes |
| A22 | Once a chapter is published, the next deadline is compared with its real publication, not its planned date | DESIGN | Yes |
| A23 | The activity's start and archiving are guarded like its end (§1.4 B9), and a finished activity's planning is closed | DESIGN | Yes |
| A24 | « En retard » wins over « À venir »: a chapter still waiting is shown late once its own date has passed | DESIGN | Yes |
| A25 | The mention lists plumes alphabetically, and is added just after the publication, not within it | DESIGN | Yes |
| A26 | If the story account is no longer an author and a co-author publishes, the mention is still added | DESIGN | Yes |
| A27 | At most 50 planned chapters per activity | DESIGN | Yes |
| A28 | If the story account deletes a draft while a plume is writing, the plume's save creates it again, without a warning | DESIGN | Yes |
| A29 | The draft fingerprint is a hash of the chapter's title, text, note and blocks, not of `updated_at`: a save that changes nothing does not make a co-plume's text stale | BUILD 2 | Yes |
| A30 | In a draft save the title is only trimmed, as in the ordinary form; a title or text is blank when nothing is left after stripping tags, decoding entities and trimming spaces and U+00A0 | BUILD 2 | Yes |
| A31 | The mention's alphabetical order ignores case and accents (`Str::ascii`); a plume with no profile left is not named, and with none named no line is added | BUILD 6 | Yes |
| A32 | `settle()` reads outside any transaction before the planning save's own one, so « the lock is the first statement » holds for the save's transaction, not for the whole call; the Phase 3 test was narrowed to that | BUILD 6 | Yes |
| A33 | `releaseWriter()` takes the locked activity, not `?int $activityId`: the withdrawal must lock the activity as the first statement of its own transaction, so the caller locks and the plain read of a user's activities (`activityIdsOf()`) runs before that transaction | BUILD fix 3–6 | Yes |
| A34 | Writing refusals are checked in this order: not assigned (unknown chapter and other activity included), activity not active, chapter published, previous not published, deadline passed, no story, story unavailable, owner no longer an author. `ChapterMissing` is only a chapter that still exists in another story; a chapter that no longer exists is written again (A28) | BUILD 8 | Yes |
| A35 | After a conflict the plume saves over the current version with that version's fingerprint, as the page shows it then; the session carries only the planned chapter id, not a fingerprint | BUILD 8 | Yes |

## 5. Build & verify log

One line per phase or checkpoint as it lands (commit sha, gate result,
anything that contradicted the plan), then VERIFY's result block. Checkpoint
results go here too, under their id.

- **Phase 1** (2026-12-26): `ChapterHtml`, `ChapterFields`, `persistNewChapter()` /
  `persistChapterChanges()` extracted; 5 characterization tests added, green before and
  after; all Story tests pass unedited; `pnpm run gate` green. Nothing contradicted the plan.
- **Phase 2** (2026-12-26): `ChapterDraftService` + `getChapterDraft()` / `saveChapterDraft()` /
  `appendChapterCredit()` on `StoryPublicApi`, `ChapterDraftDto` / `ChapterDraftRefusal` /
  `ChapterDraftException`; the 18 planned tests in `StoryPublicApiChapterDraftTest` pass;
  `pnpm run gate` green. Nothing contradicted the plan.
- **Phase 3** (2026-12-26): three migrations (settings column + index, planned chapters,
  writers), `PlannedChapter` / `PlannedChapterWriter`, `ActivityFinished`, `ActivityLock`,
  `PlannedChapterStatus`, `Planning` / `PlannedChapterState`, `CollaborativeStoryPlanningReader`,
  `CollaborativeStoryPlanningService` (`save()`, `releaseWriter()`), plume release in
  `leave()` / `removeUser()`; `PlanningSaveTest`, `PlanningStatusTest` and the cleanup test
  pass; migrate / rollback / migrate on MySQL dev passes. Nothing contradicted the plan.
- **Phase 4** (2026-12-26): `otherActivityUsing()`, lock + settings-row lock + story-shared and
  base-story-lock refusals in `saveSettings()`, `GuardCollaborativeActivityDates` observer,
  shared-story refusal in `PlanningService::save()`, config panel warning / locked view;
  `OneStoryRuleTest`, `BaseStoryLockTest`, `ActivityDateGuardTest` pass, gate green.
- **Phase 5** (2026-12-26): `PUT .../planning` route, `SavePlanningRequest`, `CollaborativeStoryPlanningController`, `_planning-form` / `_planning-row` partials pushed from the config component; `PlanningAdminTest` (14 tests) green; gate see below. Nothing contradicted the plan.
- **Phase 6** (2026-12-26): `WritersCredit`, `CollaborativeStoryPublicationService` (`record()`,
  `settle()`), `RecordPlannedChapterPublication` on `ChapterPublished`, `settle()` first in the
  planning save; the 12 planned tests in `WritersCreditTest` pass; gate green. The Phase 3 test
  « lock is the first query » now looks inside the save's transaction (A32).
- **Fix 3–6** (2026-12-26), after verify: withdrawal (`leave()`, `removeUser()`) always locks
  the activity first and reads the planning with `lockForUpdate()` (A33); the date observer
  reads the planning and the settings row with `lockForUpdate()`; the « Préparer » box hides
  on a reactive `rowCount`. New tests in `ParticipantCleanupTest`, `ActivityDateGuardTest`,
  `PlanningAdminTest`; Calendar 567 passed.
- **Phase 7** (2026-12-26): `PlannedChapterView`, `PlanningViewBuilder`, `_planning` partial in the activity component (confirmed participants and gestionnaires only), leave confirmation mentions unpublished chapters, two seeded planned activities; `PlanningPageTest` (11) and `E2eSeederTest` green.
- **Phase 8** (2026-12-26): `WritingRefusal`, `WritingRefusedException`, `CollaborativeStoryWritingService`
  (`refusalFor()`, `noteLimit()`, `save()` under the activity lock), `SaveChapterTextRequest`,
  `CollaborativeStoryWritingController` and `PUT …/chapters/{plannedChapterId}`; `WritingEndpointTest`
  (25) failed on the missing route first, then green; gate green. Decisions A34–A35.
- **Phase 9** (2026-12-26): `WritingPanel`, `panelFor()`, `_writing` and `_typed-text` partials, `writing.form/closed/refusal` lang; `WritingFormTest` (14) green.
- **Fix try-out** (2026-12-26): tabs on the admin edit page (Planning, Inscriptions, Paramètres) and
  a card layout for the sign-ups; `EditPageTabsTest` (9) failed first, then green; Calendar 628
  passed; feature spec 9 passed.
