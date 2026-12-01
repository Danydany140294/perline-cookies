# Vérifier le site sur iPhone (Safari)

Liste à cocher pour tester le site sur un vrai iPhone, branché sur le **même Wi-Fi** que le PC. Rien n'est mis en ligne.

## 1. Ouvrir le site du PC sur l'iPhone

1. Sur le PC, trouver son adresse sur le réseau local (ligne « Adresse IPv4 », par exemple `192.168.1.104`) :

   ```powershell
   ipconfig | Select-String "IPv4"
   ```

2. Arrêter le serveur habituel du port 8000 s'il tourne (fenêtre où il tourne, Ctrl+C). Puis, dans le dossier du projet, le relancer ouvert au réseau local :

   ```powershell
   php -S 0.0.0.0:8000 -t public
   ```

3. La première fois, Windows demande d'autoriser PHP sur le réseau : cocher **« Réseaux privés »** seulement. Si rien ne s'affiche ensuite, ouvrir le port à la main (PowerShell **administrateur**, réseau privé seulement) :

   ```powershell
   New-NetFirewallRule -DisplayName "Perline (test iPhone)" -Direction Inbound -Protocol TCP -LocalPort 8000 -Profile Private -Action Allow
   ```

   Pour la retirer après les tests : `Remove-NetFirewallRule -DisplayName "Perline (test iPhone)"`.

4. Sur l'iPhone, dans Safari : `http://192.168.1.104:8000` (avec l'adresse trouvée à l'étape 1).

> **Attention** : `0.0.0.0` rend le site visible par **tous les appareils du Wi-Fi**. À faire seulement chez soi (jamais sur un Wi-Fi public), et revenir à `php -S 127.0.0.1:8000 -t public` après les tests.

> Le paiement Stripe revient à l'adresse du PC : il fonctionne. Le webhook (confirmation du paiement) doit tourner sur le PC comme d'habitude (`scripts/stripe-listen.ps1`).

## 2. Liste à cocher

Cocher dans les deux orientations (portrait, puis paysage pour les pages marquées ⟳).

### Navigation et affichage
- [ ] Accueil : la mosaïque s'affiche sans débordement ; chaque tuile s'ouvre en la touchant n'importe où ⟳
- [ ] Menu (bouton ☰) : s'ouvre, se ferme, chaque lien se touche facilement (44 px)
- [ ] Aucun zoom automatique en touchant un champ de saisie (police d'au moins 16 px)
- [ ] La barre d'adresse de Safari qui se replie ne cache ni l'en-tête ni le bouton du panier
- [ ] Encoche et barre d'accueil : rien n'est coupé en bas (bouton « Payer », pied de page)
- [ ] Pied de page : liens espacés, faciles à toucher
- [ ] Mode sombre de l'iPhone : le site reste lisible (il garde ses couleurs)
- [ ] Texte agrandi (Réglages → Luminosité → Taille du texte) : rien ne se chevauche

### Catalogue
- [ ] Liste des cookies : cartes lisibles, bouton « + » de 44 px ⟳
- [ ] Fiche d'un cookie : photos qui défilent au doigt, allergènes lisibles
- [ ] Boxes : badge « 12 cookies », composition visible ; box personnalisable : choix au doigt
- [ ] Les photos se chargent (formats AVIF/WebP pris en charge par Safari)

### Panier et paiement
- [ ] Ajout au panier : message de confirmation visible, compteur à jour
- [ ] Fenêtre du panier : s'ouvre, défile, se ferme ; « + » et « − » fonctionnent
- [ ] Paiement, étape 1 : onglets « J'ai déjà un compte » / « Je crée mon compte » ; connexion sans quitter la page
- [ ] Le clavier de l'iPhone ne cache pas le champ en cours de saisie
- [ ] Remplissage automatique (e-mail, adresse) proposé par Safari
- [ ] Case allergènes, puis « Payer » : la page Stripe s'ouvre (Apple Pay peut apparaître : ne pas l'utiliser en test)
- [ ] Carte de test `4242 4242 4242 4242`, retour sur le site : page « Merci, votre commande est bien enregistrée ! », panier vide
- [ ] « Paiement reçu » apparaît tout seul quelques secondes plus tard (webhook en marche)

### Compte
- [ ] Inscription, e-mail de confirmation (Mailpit sur le PC : http://127.0.0.1:8025), connexion
- [ ] Espace client : onglets, commandes, facture PDF qui s'ouvre dans Safari
- [ ] Adresses : ajout, modification
- [ ] Mot de passe oublié : e-mail reçu, lien qui s'ouvre

### Administration (téléphone)
- [ ] `/admin/mobile` : recherche, filtre des statuts, boutons de stock au doigt
- [ ] `/admin` : menu latéral, listes qui défilent horizontalement, mode clair et sombre

## 3. Si quelque chose ne va pas

Noter : la page, l'orientation, le modèle d'iPhone et la version d'iOS (Réglages → Général → Informations), et faire une capture (bouton latéral + volume haut).
