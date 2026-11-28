// Lot 8 : FAQ éditable. La table est vide au départ (aucun texte inventé) ; une question n'est visible que si elle est publiée.
import { test } from '@playwright/test';
import { reinitialiser } from '../lib/etat.js';
import { executerSql, valeur } from '../lib/db.js';
import { expect } from '../lib/aide.js';

test.use({ storageState: { cookies: [], origins: [] } });
test.beforeEach(() => { reinitialiser(); executerSql('DELETE FROM faq_entree'); });

async function connecterAdmin(page) {
  await page.goto('/login');
  await page.fill('input[name="email"]', 'admin@perline.test');
  await page.fill('input[name="password"]', process.env.E2E_ADMIN_MDP);
  await page.press('input[name="password"]', 'Enter');
  await page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 15_000 });
}

test('table vide : la page FAQ annonce qu\'elle arrive bientôt, sans texte inventé', async ({ page }) => {
  expect(valeur('SELECT COUNT(*) FROM faq_entree')).toBe('0');
  await page.goto('/faq');
  await expect(page.locator('#faq-vide')).toContainText('La FAQ arrive bientôt');
  await expect(page.locator('details')).toHaveCount(0);
});

test('seules les entrées publiées apparaissent, par rubrique et dans l\'ordre ; le HTML saisi est neutralisé', async ({ page }) => {
  executerSql(`INSERT INTO faq_entree (rubrique, question, reponse, ordre, publiee, relue_par_la_patissiere, date_modification) VALUES
    ('livraison', 'Question B', 'Réponse B', 2, 1, 0, NOW()),
    ('livraison', 'Question A', 'Ligne 1\nLigne 2', 1, 1, 1, NOW()),
    ('allergenes', '<script>window.__xss=1</script>Question piège', '<img src=x onerror="window.__xss=2">Réponse', 1, 1, 0, NOW()),
    ('paiement', 'Brouillon invisible', 'Non publiée', 1, 0, 0, NOW())`);
  await page.goto('/faq');
  await expect(page.locator('details')).toHaveCount(3);
  await expect(page.locator('body')).not.toContainText('Brouillon invisible');
  // rubriques dans l'ordre du site : livraison avant allergènes
  const titres = await page.locator('.faq-page h2').allTextContents();
  expect(titres).toEqual(['Livraison', 'Allergènes']);
  // à l'intérieur d'une rubrique : l'ordre saisi
  const questions = await page.locator('#livraison details summary').allTextContents(); // phase 5 : chaque rubrique est une section
  expect(questions.slice(0, 2).map((t) => t.trim())).toEqual(['Question A', 'Question B']);
  // aucun script ni attribut d'événement exécuté
  expect(await page.evaluate(() => window.__xss)).toBeUndefined();
  await expect(page.locator('.faq-page img')).toHaveCount(0);
});

test('les liens d\'une réponse sont visibles : soulignés et en couleur d\'accent', async ({ page }) => {
  executerSql(`INSERT INTO faq_entree (rubrique, question, reponse, ordre, publiee, relue_par_la_patissiere, date_modification) VALUES
    ('livraison', 'Question lien', 'Voir [notre page contact](/contact) pour en savoir plus.', 1, 1, 0, NOW())`);
  await page.goto('/faq');
  await page.locator('summary').first().click();
  const style = await page.locator('details a[href="/contact"]').evaluate((a) => ({ ligne: getComputedStyle(a).textDecorationLine, couleur: getComputedStyle(a).color, texte: getComputedStyle(a.parentElement).color }));
  expect(style.ligne).toContain('underline');
  expect(style.couleur).toBe('rgb(194, 37, 92)');
  expect(style.couleur).not.toBe(style.texte);
});

test('l\'administration crée une question non publiée, puis la publie', async ({ page }) => {
  await connecterAdmin(page);
  await page.goto('/admin/faq-entree/new');
  await page.getByLabel('Question', { exact: true }).fill('Combien de temps se conservent les cookies ?');
  await page.getByLabel('Réponse').fill('Réponse à valider par la pâtissière.');
  await page.locator('.action-saveAndReturn').first().click();
  await page.waitForLoadState('networkidle');
  expect(valeur('SELECT publiee FROM faq_entree')).toBe('0');
  await page.goto('/faq');
  await expect(page.locator('details')).toHaveCount(0);

  const id = valeur('SELECT id FROM faq_entree');
  await page.goto(`/admin/faq-entree/${id}/edit`);
  await page.getByLabel('Publiée').check();
  await page.locator('.action-saveAndReturn').first().click();
  await page.waitForLoadState('networkidle');
  await page.goto('/faq');
  await expect(page.locator('details')).toHaveCount(1);
  await expect(page.locator('summary')).toContainText('Combien de temps se conservent les cookies ?');
});

test('question et réponse sont obligatoires dans l\'administration', async ({ page }) => {
  await connecterAdmin(page);
  await page.goto('/admin/faq-entree/new');
  await page.evaluate(() => document.querySelectorAll('form').forEach((f) => { f.noValidate = true; })); // on teste la validation du SERVEUR
  await page.locator('.action-saveAndReturn').first().click();
  await expect(page.locator('body')).toContainText('La question est obligatoire');
  expect(valeur('SELECT COUNT(*) FROM faq_entree')).toBe('0');
});
