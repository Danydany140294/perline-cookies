// VEILLE : navbars qui changent au défilement (mesure de la hauteur avant/après) et démonstrations interactives (toasts).
import { chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const sortie = process.argv[2];
fs.mkdirSync(sortie, { recursive: true });
const pause = (ms) => new Promise((r) => setTimeout(r, ms));
const nav = await chromium.launch({ channel: 'chrome' });
const res = { navbars: [], toasts: [] };

async function cookies(page) {
  for (const re of [/^(tout )?accepter( tout)?( les cookies)?$/i, /^accept( all)?( cookies)?$/i, /^(i )?agree$/i, /^got it$/i, /^allow all$/i, /^reject all$/i, /^close$/i]) {
    const b = page.getByRole('button', { name: re }).first();
    if (await b.count().catch(() => 0)) { await b.click({ timeout: 1500 }).catch(() => {}); await pause(300); }
  }
}

for (const [id, url] of [['allbirds', 'https://www.allbirds.com/'], ['glossier', 'https://www.glossier.com/fr-fr'], ['fishwife', 'https://eatfishwife.com/'], ['laduree', 'https://www.laduree.fr/'], ['pierreherme', 'https://www.pierreherme.com/'], ['graza', 'https://www.graza.co/'], ['bens', 'https://www.benscookies.com/'], ['tates', 'https://www.tatesbakeshop.com/'], ['milkbar', 'https://milkbarstore.com/'], ['ourplace', 'https://fromourplace.com/']]) {
  const ctx = await nav.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fr-FR' });
  const page = await ctx.newPage();
  try {
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
    await page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {}); await pause(1200); await cookies(page);
    const mesure = () => page.evaluate(() => {
      const c = [...document.querySelectorAll('header, nav, [role="banner"]')].filter((e) => { const s = getComputedStyle(e); const r = e.getBoundingClientRect(); return (s.position === 'fixed' || s.position === 'sticky') && r.width > innerWidth * 0.6 && r.height > 20; });
      const e = c[0]; if (!e) return null; const r = e.getBoundingClientRect(); return { hauteur: Math.round(r.height), haut: Math.round(r.top), fond: getComputedStyle(e).backgroundColor, tag: e.tagName };
    });
    const avant = await mesure();
    await page.mouse.wheel(0, 700); await pause(1500);
    const apres = await mesure();
    await page.screenshot({ path: path.join(sortie, `nav-defilement-${id}.png`) });
    res.navbars.push({ id, url, avant, apres });
  } catch (e) { res.navbars.push({ id, url, erreur: String(e.message).split('\n')[0].slice(0, 100) }); }
  await ctx.close();
}

// Sonner : clic sur « Success » (toast de succès) puis sur « With Action »
{
  const ctx = await nav.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();
  try {
    await page.goto('https://sonner.emilkowal.ski/', { waitUntil: 'domcontentloaded' }); await pause(2500);
    const noms = await page.locator('button').allInnerTexts();
    res.toasts.push({ id: 'sonner-boutons', boutons: noms.slice(0, 25) });
    for (const nom of ['Success', 'Error', 'Action']) {
      const b = page.getByRole('button', { name: new RegExp(`^${nom}`, 'i') }).first();
      if (await b.count()) { await b.click().catch(() => {}); await pause(700); await page.screenshot({ path: path.join(sortie, `toast-sonner-${nom.toLowerCase()}.png`) }); res.toasts.push({ id: `sonner-${nom}`, ok: true }); }
    }
  } catch (e) { res.toasts.push({ id: 'sonner', erreur: String(e.message).slice(0, 100) }); }
  await ctx.close();
}
await nav.close();
fs.writeFileSync(path.join(sortie, 'interactions.json'), JSON.stringify(res, null, 1));
console.log(JSON.stringify(res.navbars.map((n) => [n.id, n.avant?.hauteur, n.apres?.hauteur, n.erreur])), JSON.stringify(res.toasts).slice(0, 400));
