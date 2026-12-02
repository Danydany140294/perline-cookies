// Photos multiples des cookies, saisies dans l'administration. La table est vide au départ : la photo actuelle reste la seule photo.
import { test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { executerSql, valeur } from '../lib/db.js';
import { expect } from '../lib/aide.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(() => { reinitialiser(); executerSql('DELETE FROM produit_image'); });

const PHOTO = path.resolve(process.env.E2E_RACINE, 'public', 'asset', 'og-image.jpg'); // image du dépôt, utilisée seulement comme fichier d'essai
const DOSSIER = path.resolve(process.env.E2E_RACINE, 'public', 'uploads', 'produits');
// Nettoyage : SEULS les fichiers apparus pendant l'essai sont supprimés (le dossier contient de vraies photos suivies par Git).
let avant;
test.beforeEach(() => { avant = new Set(fs.readdirSync(DOSSIER)); });
test.afterEach(() => { for (const f of fs.readdirSync(DOSSIER)) { if (!avant.has(f)) { fs.rmSync(path.join(DOSSIER, f), { force: true }); } } });
async function connecterAdmin(page) {
  await page.goto('/login');
  await page.fill('input[name="email"]', 'admin@perline.test');
  await page.fill('input[name="password"]', process.env.E2E_ADMIN_MDP);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}
async function ajouter(page, { alt, ordre = '0', principale = false, produit = COOKIE.pistache, fichier = PHOTO }) {
  await page.goto('/admin/produit-image/new');
  await page.evaluate((id) => { const s = document.querySelector('select[name$="[produit]"]'); s.value = String(id); s.dispatchEvent(new Event('change', { bubbles: true })); }, produit);
  if (fichier) { await page.locator('input[type="file"]').first().setInputFiles(fichier); }
  await page.locator('input[name$="[texteAlternatif]"]').fill(alt);
  await page.locator('input[name$="[ordre]"]').fill(ordre);
  if (principale) { await page.getByLabel('Photo principale').check(); }
  await page.locator('.action-saveAndReturn').first().click();
  await page.waitForLoadState('networkidle');
}

test('au départ aucune photo supplémentaire : la photo actuelle de chaque cookie reste la seule', async ({ page }) => {
  expect(valeur('SELECT COUNT(*) FROM produit_image')).toBe('0');
  await page.goto('/produits');
  await expect(page.locator(`#product-${COOKIE.pistache} img`).first()).toBeVisible();
});

test('l\'administration ajoute des photos (nom aléatoire, variantes générées, texte alternatif obligatoire) et une seule est principale', async ({ page }) => {
  await connecterAdmin(page);
  await ajouter(page, { alt: 'Cookie Pistache Cannelle, vue de dessus', ordre: '2', principale: true });
  expect(valeur('SELECT COUNT(*) FROM produit_image')).toBe('1');
  const fichier = valeur('SELECT fichier FROM produit_image');
  expect(fichier).toMatch(/^[0-9a-f]{20,}\.jpg$/); // nom aléatoire, jamais le nom envoyé
  const base = fichier.replace(/\.jpg$/, '');
  expect(fs.existsSync(path.resolve(process.env.E2E_RACINE, 'public', 'uploads', 'produits', `${base}-320.webp`))).toBe(true); // variantes générées
  expect(valeur('SELECT texte_alternatif FROM produit_image')).toBe('Cookie Pistache Cannelle, vue de dessus');

  await ajouter(page, { alt: 'Cookie Pistache Cannelle, cœur fondant', ordre: '1', principale: true });
  expect(valeur('SELECT COUNT(*) FROM produit_image')).toBe('2');
  expect(valeur('SELECT COUNT(*) FROM produit_image WHERE principale = 1')).toBe('1');
  expect(valeur("SELECT texte_alternatif FROM produit_image WHERE principale = 1")).toBe('Cookie Pistache Cannelle, cœur fondant');

});

test('un texte alternatif vide est refusé', async ({ page }) => {
  await connecterAdmin(page);
  await page.goto('/admin/produit-image/new');
  await page.evaluate((id) => { const s = document.querySelector('select[name$="[produit]"]'); s.value = String(id); s.dispatchEvent(new Event('change', { bubbles: true })); document.querySelectorAll('form').forEach((f) => { f.noValidate = true; }); }, COOKIE.cookiesCream);
  await page.locator('input[type="file"]').first().setInputFiles(PHOTO);
  await page.locator('.action-saveAndReturn').first().click();
  await expect(page.locator('body')).toContainText('texte alternatif est obligatoire');
  expect(valeur('SELECT COUNT(*) FROM produit_image')).toBe('0');
});
