# Backlog

The entry point of the loop. `/next-task` picks the first `TODO`;
`/continue-task` resumes the first `WIP:*`. Protocol:
[`.agents/loop/README.md`](../../.agents/loop/README.md).

This file is the loop's mutable state and lives next to the task folders it
points at; `.agents/loop/` holds only the static protocol and templates.

Statuses: `TODO` · `WIP:<STEP>` · `BLOCKED:<reason>` — WRAP moves the entry to
`## Done` once it is finished. With Takt, also `READY` (handed over: Takt has it
until it is done) and `CANCELLED`; see [`.agents/takt.md`](../../.agents/takt.md).
Steps: `REFINE DESIGN PLAN BUILD VERIFY WRAP`
Modes: `interactive` (stop at each step) · `auto` (run through, report at the end)
Optional hint after the mode: `complexity:1`–`complexity:5` — a guess made when the task was filed, which picks the REFINE model; `/plan-task` writes REFINE's rating there, and Takt picks the builder's model from it.

Order matters: the top-most `TODO` is the next task. Entries are unnumbered on
purpose — move or insert one anywhere without touching the others.

Each entry is one line: **Task** · `folder/` · mode · status. Deliberately not
a markdown table — a table's column padding gets rewritten on every edit
(Obsidian does this on save), which turns unrelated edits from two branches
into unreadable merge conflicts. A one-line-per-task list keeps a conflict
scoped to the task that actually changed.

- **Calendar — activity state-change notifications** · `calendar-notifications/` · interactive · TODO: leftover from `role-gated-notification-settings/` REFINE — Quote Contest already broadcasts lifecycle to all active `user-confirmed`, ignoring each activity’s `role_restrictions`. Recipients must be the users authorized to *that* activity, not a type-level role list and not every confirmed user.
- **Fanart — seed a report reason for the fanart moderation topic in production** · `fanart-report-prod-reason/` · interactive · complexity:2 · TODO
- **Moderation — return the guard's refusal message to the report modal** · `moderation-report-guard-message/` · interactive · complexity:2 · TODO
- **Chapter annotations — image annotation** · `annotations-images/` · interactive · TODO: split from `annotations-v4/` REFINE; needs a stable block id persisted through Editor + Story first.
- **Release mechanism with release note and rollout plan** · `release-notes/` · interactive · TODO
- **`shared/dark_theme` — honour `role_based`** · `dark-theme-role-based/` · interactive · TODO: leftover from `feature-toggle-registration` (spec §9). Checked once at boot with no user, so `role_based` acts as `off`.
- **Shared — button contrast in light themes** · `shared-button-contrast/` · interactive · TODO: leftover from `multiedit-chapter-switch-block/` WRAP — primary buttons 3.1–3.6 and accent 3.02 (spring) in light mode, below AA.
- **Secret Gift: admin feedback after shuffle** · `secret-gift-shuffle-feedback/` · interactive · TODO
- **Secret Gift — reveal follow-ups (ARCHIVED access, ENDED tab, missing tests)** · `secret-gift-reveal-followups/` · interactive · TODO: leftover from `media-sound-upload/` VERIFY — 3 feature tests pushed back to BUILD and never written; activity page 404s once ARCHIVED while gift routes still serve; page opens on the prepare tab once ENDED
- **Media — sound field polish (missing icon, saved sound name/size)** · `media-sound-field-polish/` · interactive · TODO: leftover from `media-sound-upload/` — pre-existing glitches carried into `<x-media::sound-field>`
- **Loop improvements** · `loop-improvements/` · interactive · TODO
- **Shared — dim accent headings in dark mode** · `shared-dark-heading-contrast/` · interactive · TODO
- **Notification — load-more through fetchFragment** · `notification-load-more-fetch-fragment/` · interactive · TODO
- **News/static pages sounds — verify Range seeking and upload limits in production** · `news-sound-production-check/` · interactive · TODO
- **Build must run Docker / fresh-worktree criteria instead of leaving them to verify** · `build-must-run-docker-fresh-worktree-criteria-inst/` · interactive · TODO
- **worktree:setup/teardown follow TAKT_WORKTREE instead of the current folder** · `worktree-setup-teardown-follow-takt-worktree-inste/` · interactive · TODO
- **Plan coverage claims must list one test per row** · `plan-coverage-claims-must-list-one-test-per-row/` · interactive · TODO
- **Wrap skill squashes even though the Takt mission says not to** · `wrap-skill-squashes-even-though-the-takt-mission-s/` · interactive · TODO
- **Admin views use the nonexistent class bg-surface-read** · `admin-views-use-the-nonexistent-class-bg-surface-r/` · interactive · TODO
- **Config test helper forgets the wrong cache key** · `config-test-helper-forgets-the-wrong-cache-key/` · interactive · TODO
- **Plume's typed text lost after a validation error when the writing form is not shown** · `plume-s-typed-text-lost-after-a-validation-error-w/` · interactive · TODO
- **Withdrawn planned chapter still shows « Chapitre publié : ses plumes et ses dates ne changent plus »** · `withdrawn-planned-chapter-still-shows-chapitre-pub/` · interactive · TODO

