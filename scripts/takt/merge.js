#!/usr/bin/env node
/*
  `node scripts/takt/merge.js <merge|revert>`: Takt's merging station, by pull
  request. See .agents/takt.md.

  merge   in the unit's worktree: main merged in when it moved, the branch
          pushed, its PR opened, the PR's checks waited for (CI runs on PRs
          only), then merged with a merge commit. The merge commit's sha is the
          last line.
  revert  in the main checkout, for `takt revert`: the merge reverted through
          a PR of its own.

  Exit 0: done; 1: not, the reason on the last line; 2: it could not run.
*/

import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

import { BACKLOG, parseBacklog } from './backlog.js';

const CHECKS_MAX_MS = 40 * 60_000;
const NO_CHECKS_MS = 3 * 60_000;

export function runProcess(cmd, args, { cwd, timeout } = {}) {
  const res = spawnSync(cmd, args, { cwd, encoding: 'utf8', timeout, maxBuffer: 64 * 1024 * 1024 });
  return { status: res.status ?? 1, stdout: (res.stdout ?? '').trim(), output: `${res.stdout ?? ''}${res.stderr ?? ''}${res.error?.message ?? ''}`.trim() };
}

const tool = (run, name, cwd) => (...args) => {
  const res = run(name, args, { cwd });
  if (res.status !== 0) throw new Error(`${name} ${args.slice(0, 2).join(' ')}: ${res.output.split('\n')[0]}`);
  return res.stdout;
};

class Park extends Error {}

/** `{ outcome: 'pass', pr, commit }` or `{ outcome: 'park', reason }`. */
export function merge({ root, branch, unit, title, evidence, run = runProcess, now = Date.now, sleep = sleepFor }) {
  const git = tool(run, 'git', root);
  const gh = tool(run, 'gh', root);
  try {
    const changes = git('status', '--porcelain', '--untracked-files=all');
    if (changes) throw new Park(`changes left: ${changes.split('\n').map((l) => l.slice(3)).join(', ')}`);

    git('fetch', '-q', 'origin', 'main');
    if (git('merge-base', 'HEAD', 'origin/main') !== git('rev-parse', 'origin/main')) {
      const merged = run('git', ['merge', '--no-edit', '-m', `chore(takt): merge main into ${unit}`, 'origin/main'], { cwd: root });
      if (merged.status !== 0) {
        const conflicts = run('git', ['diff', '--name-only', '--diff-filter=U'], { cwd: root }).stdout;
        run('git', ['merge', '--abort'], { cwd: root });
        throw new Park(`behind main, and main does not merge: ${conflicts.split('\n').join(', ') || merged.output.split('\n')[0]}`);
      }
    }

    git('push', '-q', '-u', 'origin', branch);
    const pr = openOrFind(run, gh, root, branch, { unit, title, evidence });
    const checks = waitForChecks(run, root, pr, { now, sleep });
    if (checks) throw new Park(`${pr}: ${checks}`);

    gh('pr', 'merge', pr, '--merge');
    const view = JSON.parse(gh('pr', 'view', pr, '--json', 'state,mergeCommit'));
    if (view.state !== 'MERGED') throw new Park(`${pr} is ${view.state}, not merged`);
    return { outcome: 'pass', pr, commit: view.mergeCommit.oid };
  } catch (error) {
    return { outcome: 'park', reason: error.message.replace(/\s+/g, ' ').trim() };
  }
}

// A PR left open by an earlier try is used again.
function openOrFind(run, gh, root, branch, { unit, title, evidence }) {
  const open = JSON.parse(gh('pr', 'list', '--head', branch, '--state', 'open', '--json', 'url'));
  if (open.length) return open[0].url;
  fs.mkdirSync(evidence, { recursive: true });
  const body = path.join(evidence, 'pr-body.md');
  fs.writeFileSync(body, [
    `Built by Takt: \`${unit}\`. Its record is \`docs/Feature_Planning/_done/${unit}.md\` when the task was wrapped.`,
    '',
    `Evidence: \`${evidence}\` on the machine that ran it.`,
    '',
    '🤖 Generated with [Claude Code](https://claude.com/claude-code)',
  ].join('\n'));
  return gh('pr', 'create', '--base', 'main', '--head', branch, '--title', `feat: ${title}`, '--body-file', body).split('\n').pop();
}

