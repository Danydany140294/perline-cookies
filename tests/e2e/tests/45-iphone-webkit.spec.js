// iPhone (WebKit, le moteur de Safari) : zones de sécurité (encoche, barre d'accueil), dans Safari comme en application installée.
import { test, IPHONE, SANS_WEBKIT } from '../lib/webkit.js';
import { reinitialiser } from '../lib/etat.js';
import { expect } from '../lib/aide.js';

test.skip(...SANS_WEBKIT);
test.use(IPHONE);
test.beforeEach(() => reinitialiser());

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
