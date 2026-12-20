// iPhone (WebKit, le moteur de Safari) à 393 et 360 px : noms des cookies sur une ligne dans toutes les cartes et zones de
// sécurité (encoche, barre d'accueil).
import { test, IPHONE, SANS_WEBKIT } from '../lib/webkit.js';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { expect } from '../lib/aide.js';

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

}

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
