// pnpm test:scripts
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { BACKLOG, PLANNING, parseBacklog, readyFaults } from './backlog.js';

const ROOT = path.resolve(import.meta.dirname, '..', '..');
const TEMPLATE = fs.readFileSync(path.join(ROOT, '.agents/loop/templates/CONTEXT.md'), 'utf8');

// Lines as they stand in BACKLOG.md, a note and a hint included.
const LINES = [
  '- **Statistics — per-user statistics on the profile** · `statistics-profile/` · interactive · TODO',
  '- **Calendar — activity state-change notifications** · `calendar-notifications/` · interactive · TODO: leftover from `role-gated-notification-settings/` REFINE — Quote Contest already broadcasts lifecycle.',
  '- **Fanart — seed a report reason for the fanart moderation topic in production** · `fanart-report-prod-reason/` · interactive · complexity:2 · READY',
  '- **Moderation — return the guard\'s refusal message to the report modal** · `moderation-report-guard-message/` · auto · complexity:2 · READY',
  '- **`shared/dark_theme` — honour `role_based`** · `dark-theme-role-based/` · auto · TODO',
];
const DONE = '- [`choice-buttons-font-size`](_done/choice-buttons-font-size.md) · chapter-choice block buttons drop `text-sm`';

// The template with §1–§3 written, as /plan-task leaves it.
const PLANNED = TEMPLATE.replace(/_Not written yet\._\n\n## 1\./, 'DESIGN+PLAN → BUILD: phase 2 is the risky one.\n\n## 1.')
  .replace(/_Not written yet\._\n\n## 2\./, 'Spec written.\n\n## 2.')
  .replace(/_Not written yet\._\n\n## 3\./, 'Design written.\n\n## 3.')
  .replace('| 1 | | S/M | — | TODO |', '| 1 | Seed the reason | S | — | DONE |\n| 2 | Guard message **risky** | M | 1 | TODO |\n| 2v | Checkpoint — report modal | S | 2 | TODO |')
  .replace('### Phase 1 — <name>', '### Phase 1 — Seed the reason\n\n**Goal.** Seed it.\n\n### Phase 2 — Guard message\n\n**Goal.** Show it.')
  .replace(/_Not written yet\._\n\n## 4\./, 'None.\n\n## 4.');

function project() {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'takt-backlog-'));
  const write = (rel, text) => {
    fs.mkdirSync(path.dirname(path.join(root, rel)), { recursive: true });
    fs.writeFileSync(path.join(root, rel), text);
  };
  write(BACKLOG, ['# Backlog', '', ...LINES, '', '## Done', '', DONE, ''].join('\n'));
  write(`${PLANNING}/fanart-report-prod-reason/00-request.md`, '# Fanart reason — request\n');
  write(`${PLANNING}/fanart-report-prod-reason/CONTEXT.md`, PLANNED);
  write(`${PLANNING}/statistics-profile/00-request.md`, '# Stats — request\n');
  write(`${PLANNING}/statistics-profile/CONTEXT.md`, TEMPLATE);
  write(`${PLANNING}/dark-theme-role-based/00-request.md`, '# Dark theme — request\n\nHonour role_based.\n');
  const git = (...args) => execFileSync('git', args, { cwd: root, stdio: 'pipe' });
  git('init', '-q', '-b', 'main');
  git('-c', 'user.email=t@t', '-c', 'user.name=t', 'add', '.');
  git('-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-q', '-m', 'chore: start');
  return root;
}

test('every line of the backlog is read, notes and hints kept apart from the status', () => {
  const { entries } = parseBacklog(['# B', ...LINES, '## Done', DONE].join('\n'));
  assert.equal(entries.length, LINES.length);
  assert.deepEqual(
    entries.map((e) => [e.slug, e.type, e.complexity, e.status]),
    [
      ['statistics-profile', 'task', null, 'TODO'],
      ['calendar-notifications', 'task', null, 'TODO'],
      ['fanart-report-prod-reason', 'task', 2, 'READY'],
      ['moderation-report-guard-message', 'chore', 2, 'READY'],
      ['dark-theme-role-based', 'chore', null, 'TODO'],
    ],
  );
  assert.match(entries[1].tail, /^: leftover/);
});

test('the ready check names what /plan-task has not written, and what is not committed', () => {
  const root = project();
  assert.deepEqual(readyFaults(root, 'fanart-report-prod-reason'), []);
  assert.deepEqual(readyFaults(root, 'dark-theme-role-based'), []);
  const faults = readyFaults(root, 'statistics-profile');
  assert.ok(faults.some((f) => /§1 of CONTEXT.md is not written/.test(f)), faults.join('\n'));
  assert.ok(faults.some((f) => /§3 of CONTEXT.md is not written/.test(f)), faults.join('\n'));
  fs.writeFileSync(path.join(root, PLANNING, 'dark-theme-role-based/00-request.md'), 'changed');
  assert.match(readyFaults(root, 'dark-theme-role-based').join('\n'), /not committed/);
  assert.match(readyFaults(root, 'calendar-notifications').join('\n'), /no docs\/Feature_Planning\/calendar-notifications\/00-request.md/);
  fs.writeFileSync(path.join(root, PLANNING, 'fanart-report-prod-reason/CONTEXT.md'), PLANNED.replace('### Phase 2 — ', '### Step 2 — '));
  assert.match(readyFaults(root, 'fanart-report-prod-reason')[0], /phase 2 has no "### Phase 2" section/);
});
