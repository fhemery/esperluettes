# Statistics — per-user statistics on the profile — context

> The task's single working file. Every agent reads **§0 Handoff first**, then
> only the sections it needs, and writes its own section plus one Handoff entry
> before it finishes. WRAP compacts the whole thing into `README.md` and the
> folder is archived (see `.agents/loop/README.md`).
>
> A section still reading `_Not written yet._` has not been done — that is how
> `/continue-task` knows where the task stands.

**Complexity:** 4 /5 · **Mode:** interactive

## 0. Handoff

### REFINE → DESIGN+PLAN (2026-12-25)

- Three blocking questions asked and answered, plus two follow-ups (§4, D1–D5). Likeliest to be reversed: A9 (staff bypass; only the comments tab has it today), A13 (a story needs a published chapter to count), A14 (same visibility filter on comment figures).
- Existing `user.*` definitions do not match the spec (§1.4 "Existing definitions"). Their calculator is shared with the global figures, which must not change.
- Trap: `statistics:compute <user key>` without `--scope-id` clears only null-scope rows and adds on top of existing values. Read in code, not run.
- Trap: events alone cannot rebuild truthful values. No comment event on user deactivation or deletion, no Story event on co-author change, Statistics ignores `CommentDeletedByModeration`, `CommentPosted` names no recipient. `TotalQuotesStatistic` shows the precedent: rebuild from the owning domain's data.

### DESIGN+PLAN → BUILD (2026-12-25)

