/* Accueil : mouvement des sections « Notre histoire », fabrication et FAQ (feuille css/site/accueil.css).
   - repères : comptés de 0 à leur vraie valeur, une fois, à l'arrivée (largeur fixe : aucun décalage) ;
   - étapes de fabrication : apparition en séquence, une fois ;
   - pépites : en pause hors écran et onglet caché ;
   - vidéo (chargée par socle.js) : en pause hors écran et onglet caché.
   Rien ne bouge en mouvement réduit (valeurs finales affichées) ; sans JavaScript, tout est visible et immobile. */
(function () {
  'use strict';
  var html = document.documentElement;
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduit || !('IntersectionObserver' in window)) { return; }

  /* pause hors écran (pépites) et onglet caché */
  var zones = new IntersectionObserver(function (es) {
    es.forEach(function (e) { e.target.classList.toggle('en-pause', !e.isIntersecting); });
  }, { threshold: 0 });
  document.querySelectorAll('[data-anime]').forEach(function (z) { z.classList.add('en-pause'); zones.observe(z); });
  var onglet = function () { html.classList.toggle('onglet-cache', document.hidden); };
  document.addEventListener('visibilitychange', onglet);
  onglet();

  /* vidéo de fabrication : en pause hors écran ou onglet caché, reprise au retour (une fois chargée) */
  var v = document.querySelector('#fabrication video');
  if (v) {
    var visible = false;
    var maj = function () {
      if (!v.getAttribute('src')) { return; }
      if (visible && !document.hidden) { v.play().catch(function () {}); } else { v.pause(); }
    };
    new IntersectionObserver(function (es) { visible = es[0].isIntersecting; maj(); }, { threshold: 0.2 }).observe(v);
    document.addEventListener('visibilitychange', maj);
  }

  /* repères : de 0 à la vraie valeur (lue dans data-compteur, rendue par le serveur), une fois */
  document.querySelectorAll('[data-compteur]').forEach(function (el) {
    var fin = parseInt(el.getAttribute('data-compteur'), 10);
    if (!(fin > 0)) { return; }
    el.textContent = '0';
    var o = new IntersectionObserver(function (es) {
      if (!es[0].isIntersecting) { return; }
      o.disconnect();
      var t0 = performance.now(), duree = 1000;
      (function pas(t) {
        var p = Math.min(1, (t - t0) / duree);
        p = 1 - Math.pow(1 - p, 3);
        el.textContent = String(Math.round(fin * p));
        if (p < 1) { requestAnimationFrame(pas); }
      })(t0);
    }, { threshold: 0.6 });
    o.observe(el);
  });

  /* étapes : apparition en séquence, une fois */
  document.querySelectorAll('[data-sequence]').forEach(function (el) {
    el.classList.add('en-attente');
    var o = new IntersectionObserver(function (es) {
      if (es[0].isIntersecting) { el.classList.add('est-vu'); o.disconnect(); }
    }, { threshold: 0.25 });
    o.observe(el);
  });
})();
