// Tests visuels (chapitre finitions) : chaque page principale est comparée, pixel par pixel, à une image de référence
// (dossier 50-visuel.spec.js-snapshots/, dans Git). Ordinateur 1366 px et mobile 390 px.
// Lancer : cd e2e && npm run visuel ; après un changement VOULU de l'apparence : npm run visuel:maj (puis vérifier les images).
// Les données viennent des fixtures (base jetable) : elles sont identiques à chaque lancement. Les zones qui changent
// d'elles-mêmes (vidéo, dates) sont masquées.
import { test } from '@playwright/test';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { expect, ajouterCookie } from '../lib/aide.js';

const VUES = {
  ordinateur: { viewport: { width: 1366, height: 900 } },
  mobile: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 },
};
// [nom, adresse, besoin : null | 'panier' | 'client' | 'admin']
const PAGES = [
  ['accueil', '/', null],
  ['cookies', '/produits', null],
  ['fiche', '/produits/2', null],
  ['boxes', '/box', null],
  ['panier', '/panier', 'panier'],
  ['paiement', '/paiement', 'panier'],
  ['connexion', '/login', null],
  ['compte', '/user/mon-compte', 'client'],
  ['admin', '/admin', 'admin'],
];

test.describe.configure({ mode: 'serial' });
test.beforeAll(() => reinitialiser());

for (const [vue, options] of Object.entries(VUES)) {
  test.describe(vue, () => {
    test.use({ ...options, reducedMotion: 'reduce', storageState: { cookies: [], origins: [{ origin: process.env.E2E_BASE_URL, localStorage: [{ name: 'cookies_choice', value: 'compris' }] }] } });

    for (const [nom, adresse, besoin] of PAGES) {
      test(`${nom}`, async ({ page, browser }) => {
        if (besoin === 'client' || besoin === 'admin') {
          const email = besoin === 'admin' ? 'admin@perline.test' : 'e2e@perline.test';
          const mdp = besoin === 'admin' ? process.env.E2E_ADMIN_MDP : process.env.E2E_USER_MDP;
          await page.goto('/login');
          await page.fill('input[name="email"]', email);
          await page.fill('input[name="password"]', mdp);
          await page.press('input[name="password"]', 'Enter');
          await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
        }
        if (besoin === 'panier') {
          await page.goto('/produits');
          await ajouterCookie(page.request, COOKIE.pistache, 2);
        }
        await page.goto(adresse, { waitUntil: 'networkidle' });
        await page.evaluate(() => document.fonts.ready);
        await expect(page).toHaveScreenshot(`${nom}-${vue}.png`, {
          fullPage: true,
          animations: 'disabled',
          caret: 'hide',
          mask: [page.locator('video'), page.locator('[data-visuel-masque], time, .sf-toolbar')],
          maxDiffPixelRatio: 0.02,
        });
      });
    }
  });
}
