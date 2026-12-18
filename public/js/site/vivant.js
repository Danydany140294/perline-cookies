/* Effets « vivants » faits maison (aucune bibliothèque).
   - lumière qui suit le pointeur sur les boutons et les tuiles ;
   - effet magnétique (boutons style 3) ;
   - inclinaison légère des tuiles du bento ;
   - compteur du panier animé.
   Tout est désactivé si l'utilisateur a demandé de réduire les animations ; les effets de pointeur ne servent qu'avec une souris. */
(function () {
  'use strict';
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var souris = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  if (!reduit) { document.body.setAttribute('data-vivant', 'oui'); }

  var CIBLES = '.btn, .ajout, .tuile';
  function style3(el) { var h = el.closest('[data-boutons]'); return h && h.getAttribute('data-boutons') === '3'; }

  if (!reduit && souris) {
    var cadre = null, dernier = null;
    document.addEventListener('pointermove', function (e) {
      var el = e.target.closest && e.target.closest(CIBLES);
      if (!el) { return; }
      dernier = e;
      if (cadre) { return; }
      cadre = window.requestAnimationFrame(function () {
        cadre = null; e = dernier;
        el = e.target.closest ? (e.target.closest(CIBLES) || el) : el;
        var r = el.getBoundingClientRect();
        var x = e.clientX - r.left, y = e.clientY - r.top;
        el.style.setProperty('--mx', x + 'px');
        el.style.setProperty('--my', y + 'px');
        if (el.classList.contains('btn') && style3(el)) {
          el.style.setProperty('translate', ((x - r.width / 2) * .08).toFixed(1) + 'px ' + ((y - r.height / 2) * .18).toFixed(1) + 'px');
        }
        if (el.classList.contains('tuile') && el.dataset.incline !== 'non') {
          var rx = ((y / r.height) - .5) * -5, ry = ((x / r.width) - .5) * 6;
          el.style.setProperty('--rx', rx.toFixed(2) + 'deg');
          el.style.setProperty('--ry', ry.toFixed(2) + 'deg');
        }
      });
    }, { passive: true });
    document.addEventListener('pointerout', function (e) {
      var el = e.target.closest && e.target.closest(CIBLES);
      if (!el || (e.relatedTarget && el.contains(e.relatedTarget))) { return; }
      el.style.removeProperty('translate');
      el.style.setProperty('--rx', '0deg');
      el.style.setProperty('--ry', '0deg');
    });
  }

  /* Compteur du panier : petit « pop » quand la valeur change */
  if (!reduit && 'MutationObserver' in window) {
    document.querySelectorAll('.js-compteur').forEach(function (c) {
      new MutationObserver(function () {
        c.classList.remove('est-anime'); void c.offsetWidth; c.classList.add('est-anime');
      }).observe(c, { childList: true, characterData: true, subtree: true });
    });
  }

  /* Vidéo d'une tuile du bento : chargée APRÈS la grande tuile (au chargement complet de la page, puis un court délai), jamais en économie de données ni en mouvement réduit ; image fixe en attendant ; en pause hors écran */
  /* Vidéos des tuiles (grande tuile et tuiles avec une vidéo envoyée) : WebM si le navigateur le lit, sinon MP4 */
  document.querySelectorAll('video[data-tuile-video]').forEach(function (tv) {
  if (!reduit && !(navigator.connection && navigator.connection.saveData)) {
    var demarre = function () {
      var webm = tv.getAttribute('data-tuile-webm');
      tv.src = webm && tv.canPlayType('video/webm; codecs="vp9"') ? webm : tv.getAttribute('data-tuile-src');
      tv.addEventListener('playing', function () { tv.classList.add('est-pret'); }, { once: true });
      tv.play().catch(function () {});
      if ('IntersectionObserver' in window) { new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { tv.play().catch(function () {}); } else { tv.pause(); } }); }).observe(tv); }
    };
    var apres = function () { setTimeout(demarre, 600); };
    if (document.readyState === 'complete') { apres(); } else { window.addEventListener('load', apres, { once: true }); }
  }
  });

  /* Animations décoratives [data-anime] (bandeau de /produits, en-tête de /box) : en pause hors écran et onglet caché (base.css) */
  var animes = document.querySelectorAll('[data-anime]');
  if (animes.length) {
    if ('IntersectionObserver' in window) {
      var vues = new IntersectionObserver(function (es) { es.forEach(function (e) { e.target.classList.toggle('en-pause', !e.isIntersecting); }); });
      animes.forEach(function (a) { vues.observe(a); });
    }
    document.addEventListener('visibilitychange', function () { document.documentElement.classList.toggle('onglet-cache', document.hidden); });
  }

  /* Variante « tuiles » : décalage en cascade (index lu dans l'ordre du DOM) */
  document.querySelectorAll('.bento .tuile').forEach(function (t, i) { t.style.setProperty('--i', i); });
})();
