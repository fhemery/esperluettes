# Collaborative writing: notifications — context

> The task's single working file. Every agent reads **§0 Handoff first**, then
> only the sections it needs, and writes its own section plus one Handoff entry
> before it finishes. WRAP compacts the whole thing into `README.md` and the
> folder is archived (see `.agents/loop/README.md`).
>
> A section still reading `_Not written yet._` has not been done — that is how
> `/continue-task` knows where the task stands.

**Complexity:** 3 /5 · **Mode:** interactive

## 0. Handoff

What the next agent needs that the sections below do not say: a trap found, the
assumption most likely to be reversed, something deliberately left out, what to
double-check. Newest entry first; 3–8 lines each; never a summary of the
section you just wrote.

### BUILD phase 3 → next

- SQLite trap: an unknown double-quoted column in a `WHERE` is read as a string literal, so with the stamp columns missing `notifyOpening()` silently matches nothing instead of throwing; only `held_notified_for` (in an `UPDATE … SET`) raises. `NotificationsReleaseTest` asserts that one only. On MySQL both throw and are reported.
- `ChapterDraftDto::$isBlank` has no default: any new construction outside `ChapterDraftService::toDto()` must pass it.
- Test helpers: `heldChapter()`, `replanChapter()`, `addPlume()`, `otherRunningActivity()`, `runCollaborativeStoryCommand()`; `restoreCollaborativeStoryNotifications()` undoes `failCollaborativeStoryNotifications()` (the command resolves `CollaborativeStoryAlerts` fresh each run).
- The e2e seeder test needs `E2eProfilesSeeder`: without profiles `plumes()` filters everyone out and « no notification » passes vacuously. It also checks the TURN plume can write.
- N2/N5 send inside their own locked transaction (not `afterCommit()`), so a failed send rolls the stamp back; Calendar `AGENTS.md` states this exception.
- Lang names follow phases 1 and 2 (sentence about « je ») rather than §1.6's « Écriture collaborative : … » labels (A21).

### BUILD phase 2 → phase 3

- `CollaborativeStoryNotifier` now also takes `StoryPublicApi` and `ActivityLock`; `WritingService` and `PublicationService` take the notifier, so `failCollaborativeStoryNotifications()` also forgets them. A route caches its controller across requests of one test: to retry after a failing mock, call the (fresh) notifier directly.
- N3/N4 deviation: none. One N4 notification carries all readers, a second all non-readers (empty title and slugs); tests count notifications, not recipients. `releaseCollaborativeStoryNotifications()` re-runs the migration; `notifications_after` is only read in SQL.
- Phase 3 adds `opening_notified_at` and `held_notified_for` in its own migration (after `2026_12_30_100000`); `collaborativeNotifications()` maps only the four types built so far.

### BUILD phase 1 → phase 2

