# Story Domain — Agent Instructions

- README: [app/Domains/Story/README.md](README.md)

## Public API

`StoryPublicApi` (`Public/Api/StoryPublicApi.php`) is the only entry point for other domains.

| Method | Purpose |
|--------|---------|
| `listStories(filter, pagination, fields)` | Paginated story list; filter via `StoryQueryFilterDto`, opt-in fields via `StoryQueryFieldsToReturnDto` |
| `getStoriesForUser(userId, excludeCoauthored)` | Lightweight `UserStoryListItemDto[]` for a user's authored stories |
| `getStory(storyId)` | Single story by ID as `StorySummaryDto` or `null` |
| `isAuthor(userId, storyId)` | Boolean author check |
| `getAuthorIds(storyId)` | `int[]` of author user IDs |
| `getStoryIdByChapterId(chapterId)` | Story ID for a chapter, or `null`; lets a caller authorize from a chapter ID without inferring the chapter→story relation itself |
| `countAuthoredStories(userId)` | Count of stories where user is an author |
| `getVisibleChaptersByAuthor(userId)` | `AuthoredChapterDto[]` (id, story id, word count; never the content) of the *counted chapters* of the stories the user (co-)authors — beta readers excluded. A counted chapter is published, not soft-deleted, in a non-deleted public or community story. Shown to **other members** on the profile Statistics tab: the filter must never widen, not even for the author |
| `filterVisibleChapterIds(chapterIds)` | `int[]`: those ids that are counted chapters, same rule and same private query as above; `[]` without a query for `[]` |
| `searchStories(query, viewerUserId, limit)` | Full-text title search returning `StorySearchResultDto[]` (max 25); applies the viewer's `hide-stories-with-tw` preference when `viewerUserId` is non-null |
| `filterUsersWithAccessToStory(userIds, storyId)` | Filter to users who can access the story under current visibility |
| `diffAccessForUsers(userIds, storyId, previousVisibility)` | Returns `['gained' => int[], 'lost' => int[]]` after a visibility change |
| `filterReadableStoryIds(userId, storyIds)` | Batch `StoryPolicy::view` rule (staff all; guest public; confirmed + community; collaborator + private); soft-deleted stories excluded; `int[]`, unordered, one stories query |
| `canRead(userId, storyId)` | Single-story wrapper over `filterReadableStoryIds` |
| `getReadChapterIds(userId, storyId)` | `int[]` of chapters the user marked read in the story |
| `getReadChapterIdsByStoryIds(userId, storyIds)` | `array<storyId, int[]>` read chapter ids, one query |
| `getChaptersForStory(storyId)` | `StoryChapterDto[]` by `sort_order`, all statuses (caller filters on `status`) |
| `getChaptersForStories(storyIds)` | `array<storyId, StoryChapterDto[]>`, one query |
| `getAvailableChapterCredits(userId)` | Credits gained minus spent |
| `spendChapterCredit(userId)` | Atomic conditional spend of one credit; `false` (nothing spent) when none left or no credits row |
| `getChapterDraft(storyId, ownerId, chapterId)` | `ChapterDraftDto` (title, text, note, fingerprint, `isBlockDocument`, `isBlank` — the blank test publication uses) of a chapter never published, or `null` when the story is deleted (soft or not), `ownerId` is not one of its authors, the chapter is not of this story, or it was ever published. The only DTO with an unpublished text: the caller authorises the reader |
| `saveChapterDraft(storyId, ownerId, actingUserId, chapterId, title, content, authorNote, baseFingerprint)` | Creates (`chapterId` null, at the end) or updates an unpublished chapter in the name of `actingUserId`: no credit spent, the row's own `publish_at` kept, co-authors notified. Refuses with `ChapterDraftException` (`ChapterDraftRefusal`: `StoryUnavailable`, `ChapterMissing`, `AlreadyPublished`, `BlockDocument`, `Stale` — fingerprint differs or is null) and with a `ValidationException` (`title`, `content`, `author_note`) |
| `publishChapterDraft(storyId, ownerId, chapterId)` | Publishes a never-published chapter now (scheduled-publication behaviour: `ChapterPublished`, authors and reading-list notified, no credit). `true` when this call published it; `false`, nothing changed, when the story is deleted, `ownerId` is not an author, the chapter is missing / of another story / ever published / has its own `publish_at` / has a blank text. Checks neither order nor date |
| `appendChapterCredit(storyId, chapterId, line)` | Appends `line`, escaped, as one `<p>` after the note of a chapter published once; no event, `last_edited_at` untouched; `false` otherwise |

