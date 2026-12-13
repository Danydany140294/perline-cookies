// Aides communes aux scénarios.
import { expect } from '@playwright/test';
import { lignes, valeur } from './db.js';

const XHR = { 'X-Requested-With': 'XMLHttpRequest' };

/** Jeton anti-CSRF des actions du panier et du paiement (comme panier.js) : en-tête X-CSRF-TOKEN à ajouter aux POST. */
export async function jeton(request, base = '') {
  const r = await request.get(`${base}/panier/jeton`);
  return { 'X-CSRF-TOKEN': (await r.json()).token };
}

export async function ajouterCookie(request, id, quantite = 1) {
  const r = await request.post(`/panier/ajouter-produit/${id}`, { form: { quantite: String(quantite) }, headers: { ...XHR, ...(await jeton(request)) } });
  return { statut: r.status(), json: await r.json() };
}

export async function ajouterBox(request, id, quantite = 1) {
  const r = await request.post(`/panier/ajouter-box/${id}`, { form: { quantite: String(quantite) }, headers: { ...XHR, ...(await jeton(request)) } });
  return { statut: r.status(), json: await r.json() };
}

/** @param cookies ex. { 1: 6, 2: 6 } (id du cookie -> quantité) */
export async function ajouterBoxPerso(request, cookies, taille) {
  const donnees = { cookies: Object.fromEntries(Object.entries(cookies).map(([id, q]) => [`produit_${id}`, q])), taille };
  const r = await request.post('/panier/ajouter-box-personnalisable', { data: donnees, headers: await jeton(request) });
  return { statut: r.status(), json: await r.json() };
}

export function quantiteEnPanier(produitId) {
  return Number(valeur(`SELECT COALESCE(SUM(quantite),0) FROM ligne_panier WHERE produit_id = ${produitId}`));
}

export function stock(produitId) {
  return Number(valeur(`SELECT stock FROM produit WHERE id = ${produitId}`));
}

export function nombreDeCommandes(statut = null) {
  return Number(valeur(`SELECT COUNT(*) FROM commande ${statut ? `WHERE statut = '${statut}'` : ''}`));
}

/** La commande la plus récente : { id, statut, total, session, numero, mode } (frais : voir fraisDe) */
export function derniereCommande() {
  const l = lignes('SELECT id, statut, total_ttc, stripe_session_id, numero_commande, mode_livraison FROM commande ORDER BY id DESC LIMIT 1');
  if (!l.length) return null;
  const [id, statut, total, session, numero, mode] = l[0];
  return { id: Number(id), statut, total: Number(total), session: session === 'NULL' ? null : session, numero, mode };
}

/** La commande créée par le dernier clic : identifiant au-delà de idAvant ET session Stripe déjà enregistrée (une seule requête, aucune course). */
export function commandeCreeeApres(idAvant) {
  const l = lignes(`SELECT id, statut, total_ttc, stripe_session_id, numero_commande, mode_livraison FROM commande WHERE id > ${Number(idAvant)} AND stripe_session_id IS NOT NULL ORDER BY id DESC LIMIT 1`);
  if (!l.length) return null;
  const [id, statut, total, session, numero, mode] = l[0];
  return { id: Number(id), statut, total: Number(total), session, numero, mode };
}

export function commande(id) {
  const l = lignes(`SELECT id, statut, total_ttc, stripe_session_id, numero_commande, mode_livraison FROM commande WHERE id = ${id}`);
  if (!l.length) return null;
  const [i, statut, total, session, numero, mode] = l[0];
  return { id: Number(i), statut, total: Number(total), session: session === 'NULL' ? null : session, numero, mode };
}

/** Écoute les fenêtres natives (alert, confirm...) : un scénario doit prouver qu'il n'y en a aucune. */
export function surveillerFenetresNatives(page) {
  const messages = [];
  page.on('dialog', async (d) => { messages.push(d.message()); await d.dismiss(); });
  return messages;
}

