// /produits : bandeau « Envie d'un assortiment ? » (version « Ruban »). /box : en-tête « Éditorial », seul accès au composeur
// (le bloc du bas est supprimé ; photo de la box dans « Le hublot », cookies en orbite), espace avant le pied de page, et ouverture du composeur depuis tous les liens du site.
import { test } from '@playwright/test';
import { reinitialiser } from '../lib/etat.js';
import { expect, ajouterCookie } from '../lib/aide.js';
import { PAGES_SITE, espaceAvantPied } from '../lib/mesures.js';
import { contexte, EXECUTABLE_WEBKIT } from '../lib/webkit.js';

test.beforeEach(() => reinitialiser());

const LARGEURS = [1440, 1024, 768, 393, 360];
const PRIX = [[6, '12,99'], [12, '19,99'], [24, '29,99']];

// Plus petit texte, éléments qui sortent du bloc, débordement de la page
function controle(selecteur) {
  const b = document.querySelector(selecteur), rb = b.getBoundingClientRect();
  let mini = 99, deborde = [];
  for (const e of b.querySelectorAll('*')) {
    const c = getComputedStyle(e), re = e.getBoundingClientRect();
    if (!re.width || c.display === 'none' || c.visibility === 'hidden' || e.closest('[aria-hidden="true"]')) continue;
    if ([...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) mini = Math.min(mini, parseFloat(c.fontSize));
    if (re.right > rb.right + 0.5 || re.left < rb.left - 0.5) deborde.push(e.className || e.tagName);
  }
  return { mini, deborde, page: document.documentElement.scrollWidth - innerWidth, largeur: Math.round(rb.width), conteneur: Math.round(b.parentElement.getBoundingClientRect().width) };
}
const lecture = (sel) => (page) => page.locator(sel).evaluate((e) => getComputedStyle(e).animationPlayState);
const ouvert = (page) => expect(page.locator('#composeurDialog')).toHaveJSProperty('open', true);

test('/produits : le bandeau remplace le cadran ; vrais prix, vraies photos, liens vers le composeur ; pause hors écran et onglet caché', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/produits');
  const bloc = page.locator('#box');
  await expect(bloc).toHaveClass(/bandeau-box/);
  await expect(page.locator('.cadran, [data-cadran]')).toHaveCount(0);
  await expect(bloc.locator('h2')).toHaveText("Envie d'un assortiment ?");
  await expect(bloc.locator('.bandeau-box__tailles a')).toHaveCount(3);
  for (const [taille, prix] of PRIX) {
    const lien = bloc.locator(`.bandeau-box__tailles a[data-taille="${taille}"]`);
    await expect(lien).toHaveAttribute('href', `/box?taille=${taille}#composer`);
    await expect(lien).toContainText(`${taille} cookies`);
    await expect(lien).toContainText(`${prix} €`);
  }
  await expect(bloc.locator('.bandeau-box__btn')).toHaveAttribute('href', '/box?taille=12#composer');
  // Rangée de vraies photos, décorative (masquée aux lecteurs d'écran), qui défile
  const photos = bloc.locator('.bandeau-box__fond img');
  expect(await photos.count()).toBeGreaterThanOrEqual(24);
  await expect(bloc.locator('.bandeau-box__fond')).toHaveAttribute('aria-hidden', 'true');
  await expect(photos.first()).toHaveAttribute('src', /uploads\/produits\//);

  // Hors écran au chargement (bas de page) : en pause ; à l'écran : en mouvement ; onglet caché : en pause
  await expect(bloc).toHaveClass(/en-pause/);
  expect(await lecture('.bandeau-box__piste')(page)).toBe('paused');
  await bloc.scrollIntoViewIfNeeded();
  await expect(bloc).not.toHaveClass(/en-pause/);
  expect(await lecture('.bandeau-box__piste')(page)).toBe('running');
  expect(await photos.first().evaluate((i) => i.complete && i.naturalWidth > 0)).toBe(true);
  const x1 = await page.locator('.bandeau-box__piste').evaluate((e) => new DOMMatrix(getComputedStyle(e).transform).m41);
  await page.waitForTimeout(800);
  const x2 = await page.locator('.bandeau-box__piste').evaluate((e) => new DOMMatrix(getComputedStyle(e).transform).m41);
  expect(x2).toBeLessThan(x1);
  await page.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, get: () => true }); document.dispatchEvent(new Event('visibilitychange')); });
  expect(await lecture('.bandeau-box__piste')(page)).toBe('paused');
  await page.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, get: () => false }); document.dispatchEvent(new Event('visibilitychange')); });
  expect(await lecture('.bandeau-box__piste')(page)).toBe('running');

  await bloc.locator('.bandeau-box__tailles a[data-taille="24"]').click();
  await expect(page).toHaveURL(/\/box\?taille=24#composer$/);
  await ouvert(page);
  await expect(page.locator('#composeur input[name="taille"][value="24"]')).toBeChecked();
});

