# Calendar Domain — Agent Instructions

- README: [app/Domains/Calendar/README.md](README.md)

## Public API

- `CalendarPublicApi` — CRUD for `Activity` records (create, getOne, update, delete). Enforces admin-only write access and visibility rules. Other domains must call this, not `ActivityService` directly.
- `CalendarRegistry` — singleton that maps activity type keys to `ActivityRegistrationInterface` instances. New activity types register here at boot; the detail page looks up the display component key here.

## Non-Obvious Invariants

**Activity type is immutable after creation.** `CalendarPublicApi::update()` explicitly rejects type changes with a validation exception. Allowing it would orphan all type-specific rows linked by `activity_id`.

**Slug format is `{slugified-name}-{id}`, always.** Generated on creation and regenerated (same suffix) on name update. Never set the slug manually — the pattern is enforced in `ActivityService`, not the model.

**State is computed from timestamps, not stored.** `Activity::$state` is a computed `Attribute`, not a database column. Any code that needs to filter by state must call the attribute after loading the model. The listing query fetches all non-draft activities and sorts in PHP — no SQL `WHERE state =`.

**`getAllActivitiesSortedByState()` applies role restrictions without admin bypass.** Admins see the same listing as regular users. Draft and Archived are excluded. This is intentional per spec — it is different from the Public API `getOne()`, which does give admins access to Draft records.

**No FK constraint on `created_by_user_id` and all user-id columns in type tables.** Per project architecture rules, cross-domain FK constraints to `users` are forbidden. Store user ids as plain `unsignedBigInteger` columns.

**Jardino snapshot word counts are updated via delta, not recalculated.** `JardinoProgressService::updateSnapshotWordCount()` adds a delta to `current_word_count`. If a chapter event is missed, the snapshot drifts permanently — there is no reconciliation job.

**Secret Gift files are never on the `public` disk.** Access is gated by `SecretGiftService::canViewImage()` / `canViewSound()`; moving them to a public disk makes the visibility rules unenforceable. Images and sounds both live on Media's `private` disk under `secret-gift/{activity_id}/` — images stored with `MediaPublicApi::storePrivate()`, sounds with `MediaPublicApi::storePrivateFile()` — and are served with `MediaPublicApi::stream()` (Range-capable) after `canViewImage()` / `canViewSound()`. Media itself does no authorization, and `originalUrl()` / `variantUrl()` throw for a private path.

**Secret Gift never deletes a gift file.** Replacing or removing an image or a sound only rewrites `gift_image_path` / `gift_sound_path`; `media:gc` reclaims the file after the grace window. That depends on `SecretGiftServiceProvider` keeping `SecretGiftMediaUsageProvider` registered on `MediaUsageRegistry` — Media's zero-claim guard sits at the `secret-gift/` **root**, so if the provider goes missing the whole root stops being swept and every orphan accumulates silently.

**Secret Gift shuffle is destructive on re-run.** `ShuffleService::performShuffle()` deletes all existing assignment **rows** before creating new ones — the uploaded files are not touched. Gift images and sounds survive as unclaimed paths and `media:gc` reclaims them. The Artisan command prompts for confirmation and the admin panel button sits behind a confirm modal, but a programmatic caller of `ShuffleService` directly has no guard.

**Secret Gift enrolment is gated by one predicate, everywhere.** `SecretGiftConfigService::isRegistrationOpen()` — activity in `preview`, before the settings' `registration_ends_at`, not yet shuffled — is re-derived by the reader page *and* by every write endpoint (`SecretGiftParticipantController::store()`/`update()`/`destroy()`), never trusted from a rendered page. A Secret Gift activity with **no** `calendar_secret_gift_settings` row reads as closed, not open — the deadline is mandatory on the admin form, but `CalendarPublicApi::create()` does not run `configRules()`/`persistConfig()`, so anything creating an activity that way (seeders, direct API calls) must write the settings row itself or enrolment silently stays closed.

**Secret Gift `role_restrictions` is enforced by the controller, not by route middleware.** The enrolment write routes carry only `web, auth, verified`; `ActivityService::findVisibleBySlugOrFail()` is what normally checks `role_restrictions`, and these routes never call it. `SecretGiftParticipantController::assertMayEnrol()` re-checks with `AuthPublicApi::hasAnyRole()` and 404s. A new Secret Gift write route must repeat this check, not assume the middleware covers it.

**Secret Gift shuffle role gate uses the project's standard `role:` middleware**, which redirects to the dashboard with an error rather than returning a 403. Do not write a test or a check expecting a 403 on `calendar.admin.secret-gift.shuffle` — the request never reaches `ShuffleService` for a disallowed role, but the HTTP response is a redirect.

**A withdrawn quote-contest entry is a filter, not a deletion.** `calendar_quote_contest_entries.withdrawn_at` is stamped when the quoted story turns private or is excluded from events; the row and its votes stay. Every listing, every tally and the one-per-category check must filter on `withdrawn_at IS NULL` — a read path that forgets it silently resurrects a passage nobody may read any more. There is no database constraint expressing this, so keep the reads inside `QuoteContest*Service`. Nothing ever clears the column: a story returning to public does not restore its entries, the reader re-enters by hand.

