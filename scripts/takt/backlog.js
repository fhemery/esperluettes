#!/usr/bin/env node
/*
  `pnpm --silent backlog <call>`: what Takt asks of the loop's backlog
  (docs/Feature_Planning/BACKLOG.md) and its task folders. See .agents/takt.md.

  unit <slug>                     the unit, as one JSON line
  close <slug> done|cancelled     its end, written in the backlog
  file <path>                     a bug or an improvement, added as a TODO entry
  ready-check [<slug>]            what keeps a planned entry off the line
  visual-checkpoint               0 when a `v` row follows TAKT_TASKS, else 1

  Nothing here commits. A refusal exits 1 with its reason on stderr
  (visual-checkpoint: 2, since 1 skips the step).

  Units: a backlog entry. `interactive` entries are Takt `task`s, worked phase
  by phase (the rows of CONTEXT.md §3.1); `auto` entries are `chore`s, worked
  as one piece from 00-request.md.
*/

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

export const PLANNING = 'docs/Feature_Planning';
export const BACKLOG = `${PLANNING}/BACKLOG.md`;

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

const read = (root, rel) => fs.readFileSync(path.join(root, rel), 'utf8');
const exists = (root, rel) => fs.existsSync(path.join(root, rel));
const archived = (root, slug) => exists(root, `${PLANNING}/_done/${slug}.md`);

function entryOf(root, slug) {
  const backlog = parseBacklog(read(root, BACKLOG));
  const entry = backlog.entries.find((e) => e.slug === slug);
  return { backlog, entry };
}

function writeStatus(root, backlog, entry, status) {
  const line = backlog.lines[entry.index];
  const kept = line.slice(0, line.length - `${entry.status}${entry.tail}`.length); // the note may hold a " · "
  backlog.lines[entry.index] = `${kept}${status}${entry.tail}`;
  fs.writeFileSync(path.join(root, BACKLOG), backlog.lines.join('\n'));
}

// An entry WRAP did not archive goes under `## Done` as it is.
function archiveEntry(root, backlog, entry) {
  const { lines, doneIdx } = backlog;
  const [line] = lines.splice(entry.index, 1);
  let at = doneIdx; // the line after the heading, which moved up by one
  while (at < lines.length && lines[at].trim() === '') at++;
  lines.splice(at, 0, `- \`${entry.slug}\` · ${line.match(ENTRY)[1]}`);
  fs.writeFileSync(path.join(root, BACKLOG), lines.join('\n'));
}

// ---------------------------------------------------------------- the phases

const contextPath = (slug) => `${PLANNING}/${slug}/CONTEXT.md`;

