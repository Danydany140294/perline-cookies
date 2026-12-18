// Accueil : bloc « Envie d'un assortiment ? » (cadran « Couronne ») et ouverture du composeur sur la taille demandée.
// (/produits a son propre bandeau : 44-bandeau-entete-box.spec.js)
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

test('une autre taille valide est cochée ; taille absente ou invalide : la taille par défaut (12)', async ({ page }) => {
  await page.goto('/box?taille=24#composer');
  await expect(page.locator('#composeurDialog')).toHaveJSProperty('open', true);
  await expect(page.locator('#composeur input[name="taille"][value="24"]')).toBeChecked();
  await expect(page.locator('#boite .case-box')).toHaveCount(24);

  // Avec l'ancre #composer, le composeur s'ouvre toujours (il est le seul accès de la page), sur la taille par défaut
  for (const adresse of ['/box#composer', '/box?taille=7#composer']) {
    await page.goto(adresse);
    await expect(page.locator('#composeurDialog'), adresse).toHaveJSProperty('open', true);
    await expect(page.locator('#composeur input[name="taille"][value="12"]'), adresse).toBeChecked();
  }
  // Sans l'ancre : la page s'affiche, fenêtre fermée
  for (const adresse of ['/box?taille=abc', '/box?taille[]=6']) {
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
