# Collaborative stories activity — context

> The task's single working file. Every agent reads **§0 Handoff first**, then
> only the sections it needs, and writes its own section plus one Handoff entry
> before it finishes. WRAP compacts the whole thing into `README.md` and the
> folder is archived (see `.agents/loop/README.md`).
>
> A section still reading `_Not written yet._` has not been done — that is how
> `/continue-task` knows where the task stands.

**Complexity:** 4/5 (this first slice, 4 phases; the whole request was 5/5 before the split at DESIGN) · **Mode:** interactive

## 0. Handoff

### FIX try-out → WRAP (2026-12-27)

- D3: « Le Jardin » is now the Config parameter `calendar.collaborative_story_garden_user_id` (INT user id, 0 = not defined, `ALL_ADMINS`). `garden_user_id`, the profile picker, `clear_garden` and `target_users` are gone; new deptrac edge `CalendarPrivate → ConfigPublic`.
- The panel posts `story_source` (`garden` | `own`); a changed story must match it. An unchanged story is kept without re-check, so the former rule 3 (designation change refused while the story depends on it) no longer exists.
- A configured but deactivated account shows a separate « désactivé ou n'existe plus » message.

### BUILD phase 4 → WRAP (2026-12-27)

- Phase 4 changed `CollaborativeStoryParticipantService`: it now takes `ProfilePublicApi`.
- The page hands the view the story only when `canRead()` is true, so a private title never reaches Blade.
- Participants whose account has no public profile (deactivated) are left out of the admin list.
- The seeder attaches `histoire-e2e-1` (author) and designates `author` as « Le Jardin »; no Playwright spec was written (VERIFY checklist §3.2 remains manual).

### BUILD phase 3 → phase 4 (2026-12-27)

- Routes use the activity **id** (`{activity}`), as Secret Gift. A non-confirmed user is stopped by `role:user-confirmed` (redirect) before the controller; the 404 (type, `role_restrictions`) and 403 (window) checks are in the controller, in that order.
- The page component loads only the viewer's own participant row; `participantsForManagers()` (admin list, phase 4) is not written yet.
- Availability is trimmed, stored raw and printed escaped with `whitespace-pre-line`.
- Test helpers `joinCollaborativeStory()` and `collaborativeStoryParticipantRow()` are in the folder's `helpers.php`.

### BUILD phase 2 → next (2026-12-27)

- When both the removal checkbox and a picked account are posted, removal wins (rule 1 order).
- An attached story outside both lists (deleted, or the designation was removed since) is a top-level `<option>` labelled by title or « Histoire supprimée », so a resubmit keeps it unchanged.
- `collaborativeStoryFormPayload()` moved from `AdminConfigTest` into `Tests/Feature/CollaborativeStory/helpers.php`, next to the new `updateCollaborativeStory()`.

### BUILD phase 1 → phase 2 (2026-12-27)

- Deadline is bounded by `active_ends_at` (plan), not `active_starts_at` as in Secret Gift; sign-up is open in preview and active.
- Test locale is `zz` (no translations): tests asserting French text call `app()->setLocale('fr')` first.
- `saveSettings($activityId, $registrationEndsAt)` takes the deadline only; phase 2 must extend its signature (actor, config, designated ids) and `persistConfig()`.

### DESIGN+PLAN → BUILD (2026-12-26)

- **Split into 3 tasks.** This one: activity type, configuration, sign-up. Then `collaborative-stories-writing`, then `collaborative-stories-notifications`. Each has a self-contained `00-request.md`. Build nothing for them here: no chapter count, no assignment table, no Story change.
- Riskiest phase: 2. D1 and the admin-only designation are both enforced in `CollaborativeStoryConfigService::saveSettings()`, not in the panel or the validation rules.
- Likeliest to be reversed: A14 (admin-only designation: a moderator cannot use a « Le Jardin » story until an admin has designated the account on that activity).
- Verified in the code: `persistConfig()` runs inside the activity's transaction, so a `ValidationException` thrown there rolls everything back and returns to the form. `configRules()` is called per request, but has no hook for custom messages.
- `<x-profile::profile-and-role-picker>` always posts `target_users[]`, allows several choices, and preloads by `fetch`. Hence "nothing picked = keep the current account" plus an explicit removal checkbox: a failed preload must not clear the designation.
- Every type's config panel is rendered, hidden, in the create form: no HTML `required` attribute in ours, or the other types can no longer be submitted.