**Quote-contest anonymity is a query shape, not a template rule.** A submitter's identity and a vote count exist in exactly one family of view models, `Results*ViewModel`, built only by `QuoteContestVoteService::resultsFor()` and only for `QuoteContestModerationController::ROLES`. `VoteEntryViewModel` and `MyEntryViewModel` have no field for either, and adding one would make a Blade slip enough to leak who submitted what — the *Votes* tab is seen by every confirmed user. The *Résultats* tab is likewise absent from the tabs array for everyone else rather than hidden in the template.

**Quote-contest vote counts are computed on read.** One `GROUP BY entry_id` in `resultsFor()`, over the live entries only. There is deliberately no denormalised counter on the entry: its only readers are the handful of moderators who open the tab, and it would need invalidating on every vote, replacement, withdrawal and deletion — including the privacy withdrawals that no user action triggers. Do not add one to "save a query" on a page nobody but moderation loads.

**A quote-contest phase comes from `QuoteContestPhaseService::phaseFor()` and nowhere else.** Every screen and every write guard asks that one method, so a read-only view and the write it hides can never disagree. It reads four datetimes (the activity's two, the settings' two) and puts a boundary instant in the *later* phase. Recomputing a phase from raw dates anywhere else is the bug this centralisation exists to prevent.

**Activity dates are `<x-shared::datetime-local-input>` pairs, and Quote Contest mirrors them by id.** The config panel's greyed « début des soumissions » / « fin des votes » are `mirror-of="active_starts_at"` / `mirror-of="active_ends_at"`: they follow the core form's hidden inputs `#active_starts_at_value` / `#active_ends_at_value` live and submit nothing. Renaming a core field's `id` silently empties its mirror. Each field posts under its original name in `Y-m-d\TH:i` UTC, so the controllers and requests know nothing of the split.

**A quote-contest activity is only gated by its `role_restrictions`.** Nothing in the code restricts the contest page to confirmed users — decision #1 is enforced by the admin setting `user-confirmed` + `moderator` + `admin` on the activity itself. The reader write routes re-check phase and ownership in their services, since a forged POST never went past a rendered page.

**Collaborative-story base story and « Le Jardin » are enforced in the service.** « Le Jardin » is a site-wide Config parameter (`calendar.collaborative_story_garden_user_id`, `ALL_ADMINS`), so only admins and tech-admins set it, in the configuration page. A changed base story is accepted only if it matches the posted `story_source`: « Le Jardin » among its authors, or the acting gestionnaire as its only author. The rule lives in `CollaborativeStoryConfigService::saveSettings()` and throws inside the activity's transaction — never move it into validation rules or the Blade panel, and never write `base_story_id` from anywhere else. A private story's title must never reach the page of a viewer who cannot read it (`StoryPublicApi::canRead()` decides, in the component).

**Collaborative-story availability is private to its author and the gestionnaires.** `CollaborativeStoryParticipantService::participantsForManagers()` is the only method returning other members' availability, and only the admin edit page calls it. Always print it escaped.

**Collaborative-story writes take the activity lock first.** Planning save, withdrawal, date changes, publication recording, automatic publication (`CollaborativeStoryAutoPublisher::publishDue()`) and a plume's save all start their transaction with `ActivityLock` on the activity row (ascending ids when several), then read the planning and settings rows with `lockForUpdate()`. A read before the lock may use a stale snapshot on MySQL.

**`automatic_after` is written by its migration only and compared in SQL.** It keeps the publication dates already past at the release manual. It is not fillable, and `CollaborativeStoryAutoPublisher` never tests it on a loaded model: before the migration such a model reads `null`, « automatic », and would publish everything.

**`notifications_after` is written by its migration only and compared in SQL**, like `automatic_after`: it keeps what was published before the release from being notified late. Not fillable; `text_notified_at` on the plume rows is written only by `CollaborativeStoryNotifier::textSaved()`.

**Collaborative-story notifications are sent by `CollaborativeStoryNotifier` only, through `afterCommit()`, never inside a business transaction.** A send inside the planning, withdrawal or publication transaction would let a failed notification undo the action (or leak one that rolls back). Planning changes capture their lines before `apply()`, which overwrites the stored dates. The one exception is `CollaborativeStoryAlerts` (N2 writing open, N5 chapter held), called by the command only: there is no action to undo, so it claims its stamp (`opening_notified_at`, `held_notified_for`, SQL only, never fillable) and sends in the same locked transaction, and a failed send is retried at the next run.

**One unfinished collaborative activity per story, and the base story is locked from the first saved text** (`writing_started_at`). The rules live in `CollaborativeStoryConfigService::saveSettings()` and `PlanningService::save()`, not in validation rules.

