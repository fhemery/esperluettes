# Collaborative Story (*Écriture collaborative*)

A story written by several members. This slice covers what comes before the
writing: a gestionnaire creates the activity, optionally attaches a base story,
and confirmed members sign up with free-text availability until a deadline.
Chapter assignment, the writing form and notifications are not built yet.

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

The base story is optional. It may only be a story whose sole author is the
managing gestionnaire, or a story authored by the account designated as
« Le Jardin » on the activity (`garden_user_id`). Only admins and tech-admins
may set, change or remove that designation.

Both rules live in `CollaborativeStoryConfigService::saveSettings()`, not in the
panel or in validation rules, because they need the stored row, the actor and
the new values together. It throws a `ValidationException` inside the activity's
transaction, so a refusal saves nothing. `base_story_owner_id` records which
account made the story acceptable; changing the designation re-checks a story
that depended on the former account.

Authorship is checked when the story is attached, not on each view. On the
activity page the story shows as linked (the viewer may read it), *to be
announced* (none attached, or private to this viewer — the title is never sent
to the view) or *no longer available* (deleted).

## Tables

`calendar_collaborative_story_settings` (one row per activity: deadline,
`garden_user_id`, `base_story_id`, `base_story_owner_id`) and
`calendar_collaborative_story_participants` (unique on activity and user). No
foreign key to `users` or `stories`.
