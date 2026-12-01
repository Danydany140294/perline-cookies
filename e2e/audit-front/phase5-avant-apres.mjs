// Phase 5 : captures avant / après (ancien main contre front/phase5), ordinateur et mobile, puis page HTML de comparaison.
// Usage : node e2e/audit-front/phase5-avant-apres.mjs  (AVANT=http://127.0.0.1:8022 APRES=http://127.0.0.1:8021 par défaut)
// Les deux sites lisent la même base de développement : seules les pages changent. Captures dans docs/front/captures/phase5
// (hors Git), page : docs/front/phase5-avant-apres.html.
import { chromium } from '@playwright/test';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const RACINE = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const SORTIE = path.join(RACINE, 'docs', 'front', 'captures', 'phase5');
const AVANT = process.env.AVANT ?? 'http://127.0.0.1:8022';
const APRES = process.env.APRES ?? 'http://127.0.0.1:8021';

// [clé, libellé, adresse avant, adresse après, panier rempli ?]
const PAGES = [
  ['accueil', 'Accueil', '/', '/', false],
  ['cookies', 'Liste des cookies', '/produits', '/produits', false],
  ['fiche', 'Fiche produit (nouvelle page)', '/produits', '/produits/2', false],
  ['boxes', 'Page des boxes', '/box', '/box', false],
  ['panier', 'Panier en pleine page', '/panier', '/panier', true],
  ['fenetre-panier', 'Fenêtre du panier', '/', '/', true],
  ['paiement', 'Paiement (visiteur)', '/paiement', '/paiement', true],
  ['connexion', 'Connexion', '/login', '/login', false],
  ['inscription', 'Inscription', '/register', '/register', false],
  ['oubli', 'Mot de passe oublié', '/reset-password', '/reset-password', false],
  ['contact', 'Contactez-nous', '/contact', '/contact', false],
  ['faq', 'Questions fréquentes', '/faq', '/faq', false],
  ['cgv', 'Conditions générales de vente', '/conditions-generales-de-vente', '/conditions-generales-de-vente', false],
  ['cookies-legal', 'Gestion des cookies', '/gestion-des-cookies', '/gestion-des-cookies', false],
  ['erreur404', 'Page 404', '/_error/404', '/_error/404', false],
  ['erreur500', 'Page 500', '/_error/500', '/_error/500', false],
];
// Administration (30 novembre) : clair et sombre, ordinateur et mobile. Il faut un compte administrateur : on utilise
// UNIQUEMENT l'environnement jetable des tests E2E (base 3311, admin@perline.test), jamais la base de développement.
// ADMIN_AVANT / ADMIN_APRES : adresses des deux serveurs branchés sur la base E2E ; ADMIN_MDP : mot de passe de admin@perline.test.
// SEULEMENT_ADMIN=1 : ne refait pas les captures des pages publiques.
const ADMIN = [
  ['admin-tableau', 'Administration : tableau de bord', '/admin'],
  ['admin-commandes', 'Administration : commandes', '/admin/commande'],
  ['admin-cookies', 'Administration : liste des cookies', '/admin/produit'],
  ['admin-fiche', 'Administration : fiche d’un cookie', '/admin/produit/2'],
  ['admin-boxes', 'Administration : boxes', '/admin/box'],
  ['admin-paniers', 'Administration : paniers', '/admin/panier'],
  ['compte', 'Espace client (compte de test)', '/user/mon-compte'],
];
const VUES_ADMIN = ['bureau-clair', 'bureau-sombre', 'mobile-clair', 'mobile-sombre'];
const VUES = { bureau: { viewport: { width: 1366, height: 900 } }, mobile: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 } };

async function capturer(browser, base, cote, [cle, , avant, apres, panier], vue) {
  const contexte = await browser.newContext({ ...VUES[vue], locale: 'fr-FR', reducedMotion: 'reduce' });
  await contexte.addInitScript(() => { try { localStorage.setItem('cookies_choice', 'compris'); } catch (e) { /* rien */ } });
  const page = await contexte.newPage();
  if (panier) {
    await page.goto(base + '/produits');
    await page.evaluate(async () => { const f = new FormData(); f.append('quantite', '2'); await fetch('/panier/ajouter-produit/2', { method: 'POST', body: f, headers: { 'X-Requested-With': 'XMLHttpRequest' } }); });
  }
  await page.goto(base + (cote === 'avant' ? avant : apres), { waitUntil: 'networkidle' }).catch(() => {});
  if (cle === 'fenetre-panier') {
    await page.evaluate(() => { if (window.panierModal) { window.panierModal.open(); } else if (window.openModalPanier) { window.openModalPanier(); } else { document.querySelector('#btnPanier')?.click(); } });
    await page.waitForTimeout(1500);
  }
  await page.evaluate(() => { document.querySelectorAll('.sf-toolbar, [id^="sfwdt"], .sf-minitoolbar').forEach((e) => e.remove()); });
  await page.waitForTimeout(600);
  const fichier = path.join(SORTIE, cote, `${cle}-${vue}.png`);
  await page.screenshot({ path: fichier, fullPage: cle !== 'fenetre-panier' });
  await contexte.close();
}

async function capturerAdmin(browser, base, cote, [cle, , adresse], vueAdmin) {
  const [vue, theme] = vueAdmin.split('-');
  const contexte = await browser.newContext({ ...VUES[vue], locale: 'fr-FR', reducedMotion: 'reduce', colorScheme: theme === 'sombre' ? 'dark' : 'light' });
  const page = await contexte.newPage();
  await page.goto(base + '/login');
  await page.fill('input[name="email"]', 'admin@perline.test');
  await page.fill('input[name="password"]', process.env.ADMIN_MDP ?? '');
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 }).catch(() => {});
  await page.goto(base + adresse, { waitUntil: 'networkidle' }).catch(() => {});
  await page.waitForTimeout(500);
  await page.screenshot({ path: path.join(SORTIE, cote, `${cle}-${vueAdmin}.png`), fullPage: true });
  await contexte.close();
}