export function bandeau(page) {
  return page.locator('[role="alert"]');
}

/**
 * Clic sur « Payer » en retrait (ou livraison) : le site crée la commande « En attente » et la session Stripe
 * (appel réel à l'API Stripe en mode test), puis le navigateur est redirigé vers Stripe : on COUPE cette
 * redirection (aucune saisie sur la page Stripe). Renvoie la commande créée, ou null si le paiement est refusé.
 */
export async function cliquerSurPayer(page, mode = 'retrait', { naviguer = true } = {}) {
  // La page hébergée par Stripe est REMPLACÉE par une page vide : aucune saisie ne se fait chez Stripe
  await page.route(/checkout\.stripe\.com/, (route) => route.fulfill({ status: 200, contentType: 'text/html', body: '<html><body>Page Stripe simulée</body></html>' }));
  if (naviguer) await page.goto('/paiement'); // naviguer = false : la page de paiement est déjà ouverte (sélection faite à la main)
  await page.check(`input[name="mode"][value="${mode}"]`);
  await page.waitForLoadState('networkidle'); // l'adresse par défaut est enregistrée en session par un appel asynchrone
  // Plus grand identifiant AVANT le clic : la nouvelle commande sera forcément au-delà (une seule requête, aucune course)
  const idAvant = Number(valeur('SELECT COALESCE(MAX(id), 0) FROM commande'));
  const alertesAvant = await bandeau(page).count(); // un message déjà affiché (flash d'une action précédente) n'est pas un refus
  // Étapes en accordéon : on passe à l'étape « Paiement » pour faire apparaître le bouton
  const versPaiement = page.locator('.pay-etape[data-etape="2"] [data-suivant="3"]');
  if (await versPaiement.isVisible()) await versPaiement.click();
  if (await page.locator('#caseAllerg').count()) await page.check('#caseAllerg'); // case obligatoire (allergènes vérifiés)
  await page.click('#checkout-btn');

  // Attend soit la commande avec sa session Stripe, soit un bandeau de refus
  for (let i = 0; i < 60; i++) {
    const c = commandeCreeeApres(idAvant);
    if (c) {
      // Stripe.js redirige ensuite le navigateur : on attend que cette redirection (vers la page simulée) soit terminée,
      // sinon elle viendrait interrompre la navigation suivante du scénario.
      await page.waitForURL(/checkout\.stripe\.com/, { timeout: 20_000 }).catch(() => {});
      return c;
    }
    if ((await bandeau(page).count()) > alertesAvant) return null;
    await page.waitForTimeout(500);
  }
  throw new Error('Ni commande ni message de refus après le clic sur Payer.');
}

/** E-mails reçus. Par défaut SANS les alertes envoyées à l'administration (« [Alerte] ... ») : elles ne sont pas des e-mails du client. */
export async function emails({ avecAlertes = false } = {}) {
  const r = await fetch(`${process.env.E2E_MAILPIT_API}/api/v1/messages`);
  const liste = (await r.json()).messages ?? [];
  return avecAlertes ? liste : liste.filter((m) => !String(m.Subject).startsWith('[Alerte]'));
}

export async function viderEmails() {
  await fetch(`${process.env.E2E_MAILPIT_API}/api/v1/messages`, { method: 'DELETE' });
}

export { expect };

/** Valeur d'une colonne de la commande (texte ; 'NULL' devient null). */
export function colonneCommande(id, colonne) {
  const v = valeur(`SELECT ${colonne} FROM commande WHERE id = ${id}`);
  return v === 'NULL' ? null : v;
}


/** Date « AAAA-MM-JJ » en heure de Paris, décalée de n jours (0 = aujourd'hui, 1 = demain, -1 = hier). */
export function jourParis(decalage = 0) {
  return new Date(Date.now() + decalage * 86_400_000).toLocaleDateString('sv-SE', { timeZone: 'Europe/Paris' });
}