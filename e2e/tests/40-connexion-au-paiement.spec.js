// Correction 5 (30 novembre) : le client qui a déjà un compte se connecte directement sur la page de paiement.
// Mêmes protections que la page de connexion (jeton, limite de tentatives, e-mail confirmé) ; panier conservé.
import { test } from '@playwright/test';
import { reinitialiser, creerAutreClient, COOKIE } from '../lib/etat.js';
import { executerSql } from '../lib/db.js';
import { expect, ajouterCookie } from '../lib/aide.js';

const MDP = process.env.E2E_USER_MDP;
test.use({ storageState: { cookies: [], origins: [] } }); // visiteur non connecté
test.beforeEach(() => { reinitialiser(); creerAutreClient(); });

async function ouvrirPaiement(page) {
  await ajouterCookie(page.request, COOKIE.pistache, 2); // panier du visiteur (session)
  await page.goto('/paiement');
  await expect(page.locator('#onglet-connexion')).toHaveAttribute('aria-selected', 'true'); // onglet par défaut
}

test('connexion réussie sans quitter la page : étape 1 fermée, étape 2 ouverte, panier conservé', async ({ page }) => {
  await ouvrirPaiement(page);
  await page.fill('#c-email', 'autre@perline.test');
  await page.fill('#c-mdp', MDP);
  await page.click('#btnConnexion');

  await expect(page).toHaveURL(/\/paiement$/);
  await expect(page.locator('#connecte-en-tant-que')).toContainText('Connecté en tant que Client Autre');
  await expect(page.locator('.pay-etape[data-etape="2"] .pay-etape__corps')).toBeVisible();
  await expect(page.locator('.pay-etape[data-etape="1"] .pay-etape__corps')).toBeHidden();
  await expect(page.locator('#recap-allergenes')).toContainText('2 × Cookie Pistache Cannelle'); // panier repris
  await expect(page.locator('input[name="mode"]').first()).toBeVisible();
});

test('mauvais mot de passe : message sur la page, toujours visiteur, panier intact', async ({ page }) => {
  await ouvrirPaiement(page);
  await page.fill('#c-email', 'autre@perline.test');
  await page.fill('#c-mdp', 'MauvaisMotDePasse1');
  await page.click('#btnConnexion');

  await expect(page.locator('#erreurConnexion')).toBeVisible();
  await expect(page.locator('#erreurConnexion')).toHaveAttribute('role', 'alert');
  await expect(page).toHaveURL(/\/paiement$/);
  await expect(page.locator('#formConnexion')).toBeVisible();
  await expect(page.locator('#recapVisiteur')).toContainText('Cookie Pistache Cannelle');
});

test('compte non confirmé : connexion refusée, lien pour renvoyer la confirmation', async ({ page }) => {
  executerSql("UPDATE user SET email_verifie = 0 WHERE email = 'autre@perline.test'");
  await ouvrirPaiement(page);
  await page.fill('#c-email', 'autre@perline.test');
  await page.fill('#c-mdp', MDP);
  await page.click('#btnConnexion');

  await expect(page.locator('#erreurConnexion')).toContainText('pas encore confirmée');
  await expect(page.locator('#erreurConnexion a[href="/verification-email/renvoyer"]')).toBeVisible();
  await expect(page.locator('#formConnexion')).toBeVisible(); // toujours visiteur
});

test('l\'onglet « Je crée mon compte » garde le formulaire de création', async ({ page }) => {
  await ouvrirPaiement(page);
  await page.click('#onglet-creation');
  await expect(page.locator('#formCompte input[name="prenom"]')).toBeVisible();
  await expect(page.locator('#formConnexion')).toBeHidden();
});
