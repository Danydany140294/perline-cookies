/* Fiche d'un cookie : quantité (bornée au stock), vues de la galerie, zoom au clic, barre d'ajout sur mobile.
   L'ajout lui-même est le formulaire de la page (voir panier.js) : il fonctionne aussi sans JavaScript. */
(function () {
  'use strict';
  var fiche = document.getElementById('fiche');
  if (!fiche) { return; }
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var stock = parseInt(fiche.dataset.stock, 10) || 0;

  /* Quantité : boutons − / + et saisie, toujours entre 1 et le stock */
  var champ = $('#qteChamp');
  function regler(v) {
    if (!champ) { return; }
    var q = Math.min(Math.max(1, stock), Math.max(1, parseInt(v, 10) || 1));
    champ.value = String(q);
    $$('[data-q="-1"]').forEach(function (m) { m.disabled = q <= 1; });
    $$('[data-q="1"]').forEach(function (m) { m.disabled = q >= stock; });
  }
  $$('[data-q]').forEach(function (b) { b.addEventListener('click', function () { regler((parseInt(champ.value, 10) || 1) + parseInt(b.dataset.q, 10)); }); });
  if (champ) { champ.addEventListener('change', function () { regler(champ.value); }); }
  /* Après l'ajout, la quantité revient à 1 */
  fiche.addEventListener('perline:ajoute', function () { regler(1); });

  /* Galerie : une vignette affiche sa photo */
  var vues = $$('.fiche__vue');
  $$('.vignette').forEach(function (b) {
    b.addEventListener('click', function () {
      $$('.vignette').forEach(function (x) { x.removeAttribute('aria-current'); });
      b.setAttribute('aria-current', 'true');
      vues.forEach(function (v) { v.hidden = v.dataset.vue !== b.dataset.vue; });
    });
  });

  /* Zoom au clic : fenêtre native (Échap ferme, focus rendu au bouton), photo affichée en grand */
  var dlg = $('#zoomDialog'), btn = $('#btnZoom');
  if (dlg && btn) {
    btn.addEventListener('click', function () {
      var vue = vues.filter(function (v) { return !v.hidden; })[0];
      var img = vue && vue.querySelector('img');
      if (img) { $('#imgZoom').src = img.currentSrc || img.src; $('#imgZoom').alt = img.alt; }
      dlg.showModal();
    });
    $$('[data-ferme-zoom]').forEach(function (b) { b.addEventListener('click', function () { dlg.close(); }); });
    dlg.addEventListener('click', function (e) { if (e.target === dlg) { dlg.close(); } });
    dlg.addEventListener('close', function () { btn.focus(); });
  }

  /* Barre d'ajout mobile : visible seulement une fois le bouton de la page DÉPASSÉ (remonté au-dessus de l'écran).
     Tant qu'il est plus bas (lecture de la description, des allergènes), la barre reste cachée : elle ne recouvre rien. */
  var barre = $('#achatBarre'), ajouter = $('#btnAjouter');
  if (barre && ajouter && 'IntersectionObserver' in window) {
    new IntersectionObserver(function (es) { barre.hidden = es[0].isIntersecting || es[0].boundingClientRect.top > 0; }, { threshold: 0 }).observe(ajouter);
  }
})();
