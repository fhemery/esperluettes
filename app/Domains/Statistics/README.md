# Statistics Domain

Centralized infrastructure for computing, storing, and displaying aggregate metrics across the platform. Statistics are **precomputed asynchronously** from domain events so page loads never run expensive counts or aggregations. The domain owns both computation and display: other domains embed Blade components rather than calling a public API.

**Two halves.** Global figures are precomputed from events (below). A member's own figures, shown on the profile's *Statistiques* tab, are **counted on read** by `MemberStatisticsService` and stored nowhere (see "Member statistics"). The older per-user definitions `UserTotalStories`, `UserTotalChapters` and `UserTotalWords` are still computed but read by nothing, and count differently from the tab.

**Open risks.** `DECIMAL(20,4)` may be overkill for counts (`BIGINT` would do), and recompute assumes today's event payloads — there is no answer for backfilling across a changed event shape.

## Purpose and scope

**In scope:**
- Registering extensible statistic types via the `StatisticDefinition` contract
- Storing current values (`statistic_snapshots`) and historical data (`statistic_time_series`)
- Incremental updates driven by domain events, with full recompute/backfill via event replay
- Admin statistics page (`/admin/statistics`) for global metrics
- Reusable display components (`x-statistics::*`) embeddable by other domains (e.g. Profile)
- The *Statistiques* profile tab: a member's figures counted on read, its visibility rule and the `hide-statistics-tab` preference

**Out of scope:**
- A `StatisticsPublicApi` for other domains to query values — display is delegated to Blade components
- On-demand computation of the **global** figures at request time (member figures are the one exception, see "Member statistics")
- Per-entity statistics beyond what is explicitly defined (story-level stats are future work)

## Key concepts

### Statistic keys and scopes

Each statistic has a stable string key following `{scope}.{metric}` (e.g. `global.total_users`, `user.total_words`). A **scope** identifies who or what the value applies to:

| Scope type | `scope_id` | Example |
|------------|------------|---------|
| `global` | `null` | Platform-wide totals |
| `user` | user ID | Per-author metrics |

Additional scope types (e.g. `story`) are supported by the schema but not yet used in Phase 1.

### Snapshots vs time-series

- **Snapshots** hold the current computed value for a `(statistic_key, scope_type, scope_id)` tuple.
- **Time-series** hold daily data points with optional `cumulative_value` for charting trends.

Time-series rows are created lazily: a user's stats only exist once an event affecting that user has been processed (or after an explicit recompute). Missing data is represented as `null`; UI components render a placeholder (`—`) rather than zero.

### StatisticDefinition plugin pattern

Each metric is a class implementing `StatisticDefinition`. The class declares:

- Its key, scope type, and human label
- Which domain events it listens to (`listensTo()`)
- Whether it maintains time-series history
- How to apply incremental deltas from an event (`computeDelta()`)
- How to rebuild from scratch (`recompute()`)

New statistics are registered in `StatisticsServiceProvider::registerStatistics()`. The registry builds an event → statistics index used by the update listener.

### Incremental updates vs full recompute

**Incremental (normal path):** When a domain emits an event, `UpdateStatisticsOnEvent` (queued) calls `StatisticComputeService::applyDelta()`. Each affected definition returns `[scopeId => delta]` pairs; snapshots and daily time-series rows are incremented, then cumulative values are recalculated.

**Full recompute:** `php artisan statistics:compute {key}` calls `recompute()` on the definition. The typical flow clears existing snapshot and time-series rows for the scope, replays stored events from the Events domain in chronological order, and rebuilds both tables. This is the same mechanism used for initial backfill after deployment. Exception: `global.total_quotes` does not replay events (past quote deletions were never recorded, and stored events may be pruned); it applies `QuotePublicApi::getDailyNetChanges()` day by day. After such a rebuild, hard-deleted quotes (deleted by their reader, or with their user) are missing from history — creation and removal both — while the snapshot stays right. A new deployment must run `statistics:compute global.total_quotes` once, or the key holds only post-deploy deltas.

### Chart display and resampling

Raw time-series data is stored at **daily** granularity. Charts do not plot every daily point directly — `StatisticQueryService::getChartTimeSeries()` passes daily points through `TimeSeriesResampler`, which buckets them into at most 48 evenly spaced points over the selected date range. Charts are rendered with Chart.js (bundled via Vite in `Private/Resources/js/charts.js`), mounted through `data-statistics-line-chart` attributes rather than inline Alpine components.

