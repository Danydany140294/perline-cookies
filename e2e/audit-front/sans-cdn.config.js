// Captures avant / après du chapitre « portabilité » (suppression des CDN) : voir sans-cdn.spec.js.
//   1. avant le changement : CAPTURES=avant E2E_PORT=8011 npm run e2e -- -c audit-front/sans-cdn.config.js --update-snapshots
//   2. après le changement : E2E_PORT=8011 npm run e2e -- -c audit-front/sans-cdn.config.js
// Images : docs/front/captures/portabilite/{avant,apres}/ ; écarts éventuels : docs/front/captures/portabilite/ecarts/
import { defineConfig } from '@playwright/test';
import path from 'node:path';

const DOSSIER = path.join(process.env.E2E_RACINE ?? '..', 'docs', 'front', 'captures', 'portabilite');

export default defineConfig({
  testDir: '.',
  testMatch: /sans-cdn\.spec\.js/,
  globalSetup: '../lib/global-setup.js',
  timeout: 120_000,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  outputDir: path.join(DOSSIER, 'ecarts'),
  snapshotPathTemplate: path.join(DOSSIER, 'avant', '{arg}{ext}'),
  expect: { toHaveScreenshot: { maxDiffPixelRatio: 0.002, animations: 'disabled', caret: 'hide' } },
  use: { baseURL: process.env.E2E_BASE_URL, channel: 'chrome', headless: true, locale: 'fr-FR', storageState: '.auth/utilisateur.json' },
});
