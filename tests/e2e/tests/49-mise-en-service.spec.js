// Page « Mise en service » (Chrome et WebKit, ordinateur et 393 px) : l'administrateur principal (compte fictif désigné par
// BOUTIQUE_ADMIN_PRINCIPAL dans run.mjs) voit la page et sa liste de contrôle ; « Voir la boutique sans le mode démo » retire le
// bandeau pour lui seul, avec un badge « Aperçu, démo active » (44 px, lisible, sans gêner la barre du bas) ; un second
// navigateur anonyme voit toujours la démonstration ; l'administrateur de démonstration n'a ni lien ni page.
import { test } from '@playwright/test';
import { reinitialiser } from '../lib/etat.js';
import { executerSql } from '../lib/db.js';
import { expect } from '../lib/aide.js';
import { debordement } from '../lib/mesures.js';
import { contexte, EXECUTABLE_WEBKIT } from '../lib/webkit.js';

const PRINCIPAL = 'principal-e2e@exemple.invalid';
const ADMIN_DEMO = 'admin-demo-e2e@exemple.invalid';
const VIDE = { storageState: { cookies: [], origins: [] } };

// Comptes fictifs, même mot de passe que l'administrateur des fixtures (jamais affiché)
function creerComptes() {
  executerSql(`DELETE FROM user WHERE email IN ('${PRINCIPAL}', '${ADMIN_DEMO}');
    INSERT INTO user (email, roles, password, nom, prenom, points_fidelite, date_inscription, email_verifie)
      SELECT '${PRINCIPAL}', '["ROLE_ADMIN"]', password, 'Principal', 'Admin', 0, NOW(), 1 FROM user WHERE email = '${process.env.E2E_ADMIN_EMAIL}';
    INSERT INTO user (email, roles, password, nom, prenom, points_fidelite, date_inscription, email_verifie)
      SELECT '${ADMIN_DEMO}', '["ROLE_ADMIN_DEMO"]', password, 'Demo', 'Admin', 0, NOW(), 1 FROM user WHERE email = '${process.env.E2E_ADMIN_EMAIL}';`);
}

test.beforeEach(() => { reinitialiser(); creerComptes(); });
test.afterAll(() => executerSql(`DELETE FROM user WHERE email IN ('${PRINCIPAL}', '${ADMIN_DEMO}')`));

async function connecter(page, email) {
  await page.goto('/login');
  await page.fill('input[name="email"]', email);
  await page.fill('input[name="password"]', process.env.E2E_ADMIN_MDP);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}

// Badge : taille du bouton, texte, couleurs, position par rapport à la barre du bas et à l'écran
function mesureBadge() {
  const b = document.querySelector('#apercuReel'), bouton = b.querySelector('button'), r = b.getBoundingClientRect();
  const barre = document.querySelector('.barre-bas'), rb = barre && getComputedStyle(barre).display !== 'none' ? barre.getBoundingClientRect() : null;
  // Chaque onglet de la barre du bas reste cliquable (rien ne le recouvre en son centre)
  const onglets = rb ? [...barre.querySelectorAll('a, button')].map((o) => { const ro = o.getBoundingClientRect(); const e = document.elementFromPoint(ro.left + ro.width / 2, ro.top + ro.height / 2); return Boolean(e && o.contains(e)); }) : [];
  // Le bandeau des cookies (s'il est encore ouvert) garde ses boutons cliquables
  const cookies = [...document.querySelectorAll('.bandeau-cookies button')].filter((o) => o.getBoundingClientRect().width > 0).map((o) => { const ro = o.getBoundingClientRect(); const e = document.elementFromPoint(ro.left + ro.width / 2, ro.top + ro.height / 2); return Boolean(e && o.contains(e)); });
  const s = getComputedStyle(b);
  return { visible: r.width > 0 && r.height > 0, haut: r.top, bas: r.bottom, gauche: r.left, droite: r.right, largeurEcran: document.documentElement.clientWidth, hauteurEcran: innerHeight,
    bouton: [bouton.offsetWidth, bouton.offsetHeight], police: parseFloat(s.fontSize), fond: s.backgroundColor, couleur: s.color, position: s.position,
    barreHaut: rb ? rb.top : null, onglets, cookies, texte: b.textContent.replace(/\s+/g, ' ').trim() };
}

