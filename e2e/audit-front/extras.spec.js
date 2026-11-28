// AUDIT FRONT : captures complémentaires (menu mobile, survol, focus clavier, erreurs de formulaire, menu d'administration mobile). Lecture seule.
import { test, chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { reinitialiser, COOKIE } from '../lib/etat.js';
import { executerSql } from '../lib/db.js';
import { ajouterCookie } from '../lib/aide.js';

const RACINE = process.env.E2E_RACINE;
const BASE = process.env.E2E_BASE_URL;
const SORTIE = path.join(RACINE, 'docs', 'front', 'captures');
const notes = [];
const pause = (ms) => new Promise((r) => setTimeout(r, ms));
const mobile = { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 };
const bureau = { viewport: { width: 1440, height: 900 } };

async function ctx(browser, opts, enregistre = null) {
  const c = await browser.newContext({ ...opts, baseURL: BASE, locale: 'fr-FR', storageState: { cookies: [], origins: [] } });
  await c.addInitScript(() => localStorage.setItem('cookies_choice', 'compris'));
  return c;
}
async function essayer(nom, f) { try { await f(); } catch (e) { notes.push(`${nom} : ${String(e.message).split('\n')[0].slice(0, 200)}`); } }
const png = (page, format, nom, o = {}) => { fs.mkdirSync(path.join(SORTIE, format), { recursive: true }); return page.screenshot({ path: path.join(SORTIE, format, `${nom}.png`), ...o }); };

test('audit front : captures complémentaires', async () => {
  test.setTimeout(20 * 60_000);
  reinitialiser();
  const browser = await chromium.launch({ channel: 'chrome' });

  // Mobile : première vue, menu ouvert, navigation
  await essayer('mobile-accueil', async () => {
    const c = await ctx(browser, mobile); const p = await c.newPage();
    await p.goto('/'); await pause(1500);
    await png(p, 'mobile', '70-accueil-premier-ecran');
    await p.click('#burgerMenu'); await pause(700);
    await png(p, 'mobile', '71-menu-mobile-ouvert');
    await p.click('#burgerMenu'); await pause(400);
    await p.goto('/produits'); await pause(1200); await png(p, 'mobile', '72-produits-premier-ecran');
    await p.goto('/box'); await pause(1200); await png(p, 'mobile', '73-box-premier-ecran');
    await p.goto('/contact'); await pause(800);
    await p.evaluate(() => document.querySelector('form')?.requestSubmit());
    await pause(800); await png(p, 'mobile', '74-contact-erreurs', { fullPage: true });
    await c.close();
  });

  // Ordinateur : survol, focus clavier
  await essayer('survol-focus', async () => {
    const c = await ctx(browser, bureau); const p = await c.newPage();
    await p.goto('/produits'); await pause(1200);
    await p.hover('.nc-product-card >> nth=2'); await pause(500);
    await png(p, 'ordinateur', '71-survol-carte-produit', { clip: { x: 0, y: 380, width: 1440, height: 560 } });
    await p.hover('.nc-add-to-cart-form button[type="submit"] >> nth=0'); await pause(400);
    await png(p, 'ordinateur', '72-survol-bouton-ajouter', { clip: { x: 0, y: 380, width: 1440, height: 700 } });
    await p.goto('/produits'); await pause(800);
    for (let i = 0; i < 9; i++) await p.keyboard.press('Tab');
    await png(p, 'ordinateur', '73-focus-clavier-9-tabulations');
    notes.push('focus après 9 Tab : ' + await p.evaluate(() => { const e = document.activeElement; const s = getComputedStyle(e); return `${e.tagName}.${e.className.toString().slice(0, 40)} outline=${s.outlineStyle} ${s.outlineWidth} boxShadow=${s.boxShadow.slice(0, 50)}`; }));
    await c.close();
  });

  // Panier invité mobile + tunnel mobile (connexion)
  await essayer('mobile-panier-tunnel', async () => {
    const c = await ctx(browser, mobile); const p = await c.newPage();
    await ajouterCookie(p.request, COOKIE.pistache, 2);
    await p.goto('/'); await pause(500); await p.click('#btnPanier'); await pause(900); await png(p, 'mobile', '75-modale-panier-mobile');
    await p.goto('/panier'); await pause(900); await png(p, 'mobile', '76-panier-premier-ecran');
    await p.goto('/login'); await p.fill('input[name="email"]', process.env.E2E_USER_EMAIL); await p.fill('input[name="password"]', process.env.E2E_USER_MDP); await p.press('input[name="password"]', 'Enter');
    await p.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 });
    await ajouterCookie(p.request, COOKIE.pistache, 1);
    await p.goto('/paiement'); await pause(1200); await png(p, 'mobile', '77-paiement-mobile', { fullPage: true });
    await p.goto('/user/mon-compte'); await pause(800); await png(p, 'mobile', '78-compte-premier-ecran');
    const menu = await p.evaluate(() => [...document.querySelectorAll('button, a')].filter((e) => /sidebar|toggle|menu/i.test(e.className + e.id)).map((e) => `${e.tagName}#${e.id}.${e.className}`.slice(0, 80)));
    notes.push('boutons menu compte mobile : ' + JSON.stringify(menu));
    await c.close();
  });

  // Administration mobile : menu
  await essayer('admin-mobile-menu', async () => {
    const c = await ctx(browser, mobile); const p = await c.newPage();
    await p.goto('/login'); await p.fill('input[name="email"]', 'admin@perline.test'); await p.fill('input[name="password"]', process.env.E2E_ADMIN_MDP); await p.press('input[name="password"]', 'Enter');
    await p.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 });
    await p.goto('/admin'); await pause(800);
    const boutons = await p.evaluate(() => [...document.querySelectorAll('header button, header a, .content-top button')].map((e) => `${e.tagName}#${e.id}.${e.className} ${e.getAttribute('aria-label') ?? ''}`.slice(0, 90)));
    notes.push('boutons en-tête admin mobile : ' + JSON.stringify(boutons));
    await p.locator('header button').first().click({ force: true }); await pause(700);
    await png(p, 'mobile', '79-admin-menu-ouvert');
    await c.close();
  });

  await browser.close();
  fs.writeFileSync(path.join(RACINE, 'docs', 'front', 'releves-extras.json'), JSON.stringify({ notes }, null, 1));
});
