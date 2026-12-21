// The calls of Takt's contract: unit, visual-checkpoint, close, file.
import { execFileSync, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { BACKLOG, PLANNING, close, file, parseBacklog, run, unit, visualCheckpoint } from './backlog.js';

const ROOT = path.resolve(import.meta.dirname, '..', '..');
const TEMPLATE = fs.readFileSync(path.join(ROOT, '.agents/loop/templates/CONTEXT.md'), 'utf8');

const DONE = '- [`choice-buttons-font-size`](_done/choice-buttons-font-size.md) · chapter-choice block buttons drop `text-sm`';
const LINES = [
  '- **Credit cost for uploading an image into a chapter** · `image-credit/` · interactive · complexity:3 · READY',
  '- **News — sound upload** · `news-sound/` · interactive · complexity:2 · READY',
  '- **Moderation — give the compact report button an accessible name** · `moderation-report-button-accessible-name/` · auto · complexity:1 · READY',
  '- **Calendar — state changes** · `calendar-notifications/` · interactive · TODO: leftover from `x/` REFINE · Quote Contest already broadcasts.',
];

const planned = (rows) => TEMPLATE.replace('| 1 | | S/M | — | TODO |', rows.join('\n'));
const IMAGE = planned([
  '| 1 | Server-side charge: count, pre-check, atomic spend — **risky** | M | — | DONE |',
  '| 2 | Per-field notice: Editor `imageNotice` prop + Story form wiring | S | 1 | TODO |',
  '| 3 | Live counter | M | 2 | TODO |',
]);
const SOUND = planned([
  '| 1 | Media: public files | S | — | TODO |',
  '| 2 | Shared sound field | S | 1 | TODO |',
  '| 2v | Checkpoint — Secret Gift and Fanart sound fields | S | 2 | TODO |',
  '| 3 | Dropped | S | 2 | CANCELLED |',
  '| 4 | News form | S | 2 | TODO |',
]);

function project() {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'takt-contract-'));
  const write = (rel, text) => {
    fs.mkdirSync(path.dirname(path.join(root, rel)), { recursive: true });
    fs.writeFileSync(path.join(root, rel), text);
  };
  write(BACKLOG, ['# Backlog', '', ...LINES, '', '## Done', '', DONE, ''].join('\n'));
  write('.agents/loop/templates/CONTEXT.md', TEMPLATE);
  write(`${PLANNING}/image-credit/00-request.md`, '# request\n');
  write(`${PLANNING}/image-credit/CONTEXT.md`, IMAGE);
  write(`${PLANNING}/news-sound/00-request.md`, '# request\n');
  write(`${PLANNING}/news-sound/CONTEXT.md`, SOUND);
  write(`${PLANNING}/moderation-report-button-accessible-name/00-request.md`, '# request\n');
  write(`${PLANNING}/moderation-report-button-accessible-name/CONTEXT.md`, TEMPLATE);
  write(`${PLANNING}/_done/choice-buttons-font-size.md`, '# done\n');
  return { root, write, read: (rel) => fs.readFileSync(path.join(root, rel), 'utf8') };
}

const cli = (root, args, env = {}) =>
  spawnSync(process.execPath, [path.join(ROOT, 'scripts/takt/backlog.js'), ...args], { cwd: root, encoding: 'utf8', env: { PATH: process.env.PATH, ...env } });

test('a task is its phases, a risky one with the strong model and a checkpoint', () => {
  const { root } = project();
  assert.deepEqual(unit(root, 'image-credit'), {
    format: 1,
    id: 'image-credit',
    type: 'task',
    title: 'Credit cost for uploading an image into a chapter',
    read: [`${PLANNING}/image-credit/00-request.md`, `${PLANNING}/image-credit/CONTEXT.md`],
    tasks: [
      { id: 'phase-1', title: 'Server-side charge: count, pre-check, atomic spend', model: 'opus', checkpoint: true },
      { id: 'phase-2', title: 'Per-field notice: Editor `imageNotice` prop + Story form wiring' },
      { id: 'phase-3', title: 'Live counter' },
    ],
  });
});

test('a `v` row is no task: the phase before it gets the checkpoint; a cancelled phase is left out', () => {
  const { root } = project();
  assert.deepEqual(unit(root, 'news-sound').tasks, [
    { id: 'phase-1', title: 'Media: public files', model: 'haiku' },
    { id: 'phase-2', title: 'Shared sound field', model: 'haiku', checkpoint: true },
    { id: 'phase-4', title: 'News form', model: 'haiku' },
  ]);
});

