# Calendar — collaborative story-writing activity type (sign-up slice)

**Status:** DONE — 2026-12-27 · **Domain(s):** `Calendar` (reads `Story`, `Auth`, `Profile`, `Config`)

## What it does

A fourth Calendar activity type, **« Écriture collaborative »** (key `collaborative-story`). A
gestionnaire (moderator, admin, tech-admin) creates it with a mandatory sign-up deadline and
optionally attaches the base story. Confirmed members sign up with free-text availability, edit
or withdraw until the deadline. Gestionnaires read the participant list on the activity's edit
page. This is slice 1 of 3: assignment, writing, publication and credit are in
`collaborative-stories-writing`, notifications in `collaborative-stories-notifications` (both
`TODO` in the backlog). Nothing of them is built: no chapter count, no assignment table.

## Key behaviour

- **Sign-up window:** `isRegistrationOpen()` = status preview or active, settings row present, now
  before `registration_ends_at`. A missing settings row reads as closed. Gates the page and every write.
- **Deadline** is bounded by `active_ends_at` (not `active_starts_at` as Secret Gift), so sign-up may
  run into the active period. It is `bail|required`; no HTML `required` in the panel, because every
  type's panel is rendered (hidden) in the create form.
- **Roles:** routes `POST|PUT|DELETE /calendar/collaborative-story/{activity}/participants`, middleware
  `web, auth, compliant, role:user-confirmed` (non-confirmed/guest redirected). Controller then:
  type (404), `role_restrictions` (404), window (403), editing without a row (403).
- **Availability** is plain text (`required|string|max:1000`), stored raw, always printed escaped with
  `whitespace-pre-line`. A member's page loads only their own row; `participantsForManagers()` is the
  only method returning others' availability (one batched `getPublicProfiles()`, sorted by pseudonym;
  deactivated accounts, which have no public profile, are left out).
- **Base story (D1):** only a story whose sole author is the saving gestionnaire (« Une de mes
  histoires »), or a story the « Le Jardin » account co-authors (« Le Jardin »). Enforced in
  `CollaborativeStoryConfigService::saveSettings()` inside the activity transaction (a
  `ValidationException` rolls everything back), not in validation rules. The panel posts
  `story_source` (`garden` | `own`); only a *changed* story is checked against it. An unchanged story
  is kept without re-check, so a colleague's save or a later parameter change never drops it.
  `base_story_owner_id` records who made it acceptable (for the writing slice to re-check).
- **« Le Jardin »** is a site setting, not per activity: Config parameter
  `calendar.collaborative_story_garden_user_id` (INT user id, `0` = undefined, `ALL_ADMINS`). Not set →
  radio disabled and « Compte officiel du Jardin non défini. Demandez la création à un admin »
  (also refused on a forged post). Deactivated/deleted account → « désactivé ou n'existe plus ».
- **Activity page story block:** linked (`StoryPublicApi::canRead()`), *to be announced* (none or
  unreadable — the title never reaches the view), *no longer available* (deleted; sign-up unaffected).
- **Lifecycle:** `UserDeactivated`/`UserDeleted` delete the user's sign-ups; reactivation does not
  re-enrol. Activity deleted → settings and participants cascade; the story stays.

## Where the code lives

`CS/` = `app/Domains/Calendar/Private/Activities/CollaborativeStory/`.

| Concern | Path |
|---------|------|
| Registration, provider | `CS/CollaborativeStoryRegistration.php`, `CS/CollaborativeStoryServiceProvider.php` |
| Services | `CS/Services/CollaborativeStoryConfigService.php`, `…ParticipantService.php` |
| Controller / request / routes | `CS/Http/Controllers/…ParticipantController.php`, `CS/Http/Requests/SaveAvailabilityRequest.php`, `CS/Http/routes.php` |
| Listener | `CS/Listeners/RemoveParticipantOnUserRemoved.php` |
| Views | `CS/Resources/views/components/collaborative-story{,-config}.blade.php`, `CS/View/Components/CollaborativeStoryComponent.php` |
| Lang | `CS/Resources/lang/fr/collaborative-story.php`; `Private/Resources/lang/fr/{activities,config}.php` |
| Tables | `calendar_collaborative_story_settings` (deadline, `base_story_id`, `base_story_owner_id`), `calendar_collaborative_story_participants` (unique activity+user); no FK to users/stories |
| Tests | `Calendar/Tests/Feature/CollaborativeStory/` (+ `helpers.php`) |
| E2E seed | `Calendar/Database/Seeders/E2eCollaborativeStorySeeder.php` (open, joined, closed, no story; `author` = « Le Jardin ») |
| Domain docs | `CS/README.md`, Calendar `README.md` / `AGENTS.md`, root `AGENTS.md` (« Four types ») |

## Extension points used

- `ActivityRegistrationInterface` (display/config components, `configRules()`, `persistConfig()`), registered in `CalendarServiceProvider`.
- Config parameter registry (the « Le Jardin » id). New deptrac edge `CalendarPrivate → ConfigPublic`.
- `activity-config-extras` stack for the participant list; Auth event bus for clean-up.

## Decisions worth remembering

- **D3 (try-out, supersedes A14 and the per-activity column):** « Le Jardin » is a site Config
  parameter; story chosen by radio. Stored as a **user id**, not a slug: a freed slug could be claimed
  by another member who would become « Le Jardin ». Cost: admins type a numeric id.
- The former rule "refuse changing the designation while a story depends on it" is gone with the
  per-activity designation. Only admins can set the parameter, which keeps D1 meaningful.
- Authorship is checked when the story is attached, not on each view.
- D2: chapter writers are credited in the existing author note, no per-chapter signature (writing slice).
- `garden_user_id` was removed by editing this unit's own migration (never shipped).

## Not done

- **Non-goals:** Discord publication, contacting writers off Discord, creating/sharing the « Le Jardin »
  account, public participant list, cap, structured availability, notifications.
- **Deferred slices:** [`collaborative-stories-writing`](../collaborative-stories-writing/00-request.md),
  [`collaborative-stories-notifications`](../collaborative-stories-notifications/00-request.md) (already in the backlog).
- **Not seen in a browser:** the « non défini » / « désactivé » panel states, private/deleted story
  warnings, the radios under the real dark-theme switch, error placement. PHP tests cover them.
- **Feature e2e spec deleted** (default), with `CollaborativeStoryActivityPage.ts` and the unused
  fixtures block; the seeder stays (`E2eSeederTest`). PHP feature tests cover the logic.
- **Known, left alone:** profile picker search input is white in dark theme (Profile, shared);
  other forms elsewhere use the nonexistent `bg-surface-read` class; no user-picker Config parameter
  type (hence the numeric id).
- `ActivityPage` `show.blade.php` badge row got `flex-wrap` (affects every activity type) to fix a 375 px overflow.