for (const [moteur, largeur] of [['Chrome', 1440], ['Chrome', 393], ['WebKit', 1440], ['WebKit', 393]]) {
  test(`Aperçu boutique réelle (${moteur}, ${largeur} px) : page, badge, navigation, second navigateur anonyme`, async ({ browser }) => {
    test.skip(moteur === 'WebKit' && !EXECUTABLE_WEBKIT, 'WebKit de Playwright absent');
    test.setTimeout(120_000);
    const options = largeur > 800 ? { ...VIDE, isMobile: false, hasTouch: false } : VIDE;
    const ctx = await contexte(browser, moteur, largeur, options);
    const page = await ctx.newPage();
    await connecter(page, PRINCIPAL);

    // La page et sa liste de contrôle ; en test, les clés Stripe sont de test : bascule impossible
    await page.goto('/admin/mise-en-service');
    await expect(page.locator('#liste-controle')).toBeVisible();
    await expect(page.locator('#liste-controle [data-point="stripe_cles"]')).toContainText('sk_test');
    await expect(page.locator('#bouton-bascule')).toBeDisabled();
    expect(await page.locator('#page-mise-en-service').innerHTML(), 'jamais l\'adresse de l\'administrateur principal dans la page').not.toContain(PRINCIPAL);

    // Aperçu : plus de bandeau pour lui, badge visible
    await page.click('#demarrer-apercu');
    await page.waitForURL((u) => u.pathname === '/');
    await expect(page.locator('.bandeau-demo')).toHaveCount(0);
    await expect(page.locator('#apercuReel')).toBeVisible();
    const m = await page.evaluate(mesureBadge);
    expect(m.texte).toContain('Aperçu, démo active');
    expect(m.texte).toContain('Arrêter');
    expect(m.position).toBe('fixed');
    expect(m.bouton[0]).toBeGreaterThanOrEqual(44);
    expect(m.bouton[1]).toBeGreaterThanOrEqual(44);
    expect(m.police).toBeGreaterThanOrEqual(12);
    expect(m.fond).toBe('rgb(61, 43, 31)'); // blanc sur brun foncé : contraste 13,9:1
    expect(m.couleur).toBe('rgb(255, 255, 255)');
    expect(m.gauche).toBeGreaterThanOrEqual(0);
    expect(m.droite).toBeLessThanOrEqual(m.largeurEcran);
    expect(m.bas).toBeLessThanOrEqual(m.hauteurEcran);
    if (largeur < 800) {
      expect(m.barreHaut, 'barre du bas présente en mobile').not.toBeNull();
      expect(m.bas, 'le badge reste au-dessus de la barre du bas').toBeLessThanOrEqual(m.barreHaut);
      expect(m.onglets.length).toBeGreaterThan(0);
      expect(m.onglets.every(Boolean), 'chaque onglet de la barre du bas reste cliquable').toBe(true);
    }
    expect(m.cookies.every(Boolean), 'les boutons du bandeau des cookies restent cliquables').toBe(true);
    const d = await page.evaluate(debordement);
    expect(d.coupables, 'rien ne dépasse').toEqual([]);

    // Navigation : le badge suit, le bandeau ne revient pas
    if (largeur < 800) await page.locator('.barre-bas a[href="/produits"]').first().click();
    else await page.goto('/produits');
    await page.waitForURL((u) => u.pathname === '/produits');
    await expect(page.locator('.bandeau-demo')).toHaveCount(0);
    await expect(page.locator('#apercuReel')).toBeVisible();

    // Un second navigateur, anonyme : toujours la démonstration, pas de badge
    const autre = await contexte(browser, moteur, largeur, options);
    const pageAutre = await autre.newPage();
    await pageAutre.goto('/');
    await expect(pageAutre.locator('.bandeau-demo')).toHaveCount(1);
    await expect(pageAutre.locator('#apercuReel')).toHaveCount(0);
    await autre.close();

    // Arrêter depuis le badge (bandeau des cookies fermé d'abord : en mobile il passe au-dessus du badge) : retour sur la
    // même page, bandeau revenu
    if (await page.locator('#cookie-ok').isVisible()) await page.locator('#cookie-ok').click();
    await page.locator('#apercuReel button').click();
    await page.waitForURL((u) => u.pathname === '/produits');
    await expect(page.locator('.bandeau-demo')).toHaveCount(1);
    await expect(page.locator('#apercuReel')).toHaveCount(0);
    await ctx.close();
  });
}

test('Administrateur de démonstration : ni lien dans le menu, ni page (403), même avec ROLE_ADMIN hérité', async ({ browser }) => {
  const ctx = await browser.newContext(VIDE);
  const page = await ctx.newPage();
  await connecter(page, ADMIN_DEMO);
  await page.goto('/admin');
  await expect(page.locator('a[href*="mise-en-service"], a[href*="admin_mise_en_service"]')).toHaveCount(0);
  const r = await page.goto('/admin/mise-en-service');
  expect(r.status()).toBe(403);
  // Sans le bouton, un envoi à la main est refusé aussi
  const envoi = await page.request.post('/admin/mise-en-service/apercu', { form: { action: 'demarrer' } });
  expect(envoi.status()).toBe(403);
  await page.goto('/');
  await expect(page.locator('.bandeau-demo')).toHaveCount(1);
  await ctx.close();
});

test('Un autre vrai administrateur : ni lien ni page', async ({ browser }) => {
  const ctx = await browser.newContext(VIDE);
  const page = await ctx.newPage();
  await connecter(page, process.env.E2E_ADMIN_EMAIL);
  await page.goto('/admin');
  await expect(page.locator('a[href*="mise-en-service"], a[href*="admin_mise_en_service"]')).toHaveCount(0);
  expect((await page.goto('/admin/mise-en-service')).status()).toBe(403);
  await ctx.close();
});
