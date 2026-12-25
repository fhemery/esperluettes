# discord-fanart-community-stories — Fanart of community stories announced on Discord

Chore, one phase. Shipped: image and sound fanarts of `community` stories join the Discord pending feed, and their signed image URL serves, exactly like `public` stories.

## Rules now
- Eligible: fanart published, « Partager sur Discord » ticked, not yet sent, not deleted, story visibility `public` or `community`, on a story or a published chapter.
- `private` stories: out of the feed; signed image route answers 404.
- Sounds still carry no `imageUrl` (link-only items).
- No migration: community fanarts already ticked and never sent are announced all at once on deploy.

## Where
| What | Path |
|---|---|
| Eligibility (`discordEligible()`) — guards both feed and signed image route | `app/Domains/Fanart/Private/Services/FanartService.php` |
| Tests | `app/Domains/Fanart/Tests/Feature/DiscordFeedTest.php` |
| Docs | `docs/Discord_Api_Usage.md` (Fanarts feed), `app/Domains/Fanart/README.md` (Discord relay) |

## Decisions
- Filter uses `StoryPublicApi::getStoriesByIds()` + `StoryVisibility` (public|community) instead of `filterReadableStoryIds(null, …)`, which is a guest's readability (`public` only). `StoryAccessService` is untouched and keeps its meaning.
- Change stays in the Fanart domain; no new deptrac edge.

## Plan vs code
No spec/plan existed; code matches `00-request.md`.

## Not done
- Non-goals: private stories on Discord; the submission form (checkbox, default, wording); who reads community stories on site; the bot (separate repo).
- Known gap: the unpublished-chapter exclusion is only tested with a chapter that does not exist.
- No e2e specs were left in `e2e/tests/features/`.
