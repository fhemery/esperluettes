---
name: verify-visually
description: Verify a finished feature in a real browser by adding specs to the E2E suite. Use at the VERIFY step of the loop, or when asked to check that a change actually works in the UI rather than only in tests. Extends e2e/ with page objects and specs, runs them per role, and reports against the visual QA checklist.
---

# Verify in a browser

Tests render Blade; they do not run Alpine. Anything client-side, any asset
loading, any "the tab appeared for the wrong user" bug is only provable in a
browser. That is what this step is for.

It is two jobs, which may be asked for separately: **write the specs** (§0 to
§3), then **look and judge** (§0, then §4), which changes no file.

**The output of this step is specs that stay.** Not a throwaway script — a spec
in [`e2e/`](../../../e2e/README.md) that runs on every later `pnpm run e2e` and
catches the regression next time. Read `e2e/README.md` before writing anything.

## 0. Build the assets first

```bash
pnpm run build > /tmp/build.log 2>&1 || tail -20 /tmp/build.log
```

Always, before any browser run. Tailwind generates classes from what it finds
in Blade, so a class new to a view exists only after a build — skip it and the
browser shows a false defect (unstyled buttons, wrong spacing). When a style
assertion fails anyway, grep `public/build/assets/app-*.css` for the class
before reporting a defect.

## 1. Cut the checklist down — most rows do not belong here

**A row belongs in the browser only if a PHP integration test cannot assert
it.** That is the whole filter, and applying it honestly is what decides
whether VERIFY costs minutes or hours.

Keep:

- client-side behaviour (Alpine, Quill, counters, drag-and-drop),
- which assets a page actually loads,
- anything that only exists after JavaScript has run,
- layout that only breaks at a real viewport.

Push back to BUILD as a feature test — do not write these as specs:

- authorisation ("a non-author gets a 404"),
- validation and what gets stored,
- what a Blade template renders for a given state,
- redirects and status codes.

Say in your report which rows you moved and where. A row that neither a
feature test nor a browser can settle — "does this spacing feel right" — goes
to the user as a question, not as a screenshot.

## 2. Write the spec in `features/`, not `core/`

```bash
pnpm run e2e:setup      # first time only
./vendor/bin/sail up -d
```

New specs go in `e2e/tests/features/<task-slug>.spec.ts`. They are
**temporary**: at WRAP they are deleted, or promoted to `e2e/tests/core/` if —
and only if — they guard something used across the app and breakable from
anywhere. `core/` is the permanent net and stays small; every spec in it costs
every future run.

- Fixtures first: if the feature needs data that does not exist, add it to the
  owning domain's `app/Domains/<domain>/Database/Seeders/E2e*Seeder.php` **and**
  to `e2e/support/fixtures.ts`. Never seed from inside a spec.
- Selectors go in `e2e/pages/`, as a page or component object. A spec
  containing a raw CSS selector is a spec that breaks when the markup moves.
- Add `data-testid` to the *new* markup while you are in BUILD, and reach for
  it rather than for a clever selector. Do not retrofit the rest of the app.
- Use the per-role page fixtures (`guest`, `user`, `confirmed`, `author`,
  `moderator`, `admin`) from `e2e/support/test.ts`.

## 3. Run

```bash
pnpm run e2e e2e/tests/features/<slug>.spec.ts   # your spec only
pnpm run e2e                                      # then the whole suite, to catch regressions
```

No `--` before the path: pnpm forwards it, and Playwright then ignores the
filter and runs everything.

The database is rebuilt before every run, so specs may write freely and must
not clean up.

**Looking at the post-run e2e data** — for a row that needs eyes rather than an
assertion. The SQLite database survives the run; only the server stops. Serve it
again and point the `run-app` driver at it, as any seeded `<role>@e2e.test`
account (password `password`, see `E2eAccountsSeeder`). Their first login goes
through the CGU page, like in the suite. The host port is `E2E_PORT` of `.env`,
8080 without one: a second worktree has its own, and `:8080` there is the app
of another branch.

