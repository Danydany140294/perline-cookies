// Composeur de box en mobile, version « La barre du bas » (Chrome et WebKit, le moteur de Safari, à 393 et 360 px) : l'aperçu
// devient une barre fixée en bas, centrée, qui suit la box (compte, prix, jauge, ajout) ; un toucher l'ouvre en volet ; Échap
// referme le volet puis la fenêtre ; la liste prend l'écran. Ordinateur : l'aperçu est inchangé.
import { test } from '@playwright/test';
import { reinitialiser } from '../lib/etat.js';
import { expect } from '../lib/aide.js';
import { contexte, EXECUTABLE_WEBKIT } from '../lib/webkit.js';

test.beforeEach(() => reinitialiser());

// Plus petit texte visible de la fenêtre, et débordement de la page
function controle() {
  const d = document.querySelector('#composeurDialog');
  let mini = 99;
  for (const e of d.querySelectorAll('*')) {
    const c = getComputedStyle(e), r = e.getBoundingClientRect();
    if (!r.width || c.display === 'none' || c.visibility === 'hidden' || e.closest('[aria-hidden="true"], .sr-only')) continue;
    if ([...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) mini = Math.min(mini, parseFloat(c.fontSize));
  }
  return { mini, deborde: document.documentElement.scrollWidth > document.documentElement.clientWidth || d.scrollWidth > d.clientWidth };
}
// Cookies de la liste visibles en entier, non cachés par la barre
function visibles() {
  return [...document.querySelectorAll('#composeur .saveur')].filter((s) => {
    const r = s.getBoundingClientRect(), x = r.left + r.width / 2;
    return [r.top + 4, r.bottom - 4].every((y) => y > 0 && y < innerHeight && s.contains(document.elementFromPoint(x, y)));
  }).length;
}

for (const [moteur, largeur] of [['Chrome', 393], ['Chrome', 360], ['WebKit', 393], ['WebKit', 360]]) {
  test(`Composeur en mobile (${moteur}, ${largeur} px) : barre du bas centrée, volet de l'aperçu, Échap, ajout`, async ({ browser }) => {
    test.skip(moteur === 'WebKit' && !EXECUTABLE_WEBKIT, 'WebKit de Playwright absent');
    const ctx = await contexte(browser, moteur, largeur);
    const page = await ctx.newPage();
    await page.goto('/box');
    await page.locator('[data-ouvre-composeur]').click();
    const dlg = page.locator('#composeurDialog');
    await expect(dlg).toHaveJSProperty('open', true);
    const barre = dlg.locator('.composeur__barre');
    await expect(barre).toBeVisible();
    // L'ancien bouton de l'aperçu est remplacé par celui de la barre (même action)
    await expect(dlg.locator('#ajouterBox')).toBeHidden();
    await expect(barre.locator('[data-barre-ajouter]')).toBeDisabled();

    for (const n of [1, 2, 3, 4, 5]) await dlg.locator(`.saveur:nth-child(${n}) [data-m="1"]`).click();
    await expect(barre.locator('[data-barre-compte]')).toHaveText('5 sur 12');
    await expect(barre.locator('[data-barre-prix]')).toHaveText('cookies · 19,99 €');
    await dlg.evaluate((d) => { d.scrollTop = 620; });
    await page.waitForTimeout(300);

    // Fixée en bas, sur toute la largeur, contenu et bouton centrés dans l'écran
    const g = await barre.evaluate((b) => {
      const ap = b.closest('.composeur__apercu').getBoundingClientRect(), r = b.getBoundingClientRect();
      const a = b.firstElementChild.getBoundingClientRect(), z = b.lastElementChild.getBoundingClientRect();
      const jauge = b.querySelector('.composeur__jauge'), i = jauge.querySelector('i');
      return { gauche: ap.left, droite: ap.right, bas: r.bottom, centre: (a.left + z.right) / 2, marges: [a.left, innerWidth - z.right], jauge: i.getBoundingClientRect().width / jauge.getBoundingClientRect().width };
    });
    expect(g.gauche).toBeCloseTo(0, 0);
    expect(g.droite).toBeCloseTo(largeur, 0);
    expect(Math.abs(g.bas - 852)).toBeLessThanOrEqual(1);
    expect(Math.abs(g.centre - largeur / 2), `barre centrée (marges ${g.marges})`).toBeLessThanOrEqual(1.5);
    expect(g.jauge).toBeCloseTo(5 / 12, 1);
    // La liste prend l'écran : au moins 6 cookies visibles en entier au milieu de la liste
    expect(await page.evaluate(visibles)).toBeGreaterThanOrEqual(6);
    const m = await page.evaluate(controle);
    expect(m.deborde).toBe(false);
    expect(m.mini).toBeGreaterThanOrEqual(12);
    // Zone tactile des deux boutons de la barre : au moins 44 px
    for (const b of await barre.locator('button').all()) expect((await b.boundingBox()).height).toBeGreaterThanOrEqual(44);

    // Un toucher sur la barre ouvre l'aperçu complet ; Échap referme le volet, puis la fenêtre
    const ouvrir = barre.locator('.composeur__barre-ouvrir');
    await ouvrir.click();
    await expect(ouvrir).toHaveAttribute('aria-expanded', 'true');
    await expect(dlg.locator('#composeurFeuille')).toBeVisible();
    await expect(dlg.locator('#composeurFeuille #boite .case-box.est-pleine')).toHaveCount(5);
    await expect(dlg.locator('#composeurFeuille #allergBox')).toBeVisible();
    await expect(dlg.locator('#composeurFeuille #prixBox')).toHaveText('19,99 €');
    await page.keyboard.press('Escape');
    await expect(ouvrir).toHaveAttribute('aria-expanded', 'false');
    await expect(dlg.locator('#composeurFeuille')).toBeHidden();
    await expect(dlg).toHaveJSProperty('open', true);
    await page.keyboard.press('Escape');
    await expect(dlg).toHaveJSProperty('open', false);

    // Box complète : le bouton de la barre ajoute la box au panier (et ferme la fenêtre)
    await page.locator('[data-ouvre-composeur]').click();
    await dlg.locator('label.choix', { has: page.locator('input[value="6"]') }).click();
    await expect(barre.locator('[data-barre-prix]')).toHaveText('cookies · 12,99 €');
    await dlg.locator('.saveur:nth-child(1) [data-m="1"]').click();
    await expect(barre.locator('[data-barre-compte]')).toHaveText('6 sur 6');
    await expect(barre.locator('[data-barre-ajouter]')).toBeEnabled();
    const envoi = page.waitForResponse((r) => r.url().includes('ajouter-box-personnalisable'));
    await barre.locator('[data-barre-ajouter]').click();
    expect((await envoi).status()).toBe(200);
    await expect(dlg).toHaveJSProperty('open', false);
    await ctx.close();
  });
}

test('Composeur sur ordinateur : aperçu inchangé, pas de barre du bas ; mouvement réduit : volet sans transition', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();
  await page.goto('/box');
  await page.locator('[data-ouvre-composeur]').click();
  const dlg = page.locator('#composeurDialog');
  await expect(dlg.locator('.composeur__barre')).toBeHidden();
  await expect(dlg.locator('#ajouterBox')).toBeVisible();
  await expect(dlg.locator('#titreApercu')).toBeVisible();
  const ap = await dlg.locator('.composeur__apercu').evaluate((a) => ({ position: getComputedStyle(a).position, droite: a.getBoundingClientRect().left > a.closest('.composeur__corps').getBoundingClientRect().left + 200 }));
  expect(ap).toEqual({ position: 'sticky', droite: true });
  await ctx.close();

  const calme = await browser.newContext({ viewport: { width: 393, height: 852 }, reducedMotion: 'reduce' });
  const p = await calme.newPage();
  await p.goto('/box');
  await p.locator('[data-ouvre-composeur]').click();
  expect(await p.locator('#composeurFeuille').evaluate((f) => getComputedStyle(f).transitionDuration.split(',').every((d) => parseFloat(d) === 0))).toBe(true);
  await calme.close();
});
