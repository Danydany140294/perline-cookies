// Création de compte PENDANT le paiement. Le client crée son compte, paie tout de suite, mais ne peut pas se reconnecter
// avant d'avoir cliqué sur le lien de confirmation (règle inchangée). Inscription raccourcie : un seul mot de passe, téléphone facultatif.
import { test } from '@playwright/test';
import { reinitialiser } from '../lib/etat.js';
import { executerSql, valeur } from '../lib/db.js';
import { expect, emails, viderEmails, ajouterCookie } from '../lib/aide.js';
import { COOKIE } from '../lib/etat.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(async () => { reinitialiser(); executerSql("DELETE FROM user WHERE email LIKE 'compte-paiement-%@perline.test'"); await viderEmails(); });

const MDP = 'Perline-Test-2026';
const adresse = (n) => `compte-paiement-${n}-${Date.now() % 100000}@perline.test`;

async function creer(request, donnees, jeton) {
  return request.post('/paiement/creer-compte', { data: { nom: 'Exemple', prenom: 'Camille', telephone: '', mot_de_passe: MDP, _token: jeton, ...donnees } });
}
async function jeton(request) { return (await (await request.get('/paiement/creer-compte/jeton')).json()).token; }

test('le compte est créé sans téléphone, non confirmé ; le client reste connecté pour payer ; un e-mail de confirmation part', async ({ page }) => {
  const email = adresse('a');
  await ajouterCookie(page.request, COOKIE.pistache, 2); // panier d'invité, à conserver
  const t = await jeton(page.request);
  const r = await creer(page.request, { email }, t);
  expect(r.status()).toBe(201);
  const json = await r.json();
  expect(json.success).toBe(true);
  expect(json.message).toContain(email);
  expect(json.redirect).toBe('/paiement');
  expect(valeur(`SELECT email_verifie FROM user WHERE email = '${email}'`)).toBe('0');
  expect(valeur(`SELECT telephone FROM user WHERE email = '${email}'`)).toBe('NULL');
  // le panier de l'invité est repris par le nouveau compte
  expect(valeur(`SELECT COALESCE(SUM(lp.quantite), 0) FROM ligne_panier lp JOIN panier p ON p.id = lp.panier_id JOIN user u ON u.id = p.user_id WHERE u.email = '${email}'`)).toBe('2');
  // connecté pour la session du paiement : une page réservée aux comptes répond
  const compte = await page.request.get('/user/mon-compte');
  expect(compte.status()).toBe(200);
  // e-mail de confirmation d'adresse
  await expect.poll(async () => (await emails()).some((m) => m.To.some((x) => x.Address === email)), { timeout: 15_000 }).toBe(true);
});

test('une reconnexion par le formulaire reste refusée tant que l\'adresse n\'est pas confirmée', async ({ page, browser }) => {
  const email = adresse('b');
  const t = await jeton(page.request);
  expect((await creer(page.request, { email }, t)).status()).toBe(201);
  const autre = await browser.newPage();
  await autre.goto('/login');
  await autre.fill('input[name="email"]', email);
  await autre.fill('input[name="password"]', MDP);
  await autre.press('input[name="password"]', 'Enter');
  await expect(autre.locator('body')).toContainText('pas encore confirmée');
  await autre.close();
});

test('erreurs champ par champ, adresse déjà utilisée, jeton invalide', async ({ page }) => {
  const t = await jeton(page.request);
  const mauvais = await creer(page.request, { email: 'pas-un-email', mot_de_passe: 'faible' }, t);
  expect(mauvais.status()).toBe(422);
  const e = (await mauvais.json()).errors;
  expect(e.email).toBeTruthy();
  expect(e.mot_de_passe).toBeTruthy();
  const court = await creer(page.request, { email: adresse('c'), telephone: '0612' }, t);
  expect(court.status()).toBe(422);
  expect((await court.json()).errors.telephone[0]).toContain('au moins 10 caractères');

  const sansJeton = await creer(page.request, { email: adresse('d') }, 'jeton-invalide');
  expect(sansJeton.status()).toBe(403);

  // adresse déjà utilisée (le client de test existe)
  const doublon = await creer(page.request, { email: process.env.E2E_USER_EMAIL ?? 'e2e@perline.test' }, t);
  expect(doublon.status()).toBe(422);
  expect((await doublon.json()).errors.email[0]).toContain('Un compte existe déjà');
});

test('inscription raccourcie : un seul champ de mot de passe, téléphone facultatif', async ({ page }) => {
  await page.goto('/register');
  await expect(page.locator('[name="registration_form[plainPassword]"]')).toHaveCount(1);
  await expect(page.locator('[name$="[plainPassword][second]"]')).toHaveCount(0);
  await expect(page.locator('[name="registration_form[Telephone]"]')).not.toHaveAttribute('required', /.*/);
  const email = adresse('e');
  await page.fill('[name="registration_form[Nom]"]', 'Nouveau');
  await page.fill('[name="registration_form[Prenom]"]', 'Client');
  await page.fill('[name="registration_form[email]"]', email);
  await page.fill('[name="registration_form[plainPassword]"]', MDP);
  await page.press('[name="registration_form[plainPassword]"]', 'Enter');
  await expect(page).toHaveURL(/\/login/);
  expect(valeur(`SELECT COUNT(*) FROM user WHERE email = '${email}'`)).toBe('1');
});
