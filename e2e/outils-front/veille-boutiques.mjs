// VEILLE : pour des boutiques en ligne réelles, relève une page liste, une fiche produit (adresse exacte) et le retour visuel après « ajouter au panier ».
// Usage : node outils-front/veille-boutiques.mjs sortie/ [id,id...]
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const sortie = process.argv[2];
fs.mkdirSync(sortie, { recursive: true });
const filtre = (process.argv[3] ?? '').split(',').filter(Boolean);
const SITES = [
  { id: 'fishwife', origine: 'https://eatfishwife.com' },
  { id: 'graza', origine: 'https://www.graza.co' },
  { id: 'bens', origine: 'https://www.benscookies.com' },
  { id: 'omsom', origine: 'https://omsom.com' },
  { id: 'magicspoon', origine: 'https://magicspoon.com' },
  { id: 'ourplace', origine: 'https://fromourplace.com' },
  { id: 'milkbar', origine: 'https://milkbarstore.com' },
  { id: 'allbirds', origine: 'https://www.allbirds.com' },
  { id: 'glossier', origine: 'https://www.glossier.com' },
  { id: 'tates', origine: 'https://www.tatesbakeshop.com' },
];
const pause = (ms) => new Promise((r) => setTimeout(r, ms));
const navigateur = await chromium.launch({ channel: 'chrome' });
const resultats = [];

async function cookies(page) {
  for (const re of [/^(tout )?accepter( tout)?( les cookies)?$/i, /^accept( all)?( cookies)?$/i, /^(i )?agree$/i, /^got it$/i, /^allow all$/i, /^decline|reject all$/i, /^close$/i, /^no thanks$/i]) {
    const b = page.getByRole('button', { name: re }).first();
    if (await b.count().catch(() => 0)) { await b.click({ timeout: 1500 }).catch(() => {}); await pause(300); }
  }
}

for (const site of SITES.filter((s) => !filtre.length || filtre.includes(s.id))) {
  const rec = { id: site.id, origine: site.origine };
  for (const [format, opts] of [['bureau', { viewport: { width: 1440, height: 900 } }], ['mobile', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 }]]) {
    const ctx = await navigateur.newContext({ ...opts, locale: 'en-US' });
    const page = await ctx.newPage();
    const r = {};
    try {
      // 1. liste : /collections/all (Shopify) sinon un lien « collection »
      let rep = await page.goto(site.origine + '/collections/all', { waitUntil: 'domcontentloaded', timeout: 30000 });
      if (!rep || rep.status() >= 400 || !(await page.locator('a[href*="/products/"]').count())) {
        await page.goto(site.origine, { waitUntil: 'domcontentloaded', timeout: 30000 });
        const lien = await page.locator('a[href*="/collections/"]').first().getAttribute('href').catch(() => null);
        if (lien) await page.goto(new URL(lien, site.origine).href, { waitUntil: 'domcontentloaded', timeout: 30000 });
      }
      await page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {}); await pause(1500); await cookies(page); await pause(500);
      r.liste = page.url();
      await page.screenshot({ path: path.join(sortie, `${site.id}-liste-${format}.png`) });
      // 2. fiche produit
      const href = await page.locator('a[href*="/products/"]').first().getAttribute('href').catch(() => null);
      if (href) {
        await page.goto(new URL(href, site.origine).href, { waitUntil: 'domcontentloaded', timeout: 30000 });
        await page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {}); await pause(1500); await cookies(page);
        r.fiche = page.url();
        await page.screenshot({ path: path.join(sortie, `${site.id}-fiche-${format}.png`) });
        // 3. ajouter au panier
        const bouton = page.getByRole('button', { name: /add to (cart|bag|basket)|ajouter au panier|add .* \$|buy now/i }).first();
        if (await bouton.count()) {
          await bouton.click({ timeout: 4000 }).catch(() => {});
          await pause(1800);
          r.apresAjout = 'capturé';
          await page.screenshot({ path: path.join(sortie, `${site.id}-ajout-${format}.png`) });
        } else r.apresAjout = 'bouton introuvable';
      }
    } catch (e) { r.erreur = String(e.message).split('\n')[0].slice(0, 140); }
    rec[format] = r;
    await ctx.close();
  }
  resultats.push(rec);
  console.log(site.id, JSON.stringify(rec.bureau));
}
await navigateur.close();
fs.writeFileSync(path.join(sortie, 'boutiques.json'), JSON.stringify(resultats, null, 1));
