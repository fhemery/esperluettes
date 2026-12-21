// factory.json against what it names in this project.
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const ROOT = path.resolve(import.meta.dirname, '..', '..');
const factory = JSON.parse(fs.readFileSync(path.join(ROOT, 'factory.json'), 'utf8'));
const steps = factory.departments.flatMap((d) => d.steps);

test('each agent named is in .claude/agents, and none of them mentions Takt', () => {
  const named = new Set([factory.fixer.agent, ...steps.map((s) => s.agent).filter(Boolean)]);
  for (const agent of named) {
    assert.doesNotMatch(fs.readFileSync(path.join(ROOT, `.claude/agents/${agent}.md`), 'utf8'), /takt/i, agent);
  }
});

test('each command named exists', () => {
  const { scripts } = JSON.parse(fs.readFileSync(path.join(ROOT, 'package.json'), 'utf8'));
  const commands = [
    ...Object.values(factory.calls), ...factory.prepare, ...factory.clean,
    ...[...factory.ready, ...factory.merge.gates, ...steps].flatMap((s) => [s.run, s.when].filter(Boolean)),
  ];
  for (const [tool, ...args] of commands) {
    if (tool === 'node') assert.ok(fs.existsSync(path.join(ROOT, args[0])), args[0]);
    else assert.ok(scripts[args.find((a) => a !== 'run' && !a.startsWith('--'))], `${tool} ${args.join(' ')}`);
  }
});

test('one line takes each type `unit` prints, through departments that exist', () => {
  assert.deepEqual(factory.lines.flatMap((l) => l.takes).sort(), ['chore', 'task']);
  const known = factory.departments.map((d) => d.id);
  for (const line of factory.lines) for (const id of line.departments) assert.ok(known.includes(id), id);
});

test('the messages of Takt pass commitlint', () => {
  const fill = (template, values) => template.replace(/\{([a-z-]+)\}/g, (_, key) => values[key] ?? assert.fail(`{${key}} is unknown`));
  const long = 'moderation-report-button-accessible-name';
  const messages = [
    fill(factory.commits.task, { 'id-lower': 'phase-1', title: 'Server-side charge: count, pre-check, atomic spend' }),
    fill(factory.commits.task, { 'id-lower': 'phase-2', title: 'Per-field notice: Editor `imageNotice` prop + Story form wiring' }),
    fill(factory.commits.task, { 'id-lower': long, title: 'Moderation — give the compact report button an…' }),
    fill(factory.commits.merge, { 'unit-lower': long, title: 'Moderation — give the compact report button an…' }),
    fill(factory.commits.close, { 'unit-lower': long, state: 'done' }),
    fill(factory.commits.close, { 'unit-lower': long, state: 'cancelled' }),
    ...['fix', 'update', 'file'].map((kind) => fill(factory.commits[kind], { 'unit-lower': long })),
  ];
  for (const input of messages) {
    const lint = spawnSync(path.join(ROOT, 'node_modules/.bin/commitlint'), [], { cwd: ROOT, input, encoding: 'utf8' });
    assert.equal(lint.status, 0, `${input}\n${lint.stdout}${lint.stderr}`);
  }
});
