/* Panier du site (aucune bibliothèque) :
   - compteur et montant de la barre, lus sur /panier/api ;
   - fenêtre du panier (#panierComplet) : lignes, quantités (sans toast), retrait (toast), totaux et livraison offerte
     calculés par le serveur ; un refus (stock, box indisponible) est expliqué par un message persistant ;
   - ajout au panier des formulaires [data-ajout] sans recharger la page (le formulaire marche aussi sans JavaScript).
   API gardée pour les tests et les autres scripts : window.panierModal.open() / close() / updateQuantity(id, type, delta) /
   removeItem(id, type), window.openModalPanier(), window.closeModalPanier(), window.perlineRafraichirPanier(). */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var base = (window.PANIER_PATHS && window.PANIER_PATHS.apiBase) || '/panier';
  var uploads = (window.PANIER_PATHS && window.PANIER_PATHS.uploadsBase) || '/uploads/';
  var dlg = document.getElementById('panierComplet');
  var ICONES = {
    retrait: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>',
    plus: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    corbeille: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/></svg>'
  };
  function euros(n) { return (Number(n) || 0).toFixed(2).replace('.', ',') + ' €'; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function message(texte, type) { if (window.afficherBandeau) { window.afficherBandeau(texte, type || 'error'); } }

  function lire() {
    var lecture = fetch(base + '/api', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
    if (window.perlineSuivre) { window.perlineSuivre(lecture); }
    return lecture
      .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); });
  }
  /* Jeton anti-CSRF des actions du panier et du paiement : demandé au serveur juste avant la première action (les pages
     publiques n'ouvrent pas de session), puis envoyé dans l'en-tête X-CSRF-TOKEN. Un refus 403 (session expirée,
     reconnexion) redemande un jeton et renvoie la requête une fois. Utilisé aussi par box.js et paiement.js. */
  var jeton = null;
  window.perlineJeton = function (nouveau) {
    if (!jeton || nouveau) {
      jeton = fetch(base + '/jeton', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (d) { return (d && d.token) || ''; })
        .catch(function () { jeton = null; return ''; });
    }
    return jeton;
  };
  window.perlinePoster = function (url, options) {
    var essai = function (nouveau) {
      return window.perlineJeton(nouveau).then(function (t) {
        var o = Object.assign({ method: 'POST', credentials: 'same-origin' }, options || {});
        o.headers = Object.assign({}, (options && options.headers) || {}, { 'X-CSRF-TOKEN': t });
        return fetch(url, o);
      });
    };
    return essai(false).then(function (r) { return r.status === 403 ? essai(true) : r; });
  };

  function envoyer(chemin, donnees) {
    return window.perlinePoster(base + chemin, { headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(donnees) })
      .then(function (r) { return r.json().catch(function () { return { success: false }; }); });
  }

  /* ---------- Compteur de la barre ---------- */
  function compteur(d) { if (d && d.success && window.perlineCompteur) { window.perlineCompteur(d.nombre_articles || 0, d.total || 0); } }
  window.perlineRafraichirPanier = function () {
    return lire().then(function (d) { compteur(d); rendre(d); return d; }).catch(function () { if (page) { afficher('erreur', page); } return null; });
  };

  /* ---------- Fenêtre du panier ---------- */
  function photo(l) {
    if (!l.image) { return '<span class="mp-photo-vide" aria-hidden="true"></span>'; }
    var dossier = /^Box/.test(l.type || '') ? 'boxs/' : 'produits/';
    // Seules les variantes sont publiques (jamais l'original) : la plus petite, en WebP
    var variante = String(l.image).replace(/\.[a-z0-9]+$/i, '') + '-320.webp';
    return '<img src="' + esc(uploads + dossier + variante) + '" alt="" width="72" height="72" loading="lazy" decoding="async" onerror="this.style.visibility=\'hidden\'">';
  }
  function ligne(l) {
    var perso = /Personnalis/.test(l.type || '');
    var compo = (l.composition || []).map(function (c) { return esc(c.quantite + ' × ' + c.nom); }).join(', ');
    return '<li class="mp-ligne cart-row" data-id="' + esc(l.id) + '" data-type="' + esc(l.type) + '" data-nom="' + esc(l.nom) + '">' + photo(l) +
      '<div class="mp-ligne__infos"><strong>' + esc(l.nom) + '</strong><span class="mp-pu">' + euros(l.prix_unitaire) + ' l\'unité</span>' +
      (compo ? '<span class="mp-pu">' + compo + '</span>' : '') +
      '<p class="mp-msg" hidden></p><div class="mp-ligne__actions">' +
      (perso ? '<span class="mp-pu">Quantité : 1</span>' :
        '<div class="quantite" role="group" aria-label="Quantité de ' + esc(l.nom) + '"><button type="button" data-m="-1" aria-label="Diminuer la quantité de ' + esc(l.nom) + '"' + (l.quantite <= 1 ? ' disabled' : '') + '>' + ICONES.retrait + '</button><output>' + esc(l.quantite) + '</output><button type="button" data-m="1" aria-label="Augmenter la quantité de ' + esc(l.nom) + '">' + ICONES.plus + '</button></div>') +
      '<button class="mp-retirer" type="button" data-retirer>' + ICONES.corbeille + 'Retirer</button></div></div>' +
      '<strong class="mp-total-ligne">' + euros(l.sous_total) + '</strong></li>';
  }
  /* Zones d'affichage : la fenêtre du panier, et la page « panier en pleine page » (mêmes repères data-mp) */
  var page = document.querySelector('[data-panier-page]');
  var zones = [dlg, page].filter(Boolean);
  function q(z, nom) { return z.querySelector('[data-mp="' + nom + '"]'); }
  function afficher(etat, z) {
    (z ? [z] : zones).forEach(function (zz) { ['chargement', 'corps', 'vide', 'erreur'].forEach(function (n) { var e = q(zz, n); if (e) { e.hidden = n !== etat; } }); });
  }
  function rendre(d) { zones.forEach(function (z) { if (z === dlg && !dlg.open) { return; } rendreDans(z, d); }); }
  function rendreDans(z, d) {
    if (!d || !d.success) { afficher('erreur', z); return; }
    var lignes = d.items || [];
    var nb = d.nombre_articles || 0;
    var nbz = q(z, 'nb'); if (nbz) { nbz.textContent = nb ? '(' + nb + (nb > 1 ? ' articles' : ' article') + ')' : ''; }
    if (!lignes.length) { afficher('vide', z); return; }
    q(z, 'lignes').innerHTML = lignes.map(ligne).join('');
    var sous = Number(d.total) || 0, frais = Number(d.frais_livraison) || 0, seuil = Number(d.seuil_gratuite) || 0;
    q(z, 'sous').textContent = euros(sous);
    q(z, 'livr').textContent = frais === 0 && sous > 0 ? 'Offerte' : 'dès ' + euros(frais);
    q(z, 'total').textContent = euros(d.total_ttc !== undefined ? d.total_ttc : sous + frais);
    var bloc = $('[data-livraison-mp]', z);
    if (seuil > 0) {
      var atteinte = sous >= seuil;
      bloc.hidden = false;
      bloc.classList.toggle('is-atteinte', atteinte);
      $('.livraison-offerte__texte', bloc).innerHTML = atteinte ? '<strong>Livraison offerte ✓</strong>' : '<span>Plus que <strong>' + euros(seuil - sous) + '</strong> pour la livraison offerte</span>';
      $('.livraison-offerte__jauge', bloc).style.width = Math.min(100, Math.round(sous / seuil * 100)) + '%';
      var piste = $('.livraison-offerte__piste', bloc); piste.setAttribute('aria-valuemax', seuil.toFixed(2)); piste.setAttribute('aria-valuenow', Math.min(sous, seuil).toFixed(2));
    } else { bloc.hidden = true; }
    var est = q(z, 'estimation');
    est.textContent = d.livraison_estimee || ''; est.hidden = !d.livraison_estimee;
    afficher('corps', z);
  }
  function ouvrir() {
    if (!dlg) { window.location.href = base; return Promise.resolve(); }
    if (!dlg.open) { dlg.showModal(); }
    if (!q(dlg, 'lignes').children.length) { afficher('chargement', dlg); }
    return lire().then(function (d) { compteur(d); rendre(d); }).catch(function () { rendre(null); });
  }
  function fermer() { if (dlg && dlg.open) { dlg.close(); } }

  function changer(id, type, delta) {
    return envoyer('/update-quantity', { id: id, type: type, change: delta }).then(function (r) {
      if (!r || !r.success) {
        var texte = (r && r.message) || 'Modification impossible pour le moment. Réessayez.';
        zones.forEach(function (z) { var l = z.querySelector('.mp-ligne[data-id="' + String(id).replace(/"/g, '') + '"] .mp-msg'); if (l) { l.textContent = texte; l.hidden = false; l.setAttribute('role', 'alert'); } });
        message(texte, 'error');
      }
      return window.perlineRafraichirPanier();
    });
  }
  function retirer(id, type, nom) {
    return envoyer('/remove', { id: id, type: type }).then(function (r) {
      if (r && r.success) { if (window.perlineToast) { window.perlineToast('retrait', nom || 'Article', 'retiré du panier'); } }
      else { message((r && r.message) || 'Suppression impossible pour le moment. Réessayez.', 'error'); }
      return window.perlineRafraichirPanier();
    });
  }

  zones.forEach(function (z) {
    z.addEventListener('click', function (e) {
      if (z === dlg && (e.target === dlg || e.target.closest('[data-ferme-panier-complet]'))) { fermer(); return; }
      if (e.target.closest('[data-recharger-panier]')) { if (z === dlg) { ouvrir(); } else { window.perlineRafraichirPanier(); } return; }
      var l = e.target.closest('.mp-ligne[data-id]'); if (!l) { return; }
      var m = e.target.closest('[data-m]');
      if (m && !m.disabled) { m.disabled = true; changer(l.dataset.id, l.dataset.type, parseInt(m.dataset.m, 10)); return; }
      var r = e.target.closest('[data-retirer]');
      if (r) { r.disabled = true; retirer(l.dataset.id, l.dataset.type, l.dataset.nom); }
    });
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ouvre-panier]');
    if (!b) { return; }
    e.preventDefault();
    ouvrir();
  });

  window.panierModal = { open: ouvrir, close: fermer, updateQuantity: changer, removeItem: retirer, refresh: window.perlineRafraichirPanier };
  window.openModalPanier = ouvrir;
  window.closeModalPanier = fermer;

  /* ---------- Ajout au panier (cartes, fiche produit, boxes) ---------- */
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('form[data-ajout]');
    if (!f) { return; }
    e.preventDefault();
    var bouton = f.querySelector('[type="submit"]');
    if (bouton) { bouton.disabled = true; bouton.setAttribute('aria-busy', 'true'); }
    var donnees = new FormData(f);
    var q = parseInt(donnees.get('quantite') || '1', 10) || 1;
    window.perlinePoster(f.action, { body: donnees, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { success: false, message: 'Ajout impossible pour le moment. Réessayez.' }; }); })
      .then(function (d) {
        if (d && d.success) {
          var nom = f.getAttribute('data-nom') || 'Article';
          if (window.perlineToast) { window.perlineToast('ajout', q > 1 ? q + ' × ' + nom : nom, 'ajouté au panier'); }
          window.perlineRafraichirPanier();
          f.dispatchEvent(new CustomEvent('perline:ajoute', { bubbles: true }));
        } else {
          message((d && d.message) || 'Ajout impossible pour le moment. Réessayez.', 'error');
        }
      })
      .catch(function () { message('Connexion impossible. Vérifiez votre connexion et réessayez.', 'error'); })
      .finally(function () { if (bouton) { bouton.disabled = false; bouton.removeAttribute('aria-busy'); } });
  });

  window.perlineRafraichirPanier();
})();
