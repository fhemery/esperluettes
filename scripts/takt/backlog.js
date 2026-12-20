#!/usr/bin/env node
/*
  `pnpm --silent backlog <question>`: Takt's adapter over the loop's backlog
  (docs/Feature_Planning/BACKLOG.md) and its task folders. See .agents/takt.md.

  Each answer is one JSON line with "v": 1; `mark` prints nothing. A refusal
  exits 1 with one line on stderr.

  Units: a backlog entry. `interactive` entries are Takt `task`s, worked phase
  by phase (the rows of CONTEXT.md §3.1); `auto` entries are `chore`s, worked
  as one piece from 00-request.md.
*/

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

export const PLANNING = 'docs/Feature_Planning';
export const BACKLOG = `${PLANNING}/BACKLOG.md`;

const TYPES = { task: 'interactive', chore: 'auto' };
const PHASE = /^(.+)-phase-(\d+v?)$/;

// ---------------------------------------------------------------- the backlog

const ENTRY = /^- \*\*(.+?)\*\* · `([^`/]+)\/` · (interactive|auto)((?: · [a-z]+:[^\s·]+)*) · (.*)$/;

/** The entries of BACKLOG.md above `## Done`, with their line index. */
export function parseBacklog(text) {
  const lines = text.split('\n');
  const doneIdx = lines.findIndex((l) => l.trim() === '## Done');
  const entries = [];
  lines.forEach((line, index) => {
    if (doneIdx !== -1 && index > doneIdx) return;
    const m = line.match(ENTRY);
    if (!m) return;
    const [, title, slug, mode, hints, rest] = m;
    const complexity = Number(hints.match(/complexity:([1-5])/)?.[1]) || null;
    const { status, tail } = splitStatus(rest);
    entries.push({ index, title, slug, mode, type: mode === 'auto' ? 'chore' : 'task', complexity, status, tail });
  });
  return { lines, doneIdx, entries };
}

// The status is the first word of the last field; what follows (": a note") is kept as it is.
function splitStatus(rest) {
  if (rest.startsWith('BLOCKED:')) return { status: rest, tail: '' };
  const m = rest.match(/^([A-Z]+(?::[A-Z]+)?(?: \(\d+\/\d+\))?)(.*)$/);
  return m ? { status: m[1], tail: m[2] } : { status: rest, tail: '' };
}

/** Takt's state of an entry, from its status. */
export function stateOf(status) {
  if (status === 'READY') return 'ready';
  if (status === 'BUILT') return 'built';
  if (status === 'APPROVED') return 'approved';
  if (status === 'CANCELLED') return 'cancelled';
  if (/^WIP:(BUILD|VERIFY|WRAP)/.test(status)) return 'in-progress';
  return 'draft'; // TODO, WIP:REFINE|DESIGN|PLAN, BLOCKED:<reason>
}

const read = (root, rel) => fs.readFileSync(path.join(root, rel), 'utf8');
const exists = (root, rel) => fs.existsSync(path.join(root, rel));
const archived = (root, slug) => exists(root, `${PLANNING}/_done/${slug}.md`);

function entryOf(root, slug) {
  const backlog = parseBacklog(read(root, BACKLOG));
  const entry = backlog.entries.find((e) => e.slug === slug);
  return { backlog, entry };
}

function writeStatus(root, backlog, entry, status) {
  backlog.lines[entry.index] = backlog.lines[entry.index].replace(/ · [^·]*$/, ` · ${status}${entry.tail}`);
  fs.writeFileSync(path.join(root, BACKLOG), backlog.lines.join('\n'));
}

// ---------------------------------------------------------------- the phases

const contextPath = (slug) => `${PLANNING}/${slug}/CONTEXT.md`;