Charts also have a **weekly** view. `StatisticQueryService::getWeeklyTimeSeries()` passes *all* stored daily deltas (not just the ones in the chart's `from`/`to` range) through `WeeklyAggregator`: one point per calendar week (Monday → Sunday, app timezone) from the week of the first-ever data point to the week containing today, net value (may be negative), no gaps, the current partial week included as the last point. So weekly bars can span more history than the cumulative line for the same statistic. The chart components ship it next to the cumulative data — `data-weekly-points` on line charts, `weeklyPoints` per series on multi-line charts — with the tooltip strings in `data-options`. On the admin page, `charts.js` listens to the `statistics-graph-mode` segmented control (`segmented-control-change`, initial value read from its `data-value`) and destroys and re-creates every mounted chart in the chosen mode, hidden tabs included: bars per week (stacked for the comment breakdown), the current week lighter. A chart with no weekly payload stays cumulative. The choice is kept per browser in `localStorage` (`statistics.admin.graph-mode`).

A second page-level switch, the **time range** (`statistics-time-range`, *12 derniers mois* default | *Depuis le début*, `localStorage` key `statistics.admin.time-range`, unknown value falls back to 12 months), applies to every chart in both modes without a reload. The components embed both variants: the existing keys (`points`, `weeklyPoints`, `rangeMin/Max`) are the full history, the `recent*` ones (`recentPoints`, `recentWeeklyPoints`, `recentRangeMin/Max`; `data-recent-points` / `data-recent-weekly-points` on line charts) cover `now()->subMonths(12)->startOfDay()` onward. Recent cumulative series start at the real level on the start day (not 0), resampled to 48 points across the 12 months; recent weekly series keep the weeks overlapping the range. A metric silent in the range draws a flat line / zero bars, not the empty state (which still tests the full series). Number tiles ignore the range. `charts.js` tracks mode and range independently and falls back to the full set when a payload has no `recentPoints`.

## Architecture decisions

### No public API

Unlike Notification or Comment, Statistics deliberately exposes **no query API** to other domains. Consumers embed self-contained Blade components that resolve `StatisticQueryService` internally. This keeps aggregation logic and null-handling centralized and prevents other domains from duplicating statistic keys or scope rules.

### Event-driven, not poll-driven

Counts are maintained incrementally from domain events (`UserRegistered`, `ChapterCreated`, `CommentPosted`, etc.) rather than by querying source tables on each page view. Full recomputes replay the Events domain audit log, so statistics stay consistent with historical activity even when incremental updates were missed.

### Multi-author story metrics

Chapter and word counts for user-scoped statistics attribute deltas to **all authors** of a story (via `StoryPublicApi::getAuthorIds()`). A co-authored story increments each author's stats equally. Global-scoped variants aggregate a single platform-wide delta.

### Queued listener

`UpdateStatisticsOnEvent` implements `ShouldQueue`, so statistic updates run asynchronously and do not block the HTTP request that emitted the event. Ensure a queue worker is running in environments where stats must stay current.

## Statistic catalogue (Phase 1)

### Global statistics (admin page)

| Key | Events | Status |
|-----|--------|--------|
| `global.total_users` | `Auth.UserRegistered`, `Auth.UserDeleted` | Implemented |
| `global.total_stories` | `Story.StoryCreated`, `Story.StoryDeleted` | Planned |
| `global.total_chapters` | `Story.ChapterCreated`, `Story.ChapterDeleted`, `Story.StoryDeleted` | Planned |
| `global.total_words` | `Story.ChapterCreated`, `Story.ChapterDeleted`, `Story.ChapterUpdated`, `Story.StoryDeleted` | Planned |
| `global.total_comments` | `Comment.Posted` | Planned |
| `global.total_root_comments` | `Comment.Posted` (root only) | Planned |
| `global.total_quotes` | `Quote.ChapterPassageQuoted`, `Quote.ChapterPassageQuoteDeleted`, `Quote.UserQuotesRemoved`, `Quote.UserQuotesRestored` | Implemented |

### Per-user statistics

| Key | Events | Display | Status |
|-----|--------|---------|--------|
| `user.total_stories` | `Story.StoryCreated`, `Story.StoryDeleted` | None (unused) | Implemented |
| `user.total_chapters` | Chapter/story lifecycle events | None (unused) | Implemented |
| `user.total_words` | Chapter/story lifecycle events | None (unused) | Implemented |

These count drafts and private stories and credit a story to its creator only; the profile tab does not read them (see "Member statistics"). No per-user comment definition exists: the tab counts comments on read.

## Display components

Components live under `Private/Resources/views/components/` and are registered with the `statistics::` namespace:

| Component | Purpose |
|-----------|---------|
| `x-statistics::digit` | Formatted number display (`number` or `compact` format); shows `—` for null |
| `x-statistics::line-chart` | Time-series line chart (Chart.js); empty state when no data |
| `x-statistics::stat-card` | Digit + expandable inline chart for a single statistic key |
| `x-statistics::profile-tab` | Class component: a member's *Statistiques* profile tab (prop `ownerUserId`) |

Additional admin-specific components (`stat-summary`, `stat-widget`, `comment-summary`, etc.) are used by the admin page only.

Admin page: `/admin/statistics` (roles: `admin`, `tech-admin`), registered in `AdminNavigationRegistry`.

## Adding a new statistic

1. Create a class implementing `StatisticDefinition` in `Private/Definitions/{Global|User}/`.
2. Declare `listensTo()` using event **name strings** (e.g. `UserRegistered::name()`).
3. Implement `computeDelta()` returning `[scopeId => delta]` or `null` when the event is irrelevant.
4. Implement `recompute()` — use the `RecomputesStatisticFromEvents` trait when replay-from-events is sufficient; delegate delta logic to a support class (see `StoryContentDeltaCalculator`, `CommentDeltaCalculator`) when multiple statistics share event parsing rules. A statistic may instead rebuild from its owner's public API when stored events are incomplete (see `TotalQuotesStatistic`).
5. Register the class in `StatisticsServiceProvider::registerStatistics()`.
6. If the statistic listens to new event types, add them to `registerEventListeners()` in the same provider.
7. Backfill: `./vendor/bin/sail artisan statistics:compute {key}` (add `--scope-id=` for user-scoped stats).

## Cross-domain delegation

| Concern | Delegated to | Why |
|---------|--------------|-----|
| Event emission and replay | **Events** (`EventBus`, `EventPublicApi`) | Single audit log; statistics rebuild by replaying stored events |
| Author resolution for story metrics | **Story** (`StoryPublicApi::getAuthorIds()`) | Statistics must not query Story tables directly |
| Comment counting rules | **Comment** events (`CommentPosted`) | Delta logic uses event payload, not Comment models |
| User lifecycle counts | **Auth** events (`UserRegistered`, `UserDeleted`) | User table is owned by Auth |
| Quote counts | **Quote** events (incl. count-carrying `UserQuotesRemoved` / `UserQuotesRestored`) and `QuotePublicApi::getDailyNetChanges()` for recompute | Quote counts affected rows inside its own lifecycle listeners, so Statistics never listens to Auth for quotes nor races Quote's cascade |
| Admin navigation | **Administration** (`AdminNavigationRegistry`) | Consistent admin panel structure |

Statistics tables have **no foreign keys** to `users`, stories, or other cross-domain tables. Scope IDs are plain integers; orphaned rows after entity deletion are acceptable and corrected on the next recompute.

## Member statistics (profile tab)

The *Statistiques* profile tab (key `statistics`, order 60, last in the strip, label « Mes statistiques » on one's own profile) shows six figures: stories, chapters, words, root comments written, comments and replies written, root comments received. Component: `x-statistics::profile-tab` (`Private/View/Components/ProfileTab`), registered in `ProfileTabRegistry`.

**Counted on read, not stored.** `MemberStatisticsService::forMember()` combines Story's counted chapters (published, in a public or community story, current co-authors only) with Comment's daily counts: four indexed queries per tab view, whatever the volume. Keeping stored per-member values truthful would need events that do not exist (co-author changes, deactivation, comment recipients) and a fan-out to every commenter of a story on each visibility change; counting on read is always right and needs no backfill. Revisit — a cache inside `forMember()` first — if member figures must be shown for many members at once, ranked, or the tab becomes slow. Drafts, scheduled chapters and private stories never count, whoever looks; comment figures use the same filter. The figures are the same for every viewer.

**Visibility** (`Public/Visibility/StatisticsTabVisibility`, the only enforcement point, applied by Profile to both the strip and the URL): guest no (redirected to login); owner yes; `moderator`, `admin`, `tech-admin` yes even when hidden; otherwise `user-confirmed` only, unless the owner turned on the preference.

**Preference** `hide-statistics-tab` (boolean, default false, true = hidden), in Profile's settings tab, `privacy` section, order 50, registered once the app is booted. It is independent of `hide-comments-section`: hiding the comments tab leaves the comment figures shown, and vice versa. The owner gets Profile's usual visibility indicator.

Global admin statistics remain visible to administrators regardless.

## Console commands

```bash
# Recompute one statistic (optionally for a specific user scope)
./vendor/bin/sail artisan statistics:compute global.total_users
./vendor/bin/sail artisan statistics:compute user.total_words --scope-id=123
```

## Testing

Domain test helpers in `Tests/helpers.php` provide `getStatisticValue()`, `getTimeSeriesValue()`, `backfillStatistic()`, `resetStatistics()`, and `recomputeStatistic()` for feature and unit tests.

`Database/Seeders/E2eStatisticsSeeder` seeds fixed weekly net deltas (six weeks per global metric, including a zero week and a negative week) for the admin statistics page in the E2E environment, mirrored in `e2e/support/fixtures.ts` (`STATISTICS`), plus a single +5000 `global.total_words` point twenty months ago (`STATISTICS.oldWords`) so the two time ranges differ. It writes `statistic_time_series`/`statistic_snapshots` rows directly — no domain events are fired — so the fixture data never ages relative to "now".
