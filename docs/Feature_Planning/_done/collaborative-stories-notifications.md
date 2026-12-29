# Collaborative writing: notifications to writers and managers

**Status:** DONE — 2026-12-29 · **Domain(s):** `Calendar` (CollaborativeStory plugin), `Story` (one DTO field)

## What it does

Six notification types of the group « Calendrier », all sent through
`CollaborativeStoryNotifier` (the plugin's only caller of `NotificationPublicApi`).
Plumes get N1 planning changed, N2 writing open, N3 co-plume saved, N4 chapter
published. The activity's **creator** (`created_by_user_id`, only if still
moderator/admin/tech-admin) gets N5 chapter held and N6 chapter left without plume.
Story's and the reading list's notifications are unchanged. No text, note,
availability or unpublished title ever goes in a payload.

## Key behaviour

| Id | Type suffix | Trigger | Once-only rule |
|----|-------------|---------|----------------|
| N1 | `planning_changed` | Planning save (not draft; not the saver) | One per person per save, lines in chapter order, `<br>`-joined |
| N2 | `writing_open` | Command: first unpublished chapter, `refusalFor()` null | `chapter_writers.opening_notified_at` |
| N3 | `text_saved` | Plume save that changed title/text/note | `chapter_writers.text_notified_at`, 3 h window per saver |
| N4 | `chapter_published` | First `published_at` set by `record()` | The null→set change itself; `settings.notifications_after` |
| N5 | `chapter_held` | Command: first unpublished chapter past its date, no text and/or no plume | `chapters.held_notified_for` = the `publishes_at` handled |
| N6 | `without_writer` | Withdraw / deactivate / delete leaves an unpublished chapter with no plume | one per departure |

- Recipients are re-filtered when sending (`plumes()`): public profile, `user-confirmed`, one of the activity's roles. A deactivated account is recognised by its soft-deleted profile, not `users.is_active`.
- N3/N4 skip co-plumes who author the base story (Story already tells them); N1, N2, N5, N6 do not. N4 for a plume who cannot read the story has empty title and slugs; empty `activity_slug` once archived.
- N5 and N6 are staff-only in the preferences. Creator unavailable → nobody, never later (N5's date is still stamped).
- **Two ways of sending.** Action-driven (N1, N3, N4, N6): `DB::afterCommit()` + try/`report()`; a failure is reported and lost, never undoes the save/publication/withdrawal. State-driven (N2, N5): `CollaborativeStoryAlerts`, called by `calendar:collaborative-story-publish` after `publishDue()`, each in its own transaction whose first statement is `ActivityLock::lock()`; the stamp is claimed in the same transaction as the send, so a failed send rolls it back and the next run retries (exception to « after commit », stated in Calendar `AGENTS.md`).
- **Mise en service:** migrations stamp `notifications_after = now()` on existing settings rows (bounds N4 and N5, compared in SQL: `IS NULL OR < date`), and mark the plumes of the chapter already open as told (`opening_notified_at`). First runs after release send nothing.
- Stamps (`notifications_after`, `text_notified_at`, `opening_notified_at`, `held_notified_for`) are never fillable; read and written in SQL only.
- N5 « without text » = publication's test: new `ChapterDraftDto::$isBlank` (from Story's `isBlank`; an image alone is blank). Never use `PlannedChapterState::hasText`. N5 does not claim the text missing while the story is unavailable or the account is no longer an author (another cause holds it).
- N1 lines are computed **before** `apply()` (it updates the models the dates are compared with).

## Where the code lives

`CS/` = `app/Domains/Calendar/Private/Activities/CollaborativeStory/`; `CSTests/` = `app/Domains/Calendar/Tests/Feature/CollaborativeStory/`.