test('a chore is one task, read from its request alone', () => {
  const { root } = project();
  const chore = unit(root, 'moderation-report-button-accessible-name');
  assert.equal(chore.type, 'chore');
  assert.deepEqual(chore.read, [`${PLANNING}/moderation-report-button-accessible-name/00-request.md`]);
  assert.match(chore.facts.how, /No spec and no plan/);
  assert.equal(chore.tasks.length, 1);
  assert.equal(chore.tasks[0].id, chore.id);
  assert.equal(chore.tasks[0].model, 'haiku');
});

test("a title, of a unit or a task, leaves room for `feat: <id> <title>` in commitlint's 100 characters", () => {
  const { root } = project();
  const chore = unit(root, 'moderation-report-button-accessible-name');
  for (const { id, title } of [chore, ...chore.tasks]) {
    assert.ok(`feat: ${id} ${title}`.length <= 100, title);
    assert.match(title, /^Moderation — give the compact .*…$/);
  }
});

test('unit refuses, with the reason, what it cannot hand over', () => {
  const { root } = project();
  assert.throws(() => unit(root, 'nope'), /nope: no such entry/);
  assert.throws(() => unit(root, 'choice-buttons-font-size'), /already done/);
  assert.throws(() => unit(root, 'calendar-notifications'), /no docs\/Feature_Planning\/calendar-notifications\/00-request\.md/);
  fs.writeFileSync(path.join(root, PLANNING, 'news-sound/CONTEXT.md'), '# nothing');
  assert.throws(() => unit(root, 'news-sound'), /no phase/);
  fs.writeFileSync(path.join(root, PLANNING, 'news-sound/CONTEXT.md'), TEMPLATE);
  assert.throws(() => unit(root, 'news-sound'), /phase 1 has no name.*\/plan-task news-sound/);
});

test('unit prints JSON and nothing else', () => {
  const { root } = project();
  assert.equal(JSON.parse(cli(root, ['unit', 'news-sound']).stdout).id, 'news-sound');
  const refused = cli(root, ['unit', 'nope']);
  assert.deepEqual([refused.status, refused.stdout], [1, '']);
});

test('visual-checkpoint: 0 when a `v` row follows the tasks, 10 when none does, 1 when it cannot tell', () => {
  const { root } = project();
  const env = (TAKT_UNIT, TAKT_TASKS) => ({ TAKT_UNIT, TAKT_TASKS });
  assert.equal(visualCheckpoint(root, env('news-sound', 'phase-1 phase-2')), true);
  assert.equal(visualCheckpoint(root, env('news-sound', 'phase-4')), false);
  const status = (...args) => cli(root, ['visual-checkpoint'], env(...args)).status;
  assert.equal(status('news-sound', 'phase-1 phase-2'), 0);
  assert.equal(status('image-credit', 'phase-1'), 10);
  assert.equal(status('moderation-report-button-accessible-name', 'moderation-report-button-accessible-name'), 10);
  assert.equal(status('news-sound', 'phase-9'), 1);
  assert.equal(status('nope', 'phase-1'), 1);
  assert.equal(cli(root, ['visual-checkpoint']).status, 1);
});

