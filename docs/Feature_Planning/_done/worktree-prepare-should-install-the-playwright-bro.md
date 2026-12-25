# Worktree setup — Playwright browser, fresh PHP packages, one command for any worktree

Chore, shipped. `scripts/takt/workspace.js` is now the single setup/teardown for
any worktree (Takt, `pnpm run worktree`, agent sessions).

## What the code does

- `prepare(root)`, in order: refuse main checkout → `.env` from main's with
  shifted ports (kept if it exists) → `composer install` through the
  `sail-8.4/app` image on **every** run → `pnpm install --frozen-lockfile` →
  `pnpm run e2e:setup` (Chromium; no download when present) → `pnpm run build` →
  `sail up -d` → wait for DB → `sail artisan migrate:status`; only if that exits
  non-zero (no migrations table) run `migrate:fresh --seed --force`.
- `teardown(root)`: refuse main checkout → `sail down -v --remove-orphans`
  (no-op without `vendor/bin/sail`).
- `assertNotMain(root)`: compares `fs.realpathSync` of root and `mainCheckout()`
  (first entry of `git worktree list --porcelain`), so a symlink to main is
  refused. First statement of both functions; exit 1 with the reason.
- `prepare` and `teardown` are exported; the CLI wrapper catches and exits 1.
- `package.json`: `worktree:setup` / `worktree:teardown` call
  `scripts/takt/workspace.js prepare|teardown` in the current folder. `factory.json`
  unchanged. `workspace.js` imports no npm package (runs before `pnpm install`).

## Where

| What | Path |
|---|---|
| Setup logic, refusal | `scripts/takt/workspace.js` |
| Tests (temp git repo + worktree, no Docker) | `scripts/takt/workspace.test.js` (`pnpm run test:scripts`) |
| Scripts | `package.json` |
| Docs | `docs/Working_With_Agents.md`, `.agents/takt.md` ("The worktree's app"), `e2e/README.md`, next steps printed by `scripts/worktree.js` |

## Plan vs code

- Planned "second run keeps the data" via the old `sail ps -q` check; that was
  wrong (lists only running containers, so a stopped/rebooted/`down` stack was
  reseeded). Replaced by the `migrate:status` check above. Evidence: end-to-end run
  in a scratch worktree (setup, gate `--all`, e2e 45 passed, rerun after `sail stop`
  and after `sail down` without `-v` keeping a marker row, teardown leaving no
  container/volume, others untouched).
- A volume with a migrations table but half-migrated data is kept as is; only a
  missing table triggers a reseed.

## Gotchas

- Takt sets `TAKT_WORKTREE` in agent environments; `workspace.js` follows it
  rather than the current folder, so running `worktree:setup` from an agent
  session may act on the unit's worktree.
- Only Takt calls `prepare` automatically; a `composer.lock` change after the
  worktree started needs a manual `pnpm run worktree:setup`.

## Not done

- Non-goals: auto-run on worktree creation; handling `main` merged into a unit with
  a changed `composer.lock`; main checkout/CI/pre-commit setup; dependency versions.
- No e2e specs were left in `e2e/tests/features/` by this chore.
- Open: `worktree:setup` should use the current folder rather than `TAKT_WORKTREE`
  (above).