## Done

- [`collaborative-stories-notifications`](_done/collaborative-stories-notifications.md) · « Écriture collaborative » sends six notifications: planning changed, writing open, co-plume save and chapter published to plumes, chapter held and chapter left without plume to the activity creator.
- [`collaborative-stories-publication`](_done/collaborative-stories-publication.md) · « Écriture collaborative » chapters published automatically at their planned date by a 5-minute Calendar command through a new Story draft-publish API; dates past at the release stay manual (`automatic_after`); « Dates indicatives » sentence removed
- [`collaborative-stories-writing`](_done/collaborative-stories-writing.md) · « Écriture collaborative » planning (plumes, deadlines, indicative dates) on the edit page, plume writing form on the activity page through a narrow Story draft API, one-activity-per-story and base-story lock, mention des plumes at first publication, tabbed edit page
- [`collaborative-stories-activities`](_done/collaborative-stories-activities.md) · « Écriture collaborative » Calendar activity type: sign-up deadline, optional base story picked by « Le Jardin » (site Config parameter) or own stories, member sign-up with availability, admin participant list
- [`statistics-profile`](_done/statistics-profile.md) · « Statistiques » profile tab (confirmed viewers, hideable by the owner): six figures counted on read plus two cumulative comment charts in the theme accent; old per-user definitions removed
- [`worktree-prepare-should-install-the-playwright-bro`](_done/worktree-prepare-should-install-the-playwright-bro.md) · `workspace.js` installs Chromium, re-syncs `vendor/` each run, seeds only a DB with no migrations table, refuses the main checkout; `pnpm run worktree:setup|teardown` run it in any worktree
- [`choice-buttons-font-size`](_done/choice-buttons-font-size.md) · chapter-choice block buttons drop `text-sm` and inherit the chapter body font size (stored chapters pick it up when re-saved)
- [`discord-fanart-sound-notification`](_done/discord-fanart-sound-notification.md) · sound fanarts get the opt-in « Partager sur Discord » checkbox and ticked published sounds join the Discord pending feed as link-only items (`kind`, no `imageUrl`)

WRAP trims a finished task's folder to just its `README.md`, moves it to
`_done/<slug>.md`, and adds one line here. `_done/` is a flat archive, browsable
like closed PRs — not loaded by default, read when working in a related area or
tracking down why something is the way it is.

