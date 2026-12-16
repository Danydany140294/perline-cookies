/* Barre de navigation : comportements (JS léger, aucune bibliothèque). Tout ce qui est visuel reste en CSS. */
(function () {
  'use strict';
  var corps = document.body;
  var d = corps.dataset;
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var racine = document.documentElement;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* ---------- Ordinateur ou mobile : le seuil dépend du choix « tablette » ---------- */
  var seuil = parseInt(d.seuilMobile || '860', 10);
  function mode() { racine.classList.toggle('mode-mobile', window.innerWidth <= seuil); }
  mode(); window.addEventListener('resize', mode);

  /* ---------- Défilement ---------- */
  var entete = $('#entete'), mobileHaut = $('#mobileHaut');
  var def = d.defilement || 'reduite';
  var dernier = window.scrollY;
  function surDefilement() {
    var y = window.scrollY;
    if (entete) {
      /* Deux seuils (hystérésis) : se réduit au-delà de 40 px, ne se rouvre qu'en dessous de 16 px */
      var seuilCompact = entete.classList.contains('is-compact') ? 16 : 40;
      var compact = (def === 'reduite' || def === 'transparente') && (y > seuilCompact || location.hash === '#compact');
      entete.classList.toggle('is-compact', compact);
      if (def === 'cache') {
        if (y > dernier + 6 && y > 140) { entete.classList.add('est-cache'); }
        else if (y < dernier - 6 || y < 60) { entete.classList.remove('est-cache'); }
      }
    }
    if (mobileHaut && d.mHaut === 'cache') {
      if (y > dernier + 6 && y > 80) { mobileHaut.classList.add('est-cache'); }
      else if (y < dernier - 6 || y < 40) { mobileHaut.classList.remove('est-cache'); }
    }
    dernier = y;
  }
  window.addEventListener('scroll', surDefilement, { passive: true }); surDefilement();
  /* Hauteur de l'en-tête à l'état normal, mesurée sans transition (le héros plein cadre passe dessous quand la barre est transparente).
     Place réservée : quand la barre se réduit, une marge basse compense exactement la hauteur perdue, à chaque image
     de la transition. Le contenu ne bouge donc jamais : ni décalage, ni correction de défilement du navigateur,
     ni boucle réduite / normale (tremblement), quelle que soit la hauteur de la page. */
  var hauteurNormale = 0;
  function reserver(h) { if (entete) { entete.style.marginBottom = Math.max(0, hauteurNormale - h) + 'px'; } }
  function mesurer() {
    if (!entete) { return; }
    var etait = entete.classList.contains('is-compact');
    entete.classList.add('est-mesure'); entete.classList.remove('is-compact');
    hauteurNormale = entete.offsetHeight;
    if (etait) { entete.classList.add('is-compact'); }
    reserver(entete.offsetHeight);
    entete.classList.remove('est-mesure');
    corps.style.setProperty('--entete-h', hauteurNormale + 'px');
  }
  window.addEventListener('load', mesurer); window.addEventListener('resize', mesurer); mesurer();
  if (entete && 'ResizeObserver' in window) { new ResizeObserver(function () { reserver(entete.offsetHeight); }).observe(entete); }

  /* ---------- Annonce fermée : le choix est retenu pendant la visite (sessionStorage) ---------- */
  try { if (sessionStorage.getItem('perline-annonce-fermee') === '1') { var a0 = $('.annonce'); if (a0) { a0.remove(); } } } catch (e) { /* stockage indisponible */ }
  document.addEventListener('click', function (e) { if (e.target.closest('[data-annonce-fermer]')) { try { sessionStorage.setItem('perline-annonce-fermee', '1'); } catch (x) { /* rien */ } } });

  /* ---------- Annonce : alternance (jamais en « mouvement réduit », pause au survol/focus) ---------- */
  var msgs = $$('.annonce__msg');
  if (msgs.length > 1 && !reduit) {
    var idx = 0, pause = false;
    var zone = $('.annonce');
    ['mouseenter', 'focusin'].forEach(function (e) { zone.addEventListener(e, function () { pause = true; }); });
    ['mouseleave', 'focusout'].forEach(function (e) { zone.addEventListener(e, function () { pause = false; }); });
    setInterval(function () { if (pause) { return; } msgs[idx].classList.remove('est-actif'); idx = (idx + 1) % msgs.length; msgs[idx].classList.add('est-actif'); }, 5000);
  }

  /* ---------- Indicateur qui glisse d'un lien à l'autre ---------- */
  var indic = $('.entete__indic');
  if (indic) {
    var liens = $$('.entete__liens a, .entete__liens button.lien');
    var actif = $('.entete__liens a[aria-current="page"]');
    var place = function (el) {
      if (!el) { indic.style.width = '0'; return; }
      var liste = el.closest('.entete__liens').getBoundingClientRect(); var r = el.getBoundingClientRect();
      indic.style.width = (r.width - 28) + 'px'; indic.style.transform = 'translateX(' + (r.left - liste.left + 14) + 'px)';
    };
    liens.forEach(function (l) { l.addEventListener('mouseenter', function () { place(l); }); l.addEventListener('focus', function () { place(l); }); });
    $('.entete__liens').addEventListener('mouseleave', function () { place(actif); });
    window.addEventListener('load', function () { place(actif); }); window.addEventListener('resize', function () { place(actif); });
    place(actif);
  }

  /* ---------- Panneaux (menu déroulant, méga-menu, compte) : clic ou clavier, Échap ferme, clic ailleurs ferme ---------- */
  function fermerTout(sauf) {
    $$('[data-panneau].est-ouvert').forEach(function (p) {
      if (p === sauf) { return; }
      p.classList.remove('est-ouvert');
      var b = document.querySelector('[aria-controls="' + p.id + '"]'); if (b) { b.setAttribute('aria-expanded', 'false'); }
    });
  }
  $$('[data-ouvre-panneau]').forEach(function (b) {
    var p = document.getElementById(b.getAttribute('aria-controls'));
    var basculer = function (force) {
      var ouvrir = typeof force === 'boolean' ? force : !p.classList.contains('est-ouvert');
      fermerTout(ouvrir ? p : null); p.classList.toggle('est-ouvert', ouvrir); b.setAttribute('aria-expanded', String(ouvrir));
    };
    b.addEventListener('click', function (e) { e.stopPropagation(); basculer(); });
    if (b.dataset.declenche === 'survol' && window.matchMedia('(hover: hover)').matches) {
      var li = b.closest('li, .menu-compte'); var t;
      li.addEventListener('mouseenter', function () { clearTimeout(t); basculer(true); });
      li.addEventListener('mouseleave', function () { t = setTimeout(function () { basculer(false); }, 180); });
    }
    p.addEventListener('keydown', function (e) { if (e.key === 'Escape') { basculer(false); b.focus(); } });
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('[data-panneau], [data-ouvre-panneau]')) { fermerTout(null); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { fermerTout(null); } });

  /* ---------- Recherche : suggestions, tolérance aux fautes, récentes, raccourcis ---------- */
  var donnees = []; try { donnees = JSON.parse(($('#donneesRecherche') || {}).textContent || '[]'); } catch (e) { donnees = []; }
  function norm(s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function lev(a, b) { var m = []; for (var i = 0; i <= a.length; i++) { m[i] = [i]; } for (var j = 1; j <= b.length; j++) { m[0][j] = j; } for (i = 1; i <= a.length; i++) { for (j = 1; j <= b.length; j++) { m[i][j] = Math.min(m[i - 1][j] + 1, m[i][j - 1] + 1, m[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1)); } } return m[a.length][b.length]; }
  function trouve(q) {
    var mots = norm(q).split(/\s+/).filter(Boolean); if (!mots.length) { return []; }
    return donnees.filter(function (p) {
      var cibles = norm(p.nom).split(/[\s-]+/);
      return mots.every(function (m) { return cibles.some(function (c) { return c.indexOf(m) === 0 || (m.length > 3 && lev(c.slice(0, m.length + 1), m) <= (m.length > 5 ? 2 : 1)) || (m.length > 3 && lev(c, m) <= 2); }); });
    });
  }
  /* Adresse de la liste filtrée par la recherche */
  function versListe(q) {
    var base = (($('#donneesRecherche') || {}).dataset || {}).liste || '/produits';
    var u = new URL(base, window.location.origin);
    if (window.location.pathname === u.pathname) { u.search = window.location.search; ['page', 'dispo', 'pmin', 'pmax', 'sans'].forEach(function (k) { u.searchParams.delete(k); }); }
    else if (new URLSearchParams(window.location.search).get('cadre')) { u.searchParams.set('cadre', '1'); }
    if (q && q.trim()) { u.searchParams.set('q', q.trim()); } else { u.searchParams.delete('q'); }
    return u.pathname + u.search;
  }
  function recents() { try { return JSON.parse(localStorage.getItem('perline-recherches') || '[]'); } catch (e) { return []; } }
  function memoriser(q) { q = q.trim(); if (!q) { return; } var r = recents().filter(function (x) { return x !== q; }); r.unshift(q); try { localStorage.setItem('perline-recherches', JSON.stringify(r.slice(0, 4))); } catch (e) { /* stockage indisponible */ } }
  function rendre(zone, q) {
    var h = '';
    if (q.trim()) {
      var t = trouve(q);
      h += '<h4>Résultats</h4>';
      h += t.length ? '<ul>' + t.map(function (p) { return '<li><a href="' + versListe(p.nom) + '" data-mem="' + p.nom + '"><img src="' + p.img + '" alt="" width="44" height="44"><span>' + p.nom + ' · ' + p.prix + '</span></a></li>'; }).join('') + '</ul>'
        : '<p class="vide">Aucun résultat pour « ' + q.replace(/[<>&"]/g, '') + ' ». Essayez un autre mot, ou parcourez les cookies ci-dessous.</p>';
    }
    var r = recents();
    if (!q.trim() && r.length) { h += '<h4>Recherches récentes</h4><div class="puces">' + r.map(function (x) { return '<button type="button" data-puce="' + x.replace(/"/g, '') + '">' + x.replace(/[<>&]/g, '') + '</button>'; }).join('') + '</div>'; }
    if (!q.trim()) { h += '<h4>Nos cookies</h4><div class="puces">' + donnees.slice(0, 6).map(function (p) { return '<button type="button" data-puce="' + p.nom + '">' + p.nom + '</button>'; }).join('') + '</div>'; }
    zone.innerHTML = h;
  }
  var panneau = $('#rechPanneau'), plein = $('#rechPlein');
  function ouvrirRecherche(type, depuis) {
    var cible = type === 'plein' ? plein : panneau; if (!cible) { cible = plein || panneau; }
    if (cible === plein) { if (!plein.open) { plein.showModal(); } }
    else { fermerTout(null); cible.classList.add('est-ouvert'); }
    var inp = $('input[type="search"]', cible) || $('[data-rech-input]');
    if (inp) { inp.focus(); rendre($('[data-sugg]', cible), inp.value || ''); }
    cible._depuis = depuis;
  }
  function fermerRecherche() {
    if (plein && plein.open) { plein.close(); }
    if (panneau && panneau.classList.contains('est-ouvert')) { panneau.classList.remove('est-ouvert'); }
  }
  $$('[data-rech-ouvre]').forEach(function (b) { b.addEventListener('click', function (e) { e.stopPropagation(); ouvrirRecherche(b.dataset.rechOuvre, b); }); });
  $$('[data-rech-ferme]').forEach(function (b) { b.addEventListener('click', fermerRecherche); });
  if (plein) { plein.addEventListener('close', function () { var b = plein._depuis; if (b && b.focus) { b.focus(); } }); }
  $$('[data-rech-input]').forEach(function (inp) {
    inp.addEventListener('focus', function () { if (inp.closest('.rech-allonge') && panneau) { fermerTout(null); panneau.classList.add('est-ouvert'); rendre($('[data-sugg]', panneau), inp.value); } });
    inp.addEventListener('input', function () { var z = $('[data-sugg]', inp.closest('dialog, .rech-panneau, .rech-allonge') && (inp.closest('dialog') || panneau) || document); if (z) { rendre(z, inp.value); } });
  });
  document.addEventListener('click', function (e) {
    var p = e.target.closest('[data-puce]');
    if (p) { var cont = p.closest('dialog') || panneau; var inp = $('input[type="search"]', cont) || $('[data-rech-input]'); inp.value = p.dataset.puce; rendre($('[data-sugg]', cont), inp.value); inp.focus(); }
    var m = e.target.closest('[data-mem]');
    if (m) { memoriser(m.dataset.mem); }
    if (panneau && panneau.classList.contains('est-ouvert') && !e.target.closest('#rechPanneau, [data-rech-ouvre], .rech-allonge')) { panneau.classList.remove('est-ouvert'); }
  });
  /* La recherche de la barre mène à la liste des cookies filtrée (les autres réglages de la page sont conservés) */
  $$('form[role="search"]').forEach(function (f) { f.addEventListener('submit', function (e) { e.preventDefault(); var i = $('input[type="search"]', f); var q = i.value.trim(); if (q) { memoriser(q); } window.location.href = versListe(q); }); });
  document.addEventListener('keydown', function (e) {
    var tag = (document.activeElement || {}).tagName;
    var saisie = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT';
    if ((e.key === '/' && !saisie) || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) {
      var decl = $('[data-rech-ouvre]') || $('[data-rech-input]');
      if (decl) { e.preventDefault(); if (decl.matches('[data-rech-ouvre]')) { ouvrirRecherche(decl.dataset.rechOuvre, decl); } else { decl.focus(); } }
    }
    if (e.key === 'Escape' && panneau && panneau.classList.contains('est-ouvert')) { panneau.classList.remove('est-ouvert'); }
  });

  /* ---------- Menu ☰ mobile ---------- */
  var menu = $('#menuMobile'), fond = $('#fondMobile'), declMenu = $('[data-menu-ouvre]');
  function ouvrirMenu(o) {
    if (!menu) { return; }
    if (o && declMenu) { var rb0 = declMenu.getBoundingClientRect(); menu.style.setProperty('--menu-top', Math.round(rb0.bottom + 6) + 'px'); menu.style.setProperty('--menu-left', Math.max(8, Math.round(rb0.left)) + 'px'); }
    menu.classList.toggle('est-ouvert', o); fond.classList.toggle('est-ouvert', o);
    if (declMenu) { declMenu.setAttribute('aria-expanded', String(o)); }
    corps.style.overflow = o ? 'hidden' : '';
    if (o) { var f = $('a, button, summary', menu); if (f) { f.focus(); } } else if (declMenu) { declMenu.focus(); }
  }
  if (declMenu) { declMenu.addEventListener('click', function () { ouvrirMenu(true); }); }
  $$('[data-menu-ferme]').forEach(function (b) { b.addEventListener('click', function () { ouvrirMenu(false); }); });
  if (menu) { menu.addEventListener('keydown', function (e) { if (e.key === 'Escape') { ouvrirMenu(false); } }); }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && menu && menu.classList.contains('est-ouvert')) { ouvrirMenu(false); } });
  $$('.barre-bas a, .barre-bas button').forEach(function (b) { b.addEventListener('click', function () { if (menu && menu.classList.contains('est-ouvert')) { ouvrirMenu(false); } }); });
  if (d.menuOuvert === 'oui' && racine.classList.contains('mode-mobile')) { ouvrirMenu(true); }

  /* ---------- Champ de recherche mobile « sous la barre » ---------- */
  var rb = $('[data-rech-barre]');
  if (rb) { rb.addEventListener('click', function () { var z = $('#rechBarre'); var o = z.classList.toggle('est-ouvert'); rb.setAttribute('aria-expanded', String(o)); if (o) { $('input', z).focus(); } }); }

  /* ---------- Barre du bas : retirée quand le clavier virtuel est ouvert ---------- */
  var bas = $('.barre-bas');
  if (bas && window.visualViewport) {
    var haut0 = window.visualViewport.height;
    window.visualViewport.addEventListener('resize', function () { bas.classList.toggle('est-masquee', window.visualViewport.height < haut0 - 150); });
  }

  /* ---------- Modale panier (maquette de la modale existante) ---------- */
  var modale = $('#modalePanier');
  $$('[data-ouvre-panier]').forEach(function (b) { b.addEventListener('click', function () { if (modale && !modale.open) { modale.showModal(); } }); });
  $$('[data-ferme-panier]').forEach(function (b) { b.addEventListener('click', function () { modale.close(); }); });
  if (modale) { modale.addEventListener('click', function (e) { if (e.target === modale) { modale.close(); } }); }

  /* ---------- Bandeau cookies ---------- */
  $$('[data-cookies-ok]').forEach(function (b) { b.addEventListener('click', function () { b.closest('.bandeau-cookies').remove(); }); });
})();