for (const largeur of LARGEURS) {
  test(`/produits (${largeur} px) : bandeau à la largeur du contenu, rien ne déborde, textes d'au moins 12 px${largeur >= 1024 ? ', sur une ligne' : ''}`, async ({ browser }) => {
    const ctx = await browser.newContext({ viewport: { width: largeur, height: 900 } });
    const page = await ctx.newPage();
    await page.goto('/produits');
    const m = await page.evaluate(controle, '#box');
    expect(m.deborde).toEqual([]);
    expect(m.page).toBeLessThanOrEqual(0);
    expect(m.mini).toBeGreaterThanOrEqual(12);
    expect(m.largeur).toBe(m.conteneur);
    const h = await page.locator('#box').evaluate((e) => e.getBoundingClientRect().height);
    if (largeur >= 1024) {
      // Une seule ligne : titre, tailles et bouton centrés sur la même hauteur ; bloc compact
      const centres = await page.evaluate(() => ['.bandeau-box__titre', '.bandeau-box__tailles', '.bandeau-box__btn'].map((s) => { const r = document.querySelector(s).getBoundingClientRect(); return r.top + r.height / 2; }));
      expect(Math.max(...centres) - Math.min(...centres)).toBeLessThan(6);
      expect(h).toBeLessThanOrEqual(140);
    } else {
      expect(h).toBeLessThanOrEqual(290);
    }
    await ctx.close();
  });
}

test('/produits : immobile en mouvement réduit ; sans JavaScript, les liens restent actifs', async ({ browser }) => {
  const calme = await browser.newContext({ viewport: { width: 393, height: 800 }, reducedMotion: 'reduce' });
  const p1 = await calme.newPage();
  await p1.goto('/produits');
  expect(await p1.locator('.bandeau-box__piste').evaluate((e) => getComputedStyle(e).animationName)).toBe('none');
  await calme.close();

  const sansJs = await browser.newContext({ viewport: { width: 1280, height: 800 }, javaScriptEnabled: false });
  const p2 = await sansJs.newPage();
  await p2.goto('/produits');
  for (const [taille] of PRIX) await expect(p2.locator(`#box .bandeau-box__tailles a[href="/box?taille=${taille}#composer"]`)).toBeVisible();
  await expect(p2.locator('#box .bandeau-box__btn')).toBeVisible();
  await sansJs.close();
});