- [`moderation-report-button-accessible-name`](_done/moderation-report-button-accessible-name.md) · the compact report button now has an `aria-label` « Signaler » and a hidden icon span, so screen readers no longer announce « flag »
- [`admin-statistics-time-range`](_done/admin-statistics-time-range.md) · admin statistics page gets a *12 derniers mois* (default) / *Depuis le début* switch applying to all charts in both modes, with a permanent e2e core spec
- [`annotation-report-e2e-fixtures`](_done/annotation-report-e2e-fixtures.md) · e2e seed of a reaction and a co-author reply on chapter 11 root 102, with a Playwright test reporting both from the author pop-up
- [`moderation-report-refusals`](_done/moderation-report-refusals.md) · report modal shows a 403 message instead of redirecting to `/login`; moderator/admin/tech-admin-only accounts pass the report route gate
- [`annotation-report-prod-reason`](_done/annotation-report-prod-reason.md) · data migration gives the `annotation` moderation topic an active « Autre » reason in production when it has none (dev seeder only before)
- [`story-chapter-publish-at-label`](_done/story-chapter-publish-at-label.md) · the chapter form's scheduled-publication field is now named « Publication planifiée » for screen readers (sr-only label, no visual change)
- [`fanart-removal-notification`](_done/fanart-removal-notification.md) · revoking a user's fanartist role notifies them (`fanart.role_revoked`, sender = revoking author, Discord via the generic channel); other removal paths already notified
- [`removed-with-content-notification-remover-id`](_done/removed-with-content-notification-remover-id.md) · `fanart.removed_with_content` now has the user who deleted the chapter/story as sender and `actor_*` (events carry `deletedByUserId`; none on account-removal deletion)
- [`fanart-moderation-system-notification`](_done/fanart-moderation-system-notification.md) · moderator deletion of a fanart notifies authors and fanartist as a system notification (no source user, no moderator in the payload)
- [`news-list-no-pagination`](_done/news-list-no-pagination.md) · the public news list shows every published news item on one page (no 12-item cap, which hid older news since no pager was ever rendered)
- [`fanart-toute-loeuvre-collapsed`](_done/fanart-toute-loeuvre-collapsed.md) · the « Toute l'œuvre » group on the story Fanarts tab starts collapsed for everyone (no spoiler notice), lazy-loaded on expand
- [`fanart-sound-author-icon`](_done/fanart-sound-author-icon.md) · chapter and story sound players show an artist icon linking to the artist's profile (« Par <nom> »), following the playing chapter on the story page
- [`chapter-image-upload-credit-cost`](_done/chapter-image-upload-credit-cost.md) · each freshly uploaded chapter image costs 1 chapter credit (create and edit), all-or-nothing, with a per-field notice and a live pending-uploads counter in the chapter form
- [`fanart-miniature-report-flag`](_done/fanart-miniature-report-flag.md) · every fanart miniature shows a report flag (lower right, hidden on own fanart) that opens the existing report modal without opening the viewer
- [`fanart-sound-download-protection`](_done/fanart-sound-download-protection.md) · fanart sound players hide download/context menu/drag via `<x-fanart::protected-audio>`, and navigating to a sound URL answers 403 (`Sec-Fetch-Dest`, no-store); friction only
- [`shared-datetime-input-polish`](_done/shared-datetime-input-polish.md) · datetime-local-input group and time input are named after the caller label (input-label now stamps `{for}_label`); min widths wrap the pair earlier on phones
- [`shared-fetch-fragment-adoption`](_done/shared-fetch-fragment-adoption.md) · Settings tabs, Story admin chapters, Moderation user search and Profile user search load HTML through `window.fetchFragment` (redirect navigates, 401/419 reloads, failure injects nothing)
- [`auth-compliant-xhr-intended`](_done/auth-compliant-xhr-intended.md) · `EnsureUserCompliance` no longer stores XHR fragment URLs as the post-compliance destination; a same-host Referer is used instead
- [`profile-deactivated-user-500`](_done/profile-deactivated-user-500.md) · deactivated user's profile page answers the standard 404 (soft-deleted profile), never 500; regression test added, no production change
- [`news-static-page-sound-upload`](_done/news-static-page-sound-upload.md) · admins and news moderators can add MP3 "Son" blocks (public native player, optional caption) in advanced mode of news and static pages; Media gains `storePublicFile` and GC of public mp3
- [`discord-fanart-approval-timestamp`](_done/discord-fanart-approval-timestamp.md) · Discord pending fanart feed items gain `approvedAt` (approval time, or upload time for author artworks)
- [`fix-404-page-theme-500`](_done/fix-404-page-theme-500.md) · model-binding 404s, 419 and 500 pages no longer crash on an undefined `$theme`: a per-view fallback composer supplies the user's or seasonal theme
- [`fanart-fragment-redirects`](_done/fanart-fragment-redirects.md) · Shared `window.fetchFragment` (navigates on redirect, reloads on 401/419) used by the four lazy Fanart fragments, so the CGU page is no longer injected into the tab / viewer
- [`story-deactivated-coauthor-label`](_done/story-deactivated-coauthor-label.md) · collaborators page shows « Compte désactivé » instead of English `Unknown` for a deactivated co-author
- [`fanart-discord-endpoint-fields`](_done/fanart-discord-endpoint-fields.md) · Discord fanart feed items gain `artist`, `authors`, `chapterSlug` and plain-text `description` (bot must be updated to use them)
- [`promotion-requested-user-slug`](_done/promotion-requested-user-slug.md) · `auth.promotion.requested` payload gains the requester's `user_slug` (new rows only), exposed as-is by the Discord endpoint
- [`prevent-chapter-copy`](_done/prevent-chapter-copy.md) · chapter body blocks copy / cut / drag-out for everyone but authors and co-authors; selection, quotes and annotations unaffected (deterrent only)
- [`calendar-activity-time-picker`](_done/calendar-activity-time-picker.md) · date fields split into date + time inputs over a hidden UTC value (Calendar, Story chapters)
- [`admin-statistics-quotes`](_done/admin-statistics-quotes.md) · « Citations » tile and tab on /admin/statistics: net `global.total_quotes` from new Quote deletion/removal/restoration events, rebuilt from the quotes table (run `statistics:compute global.total_quotes` once after deploy)
- [`quote-hard-delete`](_done/quote-hard-delete.md) · a reader's own quote deletion is now a hard delete, so reactivation no longer resurrects it; one-off migration purges legacy soft-deleted quotes (deploy only while no user is deactivated)
- [`annotations-v4`](_done/annotations-v4.md) · per-annotation « Signaler » on roots and replies (pop-up and popover), `annotation` moderation topic with a report guard refusing people who cannot see the annotation or wrote it
- [`fanart-message-to-author`](_done/fanart-message-to-author.md) · optional 500-char plain-text message from the submitter to the story's authors, carried only in the `fanart.submitted` notification (not stored)
- [`fanart-artwork-module`](_done/fanart-artwork-module.md) · New Fanart domain: confirmed readers submit images and chapter readings that authors review, author artworks for one chapter credit, Fanarts story tab, chapter audio player with auto-advance, profile tab, reports that keep a copy of the file, Discord feed.
- [`annotations-v3`](_done/annotations-v3.md) · Annotated passages are underlined in the chapter, with gutter avatars opening a popover, an author filter menu and moderator « Vider le contenu »
- [`media-sound-upload`](_done/media-sound-upload.md) · Secret Gift sound stored, served (Range) and garbage-collected through Media's private half; `<x-shared::sound-upload>` replaced by `<x-media::sound-field>`
- [`annotations-v2`](_done/annotations-v2.md) · chapter annotations writer side: ❤️ 🔥 👍 reactions, post-publish add/edit/delete as browser-side pending changes saved in one atomic `PUT` from a sticky banner, one-level author ↔ commenter replies in the pop-up
- [`dashboard-discover-exclude-read`](_done/dashboard-discover-exclude-read.md) · the dashboard « Histoires à découvrir » block no longer offers stories the viewer has already started (≥1 chapter marked read)
- [`annotations`](_done/annotations.md) · chapter annotations v1: readers annotate passages as local drafts posted with their root comment; « N annotations » pop-up where authors mark them processed and moderators delete one; type-level `supportsAnnotations()` keeps the UI and script off news
- [`e2e-types-node`](_done/e2e-types-node.md) · `@types/node@^24` direct dev dep so `tsc -p e2e` passes (one `hoverSlot` type fix); new gate step `e2e-types`, scoped to `e2e/`/Playwright config/`package.json`/lockfile, kept under `--quick`
- [`improve-loop`](_done/improve-loop.md) · checkpoint rows after shared refactors, refactor-first PLAN, gate builds on Blade changes, `--` dropped from pnpm commands, agent memory folded into skills, WRAP opens with a retro feeding `loop-improvements/`
- [`pnpm-12-upgrade`](_done/pnpm-12-upgrade.md) · pin moved to pnpm 12.6.0, `auditConfig.ignoreGhsas` → `audit.ignore`, lockfile records pnpm in `packageManagerDependencies`; no dependency moved (CI on the PR not yet run)
- [`admin-double-flash`](_done/admin-double-flash.md) · admin flashes show once: `<x-admin::layout>` is the sole owner of `<x-shared::flash-block />`, removed from 23 admin page views; file-scan guard forbids it under `pages/admin/`
- [`jardino-snapshot-deselection`](_done/jardino-snapshot-deselection.md) · dropped the never-written Jardino `deselected_at` column, `isActive()` and `currentStorySnapshot`; snapshots keyed on (goal, story), re-selection resumes the existing one
- [`admin-statistics-graph-toggle`](_done/admin-statistics-graph-toggle.md) · page-level *Cumulé / Par semaine* switch on `/admin/statistics`: weekly net bars (Monday weeks, current week lighter, stacked comment breakdown), remembered per browser; new generic `x-shared::segmented-control`
- [`multiedit-chapter-switch-block`](_done/multiedit-chapter-switch-block.md) · « Choix de chapitres » block in chapter Avancé mode — buttons to chapters of the same story, rendered at save time, per-choice enabled toggle; Editor gained a block-type registry with per-consumer `blockTypes` opt-in
- [`validation-messages-followups`](_done/validation-messages-followups.md) · « Oups » flash box lists each validation message once; French defaults for Shared's `maxstripped`, `minstripped`, `required_trimmed`
- [`validation-messages`](_done/validation-messages.md) · French defaults for every Laravel built-in rule (Shared `lang-framework/fr/validation.php`, unnamespaced, attribute-less, sizes in Ko); per-block editor errors shown under the editor in chapter/news/static page forms
- [`feature-toggle-registration`](_done/feature-toggle-registration.md) · toggles exist only once declared in a service provider (undeclared check throws), admin page built on declarations + orphan rows, read-only `config:toggles [--json]`, cleanup skill driven by both
- [`quotable-blocks-opt-in`](_done/quotable-blocks-opt-in.md) · only `.ce-block--text` areas are quotable (captions and other block types excluded from canonical text and « Citer »); Simple chapters wrapped in one text block at display; reusable `within` filter and toolbar `data-requires-selection-within`
- [`role-gated-notification-settings`](_done/role-gated-notification-settings.md) · notification types can declare `visibleToRoles` (gates preference rows, writes and `createNotificationForTypeAudience` recipients); staff get opt-out/Discord-opt-in notifications for new reports and new promotion requests
- [`story-preferences`](_done/story-preferences.md) · Settings tab « Histoires » with two reader booleans: hide trigger-warning display on story/read-list cards and the story page, and hide trigger-warned stories from library, discover and search
- [`domain-docs-gate-check`](_done/domain-docs-gate-check.md) · gate docs step enforces domain doc trio + Domain Registry sync; Follow documented and registered
- [`gate-parallel-execution`](_done/gate-parallel-execution.md) · `pnpm run gate` runs its steps (docs/deptrac/php/js/build) concurrently instead of sequentially, `build` sequenced after `php` to avoid a manifest race; multi-domain `ParallelTestCommand` concurrency was built then reverted
- [`migrate-npm-to-pnpm`](_done/migrate-npm-to-pnpm.md) · pnpm 11 is the sole Node manager; lockfile, CI, hooks, gate, and active docs switched from npm
- [`fix-audit-vulnerabilities`](_done/fix-audit-vulnerabilities.md) · cleared fixable Composer/NPM audit findings; Quill 2.0.3 XSS (GHSA-v3m3-f69x-jf25) accepted exception
- [`domain-claude-md-shims`](_done/domain-claude-md-shims.md) · every domain gets a one-line `CLAUDE.md` (`@AGENTS.md`) shim; `document-domain` now writes README + AGENTS + shim
- [`quote-contest-moderator-ops`](_done/quote-contest-moderator-ops.md) · moderators can CRUD quote-contest categories on activity edit (middleware parity)
- [`favicon-season-cache`](_done/favicon-season-cache.md) · favicon links append `?theme=<season>` so season changes bust browser cache
- [`news-comment-form-retains-text`](_done/news-comment-form-retains-text.md) · Comment draft consume-before-restore — form empty after successful submit
- [`admin-menus-e2e`](_done/admin-menus-e2e.md) · core E2E locks admin sidebar `data-nav-key` inventory for moderator / admin / tech-admin
- [`news-pin-carousel-white-screen`](_done/news-pin-carousel-white-screen.md) · Shared toggle focus overlay — stops admin pane scrolling away on pin click
- [`news-pin-carousel-first`](_done/news-pin-carousel-first.md) · newly pinned news inserts at carousel position 1 (others shift +1)
- [`news-moderator-access`](_done/news-moderator-access.md) · moderators get full News admin (CRUD, publish, pin, carousel, draft preview)
- [`secret-gift-enrolment`](_done/secret-gift-enrolment.md) · readers can join, edit their preferences and leave a Secret Gift before the shuffle, behind a mandatory registration deadline, with a moderator/admin shuffle panel
- [`comment-editor-not-displaying`](_done/comment-editor-not-displaying.md) · reply/edit composers rendered blank after the Editor domain split; fixed asset loading
- [`shared-a11y`](_done/shared-a11y.md) · tabs/confirm-modal a11y gaps (`role="tabpanel"`, focus-on-open)
- [`quote-contest`](_done/quote-contest.md) · third Calendar activity type — quote-book entries, categories, anonymous voting
- [`news-comments`](_done/news-comments.md) · comment threads on published news articles
- [`multiedit-static-pages`](_done/multiedit-static-pages.md) · Simple/Avancé block editor for static pages
- [`gate-scoped-test-paths`](_done/gate-scoped-test-paths.md) · multi-domain scoped gate runs no longer crash ParaTest
- [`quotes-author-view`](_done/quotes-author-view.md) · in-chapter author heat map + quote summary popup
- [`shared-upload-lang-ownership`](_done/shared-upload-lang-ownership.md) · moved 3 borrowed lang keys out of a dead Shared file
- [`shared-image-upload-cleanup`](_done/shared-image-upload-cleanup.md) · SecretGift gift images moved to Media's private disk
- [`chapters-multi-edit`](_done/chapters-multi-edit.md) · Simple/Avancé block editor for chapters
- [`editor-domain`](_done/editor-domain.md) · extracted the Editor domain out of Shared
- [`media-consumer-migration`](_done/media-consumer-migration.md) · Calendar/StaticPage/Profile migrated off `ImageService` onto Media
- [`quote-private-stories`](_done/quote-private-stories.md) · quoting rights on private/community stories
- [`story-author-check`](_done/story-author-check.md) · one authorship check; beta readers can quote
- [`profile-tab-registry`](_done/profile-tab-registry.md) · domains self-register their own profile tab
- [`multiedit`](_done/multiedit.md) · Media domain + block-editor v1 (News/FAQ)
- [`statistics`](_done/statistics.md) · event-driven aggregate metrics + admin page
- [`discord-notifications`](_done/discord-notifications.md) · Discord DM delivery channel for notifications
- [`calendar`](_done/calendar.md) · plugin-based time-bound activities (Jardino, SecretGift, Quote contest)
- [`discord-link-hint`](_done/discord-link-hint.md) · preferences warning when Discord notifications are on but unlinked
- **Quotes v1** · reader quote book v1. Pre-loop; planning docs (`Quotes.md`, `Quotes_Architecture.md`, `Quotes_Implementation_Plan.md`) removed — see [`app/Domains/Quote/README.md`](../../app/Domains/Quote/README.md) for the surviving record.
- [`discord-fanart-community-stories`](_done/discord-fanart-community-stories.md) · image and sound fanarts of community stories now join the Discord pending feed (private stories stay out)