/** The rows of §3.1's phase index. */
export function parsePhases(context) {
  const start = context.indexOf('### 3.1 Phase index');
  if (start === -1) return [];
  const rows = [];
  for (const line of context.slice(start).split('\n').slice(1)) {
    if (/^#{2,3} /.test(line)) break;
    if (!line.startsWith('|')) continue; // the template quotes a row in its prose
    const cells = line.split('|').slice(1, -1).map((c) => c.trim());
    if (cells.length < 5 || !/^\d+v?$/.test(cells[0])) continue;
    const [id, name, , , status] = cells;
    rows.push({
      id,
      name: name.replace(/\*\*risky\*\*|\brisky\b/gi, '').replace(/\s+[—-]\s*$/, '').trim(),
      risky: /\brisky\b/i.test(name),
      status: status.toUpperCase(),
    });
  }
  return rows;
}

const livePhases = (root, slug) => parsePhases(read(root, contextPath(slug))).filter((p) => p.status !== 'CANCELLED');

/** The text of `### Phase <n> — …` up to the next heading of level 2 or 3. */
export function phaseSection(context, id) {
  const lines = context.split('\n');
  const head = lines.findIndex((l) => new RegExp(`^#{2,3} Phase ${id}(?![\\dv])`).test(l));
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

// ---------------------------------------------------------------- the calls

const BY_COMPLEXITY = { 1: 'haiku', 2: 'haiku', 3: 'sonnet', 4: 'sonnet', 5: 'opus' };

// The phase-implementer's own model is sonnet: only another one is named.
const otherModel = (name) => (name && name !== 'sonnet' ? { model: name } : {});

// commitlint refuses a header over 100 characters, and Takt's fallback message
// for a task is `feat: <id> <title>` (factory.json).
function taskTitle(id, title) {
  const room = 100 - `feat: ${id} `.length;
  const whole = title.replace(/\.+$/, '');
  return whole.length <= room ? whole : `${whole.slice(0, room - 1).replace(/\s+\S*$/, '')}…`;
}

/** The unit Takt builds: what `takt submit <slug>` asks for. */
export function unit(root, slug) {
  const { entry } = entryOf(root, slug);
  if (!entry) throw new Error(archived(root, slug) ? `${slug}: already done.` : `${slug}: no such entry in ${BACKLOG}.`);
  const chore = entry.type === 'chore';
  const files = [`${PLANNING}/${slug}/00-request.md`, ...(chore ? [] : [contextPath(slug)])];
  for (const f of files) if (!exists(root, f)) throw new Error(`${slug}: no ${f}.`);
  const model = BY_COMPLEXITY[entry.complexity];
  const head = { format: 1, id: slug, type: entry.type, title: entry.title, read: files };
  if (chore) {
    return {
      ...head,
      facts: { how: 'No spec and no plan: work it as one phase, test first.' },
      tasks: [{ id: slug, title: taskTitle(slug, entry.title), ...otherModel(model) }],
    };
  }

  const tasks = [];
  for (const phase of livePhases(root, slug)) {
    if (phase.id.endsWith('v')) {
      // A checkpoint row is no task: the phase before it is where the work is checked.
      if (tasks.length) tasks.at(-1).checkpoint = true;
      continue;
    }
    if (!phase.name) throw new Error(`${slug}: phase ${phase.id} has no name in ${contextPath(slug)} (run /plan-task ${slug}).`);
    const id = `phase-${phase.id}`;
    tasks.push({
      id,
      title: taskTitle(id, phase.name),
      ...otherModel(phase.risky ? 'opus' : model),
      ...(phase.risky ? { checkpoint: true } : {}),
    });
  }
  if (!tasks.length) throw new Error(`${slug}: no phase in §3.1 of ${contextPath(slug)} (run /plan-task ${slug}).`);
  return { ...head, tasks };
}

/** Whether a checkpoint row (`2v`) follows one of the tasks this step is about. */
export function visualCheckpoint(root, env) {
  const { TAKT_UNIT: slug, TAKT_TASKS: ids } = env;
  if (!slug || !ids?.trim()) throw new Error('visual-checkpoint: TAKT_UNIT and TAKT_TASKS must be set.');
  const { entry } = entryOf(root, slug);
  if (!entry) throw new Error(`${slug}: no such entry in ${BACKLOG}.`);
  if (entry.type === 'chore') return false;
  const phases = livePhases(root, slug);
  return ids.trim().split(/\s+/).map((id) => {
    const at = phases.findIndex((p) => `phase-${p.id}` === id);
    if (at === -1) throw new Error(`${slug}: no ${id} in the phase index.`);
    return phases[at + 1]?.id.endsWith('v') ?? false;
  }).some(Boolean);
}

/** `done` or `cancelled`, written in the backlog and left for Takt to commit. */
export function close(root, slug, state) {
  if (!['done', 'cancelled'].includes(state)) throw new Error(`close: "${state}" is not done or cancelled.`);
  const { backlog, entry } = entryOf(root, slug);
  if (entry) return state === 'done' ? archiveEntry(root, backlog, entry) : writeStatus(root, backlog, entry, 'CANCELLED');
  // WRAP archived it, or an earlier close did.
  const done = archived(root, slug) || backlog.lines.some((l, i) => i > backlog.doneIdx && l.startsWith(`- \`${slug}\` · `));
  if (!done) throw new Error(`${slug}: no such entry in ${BACKLOG}.`);
  if (state === 'cancelled') throw new Error(`${slug}: already done.`);
}

/**
 * Adds the bug or improvement of a markdown file (`title:` in its front matter,
 * or a `# ` heading) as a TODO entry and its 00-request.md; its slug. Always
 * `interactive`: an agent's finding is planned with the manager before it is built.
 */
export function file(root, from, env = {}) {
  if (!from) throw new Error('file: the path of the file is missing.');
  const text = fs.readFileSync(path.resolve(root, from), 'utf8').replace(/\r\n/g, '\n');
  const front = text.match(/^---\n([\s\S]*?)\n---\n/);
  const heading = text.match(/^# (.+)$/m);
  const named = front?.[1].match(/^title:\s*(.+)$/m)?.[1].trim().replace(/^(["'])(.*)\1$/, '$2').replace(/\\"/g, '"');
  const title = (named ?? heading?.[1] ?? '').replace(/\*\*/g, '').replace(/\s+/g, ' ').trim();
  const base = title.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').slice(0, 50).replace(/^-|-$/g, '');
  if (!base) throw new Error(`file: no title in ${from}.`);

  const { backlog } = entryOf(root, base);
  const taken = (slug) => exists(root, `${PLANNING}/${slug}`) || archived(root, slug) || backlog.lines.some((l) => l.includes(`\`${slug}/\``) || l.startsWith(`- \`${slug}\``));
  let slug = base;
  for (let n = 2; taken(slug); n++) slug = `${base}-${n}`;

  const addTask = fileURLToPath(new URL('../add-task.js', import.meta.url));
  execFileSync(process.execPath, [addTask, `--slug=${slug}`, `--title=${title}`, '--mode=interactive'], { cwd: root, stdio: ['ignore', 'pipe', 'pipe'] });
  // A relative link would not resolve from the task folder, and the gate's docs step refuses that.
  const body = (front ? text.slice(front[0].length) : text.replace(heading[0], '')).trim()
    .replace(/\[([^\]]*)\]\((?!https?:|#)([^)\s]+)\)/g, '$1 (`$2`)');
  const origin = env.TAKT_UNIT ? `*Filed while working on \`${env.TAKT_UNIT}\`.*\n\n` : '';
  fs.writeFileSync(path.join(root, PLANNING, slug, '00-request.md'), `# ${title} — request\n\n${origin}${body}\n`);
  return slug;
}

/** The faults that keep an entry off the line, one line each; none when it may be submitted. */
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
    changed = execFileSync('git', ['status', '--porcelain', '--', dir], { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
  } catch {
    // not a git checkout: nothing to compare with
  }
  if (changed) faults.push(`${slug}: ${dir}/ has changes not committed; the line only sees what is committed`);
  return faults;
}

// ---------------------------------------------------------------- the command

export function run(args, root, env = process.env) {
  const [command, ...rest] = args;
  switch (command) {
    case 'unit':
      return unit(root, rest[0]);
    case 'close':
      return close(root, rest[0], rest[1]);
    case 'file':
      return file(root, rest[0], env);
    case 'ready-check': {
      const faults = readyFaults(root, rest[0] ?? env.TAKT_UNIT);
      if (faults.length) throw new Error(faults.join('\n'));
      return undefined;
    }
    default:
      throw new Error('pnpm backlog unit <slug> | close <slug> <done|cancelled> | file <path> | ready-check [<slug>] | visual-checkpoint');
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const args = process.argv.slice(2);
  // A `when` of the definition: 0 runs the step, 1 skips it, so a failure is 2.
  const isWhen = args[0] === 'visual-checkpoint';
  try {
    if (isWhen) process.exit(visualCheckpoint(process.cwd(), process.env) ? 0 : 1);
    const answer = run(args, process.cwd());
    if (answer) console.log(typeof answer === 'string' ? answer : JSON.stringify(answer));
  } catch (error) {
    console.error(error.message);
    process.exit(isWhen ? 2 : 1);
  }
}
