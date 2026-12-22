---
name: wrap-task
description: Close a finished feature — write the compact README, update the domain docs and the backlog. Use at the WRAP step of the loop, or when asked to summarise and close out a completed feature. Produces docs/Feature_Planning/<slug>/README.md, pushes leftovers back to the backlog and flags domain docs that need regenerating.
---

# Wrap the task

Two jobs: leave a record a future agent can load cheaply, and make sure nothing
that was dropped gets forgotten.

## 0. Retro — improve the loop from this task

Before the record, look back on *how* the task went, while the folder still
holds the evidence. Look for friction the next task will hit again:

- `CONTEXT.md` §4 rows that supersede others, and assumptions the user
  reversed; the §0 Handoff entries — they are the agents' own account of what
  was hard;
- phases that contradicted the plan, were re-cut, or needed a fix phase;
- checkpoint or VERIFY results that FAILed, and why;
- gate failures unrelated to the change (stale build, environment);
- fix-up commits in `git log`, and anything an agent reported having had to
  discover the hard way — a missing command, a wrong doc, a trap.

Each finding that a change to a skill, the loop protocol, a doc or a script
would prevent becomes a numbered suggestion appended to
`docs/Feature_Planning/loop-improvements/00-request.md`, under "What I want",
continuing its numbering: what happened, in which task, and the fix you
propose. If that folder does not exist, create the entry first —
`pnpm run add-task --slug=loop-improvements --title="Loop improvements" --mode=interactive`
— and write its `00-request.md` from the template. Skip anything the
collector already lists. No finding is a valid outcome; do not invent one.

Findings about the feature itself (a bug, a missing capability) go in §3 as
usual, not here.

## 1. Establish what actually happened

Do not summarise the plan — summarise the code. Read:

- `git log` and the full diff since the task started;
- `CONTEXT.md` in full — it is the one file; read §0 first, then the phase
  index (§3.1) including phases not marked `DONE`, and §4 with its
  assumptions table;
- the VERIFY report and the filled checklist: in §5, or in the earlier replies
  you were given.

Where the plan and the code disagree, the code is the truth. Say so explicitly:
"§3 of the architecture describes a listener that was not built, because …".

## 2. Write the compact README

`docs/Feature_Planning/<slug>/README.md` from
[`templates/README.md`](../../loop/templates/README.md).

This file exists so a finished feature costs ~120 lines of context instead of
~1000: it is `CONTEXT.md` compacted into an index of what the code now does,
and what agents load by default. Optimise for the reader who is about to *change* this feature:

- the visibility and role rules, in one line each;
- the lifecycle rules;
- where the code lives, as a path table;
- the extension points used;
- the handful of decisions that would otherwise be re-litigated;
- the counter-intuitive bits.

Cut prose, never facts. No narrative of the implementation journey.

## 3. Record what was not done

In the "Not done" section, three separate things:

- deliberate non-goals (from §8 of the functional spec);
- anything cut mid-build, with the reason;
- open questions still open.

Then **push the ones worth doing back to `docs/Feature_Planning/BACKLOG.md`** as new
`TODO` entries with their own folder, and link them from the README. This is
what makes the loop a loop rather than a pipeline.

## 4. Retire the feature's e2e specs

Any spec this task left in `e2e/tests/features/` is now due. For each one,
**delete it** — the default, no justification needed — or **promote it to
`e2e/tests/core/`** if it guards something used across the app and breakable
from anywhere, writing the reason into the spec's header comment. Record the
decision in the README's "Not done" section.

In the same commit, delete every page-object member and fixture the retired
spec leaves without a caller (grep each before deleting).

`e2e/tests/core/` is the net that runs after every future feature, so it stays
small on purpose. A feature spec left behind is a bug in the process.

## 5. Update the surrounding docs

**A domain's docs must never reference `docs/Feature_Planning`.** Same for
**`docs/adr/**`**. Planning documents are working memory for an in-flight task —
they get renamed, split and deleted when the task wraps, and a link from
`app/Domains/**` or an ADR into them rots. The dependency runs one way only:
planning may link to code docs / ADRs, never the reverse.

So do not leave a pointer — **fold the content in**. `pnpm run gate` fails on a
violation. Destinations, in order of preference:

1. **`app/Domains/<D>/README.md`** — anything a future reader of the domain
   needs: what is not done, a known drift, a decision that would otherwise be
   re-litigated. Stated in full, not linked.
2. **`app/Domains/<D>/Docs/`** — only when it is genuinely too long for the
   README, and only what cannot be learnt by reading the code. Link it from the
   README. Strip hard: a design document written before the code is planning
   material, redundant once the code exists.