test('/box : en-tête « Éditorial » (accroche, bouton, « dès 12,99 € » de la configuration, photo dans le hublot, six cookies en orbite) ; plus de bloc du bas', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/box');
  const entete = page.locator('header.page-entete');
  await expect(entete).toHaveAttribute('id', 'composer');
  await expect(entete).toHaveClass(/entete-box--editorial/);
  await expect(entete.locator('h1')).toHaveText('Nos box');
  await expect(entete.locator('.entete-box__accroche')).toHaveText("Six, douze ou vingt-quatre cookies, et chaque saveur, c'est vous qui la choisissez.");
  await expect(entete.locator('#box-prices')).toHaveAttribute('data-prix6', '12.99');
  await expect(entete.locator('#box-prices .prix-des')).toContainText('dès 12,99 €');
  await expect(entete.locator('.entete-box__taille')).toHaveText('la box de 6');
  const photo = entete.locator('.entete-box__arche img');
  await expect(photo).toHaveAttribute('src', /uploads\/boxs\//);
  expect(await photo.evaluate((i) => i.complete && i.naturalWidth > 0)).toBe(true);
  // « Le hublot » : un cercle doré, six vrais cookies en orbite (photos chargées), l'orbite tourne
  expect(await entete.locator('.entete-box__arche').evaluate((e) => { const c = getComputedStyle(e), r = e.getBoundingClientRect(); return c.borderRadius === '50%' && Math.abs(r.width - r.height) < 1; })).toBe(true);
  const orbite = entete.locator('.entete-box__orbite .pastille-cookie img');
  await expect(orbite).toHaveCount(6);
  for (const img of await orbite.all()) { await expect(img).toHaveAttribute('src', /uploads\/produits\//); }
  expect(await lecture('.entete-box__orbite')(page)).toBe('running');
  // Le bloc du bas a disparu : un seul bouton pour composer, dans l'en-tête
  await expect(page.locator('.composeur-section, #titreComposer')).toHaveCount(0);
  await expect(page.getByText('Ouvrir le composeur')).toHaveCount(0);
  await expect(page.locator('[data-ouvre-composeur]')).toHaveCount(1);
  // Animation de la photo : en mouvement à l'écran, en pause hors écran
  expect(await lecture('.entete-box__arche img')(page)).toBe('running');
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await expect(entete).toHaveClass(/en-pause/);
  expect(await lecture('.entete-box__arche img')(page)).toBe('paused');
  expect(await lecture('.entete-box__orbite')(page)).toBe('paused');
  await page.evaluate(() => window.scrollTo(0, 0));
  await expect(entete).not.toHaveClass(/en-pause/);
  // Le bouton ouvre le composeur
  await entete.locator('[data-ouvre-composeur]').click();
  await ouvert(page);
});

for (const largeur of LARGEURS) {
  test(`/box (${largeur} px) : rien ne déborde, textes d'au moins 12 px, espace avant le pied de page comme sur les pages de texte`, async ({ browser }) => {
    const ctx = await browser.newContext({ viewport: { width: largeur, height: 900 } });
    const page = await ctx.newPage();
    await page.goto('/box');
    const m = await page.evaluate(controle, 'header.page-entete');
    expect(m.deborde).toEqual([]);
    expect(m.page).toBeLessThanOrEqual(0);
    expect(m.mini).toBeGreaterThanOrEqual(12);
    // Les cookies en orbite restent dans l'écran (six sur ordinateur, cinq en mobile)
    const pastilles = await page.locator('.entete-box__orbite .pastille-cookie').evaluateAll((els) => els.filter((e) => getComputedStyle(e).display !== 'none').map((e) => { const r = e.getBoundingClientRect(); return [r.left, r.right]; }));
    expect(pastilles).toHaveLength(largeur > 760 ? 6 : 5);
    for (const [g, d] of pastilles) { expect(g).toBeGreaterThanOrEqual(0); expect(d).toBeLessThanOrEqual(largeur); }
    const hauteur = await page.locator('header.page-entete').evaluate((e) => e.getBoundingClientRect().height);
    expect(hauteur).toBeLessThanOrEqual(largeur >= 768 ? 440 : 580);

    // Dernière rangée de box et pied de page : au moins 15 px, et le même espace que les pages de texte (mentions légales)
    const espaceBox = await page.evaluate(() => Math.round(document.querySelector('footer').getBoundingClientRect().top - [...document.querySelectorAll('.box-carte')].pop().getBoundingClientRect().bottom));
    await page.goto('/mentions-legales');
    const espaceTexte = await page.evaluate(() => Math.round(document.querySelector('footer').getBoundingClientRect().top - document.querySelector('main .conteneur').lastElementChild.getBoundingClientRect().bottom));
    expect(espaceBox).toBeGreaterThanOrEqual(15);
    expect(Math.abs(espaceBox - espaceTexte)).toBeLessThanOrEqual(2);
    await ctx.close();
  });
}

// iPhone (WebKit, le moteur de Safari) : le hublot et ses cinq cookies restent dans l'écran, texte, bouton et prix inchangés
for (const largeur of [393, 360]) {
  test(`/box (WebKit, ${largeur} px) : « Le hublot » en mobile, rien ne déborde`, async ({ browser }) => {
    test.skip(!EXECUTABLE_WEBKIT, 'WebKit de Playwright absent');
    const ctx = await contexte(browser, 'WebKit', largeur);
    const page = await ctx.newPage();
    await page.goto('/box');
    const m = await page.evaluate(controle, 'header.page-entete');
    expect(m.deborde).toEqual([]);
    expect(m.page).toBeLessThanOrEqual(0);
    expect(m.mini).toBeGreaterThanOrEqual(12);
    const pastilles = await page.locator('.entete-box__orbite .pastille-cookie').evaluateAll((els) => els.filter((e) => getComputedStyle(e).display !== 'none').map((e) => { const r = e.getBoundingClientRect(); return [r.left, r.right]; }));
    expect(pastilles).toHaveLength(5);
    for (const [g, d] of pastilles) { expect(g).toBeGreaterThanOrEqual(0); expect(d).toBeLessThanOrEqual(largeur); }
    // Ordre mobile : titre, hublot, accroche, bouton et prix
    const y = await page.evaluate(() => ['h1', '.entete-box__photo', '.entete-box__accroche', '[data-ouvre-composeur]'].map((q) => document.querySelector(q).getBoundingClientRect().top));
    expect([...y].sort((p, q) => p - q)).toEqual(y);
    await expect(page.locator('[data-ouvre-composeur]')).toHaveText('Composez votre box');
    await expect(page.locator('#box-prices .prix-des')).toContainText('dès 12,99 €');
    await ctx.close();
  });
}

// Toutes les pages : le dernier bloc n'est jamais collé au pied de page (48 px, 3rem) ; /produits (bandeau « Envie d'un
// assortiment ? ») et /box ont exactement l'espace des pages de texte (mentions légales)
for (const largeur of [1440, 393]) {
  test(`Espace avant le pied de page sur toutes les pages (${largeur} px)`, async ({ browser }) => {
    test.setTimeout(180_000);
    const ctx = await browser.newContext({ viewport: { width: largeur, height: 900 } });
    const page = await ctx.newPage();
    await ajouterCookie(page.request, 1, 1);
    const espaces = {};
    for (const url of PAGES_SITE) {
      await page.goto(url);
      const e = await page.evaluate(espaceAvantPied);
      espaces[url] = e.espace;
      expect(e.espace, `${url} : espace avant le pied de page (${e.quoi})`).toBeGreaterThanOrEqual(46);
    }
    expect(Math.abs(espaces['/produits'] - espaces['/mentions-legales'])).toBeLessThanOrEqual(2);
    expect(Math.abs(espaces['/box'] - espaces['/mentions-legales'])).toBeLessThanOrEqual(2);
    expect(espaces['/mentions-legales']).toBe(48);
    await ctx.close();
  });
}

test('/box : immobile en mouvement réduit ; sans JavaScript, l\'en-tête et le prix restent lisibles', async ({ browser }) => {
  const calme = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' });
  const p1 = await calme.newPage();
  await p1.goto('/box');
  expect(await p1.locator('.entete-box__arche img').evaluate((e) => getComputedStyle(e).animationName)).toBe('none');
  expect(await p1.locator('.entete-box__orbite').evaluate((e) => getComputedStyle(e).animationName)).toBe('none');
  await calme.close();

  const sansJs = await browser.newContext({ viewport: { width: 393, height: 800 }, javaScriptEnabled: false });
  const p2 = await sansJs.newPage();
  await p2.goto('/box');
  await expect(p2.locator('.entete-box__accroche')).toBeVisible();
  await expect(p2.locator('#box-prices .prix-des')).toContainText('dès 12,99 €');
  await expect(p2.locator('.entete-box__arche img')).toBeVisible();
  await sansJs.close();
});

test('composeur : il s\'ouvre sur la bonne taille depuis tous les liens du site', async ({ page }) => {
  for (const t of [6, 12, 24]) {
    await page.goto(`/box?taille=${t}#composer`);
    await ouvert(page);
    await expect(page.locator(`#composeur input[name="taille"][value="${t}"]`)).toBeChecked();
  }
  await page.goto('/box#composer');
  await ouvert(page);
  await expect(page.locator('#composeur input[name="taille"][value="12"]')).toBeChecked();

  // Accueil (cadran), /produits (bandeau : taille et bouton), fiche d'une box toute prête
  await page.goto('/');
  await page.locator('.cadran__taille[data-taille="6"]').click();
  await expect(page).toHaveURL(/\/box\?taille=6#composer$/);
  await ouvert(page);
  await expect(page.locator('#composeur input[name="taille"][value="6"]')).toBeChecked();

  await page.goto('/produits');
  await page.locator('#box .bandeau-box__tailles a[data-taille="12"]').click();
  await expect(page).toHaveURL(/\/box\?taille=12#composer$/);
  await ouvert(page);
  await page.goto('/produits');
  await page.locator('#box .bandeau-box__btn').click();
  await expect(page).toHaveURL(/\/box\?taille=12#composer$/);
  await ouvert(page);
  await expect(page.locator('#composeur input[name="taille"][value="12"]')).toBeChecked();

  await page.goto('/box');
  await page.goto(await page.locator('.box-carte__lien').first().getAttribute('href'));
  await page.locator('.box-fiche__perso a').click();
  await expect(page).toHaveURL(/\/box#composer$/);
  await ouvert(page);
});
