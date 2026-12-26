# Critical rules
1. Don't assume. Don't hide confusion. Surface tradeoffs.
2. Minimum code that solves the problem. Nothing speculative.
3. Touch only what you must. Clean up only your own mess.
4. Define success criteria. Loop until verified.

# Environment Commands

## Docker/Sail Commands
- Use `sail` instead of direct PHP/Composer commands
- To run all tests : `./vendor/bin/sail artisan test:parallel`
- To run specific tests: `./vendor/bin/sail artisan test [--filter=<your filter>] [list of domains to tests]`
- Composer : `./vendor/bin/sail composer` 
- Deptrac : `./vendor/bin/sail composer deptrac`
- Artisan commands: `./vendor/bin/sail artisan`

# How work is organised

Features go through a six-step loop defined in `.agents/loop/README.md`:
REFINE → DESIGN → PLAN → BUILD → VERIFY → WRAP. The backlog is
`docs/Feature_Planning/BACKLOG.md`; entry points are `/next-task` and `/continue-task`.
With Takt, `/plan-task` runs REFINE to PLAN and the factory runs the rest
(`.agents/takt.md`).
Per-step instructions live in `.agents/skills/<step>/SKILL.md` and are
tool-agnostic — `.claude/` only holds shims.

Finished features are summarised in `docs/Feature_Planning/<slug>/README.md`.
Read that first; the full `01`–`03` documents only when it points you there.

**A domain's `README.md` / `AGENTS.md` must never reference
`docs/Feature_Planning`.** Same for **`docs/adr/**`** — ADRs are durable and
must not link into planning folders (active or `_done/`). Planning docs are
working memory for a task in flight — renamed, split and deleted when it wraps.
Fold what matters into the domain docs or the ADR instead. Planning may link to
code docs / ADRs, never the reverse. Use the `write-adr` skill for new ADRs.

## Definition of done
- `pnpm run gate` — docs + deptrac + PHP tests + vitest + e2e type-check + asset build. Green, or
  the work is not finished. `-- --quick` skips the asset build. Steps are scoped
  to what the branch changed; `-- --all` forces the full run.
- `pnpm run e2e` — Playwright, for features with browser-only behaviour. Kept
  out of the gate because it needs the app running; see `e2e/README.md`.

# Functional knowledge
- a Confirmed user is a user with role `user-confirmed`
- a non-confirmed user is a user with role `user`

# Architecture details
- Domain Oriented Architecture, modules in app/Domains
- No code should be written outside of app/Domains/<domain> subfolders unless explicitly requested
- Controllers call models and database through services.
- Refer to docs/Domain_Structure.md whenever creating a file

## Domain Registry

