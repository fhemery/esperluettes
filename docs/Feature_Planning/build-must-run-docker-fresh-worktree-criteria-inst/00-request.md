# Build must run Docker / fresh-worktree criteria instead of leaving them to verify — request

*Improvement filed by Takt while working on `worktree-prepare-should-install-the-playwright-bro`.*

## Seen

The build passed while saying it never ran worktree:setup or teardown because they 'need Docker and a fresh worktree'. So Done 2–4 failed verify with no evidence. The fix step then ran them: it made a scratch git worktree, brought up its own sail stack, and ran gate, e2e and teardown. That run also exposed the `sail ps -q` data-wipe bug.

## Where

.agents/skills/implement-phase/SKILL.md (verification section, near the gate commands)

## Expected

State that Docker, sail and `git worktree add` are available in a Takt step. Done criteria that need the running app, a fresh worktree or a stack lifecycle (stop/down/teardown) must be run in the build, with logs in $TAKT_EVIDENCE and the scratch worktree removed afterwards. If one truly cannot run, reply blocked rather than pass. This saves a verify→fix round on every infra or tooling unit.
