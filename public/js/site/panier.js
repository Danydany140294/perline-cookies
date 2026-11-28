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
  window.perlineRafraichirPanier();
})();
