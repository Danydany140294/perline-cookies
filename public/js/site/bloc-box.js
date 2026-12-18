/* Bloc « Envie d'un assortiment ? » (accueil et /produits ; cadran « Couronne ») : UNE horloge écrit data-etat (6, puis 12, puis 24,
   en boucle, toutes les 4 s) ; le centre et la taille surlignée en découlent en CSS : ils ne peuvent pas se désynchroniser.
   Les anneaux tournent en CSS. Toucher ou cliquer une taille : elle passe au centre et la boucle repart d'elle (4 s pleines) ;
   survol à la souris ou focus au clavier : elle reste présentée tant qu'on y est. Pause : hors écran, onglet caché, bouton.
   Mouvement réduit ou sans ce script : la box de 12, immobile, liens actifs. */
(function () {
  'use strict';
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)');

  /* Répétition qu'on peut suspendre (elle reprend avec le temps qui lui restait) ou relancer à zéro */
  function Repetition(ms, fn) {
    var reste = ms, t0 = 0, id = 0;
    function tic() { id = 0; reste = ms; fn(); marche(); }
    function marche() { if (id) { return; } t0 = performance.now(); id = setTimeout(tic, reste); }
    function arret() { if (!id) { return; } clearTimeout(id); id = 0; reste = Math.max(0, reste - (performance.now() - t0)); }
    function zero() { var tournait = !!id; if (id) { clearTimeout(id); id = 0; } reste = ms; if (tournait) { marche(); } }
    return { marche: marche, arret: arret, zero: zero };
  }

  document.querySelectorAll('[data-cadran]').forEach(function (bloc) {
    if (reduit.matches) { return; }
    var tailles = Array.prototype.map.call(bloc.querySelectorAll('.cadran__info'), function (e) { return e.dataset.taille; });
    if (tailles.length < 2) { return; }
    /* La boucle commence par la plus petite box (6) ; sans ce script, c'est la box de 12 qui reste affichée */
    var i = 0; bloc.dataset.etat = tailles[0];
    var bouton = bloc.querySelector('[data-cadran-pause]');
    var visible = false, voulue = false, tenue = false;

    var cycle = Repetition(4000, function () { i = (i + 1) % tailles.length; bloc.dataset.etat = tailles[i]; });
    function maj() {
      var tourne = visible && !document.hidden && !voulue;
      bloc.classList.toggle('est-en-pause', !tourne);
      if (tourne && !tenue) { cycle.marche(); } else { cycle.arret(); }
    }
    /* Présente la taille t et fait repartir la boucle d'elle */
    function presenter(t) { i = Math.max(0, tailles.indexOf(t)); bloc.dataset.etat = t; cycle.zero(); }

    bloc.classList.add('est-anime', 'est-en-pause');
    if (bouton) {
      bouton.hidden = false;
      bouton.addEventListener('click', function () {
        voulue = !voulue;
        bouton.setAttribute('aria-pressed', voulue ? 'true' : 'false');
        bouton.setAttribute('aria-label', voulue ? 'Relancer l’animation' : 'Mettre l’animation en pause');
        maj();
      });
    }
    bloc.querySelectorAll('.cadran__taille').forEach(function (lien) {
      var t = lien.dataset.taille;
      lien.addEventListener('pointerdown', function () { presenter(t); });
      lien.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') { tenue = true; presenter(t); maj(); } });
      lien.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') { tenue = false; cycle.zero(); maj(); } });
      lien.addEventListener('focus', function () { tenue = true; presenter(t); maj(); });
      lien.addEventListener('blur', function () { tenue = false; cycle.zero(); maj(); });
    });
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (e) { visible = e[0].isIntersecting; maj(); }, { threshold: 0.1 }).observe(bloc);
    } else { visible = true; }
    document.addEventListener('visibilitychange', maj);
    if (reduit.addEventListener) {
      reduit.addEventListener('change', function () {
        if (!reduit.matches) { return; }
        voulue = true; maj(); bloc.classList.remove('est-anime', 'est-en-pause');
        if (bouton) { bouton.hidden = true; }
      });
    }
    maj();
  });
})();
