// Accueil et /produits : bloc « Envie d'un assortiment ? » (cadran « Couronne ») et ouverture du composeur sur la taille demandée.
import { test } from '@playwright/test';
import { reinitialiser } from '../lib/etat.js';
import { expect } from '../lib/aide.js';

test.beforeEach(() => reinitialiser());

test('/box?taille=12#composer ouvre le composeur sur la box de 12', async ({ page }) => {
  await page.goto('/box?taille=12#composer');
  await expect(page.locator('#composeurDialog')).toHaveJSProperty('open', true);
  await expect(page.locator('#composeur input[name="taille"][value="12"]')).toBeChecked();
  await expect(page.locator('#boite')).toHaveAttribute('data-taille', '12');
  await expect(page.locator('#boite .case-box')).toHaveCount(12);
  await expect(page.locator('#compteBox')).toContainText('0 sur 12');
});

test('une autre taille valide est cochée ; taille absente ou invalide : comportement inchangé', async ({ page }) => {
  await page.goto('/box?taille=24#composer');
  await expect(page.locator('#composeurDialog')).toHaveJSProperty('open', true);
  await expect(page.locator('#composeur input[name="taille"][value="24"]')).toBeChecked();
  await expect(page.locator('#boite .case-box')).toHaveCount(24);

  for (const adresse of ['/box#composer', '/box?taille=7#composer', '/box?taille=abc', '/box?taille[]=6']) {
    await page.goto(adresse);
    await expect(page.locator('#composeurDialog'), adresse).toHaveJSProperty('open', false);
    await expect(page.locator('#composeur input[name="taille"][value="12"]'), adresse).toBeChecked();
  }
});

