// The .env of a second app instance: its host ports shifted, its own cookies.
// No package imports: Takt's workspace prepare runs it before `pnpm install`.

import fs from 'fs';
import path from 'path';

// Ports that must differ per instance, and their docker-compose defaults.
export const PORTS = {
  APP_PORT: 80,
  VITE_PORT: 5173,
  E2E_PORT: 8080,
  FORWARD_DB_PORT: 3306,
};

/**
 * Rewrite a KEY=value line, or append it when the key is absent.
 * .env is line-oriented and hand-maintained; a regex keeps comments and order.
 */
export function setEnv(text, key, value) {
  const line = `${key}=${value}`;
  const re = new RegExp(`^${key}=.*$`, 'm');
  return re.test(text) ? text.replace(re, line) : `${text.replace(/\n*$/, '')}\n${line}\n`;
}

/**
 * Write `dest/.env` from the main checkout's, its ports shifted by `offset`,
 * and point `dest/.env.e2e` at the shifted e2e port. `cookie` names the
 * instance's session cookies.
 */
export function writeInstanceEnv(dest, envText, offset, cookie) {
  let env = envText;
  for (const [key, defaultPort] of Object.entries(PORTS)) {
    env = setEnv(env, key, defaultPort + offset);
  }
  env = setEnv(env, 'APP_URL', `http://localhost:${PORTS.APP_PORT + offset}`);
  env = setEnv(env, 'SESSION_COOKIE', `${cookie}_session`);
  fs.writeFileSync(path.join(dest, '.env'), env);

  // .env.e2e is committed, so it arrives with the checkout already.
  const e2e = path.join(dest, '.env.e2e');
  if (fs.existsSync(e2e)) {
    let text = fs.readFileSync(e2e, 'utf8');
    text = setEnv(text, 'APP_URL', `http://localhost:${PORTS.E2E_PORT + offset}`);
    text = setEnv(text, 'SESSION_COOKIE', `${cookie}_e2e_session`);
    fs.writeFileSync(e2e, text);
  }
}
