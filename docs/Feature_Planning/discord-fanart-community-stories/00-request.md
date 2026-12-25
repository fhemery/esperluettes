# Fanart — announce fanarts of community stories on Discord — request

*Written by the user. Free form, may be three lines. Everything below is
optional prompting, not a form to fill.*

## What I want

Image and audio fanarts are not sent to the Discord bot, so they are not
announced: the answer of `GET /api/discord/fanarts/pending` is empty.

- **Seen**: a published fanart (image or sound) whose uploader ticked
  « Partager sur Discord » is missing from the feed when its story has the
  `community` visibility.
- **By whom**: the Discord bot, and so the readers of the Discord server.
- **Expected**: fanarts of `community` stories are in the feed, exactly like
  those of `public` stories. Fanarts of `private` stories stay out.

It is fixed when:

- a ticked, published, not yet sent image on a community story is in the feed,
  and its signed `imageUrl` serves the image;
- the same goes for a sound on a published chapter of a community story, still
  without `imageUrl`;
- a fanart on a private story is not in the feed, and its signed image URL
  answers 404;
- the other conditions are unchanged: unticked, pending, already sent, deleted,
  or attached to an unpublished chapter still means not in the feed.

## Why

The form offers « Partager sur Discord » on community stories too, but ticking it
there does nothing and says nothing. The artists expect an announcement.

## Constraints or ideas I already have

- Fanarts of community stories already ticked and never sent are announced as
  well once this is deployed, even if they arrive all at once. No migration.
- Lead (from Claude, read in the code, not confirmed on production data):
  `FanartService::discordEligible()` keeps only the stories a guest can read,
  `filterReadableStoryIds(null, …)`, which means `public` only. It guards both the
  feed and the signed image route. `StorySummaryDto` (from
  `StoryPublicApi::getStoriesByIds()`) already carries `visibility`.
- `filterReadableStoryIds(null, …)` itself must keep its meaning (what a guest
  can read): the change belongs to the Fanart domain.
- `DiscordFeedTest` asserts today that community stories are excluded, for images
  and for sounds: those expectations change.
- `docs/Discord_Api_Usage.md` (Fanarts feed) and `app/Domains/Fanart/README.md`
  (Discord relay) say "public stories" and must follow.

## Explicitly out of scope

- Fanarts of private stories on Discord.
- The submission form: its checkbox, its default value and its wording.
- Who can read a community story or its fanarts on the site.
- The bot itself (separate repository).
