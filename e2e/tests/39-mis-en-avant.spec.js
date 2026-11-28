// Lot 14 : « Mettre à la une » (carrousel de la page des cookies). Faux par défaut ; l'ordre est facultatif, de 0 à 999.
import { test } from '@playwright/test';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { executerSql, valeur } from '../lib/db.js';
import { expect } from '../lib/aide.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(() => { reinitialiser(); executerSql('UPDATE produit SET mis_en_avant = 0, ordre_mise_en_avant = NULL'); });

async function connecterAdmin(page) {
  await page.goto('/login');
  await page.fill('input[name="email"]', 'admin@perline.test');
  await page.fill('input[name="password"]', process.env.E2E_ADMIN_MDP);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}

test('au départ aucun cookie n\'est mis à la une', async () => {
  expect(valeur('SELECT COUNT(*) FROM produit WHERE mis_en_avant = 1')).toBe('0');
  expect(valeur('SELECT COUNT(*) FROM produit WHERE ordre_mise_en_avant IS NOT NULL')).toBe('0');
});

test('l\'administration coche « Mettre à la une » avec un ordre ; un ordre hors 0-999 est refusé ; la décoche est enregistrée', async ({ page }) => {
  await connecterAdmin(page);
  await page.goto(`/admin/produit/${COOKIE.cookiesCream}/edit`);
  await page.getByLabel('Mettre à la une').check();
  await page.getByLabel('Ordre à la une').fill('1500');
  await page.locator('.action-saveAndReturn').first().click();
  await expect(page.locator('body')).toContainText('compris entre 0 et 999');
  expect(valeur(`SELECT mis_en_avant FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('0');

  await page.getByLabel('Ordre à la une').fill('3');
  await page.locator('.action-saveAndReturn').first().click();
  await page.waitForLoadState('networkidle');
  expect(valeur(`SELECT mis_en_avant FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('1');
  expect(valeur(`SELECT ordre_mise_en_avant FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('3');

  await page.goto(`/admin/produit/${COOKIE.cookiesCream}/edit`);
  await page.getByLabel('Mettre à la une').uncheck();
  await page.locator('.action-saveAndReturn').first().click();
  await page.waitForLoadState('networkidle');
  expect(valeur(`SELECT mis_en_avant FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('0');
});
