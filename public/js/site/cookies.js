/* Liste des cookies : recherche tolérante aux fautes, filtres, tri, « Voir plus ». JavaScript léger, aucune bibliothèque.
   Sans JavaScript, la page affiche déjà tous les cookies (rendus par le serveur) : ce script les remplace par la liste filtrable. */
(function () {
  'use strict';
  var racine = document.getElementById('cookiesListe');
  if (!racine) { return; }
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var donnees = JSON.parse($('#donneesCookies').textContent);
  var PAGE = 12;
  var mode = racine.dataset.pagination;       // voirplus | pages | infini
  var emplacement = racine.dataset.filtres;   // haut | lateral
  /* Grille « auto » : 3 · 2 · 2, puis 4 · 3 · 2 au-delà de 12 cookies */
  if (racine.dataset.grille === 'auto') { racine.dataset.grille = donnees.length > PAGE ? 'g4' : 'g3'; }
  var etat = { q: '', tri: racine.dataset.tri || 'nom', dispo: false, pmin: null, pmax: null, sans: [], visibles: PAGE, page: 1 };

  var ICONES = {
    plus: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    fermer: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>'
  };
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  /* ---------- Recherche tolérante aux fautes ---------- */
  function norm(s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function lev(a, b) { var m = []; for (var i = 0; i <= a.length; i++) { m[i] = [i]; } for (var j = 1; j <= b.length; j++) { m[0][j] = j; } for (i = 1; i <= a.length; i++) { for (j = 1; j <= b.length; j++) { m[i][j] = Math.min(m[i - 1][j] + 1, m[i][j - 1] + 1, m[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1)); } } return m[a.length][b.length]; }
  function correspond(p, q) {
    var mots = norm(q).split(/\s+/).filter(Boolean); if (!mots.length) { return true; }
    var cibles = norm(p.nom).split(/[\s\-()]+/);
    return mots.every(function (m) { return cibles.some(function (c) { return c.indexOf(m) === 0 || (m.length > 3 && (lev(c.slice(0, m.length + 1), m) <= (m.length > 5 ? 2 : 1) || lev(c, m) <= 2)); }); });
  }

  /* ---------- Filtrage et tri ---------- */
  function resultats() {
    var r = donnees.filter(function (p) {
      if (etat.q && !correspond(p, etat.q)) { return false; }
      if (etat.dispo && p.stock <= 0) { return false; }
      if (etat.pmin !== null && p.prix < etat.pmin) { return false; }
      if (etat.pmax !== null && p.prix > etat.pmax) { return false; }
      for (var i = 0; i < etat.sans.length; i++) { if (p.allergenes.indexOf(etat.sans[i]) !== -1 || !p.connus) { return false; } }   // allergènes inconnus : jamais présentés comme « sans »
      return true;
    });
    var cle = etat.tri;
    r.sort(function (a, b) {
      if (cle === 'prix_asc') { return a.prix - b.prix || a.nom.localeCompare(b.nom, 'fr'); }
      if (cle === 'prix_desc') { return b.prix - a.prix || a.nom.localeCompare(b.nom, 'fr'); }
      if (cle === 'nouveautes') { return b.id - a.id; }
      return a.nom.localeCompare(b.nom, 'fr');
    });
    return r;
  }

  /* ---------- Rendu ---------- */
  // Nom de la carte : même balisage que le gabarit _carte_cookie.html.twig (sur une ligne en mobile, « Cookie » masqué
  // visuellement mais gardé dans le HTML), sinon la liste refaite ici perdrait ce réglage
  function nomCarte(nom) {
    var court = nom.indexOf('Cookie ') === 0 && nom.length > 7 ? nom.slice(7) : null;
    return '<h3 data-une-ligne style="--lettres: ' + (court || nom).length + '">' + (court ? '<span class="carte__prefixe">Cookie </span>' + esc(court) : esc(nom)) + '</h3>';
  }
  function carte(p) {
    var badge = p.stock <= 0 ? '<span class="badge badge--brun carte__badge badge-indisponible">Indisponible</span>' : (p.nouveaute ? '<span class="badge badge--rose carte__badge">Nouveauté</span>' : (p.faible ? '<span class="badge badge--or carte__badge">Stock limité</span>' : ''));
    var bouton = p.stock > 0
      ? '<form method="post" action="' + esc(p.ajout) + '" data-ajout data-nom="' + esc(p.nom) + '"><input type="hidden" name="quantite" value="1"><button class="ajout" type="submit" aria-label="Ajouter ' + esc(p.nom) + ' au panier">' + ICONES.plus + '</button></form>'
      : '<button class="ajout" type="button" disabled aria-label="' + esc(p.nom) + ' : indisponible">' + ICONES.fermer + '</button>';
    return '<article class="carte" id="product-' + esc(p.id) + '" data-produit="' + esc(p.id) + '">' + badge +
      '<a class="carte__lien" href="' + esc(p.lien) + '" aria-label="' + esc(p.nom) + ', ' + esc(p.prixTxt) + '"><div class="carte__photo"><img src="' + esc(p.img) + '" alt="" width="480" height="480" loading="lazy" decoding="async"></div>' + nomCarte(p.nom) + '<p class="carte__prix">' + esc(p.prixTxt) + '</p></a>' +
      '<div class="carte__bas">' + bouton + '</div></article>';
  }
  function filtresActifs() {
    var a = [];
    if (etat.q) { a.push(['q', 'Recherche : « ' + etat.q + ' »']); }
    if (etat.dispo) { a.push(['dispo', 'En stock']); }
    if (etat.pmin !== null) { a.push(['pmin', 'Dès ' + etat.pmin.toString().replace('.', ',') + ' €']); }
    if (etat.pmax !== null) { a.push(['pmax', 'Jusqu\'à ' + etat.pmax.toString().replace('.', ',') + ' €']); }
    etat.sans.forEach(function (s) { a.push(['sans:' + s, 'Sans ' + s.toLowerCase()]); });
    return a;
  }
  function rendre() {
    var r = resultats(); var total = r.length;
    var grille = $('#grille'), pied = $('#pied');
    var aucun = total === 0;
    $('#aucun').hidden = !aucun; grille.hidden = aucun;
    var affiches;
    if (mode === 'pages') { var pages = Math.max(1, Math.ceil(total / PAGE)); etat.page = Math.min(etat.page, pages); affiches = r.slice((etat.page - 1) * PAGE, etat.page * PAGE); }
    else { affiches = r.slice(0, etat.visibles); }
    grille.innerHTML = affiches.map(carte).join('');
    if (window.perlineUneLigne) { window.perlineUneLigne(); }
    var a = filtresActifs();
    $('#actifs').innerHTML = a.map(function (f) { return '<button type="button" class="pastille-filtre" data-retire="' + esc(f[0]) + '" aria-label="Retirer le filtre : ' + esc(f[1]) + '">' + esc(f[1]) + ICONES.fermer + '</button>'; }).join('') + (a.length > 1 ? '<button type="button" class="lien-effacer" data-effacer>Tout effacer</button>' : '');
    var nbf = a.filter(function (f) { return f[0] !== 'q'; }).length;
    var badge = $('#nbFiltres'); badge.textContent = String(nbf); badge.hidden = nbf === 0;
    $('#compte').textContent = total === 0 ? 'Aucun résultat' : (total === 1 ? '1 cookie' : total + ' cookies') + (mode !== 'pages' && affiches.length < total ? ' · ' + affiches.length + ' affichés' : '');
    var voir = $('#btnVoir'); if (voir) { voir.textContent = total === 0 ? 'Aucun résultat' : 'Voir ' + total + (total > 1 ? ' résultats' : ' résultat'); }
    // pied : voir plus / pages / sentinelle
    var h = '';
    if (!aucun && mode === 'voirplus' && affiches.length < total) {
      h = '<div class="progression" role="progressbar" aria-valuemin="0" aria-valuemax="' + total + '" aria-valuenow="' + affiches.length + '" aria-label="Cookies affichés"><i style="width:' + Math.round(affiches.length / total * 100) + '%"></i></div><p>' + affiches.length + ' cookies sur ' + total + '</p><button class="btn btn--secondary" type="button" data-plus>Voir plus de cookies</button>';
    } else if (!aucun && mode === 'pages' && total > PAGE) {
      var n = Math.ceil(total / PAGE); h = '<nav aria-label="Pagination" class="pagination"><button type="button" data-page="' + (etat.page - 1) + '"' + (etat.page <= 1 ? ' disabled' : '') + ' aria-label="Page précédente">‹</button>';
      for (var i = 1; i <= n; i++) { h += '<button type="button" data-page="' + i + '"' + (i === etat.page ? ' aria-current="page"' : '') + ' aria-label="Page ' + i + '">' + i + '</button>'; }
      h += '<button type="button" data-page="' + (etat.page + 1) + '"' + (etat.page >= n ? ' disabled' : '') + ' aria-label="Page suivante">›</button></nav>';
    } else if (!aucun && mode === 'infini' && affiches.length < total) {
      h = '<div id="sentinelle" class="sentinelle" aria-hidden="true">Chargement…</div><button class="btn btn--ghost btn--sm" type="button" data-plus>Charger la suite (clavier)</button><p class="note-infini">Le pied de page reste accessible : la suite se charge par paquets de ' + PAGE + '.</p>';
    }
    pied.innerHTML = h;
    var s = $('#sentinelle');
    if (s && 'IntersectionObserver' in window) { new IntersectionObserver(function (es, o) { if (es[0].isIntersecting) { o.disconnect(); etat.visibles += PAGE; rendre(); } }, { rootMargin: '200px' }).observe(s); }
    synchroniserUrl();
  }

  /* ---------- Adresse partageable ---------- */
  function synchroniserUrl() {
    var u = new URL(location.href); var p = u.searchParams;
    ['q', 'dispo', 'pmin', 'pmax', 'sans', 'trie'].forEach(function (k) { p.delete(k); });
    if (etat.q) { p.set('q', etat.q); } if (etat.dispo) { p.set('dispo', '1'); }
    if (etat.pmin !== null) { p.set('pmin', etat.pmin); } if (etat.pmax !== null) { p.set('pmax', etat.pmax); }
    if (etat.sans.length) { p.set('sans', etat.sans.join(',')); }
    var qs = p.toString();
    history.replaceState(null, '', u.pathname + (qs ? '?' + qs : '') + u.hash);
  }
  (function lire() {
    var p = new URLSearchParams(location.search);
    etat.q = p.get('q') || ''; etat.dispo = p.get('dispo') === '1';
    if (p.get('pmin') !== null && p.get('pmin') !== '') { etat.pmin = parseFloat(p.get('pmin')); }
    if (p.get('pmax') !== null && p.get('pmax') !== '') { etat.pmax = parseFloat(p.get('pmax')); }
    etat.sans = p.get('sans') ? p.get('sans').split(',') : [];
    var f = document.getElementById('formFiltres');
    f.elements.dispo.checked = etat.dispo; f.elements.pmin.value = etat.pmin !== null ? etat.pmin : ''; f.elements.pmax.value = etat.pmax !== null ? etat.pmax : '';
    $('#tri').value = etat.tri;
  })();

  /* ---------- Allergènes à exclure : ceux qui existent dans les données ---------- */
  var tous = {}; donnees.forEach(function (p) { p.allergenes.forEach(function (a) { tous[a] = true; }); });
  $('#listeAllergenes').innerHTML = Object.keys(tous).sort().map(function (a) { return '<label class="case"><input type="checkbox" name="sans" value="' + esc(a) + '"' + (etat.sans.indexOf(a) !== -1 ? ' checked' : '') + '><span>Sans ' + esc(a.toLowerCase()) + '</span></label>'; }).join('') || '<p class="aide-filtre">Information à venir.</p>';

  /* ---------- Panneau de filtres : tiroir (haut) ou colonne (latéral, ordinateur) ---------- */
  var panneau = $('#panneauFiltres'), form = $('#formFiltres'), lateral = $('#zoneLaterale');
  var large = window.matchMedia('(min-width: 1024px)');
  function placer() {
    var dansColonne = emplacement === 'lateral' && large.matches;
    racine.classList.toggle('avec-lateral', dansColonne);
    (dansColonne ? lateral : panneau.querySelector('.panneau-filtres__haut').parentNode).insertBefore(form, dansColonne ? null : panneau.querySelector('.panneau-filtres__bas'));
    if (dansColonne && panneau.open) { panneau.close(); }
    $('#btnFiltrer').hidden = dansColonne;
  }
  large.addEventListener('change', placer); placer();
  $('#btnFiltrer').addEventListener('click', function () { panneau.showModal(); });
  $$('[data-ferme-filtres]').forEach(function (b) { b.addEventListener('click', function () { panneau.close(); }); });
  panneau.addEventListener('click', function (e) { if (e.target === panneau) { panneau.close(); } });
  panneau.addEventListener('close', function () { $('#btnFiltrer').focus(); });

  function lireFormulaire() {
    etat.dispo = form.elements.dispo.checked;
    var mn = parseFloat(form.elements.pmin.value), mx = parseFloat(form.elements.pmax.value);
    etat.pmin = isNaN(mn) ? null : mn; etat.pmax = isNaN(mx) ? null : mx;
    etat.sans = $$('input[name="sans"]:checked', form).map(function (c) { return c.value; });
    etat.visibles = PAGE; etat.page = 1; rendre();
  }
  form.addEventListener('change', lireFormulaire); form.addEventListener('input', function (e) { if (e.target.type === 'number') { lireFormulaire(); } });
  form.addEventListener('submit', function (e) { e.preventDefault(); });


  /* ---------- Clics délégués ---------- */
  document.addEventListener('click', function (e) {
    var r = e.target.closest('[data-retire]');
    if (r) {
      var k = r.dataset.retire;
      if (k === 'q') { etat.q = ''; } else if (k === 'dispo') { etat.dispo = false; form.elements.dispo.checked = false; } else if (k === 'pmin') { etat.pmin = null; form.elements.pmin.value = ''; } else if (k === 'pmax') { etat.pmax = null; form.elements.pmax.value = ''; }
      else if (k.indexOf('sans:') === 0) { var v = k.slice(5); etat.sans = etat.sans.filter(function (x) { return x !== v; }); $$('input[name="sans"]', form).forEach(function (c) { if (c.value === v) { c.checked = false; } }); }
      etat.visibles = PAGE; etat.page = 1; rendre(); return;
    }
    if (e.target.closest('[data-effacer]')) { etat.q = ''; etat.dispo = false; etat.pmin = null; etat.pmax = null; etat.sans = []; form.reset(); etat.visibles = PAGE; etat.page = 1; rendre(); return; }
    if (e.target.closest('[data-plus]')) { var avant = etat.visibles; etat.visibles += PAGE; rendre(); var cartes = $$('#grille .carte'); if (cartes[avant]) { var lien = cartes[avant].querySelector('a'); if (lien) { lien.focus({ preventScroll: false }); } } return; }
    var pg = e.target.closest('[data-page]'); if (pg) { etat.page = parseInt(pg.dataset.page, 10); rendre(); window.scrollTo({ top: $('#cookiesListe').offsetTop - 80, behavior: 'smooth' }); }
  });
  $('#tri').addEventListener('change', function (e) { etat.tri = e.target.value; etat.page = 1; rendre(); });

  $$('[data-avec-js]').forEach(function (e) { e.hidden = false; });
  rendre();
})();