test('close done changes nothing once WRAP archived the entry; else moves it under Done, once', () => {
  const { root, read } = project();
  const before = read(BACKLOG);
  close(root, 'choice-buttons-font-size', 'done');
  assert.equal(read(BACKLOG), before);
  close(root, 'news-sound', 'done');
  const after = read(BACKLOG);
  assert.match(after, /## Done\n\n- `news-sound` · News — sound upload\n/);
  assert.equal(parseBacklog(after).entries.find((e) => e.slug === 'news-sound'), undefined);
  close(root, 'news-sound', 'done');
  assert.equal(read(BACKLOG), after);
});

test('close cancelled marks the entry, its note kept whole, and refuses a finished one', () => {
  const { root, read } = project();
  close(root, 'calendar-notifications', 'cancelled');
  assert.match(read(BACKLOG), /`calendar-notifications\/` · interactive · CANCELLED: leftover from `x\/` REFINE · Quote Contest already broadcasts\.$/m);
  assert.throws(() => close(root, 'choice-buttons-font-size', 'cancelled'), /already done/);
  assert.throws(() => close(root, 'nope', 'done'), /no such entry/);
  assert.throws(() => close(root, 'news-sound', 'ready'), /done or cancelled/);
});

const page = (title, body, kind = 'bug') => `---\nkind: ${kind}\ntitle: ${title}\nunit: news-sound\n---\n${body}`;

test('file adds the page of Takt as a TODO entry to plan, with its request', () => {
  const { root, write, read } = project();
  write('found.md', page('"L\'éditeur **perd** le focus"', '## Seen\n\nThe focus is lost.\n\n## Where\n\n## Expected\n\nIt stays.\n'));
  const slug = file(root, 'found.md');
  assert.equal(slug, 'l-editeur-perd-le-focus');
  const entry = parseBacklog(read(BACKLOG)).entries.at(-1);
  assert.deepEqual([entry.slug, entry.title, entry.mode, entry.status], [slug, "L'éditeur perd le focus", 'interactive', 'TODO']);
  const request = read(`${PLANNING}/${slug}/00-request.md`);
  assert.match(request, /^# L'éditeur perd le focus — request\n\n\*Bug filed by Takt while working on `news-sound`\.\*\n\n## Seen\n\nThe focus is lost\./);
  assert.ok(fs.existsSync(path.join(root, PLANNING, slug, 'CONTEXT.md')));

  write('again.md', page("L'éditeur perd le focus", '## Seen\n\nTwice.\n', 'improvement'));
  assert.equal(file(root, 'again.md'), `${slug}-2`);
  assert.match(read(`${PLANNING}/${slug}-2/00-request.md`), /\*Improvement filed by Takt/);
  // The gate's docs step refuses a relative link that does not resolve.
  write('links.md', page('Links', '## Where\n\nIn [the form](app/form.php) and [the docs](https://a.b).\n'));
  file(root, 'links.md');
  assert.match(read(`${PLANNING}/links/00-request.md`), /In the form \(`app\/form\.php`\) and \[the docs\]\(https:\/\/a\.b\)\./);
  assert.match(read(`${PLANNING}/links/CONTEXT.md`), /\]\(\.\.\/\.\.\/\.\.\/\.agents\/loop\/references\/cross-cutting-checklist\.md\)/);
  write('none.md', page('', '## Seen\n'));
  assert.throws(() => file(root, 'none.md'), /no title/);
  write('plain.md', 'no front matter\n');
  assert.throws(() => file(root, 'plain.md'), /not bug or improvement/);
});

test('file prints the id alone, in a worktree that has no node_modules', () => {
  const { root, write, read } = project();
  for (const f of ['scripts/utils.js', 'scripts/add-task.js', 'scripts/takt/backlog.js']) write(f, fs.readFileSync(path.join(ROOT, f), 'utf8'));
  write('package.json', '{ "type": "module" }');
  write('found.md', page('Lost focus', '## Seen\n'));
  const res = spawnSync(process.execPath, ['scripts/takt/backlog.js', 'file', 'found.md'], { cwd: root, encoding: 'utf8' });
  assert.deepEqual([res.status, res.stdout], [0, 'lost-focus\n'], res.stderr);
  assert.match(read(BACKLOG), /`lost-focus\/` · interactive · TODO/);
});

test('ready-check takes the unit from TAKT_UNIT', () => {
  const { root } = project();
  assert.throws(() => run(['ready-check'], root, { TAKT_UNIT: 'nope' }), /nope: no such entry/);
});

// The two units the contract was drafted on, as they stood in the history.
test('the real task, chore and `v` row of the history are printed whole', (t) => {
  const show = (ref) => execFileSync('git', ['show', ref], { cwd: ROOT, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
  const at = (commit, slug) => {
    const { root, write } = project();
    write(BACKLOG, show(`${commit}:${BACKLOG}`));
    for (const f of ['00-request.md', 'CONTEXT.md']) write(`${PLANNING}/${slug}/${f}`, show(`${commit}:${PLANNING}/${slug}/${f}`));
    return unit(root, slug);
  };
  try {
    show(`94ab8da5^:${BACKLOG}`);
  } catch {
    return t.skip('shallow clone: the history is not there');
  }
  const task = at('94ab8da5^', 'chapter-image-upload-credit-cost');
  assert.deepEqual(task.tasks.map((p) => [p.id, p.model, p.checkpoint]), [['phase-1', 'opus', true], ['phase-2', undefined, undefined], ['phase-3', undefined, undefined]]);
  assert.equal(at('cd6838e4', 'moderation-report-button-accessible-name').tasks[0].model, 'haiku');
  assert.equal(at('f6cea4a4', 'news-static-page-sound-upload').tasks[0].checkpoint, true);
});
