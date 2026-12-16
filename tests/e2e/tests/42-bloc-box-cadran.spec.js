// Ouverture du composeur sur la taille demandée par le lien /box?taille=N#composer.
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