## Events emitted

| Event | When |
|-------|------|
| `StoryCreated` | Story created |
| `StoryUpdated` | Story metadata updated |
| `StoryDeleted` | Story hard-deleted |
| `StoryVisibilityChanged` | Visibility field changed (on create or update) |
| `StoryExcludedFromEvents` | `is_excluded_from_events` toggled to `true` |
| `StoryModeratedAsPrivate` | Moderator forced story to private visibility |
| `StorySummaryModerated` | Moderator cleared story description |
| `StoryCoverModerated` | Moderator reset story cover |
| `ChapterCreated` | Chapter created |
| `ChapterUpdated` | Chapter content or metadata updated |
| `ChapterPublished` | Chapter transitions to published |
| `ChapterUnpublished` | Chapter unpublished by author |
| `ChapterUnpublishedByModeration` | Chapter unpublished by a moderator |
| `ChapterDeleted` | Chapter deleted |
| `ChapterContentModerated` | Moderator emptied chapter content |
| `ChapterCommentNotificationsBackfilled` | Admin backfill command ran |
| `ModeratorAccessedPrivateStory` | Moderator viewed a private story |
| `ModeratorAccessedPrivateChapter` | Moderator viewed a private chapter |

## Listens to

| Event | Listener | Action |
|-------|---------|--------|
| `Auth::UserRegistered` | `GrantInitialCreditsOnUserRegistered` | Grant 5 initial chapter credits |
| `Auth::UserDeactivated` | `SoftDeleteStoriesOnUserDeactivated` | Soft-delete the stories by that author that have no active author left |
| `Auth::UserReactivated` | `RestoreStoriesOnUserReactivated` | Restore soft-deleted stories and chapters |
| `Auth::UserDeleted` | `RemoveStoriesOnUserDeleted` | Hard-delete all stories |
| `Auth::UserDeleted` | `RemoveChapterCreditsOnUserDeleted` | Delete the `story_chapter_credits` row |
| `Comment::CommentPosted` | `GrantCreditOnRootCommentPosted` | Grant 1 credit (root comment, published chapter, non-author, first per user/chapter) |
| `Comment::CommentPosted` | `MarkChapterReadOnRootCommentPosted` | Mark chapter as read for the commenter |
| `Comment::CommentPosted` | `NotifyOnChapterComment` | Notify story authors via `ChapterCommentNotification` |
| `Comment::CommentDeletedByModeration` | `DecreaseCreditsOnCommentDeletedListener` | Revoke 1 credit |

## Non-obvious invariants

**Slug format.** Both story and chapter slugs are stored as `{base}-{id}`. Use `SlugWithId::build($base, $id)` to generate and `SlugWithId::extractId($slug)` to parse. Never hand-craft slugs — this breaks URL resolution. On creation, a temporary random slug is inserted first, then replaced after the record has an ID.

**TW IDs when disclosure is not `listed`.** When `tw_disclosure` is `no_tw` or `unspoiled`, the `story_trigger_warnings` rows must be cleared on save. The model does not enforce this — the service layer does. Skipping this leaves orphaned TW rows that appear in API responses.