### REFINE → DESIGN+PLAN (2026-12-26)

- 2 blocking questions, both answered (§4 D1, D2). D2 is a line in the existing author note: add no per-chapter signature.
- Likeliest to be reversed: A2 (writers are not collaborators), A4 (incomplete chapter at the date), A12 (credit as frozen plain text).
- Already exists, reuse: chapter `publish_at` + `story:publish-scheduled-chapters` (every 5 min) and ReadList notifications on `ChapterPublished`.
- Traps: `ChapterService` chapter creation costs credits and requires a story author; the scheduled command publishes empty chapters; the 1000-character note limit lives in `ChapterRequest` (`maxstripped`), the column is `text`; the note is purified with `strict-with-links`.
- D1 is only as strong as the « Le Jardin » designation: a gestionnaire could designate any account. Restrict who can set it if that matters.
- Seams for a split: (a) type, configuration, sign-up; (b) assignment, writing form, publication with credit; (c) notifications. (a)+(b) is the smallest useful slice.

## 1. Functional spec

> Narrowed to the first slice at DESIGN. Assignment, writing, publication and
> credit are specified in
> [`collaborative-stories-writing`](../collaborative-stories-writing/00-request.md),
> notifications in
> [`collaborative-stories-notifications`](../collaborative-stories-notifications/00-request.md).

### 1.1 Overview

A new Calendar activity type, **« Écriture collaborative »**. A gestionnaire opens it, attaches the story to be written together, and members sign up with their availability. Gestionnaires read the list and organise the writing.

In this slice the chapters are still handled by hand, on the account that owns the story, with the site's existing scheduled publication. The slice replaces collecting sign-ups and availability outside the site. The next slice adds chapter assignment and writing.

### 1.2 Vocabulary

| Term | Meaning |
|------|---------|
| Gestionnaire | Moderator, admin or tech-admin, who configures and runs the activity |
| Histoire de base | The existing story the activity is about |
| Compte « Le Jardin » | Shared member account designated in the activity configuration, normally owning the base story |
| Participant | Confirmed member signed up to the activity |
| Disponibilités | What a participant writes about when they can write |

### 1.3 Roles & visibility

| Role | Can see | Can do |
|------|---------|--------|
| Guest | The story, per its normal visibility | Nothing in the activity |
| `user` (non-confirmed) | The activity page, if its role restrictions allow; the story, per its normal visibility | No sign-up; the page says it is for confirmed members |
| `user-confirmed` | The activity page and their own availability | Sign up, edit availability, withdraw while sign-up is open |
| Moderator | Also: participants and their availability, on the activity's admin page | Configure the activity; pick a story of their own or of the designated account |
| Admin, tech-admin | Same as moderator | Same, plus set, change or remove the « Le Jardin » designation |

Availability is read only by its author and by gestionnaires. Participants do not see each other.

### 1.4 Functional requirements

**Setup**
1. The story is created by the normal story form, ideally on the « Le Jardin » account. Title, genres, cover, visibility and so on stay managed there.
2. A gestionnaire creates an « Écriture collaborative » activity with the usual dates and role restrictions, plus a mandatory sign-up deadline. The deadline lies between the start of the preview and the end of the activity.
3. An admin or tech-admin may designate one active member account as « Le Jardin » on that activity, change it, or remove it. A moderator sees the designated account and cannot change it; a forged request is refused.
4. The histoire de base is optional, so that sign-up can open before the story exists. A gestionnaire picks it from two groups: their own stories, and the stories of the designated account. Any other story is refused.
5. A story the gestionnaire co-authors with other members is not "their own" and is not offered.
6. Another gestionnaire may save the activity without touching a story picked by a colleague. Changing or removing the designation is refused while the attached story depends on it: the story must be changed in the same save or before.
7. The panel warns if the attached story is private, since participants cannot read it, and says so if the story has been deleted.

**Activity page**
1. It shows the attached story, with a link, to those who may read it. Anyone else sees that the story will be announced later, which reveals nothing about a private one.
2. If the story has been deleted, the page says it is no longer available. Sign-up is unaffected.

