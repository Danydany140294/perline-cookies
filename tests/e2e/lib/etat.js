import { rmSync } from 'node:fs';
// Remet la base de test dans un état CONNU avant chaque scénario.
import { executerSql } from './db.js';

export const COOKIE = { pistache: 1, peche: 2, noisette: 3, macadamia: 4, fruitsRouges: 5, cookiesCream: 6 };
export const BOX = { gourmande: 1, decouverte: 2, surprise: 3, personnalisable: 4, prestige: 5 };

export function reinitialiser() {
  // Les PDF de factures des tests précédents sont supprimés avec les lignes de la table facture (même numérotation depuis 1)
  if (process.env.E2E_FACTURES_DIR) rmSync(process.env.E2E_FACTURES_DIR, { recursive: true, force: true });
  executerSql(`
    SET FOREIGN_KEY_CHECKS=0;
    DELETE FROM facture; DELETE FROM facture_compteur; DELETE FROM journal_admin; DELETE FROM parametre_boutique;
    DELETE FROM composition_box_personnalisable; DELETE FROM ligne_commande; DELETE FROM commande;
    DELETE FROM composition_panier_personnalisable; DELETE FROM ligne_panier; DELETE FROM panier;
    SET FOREIGN_KEY_CHECKS=1;
    UPDATE produit SET stock = 50, is_active = 1, seuil_alerte = NULL, alerte_stock_envoyee = 0;
    UPDATE produit SET nouveaute_jusqu_au = NULL, edition_limitee = 0, disponible_du = NULL, disponible_jusqu_au = NULL;
    UPDATE box SET is_active = 1;
    UPDATE produit SET allergenes = '["gluten","oeufs","lait","fruits_a_coque"]' WHERE id IN (1,3,4); UPDATE produit SET allergenes = '["gluten","oeufs","lait"]' WHERE id IN (2,5); UPDATE produit SET allergenes = '["gluten","oeufs","lait","soja"]' WHERE id = 6;
    CREATE TABLE IF NOT EXISTS e2e_fiche_fixtures AS SELECT id, ingredients, conservation FROM produit;
    UPDATE produit p JOIN e2e_fiche_fixtures f ON f.id = p.id SET p.ingredients = f.ingredients, p.conservation = f.conservation, p.poids_grammes = NULL, p.conseils = NULL;
  UPDATE box SET taux_tva = 5.50; UPDATE produit SET taux_tva = 5.50;
    UPDATE box SET prix6 = 12.99, prix12 = 19.99, prix24 = 29.99 WHERE id = ${BOX.personnalisable};
    UPDATE box_composition SET quantite = 1;
    UPDATE box_composition SET quantite = 2 WHERE box_id = ${BOX.gourmande} AND produit_id = ${COOKIE.macadamia};
    DELETE FROM adresse WHERE user_id = (SELECT id FROM user WHERE email = 'autre@perline.test');
    DELETE FROM user WHERE email = 'autre@perline.test' OR email LIKE 'anonyme-%@anonymise.invalid';
    DELETE FROM adresse WHERE user_id = (SELECT id FROM user WHERE email = 'e2e@perline.test');
    INSERT INTO adresse (user_id, nom, rue, complement, code_postal, ville, pays, par_defaut, created_at, telephone)
      SELECT id, 'Domicile', '12 rue des Tests', 'Bat. B', '34000', 'Montpellier', 'France', 1, NOW(), '06 12 34 56 78' FROM user WHERE email = 'e2e@perline.test';
  `);
}

/** Deuxième client (même mot de passe que le client de test) pour les tests d'accès croisés ; supprimé à chaque réinitialisation. */
export function creerAutreClient() {
  executerSql(`INSERT INTO user (email, roles, password, nom, prenom, points_fidelite, date_inscription)
    SELECT 'autre@perline.test', '["ROLE_USER"]', password, 'Autre', 'Client', 0, NOW() FROM user WHERE email = 'e2e@perline.test'`);
}