**Chapter credits: check before storing, spend first in the transaction.** A chapter save costs 1 on creation plus 1 per freshly uploaded image (`ChapterContentResolver::countNewUploads`; library/saved paths are free). `ChapterService` checks the balance *before* `resolve()` stores any file (0 credits on create stays a 403 `AuthorizationException`; any other shortfall is a `credits` `ValidationException`), then calls the guarded `ChapterCreditService::trySpend($userId, $cost)` as the *first* statement of the save transaction, before any write or event. Do not reorder: storing before the check keeps files of a rejected save, and spending late leaves listener side effects behind on rollback. No refund on delete/replace.

**Soft delete vs. hard delete.** `SoftDeleteStoriesOnUserDeactivated` calls `softDeleteStoriesByAuthor`; `RemoveStoriesOnUserDeleted` hard-deletes. A co-authored story is soft-deleted only once every author is deactivated (one `AuthPublicApi::getUsersById` call); reactivating any author restores it; account deletion still hard-deletes every co-authored story. These are separate listeners for separate events — do not merge them.

**`story_chapter_credits` has no FK to `users`.** Cross-domain FK to `users` is prohibited by architecture. The credits row is cleaned up explicitly by the `RemoveChapterCreditsOnUserDeleted` listener on `UserDeleted`.

**Chapter sort order increments by 100.** New chapters append at `max(sort_order) + 100`. The `SparseReorder` helper re-spaces all chapters when an explicit reorder is requested. Never insert at a fixed offset.

**`ChapterObserver` computes word and character counts.** `word_count` and `character_count` on `story_chapters` are set by the observer on `saving`. Do not set these fields manually in service code.

**Themed cover falls back to `default` on genre removal.** In `StoryService::updateStory`, if the themed cover's genre slug is no longer among the selected genres, `cover_type` is reset to `default` and `cover_data` is cleared before saving.

**`StoryService::searchStories` enforces role-based visibility.** The service always removes `community` from the visibility filter when the current user does not have the `user-confirmed` role, regardless of what the caller passed in. Do not bypass this by calling the repository directly.

**Every stored chapter image path must be reported by `ChapterMediaUsageProvider`.** Registering that provider makes `chapters/{userId}` a *claimed* folder, and the Media GC only spares a folder in which nothing at all is claimed. So any new place that stores an image path outside `story_chapters.content_blocks` must be added to `usedPaths()` **in the same commit**, or the GC deletes the files it never heard about. The query is `withTrashed()` on purpose: soft-deleted chapters keep their blocks, and sweeping their images would make a restore bring back a chapter full of dead images. Under-reporting destroys user data; over-reporting only leaks a file — when in doubt, report.

**Chapter `publish_at` is local on the wire, UTC everywhere else.** The chapter form uses `<x-shared::datetime-local-input submit="local">`: it posts the local time as typed plus a hidden `timezone`, and `ChapterRequest` resolves it. The component's `value` must be UTC, so `chapters/partials/form.blade.php` converts `old('publish_at')` back to UTC with `old('timezone')` before passing it (the DB value is already UTC). Removing that conversion makes a validation error redisplay the time shifted by the offset. The date input's `min` is the server date (`now()->toDateString()`); `after:now` validation is the real guard. Covered by `EditChapterTest` / `CreateChapterTest`.

**The draft methods never touch the text of a chapter published once.** `getChapterDraft()` / `saveChapterDraft()` / `publishChapterDraft()` (`ChapterDraftService`) are the only door by which a member who is not an author changes a chapter. They refuse any chapter with `first_published_at` set, even unpublished since, and re-check the story and its owner themselves, inside the transaction and under a row lock on the chapter: their checks must hold even when the caller's are wrong. Never widen them, and never let a caller pass `ownerId` from a request. `appendChapterCredit()` is the one exception, and it only appends to the note.

**Chapter deletion purges comments.** `ChapterService::deleteChapter` calls `CommentMaintenancePublicApi::deleteFor('chapter', $id)` before `forceDelete()`. Story deletion in `StoryService::deleteStory` also calls this for each chapter. This is the only way to clean cross-domain comment data.

