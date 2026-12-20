/* Composeur de box : tailles et prix lus dans la page (donc en base), aperçu qui se remplit, allergènes calculés,
   envoi de la box au panier (le serveur revérifie tout : taille, stock cumulé avec le reste du panier, box active). */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var dlg = $('#composeurDialog');
  $$('[data-ouvre-composeur]').forEach(function (b) { b.addEventListener('click', function () { if (dlg) { dlg.showModal(); } }); });
  /* Arrivée par /box?taille=N#composer (taille valide, déjà cochée par le serveur) : le composeur s'ouvre tout de suite */
  if (dlg && dlg.querySelector('[data-ouvrir]') && !dlg.open) { dlg.showModal(); }
  /* Arrivée par /box#composer, sans taille (fiche d'une box, ancien lien) : le composeur s'ouvre aussi, sur sa taille par défaut */
  if (dlg && location.hash === '#composer' && !dlg.open) { dlg.showModal(); }
  $$('[data-ferme-composeur]').forEach(function (b) { b.addEventListener('click', function () { dlg.close(); }); });
  if (dlg) { dlg.addEventListener('click', function (e) { if (e.target === dlg) { dlg.close(); } }); }

  var racine = $('#composeur');
  if (!racine) { return; }
  var saveurs = $$('.saveur', racine);
  var taille = parseInt(racine.dataset.taille, 10) || 12;
  var qte = {}; saveurs.forEach(function (s) { qte[s.dataset.id] = 0; });
  var boite = $('#boite'), compte = $('#compteBox'), prog = $('#progBox'), btn = $('#ajouterBox'), aide = $('#aideBox'), allerg = $('#allergBox'), prixEl = $('#prixBox');
  var COLS = { 6: 3, 12: 4, 24: 6 };
  /* Mobile : barre fixée en bas (compte, prix, jauge, ajout) ; un toucher l'ouvre en volet avec l'aperçu complet.
     Échap ou un toucher hors du volet le referme d'abord, avant la fenêtre. */
  var barre = $('.composeur__barre', racine), apercu = $('.composeur__apercu', racine), ouvrirBarre = barre && $('.composeur__barre-ouvrir', barre);
  function volet(o) { apercu.classList.toggle('est-ouvert', o); ouvrirBarre.setAttribute('aria-expanded', String(o)); }
  if (barre) {
    ouvrirBarre.addEventListener('click', function () { volet(!apercu.classList.contains('est-ouvert')); });
    $('[data-barre-ajouter]', barre).addEventListener('click', function () { btn.click(); });
    if (dlg) {
      dlg.addEventListener('click', function (e) { if (apercu.classList.contains('est-ouvert') && !e.target.closest('.composeur__apercu')) { volet(false); } });
      dlg.addEventListener('keydown', function (e) { if (e.key === 'Escape' && apercu.classList.contains('est-ouvert')) { e.preventDefault(); volet(false); ouvrirBarre.focus(); } });
      dlg.addEventListener('close', function () { volet(false); });
    }
  }
  function euros(n) { return n.toFixed(2).replace('.', ',') + ' €'; }
  function total() { return Object.keys(qte).reduce(function (t, k) { return t + qte[k]; }, 0); }
  function prixActuel() { var r = $('input[name="taille"]:checked', racine); var p = r ? parseFloat(r.dataset.prix) : NaN; return isNaN(p) ? parseFloat(racine.dataset.prixBase) : p; }

  function maj() {
    var n = total();
    // boutons +/-
    saveurs.forEach(function (s) {
      var id = s.dataset.id, stock = parseInt(s.dataset.stock, 10);
      $('output', s).textContent = String(qte[id]);
      $('[data-m="-1"]', s).disabled = qte[id] <= 0;
      $('[data-m="1"]', s).disabled = n >= taille || qte[id] >= stock;
      // Seule limite par saveur : le stock réel, avec un message clair (le client peut mettre le même cookie dans toute la box)
      var msg = $('[data-msg]', s), nom = s.dataset.nom, reste = stock - qte[id];
      if (msg) {
        if (stock <= taille && reste > 0) { msg.textContent = 'Plus que ' + reste + ' ' + nom + (reste > 1 ? ' disponibles' : ' disponible'); msg.hidden = false; }
        else if (stock <= taille && reste === 0) { msg.textContent = 'Vous avez pris les ' + stock + ' ' + nom + ' disponibles'; msg.hidden = false; }
        else { msg.hidden = true; }
      }
    });
    // aperçu : une case par cookie de la box
    var h = '';
    var liste = []; saveurs.forEach(function (s) { for (var k = 0; k < qte[s.dataset.id]; k++) { liste.push(s); } });
    for (var i = 0; i < taille; i++) { h += liste[i] ? '<span class="case-box est-pleine"><img src="' + liste[i].dataset.img + '" alt="" width="64" height="64"></span>' : '<span class="case-box"></span>'; }
    boite.innerHTML = h; boite.style.setProperty('--cols', COLS[taille] || 4); boite.dataset.taille = taille;
    boite.setAttribute('aria-label', 'Aperçu de la box : ' + n + ' cookie' + (n > 1 ? 's' : '') + ' sur ' + taille);
    compte.textContent = n + ' sur ' + taille + ' cookies';
    prog.setAttribute('aria-valuemax', taille); prog.setAttribute('aria-valuenow', n); $('i', prog).style.width = Math.round(n / taille * 100) + '%';
    // allergènes de la sélection (jamais « sans allergène » si une information manque)
    var tous = {}, inconnu = false;
    saveurs.forEach(function (s) { if (qte[s.dataset.id] > 0) { if (s.dataset.connus !== '1') { inconnu = true; } (s.dataset.allerg ? s.dataset.allerg.split('|') : []).forEach(function (a) { tous[a] = true; }); } });
    var noms = Object.keys(tous).sort();
    allerg.innerHTML = '<b>Allergènes :</b> ' + (n === 0 ? 'choisissez des saveurs.' : (inconnu ? 'information à venir pour au moins une saveur.' : (noms.length ? noms.join(', ') : 'aucun des 14 allergènes') + '.'));
    // prix, bouton, aide
    var pr = prixActuel(); prixEl.textContent = euros(pr);
    var reste = taille - n;
    btn.disabled = reste !== 0 || envoiEnCours;
    aide.textContent = reste === 0 ? 'Votre box est complète : vous pouvez l\'ajouter au panier.' : 'Il manque ' + reste + ' cookie' + (reste > 1 ? 's' : '') + ' pour compléter votre box.';
    // barre du bas (mobile) : même compte, même prix, même état du bouton que l'aperçu
    if (barre) {
      $('[data-barre-compte]', barre).textContent = n + ' sur ' + taille;
      $('[data-barre-prix]', barre).textContent = 'cookies · ' + euros(pr);
      $('.composeur__jauge i', barre).style.width = Math.round(n / taille * 100) + '%';
      $('[data-barre-ajouter]', barre).disabled = btn.disabled;
    }
    // étapes
    $$('.etapes li', racine).forEach(function (li) { li.removeAttribute('aria-current'); li.classList.remove('fait'); });
    var courante = reste === 0 ? 3 : (n > 0 ? 2 : 1);
    $$('.etapes li', racine).forEach(function (li) { var e = parseInt(li.dataset.etape, 10); if (e < courante) { li.classList.add('fait'); } if (e === courante) { li.setAttribute('aria-current', 'step'); } });
  }

  racine.addEventListener('click', function (e) {
    var b = e.target.closest('[data-m]'); if (!b || b.disabled) { return; }
    var id = b.closest('.saveur').dataset.id; qte[id] = Math.max(0, qte[id] + parseInt(b.dataset.m, 10)); maj();
  });
  $$('input[name="taille"]', racine).forEach(function (r) {
    r.addEventListener('change', function () {
      taille = parseInt(r.value, 10); var trop = total() - taille;
      if (trop > 0) { saveurs.slice().reverse().forEach(function (s) { while (trop > 0 && qte[s.dataset.id] > 0) { qte[s.dataset.id]--; trop--; } }); }
      maj();
    });
  });
  function vider() { Object.keys(qte).forEach(function (k) { qte[k] = 0; }); maj(); }
  $('#viderBox').addEventListener('click', vider);

  /* Ajout au panier : { cookies: { produit_ID: quantité }, taille } ; succès = toast, box vidée, fenêtre fermée ; refus = message qui dit pourquoi */
  var envoiEnCours = false;
  btn.addEventListener('click', function () {
    if (btn.disabled) { return; }
    var cookies = {}; Object.keys(qte).forEach(function (k) { if (qte[k] > 0) { cookies['produit_' + k] = qte[k]; } });
    envoiEnCours = true; btn.setAttribute('aria-busy', 'true'); maj();
    window.perlinePoster(racine.dataset.envoi, { headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ cookies: cookies, taille: taille }) })
      .then(function (r) { return r.json().catch(function () { return { success: false }; }); })
      .then(function (d) {
        if (d && d.success) {
          if (window.perlineToast) { window.perlineToast('ajout', 'Box personnalisée (' + taille + ' cookies)', 'ajoutée au panier'); }
          if (window.perlineRafraichirPanier) { window.perlineRafraichirPanier(); }
          vider();
          if (dlg && dlg.open) { dlg.close(); }
        } else if (window.afficherBandeau) {
          window.afficherBandeau((d && d.message) || 'Ajout impossible pour le moment. Réessayez.', 'error');
        }
      })
      .catch(function () { if (window.afficherBandeau) { window.afficherBandeau('Connexion impossible. Vérifiez votre connexion et réessayez.', 'error'); } })
      .finally(function () { envoiEnCours = false; btn.removeAttribute('aria-busy'); maj(); });
  });
  maj();
})();
