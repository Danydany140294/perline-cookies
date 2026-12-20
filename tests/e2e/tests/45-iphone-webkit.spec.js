// iPhone (WebKit, le moteur de Safari) à 393 et 360 px : noms des cookies sur une ligne dans toutes les cartes, aucune page
// plus large que l'écran (avec et sans JavaScript, débordement masqué compris), affichage mobile posé avant la première
// mise en page, zones de sécurité (encoche, barre d'accueil) et espace avant le pied de page.
import { test, IPHONE, SANS_WEBKIT } from '../lib/webkit.js';
import { reinitialiser, COOKIE, BOX } from '../lib/etat.js';
import { expect, ajouterCookie, ajouterBox } from '../lib/aide.js';
import { PAGES_SITE, espaceAvantPied, debordement } from '../lib/mesures.js';

test.skip(...SANS_WEBKIT);
test.use(IPHONE);
test.beforeEach(() => reinitialiser());

const LARGEURS = [393, 360];

// Chaque carte visible : nom sur une ligne, jamais coupé, au moins 12 px ; « Cookie » en début de nom masqué visuellement
// mais présent dans le HTML (lu par les lecteurs d'écran)
async function nomsSurUneLigne(page, selecteur) {
  const cartes = await page.locator(selecteur).evaluateAll((titres) => titres.filter((h) => h.getBoundingClientRect().width > 0).map((h) => {
    const c = getComputedStyle(h), prefixe = h.querySelector('.carte__prefixe');
    return { nom: h.textContent.trim(), hauteur: h.getBoundingClientRect().height, ligne: parseFloat(c.lineHeight), taille: parseFloat(c.fontSize),
      coupe: h.scrollWidth > h.clientWidth + 1, prefixe: prefixe ? prefixe.getBoundingClientRect().width : null };
  }));
  expect(cartes.length, `cartes visibles (${selecteur})`).toBeGreaterThan(0);
  for (const c of cartes) {
    expect(c.hauteur, `${c.nom} : une seule ligne`).toBeLessThan(c.ligne * 1.5);
    expect(c.coupe, `${c.nom} : jamais coupé`).toBe(false);
    expect(c.taille, `${c.nom} : au moins 12 px`).toBeGreaterThanOrEqual(12);
    if (c.nom.startsWith('Cookie ')) expect(c.prefixe, `${c.nom} : « Cookie » masqué visuellement`).toBeLessThanOrEqual(1);
  }
  return cartes.length;
}

for (const largeur of LARGEURS) {
  test(`Noms des cookies sur une ligne, « Cookie » masqué (${largeur} px) : liste, À la une, accueil, suggestions, après un tri`, async ({ page }) => {
    await page.setViewportSize({ width: largeur, height: 852 });
    await page.goto('/produits');
    await expect(page.locator('html')).toHaveClass(/mode-mobile/);
    // La liste est refaite par le script de la page (filtres, tri) : elle garde le réglage
    await expect(page.locator('#grille .carte h3 .carte__prefixe').first()).toBeAttached();
    await nomsSurUneLigne(page, '#grille .carte h3');
    if (await page.locator('.vitrine__carte').count()) await nomsSurUneLigne(page, '.vitrine__carte h3');
    await page.locator('#tri').evaluate((s) => { s.value = 'prix_desc'; s.dispatchEvent(new Event('change', { bubbles: true })); });
    await nomsSurUneLigne(page, '#grille .carte h3');

    await page.goto('/');
    await nomsSurUneLigne(page, '.carte h3');
    await page.goto(`/produits/${COOKIE.pistache}/x`);
    await nomsSurUneLigne(page, '.carte h3');
  });

  test(`Aucune page plus large que l'écran (${largeur} px), avec et sans JavaScript, débordement masqué compris`, async ({ page, browser }) => {
    test.setTimeout(240_000);
    await page.setViewportSize({ width: largeur, height: 852 });
    await ajouterCookie(page.request, COOKIE.macadamia, 2);
    await ajouterBox(page.request, BOX.gourmande, 1);
    for (const url of PAGES_SITE) {
      await page.goto(url);
      const d = await page.evaluate(debordement);
      expect(d.document, `${url} : scrollWidth ≤ clientWidth`).toBeLessThanOrEqual(d.largeur);
      expect(d.sansRognage, `${url} : rien ne dépasse, même rogné (${d.coupables.join(', ')})`).toBeLessThanOrEqual(d.largeur);
      // Espace avant le pied de page : au moins 48 px (3rem) sous le dernier bloc
      const e = await page.evaluate(espaceAvantPied);
      expect(e.espace, `${url} : espace avant le pied de page (${e.quoi})`).toBeGreaterThanOrEqual(46);
    }

    // Sans JavaScript : c'est la première mise en page, celle qui règle le zoom de Safari
    const sansJs = await browser.newContext({ ...IPHONE, javaScriptEnabled: false, viewport: { width: largeur, height: 852 }, baseURL: test.info().project.use.baseURL, storageState: test.info().project.use.storageState });
    const p = await sansJs.newPage();
    for (const url of PAGES_SITE) {
      await p.goto(url);
      const d = await p.evaluate(debordement);
      expect(d.sansRognage, `${url} sans JavaScript : rien ne dépasse (${d.coupables.join(', ')})`).toBeLessThanOrEqual(d.largeur);
    }
    await sansJs.close();
  });
}

