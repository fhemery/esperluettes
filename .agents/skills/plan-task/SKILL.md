---
name: plan-task
description: Refine, design and plan one backlog task (a feature, or a bug that needs a plan) interactively, then hand it to Takt. Use when the user says "/plan-task <slug>", or asks to prepare a task for the factory; `/refine` runs it for a new one. Runs REFINE and DESIGN+PLAN as the loop does, commits the task folder on main with the entry `READY`, pushes main, and hands the task over with `takt submit`.
---

# Plan a task for the line

You are the **orchestrator** of the first half of the loop
([`.agents/loop/README.md`](../../loop/README.md)): REFINE, then DESIGN+PLAN.
BUILD, VERIFY and WRAP are Takt's ([`.agents/takt.md`](../../takt.md)). The
rules of `next-task` §4 hold here: you dispatch, you never write the spec or
the plan in this thread.

## 1. Select

The user names the task: `/plan-task <slug>`. Without one, list the `TODO`
entries of [`BACKLOG.md`](../../../docs/Feature_Planning/BACKLOG.md) and ask
which. Refuse an entry that is not `TODO`, `WIP:REFINE`, `WIP:DESIGN` or
`WIP:PLAN` (`READY` means Takt has it already: `/refine <slug>` reworks it), and
an `auto` one: it goes to the line from its request (`/refine <slug>`).

Called by `/refine`, skip the first two points of §2, which it has done, and
end after the commit of §5: it asks the user before it pushes and submits. It
may hand you a `READY` entry, to rework: change what the request changes, and
leave the sections of the phases already built as they are.

## 2. Set up, on `main`

- Work in the main checkout, on `main`. `git status --short` must be clean,
  apart from this task's folder; else stop and ask. `git pull --ff-only`.
- `git log --oneline origin/main..main` must be empty: §5 pushes `main`, and
  must publish nothing but the plan. Else show the commits and ask.
- `00-request.md` must exist: if not, ask for the request, as `next-task` §2
  says. `CONTEXT.md` must exist: copy the template if not.
- Set the backlog status to `WIP:REFINE`.

## 3. Refine, design, plan

Exactly as `next-task` §4, for the first two rows only, with its models:

1. `feature-refiner` (asks only about blocking points; rates the complexity;
   on 1–2 it writes §2 and §3 too). Write the rating into the backlog entry as
   `complexity:N` after the mode, if it is not there yet: Takt picks the
   builder's model from it.
2. On 3–5: `architect-planner` (DESIGN+PLAN; on 5 it may split the task and
   file the other slices as `TODO` entries — they need their own
   `/plan-task`).

Set `WIP:DESIGN` and `WIP:PLAN` as the steps pass.

## 4. Review with the user

This is the stop `interactive` mode makes after PLAN: show the phase index
(§3.1), the assumptions of §4 and the riskiest phase from §0. Wait for the
user's word. A change they ask for goes back to the agent that owns the
section.

## 5. Hand to the line

1. `pnpm --silent backlog ready-check <slug>`: fix what it names, through the
   owning agent. At this point only "changes not committed" may remain.
2. Set the entry to `READY`: handed over, so `/next-task` no longer takes it.
3. Commit the folder and the backlog line on `main`:
   `git add docs/Feature_Planning/<slug>/ docs/Feature_Planning/BACKLOG.md`,
   then `git commit -m "docs(planning): plan <slug>"` (the `commit` skill).
   Commit split slices' folders too. The ready check must now print nothing.
4. `git push origin main`: Takt reads the `main` of `origin`. This branch only,
   and never forced. If it is rejected because `origin` moved, `git pull
   --rebase origin main` and push once more; on a conflict or a second
   rejection, stop and give the user the reason.
5. `takt submit <slug>`. If it refuses, show the user its output in full, and
   say for each fault what to correct. The entry stays `READY`, and the same
   command hands it over later.
6. Report: the phase count, the model of each risky phase, and whether Takt took
   it. `pnpm --silent backlog unit <slug>` shows what it was given.

A plan is changed after that with `/refine <slug>`, which holds it in Takt first;
the phases already built stay built.