**Sign-up**
1. Sign-up is open while the activity is in preview or active, until the deadline.
2. A confirmed member signs up and describes their availability in plain text (required, 1000 characters at most). They can edit it or withdraw, after a confirmation, while sign-up is open.
3. After the deadline a participant still sees their availability, read-only; others see that sign-up is closed.
4. Gestionnaires see the participants by pseudonym with their availability, on the activity's admin page. An empty list says so.

### 1.5 Lifecycle

- **Participant deactivated or deleted:** removed from sign-up, with their availability. Reactivation does not sign them up again.
- **« Le Jardin » account deactivated or deleted:** the panel says the designated account is no longer available; its stories are no longer offered.
- **Histoire de base deleted:** the activity remains (see "Activity page").
- **Activity deleted:** its configuration and sign-ups go with it; the story and its chapters remain.
- **Activity ended or archived:** no more sign-up or edits.

### 1.6 Cross-cutting concerns

| Concern | Decision |
|---------|----------|
| Roles | See §1.3; enforced on the server for every write |
| Visibility / privacy | Availability: its author and gestionnaires. Private story: neither title nor link to those who cannot read it |
| Settings | N/A — no user preference |
| Notifications | None in this slice |
| Domain events | Listens to user deactivated and deleted; emits none |
| Statistics | N/A — no new counter |
| Moderation | Availability is not reportable: only gestionnaires read it |
| Lifecycle / cascade | See §1.5 |
| Media | Only the activity's existing image |
| Search | Unchanged |
| i18n | French only |
| Mobile | Sign-up form usable on a small screen |
| Accessibility | Standard form labels and keyboard use |

### 1.7 Out of scope

Moved to `collaborative-stories-writing`: number of chapters, assignment, deadlines and publication dates, the writing form, automatic publication, the mention des plumes (D2).

Moved to `collaborative-stories-notifications`: every notification to participants, plumes and gestionnaires.

Not planned:
- Discord publication by Hestia or a dedicated channel.
- Contacting participants who are not on Discord (gestionnaires email them by hand).
- Creating or managing the « Le Jardin » account or sharing its access.
- A public list of participants, a cap on their number, structured availability.

### 1.8 Open questions

None.

## 2. Architecture

### 2.1 Domain placement

Calendar only: a fourth activity type in `app/Domains/Calendar/Private/Activities/CollaborativeStory/`, plugged in through `ActivityRegistrationInterface`. Secret Gift is the model for enrolment, configuration panel and user clean-up.

- **Story:** read through the existing `StoryPublicApi` (`getStory`, `getStoriesForUser`, `getAuthorIds`, `canRead`). No change.
- **Auth:** `AuthPublicApi::hasAnyRole()`, events `UserDeactivated` and `UserDeleted`.
- **Shared / Profile:** `ProfilePublicApi` contract for pseudonyms; the existing profile picker component.

Type key `collaborative-story`, form payload key `collaborative_story`, view and translation prefix `collaborative-story`.

### 2.2 Data model

**`calendar_collaborative_story_settings`** — one row per activity

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | |
| `activity_id` | FK `calendar_activities` | unique, cascade on delete |
| `registration_ends_at` | datetime | not null |
| `garden_user_id` | unsigned bigint, nullable | the « Le Jardin » designation (A14); no FK to `users` |
| `base_story_id` | unsigned bigint, nullable | no FK, other domain |
| `base_story_owner_id` | unsigned bigint, nullable | the account that made the story acceptable under D1; null exactly when `base_story_id` is |
| timestamps | | |

**`calendar_collaborative_story_participants`**

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint | |
| `activity_id` | FK `calendar_activities` | cascade on delete |
| `user_id` | unsigned bigint | indexed (clean-up); no FK |
| `availability` | text | plain text, never HTML |
| timestamps | | |

Unique on (`activity_id`, `user_id`). A deleted story or a deactivated designated account is detected on read, so neither needs a listener. A missing settings row reads as sign-up closed, as in Secret Gift: `CalendarPublicApi::create()` does not write one.

### 2.3 PHP architecture

**`CollaborativeStoryConfigService`** — the only writer of settings, and the enforcement point of D1 and A14:

