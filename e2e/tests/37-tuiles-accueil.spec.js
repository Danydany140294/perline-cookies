// Lot 9 : tuiles de l'accueil modifiables. La table est vide au départ (valeurs par défaut) ; une seule personnalisation par rôle.
import { test } from '@playwright/test';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { reinitialiser } from '../lib/etat.js';
import { executerSql, valeur } from '../lib/db.js';
import { expect } from '../lib/aide.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(() => { reinitialiser(); executerSql('DELETE FROM tuile_accueil'); });

async function connecterAdmin(page) {
  await page.goto('/login');
  await page.fill('input[name="email"]', 'admin@perline.test');
  await page.fill('input[name="password"]', process.env.E2E_ADMIN_MDP);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}
async function nouvelle(page, role, champs = {}) {
  await page.goto('/admin/tuile-accueil/new');
  await page.evaluate(() => document.querySelectorAll('form').forEach((f) => { f.noValidate = true; }));
  await page.locator('select[name$="[role]"]').selectOption(role);
  for (const [nom, valeur] of Object.entries(champs)) { await page.locator(`[name$="[${nom}]"]`).first().fill(String(valeur)); }
  return page;
}
const enregistrer = async (page) => { await page.locator('.action-saveAndReturn').first().click(); await page.waitForLoadState('networkidle'); };

test('la table est vide au départ ; une tuile se personnalise sans photo ; un rôle ne se personnalise qu\'une fois', async ({ page }) => {
  expect(valeur('SELECT COUNT(*) FROM tuile_accueil')).toBe('0');
  await connecterAdmin(page);
  await nouvelle(page, 'boxes', { titre: 'Nos coffrets', pointX: '30', pointY: '70' });
  await enregistrer(page);
  expect(valeur("SELECT titre FROM tuile_accueil WHERE role = 'boxes'")).toBe('Nos coffrets');
  expect(valeur("SELECT point_x FROM tuile_accueil WHERE role = 'boxes'")).toBe('30');

  await nouvelle(page, 'boxes', { titre: 'Doublon' });
  await enregistrer(page);
  await expect(page.locator('body')).toContainText('déjà personnalisé');
  expect(valeur("SELECT COUNT(*) FROM tuile_accueil WHERE role = 'boxes'")).toBe('1');
});

test('un point central hors 0-100 est refusé', async ({ page }) => {
  await connecterAdmin(page);
  await nouvelle(page, 'artisan', { pointX: '150' });
  await enregistrer(page);
  await expect(page.locator('body')).toContainText('compris entre 0 et 100');
  expect(valeur('SELECT COUNT(*) FROM tuile_accueil')).toBe('0');
});

test('une vidéo de plus de 1 Mo est refusée', async ({ page }) => {
  const gros = path.join(os.tmpdir(), 'gros-' + Date.now() + '.mp4');
  fs.writeFileSync(gros, Buffer.alloc(1_300_000, 0));
  await connecterAdmin(page);
  await nouvelle(page, 'artisan');
  await page.locator('input[type="file"]').nth(1).setInputFiles(gros);
  await enregistrer(page);
  await expect(page.locator('body')).toContainText(/1 Mo|trop|non autorisé/);
  expect(valeur('SELECT COUNT(*) FROM tuile_accueil')).toBe('0');
  fs.rmSync(gros, { force: true });
});