3. **`docs/adr/`** — cross-cutting durable decisions (package manager, auth
   model, …). Self-contained; never link back to the task folder. Use the
   `write-adr` skill.
4. **Delete it.** Most planning content earns none of the first three. The
   folder under `docs/Feature_Planning/` is disposable by design; git keeps it.

A feature spanning several domains has no single home — put its record in the
domain that owns the core of it, not in a shared dumping ground.

- Touched domains: their `README.md` / `AGENTS.md` under `app/Domains/<D>/` may
  now be wrong. Regenerate with the `document-domain` skill, or flag them if you
  cannot.
- New domain, or a domain's responsibilities changed → the domain registry
  table in `AGENTS.md` (root `CLAUDE.md` just includes it via `@AGENTS.md` —
  edit `AGENTS.md`).
- New notification type → `docs/notification-types.md`.
- New deptrac edge → make sure `CONTEXT.md` §2.5 explained it, and that the
  domain's README says why the edge exists (the file is deleted in step 6).

## 6. Archive the folder and close the backlog entry

A finished task's folder does not stay where it was worked on — everything in
it except the README you just wrote in step 2 is now redundant with what step 5
folded into the domain docs, or with `BACKLOG.md` for leftovers. Keeping
`00-request.md`/`CONTEXT.md` around forever, one live folder per task, is what
made `docs/Feature_Planning/` unreadable. Archiving is **the default, in both
modes**: do it without asking. Git keeps the deleted files, and the only
irreversible loss is nothing a revert cannot restore.

- Move `README.md` to `docs/Feature_Planning/_done/<slug>.md` (flat file, no
  subfolder) and delete the rest of the folder.
- Fix the README's own links: drop any link into a file you just deleted
  (`CONTEXT.md`, `00-request.md`). A link to
  another task's README that also lives in `_done/` becomes `./other-slug.md`;
  a link to a folder that is still active in `BACKLOG.md` is untouched.
- Grep the rest of the repo for markdown links into the old folder path
  (`grep -rn "](.*<slug>/" --include=*.md docs app`) — an active task's
  `00-request.md` may point at it (e.g. a "the core is live, see …" pointer). Fix
  those to `_done/<slug>.md` too. Plain backtick mentions (`` `<slug>/` ``, not a
  real `[...](...)` link) are not links and do not need fixing.
- Add one line to `BACKLOG.md`'s `## Done` list:
  `` - [`<slug>`](_done/<slug>.md) · <one-sentence summary of what it shipped> ``.
  Succinct on purpose — the README is where the detail lives.
- Remove the entry from the active list above `## Done`.
- The one exception: if the task is genuinely not finished (a phase not
  `DONE`, VERIFY failed), do none of the above — set the entry to
  `BLOCKED:<reason>` and say why in the report.
- Mention the archive in the report (path of `_done/<slug>.md`) rather than
  asking beforehand.

## 7. Gate, then squash — no paperwork commit

Run `pnpm run gate` — step 6 just deleted and moved files, so this is the check
that a link elsewhere in the repo did not silently break. Fix anything it
reports before squashing, not after.

Do **not** commit the paperwork (README, backlog change, regenerated domain
docs, retro, deleted task folder) on its own. Leave it in the working tree and
let `squash-branch` fold it into the last build commit, so the branch keeps one
commit per BUILD phase:

1. List the build commits, oldest first: the `phase-implementer` commits, one
   per phase of the plan (`git log --oneline origin/main..HEAD`, cross-checked
   with the phase index). Anything else on the branch — VERIFY's e2e specs, a
   stray fix-up — is not a build commit and gets folded into its neighbour.
   Checkpoint rows (`2v`) make no commit.
2. `pnpm run squash-branch -- --builds=<sha>,<sha>,...` (add
   `--base=origin/<branch>` if the task was not cut from `origin/main`). It
   keeps each build commit's message, takes the working tree as the last
   commit's content, and prints the old tip with the command that restores it.
   It uses `git commit-tree`, not `git rebase`, and skips the git hooks — hence
   the gate above.
3. Check `git status` is clean and `git log --oneline origin/main..HEAD` shows
   one line per phase. A one-phase task ends as a single commit.
4. If the squashed subject no longer describes the last commit (it now also
   carries VERIFY and the docs), amend only the *body* with a line per extra;
   do not re-split.

Never push; the orchestrator or the user does.

## 8. Report

Five to ten lines: what shipped, what did not, the new backlog rows created, the
retro findings filed in `loop-improvements/`, the docs that need attention, and the single thing you would tell the next person
touching this feature.
