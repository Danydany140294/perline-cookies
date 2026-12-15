/* Carrousel « À la une » de la page des cookies : Swiper 14 hébergé sur le serveur (public/vendor/swiper), chargé uniquement ici.
   Reprend le Swiper du site actuel (boucle, slide central, effet coverflow, pagination, flèches) en l'améliorant :
   transition plus fluide, carte centrale légèrement agrandie (CSS), module d'accessibilité (clavier, lecteurs d'écran, messages en français),
   pas de défilement automatique si le mouvement est réduit, bouton Pause quand il défile tout seul, glissement au doigt. */
(function () {
  'use strict';
  var racine = document.querySelector('[data-vitrine]');
  var el = racine && racine.querySelector('[data-vitrine-swiper]');
  if (!el || typeof Swiper === 'undefined') { return; }
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)');
  var nb = el.querySelectorAll('.swiper-slide').length;
  var pause = racine.querySelector('[data-vitrine-pause]');

  var swiper = new Swiper(el, {
    centeredSlides: true,
    initialSlide: Math.floor((nb - 1) / 2), // démarre sur le cookie du milieu, centré : la vitrine est remplie des deux côtés
    slidesPerView: 'auto',   // sur téléphone la largeur (70 % de l'écran) vient du CSS
    spaceBetween: 12,
    grabCursor: true,
    rewind: nb > 1,                       // retour au début sans doublons de diapositives (meilleur pour les lecteurs d'écran qu'une boucle)
    speed: reduit.matches ? 0 : 650,
    watchOverflow: true,
    breakpoints: {
      640: { slidesPerView: 3, spaceBetween: 16 },
      1024: { slidesPerView: 4, spaceBetween: 20 },
      1360: { slidesPerView: 4.6, spaceBetween: 22 }
    },
    effect: reduit.matches ? 'slide' : 'coverflow',
    coverflowEffect: { rotate: 8, stretch: 0, depth: 110, modifier: 1.2, slideShadows: false },
    pagination: { el: el.querySelector('.swiper-pagination'), clickable: true, dynamicBullets: nb > 7 },
    navigation: { nextEl: el.querySelector('.swiper-button-next'), prevEl: el.querySelector('.swiper-button-prev') },
    keyboard: { enabled: true, onlyInViewport: true },
    a11y: {
      enabled: true,
      containerMessage: 'Carrousel des cookies mis en avant',
      containerRoleDescriptionMessage: 'carrousel',
      itemRoleDescriptionMessage: 'diapositive',
      slideLabelMessage: '{{index}} sur {{slidesLength}}',
      prevSlideMessage: 'Cookies précédents',
      nextSlideMessage: 'Cookies suivants',
      firstSlideMessage: 'Première diapositive',
      lastSlideMessage: 'Dernière diapositive',
      paginationBulletMessage: 'Aller à la diapositive {{index}}',
      slideRole: 'group',
      notificationClass: 'swiper-notification'
    },
    autoplay: reduit.matches || nb < 2 ? false : { delay: 4200, disableOnInteraction: true, pauseOnMouseEnter: true }
  });
  window.vitrineSwiper = swiper;

  /* Bouton Pause (seulement quand le carrousel défile tout seul) */
  if (!reduit.matches && nb > 1 && pause) {
    pause.hidden = false;
    var enPause = false;
    pause.addEventListener('click', function () {
      enPause = !enPause;
      pause.setAttribute('aria-pressed', String(enPause));
      pause.textContent = enPause ? 'Lecture' : 'Pause';
      if (enPause) { swiper.autoplay.stop(); } else { swiper.autoplay.start(); }
    });
    document.addEventListener('visibilitychange', function () { if (document.hidden) { swiper.autoplay.stop(); } else if (!enPause) { swiper.autoplay.start(); } });
  }
  reduit.addEventListener && reduit.addEventListener('change', function () { if (reduit.matches && swiper.autoplay) { swiper.autoplay.stop(); } });
})();
