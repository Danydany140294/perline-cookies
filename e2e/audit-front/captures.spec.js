// AUDIT FRONT (phase 1, lecture seule) : captures d'écran de toutes les pages et états importants, ordinateur et mobile,
// + relevés techniques (console, requêtes en échec, débordements, images, SEO, accessibilité axe-core, poids).
// Lancement : cd e2e && npm run e2e -- -c audit-front/playwright.config.js
// Sortie : docs/front/captures/{ordinateur,mobile,tablette}/*.png et docs/front/releves.json
import { test, chromium } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { reinitialiser, COOKIE, BOX } from '../lib/etat.js';
import { executerSql, valeur } from '../lib/db.js';
import { ajouterCookie, ajouterBox, cliquerSurPayer, emails, viderEmails } from '../lib/aide.js';
import { paiement, poster } from '../lib/stripe.js';

const require = createRequire(import.meta.url);
const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const RACINE = process.env.E2E_RACINE;
const SORTIE = path.join(RACINE, 'docs', 'front', 'captures');
const BASE = process.env.E2E_BASE_URL;

const FORMATS = {
  ordinateur: { viewport: { width: 1440, height: 900 }, isMobile: false, hasTouch: false },
  tablette: { viewport: { width: 820, height: 1180 }, isMobile: true, hasTouch: true },
  mobile: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 },
};
const releves = [];
const journal = [];
const pause = (ms) => new Promise((r) => setTimeout(r, ms));

/** Fait défiler la page pour déclencher les animations à l'apparition, puis revient en haut. */
async function defiler(page) {
  await page.evaluate(async () => {
    const h = () => document.documentElement.scrollHeight;
    for (let y = 0; y < h(); y += Math.max(300, innerHeight * 0.6)) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 120)); }
    scrollTo(0, 0); await new Promise((r) => setTimeout(r, 200));
  }).catch(() => {});
}

function surveiller(page, format, nomPage) {
  const etat = { console: [], echecs: [], tiers: new Set(), octets: 0, requetes: 0, parType: {} };
  page.on('console', (m) => { if (['error', 'warning'].includes(m.type())) etat.console.push(`${m.type()}: ${m.text().slice(0, 300)}`); });
  page.on('pageerror', (e) => etat.console.push(`exception: ${String(e).slice(0, 300)}`));
  page.on('requestfailed', (r) => etat.echecs.push(`${r.failure()?.errorText} ${r.url().slice(0, 160)}`));
  page.on('response', async (r) => {
    etat.requetes++;
    const u = new URL(r.url());
    if (u.origin !== BASE && !r.url().startsWith('data:')) etat.tiers.add(u.host);
    if (r.status() >= 400) etat.echecs.push(`HTTP ${r.status()} ${r.url().slice(0, 160)}`);
    try {
      const t = r.headers()['content-type']?.split(';')[0] ?? '?';
      const n = Number(r.headers()['content-length'] ?? (await r.body()).length);
      etat.octets += n; etat.parType[t] = (etat.parType[t] ?? 0) + n;
    } catch { /* corps indisponible (redirection) */ }
  });
  return etat;
}