test("Affichage mobile posé avant les scripts de la page : la première mise en page tient dans l'écran", async ({ page }) => {
  await page.setViewportSize({ width: 393, height: 852 });
  // Les scripts du site ne se chargent pas : la classe vient du court script en tête de page, avant toute mise en page
  await page.route(/\/js\/site\/.*\.js/, (r) => r.abort());
  for (const url of ['/panier', '/', '/produits']) {
    await page.goto(url);
    await expect(page.locator('html')).toHaveClass(/mode-mobile/);
    expect((await page.evaluate(debordement)).sansRognage, url).toBeLessThanOrEqual(393);
  }
});

test("Zones de sécurité de l'iPhone (encoche, barre d'accueil), dans Safari comme en application installée", async ({ page }) => {
  await page.setViewportSize({ width: 393, height: 852 });
  await page.goto('/');
  expect(await page.locator('meta[name="viewport"]').getAttribute('content')).toContain('viewport-fit=cover');
  // Règles qui écartent du bord ce qui est fixé à l'écran (lues dans les feuilles de style du site)
  const regles = await page.evaluate(() => {
    const trouve = {};
    for (const f of document.styleSheets) { let liste; try { liste = f.cssRules; } catch { continue; }
      for (const r of liste) if (r.cssText && r.cssText.includes('safe-area-inset')) trouve[r.selectorText] = (trouve[r.selectorText] || '') + r.cssText; }
    return trouve;
  });
  const avec = (morceau, zone) => Object.entries(regles).some(([s, t]) => s && s.includes(morceau) && t.includes(zone));
  expect(avec('.barre-bas', 'safe-area-inset-bottom'), 'barre du bas au-dessus de la barre d\'accueil').toBe(true);
  expect(avec('.barre-bas', 'safe-area-inset-left'), 'barre du bas hors de l\'encoche à l\'horizontale').toBe(true);
  expect(avec('.mobile-haut', 'safe-area-inset-top'), 'en-tête mobile sous l\'encoche').toBe(true);
  expect(avec('.entete', 'safe-area-inset-top'), 'en-tête ordinateur sous l\'encoche').toBe(true);
  expect(avec('.achat-barre', 'safe-area-inset-bottom'), 'barre d\'achat au-dessus de la barre d\'accueil').toBe(true);
  expect(avec('.modale-pleine', 'safe-area-inset-bottom'), 'fenêtres plein écran').toBe(true);
  expect(avec('body', 'safe-area-inset-left'), 'contenu hors de l\'encoche à l\'horizontale').toBe(true);
  // La barre du bas est bien collée en bas, sur toute la largeur
  const barre = await page.locator('.barre-bas').boundingBox();
  expect(Math.round(barre.y + barre.height)).toBe(852);
  expect(Math.round(barre.width)).toBe(393);
});