- `CollaborativeStoryNotifier` has only the three dependencies it uses (`NotificationPublicApi`, `ProfilePublicApi`, `AuthPublicApi`); add `StoryPublicApi` and `ActivityLock` when N3/N4 need them. Its `holding()` helper decides recipients from roles; a deactivated account is recognised by its soft-deleted profile (Profile's listener), not by `users.is_active` — tests use `deactivateAccount()`.
- `PlanningService::save()` computes the N1 lines **before** `apply()`: `apply()` updates the very chapter models the dates are compared with.
- Tests render `display()` in French: set `app()->setLocale('fr')`; `collaborativeNotifications($suffix)` returns recipients, payload and rendered text.

### VERIFY specs → WRAP (2026-12-27)

- Spec: `e2e/tests/features/collaborative-stories-notifications.spec.ts` (delete at WRAP), page object `CollaborativeNotificationsPage`, seeder `E2eCollaborativeStoryNotificationsSeeder` (separate: the activity seeder's test asserts it sends nothing).
- Covered in the browser: N1 lines + link, N5 (3 reasons) / N6 + admin edit link, moderator sees neither, mobile 375 px wrap (item inside viewport).
- Pushed back to feature tests (already there): N2, N3, N4, private-story N4, preferences rows, empty state. Not automatable: N2/N3/N4 through real triggers need the clock.
- The notifications page is wider than a phone viewport because of the layout's decorative bird (not ours); the spec checks the item, not the page.

### DESIGN+PLAN → BUILD (2026-12-27)

- Riskiest: phase 3 (once only under two runs, no burst at the release, same « sans texte » as publication). Likeliest to be reversed: A16 (writing open told up to 5 minutes late), A18.
- **The « sans texte » trap below is wrong on one point:** an image alone is blank for publication (`ChapterDraftService::isBlank()`, checked in the code and its test). §1.4.5 is corrected. Never use `PlannedChapterState::hasText` for N5.
- Verified: an archived or draft activity page is a 404 for everyone (`ActivityService::findVisibleBySlugOrFail`); only an author of the story can publish by hand (`ChapterPolicy::edit`); the Discord channel only inserts rows, so a send can be rolled back; `DB::afterCommit()` is already used by this plugin under `RefreshDatabase`.
- Trap, tests: Story also sends through `NotificationPublicApi`, inside the publication's transaction. A mock that fails every send breaks the publication by itself: fail only the `calendar.collaborative_story.*` types.
- Migrations must sort after `2026_12_29_100000`. The `calendar` group is registered by `QuoteContestServiceProvider`, which boots just before this plugin's provider.

### REFINE → DESIGN+PLAN (2026-12-27)

- No blocking question. Likeliest to be reversed: A2 (no dates in the text), A3 (creator unavailable = nobody), A9 (two notifications when an assignment opens writing).
- Trap, release burst: `CollaborativeStoryPublicationService::settle()` can record an old publication late (`published_at` null), and chapters may already be open or held. §1.4.8 needs a baseline, compared in SQL as `automatic_after` is.
- Trap, « sans texte »: `PlannedChapterState::hasText` is `characterCount > 0`, publication uses Story's `isBlank()` (an image alone counts). The held alert must agree with publication.
- Trap, dates: stored UTC, converted in the browser only; no server-side display timezone exists. Hence A2.
- Trap, recipients: `createNotification()` throws on any id without a public profile (deactivated); published chapters keep such plumes. Filter first.
- `RecordPlannedChapterPublication` swallows errors by design: a failed notification must never undo a publication, a save or a withdrawal.

## 1. Functional spec

> REFINE. **What** the feature does, never **how**. Everything here is either
> confirmed by the user or a recorded assumption (§4).

### 1.1 Overview

The activity « Écriture collaborative » tells its plumes what concerns their chapters (assignment and dates, writing open, a co-plume's save, publication), and tells the activity's creator when a chapter is stuck (not published at its date, or left without plume). Today only the story's authors and readers are told anything, by Story's and the reading list's notifications, which stay unchanged.

### 1.2 Vocabulary

| Term | Meaning |
|------|---------|
| Plume | Participant assigned to a planned chapter |
| Créateur | The activity's `created_by_user_id`; the only gestionnaire notified |
| Gestionnaire | Moderator, admin or tech-admin |
| Compte de l'histoire / auteur·ices | Accounts that author the base story in Story |
| Écriture ouverte | The plume could save the chapter now: first never-published chapter, activity active, deadline in the future, base story attached, available and still authored by the story account |
| Chapitre retenu | First never-published chapter whose publication date has passed, without text or without plume |
| Mise en service | The moment this feature is deployed |

### 1.3 Roles & visibility

| Role | Can see | Can do |
|------|---------|--------|
| Guest | Nothing | Nothing |
| `user` (non-confirmed) | Nothing (cannot sign up, so never a plume) | Nothing |
| `user-confirmed` | Notifications about their own chapters | Turn the four plume types off or on |
| Story author | Story's existing notifications; ours only as plume, with the suppressions below | — |
| Moderator / admin / tech-admin | The two staff types, only for activities they created | Turn the two staff types off or on |

No notification carries chapter text, author note, availability, or the title of an unpublished chapter.

### 1.4 Functional requirements

#### 1.4.0 The six notifications

`{activité}` is the activity name, linked to the activity page unless stated. `{n}` is the chapter's number (its rank when the notification is created).

| Id | Recipients | Trigger | French text | Link | Not sent when |
|----|------------|---------|-------------|------|---------------|
| N1 « chapitres modifiés » | Each plume affected by a planning save | Save of the planning | « Le planning de « {activité} » a changé pour vous. » then one line per chapter (§1.4.1) | Activity page | Recipient is the one saving; activity in draft |
| N2 « écriture ouverte » | Plumes of the chapter | Writing becomes open for that plume | « Vous pouvez écrire le chapitre {n} de « {activité} ». » | Activity page | Plume already told for this chapter; writing not open |
| N3 « texte enregistré » | The other plumes of the chapter | A plume saves the shared text | « {pseudo} a enregistré le texte du chapitre {n} de « {activité} », que vous écrivez ensemble. » | Activity page | Silence window (§1.4.3); recipient is an author of the base story |
| N4 « chapitre publié » | Plumes of the chapter at publication | First publication, automatic or by hand | « Le chapitre {n} de « {activité} », dont vous êtes plume, est publié : « {titre} ». » For a plume who cannot read the story: « Le chapitre {n} de « {activité} », dont vous êtes plume, est publié. » | `{titre}`: the chapter. `{activité}`: the activity page, plain text once the activity is archived (its page is a 404) | Recipient is an author of the base story (only an author can publish by hand); activity in draft; chapter no longer published when it is recorded |
| N5 « chapitre retenu » | The créateur | A chapter is retenu | « Le chapitre {n} de « {activité} » n'a pas été publié à la date prévue : {raison}. Les chapitres suivants attendent. » with `{raison}` = « il n'a pas de texte », « il n'a pas de plume » or « il n'a ni texte ni plume » | Activity edit page (admin) | Créateur unavailable (§1.4.7); already sent for this chapter and date |
| N6 « sans plume » | The créateur | Withdrawal, deactivation or deletion leaves an unpublished chapter with no plume | « Le chapitre {n} de « {activité} » n'a plus de plume. » / « Les chapitres {n}, {m} et {p} de « {activité} » n'ont plus de plume. » | Activity edit page (admin) | Créateur unavailable, or is the one leaving; activity in draft, ended or archived |

#### 1.4.1 Planning changes (N1)

1. After a successful save, each person receives **at most one N1** for that save and activity, listing all their changes in chapter order. A refused save sends nothing.
2. Lines:
   - « Chapitre {n} : vous en êtes plume. » (added as plume, on a new or existing chapter)
   - « Chapitre {n} : vous n'en êtes plus plume. »
   - « Chapitre {n} : les dates ont changé. » (writing deadline or publication date differs to the minute, for someone who was and stays plume)
   - « Ancien chapitre {n} : retiré du planning. » (number before the save)
3. One line per chapter and person: a newly assigned plume gets no extra « dates » line.
4. A chapter that only changes number (another was removed) gives no line. Removing then re-adding the same plume in one save gives no line.
5. Published chapters are frozen, so never appear.
6. Co-plumes are not told that someone joined or left their chapter.

#### 1.4.2 Writing open (N2)

1. Sent when writing is open (§1.2) for a plume not yet told for this chapter, whatever opened it: previous chapter published or removed, activity reaching its active start (first chapter), plume assigned to the chapter already in turn, deadline extended, base story attached or restored.
2. Arrives within 5 minutes at the latest.
3. **Each plume is told at most once per assignment to a chapter.** A later deadline change does not repeat it; it gives an N1 « dates ». A plume taken off by one save and put back by a later one is told again (N1, then N2 if writing is open).
4. A turn that arrives after the deadline, or with no usable story, sends nothing; N2 goes if writing opens later.
5. An assignment that opens writing gives N1 (the assignment) and N2 (the opening): two types, separately switchable.

#### 1.4.3 Co-plume save (N3)

1. A save through the plume's form that changes the title, text or note notifies the other plumes. A refused save (conflict, closed, invalid) or an unchanged one sends nothing.
2. The same person's further saves on that chapter are silent for **3 hours** from their last N3; the next changed save after that sends a new one. Each plume has their own window.
3. Co-plumes who are authors of the base story get no N3: Story already tells them of every save.
4. Edits by the story account in the ordinary chapter form send no N3.

#### 1.4.4 Publication (N4)

1. Sent once, at the chapter's first publication, to the plumes assigned then.
2. A withdrawn then republished chapter sends nothing again.
3. Plumes who are authors of the base story get none (Story already sends them « publié automatiquement », or « a modifié le chapitre » on a manual publication).
4. A plume who also has the story in their reading list receives both N4 and the reading-list notification.

#### 1.4.5 Chapter retenu (N5)

1. Checked in the same window as automatic publication: activity active, or ended or archived less than 24 h ago. Draft or not started: nothing.
2. Only the first never-published chapter; those queued behind it are examined once it is out of the way.
3. **One N5 per chapter and publication date.** A chapter held for days, or whose reason changes, sends nothing more.
4. Re-dated (plumes get N1) and held again at the new date: a new N5.
5. « Without text » means what publication means: nothing left once tags and spaces are removed, so **an image alone is not text**. A chapter never written, or whose draft was deleted, is without text.
6. A chapter held for another cause only (story unavailable, story account no longer author, its own `publish_at` set) sends no N5. While the story is unavailable a saved text cannot be read, so it is not called missing.
7. Dates that stay manual because they predate the publication release (`automatic_after`) send no N5: they also predate this one (§1.4.8.3).

#### 1.4.6 Left without plume (N6)

1. Triggered by a participant's withdrawal (only possible while sign-ups are open), deactivation or deletion, not by a gestionnaire's planning save.
2. One notification per activity and departure, listing the chapters that went from at least one plume to none. A chapter keeping another plume is not listed.
3. The departing person is not named. They receive nothing.
4. A chapter later reaching its date still without plume also gives N5.

#### 1.4.7 One person, several hats

1. Nobody is notified of their own action. N2 and N5 come from the state of the planning, not from an action: a gestionnaire who makes themself plume of an open chapter gets N2 (and no N1).
2. Créateur who is also a plume: receives the plume types as a plume and N5/N6 as créateur, including for their own chapter (the date passing is not their action).
3. Créateur or plume who authors the base story: keeps Story's notifications; N3 and N4 are suppressed, N1, N2, N5 and N6 are not (Story says nothing of these).
4. Créateur unavailable (none recorded, deactivated, deleted, or no longer moderator, admin or tech-admin) when N5 or N6 is due: **nobody** is told, and it is not sent later. The planning still shows « En retard » and « sans plume ».
5. Deactivated or deleted accounts are never recipients. Nor is a plume who can no longer open the activity page: they must hold `user-confirmed` and one of the activity's roles.

#### 1.4.8 Mise en service

Nothing is sent for what happened before the release:

1. no N4 for a chapter already published, even if its recording runs late;
2. no N2 for a chapter already open for its plumes (they are considered told);
3. no N5 for a publication date up to and including the release;
4. N1, N3 and N6 only react to new actions.

An activity already running gets every notification for what happens afterwards (for example N2 when its next turn opens, or when an activity in preview becomes active).

### 1.5 Lifecycle

- **Draft activity:** nothing sent. N1 changes made then are lost; N2 and N5 are sent later if their condition still holds once out of draft.
- **Preview:** N1 is sent. N2, N3 and N5 cannot occur.
- **Ended:** planning and writing are closed (no N1, N2, N3, N6). N4 is still sent on a manual publication; N5 only within the 24 h.
- **Archived:** as ended. The activity page is a 404 for everyone, so N4 links the chapter only. Older notifications keep a link that leads nowhere.
- **Activity deleted:** nothing is sent. Old notifications remain, their links to the activity lead nowhere.
- **Chapter removed from planning:** N1 to its plumes; the next chapter may open (N2).
- **Chapter unpublished or deleted in Story after publication:** nothing from the activity.
- **User deactivated or deleted:** released from unpublished chapters (N6 may follow); receives nothing; N3 they caused are removed with a deleted account (existing Notification behaviour). Reactivation replays nothing.
- **Old texts:** a notification keeps the number and activity name it was created with, even after renumbering or renaming.
- **Failure:** a notification that cannot be sent never blocks or undoes a save, a publication or a withdrawal. N2 and N5 are tried again at the next check; N1, N3, N4 and N6 are reported and lost (a failed N3 does not start the silence window).

### 1.6 Cross-cutting concerns

| Concern | Decision |
|---------|----------|
| Roles | §1.3. Recipients are re-checked when sending (§1.4.7), so that no link is refused to them |
| Visibility / privacy | No text, note, availability or unpublished title; no name of a departing participant |
| Settings | Six types in the existing group « Calendrier », all can be turned off, on by default on the site; other channels (Discord) keep their own default and choice. N5 and N6 listed only for moderator, admin, tech-admin. Names: « Écriture collaborative : mes chapitres ont changé », « … : je peux écrire un chapitre », « … : une co-plume a enregistré notre texte », « … : mon chapitre est publié », « … : un chapitre n'a pas été publié à sa date », « … : un chapitre n'a plus de plume » |
| Notifications | §1.4; no reminder, no broadcast |
| Domain events | No new event required by the spec |
| Statistics | N/A — nothing to count |
| Moderation | N/A — no user content in notifications |
| Lifecycle / cascade | §1.5 |
| Media | N/A |
| Search | N/A |
| i18n | French only; singular and plural for N6 |
| Mobile | N/A — existing notification list |
| Accessibility | N/A — existing notification list; links carry readable text |

### 1.7 Out of scope

- Reminder before the writing deadline.
- Notifying plumes of comments, of a held chapter, or of co-plumes joining or leaving.
- Notifying other gestionnaires, or a fallback when the créateur is unavailable.
- Changing Story's or the reading list's notifications, including Story telling its authors of every plume save.
- Activity state changes (`calendar-notifications`), sign-up notifications.
- Discord publication by Hestia or a channel; contacting participants off the site.

### 1.8 Open questions

None blocking. Non-blocking: the assumptions of §4.

## 2. Architecture

> DESIGN. **How** it is built: **shape and contracts, not a change list** —
> signatures, data shapes, enforcement points, deptrac edges. The file-by-file
> edits belong to §3 only, so the two cannot drift.

### 2.1 Domain placement

- **Calendar**, inside the plugin `Private/Activities/CollaborativeStory/`: everything. It owns its notifications under the existing group `calendar`, as Quote Contest does.
- **Story**: one additive field, `ChapterDraftDto::$isBlank`, filled by the private `ChapterDraftService::isBlank()` that publication already uses. Same text, same test, no copy.
- **Notification**, **Auth**, **Shared (profiles)**: existing public APIs, unchanged.

### 2.2 Data model

Four nullable `dateTime` columns on existing tables; no new table, no index (always reached by activity or chapter).

| Table (`calendar_collaborative_story_…`) | Column | Meaning | Phase |
|---|---|---|---|
| `settings` | `notifications_after` | Mise en service. Set to now by the migration on every existing row; null on later rows (all notified). Bounds N4 and N5 | 2 |
| `chapter_writers` | `text_notified_at` | This plume's last N3 on this chapter | 2 |
| `chapter_writers` | `opening_notified_at` | This plume was told that writing is open (N2) | 3 |
| `chapters` | `held_notified_for` | The `publishes_at` for which N5 was handled | 3 |

- A plume taken off loses the row, and both stamps with it (A15). A save that takes off and puts back the same plume keeps the row.
- `held_notified_for` holds the date, not the moment of sending: a new date differs from it, so N5 is due again without any reset.
- **None is fillable, and all four are tested in SQL only**, like `automatic_after`: a model loaded before the migration would read null, « not told yet ».
- **Backfill of `opening_notified_at`** (phase 3 migration): now, for the plumes of the chapter open at that moment. That is, for each `collaborative-story` activity that is active (same date rules as `Activity::state`) with a `base_story_id`: its chapter of lowest `position` with `published_at` null, if its `writing_ends_at` is in the future. A chapter whose deadline has passed is not open, so it is left alone.
- `notifications_after` is never earlier than `automatic_after` on the same row, so testing it alone also covers §1.4.5.7.

### 2.3 PHP architecture

No route, controller, event, permission or schedule is added.

#### 2.3.1 Two ways of sending

| | Follows an action: N1, N3, N4, N6 | Follows a state: N2, N5 |
|---|---|---|
| Sent by | A callback registered with `DB::afterCommit()` | `calendar:collaborative-story-publish`, every 5 minutes, after `publishDue()` |
| Change rolled back | Callback dropped: nothing sent | Never sees it |
| Once only | N1, N6: one call per committed save or departure. N4: the change of `published_at` from null, under the lock. N3: stamp claimed under the lock | Stamp claimed under the lock |
| Send fails | Reported, lost (N3: its stamp is rolled back) | Reported, stamp rolled back, tried again at the next run |

N2 has six causes (§1.4.2.1); reading the state in one place covers them all, and hooks would only gain 5 minutes.

Every stamp is claimed **in the same transaction as the send**, whose first statement is `ActivityLock::lock()`. Order: activity row, then chapter row, then plume rows. No send ever runs inside the transaction of a save, a publication or a withdrawal.

#### 2.3.2 `CollaborativeStoryNotifier` (new service)

The plugin's only caller of `NotificationPublicApi`. It depends on `NotificationPublicApi`, `ProfilePublicApi`, `AuthPublicApi`, `StoryPublicApi` and `ActivityLock`, and on no other service of the plugin (they depend on it).

```php
/** Runs $send once the current transaction commits (now when there is none); reports what it throws. */
public function afterCommit(Closure $send): void;

/** Of $userIds, those with a public profile, `user-confirmed` and one of the activity's roles. @return list<int> */
public function plumes(Activity $activity, array $userIds): array;
/** created_by_user_id, if it has a public profile and is moderator, admin or tech-admin. */
public function creator(Activity $activity): ?int;
/** No-op on an empty list; createNotification() in a transaction. */
public function send(array $userIds, NotificationContent $content, ?int $sourceUserId = null): void;

/** N1. @param array<int, list<array{kind: string, number: int}>> $changes by user id */
public function planningChanged(Activity $activity, array $changes, ?int $actorId): void;
/** N6. @param list<int> $numbers */
public function withoutWriter(Activity $activity, array $numbers, int $departedId): void;
/** N3. Own transaction. */
public function textSaved(int $activityId, int $plannedChapterId, int $userId): void;
/** N4. */
public function chapterPublished(int $plannedChapterId): void;
```

The last four may throw; callers always go through `afterCommit()`, the only `try`/`report()` for them.

#### 2.3.3 `CollaborativeStoryAlerts` (new service, called by the command only)

```php
/** N2 for the chapter in turn. True when something was sent. Throws: the command reports. */
public function notifyOpening(int $activityId): bool;
/** N5 for the first never-published chapter. Same contract. */
public function notifyHeld(int $activityId): bool;
```

- `notifyOpening()` asks `CollaborativeStoryWritingService::refusalFor()`, the rule of the save itself, so « open » cannot drift from what the plume can do.
- `notifyHeld()` uses the publication window (`CollaborativeStoryAutoPublisher::isOpen()`, made public).
- **Without text:** no `chapter_id` → yes. Otherwise story unavailable, or account not an author → not said (another cause holds it). Otherwise `getChapterDraft()` null (draft deleted) or `isBlank` → yes.
- Créateur unavailable: the date is stamped all the same, nothing is sent (§1.4.7.4).

#### 2.3.4 Payloads

Six `NotificationContent` classes in the plugin's `Notifications/`, type keys `calendar.collaborative_story.<suffix>`. `display()` reads nothing and **escapes every stored value with `e()`** (pseudonym and title are typed by members, and the list prints the HTML raw).

| | Class | Suffix | Fields | Source user | Roles |
|---|---|---|---|---|---|
| N1 | `PlanningChangedNotification` | `planning_changed` | `activity_name`, `activity_slug`, `changes` (`kind`: `added`, `removed`, `dates`, `withdrawn`; `number`) | none | all |
| N2 | `WritingOpenNotification` | `writing_open` | `activity_name`, `activity_slug`, `number` | none | all |
| N3 | `TextSavedNotification` | `text_saved` | `activity_name`, `activity_slug`, `number`, `writer_name` | the plume who saved | all |
| N4 | `PlannedChapterPublishedNotification` | `chapter_published` | `activity_name`, `activity_slug` (empty: no link), `number`, `chapter_title`, `story_slug`, `chapter_slug` (all three empty: cannot read) | none | all |
| N5 | `ChapterHeldNotification` | `chapter_held` | `activity_name`, `activity_id`, `number`, `reason` (`text`, `writer`, `both`) | none | moderator, admin, tech-admin |
| N6 | `WithoutWriterNotification` | `without_writer` | `activity_name`, `activity_id`, `numbers` | none | moderator, admin, tech-admin |

N1 separates its lines with `<br>`, which the Discord conversion keeps as line breaks.

### 2.4 Frontend

Nothing new: the existing notification list and preferences page.

### 2.5 Deptrac

No new edge: `CalendarPrivate` may already use `NotificationPublic`, `AuthPublic`, `StoryPublic` and `Shared`.

### 2.6 Testing strategy

- Feature tests through the real path: planning save, writing route, chapter form, user events, Artisan command. Assert with the Notification test helpers.
- One failure test per action: with our sends failing, the save, publication or withdrawal is committed and the error reported.
- SQLite ignores row locks: tests prove that the activity lock is the first query and that a second run sends nothing, not real parallelism.
- VERIFY: links opened by their recipient, line breaks of N1, preferences per role.

### 2.7 Tradeoffs locked

None was blocking.

| # | Question | Options considered | Chosen | Why / what would flip it |
|---|----------|--------------------|--------|--------------------------|
| 1 | Where « already sent » lives | Columns; a table of sent notifications | Columns | Each fact belongs to one existing row and goes with it. A table if many more types came |
| 2 | How writing open is detected | Hooks on six causes; the 5-minute command | Command | One place, retried by nature. Hooks if 5 minutes is felt as late |
| 3 | A failed action notification | Queue or outbox with retry; report and lose | Report and lose | All sends are local inserts, so failures are rare; the planning still shows the facts |
| 4 | Where « sans texte » is decided | Copy the test in Calendar; `hasText`; a field on Story's DTO | Field on the DTO | A copy or `hasText` could disagree with publication |
| 5 | No burst at the release | One date for everything; backfilled stamps; both | Date for N4 and N5, stamps for N2 | N4 and N5 have a date to compare; the opening of a turn is recorded nowhere |

### 2.8 Risks acknowledged

- A crash between the commit and the after-commit callback loses an N1, N3 or N6. N4 survives a missed recording: `settle()` records later, and sends then.
- If a publication is still unrecorded when the phase 3 migration runs, the backfill marks that chapter instead of the next one, whose plumes then get one N2 for a chapter already open.
- A persistent failure of N2 or N5 is reported every 5 minutes, without blocking publication or other activities.
- Not run on MySQL under real concurrency, like the rest of the plugin.

## 3. Plan

> PLAN. BUILD reads **one phase at a time** plus §0 and the architecture
> sections that phase names — so each phase must stand alone: name the §2
> sections it needs, and state what earlier phases left behind.

### 3.1 Phase index

| # | Phase | Size | Depends on | Status |
|---|-------|------|------------|--------|
| 1 | Notifier, planning changes and chapters left without plume (N1, N6) | M | — | DONE |
| 2 | Co-plume save and chapter published (N3, N4) | M | 1 | DONE |
| 3 | Writing open and held chapter, sent by the command (N2, N5) — **risky** | M | 1, 2 | TODO |

S ≈ half a day, M ≈ 1–2 days, anything larger is split. Status: `TODO` ·
`WIP` · `DONE`; BUILD updates it (it is what lets `WIP:BUILD (3/7)` resume).
Checkpoint rows (`2v` — see `plan-phases`) are run by `visual-verifier` and
change no code: `| 2v | Checkpoint — <existing consumers> | S | 2 | TODO |`.

Working agreement: one phase = one commit; failing test first; no phase N+1
before N's acceptance holds; re-ordering is surfaced, not taken silently.

In all phases, `CS/` is `app/Domains/Calendar/Private/Activities/CollaborativeStory/` and `CSTests/` is `app/Domains/Calendar/Tests/Feature/CollaborativeStory/`. Shared test helpers go in `CSTests/helpers.php`. Follow `.agents/skills/add-notification/SKILL.md`; the nearest example is `app/Domains/Calendar/Private/Activities/QuoteContest/` (`Notifications/`, `registerNotifications()`).

### Phase 1 — Notifier, planning changes and chapters left without plume (N1, N6)

**Goal.** A planning save tells each affected plume what changed, and a departure tells the créateur which chapters have no plume left. **Reads.** §1.4.0, §1.4.1, §1.4.6, §1.4.7, §1.6 (names); §2.3.1, §2.3.2, §2.3.4.

**Deliverables.**
- `CS/Services/CollaborativeStoryNotifier.php`: `afterCommit()`, `plumes()`, `creator()`, `send()`, `planningChanged()`, `withoutWriter()` as in §2.3.2. `planningChanged()` returns at once when the activity is in draft; drops `$actorId`; keeps `plumes()`; one `send()` per person. `withoutWriter()` returns unless the activity is in preview or active, `$numbers` is not empty and `creator()` is neither null nor `$departedId`.
- `CS/Notifications/PlanningChangedNotification.php` and `WithoutWriterNotification.php` (§2.3.4). N1 and later plume types link `calendar.activities.show` (slug); N6 links `calendar.admin.activities.edit` (id).
- `CS/Services/CollaborativeStoryPlanningService.php`:
  - `save(int $activityId, array $rows, array $removedIds, ?int $actorId = null)`. Inside the transaction, after `apply()`, compute the changes by user in a private method from `$items`, `$existing` and `$removeIds`, then `$this->notifier->afterCommit(...)` with `planningChanged()`.
  - Rules: skip frozen items. New number = rank in `$items`. Added → `added`; taken off → `removed`; stayed and `ends` or `publishes` differs to the minute from the stored value → `dates`; chapter in `$removeIds` → `withdrawn` for each of its plumes, with its old number (`$state->number`). Lines by new number, `withdrawn` last.
  - `releaseWriter()` returns `list<int>`: the numbers of the unpublished chapters whose only plume was that user.
- `CS/Http/Controllers/CollaborativeStoryPlanningController.php`: passes `(int) Auth::id()`.
- `CS/Services/CollaborativeStoryParticipantService.php`: `leave()` and `removeUser()` register, inside their transaction and per activity, `withoutWriter()` through `afterCommit()` with what `releaseWriter()` returned.
- `CS/CollaborativeStoryServiceProvider.php`: `registerNotifications()` registers the two types in the group `calendar` (already registered by `QuoteContestServiceProvider`, booted just before; say so in a comment). N6 with `visibleToRoles: [MODERATOR, ADMIN, TECH_ADMIN]`.
- `CS/Resources/lang/fr/collaborative-story.php`: group `notification` with `name` and texts of §1.4.0, §1.4.1 and §1.6; `trans_choice` for N6, numbers joined as « 2, 3 et 5 ».
- `CSTests/helpers.php`: `savePlanning()` takes an optional actor id; `failCollaborativeStoryNotifications()` binds a partial mock of `NotificationPublicApi` (built like `failChapterCredits()`) whose `createNotification()` throws for `calendar.collaborative_story.*` contents and passes through for the others, which Story needs.
- Docs: `docs/notification-types.md`; `CS/README.md` (new section « Notifications », « Not built » and « Not done » lines); `app/Domains/Calendar/AGENTS.md` (sends only through the notifier, after commit, never inside a business transaction).

**Tests.** `CSTests/PlanningChangedNotificationTest.php`:
- `tells a plume they were added, taken off, re-dated or that their chapter was removed`
- `sends one notification per person listing all their changes in chapter order`
- `gives a new plume no dates line, and nothing for a renumbering or an unchanged save`
- `numbers a removed chapter as before the save and the others as after`
- `does not notify the gestionnaire who saves, nor in draft`
- `sends in preview`
- `leaves out a plume who is deactivated, no longer confirmed or outside the activity roles, and still tells the others`
- `sends nothing when the save is refused or rolled back`
- `saves the planning when the notification fails` (error reported)
- `escapes the activity name` and `stores no availability`

`CSTests/WithoutWriterNotificationTest.php`:
- `tells the creator when the only plume withdraws, is deactivated or is deleted` (dataset, real route and events)
- `lists several chapters in one notification per activity, singular and plural`
- `says nothing for a chapter that keeps a plume or is published`
- `says nothing when a gestionnaire's save empties a chapter`
- `tells nobody when the creator leaves, is deactivated, has no staff role or is not recorded`
- `says nothing in draft, ended or archived`
- `does not name the person who left`
- `releases the plume when the notification fails`
- `is offered in the preferences to staff only`

**Acceptance.**
- ✅ One planning save changing three chapters of the same plume gives them exactly one notification, with three lines.
- ✅ With our sends failing, planning save, withdrawal, deactivation and deletion all complete, and the error is reported.
- ✅ A save rolled back by an outer transaction sends nothing.
- ✅ N6 reaches only `created_by_user_id`, whose link answers 200 for them.
- ✅ Existing tests in `CSTests/` pass unchanged, apart from the `savePlanning()` helper.
- ✅ `pnpm run gate` green.

### Phase 2 — Co-plume save and chapter published (N3, N4)

**Goal.** Co-plumes learn that their shared text changed, at most every 3 hours per person, and plumes learn that their chapter is published, once. **Reads.** §1.4.0, §1.4.3, §1.4.4, §1.4.7, §1.4.8; §2.2, §2.3.1, §2.3.2, §2.3.4.

Phase 1 left `CollaborativeStoryNotifier` (`afterCommit()`, `plumes()`, `send()`, …), `registerNotifications()` in the provider, the `notification` lang group and the test helper `failCollaborativeStoryNotifications()`.

**Deliverables.**
- `CS/Database/Migrations/2026_12_30_100000_add_notification_moments_to_calendar_collaborative_story_tables.php`: `settings.notifications_after` and `chapter_writers.text_notified_at` (§2.2); then `DB::table(...settings)->update(['notifications_after' => now()])`, `updated_at` untouched, as `2026_12_29_100000` does; `down()` drops both. Neither column is made fillable.
- `CS/Notifications/TextSavedNotification.php`, `PlannedChapterPublishedNotification.php`, with their registration and lang entries (N4: two texts, §1.4.0).
- `CS/Services/CollaborativeStoryNotifier.php`:
  - `textSaved()`, in one transaction: `ActivityLock` first; other plumes of the chapter, less `StoryPublicApi::getAuthorIds(base_story_id)`, through `plumes()`; none → return without stamping. Then claim by an `UPDATE` on the saver's row where `text_notified_at` is null or at most now − 3 h; no row changed → return. Then `send()` with the saver as source.
  - `chapterPublished()`: return if the activity is in draft; if no settings row matches `notifications_after IS NULL OR notifications_after < published_at` **in SQL**; or if the Story chapter is gone or its status is not `published`. Plumes of the chapter less the story's authors, through `plumes()`. Split them with `filterUsersWithAccessToStory()`: readers get title and slugs, the others get the three fields empty. `activity_slug` is empty when the activity is archived. Number: count of the activity's planned chapters up to this `position`.
- `CS/Services/CollaborativeStoryWritingService.php`: in `save()`, inside the transaction, when the text changed (`$chapterId === null || $draft->fingerprint !== $baseFingerprint`; `$chapterId` being the local value, null for a chapter written again), register `textSaved()` through `afterCommit()`.
- `CS/Services/CollaborativeStoryPublicationService.php`: the first transaction of `record()` returns whether it set `published_at`; if so, call `chapterPublished()` through `afterCommit()` **before** the mention's transaction, so that a failing mention cannot lose it.
- `CSTests/helpers.php`: `releaseCollaborativeStoryNotifications()` runs the migration's `down()` then `up()`, like `releaseAutomaticPublication()`.
- Docs: `docs/notification-types.md`; `CS/README.md` (« Notifications », « Tables »); `app/Domains/Calendar/AGENTS.md` (`notifications_after`: migration only, SQL only).

**Tests.** `CSTests/TextSavedNotificationTest.php`:
- `tells the other plumes on the first save, not the one who saves`
- `stays silent for 3 hours from the last notification, then notifies again` (silent saves do not extend the window)
- `gives each plume their own window, and each chapter its own`
- `sends nothing for a refused, stale, invalid or unchanged save`
- `notifies when a deleted draft is written again with the same text`
- `leaves out co-plumes who are authors of the story, and does not start the window when nobody is left`
- `saves the text when the notification fails, and notifies at the next changed save`
- `takes the activity lock first in its own transaction`
- `escapes the pseudonym and stores no title, text or note`

`CSTests/ChapterPublishedNotificationTest.php`:
- `tells the plumes when the command publishes, when the account publishes by hand and when Story's schedule publishes` (dataset)
- `sends once when recorded twice, settled, or withdrawn then republished`
- `leaves out the authors of the story and a deactivated plume, and still tells the others`
- `gives no title and no chapter link to a plume who cannot read the story`
- `links no archived activity, and sends nothing in draft`
- `sends when the mention fails`
- `publishes and records when the notification fails`
- `sends nothing when the publication is rolled back`
- `sends when a missed recording is settled, for a publication after the release`
- `sends nothing for a publication before the release settled later`
- `sends nothing for a missed recording of a chapter withdrawn since`
- `notifies in activities created after the release` (`notifications_after` null)

**Acceptance.**
- ✅ Two co-plumes saving in turn within 3 hours: each is told once of the other.
- ✅ A chapter published before the migration and recorded after it notifies nobody; one published after it notifies its plumes exactly once, however many times `record()` and `settle()` run.
- ✅ With our sends failing, the text is saved, the chapter is published, recorded and credited.
- ✅ No N4 payload holds a title for a plume who cannot read the story.
- ✅ Migration runs up, down and up again; `updated_at` of the settings rows is unchanged.
- ✅ `pnpm run gate` green.

### Phase 3 — Writing open and held chapter, sent by the command (N2, N5)

**Goal.** Every 5 minutes, plumes whose turn has opened are told once, and the créateur is told once per date that a chapter is held. **Reads.** §1.2, §1.4.0, §1.4.2, §1.4.5, §1.4.7, §1.4.8; §2.2, §2.3.1, §2.3.3, §2.3.4, §2.8.

Earlier phases left `CollaborativeStoryNotifier` (`plumes()`, `creator()`, `send()`), `registerNotifications()`, the lang group, `settings.notifications_after` (mise en service, null on activities created later) and the test helpers `failCollaborativeStoryNotifications()` and `releaseCollaborativeStoryNotifications()`.

**Deliverables.**
- `app/Domains/Story/Public/Contracts/ChapterDraftDto.php`: `public readonly bool $isBlank`, documented as the test publication uses. `app/Domains/Story/Private/Services/ChapterDraftService.php`: `toDto()` fills it with `$this->isBlank((string) $chapter->content)`. `app/Domains/Story/AGENTS.md`: the field in the `getChapterDraft` row.
- `CS/Database/Migrations/2026_12_30_100100_add_notified_marks_to_calendar_collaborative_story_tables.php`: `chapter_writers.opening_notified_at`, `chapters.held_notified_for`, and the backfill of §2.2, with the query builder only (no model, no Story table), `updated_at` untouched; `down()` drops both. Neither is fillable.
- `CS/Services/CollaborativeStoryAutoPublisher.php`: `isOpen()` becomes public; nothing else changes.
- `CS/Services/CollaborativeStoryAlerts.php` (§2.3.3). Each method is one `DB::transaction()` whose first statement is `ActivityLock::lock()`; no activity → false.
  - `notifyOpening()`: `firstUnpublished()`; its plumes with `opening_notified_at IS NULL` (SQL); none → false. `refusalFor()` for one of them must be null (the answer is the same for all). Keep `plumes()`; none → false. Stamp **those rows only**, then `send()` one notification to them all.
  - `notifyHeld()`: `isOpen()`; `firstUnpublished()` with `publishes_at` reached; without plume or without text (§2.3.3; never `hasText`). A settings row must match `notifications_after IS NULL OR notifications_after < publishes_at` in SQL. Claim by an `UPDATE` setting `held_notified_for` to `publishes_at` where it is null or different; no row changed → false. Then `creator()`: null → return false **with the stamp kept**; else `send()`.
- `CS/Console/PublishCollaborativeChaptersCommand.php`: per activity, after `publishDue()`, call `notifyHeld()` then `notifyOpening()`, each in its own `try`/`report()` counted in the failures. The output line keeps its wording. `openActivityIds()` already covers both.
- `CS/Notifications/WritingOpenNotification.php`, `ChapterHeldNotification.php`, with registration (N5 `visibleToRoles` staff, linking `calendar.admin.activities.edit`) and lang entries (one per reason).
- `app/Domains/Calendar/Database/Seeders/E2eCollaborativeStorySeeder.php`: the plume of chapter 1 of `TURN_SLUG`, already open, is seeded as told (`opening_notified_at`).
- `CSTests/helpers.php`: `releaseCollaborativeStoryNotifications()` also runs this migration's `down()` and `up()`.
- Docs: `docs/notification-types.md`; `CS/README.md` (« Notifications », « Held chapter », « Tables », « Not done »); `app/Domains/Calendar/AGENTS.md` and `README.md` (the command also notifies; the stamps are SQL only).

**Tests.** `app/Domains/Story/Tests/Feature/StoryPublicApiChapterDraftTest.php`: `says a draft is blank exactly when publication refuses it for its text` (dataset: text, empty, `&nbsp;`, raw non-breaking space, image alone, image with a caption; compares `isBlank` with `publishChapterDraft()`).

`CSTests/WritingOpenNotificationTest.php` (through the command):
- `tells the plumes of the next chapter in the run that publishes the previous one`
- `tells them when the activity starts, the previous chapter is removed, the deadline is extended or the story is attached` (dataset)
- `tells a plume added to an open chapter, and not their co-plume again`
- `tells each plume once over many runs and after a deadline change`
- `tells again a plume taken off then put back by a later save`
- `sends nothing in preview, after the deadline or without a usable story`
- `leaves unmarked a plume who cannot open the page, and tells the others`
- `tries again at the next run after a failure, and publishes meanwhile`

`CSTests/ChapterHeldNotificationTest.php` (through the command):
- `tells the creator that text, plume or both are missing` (dataset, exact texts)
- `counts an image alone and a deleted draft as no text`
- `sends once over many runs, even when the reason changes`
- `sends again when the chapter is re-dated and held again`
- `examines only the first unpublished chapter`
- `sends nothing for an unavailable story, an account no longer author or an own publish_at`
- `sends within 24 hours of the end, nothing later, in draft or before the start`
- `is not sent later when the creator was unavailable at the time`
- `tries again at the next run after a failure`

`CSTests/NotificationsReleaseTest.php`:
- `sends nothing on the first runs after the release for chapters already open, held or published`
- `tells the plumes when the next turn opens, or when an activity in preview starts, after the release`
- `tells the plumes when a deadline already past at the release is extended`
- `sends nothing for a date equal to the release, and one for a new date`
- `sends nothing while the columns do not exist, and still publishes`

Also: `E2eSeederTest.php` `sends no notification on the first run`; `PublishCollaborativeChaptersCommandTest.php` `a failing notification stops neither the publication nor the other activities`; one test that the activity lock is the first query of both methods.

**Acceptance.**
- ✅ With one open, one held and one published-but-unrecorded chapter (the last of its planning, see §2.8) in three running activities at the release, two runs of the command send none of the six notifications.
- ✅ Ten runs send one N2 per plume and one N5 per date.
- ✅ When a send throws, its stamp is still null after the run, publication is done, and the next run sends once.
- ✅ For every text of the dataset, N5 says « pas de texte » exactly when `publishChapterDraft()` refuses it.
- ✅ A fresh database and the e2e seed: the first run sends nothing.
- ✅ The existing publication tests pass unchanged.
- ✅ `pnpm run gate` green.

### 3.2 Visual QA checklist

Written now, while the flows are fresh. VERIFY fills it in its reply, not here. Use the e2e seed; run `calendar:collaborative-story-publish` by hand where a row needs it.

| Surface | Check | OK? |
|---------|-------|-----|
| Plume, notifications page | N1 with several lines: one line per chapter, link opens the activity page | |
| Plume, notifications page | N2 after an assignment to the open chapter and one run of the command; link opens the page with the writing form | |
| Co-plume, notifications page | N3 after the other's save; none after a second save | |
| Plume, notifications page | N4 after a publication: chapter link and activity link both open | |
| Plume, private story | N4 without title, activity link only | |
| Créateur, notifications page | N5 (each reason) and N6 (one, then several chapters): link opens the edit page | |
| Another gestionnaire | Neither N5 nor N6 | |
| Plume, preferences | Four new lines in « Calendrier », all on, no staff line | |
| Moderator, admin, preferences | Six new lines; switching one off stops it | |
| Empty state | A member who is plume of nothing has no notification from the activity | |
| Mobile, notifications page | N1 with several lines and N5 wrap without overflow | |

### 3.3 Open items

None blocks a phase. To watch, phase 3: on MySQL, `UPDATE` returns the number of rows **changed**; both claims change a value whenever they match, so 1 means claimed.

## 4. Decisions

Append-only. Every question the user arbitrated, as given. BUILD reads this
before asking anything already settled. Never edit a row — add one that
supersedes it.

| # | Date | Step | Question | Decision | Supersedes |
|---|------|------|----------|----------|------------|
| D1 | 2026-12-27 | REFINE | Which gestionnaires get « chapitre retenu » and « sans plume »? | Only the gestionnaire who created the activity (`created_by_user_id`) | — |
| D2 | 2026-12-27 | REFINE | Co-plumes save often: how often are the others told? | Once per writing session: the first save notifies; further saves by the same person on that chapter stay silent for a few hours | — |
| D3 | 2026-12-27 | REFINE | A reminder before the writing deadline? | No reminder | — |

### Assumptions made without asking

Each is a decision the user may want to reverse — WRAP surfaces them.

| # | Assumption | Made at | Reversible? |
|---|------------|---------|-------------|
| A1 | The « few hours » of D2 is 3 h, counted from that person's last N3 (not extended by silent saves) | REFINE | Yes |
| A2 | No dates or times in notification texts; the planning shows them in the reader's local time | REFINE | Yes |
| A3 | Créateur unavailable or no longer gestionnaire: nobody is told, no fallback, no later send | REFINE | Yes |
| A4 | One N1 per person per planning save, listing every change | REFINE | Yes |
| A5 | N2 also covers the first chapter at activity start and every other way writing opens, only when the plume can actually save; once per plume and chapter | REFINE | Yes |
| A6 | N3 and N4 are not sent to authors of the base story, who already get Story's notifications | REFINE | Yes |
| A7 | N5 once per chapter and publication date; only for missing text or plume, not for other causes of holding | REFINE | Yes |
| A8 | N6 only on withdrawal, deactivation or deletion, not when a gestionnaire's save empties a chapter | REFINE | Yes |
| A9 | An assignment that opens writing sends both N1 and N2, so each switch means what it says | REFINE | Yes |
| A10 | Six switchable types in the « Calendrier » group, none forced; N5 and N6 shown to staff roles only | REFINE | Yes |
| A11 | N1 changes made while the activity is in draft are not sent later | REFINE | Yes |
| A12 | A save that changes neither title, text nor note sends no N3 | REFINE | Yes |
| A13 | Plumes keep the reading-list notification besides N4 | REFINE | Yes |
| A14 | An image alone is not text: §1.4.5 said the opposite, corrected from the shipped code (`ChapterDraftService::isBlank()` and its test « block document with one image ») | DESIGN | Only by changing publication too |
| A15 | N2 is once per assignment, not per chapter for ever: a plume taken off then put back is told again (narrows A5) | DESIGN | Yes |
| A16 | N2 and N5 are sent by the 5-minute command only, never at once from a save or a publication by hand | DESIGN | Yes |
| A17 | A failed N1, N3, N4 or N6 is reported and lost; N2 and N5 are retried every 5 minutes | DESIGN | Yes |
| A18 | A plume without `user-confirmed` or without any of the activity's roles gets nothing: the links would be refused | DESIGN | Yes |
| A19 | N4 gives no title to a plume who cannot read the story, no activity link once archived, and is not sent in draft or if the chapter is already withdrawn | DESIGN | Yes |
| A20 | A gestionnaire who makes themself plume of an open chapter gets N2 | DESIGN | Yes |
| A21 | N2 and N5 preference labels follow those shipped in phases 1–2 (« Je peux écrire un chapitre d'une écriture collaborative dont je suis plume », « Un chapitre d'une écriture collaborative que j'ai créée n'a pas été publié à sa date ») rather than §1.6's « Écriture collaborative : … » form, so the six read alike | BUILD 3 | Yes, lang file only |
| A22 | N5 does not say the text is missing while the base story is unavailable or its account is no longer an author (publication is held for another cause, outside A7) | BUILD 3 | Yes |

## 5. Build & verify log

One line per phase or checkpoint as it lands (commit sha, gate result,
anything that contradicted the plan), then VERIFY's result block. Checkpoint
results go here too, under their id.

- Phase 1 (N1, N6): `PlanningChangedNotification`, `WithoutWriterNotification`, `CollaborativeStoryNotifier`; planning save, `leave()` and `removeUser()` send after commit. Gate green.
- Phase 2 (N3, N4): `TextSavedNotification`, `PlannedChapterPublishedNotification`, `notifications_after` and `text_notified_at` migration; `textSaved()` and `chapterPublished()` registered through `afterCommit()` from the writing save and `record()`. Gate green.
- Phase 3 (N2, N5): `WritingOpenNotification`, `ChapterHeldNotification`, `CollaborativeStoryAlerts` (`notifyOpening()`, `notifyHeld()`) run by `calendar:collaborative-story-publish` after `publishDue()`, each in its own try/report; migration adds `opening_notified_at` (backfilled for the chapter open at release) and `held_notified_for`; `ChapterDraftDto::$isBlank` from Story's `isBlank`; e2e seeder marks TURN's open plume as told. Gate green. Contradiction: on SQLite a missing `opening_notified_at` is not an error (see handoff).
