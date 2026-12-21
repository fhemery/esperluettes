---
description: Add a new task to the loop-engineering backlog
---

Add a task to `docs/Feature_Planning/BACKLOG.md`. Do **not** start working on it.

1. Take the request below. If it is empty, ask the user what the task is.
2. Pick a kebab-case slug and a title. Pick the mode: `auto` for a bugfix or
   chore, `interactive` otherwise. Default position is the bottom of the
   TODO list — only look at `BACKLOG.md` if the request explicitly says this
   task blocks or is blocked by another one, in which case grep for that
   entry's slug and pass `after:<slug>` or `before:<slug>`.
3. Run `pnpm run add-task --slug=<slug> --title="<title>" --mode=<mode> [--complexity=<1-5>] [--position=after:<slug>|before:<slug>]`
   (position defaults to `bottom`). Pass `--complexity` only when the request
   makes it obvious (1 for a one-file tweak, 4–5 for a new domain or
   cross-domain flow); otherwise omit it — it just picks the REFINE model. It creates the task folder, copies
   `CONTEXT.md` (from the template), and inserts the backlog line.
4. Write `docs/Feature_Planning/<slug>/00-request.md`, filled with the user's
   own words in this shape — do not embellish, do not invent requirements.
   Ask at most two clarifying questions first if the request is unusable as
   written.

   ```
   # <Task title> — request

   *Written by the user. Free form, may be three lines. Everything below is
   optional prompting, not a form to fill.*

   ## What I want

   <the ask, in your own words>

   ## Why

   <the problem it solves, or the user it serves>

   ## Constraints or ideas I already have

   <anything that should not be re-litigated during REFINE>

   ## Explicitly out of scope

   <what you already know you do not want>
   ```

5. **An `auto` entry goes to Takt's line at once** ([`.agents/takt.md`](../../.agents/takt.md)):
   it has no plan, the request is its brief. In the main checkout, on `main`:
   1. change its `TODO` to `READY` in `BACKLOG.md`: handed over, so
      `/next-task` no longer takes it;
   2. commit the folder and the backlog line together
      (`git add docs/Feature_Planning/<slug>/ docs/Feature_Planning/BACKLOG.md`,
      `git commit -m "docs(planning): add <slug>"`);
   3. Takt reads the `main` of `origin`: show the user `git log --oneline
      origin/main..main`, and on their yes, `git push origin main`, never forced.
      Without it, stop here and say that the entry waits for the push;
   4. run `takt submit <slug>`. If it refuses, give the user its reason. The
      entry stays `READY`, and the same command hands it over later.

   An `interactive` entry stays `TODO`: `/plan-task <slug>` prepares it.
6. Report the backlog entry, where it landed, and whether Takt took it.

Request:

$ARGUMENTS
