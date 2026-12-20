/* Socle du site : toasts, compteur du panier, annonce fermable, bouton vedette, apparitions, vidéo (aucune bibliothèque). */
(function () {
  'use strict';
  document.documentElement.classList.add('js');

  /* ---------- Lectures du panier en cours ----------
     Une lecture partie AVANT une connexion porte l'ancienne session : si sa réponse arrive APRÈS la connexion, elle efface
     le cookie de la nouvelle session (le client se retrouve déconnecté, panier vide). La connexion depuis la page de
     paiement attend donc la fin de ces lectures : perlineSuivre(promesse) les enregistre, perlineAttendre() les attend. */
  var enCours = [];
  window.perlineSuivre = function (p) {
    enCours.push(p);
    var fin = function () { enCours = enCours.filter(function (x) { return x !== p; }); };
    p.then(fin, fin);
    return p;
  };
  window.perlineAttendre = function () {
    return Promise.all(enCours.map(function (p) { return p.then(function () {}, function () {}); }));
  };
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var ICONES = {
    ajout: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    retrait: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>',
    fermer: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>'
  };

  /* ---------- Toasts : région aria-live unique, sous les barres du haut ---------- */
  function conteneur() {
    var c = document.getElementById('toasts');
    if (!c) {
      c = document.createElement('div');
      c.id = 'toasts'; c.className = 'toasts'; c.setAttribute('role', 'status'); c.setAttribute('aria-live', 'polite');
      document.body.appendChild(c);
    }
    // Une fenêtre modale ouverte occupe la « couche supérieure » du navigateur : le toast doit alors vivre dans cette fenêtre
    var hote = document.querySelector('dialog[open]') || document.body;
    if (c.parentNode !== hote) { hote.appendChild(c); }
    var h = 0;
    c.classList.toggle('toasts--modale', hote !== document.body);
    if (hote !== document.body) {
      // Dans une fenêtre : centré en haut de la fenêtre, SOUS son en-tête (la croix de fermeture n'est jamais cachée)
      var tete = hote.querySelector('.mp-haut');
      h = Math.round((tete || hote).getBoundingClientRect()[tete ? 'bottom' : 'top']) + (tete ? 0 : 12);
    } else {
      ['.entete', '.mobile-haut'].forEach(function (s) {
        var b = document.querySelector(s);
        if (b && b.offsetParent !== null) { var r = b.getBoundingClientRect(); h = Math.max(h, Math.round(r.bottom)); }
      });
    }
    c.style.setProperty('--entete', Math.max(0, h) + 'px');
    return c;
  }
  window.perlineToast = function (type, titre, detail) {
    var c = conteneur();
    var t = document.createElement('div');
    t.className = 'toast toast--' + type;
    t.innerHTML = '<span class="toast__icone">' + ICONES[type === 'retrait' ? 'retrait' : 'ajout'] + '</span>' +
      '<span class="toast__texte"><strong></strong><span></span></span>' +
      '<button class="toast__fermer" type="button" aria-label="Fermer la notification">' + ICONES.fermer + '</button>';
    t.querySelector('strong').textContent = titre;
    t.querySelector('.toast__texte span').textContent = detail ? ' ' + detail : '';
    c.appendChild(t);
    while (c.children.length > 3) { c.removeChild(c.firstChild); }
    var minuteur;
    function sortir() { t.classList.add('is-sortie'); setTimeout(function () { t.remove(); }, reduit ? 10 : 200); }
    function armer() { minuteur = setTimeout(sortir, 4000); }
    t.addEventListener('mouseenter', function () { clearTimeout(minuteur); });
    t.addEventListener('mouseleave', armer);
    t.addEventListener('focusin', function () { clearTimeout(minuteur); });
    t.addEventListener('focusout', armer);
    t.querySelector('.toast__fermer').addEventListener('click', sortir);
    armer();
  };

  /* ---------- Compteur et montant du panier (appelé par le panier réel) ; barre « livraison offerte » ---------- */
  var seuil = parseFloat(document.body.getAttribute('data-seuil') || '0');
  function euros(n) { return n.toFixed(2).replace('.', ',') + ' €'; }
  window.perlineCompteur = function (nombre, montant) {
    nombre = Math.max(0, parseInt(nombre, 10) || 0); montant = Math.max(0, parseFloat(montant) || 0);
    document.querySelectorAll('.js-compteur').forEach(function (e) {
      var avant = e.textContent;
      e.textContent = String(nombre);
      e.hidden = nombre === 0;   // panier vide : aucune pastille
      if (avant !== String(nombre) && !reduit && nombre > 0) { e.classList.remove('rebond'); void e.offsetWidth; e.classList.add('rebond'); }
    });
    document.querySelectorAll('[data-ouvre-panier]').forEach(function (e) { e.setAttribute('aria-label', nombre > 0 ? 'Voir le panier (' + nombre + (nombre > 1 ? ' articles' : ' article') + ')' : 'Voir le panier'); });
    document.querySelectorAll('.js-montant').forEach(function (e) { e.textContent = euros(montant); });
  };
  window.perlineLivraison = function (zone, montant) {
    if (!zone || !seuil) { return; }
    var reste = seuil - montant, atteinte = reste <= 0;
    zone.hidden = false;
    zone.classList.toggle('is-atteinte', atteinte);
    zone.querySelector('.livraison-offerte__texte').innerHTML = atteinte ? '<strong>Livraison offerte ✓</strong>' : '<span>Plus que <strong>' + euros(reste) + '</strong> pour la livraison offerte</span>';
    zone.querySelector('.livraison-offerte__jauge').style.width = Math.min(100, Math.round(montant / seuil * 100)) + '%';
  };

  document.addEventListener('click', function (ev) {
    var ba = ev.target.closest('[data-annonce-fermer]');
    if (ba) { ba.closest('.annonce').remove(); }
  });
  /* ---------- Bouton vedette : sur écran tactile, un appui bref fait « respirer » les bulles 1,2 s ---------- */
  document.querySelectorAll('.btn-vedette').forEach(function (b) {
    b.addEventListener('pointerdown', function (e) {
      if (e.pointerType === 'mouse' || reduit) { return; }
      b.classList.add('is-tap'); clearTimeout(b._t); b._t = setTimeout(function () { b.classList.remove('is-tap'); }, 1200);
    });
  });

  /* ---------- Apparition douce (rien n'est caché sans JS ni avec « mouvement réduit ») ---------- */
  if ('IntersectionObserver' in window && !reduit) {
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('est-visible'); io.unobserve(e.target); } }); }, { rootMargin: '0px 0px -8% 0px' });
    document.querySelectorAll('.apparait').forEach(function (e) { io.observe(e); });
  } else { document.querySelectorAll('.apparait').forEach(function (e) { e.classList.add('est-visible'); }); }

  /* ---------- Vidéo : chargée seulement quand elle entre dans l'écran, jamais en « économie de données » ni en mouvement réduit ---------- */
  var v = document.querySelector('video[data-src]');
  if (v) {
    var saveData = navigator.connection && navigator.connection.saveData;
    var charge = function () { v.src = v.getAttribute('data-src'); v.play().catch(function () {}); };
    if (!saveData && !reduit && 'IntersectionObserver' in window) {
      new IntersectionObserver(function (es, o) { if (es[0].isIntersecting) { charge(); o.disconnect(); } }, { rootMargin: '200px' }).observe(v);
    } else if (v.parentElement.classList.contains('cuisine__video')) {
      /* vidéo incrustée (bords en fondu) : un petit bouton dans la zone nette plutôt que la barre du navigateur */
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'cuisine__lecture';
      var etiquette = function (lecture) { b.innerHTML = (lecture ? '<svg viewBox="0 0 10 10" aria-hidden="true"><rect x="1.5" y="1" width="2.5" height="8" rx=".6"/><rect x="6" y="1" width="2.5" height="8" rx=".6"/></svg>Pause' : '<svg viewBox="0 0 10 10" aria-hidden="true"><path d="M2 1.2v7.6a.5.5 0 0 0 .8.4l6-3.8a.5.5 0 0 0 0-.8l-6-3.8a.5.5 0 0 0-.8.4Z"/></svg>Lire la vidéo'); };
      etiquette(false);
      b.addEventListener('click', function () {
        if (!v.getAttribute('src')) { v.src = v.getAttribute('data-src'); }
        if (v.paused) { v.play().catch(function () {}); } else { v.pause(); }
      });
      v.addEventListener('play', function () { etiquette(true); });
      v.addEventListener('pause', function () { etiquette(false); });
      v.parentElement.appendChild(b);
    } else { v.controls = true; }
  }

  /* ---------- Bento : un clic n'importe où sur une tuile suit son lien unique (le lien étiré couvre déjà la tuile ;
     ceci complète la tuile titre, dont le bouton garde ses effets) ---------- */
  document.addEventListener('click', function (e) {
    var t = e.target.closest('.bento .tuile');
    if (!t || e.target.closest('a, button')) { return; }
    var lien = t.querySelector('a.tuile__lien, a.tuile__bouton');
    if (lien) { lien.click(); }
  });
  /* ---------- Site de démonstration : « Remplir » recopie les identifiants d'un compte de démonstration dans les champs
     indiqués par le bouton (data-champ-email / data-champ-mdp : page de connexion, étape connexion du paiement) ---------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-compte-demo]');
    if (!b) { return; }
    var email = document.getElementById(b.dataset.champEmail || 'email');
    var mdp = document.getElementById(b.dataset.champMdp || 'password');
    if (email && mdp) { email.value = b.dataset.email; mdp.value = b.dataset.mdp; mdp.focus(); }
  });

  /* ---------- Titres sur UNE ligne ([data-une-ligne]) : le CSS donne une taille estimée d'après le nombre de lettres ;
     ici on la réduit pas à pas tant que le texte déborde (jamais coupé, jamais en points de suspension).
     Exposé (perlineUneLigne) pour les cartes construites après coup (liste filtrable de /produits). ---------- */
  function uneLigne() {
    Array.prototype.forEach.call(document.querySelectorAll("[data-une-ligne]"), function (t) {
      t.style.fontSize = "";
      var taille = parseFloat(getComputedStyle(t).fontSize), mini = 12;
      while (t.scrollWidth > t.clientWidth + 1 && taille > mini) { taille -= 1; t.style.fontSize = taille + "px"; }
    });
  }
  window.perlineUneLigne = uneLigne;
  if (document.querySelector("[data-une-ligne]")) {
    uneLigne();
    if (document.fonts && document.fonts.ready) { document.fonts.ready.then(uneLigne); }
    var minuteurLigne;
    window.addEventListener("resize", function () { clearTimeout(minuteurLigne); minuteurLigne = setTimeout(uneLigne, 120); });
  }
})();