| Concern | Path |
|---------|------|
| Sending, recipients | `CS/Services/CollaborativeStoryNotifier.php` |
| N2 / N5 | `CS/Services/CollaborativeStoryAlerts.php`, `CS/Console/PublishCollaborativeChaptersCommand.php` |
| Callers (after commit) | `…PlanningService` (N1), `…ParticipantService` (N6, `releaseWriter()` returns chapter numbers), `…WritingService` (N3), `…PublicationService::record()` (N4) |
| Payloads | `CS/Notifications/*Notification.php` (6; `display()` escapes with `e()`) |
| Registration, lang | `CollaborativeStoryServiceProvider::registerNotifications()`, `CS/Resources/lang/fr/collaborative-story.php` |
| Story field | `ChapterDraftDto::$isBlank`, `ChapterDraftService::toDto()` |
| Migrations | `2026_12_30_100000_…` (`notifications_after`, `text_notified_at`), `2026_12_30_100100_…` (`opening_notified_at`, `held_notified_for`) |
| Docs | `docs/notification-types.md`, `CS/README.md`, Calendar `AGENTS.md` |
| Tests | `CSTests/{PlanningChanged,WithoutWriter,TextSaved,ChapterPublished,WritingOpen,ChapterHeld}NotificationTest.php`, `NotificationsReleaseTest.php`; helpers in `CSTests/helpers.php` |

## Extension points used

- Notification registry: six types in the existing group `calendar` (registered by `QuoteContestServiceProvider`, which boots just before this plugin); N5/N6 `visibleToRoles` staff.
- Settings: the types appear in the notification preferences under « Calendrier ».
- No new route, event, permission, schedule or deptrac edge.

## Decisions worth remembering

- Creator only, not every gestionnaire (D1); 3 h silence window per saver, not extended by silent saves (D2/A1); no reminder (D3).
- N2/N5 by the 5-minute command, never from hooks (A16): up to 5 min late, but one place covers six causes and retries by nature.
- Failed action notifications are reported and lost; no outbox (A17).
- N2 once per assignment: removed then re-added is told again (A15). An assignment that opens writing gives N1 and N2 (A9). A gestionnaire who makes themself plume of an open chapter gets N2 (A20).
- No dates in texts (A2): stored UTC, converted in the browser only.
- **Plan vs code:** §1.4.5 first said an image alone is text; code says blank, spec corrected (A14). Preference labels of N2/N5 follow phases 1–2 wording, not the « Écriture collaborative : … » form of the spec (A21).

## Counter-intuitive

- SQLite reads an unknown double-quoted column in a `WHERE` as a string: with the stamp columns missing `notifyOpening()` matches nothing instead of throwing; only `held_notified_for` (in `UPDATE … SET`) raises. On MySQL both report.
- Tests: Story also sends inside the publication transaction, so fail only `calendar.collaborative_story.*` (`failCollaborativeStoryNotifications()` mocks the notifier's `send()`, deptrac refuses `NotificationPublic` in test helpers). `restoreCollaborativeStoryNotifications()` undoes it. `ChapterDraftDto::$isBlank` has no default. The e2e seeder test needs `E2eProfilesSeeder`.
- Notification payloads keep the number and name at creation time; renumbering or renaming does not rewrite them.

## Not done

- **Non-goals:** reminder before the deadline; notifying co-plumes of joins/leaves, comments, or other gestionnaires; fallback when the creator is unavailable; changing Story's/reading-list notifications; activity state changes (`calendar-notifications/`); Discord publication.
- **Known gaps:** two parallel first saves / real lock concurrency not run on MySQL. Reported by VERIFY, not fixed: N3 preference label has a gender error and differs from the spec; Phase 2 test files define file-local helpers (against the `Tests/helpers.php` rule); the notifications page overflows a 375 px viewport (layout's decorative bird, not this feature).
- **e2e:** feature spec `collaborative-stories-notifications.spec.ts` deleted, with `CollaborativeNotificationsPage`, `COLLAB_NOTIFICATIONS` and its seeder `E2eCollaborativeStoryNotificationsSeeder` (only caller was the spec). It covered N1, N5/N6, staff-only visibility and the 375 px wrap; N2–N4 and preferences stay in PHP feature tests.
- No new backlog rows.