- `settingsFor(int $activityId): ?CollaborativeStorySettings`
- `isRegistrationOpen(Activity $activity): bool` — preview or active, settings row present, now before the deadline. The page and every write use it.
- `mayDesignateGarden(): bool` — current user is admin or tech-admin.
- `saveSettings(int $activityId, int $actorId, array $config, array $designatedUserIds): void` — throws `ValidationException` on a refusal.
- `selectableStories(?CollaborativeStorySettings $settings, int $actorId): array{own: UserStoryListItemDto[], garden: UserStoryListItemDto[]}`
- `baseStoryFor(?CollaborativeStorySettings $settings): ?StorySummaryDto`

Rules of `saveSettings()`, in this order:

1. **Designation.** Removal checked → none; a picked account → that account; neither → unchanged. More than one account is refused. If the result differs from the stored value and `mayDesignateGarden()` is false, refuse. A new account must have a public profile (a deactivated or unknown one has none).
2. **Story changed.** With `authors = getAuthorIds(story)`: accepted with the designated account as owner when that account is in `authors`; accepted with the actor as owner when `authors` is exactly the actor; otherwise refused. A deleted or unknown story has no authors, so it is refused too.
3. **Story unchanged.** Kept without re-checking the actor, unless step 1 changed the designation and `base_story_owner_id` is the former account: then refused, unless the actor or the new designation satisfies step 2.
4. **Story emptied.** Both story columns become null. An absent key means unchanged.

The two sources offered in the panel match rule 2: `getStoriesForUser($garden)` and `getStoriesForUser($actor, excludeCoauthored: true)`.

**`CollaborativeStoryParticipantService`** — `participantFor`, `join` (update-or-create, so a double submit is harmless), `updateAvailability`, `leave`, `removeUser(int $userId)`, `participantsForManagers(int $activityId)`. The last one is the only method that returns other people's availability, and only the admin panel calls it.

**Routes**, middleware `web, auth, compliant, role:user-confirmed`: `POST`, `PUT` and `DELETE` on `/calendar/collaborative-story/{activity}/participants`. Each checks, in the controller: the activity is of this type (404), its role restrictions (404, as in `SecretGiftParticipantController`), the open window (403). Configuration has no route of its own: it travels in the activity form, already restricted to moderator, admin and tech-admin.

**Listener** `RemoveParticipantOnUserRemoved` on `UserDeactivated` and `UserDeleted`, resolved when the event fires.

### 2.4 Frontend

- **Admin panel** (`collaborative-story-config`): deadline, designation, story select with two groups, private or deleted story warning. The participant list goes to the `activity-config-extras` stack.
- **Designation field.** Current account as text for everyone. For admins, also the profile picker, always empty at load, and a removal checkbox. Not rendered for moderators.
- The story list depends on the *saved* designation; a hint tells the admin to save before choosing one of its stories.
- **Activity page** (class component `CollaborativeStoryComponent`): story block, then sign-up block. Plain `<textarea>`, no Quill. Withdrawal through `<x-shared::confirm-modal>`. No new JavaScript.
- Availability is always printed escaped, with line breaks kept by CSS (`whitespace-pre-line`).

### 2.5 Deptrac

No new edge: `CalendarPrivate` already reaches `Shared`, `AuthPublic`, `StoryPublic` and `EventsPublic`.

### 2.6 Testing strategy

Integration tests through the routes, with real users of each role, in `app/Domains/Calendar/Tests/Feature/CollaborativeStory/`. Left to VERIFY: the picker inside the activity form, the panel toggling on the create page, mobile layout.

### 2.7 Tradeoffs locked

| # | Question | Options considered | Chosen | Why / what would flip it |
|---|----------|--------------------|--------|--------------------------|
| 1 | Where the « Le Jardin » designation lives | Site-wide parameter in Config; column on the activity's settings | Column | D1 says "in the activity configuration", and Config would need a new deptrac edge. Flip if admins tire of repeating it per activity |
| 2 | Where D1 and A14 are enforced | Validation rules; service | Service | Needs the stored row, the actor and the new values together; one place, inside the transaction |
| 3 | First slice | Sign-up alone; sign-up + writing; no split | Sign-up alone | The whole is about 12 phases. Alone it is useful with the existing scheduled publication, and invisible until a gestionnaire creates such an activity |
| 4 | Availability format | Rich text as in Secret Gift; plain text | Plain text | Nothing to sanitise, and §1 asks for free text only |

### 2.8 Risks acknowledged