/** Nothing when the checks passed (or none ran); else why not. */
function waitForChecks(run, root, pr, { now, sleep }) {
  const started = now();
  for (;;) {
    const res = run('gh', ['pr', 'checks', pr, '--watch', '--fail-fast', '--interval', '30'], { cwd: root, timeout: CHECKS_MAX_MS });
    if (res.status === 0) return '';
    if (/no checks reported/i.test(res.output)) {
      if (now() - started > NO_CHECKS_MS) return '';
      sleep(20_000);
      continue;
    }
    if (now() - started >= CHECKS_MAX_MS) return 'the checks did not end in 40 min';
    const failed = res.output.split('\n').filter((l) => /\bfail/i.test(l)).map((l) => l.split('\t')[0]);
    return `checks red: ${failed.join(', ') || res.output.split('\n')[0]}`;
  }
}

const sleepFor = (ms) => Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, ms);

/** `{ ok: true, pr, commit }` or `{ ok: false, reason }`. */
export function revert({ main, unit, commit, run = runProcess }) {
  const git = tool(run, 'git', main);
  const gh = tool(run, 'gh', main);
  const branch = `revert/${unit}-takt`;
  let pushed = false;
  try {
    git('fetch', '-q', 'origin', 'main');
    git('switch', '-q', '-c', branch, 'origin/main');
    git('revert', '-m', '1', '--no-edit', commit);
    const reverted = git('rev-parse', 'HEAD');
    git('push', '-q', '-u', 'origin', branch);
    pushed = true;
    const pr = gh('pr', 'create', '--base', 'main', '--head', branch, '--title', `revert: ${unit}`, '--body', `Takt merged \`${unit}\` (${commit}); the manager asked for it to be reverted.`).split('\n').pop();
    gh('pr', 'merge', pr, '--merge');
    return { ok: true, pr, commit: reverted };
  } catch (error) {
    return { ok: false, reason: `revert ${pushed ? 'NOT merged' : 'FAILED'}: ${error.message.replace(/\s+/g, ' ').trim()}` };
  } finally {
    run('git', ['switch', '-q', 'main'], { cwd: main });
    run('git', ['pull', '-q', '--ff-only', 'origin', 'main'], { cwd: main });
  }
}

function titleOf(root, unit) {
  const entry = parseBacklog(fs.readFileSync(path.join(root, BACKLOG), 'utf8')).entries.find((e) => e.slug === unit);
  if (entry) return entry.title.replace(/`/g, '');
  // WRAP moved it under Done: its record's heading.
  const record = path.join(root, 'docs/Feature_Planning/_done', `${unit}.md`);
  const heading = fs.existsSync(record) ? fs.readFileSync(record, 'utf8').match(/^# (.+)$/m)?.[1] : null;
  return heading ?? unit;
}

const need = (env, name) => {
  if (!env[name]) throw new Error(`${name} is not set`);
  return env[name];
};

export function execute(name, { env = process.env, cwd = process.cwd(), log = console.log, tell = console.error } = {}) {
  try {
    if (name === 'merge') {
      const root = path.resolve(env.TAKT_WORKTREE || cwd);
      const unit = need(env, 'TAKT_UNIT');
      const merged = merge({ root, branch: need(env, 'TAKT_BRANCH'), unit, title: titleOf(root, unit), evidence: path.resolve(need(env, 'TAKT_EVIDENCE')) });
      log(merged.reason ?? `${merged.pr}\n${merged.commit}`);
      return merged.outcome === 'pass' ? 0 : 1;
    }
    if (name === 'revert') {
      // Takt runs the revert in the main checkout.
      const reverted = revert({ main: cwd, unit: need(env, 'TAKT_ITEM'), commit: need(env, 'TAKT_COMMIT') });
      log(reverted.reason ?? `${reverted.pr}\n${reverted.commit}`);
      return reverted.ok ? 0 : 1;
    }
    tell('usage: node scripts/takt/merge.js <merge|revert>');
    return 2;
  } catch (error) {
    tell(`${name}: ${error.message.split('\n')[0]}`);
    return 2;
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) process.exit(execute(process.argv[2]));
