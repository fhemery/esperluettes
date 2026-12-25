# Worktree setup — Playwright browser, up-to-date PHP packages, one command for any worktree — request

*Improvement filed by Takt while working on `discord-fanart-community-stories`,
then widened with the user.*

## What I want

A worktree is ready to run the gate and the browser tests once its setup has
run, whoever made it: Takt, `pnpm run worktree`, or an agent session
(`.claude/worktrees/…`).

What is seen today:

1. **Missing browser.** `node scripts/takt/workspace.js prepare` runs
   `pnpm install` but not `pnpm run e2e:setup`. When the installed Playwright
   needs a Chromium build that the machine does not have, every browser test fails
   with `browserType.launch: Executable doesn't exist`.
2. **Old PHP packages.** `prepare` installs `vendor/` only when
   `vendor/autoload.php` is missing. When it runs again in a worktree whose
   `composer.lock` has changed, the old packages stay.
3. **Manual setup outside Takt.** Only Takt calls `prepare`. In any other worktree
   the user or the agent installs everything by hand, and the documented
   `composer install` needs PHP on the host.

What is expected:

1. `prepare` installs the Chromium that the installed Playwright needs, after
   `pnpm install`. When it is already there, nothing is downloaded.
2. Each run of `prepare` leaves `vendor/` matching `composer.lock`.
3. `pnpm run worktree:setup` does in the current worktree what `prepare` does,
   and `pnpm run worktree:teardown` does what `teardown` does.
4. **All of them refuse to run in the main checkout**, before they change
   anything, with exit 1 and a message that says why. `prepare` can run
   `migrate:fresh` and `teardown` drops the database volume: there, that would be
   the user's development database.
5. The docs say so: `docs/Working_With_Agents.md` ("Running two sessions in
   parallel": create and delete), `.agents/takt.md` ("The worktree's app"), the
   one-time setup of `e2e/README.md`, and the next steps that
   `scripts/worktree.js` prints.

It is done when:

- automated tests in `scripts/takt/*.test.js` (`pnpm run test:scripts`) cover the
  refusal in the main checkout, for `prepare` and for `teardown`, without Docker
  and without touching the real main checkout;
- in a worktree with no `.env`, `vendor/` nor `node_modules/`,
  `pnpm run worktree:setup` ends with exit 0, and then `pnpm run gate` and
  `pnpm run e2e` both run without any other installation;
- a second `pnpm run worktree:setup` in the same worktree ends with exit 0 and
  keeps its `.env`, its ports and the content of its database;
- after `pnpm run worktree:teardown`, no container and no volume of that worktree
  is left, and those of the other worktrees and of the main checkout are
  untouched.

## Why

The first Takt unit lost a failed check and a fix round, about six minutes, on the
missing browser. The next Playwright update would do it again. In the agent
session that prepared that unit, the PHP tests could not be run at all: the
worktree had no `.env` and no `vendor/`.

## Constraints or ideas I already have

- One implementation: the two new `pnpm` scripts call
  `scripts/takt/workspace.js`, they do not copy it. `factory.json` keeps calling
  it as it does now.
- `workspace.js` imports no npm package: it runs before `pnpm install`.
- PHP packages are installed through the `sail-8.4/app` image, as today: there is
  no PHP on the host.
- A worktree made by `pnpm run worktree` already has its `.env`: it is kept.
- Lead (from Claude): the main checkout is the first entry of
  `git worktree list --porcelain`; `mainCheckout()` in `workspace.js` already
  reads it. `playwright install chromium` takes about one second when the browser
  is there.

## Explicitly out of scope

- Running the setup by itself when a worktree is created: it stays a command.
- What Takt does when `main` comes into a unit whose `composer.lock` changed:
  Takt runs `prepare` only when a worktree is made or started again.
- The setup of the main checkout, CI, and the pre-commit hook.
- The versions of the dependencies.
