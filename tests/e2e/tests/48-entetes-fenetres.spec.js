// En-têtes de toutes les fenêtres et volets, version « Épuré » (Chrome à 1440 et 393 px, WebKit à 393 et 360 px) : fond crème
// uni (plus de bande dégradée), titre bordeaux souligné sur TOUTE sa largeur par le trait dégradé (il suit la longueur de chaque
// titre), en-tête nettement moins haut, croix de 44 px au moins, Échap ferme. Textes d'au moins 12 px (recherche, menu).
import { test } from '@playwright/test';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { expect, ajouterCookie } from '../lib/aide.js';
import { contexte, EXECUTABLE_WEBKIT } from '../lib/webkit.js';

test.beforeEach(() => reinitialiser());

// [nom, page, ouverture, fenêtre, en-tête, titre attendu, hauteur maximale mobile / ordinateur (avant : 86 / 70 px)]
const FENETRES = [
  ['composeur', '/box', (p) => p.locator('[data-ouvre-composeur]').click(), '#composeurDialog', '.composeur-dialog__haut', 'Composez votre box', [64, 54]],
  ['panier', '/produits', (p) => p.evaluate(() => window.openModalPanier()), '#panierComplet', '.mp-haut', /^Votre panier \(\d+ articles?\)$/, [64, 60]],
  ['filtres', '/produits', (p) => p.evaluate(() => document.querySelector('#panneauFiltres').showModal()), '#panneauFiltres', '.panneau-filtres__haut', 'Filtrer', [54, 54]],
];

// Hauteur de l'en-tête (poignée comprise), largeur du titre et du trait, fond, croix
function enTete([dlg, haut]) {
  const d = document.querySelector(dlg), h = d.querySelector(haut), t = h.querySelector('h2'), b = h.querySelector('.icone-bouton');
  const plage = document.createRange(); plage.selectNodeContents(t);
  const texte = plage.getBoundingClientRect(), trait = getComputedStyle(t, '::after'), c = getComputedStyle(h);
  return { hauteur: Math.round(h.getBoundingClientRect().bottom - Math.max(0, d.getBoundingClientRect().top)), titre: t.textContent.replace(/\s+/g, ' ').trim(),
    texte: texte.width, trait: parseFloat(trait.width), traitGauche: t.getBoundingClientRect().left, texteGauche: texte.left, degrade: trait.backgroundImage,
    fond: c.backgroundImage, couleurFond: c.backgroundColor, couleurTitre: getComputedStyle(t).color, croix: [b.offsetWidth, b.offsetHeight] };
}

for (const [moteur, largeur] of [['Chrome', 1440], ['Chrome', 393], ['WebKit', 393], ['WebKit', 360]]) {
  test(`En-têtes des fenêtres « Épuré » (${moteur}, ${largeur} px) : composeur, panier, filtres${largeur < 800 ? ', recherche, menu' : ''}`, async ({ browser }) => {
    test.setTimeout(120_000);
    test.skip(moteur === 'WebKit' && !EXECUTABLE_WEBKIT, 'WebKit de Playwright absent');
    const ctx = await contexte(browser, moteur, largeur);
    const page = await ctx.newPage();
    await ajouterCookie(page.request, COOKIE.pistache, 6);
    for (const [nom, url, ouvrir, dlg, haut, titre, [maxMobile, maxOrdi]] of FENETRES) {
      await page.goto(url);
      await ouvrir(page);
      await expect(page.locator(dlg)).toHaveJSProperty('open', true);
      await expect(page.locator(`${dlg} ${haut} h2`)).toHaveText(titre);
      await page.waitForTimeout(400);
      const e = await page.evaluate(enTete, [dlg, haut]);
      expect(e.fond, `${nom} : plus de bande dégradée`).toBe('none');
      expect(e.couleurFond, `${nom} : fond crème`).toBe('rgb(250, 247, 242)');
      expect(e.couleurTitre, `${nom} : titre bordeaux`).toBe('rgb(98, 37, 62)');
      expect(e.degrade, `${nom} : trait dégradé`).toMatch(/linear-gradient/);
      // Le trait souligne tout le titre, du premier au dernier caractère (« Votre panier (6 articles) » compris)
      expect(Math.abs(e.trait - e.texte), `${nom} : trait ${e.trait} px pour un titre de ${e.texte} px`).toBeLessThanOrEqual(1.5);
      expect(Math.abs(e.traitGauche - e.texteGauche)).toBeLessThanOrEqual(1);
      expect(e.hauteur, `${nom} : hauteur de l'en-tête`).toBeLessThanOrEqual(largeur < 800 ? maxMobile : maxOrdi);
      expect(Math.min(...e.croix), `${nom} : croix d'au moins 44 px`).toBeGreaterThanOrEqual(44);
      await page.keyboard.press('Escape');
      await expect(page.locator(dlg)).toHaveJSProperty('open', false);
    }
    if (largeur < 800) {
      // Recherche plein écran et menu : même croix ; « Nos cookies » et « Menu » à 12 px au moins ; Échap ferme
      await page.goto('/');
      await page.locator('[data-rech-ouvre]:visible').first().click();
      await expect(page.locator('#rechPlein')).toHaveJSProperty('open', true);
      const rech = await page.locator('#rechPlein').evaluate((d) => ({ croix: d.querySelector('.rech-plein__haut .icone-bouton').offsetHeight, h4: [...d.querySelectorAll('h4')].map((h) => parseFloat(getComputedStyle(h).fontSize)) }));
      expect(rech.croix).toBeGreaterThanOrEqual(44);
      expect(rech.h4.length).toBeGreaterThan(0);
      for (const t of rech.h4) expect(t).toBeGreaterThanOrEqual(12);
      await page.keyboard.press('Escape');
      await expect(page.locator('#rechPlein')).toHaveJSProperty('open', false);
      await page.locator('[data-menu-ouvre]:visible').click();
      const menu = page.locator('#menuMobile');
      await expect(menu.locator('.mm-etiquette')).toBeVisible();
      expect(await menu.locator('.mm-etiquette').evaluate((e) => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(12);
      expect(await menu.locator('.mobile-menu__haut .icone-bouton').evaluate((b) => Math.min(b.offsetWidth, b.offsetHeight))).toBeGreaterThanOrEqual(44);
      await page.keyboard.press('Escape');
      await expect(menu.locator('.mm-etiquette')).toBeHidden();
    }
    await ctx.close();
  });
}