**`StoryPreferenceService` is a container singleton and memoizes for the whole request.** It is bound in `StoryServiceProvider::register()`; that binding is what makes the memo useful, since Blade resolves it with `app(...)` once per card. The consequence for tests: the container is not rebuilt between two HTTP calls inside one test, so a test that flips one of the two preferences *between* two requests must call `app()->forgetInstance(StoryPreferenceService::class)` afterwards, or split into two test cases. Setting the preference before the first request needs nothing.

**The rendered chapter body must stay a single `[data-quote-article]` root.** In `chapters/show.blade.php`, the Quote domain's `<x-quote::author-heat>` component wraps `<article data-quote-article>{!! $vm->chapter->content !!}</article>`, and both that component and the reader-side quoting toolbar re-anchor saved passages by walking that single DOM subtree. If you split the chapter body across multiple containers, add another rich-text region inside it, or otherwise stop rendering it as one `[data-quote-article]` root, reader quotes and the author heat map silently lose their anchoring. This is not enforced by any test that fails loudly — check it by hand when touching this view.

**`/stories/{slug}` matches everything below it.** The show routes use `->where('slug', '.*')`, so a route another domain declares under `/stories/{slug}/…` is swallowed by `stories.show` unless it is registered first. Fanart loads its web routes in its provider's `register()` (every `register()` runs before any `boot()`) for this reason; a new domain adding `/stories/{slug}/…` routes must do the same.

## Registry integrations

- **CommentPolicyRegistry** (`Comment` domain) — registers `'chapter'` policy with `ChapterCommentPolicy`.
- **MediaUsageRegistry** (`Media` domain) — registers `ChapterMediaUsageProvider`, which reports the image paths of every chapter (including soft-deleted ones) so the Media GC does not sweep them.
- **EditorBlockRegistry** (`Editor` domain) — registers the `chapter-choice` block type (`ChapterChoiceBlockType`); see the README's "Chapter choice block".
- **ModerationRegistry** (`Moderation` domain) — registers `'story'` and `'chapter'` topics with `StorySnapshotFormatter` and `ChapterSnapshotFormatter`.
- **NotificationFactory** (`Notification` domain) — registers 7 notification types: `ChapterCommentNotification`, `CoAuthorChapterCreated/Updated/DeletedNotification`, `CollaboratorRoleGiven/Removed/LeftNotification`.
- **ConfigPublicApi** (`Config` domain) — registers feature toggles `story.theme_covers_enabled` and `story.custom_covers_enabled` (both default `false`).
- **AdminNavigationRegistry** (`Administration` domain) — registers the story moderation index page under admin navigation (priority 10, roles: moderator/admin/tech-admin).
- **ProfileTabRegistry** (`Profile` domain) — registers the `stories` tab (order 20, the profile's default landing tab) and the `comments` tab (order 30, gated by `CommentsTabVisibility`).
- **SettingsPublicApi** (`Settings` domain) — registers the `hide-comments-section` boolean (default `false`) into *Profile's* settings tab and privacy section, inside `app->booted()` so those exist first. Story owns it because it gates Story's comments tab; `ProfileCommentsPolicy` is the only reader. The stored `domain` column is `profile` (the settings tab id), not `story`.
  Story also owns its **own** tab `stories` (`TAB_STORIES`, order 15) with the section `reading` (`SECTION_READING`) and two booleans defaulting to `false`: `hide-trigger-warnings` (`KEY_HIDE_TRIGGER_WARNINGS`) and `hide-stories-with-tw` (`KEY_HIDE_STORIES_WITH_TW`). Read them through `StoryPreferenceService`, never through `SettingsPublicApi` directly — see the invariant below. Both registrations run from the same `app->booted()` closure but from **separate** methods: `registerSettings()` returns early once its own parameter exists, so appending to it would silently skip on a second boot.
