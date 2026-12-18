// Accueil : « Notre histoire » (repères aux vraies valeurs), fabrication (étapes, vidéo) et FAQ (accordéon, visible sur mobile).
import { test } from '@playwright/test';
import { reinitialiser } from '../lib/etat.js';
import { valeur } from '../lib/db.js';
import { expect } from '../lib/aide.js';

test.beforeEach(() => reinitialiser());

// valeurs attendues, lues dans la base jetable (saveurs affichées, boxes actives) et dans la FAQ (délai de la configuration)
function attendus() {
  const saveurs = valeur(`SELECT COUNT(*) FROM produit WHERE is_active = 1
    AND (disponible_du IS NULL OR disponible_du <= CURDATE()) AND (disponible_jusqu_au IS NULL OR disponible_jusqu_au >= CURDATE())`);
  const boxes = Number(valeur(`SELECT COUNT(*) FROM box WHERE is_active = 1 AND type = 'fixe'`))
    + Math.min(1, Number(valeur(`SELECT COUNT(*) FROM box WHERE is_active = 1 AND type = 'personnalisable'`)));
  return { saveurs: String(saveurs), boxes: String(boxes) };
}

test('ordinateur : les repères comptent jusqu\'à leurs vraies valeurs, les étapes apparaissent, la vidéo a son affiche', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();
  await page.goto('/');
  const { saveurs, boxes } = attendus();
  const delai = (await page.locator('#faq .faq details').first().textContent()).match(/sous (\d+) jour/)[1];
  const chiffres = page.locator('#histoire .repere__chiffre');
  await expect(chiffres).toHaveCount(3);
  // même nombre de saveurs que la tuile du haut de page (même source)
  await expect(page.locator('.tuile__chiffre')).toHaveText(saveurs);
  // avant l'arrivée dans l'écran, le script part de 0 ; la vraie valeur reste dans data-compteur
  await expect(chiffres.first()).toHaveText('0');
  await page.locator('#histoire .reperes').scrollIntoViewIfNeeded();
  await expect(chiffres).toHaveText([saveurs, boxes, delai]);
  await expect(page.locator('#histoire .repere--mot')).toContainText('Fabrication artisanale en France');
  await expect(page.locator('#histoire .recit__photo')).toBeVisible();
  await expect(page.locator('#histoire .pepite')).toHaveCount(3);

  const etapes = page.locator('#fabrication .cuisine__etapes');
  await expect(etapes.locator('li b')).toHaveText(['Pétrir', 'Cuire', 'Emballer', 'Expédier']);
  await expect(etapes.locator('.cuisine__txt')).toHaveText(['Pâte pétrie à la main.', 'Cuisson au four, en petites fournées.', 'Chaque cookie trouve sa place dans la box.', /^Préparée sous \d+ jours? ouvrés?, expédiée le .+\.$/]);
  await expect(page.locator('#fabrication .eyebrow')).toHaveText('En cuisine');
  await expect(page.locator('.footer-tagline')).toHaveText('On les fait comme on les aime.');
  await etapes.scrollIntoViewIfNeeded();
  await expect(etapes).toHaveClass(/est-vu/);
  await expect.poll(() => etapes.locator('li').last().evaluate((li) => getComputedStyle(li).opacity)).toBe('1');
  await expect(page.locator('#fabrication video')).toHaveAttribute('poster', /fabrication-affiche\.webp/);
  // la vidéo est entière (16:9, sans recadrage ni zoom) et centrée verticalement sur tout le bloc de gauche,
  // du petit titre « En cuisine » au bas des cartes ; bords fondus sur 10 px (masque, pas de flou), sans ombre
  const cadre = await page.locator('#fabrication .cuisine__video').boundingBox();
  const bloc = await etapes.boundingBox();
  const petitTitre = await page.locator('#fabrication .eyebrow').boundingBox();
  expect(Math.abs(cadre.width / cadre.height - 16 / 9)).toBeLessThan(0.01);
  expect(Math.abs((cadre.y - petitTitre.y) - (bloc.y + bloc.height - cadre.y - cadre.height))).toBeLessThan(1);
  const style = await page.locator('#fabrication .cuisine__video').evaluate((e) => { const c = getComputedStyle(e), v = getComputedStyle(e.querySelector('video')); return { flou: c.filter, ombre: c.boxShadow, masque: c.maskImage || c.webkitMaskImage, ajustement: v.objectFit, zoom: v.transform }; });
  expect(style.ombre).toBe('none');
  expect(style.flou).toBe('none');
  expect(style.masque).toContain('10px');
  expect(style.ajustement).not.toBe('cover');
  expect(style.zoom).toBe('none');
  // FAQ : les 4 questions, le lien et l'encart contact
  await expect(page.locator('#faq .faq details')).toHaveCount(4);
  for (const d of await page.locator('#faq .faq details').all()) { await expect(d).toBeVisible(); }
  // FAQ discrète et compacte : encart contact sur une ligne, section d'environ 460 px
  expect((await page.locator('#faq .encart-contact').boundingBox()).height).toBeLessThan(70);
  expect((await page.locator('#faq').boundingBox()).height).toBeLessThan(520);
  await ctx.close();
});

