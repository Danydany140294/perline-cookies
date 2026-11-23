// VEILLE DESIGN : vérifie chaque lien (code HTTP, titre, adresse finale) et capture l'écran (ordinateur et mobile).
// Usage : node outils-front/veille-verifier.mjs liste.json sortie/   (liste = [{id, url, mobile?: bool}])
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const liste = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const sortie = process.argv[3];
fs.mkdirSync(sortie, { recursive: true });
const pause = (ms) => new Promise((r) => setTimeout(r, ms));
const navigateur = await chromium.launch({ channel: 'chrome' });
const resultats = [];

async function accepterCookies(page) {
  for (const re of [/^(tout )?accepter( tout)?( les cookies)?$/i, /^accept( all)?( cookies)?$/i, /^(i )?agree$/i, /^ok$/i, /^got it$/i, /^allow all$/i, /^continuer sans accepter$/i, /^reject all$/i]) {
    const b = page.getByRole('button', { name: re }).first();
    if (await b.count().catch(() => 0)) { await b.click({ timeout: 1500 }).catch(() => {}); await pause(400); return true; }
  }
  return false;
}

for (const element of liste) {
  const rec = { id: element.id, demande: element.url };
  for (const [format, opts] of [['bureau', { viewport: { width: 1440, height: 900 } }], ['mobile', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 }]]) {
    if (format === 'mobile' && element.bureauSeulement) continue;
    const ctx = await navigateur.newContext({ ...opts, locale: element.locale ?? 'fr-FR', userAgent: format === 'mobile' ? 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1' : undefined });
    const page = await ctx.newPage();
    try {
      const rep = await page.goto(element.url, { waitUntil: 'domcontentloaded', timeout: 30000 });
      await page.waitForLoadState('networkidle', { timeout: 12000 }).catch(() => {});
      await pause(1500);
      await accepterCookies(page);
      await pause(800);
      if (element.defiler) { await page.evaluate((y) => scrollTo(0, y), element.defiler); await pause(1200); }
      rec[format] = { statut: rep?.status(), url: page.url(), titre: (await page.title()).slice(0, 110) };
      await page.screenshot({ path: path.join(sortie, `${element.id}-${format}.png`) });
    } catch (e) { rec[format] = { erreur: String(e.message).split('\n')[0].slice(0, 140) }; }
    await ctx.close();
  }
  resultats.push(rec);
  console.log(element.id, rec.bureau?.statut ?? rec.bureau?.erreur, '|', (rec.bureau?.titre ?? '').slice(0, 60));
}
await navigateur.close();
fs.writeFileSync(path.join(sortie, 'verification.json'), JSON.stringify(resultats, null, 1));