async function releverPage(page, format, nom, etat) {
  const technique = await page.evaluate(() => {
    const imgs = [...document.images];
    const rect = (e) => e.getBoundingClientRect();
    return {
      titre: document.title,
      description: document.querySelector('meta[name="description"]')?.content ?? null,
      og: [...document.querySelectorAll('meta[property^="og:"]')].map((m) => m.getAttribute('property')),
      lang: document.documentElement.lang,
      canonical: !!document.querySelector('link[rel="canonical"]'),
      jsonLd: document.querySelectorAll('script[type="application/ld+json"]').length,
      h1: document.querySelectorAll('h1').length,
      debordement: document.documentElement.scrollWidth > innerWidth + 1 ? document.documentElement.scrollWidth - innerWidth : 0,
      hauteur: document.documentElement.scrollHeight,
      imagesSansAlt: imgs.filter((i) => !i.hasAttribute('alt')).length,
      imagesAltVide: imgs.filter((i) => i.getAttribute('alt') === '').length,
      imagesTotal: imgs.length,
      imagesSurdimensionnees: imgs.filter((i) => i.naturalWidth > 0 && rect(i).width > 0 && i.naturalWidth > rect(i).width * 2.2 * (devicePixelRatio || 1) / (devicePixelRatio || 1)).map((i) => `${i.src.split('/').pop()} ${i.naturalWidth}px pour ${Math.round(rect(i).width)}px`).slice(0, 8),
      imagesCassees: imgs.filter((i) => i.complete && i.naturalWidth === 0 && i.src).map((i) => i.src.split('/').pop()).slice(0, 8),
      boutonsSansNom: [...document.querySelectorAll('button, a[href]')].filter((b) => !(b.innerText || b.getAttribute('aria-label') || b.getAttribute('title') || b.querySelector('img[alt]')?.alt || '').trim()).length,
      styleEnLigne: document.querySelectorAll('[style]').length,
      champsSansLibelle: [...document.querySelectorAll('input:not([type=hidden]):not([type=submit]), select, textarea')].filter((c) => !c.labels?.length && !c.getAttribute('aria-label') && !c.getAttribute('aria-labelledby')).length,
      petitesCibles: [...document.querySelectorAll('button, a[href], input, select')].filter((e) => { const r = rect(e); return r.width > 0 && r.height > 0 && (r.width < 24 || r.height < 24); }).length,
      policesTexte: [...new Set([...document.querySelectorAll('h1,h2,h3,p,a,button,label,input')].map((e) => getComputedStyle(e).fontFamily.split(',')[0].replace(/["']/g, '')))].slice(0, 8),
    };
  }).catch(() => ({}));
  let axe = null;
  try {
    await page.evaluate(axeSource);
    axe = await page.evaluate(async () => {
      const r = await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice'] } });
      return r.violations.map((v) => ({ id: v.id, impact: v.impact, noeuds: v.nodes.length, aide: v.help }));
    });
  } catch { /* page sans scripts autorisés */ }
  releves.push({ format, page: nom, ...technique, axe, console: etat.console.slice(0, 8), echecs: [...new Set(etat.echecs)].slice(0, 8), tiers: [...etat.tiers], requetes: etat.requetes, octets: etat.octets, parType: etat.parType });
}

async function capturer(page, format, nom, { plein = true, releve = true, etat = null, attendre = 400 } = {}) {
  const dossier = path.join(SORTIE, format);
  fs.mkdirSync(dossier, { recursive: true });
  await page.waitForLoadState('networkidle').catch(() => {});
  await pause(attendre);
  if (plein) await defiler(page);
  await page.screenshot({ path: path.join(dossier, `${nom}.png`), fullPage: plein }).catch((e) => journal.push(`capture ${format}/${nom} : ${e.message.slice(0, 120)}`));
  if (releve && etat) await releverPage(page, format, nom, etat).catch((e) => journal.push(`relevé ${format}/${nom} : ${e.message.slice(0, 120)}`));
}

async function essayer(nom, f) { try { await f(); } catch (e) { journal.push(`${nom} : ${String(e.message).split('\n')[0].slice(0, 200)}`); } }

async function connecter(page, email, mdp) {
  await page.goto('/login');
  await page.fill('input[name="email"]', email);
  await page.fill('input[name="password"]', mdp);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20_000 });
}

async function parcours(browser, format) {
  const options = { ...FORMATS[format], baseURL: BASE, locale: 'fr-FR', storageState: { cookies: [], origins: [] } };
  const visiteur = await browser.newContext(options);
  const page = await visiteur.newPage();
  let etat = surveiller(page, format, 'x');
  const aller = async (url, nom, o = {}) => { etat = surveiller(page, format, nom); await page.goto(url); await capturer(page, format, nom, { etat, ...o }); };

  // ───────── Visiteur : structure, catalogue
  await essayer('accueil', async () => { await aller('/', '01-accueil-premiere-visite-bandeau-cookies', { plein: false }); await page.evaluate(() => localStorage.setItem('cookies_choice', 'compris')); await page.reload(); await capturer(page, format, '02-accueil', { etat }); });
  await essayer('produits', () => aller('/produits', '03-produits'));
  await essayer('box', () => aller('/box', '04-box'));
  await essayer('contact', () => aller('/contact', '05-contact'));
  await essayer('contact-erreurs', async () => { await page.click('form button[type="submit"]'); await capturer(page, format, '06-contact-erreurs', { releve: false }); });
  await essayer('legales', async () => { for (const [u, n] of [['/mentions-legales', '07-mentions-legales'], ['/conditions-generales-de-vente', '08-cgv'], ['/politique-de-confidentialite', '09-confidentialite'], ['/gestion-des-cookies', '10-cookies']]) await aller(u, n); });
  await essayer('login', async () => { await aller('/login', '11-connexion'); await page.fill('input[name="email"]', 'inconnu@exemple.test'); await page.fill('input[name="password"]', 'mauvais'); await page.press('input[name="password"]', 'Enter'); await page.waitForLoadState('networkidle'); await capturer(page, format, '12-connexion-erreur', { releve: false }); });
  await essayer('register', async () => { await aller('/register', '13-inscription'); await page.locator('form button[type="submit"]').first().click({ force: true }); await capturer(page, format, '14-inscription-erreurs', { releve: false }); });
  await essayer('reset', () => aller('/reset-password', '15-mot-de-passe-oublie'));
  await essayer('renvoi', () => aller('/verification-email/renvoyer', '16-renvoi-verification'));
  await essayer('404', () => aller('/page-qui-nexiste-pas', '17-erreur-404'));

  // ───────── Visiteur : panier, notifications
  await essayer('panier-vide', async () => { await aller('/panier', '20-panier-vide'); });
  await essayer('ajout-panier', async () => {
    await page.goto('/produits');
    await page.locator('.nc-add-to-cart-form button[type="submit"]').first().click();
    await pause(500);
    await page.screenshot({ path: path.join(SORTIE, format, '21-notification-ajout-panier.png') });
    await pause(1500);
    await page.locator('.nc-add-to-cart-form button[type="submit"]').nth(1).click(); await pause(300);
  });
  await essayer('modale-panier', async () => { await page.goto('/produits'); await page.click('#btnPanier'); await pause(900); await page.screenshot({ path: path.join(SORTIE, format, '22-modale-panier.png') }); await page.keyboard.press('Escape'); });
  await essayer('panier-rempli', () => aller('/panier', '23-panier-rempli'));
  await essayer('stock-insuffisant', async () => {
    executerSql(`UPDATE produit SET stock = 2 WHERE id = ${COOKIE.pistache}`);
    const r = await page.request.post(`/panier/ajouter-produit/${COOKIE.pistache}`, { form: { quantite: '9' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    journal.push(`stock insuffisant : HTTP ${r.status()} ${(await r.text()).slice(0, 120)}`);
    await page.goto('/produits');
    await page.screenshot({ path: path.join(SORTIE, format, '24-catalogue-stock-limite-indisponible.png'), fullPage: true });
    executerSql(`UPDATE produit SET stock = 50 WHERE id = ${COOKIE.pistache}`);
  });
  await essayer('box-perso', async () => {
    await page.goto('/box'); await pause(500);
    await page.evaluate(() => typeof openModalBoxPerso === 'function' && openModalBoxPerso()); await pause(900);
    await page.screenshot({ path: path.join(SORTIE, format, '25-box-personnalisable-modale.png') });
  });
  await visiteur.close();

  // ───────── Client connecté
  const ctx = await browser.newContext(options);
  const p = await ctx.newPage();
  const alle = async (url, nom, o = {}) => { const e = surveiller(p, format, nom); await p.goto(url); await capturer(p, format, nom, { etat: e, ...o }); };
  await connecter(p, process.env.E2E_USER_EMAIL, process.env.E2E_USER_MDP);
  await essayer('compte-onglets', async () => {
    await p.goto('/user/mon-compte');
    for (const [tab, nom] of [['profil', '30-compte-profil'], ['commandes', '31-compte-commandes-vide'], ['informations', '32-compte-informations'], ['adresses', '33-compte-adresses']]) {
      const lien = p.locator(`a.nav-item[data-tab="${tab}"]`).first();
      if (format !== 'ordinateur') await p.locator('#sidebarToggle, .sidebar-toggle, .burger-sidebar').first().click({ timeout: 800 }).catch(() => {});
      await lien.click({ force: true }).catch(() => {}); await pause(500);
      await capturer(p, format, nom, { plein: true, etat: surveiller(p, format, nom) });
    }
  });
  await essayer('compte-pages', async () => { await alle('/compte/mot-de-passe', '34-compte-mot-de-passe'); await alle('/compte/email', '35-compte-email'); await alle('/compte/mes-donnees', '36-compte-mes-donnees'); await alle('/compte/adresses', '37-compte-adresses-page'); });
  await essayer('403', () => alle('/admin', '18-erreur-403'));

  // Tunnel de commande
  await essayer('paiement', async () => {
    await ajouterCookie(p.request, COOKIE.pistache, 2); await ajouterBox(p.request, BOX.gourmande, 1);
    await alle('/paiement', '40-paiement-livraison');
    await p.check('input[name="mode"][value="retrait"]'); await pause(500);
    await p.screenshot({ path: path.join(SORTIE, format, '41-paiement-retrait.png'), fullPage: true });
    await p.check('input[name="mode"][value="livraison"]'); await pause(300);
    const c = await cliquerSurPayer(p, 'livraison', { naviguer: false });
    await p.screenshot({ path: path.join(SORTIE, format, '42-apres-clic-payer-page-stripe-simulee.png') });
    if (c) {
      await poster(p.request, paiement(c));
      await p.goto(`/paiement/success-stripe?session_id=${c.session}`); await capturer(p, format, '43-paiement-retour-succes', { releve: false });
      await alle(`/compte/commandes/${c.id}`, '45-compte-detail-commande');
    }
  });
  await essayer('commandes-cartes', async () => {
    const idUser = valeur(`SELECT id FROM user WHERE email = '${process.env.E2E_USER_EMAIL}'`);
    executerSql(`INSERT INTO commande (user_id, numero_commande, date_commande, statut, total_ttc, mode_livraison, frais_livraison, montant_rembourse, stock_retire, stock_restitue)
      VALUES (${idUser}, 'PER-DEMO-EXPEDIEE', NOW(), 'expediee', 23.40, 'livraison', 4.50, 0, 1, 0), (${idUser}, 'PER-DEMO-LIVREE', NOW() - INTERVAL 6 DAY, 'livree', 31.00, 'retrait', 0, 0, 1, 0), (${idUser}, 'PER-DEMO-ANNULEE', NOW() - INTERVAL 9 DAY, 'annulee', 12.00, 'livraison', 4.50, 0, 0, 0), (${idUser}, 'PER-DEMO-ATTENTE', NOW(), 'en_attente', 18.00, 'retrait', 0, 0, 0, 0)`);
    await p.goto('/user/mon-compte#commandes'); await pause(400);
    await p.locator('a.nav-item[data-tab="commandes"]').first().click({ force: true }).catch(() => {}); await pause(500);
    await capturer(p, format, '46-compte-commandes-plusieurs', { etat: surveiller(p, format, '46') });
  });
  await ctx.close();
}

async function parcoursAdmin(browser, format) {
  const options = { ...FORMATS[format], baseURL: BASE, locale: 'fr-FR', storageState: { cookies: [], origins: [] } };
  const ctx = await browser.newContext(options);
  const p = await ctx.newPage();
  await connecter(p, 'admin@perline.test', process.env.E2E_ADMIN_MDP);
  const idCommande = valeur('SELECT id FROM commande ORDER BY id DESC LIMIT 1');
  const idUserSimple = valeur(`SELECT id FROM user WHERE email = '${process.env.E2E_USER_EMAIL}'`);
  const pages = [
    ['50-admin-tableau-de-bord', '/admin'], ['51-admin-cookies-liste', '/admin/produit'], ['52-admin-cookie-edition', `/admin/produit/${COOKIE.pistache}/edit`],
    ['53-admin-cookie-nouveau', '/admin/produit/new'], ['54-admin-boxes-liste', '/admin/box'], ['55-admin-box-edition', `/admin/box/${BOX.gourmande}/edit`],
    ['56-admin-commandes-liste', '/admin/commande'], ['57-admin-commande-detail', `/admin/commande/${idCommande}`], ['58-admin-commande-edition', `/admin/commande/${idCommande}/edit`],
    ['59-admin-utilisateurs-liste', '/admin/user'], ['60-admin-utilisateur-edition', `/admin/user/${idUserSimple}/edit`], ['61-admin-parametres', '/admin/parametres'],
    ['62-admin-journal', '/admin/journal-admin'], ['63-admin-exports', '/admin/export'], ['64-admin-lignes-commande', '/admin/ligne-commande'], ['65-admin-paniers', '/admin/panier'],
  ];
  for (const [nom, url] of pages) {
    if (format === 'tablette' && !['50-admin-tableau-de-bord', '56-admin-commandes-liste', '52-admin-cookie-edition'].includes(nom)) continue;
    await essayer(nom, async () => { const e = surveiller(p, format, nom); await p.goto(url); await capturer(p, format, nom, { etat: e }); });
  }
  await essayer('admin-filtres', async () => { await p.goto('/admin/commande'); await p.locator('a[data-bs-target="#modal-filters"], .action-filters-button, a:has-text("Filtres")').first().click({ timeout: 3000 }); await pause(700); await p.screenshot({ path: path.join(SORTIE, format, '66-admin-filtres-commandes.png') }); });
  await essayer('admin-menu-mobile', async () => { await p.goto('/admin'); await p.locator('.responsive-menu-toggle, [data-ea-sidebar-toggle], button[aria-label*="enu"]').first().click({ timeout: 3000 }); await pause(600); await p.screenshot({ path: path.join(SORTIE, format, '67-admin-menu-ouvert.png') }); });
  await essayer('admin-connexion', async () => { const c2 = await browser.newContext({ ...options }); const q = await c2.newPage(); await q.goto('/login'); await q.screenshot({ path: path.join(SORTIE, format, '68-admin-connexion-identique-boutique.png') }); await c2.close(); });
  await ctx.close();
}

async function emailsHtml(browser) {
  const liste = await emails({ avecAlertes: true });
  for (const m of liste.slice(0, 14)) {
    const d = await (await fetch(`${process.env.E2E_MAILPIT_API}/api/v1/message/${m.ID}`)).json();
    const nom = `mail-${String(d.Subject).toLowerCase().normalize('NFD').replace(/[^a-z0-9]+/g, '-').slice(0, 40)}`;
    for (const [format, largeur] of [['ordinateur', 760], ['mobile', 390]]) {
      const ctx = await browser.newContext({ viewport: { width: largeur, height: 900 } });
      const pg = await ctx.newPage();
      await pg.setContent(d.HTML || `<pre>${d.Text}</pre>`, { waitUntil: 'load' }).catch(() => {});
      fs.mkdirSync(path.join(SORTIE, format), { recursive: true });
      await pg.screenshot({ path: path.join(SORTIE, format, `${nom}.png`), fullPage: true });
      await ctx.close();
    }
    journal.push(`e-mail capturé : ${d.Subject}`);
  }
}

test('audit front : captures et relevés', async () => {
  test.setTimeout(60 * 60_000);
  reinitialiser(); await viderEmails();
  executerSql(`UPDATE produit SET stock = 4 WHERE id = ${COOKIE.noisette}; UPDATE produit SET stock = 0 WHERE id = ${COOKIE.macadamia}`); // « Stock limité » et « Indisponible » visibles
  fs.rmSync(SORTIE, { recursive: true, force: true });
  const browser = await chromium.launch({ channel: 'chrome' });
  for (const format of ['ordinateur', 'mobile']) {
    await essayer(`parcours ${format}`, () => parcours(browser, format));
    executerSql(`UPDATE produit SET stock = 50 WHERE id = ${COOKIE.pistache}`);
  }
  for (const format of ['ordinateur', 'tablette', 'mobile']) await essayer(`admin ${format}`, () => parcoursAdmin(browser, format));
  await essayer('e-mails', () => emailsHtml(browser));
  await browser.close();
  fs.writeFileSync(path.join(RACINE, 'docs', 'front', 'releves.json'), JSON.stringify({ date: new Date().toISOString(), journal, releves }, null, 1));
});