test('accueil : les trois tailles avec les prix de la configuration, le lien de 12 ouvre la box de 12', async ({ page }) => {
  await page.goto('/');
  const bloc = page.locator('#box');
  await expect(bloc.locator('.cadran__tailles a')).toHaveCount(3);
  for (const [taille, prix] of [[6, '12,99'], [12, '19,99'], [24, '29,99']]) {
    const lien = bloc.locator(`.cadran__taille[data-taille="${taille}"]`);
    await expect(lien).toHaveAttribute('href', `/box?taille=${taille}#composer`);
    await expect(lien).toContainText(prix);
    await expect(bloc.locator(`.cadran__info[data-taille="${taille}"]`)).toContainText(prix);
  }
  await bloc.locator('.cadran__taille[data-taille="12"]').click();
  await expect(page).toHaveURL(/\/box\?taille=12#composer$/);
  await expect(page.locator('#composeur input[name="taille"][value="12"]')).toBeChecked();
  await expect(page.locator('#composeurDialog')).toHaveJSProperty('open', true);
});

// Taille affichée au centre et taille surlignée dans la liste, lues à l'écran (opacités calculées), et taille en cours
function presentee() {
  const bloc = document.querySelector('#box');
  const max = (sel, pseudo) => { let t = null, o = -1; bloc.querySelectorAll(sel).forEach((e) => { const x = +getComputedStyle(e, pseudo).opacity; if (x > o) { o = x; t = e.dataset.taille; } }); return { t, o }; };
  return { etat: bloc.dataset.etat, centre: max('.cadran__info', null), liste: max('.cadran__taille', '::before') };
}

for (const largeur of [1280, 393]) {
  test(`accueil (${largeur} px) : le centre et la taille surlignée restent synchronisés (boucle 6 → 12 → 24, puis toucher une taille)`, async ({ browser }) => {
    test.setTimeout(60_000);
    const ctx = await browser.newContext({ viewport: { width: largeur, height: 900 }, hasTouch: largeur < 768 });
    const page = await ctx.newPage();
    await page.goto('/');
    const bloc = page.locator('#box');
    await bloc.scrollIntoViewIfNeeded();
    // la boucle passe par les trois tailles, dans l'ordre ; à chaque taille, centre et liste montrent la même, sans rien d'autre
    const vues = [];
    for (let n = 0; n < 4; n++) {
      const avant = await page.evaluate(() => document.querySelector('#box').dataset.etat);
      await page.waitForFunction((a) => document.querySelector('#box').dataset.etat !== a, avant, { timeout: 6000 });
      await page.waitForTimeout(1000); // fondu terminé
      const p = await page.evaluate(presentee);
      expect(p.centre).toEqual({ t: p.etat, o: 1 });
      expect(p.liste).toEqual({ t: p.etat, o: 1 });
      vues.push(p.etat);
    }
    expect(['6→12→24→6', '12→24→6→12', '24→6→12→24']).toContain(vues.join('→'));

    // toucher (ou cliquer) une taille : elle passe au centre aussitôt, et la boucle repart d'elle
    const actuelle = vues[vues.length - 1];
    const choisie = actuelle === '24' ? '12' : '24';
    await bloc.locator(`.cadran__taille[data-taille="${choisie}"]`).dispatchEvent('pointerdown', { pointerType: 'touch' });
    await page.waitForTimeout(1000);
    const p = await page.evaluate(presentee);
    expect(p).toEqual({ etat: choisie, centre: { t: choisie, o: 1 }, liste: { t: choisie, o: 1 } });
    const suivante = { 6: '12', 12: '24', 24: '6' }[choisie];
    await page.waitForFunction((s) => document.querySelector('#box').dataset.etat === s, suivante, { timeout: 6000 });
    await ctx.close();
  });
}

test('accueil : animation en pause hors écran et avec le bouton ; immobile en mouvement réduit', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  const page = await ctx.newPage();
  await page.goto('/');
  const bloc = page.locator('#box');
  const bouton = bloc.locator('[data-cadran-pause]');
  await expect(bloc).toHaveClass(/est-anime/);
  await expect(bloc).toHaveClass(/est-en-pause/); // hors écran au chargement
  await bloc.scrollIntoViewIfNeeded();
  await expect(bloc).not.toHaveClass(/est-en-pause/);
  await expect(bouton).toBeVisible();
  await bouton.click();
  await expect(bouton).toHaveAttribute('aria-pressed', 'true');
  await expect(bloc).toHaveClass(/est-en-pause/);
  // en pause, la taille présentée ne change plus
  const figee = await bloc.getAttribute('data-etat');
  await page.waitForTimeout(4500);
  await expect(bloc).toHaveAttribute('data-etat', figee);
  await bouton.click();
  await expect(bloc).not.toHaveClass(/est-en-pause/);
  await ctx.close();

  const calme = await browser.newContext({ viewport: { width: 393, height: 800 }, reducedMotion: 'reduce' });
  const p2 = await calme.newPage();
  await p2.goto('/');
  await expect(p2.locator('#box')).not.toHaveClass(/est-anime/);
  await expect(p2.locator('#box [data-cadran-pause]')).toBeHidden();
  // version immobile : la box de 12 et son prix, au centre et dans la liste
  const p = await p2.evaluate(presentee);
  expect(p).toEqual({ etat: '12', centre: { t: '12', o: 1 }, liste: { t: '12', o: 1 } });
  await calme.close();
});

