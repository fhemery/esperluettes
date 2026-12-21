# Takt

Takt (`~/ws/software-factory`, the `takt` command) builds Esperluettes
unattended: it pulls tasks that are `READY`, runs their stations in a worktree
under `.takt/worktrees/<slug>`, parks what needs the manager, and merges
through a pull request. `/next-task` and `/continue-task` stay as the manual
way through the loop ([`loop/README.md`](loop/README.md)).

## Before the line: `/add-task`, then `/plan-task`

- `/add-task` files the entry and its `00-request.md`, as before. An `auto`
  entry (a chore) is then committed and made ready at once with
  `takt ready <slug>`: the line builds it from the request alone.
- `/plan-task <slug>` runs REFINE, then DESIGN+PLAN, interactively: the same
  subagents as the loop, asking only about blocking points. It commits the
  task folder on `main` (`CONTEXT.md` is tracked, so the line's worktree sees
  the plan) and runs `takt ready <slug>`.
- `takt ready` runs the ready check (`pnpm --silent backlog ready-check`):
  `00-request.md` exists; for a task, §1–§3 of `CONTEXT.md` are written and
  every phase row has its section; nothing in the folder is uncommitted. On a
  pass, the entry becomes `READY`, committed alone on `main`.

## The backlog, as Takt reads it

`pnpm --silent backlog queue|checkpoints|mark|brief|model|ready-check`
(`scripts/takt/backlog.js`) reads and writes
[`BACKLOG.md`](../docs/Feature_Planning/BACKLOG.md) and the task folders.

| Item | What it is |
|------|------------|
| `task` | an `interactive` entry; its checkpoints are its phases |
| `phase` | a row of `CONTEXT.md` §3.1, id `<slug>-phase-<n>` (`-phase-2v` for a checkpoint row) |
| `chore` | an `auto` entry, worked as one piece |

| Takt state | Backlog status |
|------------|----------------|
| `draft` | `TODO`, `WIP:REFINE`, `WIP:DESIGN`, `WIP:PLAN`, `BLOCKED:<reason>` |
| `ready` | `READY` |
| `in-progress` | `WIP:BUILD (n/m)`, the counter moved by each phase's mark |
| `built` | `BUILT` |
| `approved` | `APPROVED` |
| `done` | under `## Done` (WRAP archived it); a mark on it changes nothing |
| `cancelled` | `CANCELLED` |

A phase's status is its row's last cell: `TODO`, `WIP`, `BUILT`, `DONE`,
`CANCELLED`. The model is chosen from the entry's `complexity:N`: haiku at
1–2, sonnet at 3–4, opus at 5; a phase marked **risky** gets opus.

### The calls of the next contract

Takt's next engine asks for less, and `scripts/takt/backlog.js` already answers
it; nothing in `factory.json` calls these yet.

- `unit <slug>`: the whole unit as one document. A risky phase asks for opus
  and a checkpoint; a `2v` row is no task, it puts a checkpoint on the phase
  before it.
- `visual-checkpoint`: exit 0 when a `v` row follows one of `TAKT_TASKS`, 1
  when none does, 2 when it cannot tell.
- `close <slug> done|cancelled`: writes the backlog, commits nothing. `done`
  changes nothing once WRAP has archived the entry.
- `file <path>`: a bug or an improvement becomes a `TODO` entry with its
  `00-request.md`, always `interactive`; prints its slug, commits nothing.

## Two lines, chores first

| Line | Unit | Departments |
|------|------|-------------|
| `chores` | `chore` | `fix`, `close`, `release` |
| `features` | `task` | `build`, `review`, `release` |

- `build`, per phase: `phase-implementer` → `pnpm run gate --quick` →
  `verifier` (Takt's template, against the phase's Acceptance). A fail returns
  to the implementer; a third return parks.
- `review`, once per task: findings (`phase-implementer`; passes at once when
  nothing was sent back) → `visual-verifier` (§3.2 checklist, screenshots) →
  `pnpm run build` → `pnpm run e2e` → `pnpm run gate --all` → **try-out**,
  the manager's human gate (`takt answer pass <slug>`, or
  `takt answer fail <slug> --reason "<feedback>"`) → `task-wrapper` (WRAP) →
  `pnpm run gate --quick`. Any fail before the try-out, and the try-out's
  fail, returns to findings; a fourth return parks.
- `fix`, a chore as one piece: `phase-implementer` → gate → `verifier` →
  build → e2e → gate `--all`; `close`: `task-wrapper`, then the gate. No
  human gate: the manager sees a chore on `main`.
- `release`, shared, one unit at a time: `scripts/takt/merge.js` merges `main`
  in if it moved, pushes the branch, opens its PR, waits for the PR's checks
  (CI runs on pull requests only), merges with a merge commit; then
  `scripts/takt/workspace.js teardown` stops the worktree's Sail stack.
- After a merge: the improver. After a park: triage, then the improver.

## The worktree's app

`workspace.prepare` runs `node scripts/takt/workspace.js prepare` in each new
worktree: `.env` from the main checkout's, its ports shifted by a free offset
from 10 (so `:90`, `:5183`, `:8090`, `:3316` for the first), `.env.e2e`
pointed at the shifted e2e port (and hidden from `git status`), `vendor/`
installed through the `sail-8.4/app` image (no PHP on the host),
`pnpm install`, `sail up -d`, and a fresh database migrated and seeded. A
resume keeps the ports. A parked unit keeps its stack running until it is
resumed, or removed by hand (`./vendor/bin/sail down -v` in its worktree).

The pre-commit hook skips deptrac and the tests in a Takt worktree: the gate
station has run them.

## Station reply

An agent knows it is a station when its prompt starts with the item
(`Phase 2 of task <slug>`, `Task <slug>`, `Chore <slug>`) instead of an
orchestrator's words. Then nobody answers: it never asks, commits nothing,
changes no backlog or phase status (the adapter does), and its last line is
exactly one line:

`RESULT: {"outcome":"pass","reason":"","evidence":[],"measures":{},"awaiting":[],"subject":""}`

- `pass` / `fail` / `park`; `reason` one sentence (empty on `pass`);
  `evidence` the files and result lines that show it.
- A question it would have asked: `park`, the question and its options in
  `reason`. The manager answers with `takt instruct`; the answer comes back
  in the next prompt.
- `subject`: the commit message of the work, as the `commit` skill writes it,
  on the agent that changed code; elsewhere empty.
- A prompt with `Your earlier work was sent back.` is fix mode: fix what it
  says and nothing else.

| Agent (station) | `pass` | `fail` | `park` |
|-----------------|--------|--------|--------|
| phase-implementer (`build`, `fix`) | acceptance holds, narrow checks green | never | underspecified, a security or privacy rule unclear |
| phase-implementer (`findings`) | the findings fixed; nothing sent back: at once, nothing changed | never | as above |
| visual-verifier (`visual`) | every checklist row OK; screenshots in `$TAKT_EVIDENCE/shot-*.png` | the rows not OK, in `reason` | the app does not start |
| task-wrapper (`wrap`) | record written, entry archived | never | never |

## Not checked yet

To prove in a rehearsal (`takt run --here --no-merge --only <slug>`, a small
chore first):

- `workspace.js prepare` from a fresh worktree: composer through the Sail
  image, `sail up` on shifted ports, the seeded database;
- `pnpm run e2e` against the worktree's stack on the shifted port;
- the agents recognise they are stations and end with a `RESULT:` line;
- the PR's checks are found by `gh pr checks` once the branch is pushed.
