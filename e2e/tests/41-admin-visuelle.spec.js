// Corrections du 30 novembre : administration plus visuelle (comportement inchangé).
// Miniatures dans les listes, grande photo dans les fiches, pastilles de disponibilité, menu coloré, page active marquée.
import { test } from '@playwright/test';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { expect, ajouterCookie } from '../lib/aide.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(() => reinitialiser());

async function connecterAdmin(page) {
  await page.goto('/login');
  await page.fill('input[name="email"]', 'admin@perline.test');
  await page.fill('input[name="password"]', process.env.E2E_ADMIN_MDP);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}

test('listes : une miniature par cookie et par box, disponibilité en pastille colorée avec son texte', async ({ page }) => {
  await connecterAdmin(page);
  for (const url of ['/admin/produit', '/admin/box']) {
    await page.goto(url);
    await expect(page.locator('td img.pa-photo').first()).toBeVisible();
    const pastille = page.locator('.pa-pastille').first();
    await expect(pastille).toBeVisible();
    await expect(pastille).not.toHaveText('');
    await expect(page.locator('.pa-pastille--vert, .pa-pastille--orange, .pa-pastille--rouge, .pa-pastille--gris').first()).toBeVisible();
  }
});

test('fiche d\'un cookie : grande photo ; menu : rubriques colorées, page active marquée', async ({ page }) => {
  await connecterAdmin(page);
  await page.goto('/admin/produit/2');
  await expect(page.locator('img.pa-photo--grande')).toBeVisible();
  const actif = page.locator('.menu-item.active > a.menu-g-catalogue');
  await expect(actif).toHaveText(/Cookies/);
  const barre = await actif.evaluate((a) => getComputedStyle(a).boxShadow);
  expect(barre).toContain('inset');
  await expect(page.locator('.menu-header .menu-g-ventes')).toBeVisible();
});

test('paniers et lignes de panier : miniatures des articles, total affiché', async ({ page, browser }) => {
  const client = await browser.newContext({ storageState: '.auth/utilisateur.json', baseURL: process.env.E2E_BASE_URL });
  await ajouterCookie((await client.newPage()).request, COOKIE.pistache, 2);
  await client.close();

  await connecterAdmin(page);
  await page.goto('/admin/panier');
  await expect(page.locator('td .pa-photos img.pa-photo').first()).toBeVisible();
  await expect(page.locator('td.pa-prix').first()).toContainText('€');
  await page.goto('/admin/ligne-panier');
  await expect(page.locator('td img.pa-photo').first()).toBeVisible();
  await page.goto('/admin/ligne-commande');
  await expect(page.locator('.content-header-title .title')).toBeVisible();
});