/** The rows of §3.1's phase index: id, name, size, depends on, status, risky. */
export function parsePhases(context) {
  const start = context.indexOf('### 3.1 Phase index');
  if (start === -1) return [];
  const rows = [];
  for (const line of context.slice(start).split('\n').slice(1)) {
    if (/^#{2,3} /.test(line)) break;
    if (!line.startsWith('|')) continue; // the template quotes a row in its prose
    const cells = line.split('|').slice(1, -1).map((c) => c.trim());
    if (cells.length < 5 || !/^\d+v?$/.test(cells[0])) continue;
    const [id, name, size, depends, status] = cells;
    rows.push({
      id,
      name: name.replace(/\*\*risky\*\*|\brisky\b/gi, '').replace(/\s+[—-]\s*$/, '').trim(),
      risky: /\brisky\b/i.test(name),
      size: ['S', 'M', 'L'].includes(size) ? size : undefined,
      dependsOn: depends.split(/[,\s]+/).filter((d) => /^\d+v?$/.test(d)),
      status: status.toUpperCase(),
    });
  }
  return rows;
}

const PHASE_STATES = { TODO: 'ready', WIP: 'in-progress', BUILT: 'built', DONE: 'done', CANCELLED: 'cancelled' };
const PHASE_STATUS = { 'in-progress': 'WIP', built: 'BUILT', done: 'DONE', cancelled: 'CANCELLED', ready: 'TODO' };

function setPhaseStatus(context, id, status) {
  const start = context.indexOf('### 3.1 Phase index');
  const lines = context.split('\n');
  let at = context.slice(0, start).split('\n').length - 1;
  for (; at < lines.length; at++) {
    const cells = lines[at].split('|');
    if (cells.length > 5 && cells[1].trim() === id) {
      cells[5] = ` ${status} `;
      lines[at] = cells.join('|');
      return lines.join('\n');
    }
  }
  throw new Error(`mark: no row ${id} in the phase index`);
}

/** The text of `### Phase <n> — …` (or `## Checkpoint <n>v — …`) up to the next heading of level 2 or 3. */
export function phaseSection(context, id) {
  const lines = context.split('\n');
  const head = lines.findIndex((l) => new RegExp(`^#{2,3} (Phase|Checkpoint) ${id}(?![\\dv])`).test(l));
  if (head === -1) return '';
  let end = head + 1;
  while (end < lines.length && !/^#{2,3} /.test(lines[end])) end++;
  return lines.slice(head, end).join('\n').trim();
}

/** The body of one `## N.` section. */
export function section(context, n) {
  const m = context.match(new RegExp(`^## ${n}\\. .*$([\\s\\S]*?)(?=^## \\d+\\. |(?![\\s\\S]))`, 'm'));
  return m ? m[0].trim() : '';
}

// ---------------------------------------------------------------- the questions

export function queue(root, type, state) {
  if (!TYPES[type]) throw new Error(`queue: --type "${type}" is not one of ${Object.keys(TYPES).join(', ')}.`);
  const units = parseBacklog(read(root, BACKLOG))
    .entries.filter((e) => e.type === type && stateOf(e.status) === state)
    .map((e) => {
      const unit = { id: e.slug, title: e.title, state: 'ready' };
      if (state !== 'draft') return unit;
      const reason = e.status.startsWith('BLOCKED:') ? `blocked: ${e.status.slice(8).trim()}` : 'draft';
      return { ...unit, state: 'waiting', reason };
    });
  return { v: 1, units };
}

export function checkpoints(root, unit) {
  const { entry } = entryOf(root, unit);
  if (!entry) {
    if (archived(root, unit)) return { v: 1, unit, checkpoints: [] };
    throw new Error(`${unit}: no such entry in ${BACKLOG}.`);
  }
  if (entry.type === 'chore' || !exists(root, contextPath(unit))) return { v: 1, unit, checkpoints: [] };
  const list = parsePhases(read(root, contextPath(unit))).map((p) => ({
    id: `${unit}-phase-${p.id}`,
    title: p.name,
    state: PHASE_STATES[p.status] ?? 'ready',
    dependsOn: p.dependsOn.map((d) => `${unit}-phase-${d}`),
    ...(p.size ? { size: p.size } : {}),
  }));
  return { v: 1, unit, checkpoints: list };
}

export function brief(root, item) {
  const phase = item.match(PHASE);
  const slug = phase ? phase[1] : item;
  const { entry } = entryOf(root, slug);
  if (!entry) throw new Error(`${item}: no such entry in ${BACKLOG}.`);
  const dir = `${PLANNING}/${slug}`;
  const request = exists(root, `${dir}/00-request.md`) ? read(root, `${dir}/00-request.md`) : '';
  const context = exists(root, contextPath(slug)) ? read(root, contextPath(slug)) : '';
  const rating = entry.complexity ? `, complexity ${entry.complexity}/5` : '';

  if (phase) {
    const id = phase[2];
    const kind = id.endsWith('v')
      ? `a checkpoint row: follow \`.agents/skills/verify-visually/SKILL.md\` against the existing consumers it names, and change no code`
      : `follow \`.agents/skills/implement-phase/SKILL.md\` for this phase only`;
    const text = [
      `Phase ${id} of task \`${slug}\` "${entry.title}"${rating}. Working file: \`${contextPath(slug)}\`. This row is ${kind}.`,
      section(context, 0),
      phaseSection(context, id) || `No "### Phase ${id}" section in ${contextPath(slug)}: park.`,
    ].join('\n\n');
    return { v: 1, item, text };
  }

  const head =
    entry.type === 'chore'
      ? `Chore \`${slug}\` "${entry.title}"${rating}: an \`auto\` task, with no spec and no plan. The request below is the whole brief: work it as one phase, test first. Folder: \`${dir}/\`.`
      : `Task \`${slug}\` "${entry.title}"${rating}, in \`${dir}/\`: \`00-request.md\`, \`CONTEXT.md\` (§1 spec, §2 architecture, §3 plan, §4 decisions). Every phase is built.`;
  const text = [head, `--- ${dir}/00-request.md\n${request}`, context && section(context, 0)].filter(Boolean).join('\n\n');
  return { v: 1, item, text };
}

const BY_COMPLEXITY = { 1: 'haiku', 2: 'haiku', 3: 'sonnet', 4: 'sonnet', 5: 'opus' };

export function model(root, item) {
  const phase = item.match(PHASE);
  const { entry } = entryOf(root, phase ? phase[1] : item);
  if (!entry) throw new Error(`${item}: no such entry in ${BACKLOG}.`);
  if (phase && exists(root, contextPath(phase[1]))) {
    const row = parsePhases(read(root, contextPath(phase[1]))).find((p) => p.id === phase[2]);
    if (row?.risky) return { v: 1, item, model: 'opus' };
  }
  return { v: 1, item, model: BY_COMPLEXITY[entry.complexity] ?? null };
}

function git(root, ...args) {
  return execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

export function mark(root, item, state) {
  const phase = item.match(PHASE);
  if (phase) return markPhase(root, phase[1], phase[2], state);
  const { backlog, entry } = entryOf(root, item);
  if (!entry) {
    // WRAP archived it on the branch: the marks after it change nothing.
    if (archived(root, item) && ['approved', 'done', 'cancelled'].includes(state)) return;
    throw new Error(`${item}: no such entry in ${BACKLOG}.`);
  }
  switch (state) {
    case 'ready': {
      if (stateOf(entry.status) !== 'draft') throw new Error(`mark ready: ${item} is ${entry.status}, not a draft.`);
      writeStatus(root, backlog, entry, 'READY');
      git(root, 'add', '--', BACKLOG);
      // Only the backlog line changed: the hooks' tests have nothing to check.
      git(root, 'commit', '-q', '--no-verify', '-m', `chore(backlog): ${item} ready`, '--', BACKLOG);
      return;
    }
    case 'in-progress':
      return writeStatus(root, backlog, entry, buildStatus(root, entry));
    case 'built':
      return writeStatus(root, backlog, entry, 'BUILT');
    case 'approved':
      return writeStatus(root, backlog, entry, 'APPROVED');
    case 'cancelled':
      return writeStatus(root, backlog, entry, 'CANCELLED');
    case 'done':
      return archiveEntry(root, backlog, entry);
    default:
      throw new Error(`mark: "${state}" is not a state of a task (ready, in-progress, built, approved, done, cancelled).`);
  }
}

// `WIP:BUILD (2/5)`: the phases done, out of all.
function buildStatus(root, entry) {
  if (entry.type === 'chore' || !exists(root, contextPath(entry.slug))) return 'WIP:BUILD';
  const phases = parsePhases(read(root, contextPath(entry.slug))).filter((p) => p.status !== 'CANCELLED');
  const done = phases.filter((p) => p.status === 'DONE').length;
  return phases.length ? `WIP:BUILD (${done}/${phases.length})` : 'WIP:BUILD';
}

function markPhase(root, slug, id, state) {
  const status = PHASE_STATUS[state];
  if (!status) throw new Error(`mark: "${state}" is not a state of a phase (in-progress, built, done, cancelled).`);
  const file = path.join(root, contextPath(slug));
  if (!fs.existsSync(file)) throw new Error(`${slug}-phase-${id}: ${contextPath(slug)} not found.`);
  fs.writeFileSync(file, setPhaseStatus(fs.readFileSync(file, 'utf8'), id, status));
  const { backlog, entry } = entryOf(root, slug);
  if (entry && stateOf(entry.status) === 'in-progress') writeStatus(root, backlog, entry, buildStatus(root, entry));
}

// An entry WRAP did not archive (it changed nothing to archive) goes under `## Done` as it is.
function archiveEntry(root, backlog, entry) {
  const { lines, doneIdx } = backlog;
  const [line] = lines.splice(entry.index, 1);
  let at = doneIdx; // the line after the heading, which moved up by one
  while (at < lines.length && lines[at].trim() === '') at++;
  lines.splice(at, 0, `- \`${entry.slug}\` · ${line.match(ENTRY)[1]}`);
  fs.writeFileSync(path.join(root, BACKLOG), lines.join('\n'));
}

// ---------------------------------------------------------------- ready check

/** The faults that keep an entry off the line, one line each; none when it may be made ready. */
export function readyFaults(root, slug) {
  const { entry } = entryOf(root, slug);
  if (!entry) return [`${slug}: no such entry in ${BACKLOG}`];
  const dir = `${PLANNING}/${slug}`;
  const faults = [];
  if (!exists(root, `${dir}/00-request.md`)) faults.push(`${slug}: no ${dir}/00-request.md`);
  if (entry.type === 'task') {
    if (!exists(root, contextPath(slug))) faults.push(`${slug}: no ${contextPath(slug)}`);
    else {
      const context = read(root, contextPath(slug));
      for (const n of [1, 2, 3]) {
        if (/_Not written yet\._\s*$/.test(section(context, n))) faults.push(`${slug}: §${n} of CONTEXT.md is not written (run /plan-task ${slug})`);
      }
      const phases = parsePhases(context);
      if (!phases.length) faults.push(`${slug}: §3.1 has no phase row`);
      for (const p of phases) {
        if (!p.id.endsWith('v') && !phaseSection(context, p.id)) faults.push(`${slug}: phase ${p.id} has no "### Phase ${p.id}" section`);
      }
    }
  }
  let changed = '';
  try {
    changed = git(root, 'status', '--porcelain', '--', dir);
  } catch {
    // not a git checkout: nothing to compare with
  }
  if (changed) faults.push(`${slug}: ${dir}/ has changes not committed; the line only sees what is committed`);
  return faults;
}

// ---------------------------------------------------------------- the command

function option(args, name) {
  const at = args.indexOf(`--${name}`);
  return at < 0 ? undefined : args[at + 1];
}

export function run(args, root, env = process.env) {
  const [command, ...rest] = args;
  switch (command) {
    case 'queue':
      return queue(root, option(rest, 'type'), option(rest, 'state'));
    case 'checkpoints':
      return checkpoints(root, rest[0]);
    case 'brief':
      return brief(root, rest[0]);
    case 'model':
      return model(root, rest[0]);
    case 'mark':
      mark(root, rest[0], rest[1]);
      return undefined;
    case 'ready-check': {
      const faults = readyFaults(root, rest[0] ?? env.TAKT_ITEM);
      if (faults.length) throw new Error(faults.join('\n'));
      return undefined;
    }
    default:
      throw new Error('pnpm backlog queue --type <task|chore> --state <s> | checkpoints <slug> | brief <slug|slug-phase-N> | model <item> | mark <item> <state> | ready-check [<slug>]');
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  try {
    const answer = run(process.argv.slice(2), process.cwd());
    if (answer) console.log(JSON.stringify(answer));
  } catch (error) {
    console.error(error.message);
    process.exit(1);
  }
}
