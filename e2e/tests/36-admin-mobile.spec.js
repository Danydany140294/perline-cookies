// Lot 12 : administration mobile, fonctions sans risque : recherche, étapes de statut du workflow, stock journalisé. Rien ne se supprime.
import { test } from '@playwright/test';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { executerSql, valeur } from '../lib/db.js';
import { expect, ajouterCookie, cliquerSurPayer } from '../lib/aide.js';
import { paiement, poster } from '../lib/stripe.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(() => { reinitialiser(); });

async function connecter(page, email = 'admin@perline.test', mdp = process.env.E2E_ADMIN_MDP) {
  await page.goto('/login');
  await page.fill('input[name="email"]', email);
  await page.fill('input[name="password"]', mdp);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}
async function commandePayee(browser) {
  const contexte = await browser.newContext({ storageState: '.auth/utilisateur.json', baseURL: process.env.E2E_BASE_URL });
  const page = await contexte.newPage();
  await ajouterCookie(page.request, COOKIE.pistache, 1);
  const c = await cliquerSurPayer(page, 'livraison');
  await poster(page.request, paiement(c));
  await contexte.close();
  return c;
}

test('accès réservé : un visiteur est renvoyé à la connexion, un client simple est refusé', async ({ page, browser }) => {
  await page.goto('/admin/mobile');
  await expect(page).toHaveURL(/\/login/);
  const contexte = await browser.newContext({ storageState: '.auth/utilisateur.json', baseURL: process.env.E2E_BASE_URL });
  const client = await contexte.newPage();
  const r = await client.goto('/admin/mobile');
  expect(r.status()).toBe(403);
  await contexte.close();
});

test('sur téléphone, la recherche et le filtre des statuts tiennent sur deux lignes, textes entiers', async ({ page }) => {
  await connecter(page);
  for (const largeur of [320, 393, 440]) {
    await page.setViewportSize({ width: largeur, height: 800 });
    await page.goto('/admin/mobile');
    const m = await page.evaluate(() => {
      const i = document.querySelector('#q'); const s = document.querySelector('select[name="statut"]'); const b = document.querySelector('form.rech button');
      const mesurer = (el, texte) => { const t = document.createElement('canvas').getContext('2d'); const c = getComputedStyle(el); t.font = `${c.fontWeight} ${c.fontSize} ${c.fontFamily}`; return t.measureText(texte).width; };
      const options = [...s.options].map((o) => mesurer(s, o.textContent));
      const [ri, rs, rb] = [i, s, b].map((e) => e.getBoundingClientRect());
      return { deborde: document.documentElement.scrollWidth - innerWidth, lignes: rs.top > ri.bottom, boutonEnHaut: Math.abs(rb.top - ri.top) < 4, saisie: i.clientWidth - 28, placeholder: mesurer(i, i.placeholder), filtre: s.clientWidth - 52, plusLong: Math.max(...options) };
    });
    expect(m.deborde).toBeLessThanOrEqual(0);
    expect(m.lignes).toBe(true);
    expect(m.boutonEnHaut).toBe(true);
    expect(m.saisie).toBeGreaterThanOrEqual(m.placeholder);
    expect(m.filtre).toBeGreaterThanOrEqual(m.plusLong);
  }
});

test('recherche d\'une commande et changement de statut autorisé, tracé dans l\'historique', async ({ page, browser }) => {
  const c = await commandePayee(browser);
  await connecter(page);
  await page.goto('/admin/mobile');
  await page.fill('input[name="q"]', valeur(`SELECT numero_commande FROM commande WHERE id = ${c.id}`));
  await page.getByRole('button', { name: 'Chercher' }).click();
  const carte = page.locator(`#commande-${c.id}`);
  await expect(carte).toBeVisible();
  const avant = valeur(`SELECT statut FROM commande WHERE id = ${c.id}`);
  const bouton = carte.locator('form button').first();
  await expect(bouton).toBeVisible();
  await bouton.click();
  await page.waitForLoadState('networkidle');
  const apres = valeur(`SELECT statut FROM commande WHERE id = ${c.id}`);
  expect(apres).not.toBe(avant);
  expect(['confirmee', 'en_preparation', 'expediee', 'livree', 'prete_a_retirer', 'retiree']).toContain(apres);
  expect(valeur(`SELECT COUNT(*) FROM commande_historique WHERE commande_id = ${c.id} AND source = 'admin'`)).not.toBe('0');
});

test('un statut à risque ou hors workflow est refusé, sans rien modifier', async ({ page, browser }) => {
  const c = await commandePayee(browser);
  await connecter(page);
  await page.goto('/admin/mobile');
  const jeton = await page.locator('input[name="_token"]').first().inputValue();
  const avant = valeur(`SELECT statut FROM commande WHERE id = ${c.id}`);
  for (const interdit of ['annulee', 'remboursee', 'retournee', 'a_verifier', 'en_attente']) {
    await page.request.post(`/admin/mobile/commande/${c.id}/statut`, { form: { _token: jeton, statut: interdit } });
  }
  expect(valeur(`SELECT statut FROM commande WHERE id = ${c.id}`)).toBe(avant);
  // jeton invalide : refusé aussi
  await page.request.post(`/admin/mobile/commande/${c.id}/statut`, { form: { _token: 'faux', statut: 'en_preparation' } });
  expect(valeur(`SELECT statut FROM commande WHERE id = ${c.id}`)).toBe(avant);
});

test('ajustement du stock en un geste : jamais négatif, journalisé', async ({ page }) => {
  executerSql(`UPDATE produit SET stock = 3 WHERE id = ${COOKIE.cookiesCream}`);
  await connecter(page);
  await page.goto('/admin/mobile');
  const journalAvant = Number(valeur("SELECT COUNT(*) FROM journal_admin"));
  await page.getByRole('button', { name: `Ajouter 5 à Cookie Cookies & Cream` }).click();
  await page.waitForLoadState('networkidle');
  expect(valeur(`SELECT stock FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('8');
  await page.getByRole('button', { name: `Retirer 5 à Cookie Cookies & Cream` }).click();
  await page.waitForLoadState('networkidle');
  await page.getByRole('button', { name: `Retirer 5 à Cookie Cookies & Cream` }).click();
  await page.waitForLoadState('networkidle');
  expect(valeur(`SELECT stock FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('0');
  expect(Number(valeur('SELECT COUNT(*) FROM journal_admin'))).toBeGreaterThan(journalAvant);
  // un pas non autorisé est refusé
  const jeton = await page.locator('input[name="_token"]').first().inputValue();
  await page.request.post(`/admin/mobile/produit/${COOKIE.cookiesCream}/stock`, { form: { _token: jeton, pas: '500' } });
  expect(valeur(`SELECT stock FROM produit WHERE id = ${COOKIE.cookiesCream}`)).toBe('0');
});
