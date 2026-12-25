# Worktree prepare should install the Playwright browser — request

*Improvement filed by Takt while working on `discord-fanart-community-stories`.*

## Seen

The e2e gate failed with 'browserType.launch: Executable doesn't exist … chromium_headless_shell-1243'. `workspace.js prepare` runs `pnpm install` but does not run `playwright install chromium` (the `e2e:setup` script), so the browser the lockfile's Playwright needs can be missing. Here one fix round went only to running `pnpm exec playwright install chromium`.

## Where

scripts/takt/workspace.js (prepare, after the `pnpm install` step); .agents/takt.md 'The worktree's app' section

## Expected

`prepare` runs `pnpm run e2e:setup` (`playwright install chromium`, which does nothing when the browser is already there) after `pnpm install`, so `pnpm run e2e` never fails for a missing browser and no fix round is spent on it.
