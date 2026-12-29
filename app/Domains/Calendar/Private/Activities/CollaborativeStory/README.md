# Collaborative Story (*Écriture collaborative*)

A story written by several members. A gestionnaire creates the activity,
optionally attaches a base story, and confirmed members sign up with free-text
availability until a deadline. Gestionnaires then plan the chapters (plumes,
writing deadline, publication date); each plume writes their chapter
from the activity page; a chapter is published by itself at its planned date
(or by the story account by hand from the usual chapter form) and the plumes
are credited in the author note.
Notifications: planning changes, writing open, a text saved, a chapter published, a chapter held and chapters left without plume are built (see Notifications); reminders are not yet (see Not done below).

This is a Calendar activity plugin; the generic parts are in the
[Calendar README](../../../README.md).

## How it plugs in

- `CollaborativeStoryRegistration` (type key `collaborative-story`, form payload
  key `collaborative_story`) exposes the display component
  `collaborative-story::collaborative-story` and the config component
  `collaborative-story::collaborative-story-config`. `persistConfig()` runs in
  the activity's transaction and delegates to `CollaborativeStoryConfigService`.
- `CollaborativeStoryServiceProvider` loads views, translations, migrations,
  routes and subscribes `RemoveParticipantOnUserRemoved` to `Auth::UserDeleted`
  and `Auth::UserDeactivated`, which deletes the user's sign-ups.

## Sign-up

- The deadline `registration_ends_at` is mandatory and bounded by the activity's
  `active_ends_at`, so sign-up may run into the active period.
- `CollaborativeStoryConfigService::isRegistrationOpen()` (preview or active,
  settings row present, before the deadline) gates the page and every write
  route. A missing settings row reads as closed.
- Routes `POST|PUT|DELETE /calendar/collaborative-story/{activity}/participants`
  carry `web, auth, compliant, role:user-confirmed`. The controller then checks
  the activity type (404), `role_restrictions` (404) and the window (403).
- Availability is plain text (max 1000 characters), stored as typed and always
  printed escaped with `whitespace-pre-line`. A member's page loads only their
  own row; `participantsForManagers()` is the single method returning other
  people's availability and only the admin edit page calls it (one batched
  profile lookup, sorted by pseudonym).

## The base story and « Le Jardin » (invariant)

« Le Jardin » is the site's official account, set once for the whole site by an
admin or tech-admin in the configuration page: the Config parameter
`calendar.collaborative_story_garden_user_id` (a user id, `0` = not defined),
registered by `CollaborativeStoryServiceProvider` and read through
`CollaborativeStoryConfigService::gardenProfile()`. An account that is
deactivated or gone reads as unavailable.

The base story is optional. The panel offers two sources, as a radio:
« Le Jardin » (a story the account is one of the authors of) or *one of my
stories* (a story whose sole author is the managing gestionnaire). Only the
select of the chosen source is enabled, so only it is posted with
`story_source`. When the parameter is not set, the « Le Jardin » choice is
disabled and the panel says « Compte officiel du Jardin non défini. Demandez la
création à un admin ».

The rule lives in `CollaborativeStoryConfigService::saveSettings()`, not in the
panel or in validation rules: a changed story must match the posted source. It
throws a `ValidationException` inside the activity's transaction, so a refusal
saves nothing. An unchanged story is kept without re-checking, so another
gestionnaire's save, or a later change of the parameter, never drops it.
`base_story_owner_id` records which account made the story acceptable.

Authorship is checked when the story is attached, not on each view. On the
activity page the story shows as linked (the viewer may read it), *to be
announced* (none attached, or private to this viewer — the title is never sent
to the view) or *no longer available* (deleted).

## Writing

A planning (planned chapters with a writing deadline, a publication date and plumes)
is saved from the admin edit page. A plume writes the first unpublished chapter they
are assigned to from the activity page: `CollaborativeStoryWritingService::panelFor()`
gives the form or the reason it is closed, and `save()` (route
`collaborative-story.chapters.update`) stores the text as an unpublished chapter of the
base story through `StoryPublicApi::saveChapterDraft()`. The story and its owner always
come from the settings row, never from the request.

Every refusal redirects back to the activity page with the typed text; the page prints
it (`_typed-text`, sanitised) even for someone who is no longer a plume. After a
conflict the form carries the fingerprint of the current saved version, shown beside
the typed one; after a validation error it keeps the one that was posted, so an old
text can never silently replace a co-plume's.

## Automatic publication

`calendar:collaborative-story-publish` runs every 5 minutes. For each open activity it
runs `CollaborativeStoryPublicationService::settle()` (adds a mention that failed
earlier), then `CollaborativeStoryAutoPublisher::publishDue()`, then the held-chapter and writing-open
notifications (see Notifications); each call has its own
`try`/`report()`, so one failure stops neither the other activities nor the publication.

