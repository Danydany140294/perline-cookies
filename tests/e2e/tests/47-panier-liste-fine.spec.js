// Panier, version « La liste fine » : la fenêtre du panier ET la page « Mon panier » (Chrome à 1440 et 393 px, WebKit à 393
// et 360 px). Lignes séparées par un trait fin, photo ronde, nom en DM Serif, prix aligné à droite, résumé sans cadre ;
// toutes les informations restent ; + et − (zone tactile de 44 px) et « Retirer » fonctionnent ; rien ne déborde.
import { test } from '@playwright/test';
import { reinitialiser, COOKIE, BOX } from '../lib/etat.js';
import { expect, ajouterCookie, ajouterBox, ajouterBoxPerso } from '../lib/aide.js';
import { contexte, EXECUTABLE_WEBKIT } from '../lib/webkit.js';

test.beforeEach(() => reinitialiser());

function mesures(zone) {
  const z = document.querySelector(zone);
  const lignes = [...z.querySelectorAll('.mp-ligne[data-id]')].map((l) => {
    const c = getComputedStyle(l), img = l.querySelector('img'), nom = l.querySelector('.mp-ligne__infos > strong'), total = l.querySelector('.mp-total-ligne');
    const boutons = [...l.querySelectorAll('.quantite button')].map((b) => { const r = b.getBoundingClientRect(), a = getComputedStyle(b, '::after'); return Math.min(r.width, r.height) + 2 * Math.max(0, -parseFloat(a.top) || 0); });
    return { trait: c.borderBottomWidth, fond: c.backgroundColor, ombre: c.boxShadow, ronde: img ? getComputedStyle(img).borderRadius : '50%', police: getComputedStyle(nom).fontFamily,
      aDroite: Math.round(l.getBoundingClientRect().right - total.getBoundingClientRect().right), boutons };
  });
  const resume = getComputedStyle(z.querySelector('.mp-resume'));
  let mini = 99;
  for (const e of z.querySelectorAll('*')) {
    const c = getComputedStyle(e), r = e.getBoundingClientRect();
    if (!r.width || c.display === 'none' || c.visibility === 'hidden' || e.closest('[aria-hidden="true"], .sr-only, [hidden]')) continue;
    if ([...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) mini = Math.min(mini, parseFloat(c.fontSize));
  }
  const de = document.documentElement;
  return { lignes, resume: { ombre: resume.boxShadow, fond: resume.backgroundColor }, mini, deborde: de.scrollWidth > de.clientWidth };
}

async function verifier(page, zone) {
  const z = page.locator(zone);
  await expect(z.locator('.mp-ligne[data-id]')).toHaveCount(4);
  const m = await page.evaluate(mesures, zone);
  for (const l of m.lignes) {
    expect(l.trait).toBe('1px');
    expect(l.fond).toBe('rgba(0, 0, 0, 0)');
    expect(l.ombre).toBe('none');
    expect(l.ronde).toBe('50%');
    expect(l.police).toMatch(/DM Serif/);
    expect(Math.abs(l.aDroite)).toBeLessThanOrEqual(1);
    for (const b of l.boutons) expect(b).toBeGreaterThanOrEqual(44);
  }
  expect(m.resume.ombre).toBe('none');
  expect(m.mini).toBeGreaterThanOrEqual(12);
  expect(m.deborde).toBe(false);
  // Toutes les informations restent
  await expect(z.locator('.mp-ligne[data-id] output').first()).toHaveText('2');
  await expect(z.locator('[data-retirer]')).toHaveCount(4);
  await expect(z.locator('[data-mp="sous"]')).toHaveText(/^\d+,\d{2} €$/);
  await expect(z.locator('[data-mp="livr"]')).not.toBeEmpty();
  await expect(z.locator('[data-mp="total"]')).toHaveText(/€/);
  await expect(z.locator('.livraison-offerte__texte')).toContainText(/livraison offerte/i);
  await expect(z.locator('.livraison-offerte__piste')).toBeVisible();
  await expect(z.locator('[data-mp="estimation"]')).toContainText('Livraison estimée');
  await expect(z.getByRole('link', { name: 'Passer au paiement' })).toBeVisible();
}

for (const [moteur, largeur] of [['Chrome', 1440], ['Chrome', 393], ['WebKit', 393], ['WebKit', 360]]) {
  test(`Panier « liste fine » (${moteur}, ${largeur} px) : fenêtre et page « Mon panier »`, async ({ browser }) => {
    test.skip(moteur === 'WebKit' && !EXECUTABLE_WEBKIT, 'WebKit de Playwright absent');
    const ctx = await contexte(browser, moteur, largeur);
    const page = await ctx.newPage();
    await ajouterCookie(page.request, COOKIE.pistache, 2);
    await ajouterCookie(page.request, COOKIE.macadamia, 1);
    await ajouterBox(page.request, BOX.gourmande, 1);
    await ajouterBoxPerso(page.request, { [COOKIE.peche]: 2, [COOKIE.noisette]: 2, [COOKIE.fruitsRouges]: 2 }, 6);

    // Fenêtre du panier
    await page.goto('/produits');
    await page.evaluate(() => window.openModalPanier());
    await expect(page.locator('#panierComplet')).toHaveJSProperty('open', true);
    await verifier(page, '#panierComplet');
    await page.keyboard.press('Escape');
    await expect(page.locator('#panierComplet')).toHaveJSProperty('open', false);

    // Page « Mon panier » : + et « Retirer » fonctionnent
    await page.goto('/panier');
    await verifier(page, '.panier-page');
    await expect(page.locator('.panier-page .trust-badges')).toContainText('Paiement sécurisé');
    const pistache = page.locator('.panier-page .mp-ligne[data-id]').first();
    await pistache.locator('[data-m="1"]').click();
    await expect(pistache.locator('output')).toHaveText('3');
    await page.locator('.panier-page .mp-ligne[data-id]').nth(1).locator('[data-retirer]').click();
    await expect(page.locator('.panier-page .mp-ligne[data-id]')).toHaveCount(3);
    await ctx.close();
  });
}
