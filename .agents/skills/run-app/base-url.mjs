import fs from 'node:fs';
import path from 'node:path';
import { parse } from 'dotenv';

const ROOT = path.resolve(import.meta.dirname, '..', '..', '..');

/**
 * The app the browser drives: APP_BASE_URL, else APP_URL of this checkout's
 * .env. A second worktree has its own ports, so a fixed http://localhost would
 * show the app of the main checkout, on another branch.
 */
export function baseUrl(env = process.env, root = ROOT) {
  const file = path.join(root, '.env');
  const own = fs.existsSync(file) ? parse(fs.readFileSync(file)).APP_URL : undefined;
  return (env.APP_BASE_URL || own || 'http://localhost').replace(/\/$/, '');
}
