// Accueil : bloc « Envie d'un assortiment ? » (cadran des saveurs) et ouverture du composeur sur la taille demandée.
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
  await expect(bloc.locator('.cadran-bloc__tailles a')).toHaveCount(3);
  for (const [taille, prix] of [[6, '12,99'], [12, '19,99'], [24, '29,99']]) {
    const lien = bloc.locator(`.cadran-taille--${taille}`);
    await expect(lien).toHaveAttribute('href', `/box?taille=${taille}#composer`);
    await expect(lien).toContainText(prix);
    await expect(bloc.locator(`.cadran__info--${taille}`)).toContainText(prix);
  }
  await bloc.locator('.cadran-taille--12').click();
  await expect(page).toHaveURL(/\/box\?taille=12#composer$/);
  await expect(page.locator('#composeur input[name="taille"][value="12"]')).toBeChecked();
  await expect(page.locator('#composeurDialog')).toHaveJSProperty('open', true);
});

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
  await bouton.click();
  await expect(bloc).not.toHaveClass(/est-en-pause/);
  await ctx.close();

  const calme = await browser.newContext({ viewport: { width: 393, height: 800 }, reducedMotion: 'reduce' });
  const p2 = await calme.newPage();
  await p2.goto('/');
  await expect(p2.locator('#box')).not.toHaveClass(/est-anime/);
  await expect(p2.locator('#box [data-cadran-pause]')).toBeHidden();
  await expect(p2.locator('#box .cadran__info--12')).toBeVisible(); // version immobile : la box de 12 et son prix
  await calme.close();
});
