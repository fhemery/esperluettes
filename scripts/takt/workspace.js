#!/usr/bin/env node
/*
  `node scripts/takt/workspace.js <prepare|teardown>`: the app stack of a Takt
  worktree (`.takt/worktrees/<unit>`), so the gate, the e2e suite and the
  visual verifier have a Sail instance of their own. See .agents/takt.md.

  prepare   .env from the main checkout's, its ports shifted to a free offset
            (kept on a resume); vendor/ through the Sail image (no PHP on the
            host); node_modules/ and the asset build; `sail up -d`; a fresh
            database migrated and seeded.
  teardown  `sail down -v`: the containers and the volume of this worktree.

  Exit 0: done; 1: not, the reason on the last line.
*/

import { execFileSync, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import net from 'node:net';
import os from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

import { PORTS, writeInstanceEnv } from '../instance-env.js';

// Sibling worktrees made by `pnpm run worktree` take the low offsets.
const FIRST_OFFSET = 10;
const LAST_OFFSET = 60;
const IMAGE = 'sail-8.4/app';

const run = (cmd, args, cwd, extra = {}) => {
  const res = spawnSync(cmd, args, { cwd, stdio: 'inherit', env: { ...process.env, ...extra } });
  if (res.status !== 0) throw new Error(`${cmd} ${args.slice(0, 2).join(' ')} failed (exit ${res.status ?? res.error?.message})`);
};

const git = (cwd, ...args) => execFileSync('git', args, { cwd, encoding: 'utf8' }).trim();

function mainCheckout(cwd) {
  return git(cwd, 'worktree', 'list', '--porcelain').split('\n')[0].replace(/^worktree /, '');
}

// A port nothing answers on. Not a test bind: :80 + offset is below 1024, which
// only Docker's daemon may bind.
const free = (port) =>
  new Promise((resolve) => {
    const socket = net.connect({ port, host: '127.0.0.1' });
    socket.setTimeout(500);
    socket.once('connect', () => { socket.destroy(); resolve(false); });
    socket.once('timeout', () => { socket.destroy(); resolve(false); });
    socket.once('error', (error) => resolve(error.code === 'ECONNREFUSED'));
  });

export async function freeOffset(isFree = free) {
  for (let offset = FIRST_OFFSET; offset <= LAST_OFFSET; offset++) {
    const ports = Object.values(PORTS).map((p) => p + offset);
    if ((await Promise.all(ports.map(isFree))).every(Boolean)) return offset;
  }
  throw new Error(`no free port offset from ${FIRST_OFFSET} to ${LAST_OFFSET}`);
}

async function prepare(root) {
  const unit = process.env.TAKT_UNIT || path.basename(root);
  const sail = path.join(root, 'vendor', 'bin', 'sail');

  if (!fs.existsSync(path.join(root, '.env'))) {
    const main = mainCheckout(root);
    const offset = await freeOffset();
    writeInstanceEnv(root, fs.readFileSync(path.join(main, '.env'), 'utf8'), offset, `esperluettes_takt_${unit.replace(/-/g, '_')}`);
    // The shifted e2e URL is this instance's, not a change of the task.
    git(root, 'update-index', '--skip-worktree', '.env.e2e');
    console.log(`workspace: ports shifted by ${offset} (app :${PORTS.APP_PORT + offset}, e2e :${PORTS.E2E_PORT + offset})`);
  }

  if (!fs.existsSync(path.join(root, 'vendor', 'autoload.php'))) {
    const cache = path.join(os.homedir(), '.cache', 'composer');
    fs.mkdirSync(cache, { recursive: true });
    run('docker', [
      'run', '--rm', '--entrypoint', 'composer',
      '-u', `${process.getuid()}:${process.getgid()}`,
      '-e', 'COMPOSER_HOME=/tmp/composer', '-v', `${cache}:/tmp/composer/cache`,
      '-v', `${root}:/var/www/html`, '-w', '/var/www/html',
      IMAGE, 'install', '--no-interaction', '--no-progress',
    ], root);
  }

  run('pnpm', ['install', '--frozen-lockfile', '--prefer-offline'], root);
  // The pages need the Vite manifest; the review builds again before e2e.
  run('pnpm', ['run', 'build'], root);

  // No container listed: a stack that has never run, or was torn down with its volume.
  const listed = spawnSync(sail, ['ps', '-q'], { cwd: root, encoding: 'utf8' });
  const fresh = listed.status !== 0 || !listed.stdout.trim();
  run(sail, ['up', '-d'], root);
  if (fresh) {
    waitForDatabase(sail, root);
    run(sail, ['artisan', 'migrate:fresh', '--seed', '--force'], root);
  }
}

function waitForDatabase(sail, root) {
  for (let i = 0; i < 30; i++) {
    const res = spawnSync(sail, ['artisan', 'db:show', '--counts'], { cwd: root, stdio: 'ignore' });
    if (res.status === 0) return;
    spawnSync('sleep', ['2']);
  }
  throw new Error('the database did not answer in 60 s');
}

function teardown(root) {
  const sail = path.join(root, 'vendor', 'bin', 'sail');
  if (!fs.existsSync(sail)) return;
  run(sail, ['down', '-v', '--remove-orphans'], root);
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const root = path.resolve(process.env.TAKT_WORKTREE || process.cwd());
  const command = process.argv[2];
  try {
    if (command === 'prepare') await prepare(root);
    else if (command === 'teardown') teardown(root);
    else {
      console.error('usage: node scripts/takt/workspace.js <prepare|teardown>');
      process.exit(2);
    }
  } catch (error) {
    console.error(`workspace ${command}: ${error.message}`);
    process.exit(1);
  }
}
