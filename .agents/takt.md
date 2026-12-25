# Takt

Takt (`~/ws/software-factory`, the `takt` command) builds Esperluettes
unattended. The project hands it one unit of work as a document; Takt builds it
as [`factory.json`](../factory.json) says, merges it through a pull request, and
calls the project back only to say that it is done, or that it found a bug. Its
contract is `docs/contract.md` in Takt's repository. `/next-task` and
`/continue-task` stay as the manual way through the loop
([`loop/README.md`](loop/README.md)).

## Handing a unit over: `/refine`, `/plan-task`

- `/refine` is the one command for a new feature, bug or chore: it files the
  entry and its `00-request.md`, and makes it ready with the user. An `auto`
  entry (a clear bug, a chore) is built from the request alone, so the request
  is what it refines; for an `interactive` one it runs `/plan-task`. With
  "later", it only files. It also takes the slug of an entry already filed. One
  that is `READY` is reworked: `takt hold`, the change, the push, `takt submit`
  again; the phases already built stay built.
- `/plan-task <slug>` runs REFINE, then DESIGN+PLAN, interactively: the same
  subagents as the loop, asking only about blocking points.

Both write `READY` in the backlog, in the commit that carries the task folder on
`main`, push `main`, then run `takt submit <slug>`: Takt reads the `main` of
`origin`, never the local one. `/plan-task` pushes by itself, a plain push of
`main` alone; `/refine` asks first. `READY` means Takt has it: `/next-task` no
longer takes it. The backlog does not follow what Takt does with it after that;
`takt` shows it.

`refine`, on each line of `factory.json`, is what Takt shows the user to type. It
follows the arguments of `/refine`.

Takt then runs the ready check: `00-request.md` exists; for a task, §1–§3 of
`CONTEXT.md` are written and every phase row has its section; nothing in the
folder is uncommitted.

## The calls

[`backlog.js`](../scripts/takt/backlog.js) (`pnpm --silent backlog <call>` by
hand) reads and writes [`BACKLOG.md`](../docs/Feature_Planning/BACKLOG.md) and
the task folders. It never commits: Takt does. A refusal exits 1 with its reason.
`file` and `close … cancelled` run in a worktree of `main` where nothing is
installed, so these scripts import no package, and Takt runs them with `node`.

| Call | |
|------|-|
| `unit <slug>` | prints the unit |
| `close <slug> done` | WRAP has archived the entry on the branch, so this changes nothing; an entry it left goes under `## Done` |
| `close <slug> cancelled` | the entry becomes `CANCELLED` |
| `file <path>` | a page of Takt (`kind`, `title`, `unit`, then what was seen, where, and what was expected) becomes a `TODO` entry with its `00-request.md`; prints its slug. Always `interactive`: it is planned with the manager before it is built |
| `ready-check` | the check above |
| `visual-checkpoint` | exit 0 when a `v` row follows one of `TAKT_TASKS`, 10 when none does (the step is skipped), 1 when it cannot tell (the foreman's) |

What `unit` makes of the backlog:

| Backlog | Unit |
|---------|------|
| an `interactive` entry | a `task`; its tasks are the rows of `CONTEXT.md` §3.1, `phase-<n>` |
| an `auto` entry | a `chore`, one task, read from `00-request.md` alone |
| a phase marked **risky** | `model: opus`, and a `checkpoint` |
| a `2v` row | no task: a `checkpoint` on the phase before it |
| a `CANCELLED` row | left out |
| `complexity:N` | the model: haiku at 1–2, opus at 5; at 3–4 none is named, the agent's own is sonnet |

A long title, of the unit or of a task, is cut so that `feat: <id> <title>`, the
message of a task and of the merge, fits commitlint's 100 characters. The other
messages of `commits` in `factory.json` hold no title.

## Two lines, chores first

| Line | Takes | Departments |
|------|-------|-------------|
| `chores` | `chore` | `build`, `finish` |
| `features` | `task` | `build`, `review` |

- `build`: `phase-implementer` on each phase; at each checkpoint, `pnpm run gate
  --quick`, `verifier` (the phases' Acceptance), and, where a `v` row asks for
  it, `visual-verifier` in checkpoint mode. The end of the unit is always a
  checkpoint.
- `finish`, a chore: the build, `pnpm run e2e`, `pnpm run gate --all`, then
  `task-wrapper`. No human gate: the manager sees a chore on `main`.
- `review`, a task: `visual-verifier` writes the browser specs; the build and
  `pnpm run e2e`; `visual-verifier` looks and judges, its filled checklist in
  its reply; `pnpm run gate --all`; the **try-out**, the manager's; then
  `task-wrapper`.
- A check that says no goes to `phase-implementer`, then the department's gates
  run again. After one fix (three in `review`), the foreman takes over.
- The merge: `main` comes in, `pnpm run gate --all`, `close`, then the pull
  request, which waits for its checks (CI runs on pull requests only). Nothing
  runs on `main` afterwards.

The agents are those of the manual loop, in `.claude/agents/`. **They never
mention Takt**: what is particular to a step is its `mission` in `factory.json`,
and Takt tells them the rest (nobody answers, no commit, no status, how to
reply). `scripts/takt/factory.test.js` holds the definition to the agents and
scripts it names.

## The worktree's app

`node scripts/takt/workspace.js prepare` runs in each unit's worktree, when it is
made or started again: `.env` from the main checkout's, its ports shifted by a
free offset from 10 (so `:90`, `:5183`, `:8090`, `:3316` for the first),
`.env.e2e` pointed at the shifted e2e port (and hidden from `git status`),
`vendor/` synced with `composer.lock` on every run, through the `sail-8.4/app` image (no PHP on the host),
`pnpm install`, the Playwright Chromium (`pnpm run e2e:setup`, nothing downloaded when
it is there), `sail up -d`, and the database migrated and seeded only when it has no
migrations table (`migrate:status` fails): a stopped or downed stack keeps its
data. A restart keeps the ports. `workspace.js teardown` stops the stack and drops its
volume before the worktree is removed. Both refuse the main checkout (exit 1).
`pnpm run worktree:setup` and `worktree:teardown` run the same two commands in the
current worktree, for any worktree not made by Takt.

The browser driver reads `APP_URL` of that `.env`: an agent looks at the app of
its own branch.

The pre-commit hook skips deptrac and the tests in a Takt worktree
(`.takt/worktrees/`): the gates run them on the commit.

## Not checked yet

No unit was built with this definition yet. To prove on a small chore first:

- `pnpm run e2e` against the worktree's stack on the shifted port;
- a gate leaves `git status` clean after `visual-verifier`'s before/after
  comparison.