- An admin can still designate any member's account. That is the trust A14 places in admins; the account's name is shown on the panel.
- Authorship is checked when the story is attached, not on each view. Harmless here, since the activity only links to the story. The writing slice re-checks `base_story_owner_id` on each write.

## 3. Plan

### 3.1 Phase index

| # | Phase | Size | Depends on | Status |
|---|-------|------|------------|--------|
| 1 | Activity type, settings and sign-up deadline | S | — | DONE |
| 2 | « Le Jardin » designation and base story — **risky** | M | 1 | DONE |
| 3 | Sign-up and availability | M | 1 | DONE |
| 4 | Story and participants on screen, e2e fixtures, docs | M | 2, 3 | DONE |

No checkpoint row: no existing code is reshaped.

Working agreement: one phase = one commit; failing test first; no phase N+1
before N's acceptance holds; re-ordering is surfaced, not taken silently.

Paths below are relative to `app/Domains/Calendar/`; `CS/` stands for `Private/Activities/CollaborativeStory/`.

### Phase 1 — Activity type, settings and sign-up deadline

**Goal.** A gestionnaire can create and edit an « Écriture collaborative » activity with its sign-up deadline, and its page opens. **Reads.** §2.1, §2.2, §2.3 (config service).

**Deliverables.**
- `CS/Database/Migrations/2026_12_27_100000_create_calendar_collaborative_story_settings_table.php` — the full settings table of §2.2, including the three columns phase 2 uses; with `down()`.
- `CS/Models/CollaborativeStorySettings.php` — attribute syntax, datetime cast, `activity()` relation.
- `CS/CollaborativeStoryRegistration.php` — `ACTIVITY_TYPE = 'collaborative-story'`, `CONFIG_KEY = 'collaborative_story'`; display key `collaborative-story::collaborative-story-component`, config key `collaborative-story::collaborative-story-config`; `configRules()` for `collaborative_story.registration_ends_at`: `bail`, `required`, `DateOrderRule::notBefore('preview_starts_at', …)`, `DateOrderRule::notAfter('active_ends_at', …)`; `persistConfig()` calls the service.
- `CS/Services/CollaborativeStoryConfigService.php` — `settingsFor()`, `isRegistrationOpen()`, and `saveSettings()` handling the deadline only.
- `CS/CollaborativeStoryServiceProvider.php` — views, translations, migrations, component namespace and anonymous path, as in `SecretGiftServiceProvider`.
- `CS/View/Components/CollaborativeStoryComponent.php` with `CS/Resources/views/components/collaborative-story.blade.php` — shows the deadline, or that sign-up is closed.
- `CS/Resources/views/components/collaborative-story-config.blade.php` — the deadline through `<x-shared::datetime-local-input>`; no HTML `required`.
- `CS/Resources/lang/fr/collaborative-story.php`.
- `Public/Providers/CalendarServiceProvider.php` — register the provider and the type; `Private/Resources/lang/fr/activities.php` — `'collaborative-story' => 'Écriture collaborative'`.
- `Tests/Feature/CollaborativeStory/helpers.php` — `createCollaborativeStory(TestCase $t, array $overrides = [], array $settings = [], ?int $actorUserId = null): object`, on the model of `createActiveSecretGift()`; required from `Tests/helpers.php`.

**Tests.**
- `AdminConfigTest`: `a moderator creates the activity with its deadline`; `updates the deadline on edit`; `refuses a missing deadline and creates no activity`; `refuses a deadline before the preview starts`; `refuses a deadline after the activity ends`; `other activity types can still be created`.
- `RegistrationWindowTest`: `is open in preview and in active before the deadline`; `is closed at the deadline, when ended, and without a settings row`.
- `ActivityPageTest`: `the page opens for a confirmed member and shows the deadline`.

**Acceptance.**
- ✅ « Écriture collaborative » is offered in the type list and labelled in French.
- ✅ An activity of this type is never created without its settings row from the admin form.
- ✅ Creating a Secret Gift or a Quote Contest from the same form still works.
- ✅ `pnpm run gate` green.

### Phase 2 — « Le Jardin » designation and base story — risky

**Goal.** A story can be attached to the activity under D1, and only admins can touch the designation. Phase 1 left the settings table with its three unused columns, the config panel and `saveSettings()` for the deadline. **Reads.** §2.2, §2.3 (rules of `saveSettings()`), §2.4 (designation field); §4 D1, A14, A15.

