// AUDIT FRONT : scores Lighthouse de départ (lance lh-run.mjs dans un processus Node séparé). Lecture seule.
import { test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { reinitialiser } from '../lib/etat.js';

test('audit front : Lighthouse', async () => {
  test.setTimeout(40 * 60_000);
  reinitialiser();
  execFileSync('node', [path.join(process.env.E2E_RACINE, 'e2e', 'audit-front', 'lh-run.mjs')], { stdio: 'inherit', env: process.env, cwd: path.join(process.env.E2E_RACINE, 'e2e') });
});