```bash
E2E_PORT=$(grep -oP '^E2E_PORT=\K\d+' .env || echo 8080)
./vendor/bin/sail artisan serve --env=e2e --host=0.0.0.0 --port=8080 &
APP_BASE_URL=http://localhost:$E2E_PORT APP_USER=author@e2e.test APP_PASSWORD=password \
  pnpm run browser:drive --goto /dashboard --shot check.png
./vendor/bin/sail exec -T laravel.test pkill -f 'artisan serve --env=e2e'
```

The dev database has no known passwords except `admin@example.com` /
`password`; prefer the e2e accounts over creating users in dev data.

If a spec passes first try and you are not sure it asserts anything, invert one
expectation and confirm it fails. A green test that cannot fail is worse than
no test — and a spec that passes while the session is not really logged in has
happened here before.

Once the specs are written, run `pnpm run gate`, and add a §0 Handoff entry
(VERIFY → WRAP) to `CONTEXT.md`: rows covered by new specs, rows pushed back to
BUILD as feature tests, rows you could not automate and why.

## 4. Look and judge

Run the specs (§3), and look at the rows no spec covers through the `run-app`
driver. Change no file: everything below goes in your reply, and whoever
launched you keeps it.

- The whole checklist, its `OK?` column filled: ✅, ❌ with the failure, or `n/a`
  with the reason.
- On failure, the trace and screenshot are already captured —
  `pnpm run e2e:report`. Do not add success screenshots for a row a spec
  asserts; they cost tokens and prove nothing more. A row checked by eye keeps
  its screenshot.
- For WRAP: what to fold into the record, flaky or manual rows.

Rows that genuinely cannot be automated — "does this spacing feel right", "is
this the correct shade" — go to the user as a short list to eyeball, not as a
screenshot dump.

A defect goes back to BUILD as a fix, not into the summary as a known issue,
unless the user decides otherwise.

## Checkpoint mode

Dispatched on a checkpoint row (`2v`) during BUILD instead of at VERIFY. The
question is narrower: did the preceding phase break **existing** behaviour?
Write no spec and change no code.

1. Build the assets (§0).
2. Run the e2e specs the checkpoint section names, and look at the existing
   consumers it lists, per role, through the `run-app` driver. For "looks as
   before", compare against the pre-phase code: capture on HEAD,
   `git checkout <pre-phase sha> -- <paths>` + `./vendor/bin/sail artisan view:clear`,
   capture again, restore with `git checkout HEAD -- <paths>` +
   `git clean -fd <paths>`. Identical screenshots or DOM is strong evidence.
3. Screenshots go in `docs/Feature_Planning/<slug>/shots/checkpoint-<id>/`.
   They are git-ignored; nothing else may be left changed (`git status`).
4. Reply `**Result (<date>, HEAD <sha>) — PASS|FAIL**` and a line per check; do
   not write it in `CONTEXT.md`. On FAIL, name the regression precisely enough
   for a `phase-implementer` to fix it without re-deriving it.

## Browser tricks

- **Touch selection.** Playwright cannot long-press to select. Use a context
  from `devices['Pixel 7']` with the role's storageState, set the Range
  programmatically, then dispatch `touchend` on an element *inside* the text —
  handlers call `e.target.closest`.
- **Mouse-drag selections** need both ends on screen: scroll the start to the
  top (minus ~150px for the sticky top bar), then measure the end without
  scrolling again.
- **Alpine slug fields.** Admin News/StaticPage forms derive the slug from the
  title; filling the slug after the title appends to it. Fill the title only.
- **Evidence shots in a spec.** Gate them behind an env var
  (`E2E_SHOTS_DIR`) in the page object, so later suite runs take none.

## 5. At WRAP

State, for each spec in `e2e/tests/features/`, whether it is deleted or
promoted to `core/`. Deleting is the default and needs no justification;
promoting does, written into the spec's header comment. A feature spec left
behind after WRAP is a bug in the process.