| Domain | Path | Responsibilities | Tables |
|--------|------|-----------------|--------|
| **Administration** | `app/Domains/Administration` | Custom admin panel layout, navigation registry (`AdminNavigationRegistry`), logs viewer, maintenance mode |
| **Auth** | `app/Domains/Auth` | User authentication (Breeze), registration, roles, activation codes, promotion requests |
| **Calendar** | `app/Domains/Calendar` | Time-bound activities with a plugin-based activity-type registry; each type is a sub-module under `Private/Activities/`, may own tables, routes, notifications and an admin config panel. Four types: Jardino (word-count challenge), Secret Gift (gift exchange), Collaborative Story (*Écriture collaborative*: sign-up with availability and an optional base story from the site's « Le Jardin » account, a Config parameter), Quote Contest (*Concours de citations* — readers enter quote-book passages into categories, then vote anonymously) | `calendar_activities` (+ per-type tables) |
| **Comment** | `app/Domains/Comment` | Pluggable comment system with per-entity policy registry; consumed by Story, News, etc. |
| **Config** | `app/Domains/Config` | Site configuration and feature toggles, readable by other domains via `ConfigPublicApi` |
| **Dashboard** | `app/Domains/Dashboard` | Authenticated user dashboard page |
| **Discord** | `app/Domains/Discord` | Discord bot integration; user connection via code exchange |
| **Editor** | `app/Domains/Editor` | Rich-text and block-based content authoring: the `<x-editor::rich-text>` / `<x-editor::multi>` components with their self-loaded Quill assets and toolbar presets, and block-document rendering to sanitized HTML via `EditorPublicApi`; owns no table | *(none)* |
| **Events** | `app/Domains/Events` | Domain event bus and audit log infrastructure; cross-domain communication backbone |
| **Fanart** | `app/Domains/Fanart` | Reader fanart (images and sounds) and author artworks per story, reviewed by the authors, stored privately and shown to confirmed users only; fanartiste role and role requests | `fanarts`, `fanart_fanartists`, `fanart_role_requests` |
| **FAQ** | `app/Domains/FAQ` | FAQ categories and questions with admin panel |
| **Follow** | `app/Domains/Follow` | User follow relationships, follow button on profiles, Following profile tab, new-follower and new-story notifications for followers | `follow_follows` |
| **Home** | `app/Domains/Home` | Home page, aggregates data from multiple domains |
| **Media** | `app/Domains/Media` | Path-addressed image handling: upload, responsive variants, reuse picker, usage-provider registry + swept GC (`media:gc`), and the `<x-media::image>` / `<x-media::image-field>` / `<x-media::sound-field>` components. Also a private half — images and raw files (`storePrivateFile`, e.g. gift sounds) stored off the public disk, with no URL and no variants, streamed back (Range-capable) by the consumer after its own authorization check. Sole entry point `MediaPublicApi`; owns no tables. | *(none)* |
| **Moderation** | `app/Domains/Moderation` | User reporting with pluggable topic registry; moderators review reports in the admin panel |
| **News** | `app/Domains/News` | News articles with publish/unpublish workflow and homepage carousel |
| **Notification** | `app/Domains/Notification` | Cross-domain user notification system with extensible content types |
| **Profile** | `app/Domains/Profile` | User profile, picture, bio, social links |
| **Quote** | `app/Domains/Quote` | Personal reader "quote book": save chapter passages with a private note, client-side re-anchoring, public/private profile Citations tab, author notification, in-chapter author heat map/summary of quoted passages (note-free) | `quotes` |
| **ReadList** | `app/Domains/ReadList` | Reading bookmarks ("pile à lire") with progress tracking and infinite scroll |
| **Search** | `app/Domains/Search` | Global search across stories and profiles; renders inline results below top bar |
| **Settings** | `app/Domains/Settings` | Extensible user preferences system; other domains register their own tabs/parameters |
| **Shared** | `app/Domains/Shared` | Shared components, CSS/JS, translations, common utilities used across all domains |
| **StaticPage** | `app/Domains/StaticPage` | Admin-managed static pages with publish/draft lifecycle; served via catch-all routes with slug-map caching | 
| **Statistics** | `app/Domains/Statistics` | Precomputed aggregate metrics (global and per-user), event-driven updates, admin stats page, embeddable display components | `statistic_snapshots`, `statistic_time_series` |
| **Story** | `app/Domains/Story` | Core domain: story and chapter CRUD, publication, credits, reading progress |
| **StoryRef** | `app/Domains/StoryRef` | Reference data for stories (genres, types, statuses, audiences, trigger warnings, etc.) |


# Laravel Coding Standards

## Models
Use PHP attribute syntax (Laravel 13+) instead of property declarations:

```php
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Attributes\Hidden;

#[Table('my_table')]                          // replaces: protected $table
#[Table('my_table', timestamps: false)]       // replaces: public $timestamps = false
#[Table('my_table', key: 'user_id', incrementing: false)]  // replaces: $primaryKey + $incrementing
#[WithoutIncrementing]                        // shorthand for incrementing: false
#[WithoutTimestamps]                          // shorthand for timestamps: false
#[Fillable(['col1', 'col2'])]                 // replaces: protected $fillable
#[Hidden(['password'])]                       // replaces: protected $hidden
class MyModel extends Model {}
```

Rules:
- Always use PHP attributes for `$table`, `$fillable`, `$hidden`, `$incrementing`, `$timestamps`
- Keep `protected $casts` as a property — no attribute equivalent exists
- Keep `protected $primaryKey = null` as a property for composite-key models — `#[Table]` cannot set the key to null
- Add validation rules in model methods
- Use Eloquent conventions for foreign keys

## Controllers
- Use form requests for validation
- Follow RESTful naming conventions
- Do not use `Route::patch()` / HTTP PATCH — the production VPS's front-end (WAF/proxy) blocks the PATCH verb and resets the connection, while GET/POST/PUT/DELETE work fine. Use PUT for update endpoints instead.

- Confirmed-only routes use middleware `['web', 'auth', 'compliant', 'role:user-confirmed']` (admins count as confirmed).

## Migrations
- Format: YYYY_MM_DD_HHiiss_<descriptive_migration_name>
- Always add `down()` methods
- Use foreign key constraints only for tables from same domain.
- Add indexes for search columns

# Frontend Guidelines
- Use Blade and AlpineJS best practices
- Use tailwind utility-first approach with responsive prefixes

# Database Design
- Use eager loading to prevent N+1 queries

# Code Quality Rules

## General Practices
- Follow PSR-12 coding standards

## Testing Considerations
- Write integration tests for most flows
- Write failing tests before implementing
- Shared Pest helpers live in the domain's `Tests/helpers.php`, never in a test file (file-local helpers collide under `test:parallel`)

## Security
- Always validate and sanitize user input
- Use CSRF protection on forms
- Implement proper authorization checks
- Never trust frontend data