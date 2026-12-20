import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { merge } from './merge.js';

// A fake `git` and `gh`: each call is logged, answered from `answers` by its first words.
function fake(answers) {
  const calls = [];
  const run = (cmd, args) => {
    const line = [cmd, ...args].join(' ');
    calls.push(line);
    const key = Object.keys(answers).find((k) => line.startsWith(k));
    const answer = key ? answers[key] : { status: 0, stdout: '' };
    const res = typeof answer === 'function' ? answer() : answer;
    return { status: res.status ?? 0, stdout: res.stdout ?? '', output: res.output ?? res.stdout ?? '' };
  };
  return { run, calls };
}

const base = {
  'git merge-base': { stdout: 'abc' },
  'git rev-parse origin/main': { stdout: 'abc' },
  'gh pr list': { stdout: '[]' },
  'gh pr create': { stdout: 'https://github.com/o/r/pull/7' },
  'gh pr view': { stdout: JSON.stringify({ state: 'MERGED', mergeCommit: { oid: 'f00d' } }) },
};

const options = (run) => ({
  root: '/w', branch: 'takt/x', unit: 'x', title: 'Do x',
  evidence: fs.mkdtempSync(path.join(os.tmpdir(), 'takt-merge-')),
  run, now: () => 0, sleep: () => {},
});

test('a branch up to date opens its PR, waits for the checks, and merges with a merge commit', () => {
  const { run, calls } = fake(base);
  assert.deepEqual(merge(options(run)), { outcome: 'pass', pr: 'https://github.com/o/r/pull/7', commit: 'f00d' });
  assert.ok(calls.some((c) => c.startsWith('gh pr checks https://github.com/o/r/pull/7 --watch')));
  assert.ok(calls.includes('gh pr merge https://github.com/o/r/pull/7 --merge'));
  assert.ok(!calls.some((c) => c.startsWith('git merge --no-edit')));
});

test('a branch behind main gets main merged in before its push', () => {
  const { run, calls } = fake({ ...base, 'git rev-parse origin/main': { stdout: 'def' } });
  assert.equal(merge(options(run)).outcome, 'pass');
  const at = (prefix) => calls.findIndex((c) => c.startsWith(prefix));
  assert.ok(at('git merge --no-edit') < at('git push'));
});

test('red checks park the unit and merge nothing', () => {
  const { run, calls } = fake({ ...base, 'gh pr checks': { status: 1, output: 'tests\tfail\t3m\thttps://…' } });
  const merged = merge(options(run));
  assert.equal(merged.outcome, 'park');
  assert.match(merged.reason, /checks red: tests/);
  assert.ok(!calls.some((c) => c.startsWith('gh pr merge')));
});

test('changes left in the worktree park before anything is pushed', () => {
  const { run, calls } = fake({ ...base, 'git status': { stdout: ' M app/x.php' } });
  assert.match(merge(options(run)).reason, /changes left: app\/x.php/);
  assert.ok(!calls.some((c) => c.startsWith('git push')));
});

test('a PR an earlier try opened is used again', () => {
  const { run, calls } = fake({ ...base, 'gh pr list': { stdout: JSON.stringify([{ url: 'https://github.com/o/r/pull/3' }]) } });
  assert.equal(merge(options(run)).outcome, 'pass');
  assert.ok(!calls.some((c) => c.startsWith('gh pr create')));
  assert.ok(calls.includes('gh pr merge https://github.com/o/r/pull/3 --merge'));
});
