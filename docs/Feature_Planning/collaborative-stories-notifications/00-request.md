# Collaborative writing: notifications — request

*Last slice of `collaborative-stories-activities`. It needs `collaborative-stories-writing`, then `collaborative-stories-publication`, to ship first (`docs/Feature_Planning/<slug>/`, then `docs/Feature_Planning/_done/<slug>.md`). Written by the agent that split it, from the user's request and the refined spec.*

## What the earlier slices leave in place

A Calendar activity « Écriture collaborative » (`app/Domains/Calendar/Private/Activities/CollaborativeStory/`): members sign up with their availability; gestionnaires (moderator, admin, tech-admin) assign each chapter to one or more participants, the « plumes », with a writing deadline and a publication date. Plumes write in the activity page, one chapter after the other (`collaborative-stories-writing`). A scheduled command publishes each chapter at its date, and holds a chapter without text or without plume (`collaborative-stories-publication`); the account that authors the story can also publish by hand, earlier. All participants see the planning. Nobody is notified of any of this, except the story's authors and its readers through Story's and the reading list's existing notifications.

## What I want

**To plumes**
- assigned to a chapter, or unassigned;
- dates of their chapter changed;
- their writing window opens (the previous chapter has been published);
- a co-plume saved the text they share;
- their chapter is published.

**To gestionnaires**
- a chapter reached its publication date without text or without plume, and is held;
- a chapter is left without any plume, because an account was deactivated or deleted, or because the participant withdrew.

Readers already get the reading-list notification when a chapter is published.

## Why

From the original request: « J'ajoute à ça des notifications d'activité à destination des auteurices assignées pour les prévenir » and « Notifications : comme une histoire collaborative (i.e., savoir quand un co-auteur modifie etc.) ».

## Constraints or ideas I already have

- No chapter text, note or availability in a notification.
- Do not notify someone of their own action.
- Plumes are not notified of comments on their chapter (assumption from the first refinement).
- The notification group `calendar` exists: `QuoteContestServiceProvider` registers it. `CalendarPrivate → NotificationPublic` is already allowed by deptrac. See the `add-notification` skill.
- A chapter's first publication, by hand or by the schedule, is recorded in one place of the plugin (its publication service, called after commit). « Your chapter is published » and « your window opens » both follow from it; a removed chapter can also open the next window.
- A date-triggered notification is sent once, recorded by a timestamp column written in the same transaction, as in `calendar:quote-contest-notify`.
- The accounts that author the story already get Story's own notifications when a chapter is saved or published on schedule; check for duplicates when a gestionnaire or a plume is one of them.
- Related entry: `calendar-notifications` (activity state changes). It must target the members allowed on each activity; do not solve it here.

## Questions for REFINE

- Which gestionnaires are told: all moderators and admins, or only the one who created the activity (`created_by_user_id`)?
- Plumes may save often. Is a co-plume told of each save, or at most once in a given period?
- Is a reminder wanted before the writing deadline? The original request does not ask for one.

## Explicitly out of scope

- Discord publication by Hestia or a dedicated channel.
- Contacting participants outside the site; gestionnaires email them by hand.