mkdirSync(path.join(SORTIE, 'avant'), { recursive: true });
mkdirSync(path.join(SORTIE, 'apres'), { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
for (const p of process.env.SEULEMENT_ADMIN ? [] : PAGES) {
  for (const vue of Object.keys(VUES)) {
    for (const [cote, base] of [['avant', AVANT], ['apres', APRES]]) {
      await capturer(browser, base, cote, p, vue);
    }
  }
  console.log('capturé :', p[1]);
}
if (process.env.ADMIN_APRES) {
  for (const p of ADMIN) {
    for (const vue of VUES_ADMIN) {
      for (const [cote, base] of [['avant', process.env.ADMIN_AVANT], ['apres', process.env.ADMIN_APRES]]) {
        if (base) { await capturerAdmin(browser, base, cote, p, vue); }
      }
    }
    console.log('capturé :', p[1]);
  }
}
await browser.close();

// Page de comparaison : côte à côte, et curseur glissant (ordinateur / mobile)
const lignes = PAGES.map(([cle, lib, av, ap]) => `
<section id="${cle}"><h2>${lib}</h2><p class="adr">Avant : <code>${av}</code> · Après : <code>${ap}</code></p>
${Object.keys(VUES).map((vue) => `<div class="vue vue--${vue}"><h3>${vue === 'bureau' ? 'Ordinateur' : 'Mobile'}</h3>
<div class="cote"><figure><figcaption>Avant (main)</figcaption><img loading="lazy" src="captures/phase5/avant/${cle}-${vue}.png" alt="Avant : ${lib}, ${vue}"></figure>
<figure><figcaption>Après (phase 5)</figcaption><img loading="lazy" src="captures/phase5/apres/${cle}-${vue}.png" alt="Après : ${lib}, ${vue}"></figure></div>
<details><summary>Curseur glissant</summary><div class="curseur" style="--p:50%"><img src="captures/phase5/avant/${cle}-${vue}.png" alt=""><img class="haut" src="captures/phase5/apres/${cle}-${vue}.png" alt=""><input type="range" min="0" max="100" value="50" aria-label="Comparer avant et après : ${lib}"></div></details></div>`).join('')}
</section>`).join('') + ADMIN.filter(([cle]) => existsSync(path.join(SORTIE, 'apres', `${cle}-bureau-clair.png`))).map(([cle, lib, adr]) => `
<section id="${cle}"><h2>${lib}</h2><p class="adr">Adresse : <code>${adr}</code> · données de démonstration des tests (base jetable)</p>
${VUES_ADMIN.map((vue) => `<div class="vue vue--${vue.split('-')[0]}"><h3>${vue.startsWith('bureau') ? 'Ordinateur' : 'Mobile'}, mode ${vue.endsWith('clair') ? 'clair' : 'sombre'}</h3>
<div class="cote"><figure><figcaption>Avant (main)</figcaption><img loading="lazy" src="captures/phase5/avant/${cle}-${vue}.png" alt="Avant : ${lib}, ${vue}"></figure>
<figure><figcaption>Après (phase 5)</figcaption><img loading="lazy" src="captures/phase5/apres/${cle}-${vue}.png" alt="Après : ${lib}, ${vue}"></figure></div></div>`).join('')}
</section>`).join('');
writeFileSync(path.join(RACINE, 'docs', 'front', 'phase5-avant-apres.html'), `<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Phase 5 : avant / après</title>
<style>
body{margin:0;font:15px/1.5 system-ui,sans-serif;background:#F4F1EC;color:#2A1D17}
header{position:sticky;top:0;background:#5A1E3A;color:#FFF7EA;padding:.8rem 1.2rem;z-index:2}
header nav{display:flex;flex-wrap:wrap;gap:.3rem .8rem;font-size:.85rem}header a{color:#F1DFA8}
main{padding:1rem 1.2rem 3rem}section{margin:2rem 0;border-top:2px solid #E2B646;padding-top:1rem}
.adr{color:#5E473D;font-size:.85rem}.cote{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
.vue--mobile .cote{max-width:52rem}figure{margin:0;background:#fff;border-radius:12px;padding:.5rem;box-shadow:0 1px 4px rgba(0,0,0,.08)}
figcaption{font-weight:700;margin-bottom:.4rem}img{max-width:100%;display:block;border-radius:6px}
.curseur{position:relative;max-width:60rem;margin-top:.6rem}.curseur .haut{position:absolute;inset:0;clip-path:inset(0 0 0 var(--p))}
.curseur input{position:absolute;left:0;right:0;bottom:.5rem;width:100%}
</style></head><body>
<header><strong>Phase 5 : avant (main) / après (front/phase5)</strong> — mêmes données (base de développement). Ordinateur 1366 px, mobile 390 px.
<nav>${[...PAGES, ...ADMIN].map(([c, l]) => `<a href="#${c}">${l}</a>`).join('')}</nav></header>
<main>${lignes}</main>
<script>document.querySelectorAll('.curseur input').forEach(function(i){i.addEventListener('input',function(){i.parentNode.style.setProperty('--p',i.value+'%');});});</script>
</body></html>`);
console.log('page : docs/front/phase5-avant-apres.html');