- **One chapter per check:** only the planning's first never-published chapter is
  examined, so a held chapter holds the ones after it.
- **Conditions:** its date is reached; it has a text (not blank, non-breaking spaces and
  images alone included) and at least one plume; the base story is available and the
  story account is among its authors; the activity is active, or ended or archived less
  than 24 hours ago.
- **The account's own date wins:** a chapter with its own `publish_at` in the chapter form
  is left to Story's `story:publish-scheduled-chapters`.
- **Held chapter:** shown « En retard » like any late chapter, with no specific label. It
  leaves that state when the account publishes it by hand, gestionnaires remove it or give
  it a plume and new dates, or the obstacle disappears.
- **Dates already past at the release stay manual.** `automatic_after` on the settings row
  is set once by its migration to the moment it ran, on every existing row; a date up to
  and including it is never published automatically, unless re-dated. Activities created
  later have `null` (all automatic). Only the migration writes it (not fillable), and it is
  compared in SQL only: a check running before the migration publishes nothing.
- **A form left open:** a chapter form opened before the publication and saved after it,
  without ticking « publié », withdraws the chapter; it is not republished automatically.

## Notifications

Group `calendar`, types `calendar.collaborative_story.*`. Everything goes through `CollaborativeStoryNotifier`, the plugin's only caller of `NotificationPublicApi`, and only after the transaction of the action commits (`afterCommit()`): a failed send is reported and lost, the save, withdrawal or deactivation stays done. Nobody is told of their own action; recipients must have a public profile, `user-confirmed` and one of the activity's roles. A notification carries chapter numbers and the activity, never text, note or availability.

- **`planning_changed` (N1)** to each plume affected by a planning save: one notification per person and save, one line per chapter (added, taken off, dates changed, chapter removed). Not in draft.
- **`text_saved` (N3)** to the other plumes of a chapter when a plume's save changes the title, text or note. Each plume has their own 3-hour window from their last N3 (`chapter_writers.text_notified_at`, claimed in the transaction of the send, under the activity lock; silent saves do not extend it). Co-plumes who are authors of the base story get none (Story tells them). The pseudonym is escaped; no title, text or note is stored.
- **`chapter_published` (N4)** to the plumes assigned at a chapter's first publication (by the command, by hand or by Story's schedule), once, sent before the mention is added. Authors of the story get none. A plume who cannot read the story gets no title and no chapter link; an archived activity is not linked. Nothing for a publication up to the mise en service (`settings.notifications_after`, compared in SQL), in draft, or if the chapter is already withdrawn.
- **`writing_open` (N2)** to the plumes of the chapter in turn (the first never-published one) once a save would be accepted for them, sent by `calendar:collaborative-story-publish` (`CollaborativeStoryAlerts::notifyOpening()`). Once per plume and chapter (`chapter_writers.opening_notified_at`): a plume added later gets theirs, a moved or extended deadline sends nothing again. The plume of a chapter already open when the stamp's migration ran is marked as told.
- **`chapter_held` (N5)** to the creator (as N6) when the chapter the command examines reaches its date with no text, no plume or neither, while the activity is open for publication (`notifyHeld()`). Once per publication date (`chapters.held_notified_for`): a new date may send it again. Nothing for a date up to the mise en service (`notifications_after`). When the story is unavailable or its account no longer an author, the text is not said missing.
- N2 and N5 follow a state, not an action, so they are the exception to `afterCommit()`: each is one transaction opened by the activity lock, which claims the stamp then sends; a failed send rolls the stamp back and the next run (5 minutes later) tries again. Stamps are read and written in SQL only, never fillable.
- **`without_writer` (N6)** to the creator of the activity (`created_by_user_id`, only while moderator, admin or tech-admin; otherwise nobody) when a withdrawal, deactivation or deletion leaves unpublished chapters with no plume. Only in preview or active; shown in the preferences to staff only.

## Tables

`calendar_collaborative_story_settings` (one row per activity: deadline,
`base_story_id`, `base_story_owner_id`, `writing_started_at`, `automatic_after`,
`notifications_after`),
`calendar_collaborative_story_participants` (unique on activity and user),
`calendar_collaborative_story_chapters` (planned chapters: `position` only grows,
« Chapitre N » is the rank; `writing_ends_at`, `publishes_at`, `chapter_id` into
Story, `published_at` and `credited_at` set once, `held_notified_for`) and
`calendar_collaborative_story_chapter_writers` (plumes; `text_notified_at`, `opening_notified_at`). No foreign key to `users`
or `stories`. « Has a text » is never stored: it is read from Story each time.

## Not done (next tasks)

- Reminders.
- Not run on MySQL under real concurrency: two parallel first saves, and the two
  after-commit transactions of the mention (SQLite ignores row locks; tests prove
  the outcome and the query order only).
- The story account's own chapter form is not protected against a plume's save made
  while it was open (the plume's next save is the one refused).
