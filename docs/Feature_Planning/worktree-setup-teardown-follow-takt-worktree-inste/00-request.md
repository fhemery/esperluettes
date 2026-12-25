# worktree:setup/teardown follow TAKT_WORKTREE instead of the current folder — request

*Improvement filed by Takt while working on `worktree-prepare-should-install-the-playwright-bro`.*

## Seen

The CLI root is `process.env.TAKT_WORKTREE || process.cwd()`. In the fix step, `pnpm run worktree:setup` run from a scratch worktree prepared the unit's own worktree instead (log 01a-setup-redirected-by-TAKT_WORKTREE.log). No harm was done only because the new migrate:status check kept the data. Teardown would have destroyed the unit's stack.

## Where

scripts/takt/workspace.js CLI entry (line ~127); the pnpm scripts in package.json

## Expected

The pnpm scripts act on process.cwd(), and only Takt's own invocation passes the worktree explicitly, as an argument or as TAKT_WORKTREE through the factory hook only. Add a test that the pnpm entry ignores TAKT_WORKTREE.
