/* Panier : compteur de la barre (nombre d'articles, montant) lu sur /panier/api, ouverture de la fenêtre du panier.
   window.perlineRafraichirPanier() : à appeler après chaque ajout, modification ou retrait. */
(function () {
  'use strict';
  var api = (window.PANIER_PATHS && window.PANIER_PATHS.apiBase ? window.PANIER_PATHS.apiBase : '/panier') + '/api';
  window.perlineRafraichirPanier = function () {
    return fetch(api, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (d && d.success && window.perlineCompteur) { window.perlineCompteur(d.nombre_articles || 0, d.total || 0); }
        return d;
      })
      .catch(function () { return null; });
  };
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ouvre-panier]');
    if (!b) { return; }
    e.preventDefault();
    if (typeof window.openModalPanier === 'function') { window.openModalPanier(); }
    else { window.location.href = '/panier'; }
  });
  /* Ajout au panier (cartes, fiche produit, boxes) : formulaire classique, envoyé sans recharger la page quand le
     JavaScript est là ; succès = toast « ajouté au panier », refus (stock…) = message persistant qui dit pourquoi. */
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('form[data-ajout]');
    if (!f) { return; }
    e.preventDefault();
    var bouton = f.querySelector('[type="submit"]');
    if (bouton) { bouton.disabled = true; bouton.setAttribute('aria-busy', 'true'); }
    var donnees = new FormData(f);
    var q = parseInt(donnees.get('quantite') || '1', 10) || 1;
    fetch(f.action, { method: 'POST', body: donnees, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { success: false, message: 'Ajout impossible pour le moment. Réessayez.' }; }); })
      .then(function (d) {
        if (d && d.success) {
          var nom = f.getAttribute('data-nom') || 'Article';
          if (window.perlineToast) { window.perlineToast('ajout', q > 1 ? q + ' × ' + nom : nom, 'ajouté au panier'); }
          window.perlineRafraichirPanier();
          f.dispatchEvent(new CustomEvent('perline:ajoute', { bubbles: true }));
        } else if (window.afficherBandeau) {
          window.afficherBandeau((d && d.message) || 'Ajout impossible pour le moment. Réessayez.', 'error');
        }
      })
      .catch(function () { if (window.afficherBandeau) { window.afficherBandeau('Connexion impossible. Vérifiez votre connexion et réessayez.', 'error'); } })
      .finally(function () { if (bouton) { bouton.disabled = false; bouton.removeAttribute('aria-busy'); } });
  });

  window.perlineRafraichirPanier();
})();