**Deliverables.**
- `CS/CollaborativeStoryRegistration.php` — rules `collaborative_story.base_story_id` (`nullable`, `integer`), `collaborative_story.clear_garden` (`nullable`, `boolean`), `target_users` (`nullable`, `array`), `target_users.*` (`integer`); `persistConfig()` passes the actor and `target_users` on.
- `CS/Services/CollaborativeStoryConfigService.php` — the four ordered rules of §2.3, `mayDesignateGarden()`, `selectableStories()`, `baseStoryFor()`. Refusals are thrown with `ValidationException::withMessages()` on `target_users` or `collaborative_story.base_story_id`, in French.
- `CS/Resources/views/components/collaborative-story-config.blade.php` — designation field, story `<select>` with an `<optgroup>` per source, warnings for a private or deleted story. The attached story stays selected and listed by title even when the current gestionnaire could not have picked it.
- Translations.

**Tests.** `BaseStoryConfigTest`, all posting the admin form:
- `an admin designates an account and a tech-admin changes it`
- `a moderator cannot set, change or remove the designation` (three forged posts; error on `target_users`, stored value unchanged)
- `a refused designation on create leaves no activity behind`
- `refuses two accounts, an unknown account and a deactivated account`
- `saving with nothing picked keeps the designation`
- `a moderator attaches their own story`
- `a moderator attaches a story of the designated account, private or not`
- `refuses a story of any other member, for a moderator and for an admin`
- `refuses a story the gestionnaire co-authors with another member`
- `accepts a co-authored story when the designated account is one of its authors`
- `another gestionnaire edits the activity without losing a colleague's story`
- `removing or changing the designation is refused while the story depends on it`
- `changing designation and story in one save is accepted`
- `an emptied story field detaches the story, an absent one keeps it`
- `the panel offers no other member's story and shows no picker to a moderator`
- `the panel warns about a private story and about a deleted one`

**Acceptance.**
- ✅ No request, by any role, attaches a story outside D1.
- ✅ A moderator's request that changes the designation returns a form error and changes nothing.
- ✅ A refusal leaves the activity's other fields unchanged too (one transaction).
- ✅ `pnpm run gate` green.

### Phase 3 — Sign-up and availability

**Goal.** Confirmed members sign up, edit their availability and withdraw. Phase 1 left the activity type, `isRegistrationOpen()` and a page showing the deadline. **Reads.** §2.2 (participants), §2.3 (participant service, routes, listener), §2.4 (activity page).

**Deliverables.**
- `CS/Database/Migrations/2026_12_27_110000_create_calendar_collaborative_story_participants_table.php`, with `down()`; `CS/Models/CollaborativeStoryParticipant.php`.
- `CS/Services/CollaborativeStoryParticipantService.php` — `participantFor`, `join`, `updateAvailability`, `leave`, `removeUser`.
- `CS/Http/Requests/SaveAvailabilityRequest.php` — `availability`: `required`, `string`, `max:1000`; French messages.
- `CS/Http/Controllers/CollaborativeStoryParticipantController.php` — `store`, `update` (403 when not signed up), `destroy`; the three checks of §2.3 shared by all.
- `CS/Http/routes.php` — `collaborative-story.participants.store|update|destroy`; loaded by the service provider.
- `CS/Listeners/RemoveParticipantOnUserRemoved.php`, subscribed in the service provider with static closures, as in `SecretGiftServiceProvider`.
- `CS/View/Components/CollaborativeStoryComponent.php` and its view — join form; edit form with withdrawal; read-only availability once closed; closed message; message for a non-confirmed `user`.
- `helpers.php` — `joinCollaborativeStory(int $activityId, int $userId, string $availability = '…')`; translations.

**Tests.**
- `EnrolmentTest`: `a confirmed member signs up, edits and withdraws`; `signing up twice keeps one row`; `requires availability and refuses more than 1000 characters`; `every write is refused after the deadline and once the activity has ended` (403); `every write is refused when role restrictions exclude the member` (404); `an activity of another type is refused` (404); `a non-confirmed user and a guest are redirected and nothing is written`; `editing without being signed up is refused` (403).
- `EnrolmentPageTest`: `shows the join form, the edit form, the read-only state and the closed state`; `a non-confirmed user sees no form`; `escapes HTML typed in availability`; `never shows another participant's availability`.
- `ParticipantCleanupTest`: `a deactivated or deleted user is removed from every collaborative activity, others stay`.

