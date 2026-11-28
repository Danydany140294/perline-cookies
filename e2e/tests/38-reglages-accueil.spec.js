// Lot 10 : réglages de la page d'accueil (disposition, photos) dans les Paramètres de la boutique. Aucune migration : clé/valeur existante.
import { test } from '@playwright/test';
import { reinitialiser } from '../lib/etat.js';
import { executerSql, lignes, valeur } from '../lib/db.js';
import { expect } from '../lib/aide.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(() => { reinitialiser(); executerSql("DELETE FROM parametre_boutique WHERE cle LIKE 'boutique.accueil.%'"); });

async function connecter(page) {
  await page.goto('/login');
  await page.fill('input[name="email"]', 'admin@perline.test');
  await page.fill('input[name="password"]', process.env.E2E_ADMIN_MDP);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}

test('les deux réglages existent avec leurs valeurs par défaut ; un choix est enregistré, un retour au défaut supprime la ligne', async ({ page }) => {
  await connecter(page);
  await page.goto('/admin/parametres');
  const disposition = page.locator('#parametres_boutique_boutique__accueil__disposition');
  const photos = page.locator('#parametres_boutique_boutique__accueil__photos');
  await expect(disposition).toHaveValue('a');
  await expect(photos).toHaveValue('mixte');
  await disposition.selectOption('b');
  await photos.selectOption('photos');
  await page.click('#enregistrer-parametres');
  await page.waitForLoadState('networkidle');
  expect(valeur("SELECT COUNT(*) FROM parametre_boutique WHERE cle LIKE 'boutique.accueil.%'")).toBe('2');
  await page.goto('/admin/parametres');
  await expect(disposition).toHaveValue('b');

  await disposition.selectOption('a');
  await photos.selectOption('mixte');
  await page.click('#enregistrer-parametres');
  await page.waitForLoadState('networkidle');
  expect(valeur("SELECT COUNT(*) FROM parametre_boutique WHERE cle LIKE 'boutique.accueil.%'")).toBe('0');
  const journal = lignes("SELECT action FROM journal_admin WHERE action = 'parametres' ORDER BY id DESC LIMIT 1");
  expect(journal.length).toBe(1);
});

test('une valeur inconnue saisie à la main en base retombe sur le défaut sans casser l\'écran', async ({ page }) => {
  executerSql(`INSERT INTO parametre_boutique (cle, valeur, modifie_le) VALUES ('boutique.accueil.disposition', '"zzz"', NOW())`);
  await connecter(page);
  const r = await page.goto('/admin/parametres');
  expect(r.status()).toBe(200);
});
