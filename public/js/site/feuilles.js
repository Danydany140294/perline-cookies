/* Feuilles qui montent du bas (panier, composeur), accordéons du pied de page, hauteur de la barre du bas. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)');

  /* ----- Hauteur de la barre du bas (mobile) : le pied de page la réserve exactement, sans espace ni zone masquée ----- */
  function mesureBarre() {
    var b = $('.barre-bas');
    if (b && document.documentElement.classList.contains('mode-mobile')) {
      document.documentElement.style.setProperty('--h-barre-bas', b.getBoundingClientRect().height + 'px');
    }
  }
  window.addEventListener('resize', mesureBarre);
  window.addEventListener('load', mesureBarre);
  new MutationObserver(mesureBarre).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
  mesureBarre();

  /* ----- Pied de page : accordéons sur tout le mode mobile (le script du site ne les gère qu'en dessous de 640 px) ----- */
  $$('.footer-toggle').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.stopImmediatePropagation();
      if (!document.documentElement.classList.contains('mode-mobile')) { return; }
      b.setAttribute('aria-expanded', b.getAttribute('aria-expanded') === 'true' ? 'false' : 'true');
    });
  });
  /* ----- Feuilles qui montent du bas : poignée visible, glisser vers le bas pour fermer ----- */
  $$('dialog.composeur-dialog, dialog.modale-pleine').forEach(function (d) {
    var p = document.createElement('div');
    p.className = 'poignee-feuille'; p.setAttribute('aria-hidden', 'true');
    d.insertBefore(p, d.firstChild);
    var y0 = null;
    p.addEventListener('pointerdown', function (e) { y0 = e.clientY; p.setPointerCapture(e.pointerId); d.style.transition = 'none'; });
    p.addEventListener('pointermove', function (e) {
      if (y0 === null) { return; }
      d.style.translate = '0 ' + Math.max(0, e.clientY - y0) + 'px';
    });
    function fin(e) {
      if (y0 === null) { return; }
      var dy = e.clientY - y0; y0 = null; d.style.transition = '';
      d.style.translate = '';
      if (dy > 90) { d.close(); }
    }
    p.addEventListener('pointerup', fin); p.addEventListener('pointercancel', fin);
  });

})();
