// Nouveauté, édition limitée, disponibilité par dates (produits saisonniers). Tout est vide au départ.
import { test } from '@playwright/test';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { executerSql, valeur } from '../lib/db.js';
import { expect, jeton } from '../lib/aide.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(() => { reinitialiser(); });

const XHR = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };
async function connecterAdmin(page) {
  await page.goto('/login');
  await page.fill('input[name="email"]', 'admin@perline.test');
  await page.fill('input[name="password"]', process.env.E2E_ADMIN_MDP);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}

test('au départ aucune date n\'est saisie : tous les cookies restent affichés et vendables', async ({ page }) => {
  for (const c of ['nouveaute_jusqu_au', 'disponible_du', 'disponible_jusqu_au']) {
    expect(valeur(`SELECT COUNT(*) FROM produit WHERE ${c} IS NOT NULL`), c).toBe('0');
  }
  expect(valeur('SELECT COUNT(*) FROM produit WHERE edition_limitee = 1')).toBe('0');
  await page.goto('/produits');
  await expect(page.locator(`#product-${COOKIE.pistache}`)).toHaveCount(1);
});

test('un produit hors de sa période est masqué et refusé au panier ; dans sa période il est vendable', async ({ page }) => {
  // terminé hier : masqué
  executerSql(`UPDATE produit SET disponible_jusqu_au = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE id = ${COOKIE.pistache}`);
  // commence demain : masqué
  executerSql(`UPDATE produit SET disponible_du = DATE_ADD(CURDATE(), INTERVAL 1 DAY) WHERE id = ${COOKIE.peche}`);
  // se termine aujourd'hui (jour inclus) : visible
  executerSql(`UPDATE produit SET disponible_jusqu_au = CURDATE() WHERE id = ${COOKIE.noisette}`);
  await page.goto('/produits');
  await expect(page.locator(`#product-${COOKIE.pistache}`)).toHaveCount(0);
  await expect(page.locator(`#product-${COOKIE.peche}`)).toHaveCount(0);
  await expect(page.locator(`#product-${COOKIE.noisette}`)).toHaveCount(1);

  const refuse = await page.request.post(`/panier/ajouter-produit/${COOKIE.pistache}`, { form: { quantite: '1' }, headers: { ...XHR, ...(await jeton(page.request)) } });
  expect(refuse.status()).toBe(409); // refus métier (hors période), pas un refus de jeton
  const accepte = await page.request.post(`/panier/ajouter-produit/${COOKIE.noisette}`, { form: { quantite: '1' }, headers: { ...XHR, ...(await jeton(page.request)) } });
  expect(accepte.ok()).toBe(true);
});

test('l\'administration enregistre nouveauté, édition limitée et dates ; une fin avant le début est refusée', async ({ page }) => {
  await connecterAdmin(page);
  await page.goto(`/admin/produit/${COOKIE.cookiesCream}/edit`);
  await page.getByLabel('Disponible du').fill('2026-12-10');
  await page.getByLabel('Disponible jusqu\'au').fill('2026-12-01');
  await page.locator('.action-saveAndReturn').first().click();
  await expect(page.locator('body')).toContainText('ne peut pas précéder');
  expect(valeur(`SELECT disponible_du FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('NULL');

  await page.getByLabel('Disponible jusqu\'au').fill('2026-12-31');
  await page.getByLabel('Nouveauté jusqu\'au').fill('2026-12-24');
  await page.getByLabel('Édition limitée').check();
  await page.locator('.action-saveAndReturn').first().click();
  await page.waitForLoadState('networkidle');
  expect(valeur(`SELECT disponible_du FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('2026-12-10');
  expect(valeur(`SELECT disponible_jusqu_au FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('2026-12-31');
  expect(valeur(`SELECT nouveaute_jusqu_au FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('2026-12-24');
  expect(valeur(`SELECT edition_limitee FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('1');
});
