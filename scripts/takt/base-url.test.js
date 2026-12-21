import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { baseUrl } from '../../.agents/skills/run-app/base-url.mjs';

const checkout = (env) => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'base-url-'));
  if (env !== undefined) fs.writeFileSync(path.join(root, '.env'), env);
  return root;
};

test("the browser drives this checkout's own app: APP_URL of its .env", () => {
  assert.equal(baseUrl({}, checkout('APP_NAME=x\nAPP_URL="http://localhost:90/"\n')), 'http://localhost:90');
});

test('APP_BASE_URL wins, and http://localhost is the last resort', () => {
  assert.equal(baseUrl({ APP_BASE_URL: 'http://localhost:8080/' }, checkout('APP_URL=http://localhost:90\n')), 'http://localhost:8080');
  assert.equal(baseUrl({}, checkout('APP_NAME=x\n')), 'http://localhost');
  assert.equal(baseUrl({}, checkout()), 'http://localhost');
});