test('mobile (393 px) : photo masquée, repères en pastilles, 3 questions visibles, lien et encart contact', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 393, height: 852 }, hasTouch: true });
  const page = await ctx.newPage();
  await page.goto('/');
  const { saveurs, boxes } = attendus();
  await expect(page.locator('#histoire .recit__photo')).toBeHidden();
  await page.locator('#histoire .reperes').scrollIntoViewIfNeeded();
  await expect(page.locator('#histoire .repere__chiffre')).toHaveText([saveurs, boxes, /\d+/]);
  // pastilles : sur une ou deux lignes, jamais plus larges que l'écran
  const largeurs = await page.locator('#histoire .repere').evaluateAll((l) => l.map((e) => e.getBoundingClientRect().right));
  for (const droite of largeurs) { expect(droite).toBeLessThanOrEqual(393); }

  const questions = page.locator('#faq .faq details');
  await expect(questions).toHaveCount(4);
  for (const n of [0, 1, 2]) { await expect(questions.nth(n)).toBeVisible(); }
  await expect(questions.nth(3)).toBeHidden();
  const lien = page.locator('#faq .faq-accueil__lien a');
  await expect(lien).toBeVisible();
  await expect(lien).toHaveText('Voir toutes les questions');
  await expect(lien).toHaveAttribute('href', '/faq');
  const encart = page.locator('#faq .encart-contact');
  await expect(encart).toBeVisible();
  await expect(encart).toContainText('Une autre question');
  await expect(encart.locator('a')).toHaveAttribute('href', '/contact');
  // zones tactiles d'au moins 44 px : questions, lien, bouton de l'encart
  for (const el of [questions.nth(0).locator('summary'), lien, encart.locator('a')]) {
    expect((await el.boundingBox()).height).toBeGreaterThanOrEqual(44);
  }
  // section compacte (environ 410 px à 393 px de large)
  expect((await page.locator('#faq').boundingBox()).height).toBeLessThan(470);
  // aucun débordement horizontal
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(393);
  await ctx.close();
});

test('FAQ en accordéon : une question ouverte à la fois, la réponse se lit, un second clic referme', async ({ page }) => {
  await page.goto('/');
  const questions = page.locator('#faq .faq details');
  const [q1, q2] = [questions.nth(0), questions.nth(1)];
  await q1.locator('summary').click();
  await expect(q1).toHaveAttribute('open', '');
  await expect(q1.locator('div')).toBeVisible();
  await expect(q1.locator('div')).toContainText('jours ouvrés');
  await q2.locator('summary').click();
  await expect(q2).toHaveAttribute('open', '');
  await expect(q1).not.toHaveAttribute('open', '');
  await q2.locator('summary').click();
  await expect(q2).not.toHaveAttribute('open', '');
  // au clavier aussi
  await q1.locator('summary').focus();
  await page.keyboard.press('Enter');
  await expect(q1).toHaveAttribute('open', '');
});

test('mouvement réduit : valeurs finales tout de suite, étapes visibles, pépites immobiles, vidéo jamais chargée d\'office', async ({ browser }) => {
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
  const page = await ctx.newPage();
  await page.goto('/');
  const { saveurs, boxes } = attendus();
  await expect(page.locator('#histoire .repere__chiffre')).toHaveText([saveurs, boxes, /\d+/]);
  await expect(page.locator('#fabrication .cuisine__etapes')).not.toHaveClass(/en-attente/);
  expect(await page.locator('#fabrication .cuisine__etapes li').last().evaluate((li) => getComputedStyle(li).opacity)).toBe('1');
  expect(await page.locator('#histoire .pepite').first().evaluate((p) => getComputedStyle(p).animationName)).toBe('none');
  const video = page.locator('#fabrication video');
  await video.scrollIntoViewIfNeeded();
  // vidéo incrustée : pas la barre du navigateur (elle tomberait dans le fondu), un bouton « Lire la vidéo » dans la zone nette
  await expect(video).toHaveJSProperty('controls', false);
  const lire = page.locator('#fabrication .cuisine__lecture');
  await expect(lire).toBeVisible();
  await expect(lire).toHaveText('Lire la vidéo');
  expect((await lire.boundingBox()).height).toBeGreaterThanOrEqual(44);
  expect(await video.getAttribute('src')).toBeNull();
  await ctx.close();
});
