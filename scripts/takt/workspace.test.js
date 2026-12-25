import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { prepare, teardown } from './workspace.js';

// A throwaway repo and one worktree of it: nothing here is the real checkout.
const sandbox = () => {
  const dir = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'workspace-')));
  const main = path.join(dir, 'main');
  fs.mkdirSync(main);
  const git = (cwd, ...args) => execFileSync('git', args, { cwd, stdio: 'pipe' });
  git(main, 'init', '-q');
  git(main, '-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-q', '--allow-empty', '-m', 'init');
  const wt = path.join(dir, 'wt');
  git(main, 'worktree', 'add', '-q', wt, '-b', 'wt');
  return { main, wt };
};

test('prepare refuses the main checkout and changes nothing', async () => {
  const { main } = sandbox();
  await assert.rejects(() => prepare(main), /main checkout/);
  assert.deepEqual(fs.readdirSync(main).sort(), ['.git']);
});

test('teardown refuses the main checkout before touching Docker', () => {
  const { main } = sandbox();
  fs.mkdirSync(path.join(main, 'vendor', 'bin'), { recursive: true });
  fs.writeFileSync(path.join(main, 'vendor', 'bin', 'sail'), '#!/bin/sh\ntouch "$(dirname "$0")/ran"\n', { mode: 0o755 });
  assert.throws(() => teardown(main), /main checkout/);
  assert.equal(fs.existsSync(path.join(main, 'vendor', 'bin', 'ran')), false);
});

test('the refusal also holds through a symlinked path to the main checkout', async () => {
  const { main } = sandbox();
  const link = `${main}-link`;
  fs.symlinkSync(main, link);
  await assert.rejects(() => prepare(link), /main checkout/);
});

test('a worktree is not refused (teardown with no vendor/ is a no-op)', () => {
  const { wt } = sandbox();
  assert.doesNotThrow(() => teardown(wt));
});
