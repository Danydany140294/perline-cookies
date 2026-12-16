/* Bloc « Envie d'un assortiment ? » de l'accueil (cadran des saveurs) : tout le mouvement est en CSS.
   Ce script l'autorise seulement si le mouvement n'est pas réduit, et le met en pause quand le bloc sort de l'écran,
   quand l'onglet est caché, ou avec le bouton pause / lecture. Sans ce script : cadran immobile, liens actifs. */
(function () {
  'use strict';
  var bloc = document.querySelector('[data-cadran]');
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)');
  if (!bloc || reduit.matches) { return; }
  var bouton = bloc.querySelector('[data-cadran-pause]');
  var visible = false, voulue = false;
  bloc.classList.add('est-anime', 'est-en-pause');
  function maj() { bloc.classList.toggle('est-en-pause', !(visible && !document.hidden && !voulue)); }
  if (bouton) {
    bouton.hidden = false;
    bouton.addEventListener('click', function () {
      voulue = !voulue;
      bouton.setAttribute('aria-pressed', voulue ? 'true' : 'false');
      bouton.setAttribute('aria-label', voulue ? 'Relancer l’animation' : 'Mettre l’animation en pause');
      maj();
    });
  }
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(function (e) { visible = e[0].isIntersecting; maj(); }, { threshold: 0.1 }).observe(bloc);
  } else { visible = true; }
  document.addEventListener('visibilitychange', maj);
  /* Mouvement réduit activé pendant la visite : retour définitif à la version immobile */
  if (reduit.addEventListener) {
    reduit.addEventListener('change', function () { if (reduit.matches) { bloc.classList.remove('est-anime', 'est-en-pause'); if (bouton) { bouton.hidden = true; } } });
  }
  maj();
})();
