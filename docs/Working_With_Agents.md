# Working with agents

Features in this project are built by coding agents running a fixed six-step
loop. This page is the operator's view: which command to type, when, and how to
run two sessions at once. The protocol itself — what each step produces and why
the boundaries are where they are — lives in
[`.agents/loop/README.md`](../.agents/loop/README.md).

`.agents/` is tool-agnostic: Claude Code, Codex or a human can run the loop by
reading it. `.claude/` holds only thin shims.

## The loop

```
REFINE → DESIGN → PLAN → BUILD → VERIFY → WRAP
```

| Step | Produces | Talks to you? |
|------|----------|---------------|
| REFINE | `CONTEXT.md` §1 + a complexity rating /5 | only on blocking points |
| DESIGN | `CONTEXT.md` §2 | only on tradeoffs that are costly to reverse |
| PLAN | `CONTEXT.md` §3 | almost never |
| BUILD | code + tests, one subagent per phase | no |
| VERIFY | `shots/`, filled QA checklist | no |
| WRAP | `README.md`, backlog update | no |

Everything lives in `docs/Feature_Planning/<slug>/`, and the backlog that points
at those folders is
[`docs/Feature_Planning/BACKLOG.md`](Feature_Planning/BACKLOG.md).

## Commands

| Command | What it does |
|---------|--------------|
| `/refine <feature or bug>` | the way in, for features and for bugs: refines it with you until it is ready, writes it in the backlog, commits, asks before it pushes `main`, then `takt submit`. Add "later" to only file it |
| `/refine <folder>` | the same for an entry already filed; one that Takt has is held, reworked and submitted again |
| `/plan-task <folder>` | REFINE and DESIGN+PLAN with you, then `takt submit`: Takt builds, verifies, waits for your try-out, wraps and merges by PR |
| `/next-task <folder>` | start that task at REFINE |
| `/next-task` | start the first `TODO` row — single-session only, see below |
| `/continue-task` | resume the `WIP` task at whatever step its files say it reached |

Takt (the `takt` command) runs the second half unattended: `takt factory run`
builds what was submitted, `takt factory status` and `takt serve` show where they
are, and a task waits for you at its try-out (`takt factory answer <folder> pass`,
or `takt factory answer <folder> fail --text "…"`). How it is set up:
[`.agents/takt.md`](../.agents/takt.md). `/next-task` and `/continue-task`
remain the manual way through all six steps.

Each task has one working file, `CONTEXT.md`: every agent leaves a short
handoff note in it for the next one, and WRAP compacts it into the archived
record (archiving happens by default, no confirmation).

REFINE and DESIGN+PLAN each run in their own subagent and chain on their own:
they ask you only when a point is blocking, otherwise they record their
judgement calls as assumptions in `CONTEXT.md` and the loop moves on. REFINE
rates the task's complexity out of 5: on 1–2 the same agent also writes the
design and plan (fewer agents, fewer tokens); on 5 the task is split and the
remaining slices land in the backlog.

The `Mode` column in the backlog controls how often the loop stops:
`interactive` stops once after PLAN so you can review the assumptions before
BUILD, `auto` runs to the end and reports once (and never interviews). Use
`auto` for bugfixes and chores.

## Definition of done

```bash
pnpm run gate            # docs + deptrac + php tests + vitest + e2e type-check + vite build
pnpm run gate --quick    # skip the asset build
pnpm run gate --all      # ignore change detection, run everything
```

The gate scopes itself to what the branch changed (commits since `main` plus
the working tree): PHP tests run for the impacted domains and their deptrac
dependents, vitest/vite are skipped when no JS or CSS was touched, and the e2e
type-check (`tsc -p e2e`) runs only when `e2e/`, `playwright.config.*`,
`package.json` or `pnpm-lock.yaml` changed.

Green, or the work is not finished. Every BUILD phase ends here.

## Running two sessions in parallel

Two agents can work the loop at the same time, each in its own git worktree.

### Create one

```bash
pnpm run worktree b           # ../esperluettes-b, on a new branch `b`
cd ../esperluettes-b
pnpm run worktree:setup       # vendor/, node_modules/, Chromium, assets, stack, database
```

`pnpm run worktree` does the part that is easy to get wrong: it copies your
`.env` and shifts the host ports, because `docker-compose.yml` binds `:80`,
`:5173`, `:8080` and `:3306` on the host and two stacks cannot both have them.
With `--offset=1` (the default, incremented per existing worktree) the second
instance is on `:81`, `:5174`, `:8081`, `:3307`. It also gives the instance its
own `SESSION_COOKIE`: cookies are **not** port-scoped, so without that, logging
into one instance logs you out of the other.

The rest isolates itself. `docker-compose.yml` declares no `name:`, so Compose
derives the project name from the directory basename — a worktree in a
different directory gets its own containers, network and MySQL volume for free.
PHP tests run on in-memory SQLite (`phpunit.xml`), so two gates never contend
over a database either.

`pnpm run worktree:setup` installs what is gitignored and per worktree: `vendor/`
(through the `sail-8.4/app` image, so no PHP is needed on the host; it matches
`composer.lock` on every run), `node_modules/`, the Playwright Chromium, the
asset build; then it starts the stack and, the first time, migrates and seeds the
database. Run it again after a pull: it keeps `.env`, the ports and the data.
The Docker image is shared, so `sail up` does not rebuild it. It also works in
a worktree made by an agent session (`.claude/worktrees/…`). It, like
`worktree:teardown`, refuses to run in the main checkout (exit 1): it would
reset your development database.

### Use it

**Say which task each session takes, before starting either.** That is the whole
coordination protocol:

```
session A:  /next-task annotations
session B:  /next-task statistics-profile
```

Agents do not pick entries for themselves when more than one session is open —
a bare `/next-task` in that situation makes them stop and ask. Selection is
yours because only you can see both sessions.

Pick tasks from **different domains**. The backlog's status field flags the
overlaps deliberately: `chapters-multi-edit/` and `annotations/` both rework
per-block anchoring, and `editor-domain-visual-qa/` is meant to land before
`chapters-multi-edit/` moves the DOM again. Two sessions on tasks like those
produce a merge nobody wants to review, however clean the mechanics are.

Task folders are per-slug, so the planning artifacts never collide. The only
shared file is `BACKLOG.md`, where each task is one line (deliberately not a
markdown table — column padding would get rewritten on every edit) and each
session edits only its own entry. If the two entries happen to sit within a
few lines of each other, git may raise a one-line conflict when the second
branch merges — keep both entries.

### Delete one

```bash
git worktree remove ../esperluettes-b     # add --force if it has stray files
git branch -d b                           # once merged
```

Run `pnpm run worktree:teardown` inside it first: it stops the containers and
drops the database volume of that worktree only. Removing the directory by hand leaves a stale entry — `git worktree prune`
clears that.

### A trap worth knowing

The git stash stack is **shared across all worktrees**. A bare `git stash pop`
in one worktree can restore another's work. Use a temporary WIP commit instead,
or `git stash push -m "<tag>"` and `apply` the entry you find by that tag.