**Acceptance.**
- ✅ A forged POST after the deadline returns 403 and writes nothing.
- ✅ A non-confirmed `user` posting to the sign-up route is redirected and no row is created.
- ✅ One member's availability never appears on another member's page.
- ✅ `pnpm run gate` green.

### Phase 4 — Story and participants on screen, e2e fixtures, docs

**Goal.** Members see the story, gestionnaires see who signed up, and VERIFY has something to open. Phase 2 left `baseStoryFor()` and the stored story; phase 3 left the participants. **Reads.** §2.3, §2.4; §1.4 "Activity page" and "Sign-up" point 4.

**Deliverables.**
- `CS/View/Components/CollaborativeStoryComponent.php` and its view — story block with three states: linked (`StoryPublicApi::canRead()` for the viewer), to be announced (no story, or not readable), no longer available (deleted).
- `CS/Services/CollaborativeStoryParticipantService.php` — `participantsForManagers(int $activityId)`: profiles fetched in one `getPublicProfiles()` call, sorted by pseudonym, each with its availability.
- `CS/Resources/views/components/collaborative-story-config.blade.php` — `@push('activity-config-extras')` with the participant list and its empty state, on edit only.
- `Database/Seeders/E2eCollaborativeStorySeeder.php`, called from `database/seeders/DatabaseSeeder.php` after `E2eSecretGiftSeeder`: open and not joined, open and joined, closed and joined, with a public story of the `author` account designated as « Le Jardin »; one with no story. Slugs mirrored in `e2e/support/fixtures.ts`.
- `CS/README.md`; `README.md` and `AGENTS.md` of Calendar (type table, listeners, the designation invariant); the Calendar row of the root `AGENTS.md` ("Three types" → four). No link to `docs/Feature_Planning`.

**Tests.**
- `ActivityPageTest`: `links a readable story`; `a private story shows as to be announced, without its title`; `a deleted story shows as no longer available and sign-up still works`; `an activity without a story shows as to be announced`.
- `ParticipantListTest`: `a moderator and an admin see pseudonyms and availability on the edit page`; `the list has an empty state`; `availability is escaped`; `a confirmed member cannot reach the edit page`.

**Acceptance.**
- ✅ A private story's title appears nowhere on the page of a member who cannot read it.
- ✅ The participant list costs one profile lookup whatever its length.
- ✅ The e2e seed runs twice without duplicates.
- ✅ `pnpm run gate` green.

### 3.2 Visual QA checklist

| Surface | Check | OK? |
|---------|-------|-----|
| Admin, create activity | Panel appears only for « Écriture collaborative »; switching to another type hides it, and that type still submits | |
| Admin, edit (admin) | Current « Le Jardin » shown; picker finds and selects an account; removal works; the story list follows after saving | |
| Admin, edit (moderator) | Designated account readable, no picker, own stories and the account's stories offered | |
| Admin, edit | Refused story or designation: error next to its field, other inputs kept | |
| Admin, edit | Private story warning; deleted story message; participant list, long availability, empty list | |
| Activity page, confirmed, open | Sign up, edit, withdraw with confirmation; messages shown once | |
| Activity page, confirmed, closed | Participant sees read-only availability; non-participant sees closed | |
| Activity page, non-confirmed | No form, clear message | |
| Activity page, story states | Linked, to be announced, no longer available | |
| Mobile (375 px) | Sign-up form, confirmation, admin panel and list usable without horizontal scroll | |
| Dark theme | Panel, warnings and forms readable | |

### 3.3 Open items

None.

## 4. Decisions

Append-only. Every question the user arbitrated, as given. BUILD reads this
before asking anything already settled. Never edit a row — add one that
supersedes it.