// /produits : le MÊME cadran que l'accueil (même composant, même CSS, même script) à la place de l'ancien bandeau
test('/produits : le cadran remplace l\'ancien bandeau ; liens, synchronisation, pause hors écran', async ({ browser }) => {
  test.setTimeout(60_000);
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  const page = await ctx.newPage();
  await page.goto('/produits');
  const bloc = page.locator('#box');
  await expect(bloc).toHaveClass(/assort--cadran/);
  await expect(page.locator('.assort__tailles')).toHaveCount(0);
  await expect(bloc.locator('.cadran__orbite')).toHaveCount(2);
  await expect(bloc.locator('.cadran__anneau img').first()).toHaveAttribute('src', /uploads\/produits/);
  for (const [taille, prix] of [[6, '12,99'], [12, '19,99'], [24, '29,99']]) {
    const lien = bloc.locator(`.cadran__taille[data-taille="${taille}"]`);
    await expect(lien).toHaveAttribute('href', `/box?taille=${taille}#composer`);
    await expect(lien).toContainText(prix);
  }
  await expect(bloc).toHaveClass(/est-en-pause/); // hors écran au chargement
  await bloc.scrollIntoViewIfNeeded();
  await expect(bloc).not.toHaveClass(/est-en-pause/);
  const avant = await bloc.getAttribute('data-etat');
  await page.waitForFunction((a) => document.querySelector('#box').dataset.etat !== a, avant, { timeout: 6000 });
  await page.waitForTimeout(1000);
  const p = await page.evaluate(presentee);
  expect(p.centre).toEqual({ t: p.etat, o: 1 });
  expect(p.liste).toEqual({ t: p.etat, o: 1 });
  await bloc.locator('.cadran__taille[data-taille="6"]').click();
  await expect(page).toHaveURL(/\/box\?taille=6#composer$/);
  await expect(page.locator('#composeur input[name="taille"][value="6"]')).toBeChecked();
  await ctx.close();
});

for (const largeur of [1440, 1024, 768, 393, 360]) {
  test(`/produits (${largeur} px) : même largeur que le contenu, rien ne déborde, textes d'au moins 12 px`, async ({ browser }) => {
    const ctx = await browser.newContext({ viewport: { width: largeur, height: 900 } });
    const page = await ctx.newPage();
    await page.goto('/produits');
    const m = await page.evaluate(() => {
      const b = document.querySelector('#box'), rb = b.getBoundingClientRect();
      let mini = 99, deborde = 0;
      for (const e of b.querySelectorAll('*')) {
        const c = getComputedStyle(e), re = e.getBoundingClientRect();
        if (!re.width || c.display === 'none' || c.visibility === 'hidden') continue;
        if ([...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) mini = Math.min(mini, parseFloat(c.fontSize));
        if ((re.right > rb.right + 0.5 || re.left < rb.left - 0.5) && !e.closest('.cadran__disque')) deborde++;
      }
      const conteneur = b.parentElement.getBoundingClientRect();
      return { mini, deborde, page: document.documentElement.scrollWidth - innerWidth, largeur: Math.round(rb.width), conteneur: Math.round(conteneur.width) };
    });
    expect(m.deborde).toBe(0);
    expect(m.page).toBeLessThanOrEqual(0);
    expect(m.mini).toBeGreaterThanOrEqual(12);
    expect(m.largeur).toBe(m.conteneur);
    await ctx.close();
  });
}

test('/produits : immobile en mouvement réduit ; sans JavaScript, la box de 12 et des liens actifs', async ({ browser }) => {
  const calme = await browser.newContext({ viewport: { width: 393, height: 800 }, reducedMotion: 'reduce' });
  const p1 = await calme.newPage();
  await p1.goto('/produits');
  await expect(p1.locator('#box')).not.toHaveClass(/est-anime/);
  await expect(p1.locator('#box [data-cadran-pause]')).toBeHidden();
  expect(await p1.evaluate(presentee)).toEqual({ etat: '12', centre: { t: '12', o: 1 }, liste: { t: '12', o: 1 } });
  await calme.close();

  const sansJs = await browser.newContext({ viewport: { width: 1280, height: 800 }, javaScriptEnabled: false });
  const p2 = await sansJs.newPage();
  await p2.goto('/produits');
  const bloc = p2.locator('#box');
  await expect(bloc).not.toHaveClass(/est-anime/);
  await expect(bloc).toHaveAttribute('data-etat', '12');
  await expect(bloc.locator('.cadran__info[data-taille="12"]')).toBeVisible();
  await expect(bloc.locator('a[href="/box?taille=24#composer"]')).toBeVisible();
  await sansJs.close();
});
