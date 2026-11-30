/* Page de confirmation de commande : tant que Stripe n'a pas confirmé, l'état est relu toutes les 3 secondes (2 minutes
   au plus). « Paiement reçu » n'apparaît que lorsque c'est vrai ; un échec réel remplace le message par une explication. */
(function () {
  'use strict';
  var bloc = document.getElementById('confirmation');
  if (!bloc || bloc.dataset.etat !== 'attente' || !bloc.dataset.url) { return; }
  var essais = 0;
  function montrer(etat) {
    bloc.dataset.etat = etat;
    bloc.querySelector('[data-bloc="paye"]').hidden = etat !== 'payee';
    bloc.querySelector('[data-bloc="ok"]').hidden = etat === 'echec';
    bloc.querySelector('[data-bloc="echec"]').hidden = etat !== 'echec';
  }
  function verifier() {
    essais++;
    fetch(bloc.dataset.url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (d && (d.etat === 'payee' || d.etat === 'echec')) { montrer(d.etat); return; }
        if (essais < 40) { setTimeout(verifier, 3000); }
      })
      .catch(function () { if (essais < 40) { setTimeout(verifier, 3000); } });
  }
  setTimeout(verifier, 1500);
})();
