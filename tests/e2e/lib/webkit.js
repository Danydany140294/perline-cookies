// Tests « iPhone » sur WebKit, le moteur de Safari (Playwright), sans rien télécharger pendant les tests.
// On prend le WebKit de la version de Playwright installée ; s'il manque, le plus récent déjà présent sur la machine
// (même dossier ms-playwright). Sans aucun WebKit, les tests concernés sont ignorés avec un message clair.
import { test as base } from '@playwright/test';
import { webkit } from 'playwright-core';
import { existsSync, readdirSync } from 'node:fs';
import path from 'node:path';

function executableWebKit() {
  const prevu = webkit.executablePath();
  if (existsSync(prevu)) return prevu;
  const morceaux = prevu.split(path.sep);
  const i = morceaux.findIndex((m) => /^webkit-\d+$/.test(m));
  if (i < 0) return null;
  const racine = morceaux.slice(0, i).join(path.sep), reste = morceaux.slice(i + 1).join(path.sep);
  const autres = existsSync(racine) ? readdirSync(racine).filter((d) => /^webkit-\d+$/.test(d)).sort((a, b) => Number(b.slice(7)) - Number(a.slice(7))) : [];
  const trouve = autres.map((d) => path.join(racine, d, reste)).find((p) => existsSync(p));
  return trouve ?? null;
}

export const EXECUTABLE_WEBKIT = executableWebKit();

// Comme un iPhone : écran tactile, densité 3, agent Safari (la largeur est fixée par chaque test : 393 ou 360 px)
export const IPHONE = {
  isMobile: true, hasTouch: true, deviceScaleFactor: 3,
  userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
};

export const test = base.extend({
  // channel « chrome » vient de la configuration commune : il est retiré pour WebKit
  browser: [async ({}, use) => {
    const navigateur = await webkit.launch({ channel: undefined, executablePath: EXECUTABLE_WEBKIT ?? undefined });
    await use(navigateur);
    await navigateur.close();
  }, { scope: 'worker' }],
});

// À appeler en tête de chaque fichier de tests WebKit : test.skip(...SANS_WEBKIT)
export const SANS_WEBKIT = [!EXECUTABLE_WEBKIT, 'WebKit de Playwright absent : npx playwright install webkit'];

// Contexte WebKit « iPhone » ouvert depuis un test Chrome (même application, même session de test) : un même scénario est
// ainsi vérifié dans les deux moteurs. À fermer par ctx.close() (le navigateur se ferme avec lui).
export async function contexteWebKit(largeur, options = {}) {
  const projet = base.info().project.use;
  const navigateur = await webkit.launch({ channel: undefined, executablePath: EXECUTABLE_WEBKIT ?? undefined });
  const ctx = await navigateur.newContext({ ...IPHONE, viewport: { width: largeur, height: 852 }, baseURL: projet.baseURL, storageState: projet.storageState, locale: projet.locale, ...options });
  ctx.on('close', () => navigateur.close());
  return ctx;
}

// Chrome (fixture browser) ou WebKit, à la largeur voulue
export function contexte(browser, moteur, largeur, options = {}) {
  return moteur === 'WebKit' ? contexteWebKit(largeur, options) : browser.newContext({ viewport: { width: largeur, height: largeur > 800 ? 900 : 852 }, ...options });
}
