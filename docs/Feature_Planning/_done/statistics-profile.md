# Statistics — per-user statistics on the profile

**Status:** DONE — 2026-12-25 · **Domain(s):** `Statistics` (reads from `Story`, `Comment`; registers in `Profile`, `Settings`)

## What it does

A « Statistiques » tab on a member's profile (« Mes statistiques » for the owner) shows six figures and two charts. Figures are **counted when the tab is opened**, from Story's and Comment's own data; nothing is stored per member, no event, no backfill. Four queries whatever the volume. The three old stored `user.*` definitions were removed.

## Key behaviour

- Figures are identical for every viewer, the owner included. Drafts, scheduled chapters and private stories never count, even for a viewer with access to them.
- **Counted chapter** = published, live chapter of a live `public`/`community` story. **Histoires** = such stories with ≥ 1 counted chapter, for every current co-author (role `author`; beta readers excluded). Each co-author gets full credit.
- Six figures, order: stories, chapters, words | comments written (roots), « Commentaires et réponses écrits » (roots + replies), comments received (roots by others, a null author excluded).
- Comment figures count only comments on counted chapters (same filter as the comments tab), so they never reveal hidden work. Series and headline figures come from the same filtered rows, so each series ends at its figure.
- Charts: two cumulative lines (written left, received right), ≤ 48 points, from the first day to today, accent colour of the seasonal theme. Past points can go down (they follow what counts now). Empty → « Aucune donnée disponible ».
- Annotations are not comments. An emptied-by-moderation comment still counts; a moderation-removed one (and its replies) does not.
- Lifecycle follows for free from the data: unpublish, make private, delete, deactivate/reactivate an author or commenter, co-author change; a deleted member's comments and stories (co-authored included) vanish.
- **Visibility** (`StatisticsTabVisibility`, no counting query), in order: guest no (URL → login) · owner yes · `moderator`/`admin`/`tech-admin` yes · not `user-confirmed` no · else yes unless the owner set `hide-statistics-tab`. Tab last (order 60, after fanart), never the default tab.
- `hide-statistics-tab` (bool, default off, Profile › privacy, « Masquer mes statistiques »). Independent of `hide-comments-section`, both ways.

## Where the code lives

| Concern | Path |
|---------|------|
| Story reads | `Story/Public/Api/StoryPublicApi.php` → `getVisibleChaptersByAuthor()`, `filterVisibleChapterIds()`; private query `ChapterService::countedChapters()`; `AuthoredChapterDto` |
| Comment reads | `CommentPublicApi::getDailyCountsByAuthor()`, `getDailyRootCountsOn()` (system reads: no `checkAccess()`); `CommentDailyCountDto` |
| Figures | `Statistics/Private/Services/MemberStatisticsService.php`, `Private/Support/MemberStatistics.php` |
| Tab | `Private/View/Components/ProfileTab.php` + `views/components/profile-tab.blade.php` (`data-statistics-profile-tab`, `data-test-id="stat-*"`) |
| Visibility / registration | `Public/Visibility/StatisticsTabVisibility.php`, `Public/Providers/StatisticsServiceProvider.php` |
| JS | `Private/Resources/js/charts.js` (+ `charts.test.js`) |
| Lang | `Private/Resources/lang/fr/profile.php`, `settings.php` |
| Tests | `Statistics/Tests/Feature/{MemberStatisticsService,StatisticsProfileTab,DeleteUserScopedStatisticsMigration}Test.php`, `Tests/helpers.php`; `Story/Tests/Feature/StoryPublicApiVisibleChaptersTest.php`; `Comment/Tests/Feature/DailyCommentCountsPublicApiTest.php` |
| Migration | `2026_12_26_100000_delete_user_scoped_statistics` (deletes `scope_type='user'` rows; `down()` restores nothing) |

## Extension points used

- Profile: `ProfileTabRegistry` tab `statistics`, order 60, `ProfileTabPrivacy`, with `ProfileTabVisibility`.
- Settings: boolean parameter registered in `booted()`, skipped if it already exists.
- Deptrac edges: `StatisticsPublic → ProfilePublic`, `StatisticsPublic → SettingsPublic`, `StatisticsTests → SettingsPublic` (from `Tests/helpers.php`).

## Decisions worth remembering

- **Count on read, not events** (chosen over delta snapshots and event-triggered rebuilds): the old per-user scheme needed events that don't exist (co-author change, deactivation, recipients) and a backfill. Flip only if figures are needed for many members at once; a cache in `forMember()` comes first. Do not "restore" `statistics:compute` for users.
- "Counted chapter" is defined once, in Story. Statistics combines ids; Comment knows nothing of publication.
- Old `UserTotal*` definitions deleted (two meanings of "a member's words" is a trap). `StoryContentDeltaCalculator` is now global-only. Global/admin figures still count drafts and private stories, so a member's figures do not add up to them.
- Staff bypass on the hidden tab matches comments and fanart tabs (quotes and following have none).
- `charts.js`: an empty `recent` set is treated as absent (a page without the range switch plots the full series); `var(--x)` colours are resolved to computed triplets at mount, only for single line charts; the x axis has `time.minUnit: 'day'`, `displayFormats.day: 'd MMM'` (French « 22 déc. ») so short histories are never labelled by hour.

## Plan vs code

No divergence of substance. Test-edge deptrac list in the plan was wider than needed; only `StatisticsTests → SettingsPublic` was added. A fix phase added missing §1.5 lifecycle tests, and a visual fix added the day-unit axis (not in the plan).

## Not done

- Non-goals: export, comparison to averages, goals, webhooks; story/chapter-level or reading statistics; comments on news; per-figure hiding, trend arrows, pie charts; any change to admin statistics or global figures (incl. their non-decrement on moderation deletion); dashboard counts, promotion criteria.
- Known accepted: a reply under a root whose writer is deactivated still counts for the replier; a member with tens of thousands of comments sends as many ids in one `IN` list.
- Known, not filed here: on mobile the selected tab is not scrolled into view in the strip (Profile).
- E2E: `e2e/tests/features/statistics-profile.spec.ts` and its page object were **deleted** at wrap; the PHP tests hold the rules, the browser-only facts (canvas drawing, accent colour, mobile layout) were verified and not kept as a core spec.
- Leftover: `WeeklyTimeSeriesTest` still seeds a hand-made `scope_type='user'` row to test the generic scope columns; no statistic uses scoping now.