- The figures are **counted when the tab is opened**, not stored (§2.7 #1, A15). The REFINE traps above are therefore moot: no event, no backfill, no `statistics:compute`. Do not "restore" them. This departs from the domain's README, which phase 3 updates.
- §1 was reviewed against the code. Corrected: the Fanart tab already gives staff the same bypass (A9 wrong, see A16); Fanart is now the last tab, order 55 (A12, see A17); effects of a member's deactivation or deletion on their stories, and of moderation on replies (§1.5).
- Riskiest: phase 1. Its filter alone keeps drafts and private stories out of every figure.
- Verified: `statistics:compute <user key>` without `--scope-id` does double-count (`clearData(null)` becomes `whereNull('scope_id')`, then per-user rows are incremented on top). Phase 5 removes the only definitions it affects.
- Verified trap for phase 4: `line-chart` without a `recent` prop emits `data-recent-points='[]'`, and `charts.js` defaults to the "recent" range on a page without the range switch, so the chart would be blank.
- Complexity 4, five phases, no split: phases 1 and 2 show nothing by themselves.

### BUILD phase 1 → next (2026-12-25)

- The two Comment reads are system reads: unlike most of `CommentPublicApi`, they skip `checkAccess()` and need no logged-in user. Phase 2 can call them from a profile visited by anyone the tab allows.
- `getDailyCountsByAuthor()` returns rows ordered by day then entity id. `getDailyRootCountsOn()` returns days in ascending order, with no zero days.
- Annotations live in `comment_annotations`, not `comments`, so A20 needed no filter.
- The chapter comment policy allows one root comment per member per chapter. Fixtures that give a member two roots on one chapter get "Comment not allowed".
- Extra test `never loads chapter content` (query log) proves the "no `content`/`content_blocks`" acceptance.

### BUILD phase 2 → next (2026-12-25)

- `MemberStatisticsService::forMember()` makes exactly 4 queries: chapters, received per day, written per day, filter of the commented chapter ids. `MemberStatistics` and the service are in `Private/Support` and `Private/Services`.
- Authors cannot post root comments on their own chapters (policy), so tests that need an own root re-author a comment by update. Series run from the first day to today (or to the last day if later), 48 buckets, cumulative.

### BUILD phase 3 → next (2026-12-25)

- Deptrac reported one test edge only: `StatisticsTests → SettingsPublic` (from `Tests/helpers.php`, which deptrac does analyse because it declares functions). `ProfilePublic` and `CommentPublic` were not needed by the tests and were not added.
- The tab's test helpers (`statisticsTabUrl`, `hideStatisticsTab`, `statisticsFigure`, `statisticsStripKeys`, `seedStatisticsAuthor`) are in `Tests/helpers.php`; phase 4 can reuse them.
- Test traps: `alice()`/`bob()`… register through the form and log out, so create users before `actingAs()`. Settings memoises values per user in a service the test app keeps across requests: a setting changed after a first request on the same owner is not seen; use another owner.
- The figures render through `x-statistics::digit` with `data-raw-value`; tests read that attribute, not the formatted text. The component has no chart yet: phase 4 adds them below the figures grid in `profile-tab.blade.php`.
- The phase-3 test asserts `assertDontSee('Total commentaires')`, so that string survives in `app/Domains/Statistics` in that test file only.

### BUILD phase 4 → next (2026-12-25)

- `resolveCssVars()` is applied in `mountLineChartContainer()` only (via `resolveColorOptions`); multi-line charts are untouched. The empty-recent-set rule uses `?.length` for both `recentPoints` and each series item.
- The chart wrapper gets `role="img"` and `aria-label` through `line-chart`'s `$attributes` (null when the series is empty, so Blade omits them); `line-chart.blade.php` is unchanged.
- `charts.js` is loaded with `@once` + `@push('scripts')` from the component; it mounts itself on load. Only VERIFY sees the drawn charts.

### BUILD phase 5 → next (2026-12-25)

- `StoryContentDeltaCalculator` no longer takes `StoryPublicApi`; `StoryPublicApi::getAuthorIds()` is not used by Statistics any more. The `StatisticsPrivate → StoryPublic` edge stays, used by `MemberStatisticsService`.
- `WeeklyTimeSeriesTest` still seeds a `scope_type = 'user'` row by hand to prove the query filters on scope; it tests the generic columns, not a removed definition, so it was left alone.
- Release: the migration `2026_12_26_100000_delete_user_scoped_statistics` deletes the rows; its `down()` restores nothing.

### VERIFY (specs) → WRAP (2026-12-25)

- Spec `e2e/tests/features/statistics-profile.spec.ts` (page object `e2e/pages/ProfileStatisticsPage.ts`), 12 passing runs. Covers §3.2 rows: charts drawn (canvas recorder), accent colour in two seasons light/dark (autumn default, winter light, summer dark), desktop 2×3 figures and charts side by side, mobile 390 px no overflow / charts stacked / tab reachable. Delete at WRAP.
- Left to PHP tests (not browser): visibility, preference, redirects, figures, private story, empty-state zeros (`StatisticsProfileTabTest`, `MemberStatisticsServiceTest`). Admin page: core specs `admin-statistics*`.
- Not automated: « dates readable » and « last point equals the figure » (canvas text/values), eyeball. On mobile the selected tab is not scrolled into view in the strip (reachable by scrolling only).

## 1. Functional spec

> REFINE. **What** the feature does, never **how**. Everything here is either
> confirmed by the user or a recorded assumption (§4).

### 1.1 Overview

A "Statistiques" tab on a member's profile shows how much they have written and their comment activity. Confirmed users can see it unless the member hides it in their preferences. The Statistics domain already computes part of this and displays none of it.

### 1.2 Vocabulary

| Term | Meaning |
|------|---------|
| Statistiques | The new profile tab |
| Visible story | A story with public or community visibility (never private) |
| Counted chapter | A published chapter of a visible story |
| Histoires | Visible stories with at least one counted chapter, authored or co-authored by the member |
| Chapitres / Mots | Counted chapters of those stories, and their words |
| Commentaires écrits | Root comments the member posted on counted chapters |
| Commentaires et réponses écrits | Root comments and replies the member posted on counted chapters |
| Commentaires reçus | Root comments posted by others on counted chapters of the member's stories |
| Masquer mes statistiques | The preference that hides the tab from others |

### 1.3 Roles & visibility

| Role | Can see | Can do |
|------|---------|--------|
| Guest | No tab; the direct URL invites them to log in | Nothing |
| `user` (non-confirmed) | Their own tab only | Read, set the preference |
| `user-confirmed` | Their own tab, and every member's tab that is not hidden | Read, set the preference |
| Author / co-author of the target | N/A: the target is a member | N/A |
| Moderator | Every member's tab, hidden or not (A9) | Read |
| Admin / tech admin | Same as moderator (A9) | Read |

The figures are the same for every viewer, the member included.

### 1.4 Functional requirements

#### Reading statistics
1. A viewer allowed by §1.3 finds the "Statistiques" tab on the profile, last in the strip.
2. The tab shows six figures, on desktop in two rows of three: stories, chapters, words; then comments written, comments and replies written, comments received (D6, D8).
3. Below them, it shows how comments written (left) and comments received (right) evolved over time (A8), in the accent colour of the seasonal theme (D7).
4. A member with no activity sees zeros; an empty chart shows "Aucune donnée disponible". The tab is shown even when empty.
5. A viewer not allowed gets no tab; the direct URL behaves as for other profile tabs (guest: log in; otherwise back to the default tab).

#### Hiding statistics
1. In the profile privacy preferences, the member can turn on "Masquer mes statistiques". It is off by default.
2. When on, the tab is visible only to the member and to staff (A9). It takes effect immediately.
3. On their own tab, the member sees whether it is visible to others, with a link to the preference, as on the other hideable tabs.
4. It is independent of "Cacher l'onglet commentaire": hiding the comments tab leaves the comment figures visible in statistics, and hiding statistics leaves the comments tab unchanged.

#### Accuracy
1. Figures include activity from before the release, for every existing member.
2. Figures follow later activity without any manual action (a short delay is acceptable).
3. Figures describe what counts now, not a lifetime tally (A4).
4. Drafts, scheduled chapters and private stories never count, whoever is looking, including a viewer who has access to the private story.

#### Existing definitions
The three existing per-user definitions do not count this way:

| Figure | Today | Must become |
|--------|-------|-------------|
| Stories | Every story created, any visibility, with or without chapters; credited to its creator only | Histoires as in §1.2, for every current co-author |
| Chapters | Every chapter, drafts and private stories included | Counted chapters only |
| Words | Words of every chapter, drafts and private stories included | Words of counted chapters only |

None of them reacts to publication or visibility changes. The global figures and the admin page keep counting everything, drafts and private stories included; the admin page shows no per-user figure, so it does not change. A member's figures therefore do not add up to the global ones.

### 1.5 Lifecycle

| Event | Effect |
|-------|--------|
| Chapter published (at once or on schedule) | The chapter, its words and its comments start counting; the story too if it was its first |
| Chapter unpublished, by the author or moderation | All of these stop counting; the story too if no published chapter remains |
| Story made private, by the author or moderation | The story, its chapters, words and comments stop counting, for authors and commenters |
| Story made public or community again | They count again |
| Story switches between public and community | No change |
| Chapter or story deleted | Stops counting, comments included |
| Chapter edited | Word count follows |
| Comment removed by moderation | No longer counted, for writer and recipient; its replies are removed with it, so they stop counting for their writers |
| Comment emptied by moderation | Still counted |
| Co-author added or removed | Figures follow current authorship |
| Member deactivated | Their comments leave other members' "received" figures; their stories with no other active author disappear, so comments on them stop counting for commenters; their profile follows existing behaviour |
| Member reactivated | Those comments and stories count again |
| Member deleted | Their statistics are removed; their comments no longer count for others; all their stories, co-authored ones included, are deleted (existing behaviour), so co-authors and commenters lose them |

The evolution charts follow the same rules: they show the posting dates of the comments that count today, so past points can go down.

### 1.6 Cross-cutting concerns

| Concern | Decision |
|---------|----------|
| Roles | Confirmed users see others' tabs; non-confirmed users see only their own (§1.3) |
| Visibility / privacy | Published content in visible stories only; comment figures shown even when the comments tab is hidden |
| Settings | One new preference, "Masquer mes statistiques", off by default |
| Notifications | N/A: passive display |
| Domain events | No new user-facing event required; publication and visibility changes already emit events; co-author changes do not. DESIGN decides how values stay accurate |
| Statistics | This is the feature; global figures unchanged |
| Moderation | N/A: no user-written content |
| Lifecycle / cascade | §1.5 |
| Media | N/A |
| Search | N/A |
| i18n | French only; five comment keys already exist in Statistics, one reworded (D8); tab, content figures and preference labels to add |
| Mobile | Figures in one or two columns, charts stacked and within the screen width, tab reachable in the strip |
| Accessibility | Every figure has a text label; no information carried by chart colour alone |

### 1.7 Out of scope

- Export, comparison to averages, user-defined goals, webhooks (request).
- Story-level or chapter-level statistics, reading statistics, reading list size.
- Comments on news or anything other than story chapters; annotations and their replies (they are not comments).
- Per-figure hiding, trend arrows, pie charts, data tables.
- Any change to the admin statistics page or to global figures, including their existing non-decrement on moderation deletion.
- Any change to the dashboard counts, the promotion criteria, or the visibility of the other profile tabs.

### 1.8 Open questions

None, blocking or non-blocking.

## 2. Architecture

### 2.1 Domain placement

| Domain | Role |
|--------|------|
| Statistics | Owns the feature: combines the counts, the tab, its visibility rule, the preference, the display |
| Story | Direct call: two new reads on `StoryPublicApi`. Owns the definition of "counted chapter" (§1.2) |
| Comment | Direct call: two new reads on `CommentPublicApi`. Knows nothing of publication or privacy |
| Profile, Settings | Unchanged; existing registries used (`ProfileTabRegistry`, `SettingsPublicApi`) |

### 2.2 Data model

No new table or column. Figures are derived on read, so every row of §1.5 follows from the state of Story's and Comment's tables: soft or hard deletion, status, visibility, authorship. `author_id` is nulled when a member is deleted; a null author is not "another member" and is excluded from "received".

Existing indexes cover the queries: `story_collaborators (user_id, role)`, `story_chapters.story_id`, `comments.author_id`, `comments.commentable_id`.

`statistic_snapshots` and `statistic_time_series` hold global figures only from now on; their `scope_type = 'user'` rows are deleted (A18).

### 2.3 PHP architecture

**Story**, one shared private query (published, live chapter, in a live public or community story):

```php
/** @return AuthoredChapterDto[]  counted chapters of the stories $userId currently (co-)authors */
StoryPublicApi::getVisibleChaptersByAuthor(int $userId): array
/** @param int[] $chapterIds  @return int[]  those that are counted chapters */
StoryPublicApi::filterVisibleChapterIds(array $chapterIds): array

final readonly class AuthoredChapterDto { int $id; int $storyId; int $wordCount; }
```

"Author" is the collaborator role `author`; beta readers are not authors. Chapter content is never loaded.

**Comment**, soft-deleted comments excluded, days as `Y-m-d` from `created_at` (UTC, as `QuotePublicApi::getDailyNetChanges()`):

```php
/** @return CommentDailyCountDto[]  one per entity and day, ascending by day */
CommentPublicApi::getDailyCountsByAuthor(string $entityType, int $authorId): array
/** @param int[] $entityIds  @return array<string, int>  day => root comments by anyone but $excludedAuthorId */
CommentPublicApi::getDailyRootCountsOn(string $entityType, array $entityIds, int $excludedAuthorId): array

final readonly class CommentDailyCountDto { int $entityId; string $day; int $roots; int $total; }
```

**Statistics**

```php
MemberStatisticsService::forMember(int $userId): MemberStatistics

final readonly class MemberStatistics {
    int $stories; int $chapters; int $words;
    int $rootCommentsWritten; int $totalCommentsWritten; int $rootCommentsReceived;
    /** @var TimeSeriesPoint[] */ array $writtenSeries;   // roots written, resampled, [] when none
    /** @var TimeSeriesPoint[] */ array $receivedSeries;
}
```

One pass: authored chapters → received by day; written by entity and day → filter the entities through Story. Four queries whatever the volume. The headline figures are the sums of the series' source, so they cannot disagree with the charts. The service takes no viewer: the figures are the same for everyone (§1.3).

**Visibility.** `StatisticsTabVisibility implements ProfileTabVisibility` is the only enforcement point; `ProfileController` applies it to both the strip and the URL. Order of the rule: guest no; owner yes; staff (`moderator`, `admin`, `tech-admin`) yes; not `user-confirmed` no; else yes unless the preference is on. It runs no counting query.

**Preference.** `hide-statistics-tab`, boolean, default false, true means hidden; Profile's tab `profile`, section `privacy`, registered by Statistics once the app is booted.

No event, listener, route, controller or form request.

### 2.4 Frontend

Class component `<x-statistics::profile-tab :owner-user-id>`, Blade only. Reuses `x-statistics::digit` for the six figures and `x-statistics::line-chart` (cumulative) for the two charts, with the existing `charts.js` bundle. The charts carry a visible heading and a text alternative giving the current total.

Layout (D6): a figures grid of three columns on desktop, one or two on mobile; below it a charts grid of two columns on desktop, one on mobile. Source order is reading order: stories, chapters, words, comments written, comments and replies written, comments received; written chart, received chart.

Chart colour (D7): the tab passes theme colours through `line-chart`'s existing `color` and `backgroundColor` props, as `rgb(var(--color-accent))` and `rgba(var(--color-accent), 0.1)`. A canvas cannot resolve CSS variables, so `charts.js` replaces each `var(--name)` with its computed triplet when it mounts a line chart. Season and appearance are attributes of `<html>` rendered by the server, so the value read at mount is right for every season, light and dark. The component's default colours do not change, so neither do the admin charts.

`charts.js` must treat an empty "recent" set as absent, so that a page without the range switch plots the full series, as the README already claims.

### 2.5 Deptrac

- `StatisticsPublic → ProfilePublic`: registers a profile tab.
- `StatisticsPublic → SettingsPublic`: registers and reads the preference.
- `StatisticsTests → ProfilePublic`, `SettingsPublic`, `CommentPublic`: only those the tests need.

`StatisticsPrivate → StoryPublic` and `CommentPublic` exist. No cycle: neither Profile nor Settings knows Statistics.

### 2.6 Testing strategy

Integration tests throughout: API tests in Story and Comment, lifecycle tests on the service in Statistics with real stories and comments, tab tests through the profile route per role. Vitest for the `charts.js` range fallback. Only VERIFY sees the drawn charts, mobile layout and tab strip.

### 2.7 Tradeoffs locked

| # | Question | Options considered | Chosen | Why / what would flip it |
|---|----------|--------------------|--------|--------------------------|
| 1 | How are figures kept accurate? | (a) event deltas on snapshots; (b) events that trigger a per-member rebuild of snapshots; (c) counting on read | (c) | (a) needs new events for co-authors, deactivation and recipients, plus a delta for every row of §1.5. (b) needs all the data reads of (c), then listeners, fan-out to every commenter of a story, and a backfill. (c) is always right and needs neither. The tab is opened one member at a time and costs four indexed queries. Flip if the figures must be shown for many members at once or ranked, or if the tab becomes measurably slow; a cache in `forMember()` comes first |
| 2 | Where is "counted chapter" defined? | Statistics filters Story's DTOs; Story answers directly | Story | The privacy rule stays with its owner, in one query |
| 3 | Who joins comments with chapters? | Comment asks a policy; Statistics combines ids | Statistics | Comment stays unaware of publication. Cost: a list of ids per member; fine for thousands |
| 4 | The three old definitions | Keep; rewrite; remove | Remove | Two meanings of "a member's words" is a trap, and nothing reads them |
| 5 | Expose member figures to other domains? | `StatisticsPublicApi`; component only | Component only | The domain's existing rule; no other consumer |

### 2.8 Risks acknowledged

- A member with tens of thousands of comments sends as many ids in one `IN` list. Revisit if the tab is slow for the heaviest commenter.
- A reply under a root comment whose writer is deactivated still counts for the replier, although the thread is not displayed. Accepted: it follows §1.2 as written.
- The "received" figure drops when someone who commented is deleted; consistent with §1.5.

## 3. Plan

### 3.1 Phase index

| # | Phase | Size | Depends on | Status |
|---|-------|------|------------|--------|
| 1 | Story and Comment reads behind the figures **risky** | S | — | TODO |
| 2 | Member statistics service | S | 1 | TODO |
| 3 | Statistics tab, visibility and preference **risky** | M | 2 | TODO |
| 4 | Evolution charts on the tab | S | 3 | TODO |
| 5 | Remove the unused per-user definitions **risky** | S | 3 | TODO |

Why risky: 1 holds the rule that keeps drafts and private stories out of every figure; 3 decides who sees a member's figures; 5 deletes rows from tables shared with the global figures and reshapes their calculator.

No checkpoint row: the only existing consumer reshaped is the admin statistics page (phases 4 and 5), held by its integration, vitest and core e2e tests, and VERIFY, which follows phase 5 directly, looks at it (§3.2).

Working agreement: one phase = one commit; failing test first; no phase N+1 before N's acceptance holds; re-ordering is surfaced, not taken silently.

### Phase 1 — Story and Comment reads behind the figures

**Goal.** Story says which chapters count, Comment counts comments per day. **Reads.** §1.2, §2.3 (Story, Comment).

**Deliverables.**
- `app/Domains/Story/Public/Contracts/AuthoredChapterDto.php`: as in §2.3.
- `app/Domains/Story/Private/Services/ChapterService.php`: a private query builder for counted chapters (`Chapter::published()` + `whereHas('story')` on `VIS_PUBLIC`, `VIS_COMMUNITY`; the `SoftDeletes` scopes of both models stay on), used by `getVisibleChaptersByAuthor()` (`whereHas('story.authors')` on the user; select `id`, `story_id`, `word_count` only) and `filterVisibleChapterIds()` (returns `[]` without a query for `[]`). Leave `getPublishedChaptersWithPublicStories()` as it is: it loads full models for the comments tab.
- `app/Domains/Story/Public/Api/StoryPublicApi.php`: the two delegating methods.
- `app/Domains/Comment/Public/Api/Contracts/CommentDailyCountDto.php`.
- `app/Domains/Comment/Private/Repositories/CommentRepository.php`, `Private/Services/CommentService.php`, `Public/Api/CommentPublicApi.php`: the two reads of §2.3. Group by `DATE(created_at)`, which SQLite (tests) and MySQL both support, as `QuoteService::getDailyNetChanges()` does. `getDailyRootCountsOn()` requires a non-null author different from `$excludedAuthorId`, and returns `[]` without a query for no entity.
- `app/Domains/Story/AGENTS.md`, `app/Domains/Comment/AGENTS.md`: one line per method; for Story, that these figures are shown to other members, so the filter must never widen.

**Tests.**
- `app/Domains/Story/Tests/Feature/StoryPublicApiVisibleChaptersTest.php`
  - `returns published chapters of public and community stories with their story and word count`
  - `leaves out drafts and scheduled chapters`
  - `leaves out chapters of private stories, for their author too`
  - `leaves out soft-deleted chapters and stories`
  - `credits every co-author but not a beta reader`
  - `filters a list of chapter ids by the same rule`
- `app/Domains/Comment/Tests/Feature/DailyCommentCountsPublicApiTest.php`
  - `counts a member's roots and total per entity and day`
  - `leaves out other entity types and soft-deleted comments`
  - `counts roots by others on the given entities per day, without replies`
  - `leaves out the excluded author and comments of deleted members`
  - `returns nothing for no entity`

**Acceptance.**
- ✅ A draft, a scheduled chapter and any chapter of a private story are in neither Story method's result, even with their author logged in.
- ✅ A chapter of a story co-authored by two members is returned for both; a beta reader of it gets nothing.
- ✅ A comment whose `author_id` is null is not in `getDailyRootCountsOn()`.
- ✅ Neither Story method selects `content` or `content_blocks`.
- ✅ `pnpm run gate` green.

### Phase 2 — Member statistics service

**Goal.** One call gives a member's six figures and two series, right after every event of §1.5. **Reads.** §1.2, §1.5, §2.3 (Statistics), §2.7 #1 and #3. Phase 1 left `StoryPublicApi::getVisibleChaptersByAuthor()` / `filterVisibleChapterIds()` and `CommentPublicApi::getDailyCountsByAuthor()` / `getDailyRootCountsOn()`; the entity type of chapter comments is `'chapter'`.

**Deliverables.**
- `app/Domains/Statistics/Private/Support/MemberStatistics.php`: the DTO.
- `app/Domains/Statistics/Private/Services/MemberStatisticsService.php`: `forMember()`. Series: one `TimeSeriesPoint` per day (`granularity: 'daily'`, `cumulativeValue: null`), passed to `TimeSeriesResampler::resample()` from the first day to today, 48 points, cumulative; `[]` when there is no comment. Written series: root comments only. It does not touch `StatisticRegistry` nor the statistics tables.

**Tests.** `app/Domains/Statistics/Tests/Feature/MemberStatisticsServiceTest.php`, on real data built with the helpers of Story, Comment and Auth (`createPublishedChapter`, `setStoryVisibility`, `addCollaborator`, `createComment`, `deactivateUser`, `deleteUser`).
- `gives zeros and empty series to a member with no activity`
- `counts stories, chapters and words of published chapters in visible stories only`
- `does not count a visible story without a published chapter`
- `follows chapter publication, unpublication and word count changes`
- `drops and restores everything when a story goes private and back, for author and commenters`
- `credits every current co-author, and stops when one is removed`
- `counts roots and replies written separately, and only on chapters`
- `counts received roots by others, not replies nor the member's own`
- `drops comments removed by moderation for writer and recipient`
- `follows deactivation, reactivation and deletion of a commenter`
- `drops a commenter's comments on a story removed with its author`
- `ends each series at the matching headline figure`
- `runs the same number of queries for one story and for five`

**Acceptance.**
- ✅ Every row of §1.5 is covered by a named test above, or by a phase 1 test for deletion and scheduling.
- ✅ A chapter commented on while public contributes to no figure of its commenter once the story is private.
- ✅ The last point of `writtenSeries` equals `rootCommentsWritten`, that of `receivedSeries` equals `rootCommentsReceived`.
- ✅ At most four queries for `forMember()`, whatever the number of stories.
- ✅ `pnpm run gate` green.

### Phase 3 — Statistics tab, visibility and preference

**Goal.** The tab with its six figures, shown to the right people, with the preference that hides it. **Reads.** §1.3, §1.4, §2.3 (Visibility, Preference), §2.4, §2.5. Phase 2 left `MemberStatisticsService::forMember(int $userId): MemberStatistics`. The charts are phase 4.

**Deliverables.**
- `app/Domains/Statistics/Public/Visibility/StatisticsTabVisibility.php`: the rule of §2.3, with `AuthPublicApi::getRolesByUserIds()` and `SettingsPublicApi::getValue()`. Model: `app/Domains/Story/Private/Services/ProfileCommentsPolicy.php`.
- `app/Domains/Statistics/Private/View/Components/ProfileTab.php` and `Private/Resources/views/components/profile-tab.blade.php`: constructor prop `int $ownerUserId`; root element marked `data-statistics-profile-tab`; six `x-statistics::digit`, each with its label and a `data-test-id` of its own (`stat-stories`, `stat-chapters`, `stat-words`, `stat-comments-written`, `stat-comments-total`, `stat-comments-received`), in that order, in a grid of three columns on desktop and one or two on mobile (D6).
- `app/Domains/Statistics/Public/Providers/StatisticsServiceProvider.php`: constants `KEY_HIDE_STATISTICS_TAB = 'hide-statistics-tab'`, `TAB_PROFILE = 'profile'`, `SECTION_PRIVACY = 'privacy'`; `Blade::componentNamespace` for `Private\View\Components`; the tab (key `statistics`, order 60, `ProfileTabPrivacy`, not default); the parameter (order 50) inside `$this->app->booted()`, skipped if already registered. Model: `QuoteServiceProvider`.
- `app/Domains/Statistics/Private/Resources/lang/fr/profile.php`: `tab` « Statistiques », `my_tab` « Mes statistiques », `stories` « Histoires », `chapters` « Chapitres », `words` « Mots ». Change `total_comments_written` from « Total commentaires » to « Commentaires et réponses écrits » (D8; nothing renders this key today). `root_comments_written` and `root_comments_received` stay as they are.
- `app/Domains/Statistics/Private/Resources/lang/fr/settings.php`: `params.hide-statistics-tab.name` « Masquer mes statistiques », `.description` « Si activé, vos statistiques ne seront visibles que de vous et de l'équipe de modération dans votre profil ».
- `deptrac.yaml`: the edges of §2.5, commented as those of Story are.
- `app/Domains/Statistics/README.md`, `AGENTS.md`: member figures are counted on read by `MemberStatisticsService`, and why (§2.7 #1); the tab, its rule, the preference. Correct what this contradicts: "Not done", the on-demand item of "Out of scope", "Privacy (future)". The old definitions stay documented until phase 5.
- `app/Domains/Profile/AGENTS.md`: add `hide-statistics-tab` (Statistics) to the list of privacy parameters.

**Tests.** `app/Domains/Statistics/Tests/Feature/StatisticsProfileTabTest.php`, through `route('profile.show.tab', [$slug, 'statistics'])`.
- `shows the six figures to a confirmed member`
- `lists the figures in order, with their labels`
- `shows the same figures to the owner and to another member`
- `shows zeros on an empty profile`
- `redirects a guest to login and hides the tab from the strip`
- `sends a non-confirmed member back to the default tab of someone else's profile`
- `shows a non-confirmed member their own tab`
- `hides the tab from confirmed members once the owner hides it`
- `keeps a hidden tab visible to its owner, moderators, admins and tech admins`
- `keeps the comment figures when the comments tab is hidden, and the comments tab when statistics are hidden`
- `registers the preference, off by default, in the profile privacy section`
- `tells the owner whether the tab is visible to others`
- `comes last in the tab strip`

**Acceptance.**
- ✅ With `hide-statistics-tab` on, a confirmed viewer has no "Statistiques" tab in the strip, and the direct URL redirects to `profile.show`.
- ✅ A guest on the direct URL is redirected to login; a `user` viewer of another member's tab is redirected to `profile.show`.
- ✅ Owner, `moderator`, `admin` and `tech-admin` get 200 on a hidden tab.
- ✅ An owner with a draft and a private story sees figures that count neither.
- ✅ The labels appear in this order: Histoires, Chapitres, Mots, Commentaires écrits, Commentaires et réponses écrits, Commentaires reçus. « Total commentaires » is nowhere in `app/Domains/Statistics`.
- ✅ `hide-comments-section` and `hide-statistics-tab` have no effect on each other's tab.
- ✅ Deptrac passes with no edge beyond §2.5.
- ✅ `pnpm run gate` green.

### Phase 4 — Evolution charts on the tab

**Goal.** Show how comments written and received evolved. **Reads.** §2.4. Phase 3 left the component `statistics::components.profile-tab`, which holds a `MemberStatistics` whose `writtenSeries` and `receivedSeries` are ready for `x-statistics::line-chart`.

**Deliverables.**
- `app/Domains/Statistics/Private/Resources/js/charts.js`: in `rangedPayload()`, use the recent set only when it holds points (`payload.recentPoints?.length`, and the same for each item of `payload.series`). Without it, `data-recent-points='[]'` plus the default "recent" range draws a blank chart on a page with no range switch.
- Same file, chart colour (D7): a small `resolveCssVars(color)` that replaces each `var(--name)` in the string with the value of `getComputedStyle(document.documentElement).getPropertyValue(name)`, trimmed and with its spaces turned into `, `. `--color-accent` is a triplet such as `164 52 92`, so `rgba(var(--color-accent), 0.1)` becomes `rgba(164, 52, 92, 0.1)`, the comma form `withAlpha()` expects. Apply it to `options.color` and `options.backgroundColor` in `mountLineChartContainer()` only. A colour without `var(` or an undefined one is returned as is. `line-chart.blade.php` needs no change.
- `app/Domains/Statistics/Private/Resources/views/components/profile-tab.blade.php`: two `x-statistics::line-chart` with `cumulative`, `color="rgb(var(--color-accent))"` and `background-color="rgba(var(--color-accent), 0.1)"`, headed by `comments_written_over_time` and `comments_received_over_time`, below the figures: side by side on desktop (written left, received right), stacked on mobile, each column allowed to shrink (`min-w-0`) so the canvas fits; when it has points, each gets `role="img"` and an `aria-label` with its title and current total. Load `charts.js` with `@once` / `@push('scripts')` / `@vite`; the script mounts the charts itself.
- `app/Domains/Statistics/Private/Resources/lang/fr/profile.php`: `chart_summary` « :title : :total au total ».

**Tests.**
- `app/Domains/Statistics/Private/Resources/js/charts.test.js`: `plots the full series when the recent set is empty and the page has no range switch`; `resolves a theme variable to the line and fill colours`; `leaves a plain rgb colour unchanged`.
- `app/Domains/Statistics/Tests/Feature/StatisticsProfileTabTest.php`: `ships one series per chart, ending at the current figure`; `puts the written chart before the received one, both in the theme accent colour`; `shows the empty state for a chart without comments`; `gives each chart a text alternative`.

**Acceptance.**
- ✅ A member with comments written and none received gets one chart and one "Aucune donnée disponible".
- ✅ The empty-recent-set and theme-variable vitest cases fail without the `charts.js` changes, and the existing cases pass unmodified.
- ✅ With `--color-accent: 164 52 92` on the root element, the mounted dataset has `borderColor` `rgb(164, 52, 92)` and `backgroundColor` `rgba(164, 52, 92, 0.1)`.
- ✅ The admin statistics page keeps its range and mode switches (existing tests green) and its colours: `line-chart`'s defaults and the admin views are unchanged.
- ✅ `pnpm run gate` green.

### Phase 5 — Remove the unused per-user definitions

**Goal.** A single meaning of "a member's stories, chapters, words", with global figures untouched. **Reads.** §2.2, §2.7 #4. Phases 2 and 3 left `MemberStatisticsService`, which counts on read and uses neither the registry nor the statistics tables: nothing reads `user.*` rows.

**Deliverables.**
- Delete `app/Domains/Statistics/Private/Definitions/User/` (three classes) and their registration in `StatisticsServiceProvider`. Keep all event subscriptions: the global definitions use them.
- `app/Domains/Statistics/Private/Support/StoryContentDeltaCalculator.php`: global scope only. Drop the `$scopeType` parameter, the two scope-map helpers and the `StoryPublicApi` dependency; each method returns `[null => $delta]` or `null` as before. Adapt the three callers in `Private/Definitions/Global/`.
- `app/Domains/Statistics/Database/Migrations/2026_12_26_100000_delete_user_scoped_statistics.php`: delete the rows with `scope_type = 'user'` from `statistic_snapshots` and `statistic_time_series`; `down()` does nothing, with a comment saying why.
- `app/Domains/Statistics/README.md`, `AGENTS.md`: remove the per-user keys, the multi-author delta section and invariants, the `user.*` mentions of the event table and `--scope-id` examples. Keep the generic scope columns and state that no per-member statistic uses them. Note that `recompute()` without a scope clears null-scope rows only, so a future scoped definition must clear its own.

**Tests.**
- `app/Domains/Statistics/Tests/Feature/StoryContentStatisticsTest.php`: remove only the `user.*` assertions; the global ones stay unmodified. Add `writes no user-scoped row for story and chapter events`.
- `app/Domains/Statistics/Tests/Feature/DeleteUserScopedStatisticsMigrationTest.php`: `deletes user-scoped rows and leaves global ones untouched`, seeding both scopes in both tables, then running the migration's `up()`.

**Acceptance.**
- ✅ After the migration, both tables have no `scope_type = 'user'` row, and every global row has the same value as before.
- ✅ The global assertions of `StoryContentStatisticsTest` pass unmodified.
- ✅ `grep -rn "UserTotal\|user\.total_" app/Domains` finds nothing outside the tests of this phase.
- ✅ The profile tab tests still pass unmodified.
- ✅ `pnpm run gate` green.

### 3.2 Visual QA checklist

| Surface | Check | OK? |
|---------|-------|-----|
| Profile of `author`, seen by `confirmed` | Tab "Statistiques" last in the strip; six labelled figures; figures match the seeded stories and comments | |
| Same tab, desktop | Two rows of three figures: Histoires, Chapitres, Mots; Commentaires écrits, Commentaires et réponses écrits, Commentaires reçus. Charts side by side below, written left, received right | |
| Same tab | Both charts drawn (not blank), dates readable, last point equal to the figure | |
| Same tab, two seasons, light and dark | Line and light fill in the theme's accent colour, not indigo; line visible on the background | |
| Own profile, `author` | Tab "Mes statistiques", same figures as seen by `confirmed`; visibility indicator and its link to the preferences | |
| Profile of a member with no activity | Six zeros (not "—"), two empty states, tab present | |
| Preferences, Profil › privacy | "Masquer mes statistiques" present, off, readable description; toggling it takes effect at once | |
| Hidden tab, seen by `confirmed` | No tab; direct URL goes to the default tab | |
| Hidden tab, seen by owner, `moderator`, `admin`, `tech_admin` | Tab present | |
| Own and other profile, seen by `user` | Own tab present; the other's absent | |
| Guest on the direct URL | Login page | |
| Hidden comments tab, visible statistics | Comment figures still shown | |
| Story made private, tab reloaded | Its chapters, words and comments gone, for author and commenter | |
| Mobile (390 px) | Figures in one or two columns, charts stacked and within the width, tab reachable in the strip | |
| Admin statistics page | Unchanged: figures, charts and their colours, both switches (core specs `admin-statistics`, `admin-statistics-time-range`) | |

### 3.3 Open items

- Phase 3: which `StatisticsTests` edges deptrac asks for; add only those of §2.5 it reports.
- Release: `migrate` only. No backfill command, no worker action beyond the usual restart.

## 4. Decisions

Append-only. Every question the user arbitrated, as given. BUILD reads this
before asking anything already settled. Never edit a row — add one that
supersedes it.

| # | Date | Step | Question | Decision | Supersedes |
|---|------|------|----------|----------|------------|
| D1 | 2026-12-25 | REFINE | Who may see a member's statistics, with what setting? | All confirmed users, with a preference to hide them, "like all the other profile tabs". The user first picked "only the member", then reversed it | — |
| D2 | 2026-12-25 | REFINE | Which statistics? | All six: stories, chapters, words, root comments written, total comments written, root comments received | — |
| D3 | 2026-12-25 | REFINE | Which surface? | A tab of its own (inferred from "like all the other profile tabs") | — |
| D4 | 2026-12-25 | REFINE | Do drafts and private stories count? | No: published only | A5 |
| D5 | 2026-12-25 | REFINE | Comments tab hidden, statistics visible: are comment counts still shown? | Yes, the two preferences are independent | — |
| D6 | 2026-12-25 | PLAN | How is the tab laid out (mockup)? | Desktop: two rows of three figures (stories, chapters, words; then comments written, total written, comments received), the two charts side by side below (written left, received right). Mobile: figures in one or two columns, charts stacked | — |
| D7 | 2026-12-25 | PLAN | Which colour for the tab's charts? | The seasonal theme's accent colour, for the line and a light fill. The admin charts keep their colours | — |
| D8 | 2026-12-25 | PLAN | Label of the total comments figure? | « Commentaires et réponses écrits » instead of « Total commentaires »; the other two comment labels stay | — |

### Assumptions made without asking

Each is a decision the user may want to reverse — WRAP surfaces them.

| # | Assumption | Made at | Reversible? |
|---|------------|---------|-------------|
| A1 | Comment figures cover story chapters only | REFINE | Yes |
| A2 | Each co-author gets full credit for stories, chapters, words and received comments | REFINE | Yes |
| A3 | "Received" counts root comments only, by others; "total written" includes replies | REFINE | Yes |
| A4 | Figures reflect current data: deletion, unpublishing, moderation and deactivation lower them | REFINE | Costly |
| A5 | Superseded by D4 | REFINE | — |
| A6 | Existing activity is backfilled at release | REFINE | Yes |
| A7 | A deleted member's statistics are removed | REFINE | Yes |
| A8 | Evolution charts for comments written and received, seen by whoever sees the tab; plain figures for stories, chapters and words | REFINE | Yes |
| A9 | Moderators, admins and tech admins see a hidden tab, as on the comments tab. The quotes and following tabs have no such bypass | REFINE | Yes |
| A10 | The preference is off by default, sits with the other profile privacy preferences, and the owner gets the usual visibility indicator | REFINE | Yes |
| A11 | The member always sees their own tab, non-confirmed included; a non-confirmed member's tab is visible to confirmed users like any other | REFINE | Yes |
| A12 | The tab comes last, after quotes, and is never the landing tab | REFINE | Yes |
| A13 | A story counts only once it has a published chapter, although the stories tab also lists stories without one | REFINE | Yes |
| A14 | Comment figures use the same filter as content figures (published chapters of visible stories), so they do not reveal hidden work; this matches what the comments tab lists | REFINE | Yes |
| A15 | The six figures and two charts are counted when the tab is opened, from Story's and Comment's own data; nothing is stored per member. Supersedes A6: with nothing stored, there is nothing to backfill | DESIGN | Yes |
| A16 | Corrects A9: the fanart tab has the same staff bypass as the comments tab; only quotes and following lack it. The choice itself is unchanged | DESIGN | Yes |
| A17 | Corrects A12: "last" means after the fanart tab, not just after quotes | DESIGN | Yes |
| A18 | The three unused per-user definitions are removed and their stored rows deleted, rather than kept beside the new figures with a different meaning | DESIGN | Yes: code in git, rows rebuildable from the event log as far as it was not pruned |
| A19 | The charts are cumulative lines over the whole history, one for root comments written, one for root comments received; no weekly or 12-month switch | DESIGN | Yes |
| A20 | Annotations and their replies are not counted; an emptied comment still is | DESIGN | Yes |

## 5. Build & verify log

_Not written yet._
