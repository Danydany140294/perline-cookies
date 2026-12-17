// Fiche détaillée du produit (ingrédients, poids, conservation, conseils), saisie dans l'administration.
// Fixtures de démonstration : ingrédients et conservation remplis ; poids et conseils vides (aucune valeur inventée).
import { test } from '@playwright/test';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { executerSql, valeur } from '../lib/db.js';
import { expect } from '../lib/aide.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(() => { reinitialiser(); });

async function connecterAdmin(page) {
  await page.goto('/login');
  await page.fill('input[name="email"]', 'admin@perline.test');
  await page.fill('input[name="password"]', process.env.E2E_ADMIN_MDP);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}
const enregistrer = async (page) => { await page.locator('.action-saveAndReturn').first().click(); await page.waitForLoadState('networkidle'); };

test('la fiche détaillée se renseigne dans l\'administration', async ({ page }) => {
  // fixtures : ingrédients et conservation remplis pour chaque cookie ; poids et conseils vides
  for (const colonne of ['ingredients', 'conservation']) {
    expect(valeur(`SELECT COUNT(*) FROM produit WHERE ${colonne} IS NULL`), colonne).toBe('0');
  }
  for (const colonne of ['poids_grammes', 'conseils']) {
    expect(valeur(`SELECT COUNT(*) FROM produit WHERE ${colonne} IS NOT NULL`), colonne).toBe('0');
  }
  await connecterAdmin(page);
  await page.goto(`/admin/produit/${COOKIE.pistache}/edit`);
  await expect(page.getByLabel('Ingrédients')).toBeVisible();
  await expect(page.getByLabel('Poids (g)')).toBeVisible();
  await page.getByLabel('Ingrédients').fill('Farine, beurre, pistache');
  await page.getByLabel('Poids (g)').fill('85');
  await page.getByLabel('Conservation').fill('À consommer sous 5 jours');
  await page.getByLabel('Conseils de dégustation').fill('Légèrement tiédi');
  await enregistrer(page);
  expect(valeur(`SELECT ingredients FROM produit WHERE id = ${COOKIE.pistache}`)).toBe('Farine, beurre, pistache');
  expect(valeur(`SELECT poids_grammes FROM produit WHERE id = ${COOKIE.pistache}`)).toBe('85');
  expect(valeur(`SELECT conservation FROM produit WHERE id = ${COOKIE.pistache}`)).toBe('À consommer sous 5 jours');
  // les autres produits n'ont toujours pas de poids
  expect(valeur(`SELECT COUNT(*) FROM produit WHERE id <> ${COOKIE.pistache} AND poids_grammes IS NOT NULL`)).toBe('0');
});

test('un poids hors limites est refusé ; vider un champ le remet à « information à venir » (NULL)', async ({ page }) => {
  executerSql(`UPDATE produit SET conservation = 'Texte', poids_grammes = 60 WHERE id = ${COOKIE.peche}`);
  await connecterAdmin(page);
  await page.goto(`/admin/produit/${COOKIE.peche}/edit`);
  await page.getByLabel('Poids (g)').fill('9999');
  await enregistrer(page);
  await expect(page.locator('body')).toContainText('compris entre 1 et 5000');
  expect(valeur(`SELECT poids_grammes FROM produit WHERE id = ${COOKIE.peche}`)).toBe('60');
  await page.getByLabel('Poids (g)').fill('');
  await page.getByLabel('Conservation').fill('   ');
  await enregistrer(page);
  expect(valeur(`SELECT poids_grammes FROM produit WHERE id = ${COOKIE.peche}`)).toBe('NULL');
  expect(valeur(`SELECT conservation FROM produit WHERE id = ${COOKIE.peche}`)).toBe('NULL');
});

test('le poids n\'est pas affiché sur la fiche, sauf si le réglage « Afficher le poids » est activé', async ({ page }) => {
  executerSql(`UPDATE produit SET poids_grammes = 85 WHERE id = ${COOKIE.pistache}`);
  await page.goto(`/produits/${COOKIE.pistache}`);
  await expect(page.locator('.fiche__details')).toContainText('Ingrédients');
  await expect(page.locator('.fiche__details')).toContainText('Conservation');
  await expect(page.locator('.fiche__details')).not.toContainText('Poids');
  await expect(page.locator('.fiche__details')).not.toContainText('85 g');

  executerSql(`INSERT INTO parametre_boutique (cle, valeur, modifie_le) VALUES ('boutique.fiche.afficher_poids', 'true', NOW())`);
  await page.goto(`/produits/${COOKIE.pistache}`);
  await expect(page.locator('.fiche__details')).toContainText('85 g');
});

test('la mention de fabrication de la fiche vient des Paramètres : texte libre, vide = masquée', async ({ page }) => {
  await page.goto(`/produits/${COOKIE.pistache}`);
  await expect(page.locator('.fiche__reassure')).toContainText('Fabrication artisanale en France.');

  executerSql(`INSERT INTO parametre_boutique (cle, valeur, modifie_le) VALUES ('boutique.fiche.mention_fabrication', '"Cuits aux fourneaux, en petites fournées."', NOW())`);
  await page.goto(`/produits/${COOKIE.pistache}`);
  await expect(page.locator('.fiche__reassure')).toContainText('Cuits aux fourneaux, en petites fournées.');

  executerSql(`UPDATE parametre_boutique SET valeur = '""' WHERE cle = 'boutique.fiche.mention_fabrication'`);
  await page.goto(`/produits/${COOKIE.pistache}`);
  await expect(page.locator('.fiche')).not.toContainText('Cuits aux fourneaux, en petites fournées.');
  await expect(page.locator('.fiche')).not.toContainText('Fabrication artisanale');
});