**A plume's draft goes to its plumes and nobody else.** `PlannedChapterView` has no field for a draft's title or text; only `WritingPanel` (built by `panelFor()` for a current plume) and the typed-text partial (old input, passed through Purifier) carry text. Story and owner always come from the settings row; the draft is never reachable at the chapter's normal address (404).

## Events Emitted

The Calendar domain emits no domain events.

## Listens To

- `Story::ChapterCreated` → Jardino `UpdateSnapshotWordCount::handleChapterCreated()` — adds chapter word count to all goal snapshots tracking the story.
- `Story::ChapterUpdated` → Jardino `UpdateSnapshotWordCount::handleChapterUpdated()` — applies the word delta (`after.wordCount - before.wordCount`) to snapshots.
- `Story::ChapterDeleted` → Jardino `UpdateSnapshotWordCount::handleChapterDeleted()` — subtracts the deleted chapter's word count from snapshots.

- `Story::VisibilityChanged` → QuoteContest `WithdrawEntriesOnStoryIneligible::handleVisibilityChanged()` — stamps `withdrawn_at` on the story's live contest entries unless the new visibility is `public` or `community`. The event carries the new visibility, so no Story read is made.
- `Story::ExcludedFromEvents` → QuoteContest `WithdrawEntriesOnStoryIneligible::handleExcludedFromEvents()` — withdraws the story's live contest entries unconditionally.

- `Auth::UserDeleted` → SecretGift `RemoveParticipantOnUserRemoved::handle()` — un-enrols the user from every Secret Gift not yet shuffled.
- `Auth::UserDeactivated` → SecretGift `RemoveParticipantOnUserRemoved::handle()` — same handler, same rule; deletion and deactivation are treated identically here.

- `Auth::UserDeleted` / `Auth::UserDeactivated` → CollaborativeStory `RemoveParticipantOnUserRemoved::handle()` — deletes the user's sign-ups to every collaborative-story activity.
- `Story::ChapterPublished` → CollaborativeStory `RecordPlannedChapterPublication::handle()` — for a planned chapter not yet recorded, defers to after commit: sets `published_at`, then adds the mention des plumes once (`credited_at`). Errors are reported, never thrown, so a publication is never undone; `CollaborativeStoryPublicationService::settle()`, run first by every planning save, repairs a missed one.

Subscriptions are wired in `JardinoServiceProvider::registerEventListeners()`, `QuoteContestServiceProvider::registerEventListeners()`, `SecretGiftServiceProvider::registerEventListeners()` and `CollaborativeStoryServiceProvider` via `EventBus`.

## Registry Registrations

`CalendarServiceProvider::boot()` registers four built-in types into `CalendarRegistry`:

| Type key | Registration class | Display component | Config component |
|----------|--------------------|-------------------|------------------|
| `jardino` | `JardinoRegistration` | `jardino::jardino-component` | — |
| `secret-gift` | `SecretGiftRegistration` | `secret-gift::secret-gift-component` | `secret-gift::secret-gift-config` |
| `collaborative-story` | `CollaborativeStoryRegistration` | `collaborative-story::collaborative-story` | `collaborative-story::collaborative-story-config` |
| `quote-contest` | `QuoteContestRegistration` | `quote-contest::quote-contest-component` | `quote-contest::quote-contest-config` |

New activity types follow the same pattern: implement `ActivityRegistrationInterface`, create a `ServiceProvider`, register both in `CalendarServiceProvider`.

**A type may carry its own configuration.** Beyond `displayComponentKey()`, a registration can return a `configComponentKey()` — a Blade component rendered inside the admin activity create/edit form — and back it with `configRules()` (validation rules merged into `ActivityRequest` for that type only) and `persistConfig(int $activityId, array $validated)`. `ActivityController::store()`/`update()` run the activity write and `persistConfig()` in a single `DB::transaction()`, so an activity can never exist without its type config; throwing from `persistConfig()` rolls the activity back. This only runs from the admin form — `CalendarPublicApi::create()` does not call `configRules()`/`persistConfig()`, so a type-specific settings row is not guaranteed for activities created through the Public API. Jardino declares none of the three; Secret Gift and Quote Contest both do, and share `Private/Support/DateOrderRule.php` for cross-field date validation within the same request payload. On create the type is chosen in the same form, so every declared config panel is rendered and toggled client-side on the `activity_type` select — only the submitted type's rules are applied server-side. A panel needing its own `<form>` (Quote Contest's category editor, Secret Gift's shuffle button) must push it to the `activity-config-extras` stack, which the create/edit pages render after `</form>`: nested forms are illegal HTML and browsers silently drop the inner one. On the edit page a type may also add tabs: it pushes `<x-calendar::admin-tab>` buttons to `activity-admin-tabs` and their `<x-calendar::admin-tab-panel>` to `activity-admin-tab-panels`; the page then puts the form and its extras in a last « Paramètres » tab. The tab marked `default` opens first, « Paramètres » when none is, or when the activity form came back with errors. Collaborative Story adds « Planning » and « Inscriptions » (with the count).
