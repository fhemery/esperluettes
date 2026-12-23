---
description: For features and for bugs (and chores) - refine one with the user until it is ready, write it in the backlog, commit, push on the user's yes, and submit it to Takt; or rework one that is READY already. "later" only files it
argument-hint: <the feature or the bug, in your words> | <slug of an entry> [later]
---

Take one feature, bug or chore and make it a unit Takt can build
([`.agents/takt.md`](../../.agents/takt.md)). Do **not** build it, and never
start Takt's engine (`takt start`, `takt run`, `takt factory run`).

If the user only wants it noted ("later", "just file it"), do steps 1, 3 and 4,
leave the entry `TODO`, commit nothing, and report.

## 1. The request

Take the request below; if it is empty, ask what it is. If it is the slug of a
`TODO` entry of `docs/Feature_Planning/BACKLOG.md`, skip step 3, and step 4 if
its `00-request.md` exists: that entry is the one to make ready. If it is the
slug of a `READY` entry, do step 2, then step 8.

**Which path:**

| Mode | For |
|------|-----|
| `auto` | a bug, or a chore, whose right behaviour the request can state in full: built from `00-request.md` alone |
| `interactive` | a feature; also a bug whose fix needs a decision, a table, a route, a permission or a new screen: it gets a spec and a plan |

## 2. The checkout

Work in the main checkout, on `main`. `git status --short` must be clean, then
`git pull --ff-only`, and `git log --oneline origin/main..main` must be empty:
step 6 pushes `main`, and must publish nothing else. Otherwise show what is
there and ask.

## 3. The entry

Pick a kebab-case slug and a title. The position is the bottom of the TODO list —
only look at `BACKLOG.md` if the request explicitly says this task blocks or is
blocked by another one, in which case grep for that entry's slug and pass
`after:<slug>` or `before:<slug>`. Then:

`pnpm run add-task --slug=<slug> --title="<title>" --mode=<mode> [--complexity=<1-5>] [--position=after:<slug>|before:<slug>]`

Pass `--complexity` only when the request makes it obvious (1 for a one-file
tweak, 4–5 for a new domain or cross-domain flow); it picks the model. The
script creates the task folder, copies `CONTEXT.md` (from the template), and
inserts the backlog line.

## 4. The request, written

Write `docs/Feature_Planning/<slug>/00-request.md` with the user's own words in
this shape — do not embellish, do not invent requirements.

```
# <Task title> — request

*Written by the user. Free form, may be three lines. Everything below is
optional prompting, not a form to fill.*

## What I want

<the ask, in the user's own words; for a bug: what is seen, where (page, role,
steps), and what was expected>

## Why

<the problem it solves, or the user it serves>

## Constraints or ideas I already have

<anything that should not be re-litigated during REFINE>

## Explicitly out of scope

<what the user already knows they do not want>
```

## 5. Make it ready

**`interactive`**: invoke the `plan-task` skill on the slug. It refines, designs
and plans with the user, sets `READY` and commits. Step 6 here replaces its push
and its submit.

**`auto`**: nobody answers questions during the build, so the request must stand
alone.

1. Look in the code for what the request names, enough to know that it exists
   and where. For a bug, when the cause is quick to find, add it under
   "Constraints or ideas" as a lead, marked as yours.
2. Ask the user, one question at a time with your recommended answer first,
   until a stranger could answer each of these from the file. A bug: what is
   seen, where, by whom, what is expected, and how to tell that it is fixed. A
   chore: what changes, what must not, and how to tell that it is done. Write
   the answers in `00-request.md`. If one turns out to be a design decision,
   change the entry's mode to `interactive` and take that path.
3. Show the user the final request and wait for their word.
4. Change `TODO` to `READY` in the entry: handed over, so `/next-task` no longer
   takes it. Commit the folder and the backlog line together:
   `git add docs/Feature_Planning/<slug>/ docs/Feature_Planning/BACKLOG.md`,
   `git commit -m "docs(planning): add <slug>"`.

Both paths end with `pnpm --silent backlog ready-check <slug>` printing nothing,
and `pnpm --silent backlog unit <slug>` printing the unit. Correct what they name.

## 6. Push, on the user's yes, then submit

1. Takt reads the `main` of `origin`. Show the user `git log --oneline
   origin/main..main` and ask. On their yes, `git push origin main`, never
   forced. If it is rejected because `origin` moved, `git pull --rebase origin
   main` and push once more; on a conflict or a second rejection, stop and give
   the reason. Without a yes, stop here and say that the entry waits for the push.
2. `takt submit <slug>`. If it refuses, show its output in full, and say for each
   fault what to correct and where. The entry stays `READY`; once corrected,
   committed and pushed, the same command hands it over.

## 7. Report

The entry, its mode, and whether Takt took it. The engine is the user's to start.

## 8. Rework a `READY` entry

An entry that is done or `CANCELLED` is over: what is new is another entry.

1. Ask the user what changes, unless they said it. Nothing: stop there. If
   `takt factory status --here` does not have the entry, it was never submitted:
   when they want it as it is, go to step 6.
2. If Takt has it, run `takt hold <slug>` before any file changes. If it refuses,
   show its output and stop: the entry is over, or too close to its merge, and
   the change is another entry.
3. Write what changes in `00-request.md`, then do step 5 on the entry, in the
   mode it has. A phase Takt has built stays built: what changes in it is a new
   phase, and its own section is left as it is.
4. Commit as `docs(planning): rework <slug>`, then steps 6 and 7. The submission
   Takt accepts takes the hold away.
5. If the rework is given up, undo its changes, and those only, then run
   `takt hold <slug> --off` when point 2 held it.

Never end with an entry on hold without saying so.

Request:

$ARGUMENTS
