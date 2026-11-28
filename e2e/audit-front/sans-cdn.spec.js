// Le site rend-il EXACTEMENT pareil sans aucun CDN ? Captures pleine page, ordinateur et mobile, comparées au pixel
// près à celles prises avant le changement ; relevé des serveurs extérieurs contactés par chaque page.
import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const DOSSIER = path.join(process.env.E2E_RACINE, 'docs', 'front', 'captures', 'portabilite');
const MISE_A_JOUR = process.env.CAPTURES === 'avant'; // CAPTURES=avant avec --update-snapshots : référence
// Seule exception tolérée : Stripe.js (Stripe interdit de copier son script ; il ne sert qu'au paiement)
const AUTORISES = ['js.stripe.com', 'm.stripe.network', 'm.stripe.com', 'r.stripe.com'];

const PAGES = {
  accueil: '/', cookies: '/produits', boxes: '/box', panier: '/panier', connexion: '/login', inscription: '/register',
  'mot-de-passe-oublie': '/reset-password', contact: '/contact', faq: '/faq', mentions: '/mentions-legales',
  cgv: '/conditions-generales-de-vente', confidentialite: '/politique-de-confidentialite', 'gestion-cookies': '/gestion-des-cookies',
  'mon-compte': '/user/mon-compte', 'page-introuvable': '/page-qui-n-existe-pas',
};
const FORMATS = {
  ordinateur: { viewport: { width: 1440, height: 900 } },
  mobile: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 },
};
const exterieurs = {};

for (const [format, options] of Object.entries(FORMATS)) {
  test.describe(format, () => {
    test.use(options);
    for (const [nom, adresse] of Object.entries(PAGES)) {
      test(nom, async ({ page, baseURL }) => {
        const origine = new URL(baseURL).host;
        const vus = new Set();
        page.on('request', (r) => { const h = new URL(r.url()).host; if (h && h !== origine && !r.url().startsWith('data:')) vus.add(h); });
        await page.goto(adresse, { waitUntil: 'networkidle' });
        await page.evaluate(async () => { // fait apparaître les éléments animés au défilement
          for (let y = 0; y < document.documentElement.scrollHeight; y += 500) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 80)); }
          scrollTo(0, 0); await document.fonts.ready; await new Promise((r) => setTimeout(r, 600));
        });
        exterieurs[`${format}/${nom}`] = [...vus].sort();
        const fichier = `${format}-${nom}.png`;
        if (!MISE_A_JOUR) {
          fs.mkdirSync(path.join(DOSSIER, 'apres'), { recursive: true });
          await page.screenshot({ path: path.join(DOSSIER, 'apres', fichier), fullPage: true, animations: 'disabled', caret: 'hide' });
          expect.soft([...vus].filter((h) => !AUTORISES.includes(h)), 'aucun serveur extérieur hors Stripe').toEqual([]);
        }
        await expect(page).toHaveScreenshot(fichier, { fullPage: true });
      });
    }
  });
}

test.afterAll(() => {
  fs.mkdirSync(DOSSIER, { recursive: true });
  fs.writeFileSync(path.join(DOSSIER, MISE_A_JOUR ? 'exterieurs-avant.json' : 'exterieurs-apres.json'), JSON.stringify(exterieurs, null, 2));
});