| # | Date | Step | Question | Decision | Supersedes |
|---|------|------|----------|----------|------------|
| D1 | 2026-12-26 | REFINE | Which story can be the histoire de base? | Only one authored by the managing gestionnaire's own account, or by the account designated as « Le Jardin » in the activity configuration | |
| D2 | 2026-12-26 | REFINE | How are chapter writers credited? | "Added automatically in the author's note": no separate per-chapter signature | |
| D3 | 2026-12-27 | TRY-OUT | Where does « Le Jardin » live, and how is the story picked? | « Le Jardin » is a configuration parameter, not set per activity. The story is chosen with a radio between « Le Jardin » and « One of my stories ». If « Le Jardin » is not defined: « Compte officiel du Jardin non défini. Demandez la création à un admin » | Tradeoff §2.7 #1, A14 (per-activity designation) |

### Assumptions made without asking

A2 and A4–A9, A11–A13, A17 and A18 now apply to the later slices and are restated in their requests.

| # | Assumption | Made at | Reversible? |
|---|------------|---------|-------------|
| A1 | No feature creates the « Le Jardin » account or shares its access | REFINE | Yes |
| A2 | Plumes are not story collaborators (collaborators can edit every chapter); they write only through the activity | REFINE | Costly |
| A3 | Gestionnaires are moderator, admin and tech-admin, as for other activities; they are taken to cover Cadratins and Majuscules | REFINE | Yes |
| A4 | At the publication date, saved text is published as is; an empty chapter is held and blocks the later ones | REFINE | Yes |
| A5 | Writing opens only when the previous chapter is published (Joanne's nice-to-have, included) | REFINE | Yes |
| A6 | Writing deadline and publication date are two separate fields per chapter | REFINE | Yes |
| A7 | Removed accounts: saved and published text stays; they are unassigned from unpublished chapters | REFINE | Yes (nothing is destroyed) |
| A8 | No chapter credits spent, no images in the writing form | REFINE | Yes |
| A9 | Plumes get activity notifications only, none for comments on their chapter; they count as readers for comments | REFINE | Yes |
| A10 | Sign-up is for confirmed members, with free-text availability, until a deadline | REFINE | Yes |
| A11 | A finished story needs no new lock: only the story account can edit it | REFINE | Yes |
| A12 | The mention des plumes is added at first publication, as plain text, and never rewritten: a renamed, deactivated or deleted writer's old pseudonym stays in published notes | REFINE | By hand only for notes already written |
| A13 | No profile links in the mention: a pseudonym change or account removal would break them | REFINE | Yes, for later chapters |
| A14 | Only admins and tech-admins may set, change or remove the « Le Jardin » designation, enforced on the server. It lives on each activity's settings row (`garden_user_id`). **Asked for by the coordinator, not by the user**, because D1 is worthless if any gestionnaire can designate any account | DESIGN | Yes (one check) |
| A15 | "Own story" excludes a story co-authored with other members; a co-authored story of the « Le Jardin » account is accepted | DESIGN | Yes |
| A16 | The histoire de base is optional, so sign-up can open first and an admin can designate the account after a moderator creates the activity. Sign-up may run on into the active period, unlike Secret Gift | DESIGN | Yes |
| A17 | Co-plumes no longer overwrite each other silently: §1 said "the last save wins"; a save made from an outdated text is now refused once and shows the other version | DESIGN | Yes |
| A18 | Plumes are told when a co-plume saves the shared chapter: in the original request, missing from §1 | DESIGN | Yes |
| A19 | Split into 3 tasks: this one, `collaborative-stories-writing`, `collaborative-stories-notifications` | DESIGN | Yes, before BUILD |

## 5. Build & verify log

- Phase 1 DONE: type, settings table, deadline config, page, 11 tests in `Tests/Feature/CollaborativeStory`; gate green.
- Phase 2 DONE: designation + base story rules in `CollaborativeStoryConfigService::saveSettings()`, panel fields, 16 tests in `BaseStoryConfigTest`; gate green.
- Phase 3 DONE: participants table, `CollaborativeStoryParticipantService`, controller + routes, listener, page sign-up block; 3 test files (`EnrolmentTest`, `EnrolmentPageTest`, `ParticipantCleanupTest`); gate green.
- Phase 4 DONE: story block (linked / to be announced / unavailable), `participantsForManagers()` + admin participant list, `E2eCollaborativeStorySeeder` + `COLLABORATIVE_STORIES` fixtures, type README, Calendar README/AGENTS, root AGENTS; `ParticipantListTest`, `E2eSeederTest`, 4 page tests; gate green.
