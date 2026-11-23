// Configuration de l'audit front (captures et relevés) : voir captures.spec.js. N'est pas utilisée par la suite E2E normale.
import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: '.',
  testMatch: /.*\.spec\.js/,
  globalSetup: undefined,
  timeout: 60 * 60_000,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  use: { actionTimeout: 15_000, navigationTimeout: 30_000, baseURL: process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8001', channel: 'chrome', headless: true, locale: 'fr-FR' },
});
