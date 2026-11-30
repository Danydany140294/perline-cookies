/* Paiement : étapes en accordéon (une ouverte à la fois), création du compte pendant le paiement (visiteur),
   choix de l'adresse, livraison ou retrait (frais et total mis à jour), redirection vers Stripe.
   Le serveur revérifie tout (adresse desservie, stock, mode proposé) : un refus est expliqué par un message. */
(function () {
  'use strict';
  var pay = document.getElementById('pay');
  if (!pay) { return; }
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var connecte = pay.dataset.connecte === '1';
  var courante = parseInt(pay.dataset.depart, 10) || 1;
  var reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  /* Avertissement de la page : rôle « alert » seulement quand il est affiché (un message caché n'est jamais annoncé) */
  function alerte(el, oui) { if (!el) { return; } el.hidden = !oui; if (oui) { el.setAttribute('role', 'alert'); } else { el.removeAttribute('role'); } }
  function message(t, type) { if (window.afficherBandeau) { window.afficherBandeau(t, type || 'error'); } }

  /* ---------- Étapes ---------- */
  function afficher(n, focus) {
    if (!connecte && n > 1) { n = 1; }
    courante = n;
    $$('.pay-etape', pay).forEach(function (s) {
      var e = parseInt(s.dataset.etape, 10);
      s.classList.toggle('est-courante', e === n); s.classList.toggle('est-faite', e < n); s.classList.toggle('est-a-venir', e > n);
      $('.pay-etape__corps', s).hidden = e !== n;
      var t = $('h2', s); t.setAttribute('tabindex', '-1');
      var modif = $('.modifier', s); if (modif) { modif.remove(); }
      if (e < n) { var b = document.createElement('button'); b.type = 'button'; b.className = 'modifier btn btn--ghost btn--sm'; b.textContent = 'Modifier'; b.setAttribute('aria-label', 'Modifier l\'étape ' + e); b.dataset.suivant = String(e); t.appendChild(b); }
    });
    $$('.etapes [data-e]').forEach(function (li) { var e = parseInt(li.dataset.e, 10); li.classList.toggle('fait', e < n); if (e === n) { li.setAttribute('aria-current', 'step'); } else { li.removeAttribute('aria-current'); } });
    if (focus) { var h = $('.pay-etape[data-etape="' + n + '"] h2', pay); if (h) { h.focus(); h.scrollIntoView({ block: 'start', behavior: reduit ? 'auto' : 'smooth' }); } }
  }
  pay.addEventListener('click', function (e) {
    var b = e.target.closest('[data-suivant]');
    if (b) {
      var cible = parseInt(b.dataset.suivant, 10);
      if (cible === 3 && mode === 'livraison' && !adresseChoisie) { alerte($('#adresse-warning'), true); }
      afficher(cible, true);
    }
    var m = e.target.closest('[data-montre-mdp]');
    if (m) { var i = document.getElementById(m.getAttribute('aria-controls') || 'mot_de_passe') || $('#mot_de_passe'); var voir = i.type === 'password'; i.type = voir ? 'text' : 'password'; m.textContent = voir ? 'Masquer' : 'Afficher'; m.setAttribute('aria-pressed', String(voir)); }
  });

  /* ---------- Visiteur : onglets « J'ai déjà un compte » / « Je crée mon compte » (flèches du clavier) ---------- */
  var onglets = $$('.pay-onglets [role="tab"]', pay);
  function choisirOnglet(o, focus) {
    onglets.forEach(function (x) { var on = x === o; x.setAttribute('aria-selected', String(on)); x.tabIndex = on ? 0 : -1; document.getElementById(x.getAttribute('aria-controls')).hidden = !on; });
    if (focus) { o.focus(); }
  }
  onglets.forEach(function (o, n) {
    o.addEventListener('click', function () { choisirOnglet(o, false); });
    o.addEventListener('keydown', function (e) { if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); choisirOnglet(onglets[(n + (e.key === 'ArrowRight' ? 1 : onglets.length - 1)) % onglets.length], true); } });
  });

  /* ---------- Visiteur : connexion sans quitter la page. Même formulaire que la page de connexion (jeton, limite de
     tentatives, e-mail confirmé) : le serveur revient sur /paiement, connecté, panier repris ; un refus renvoie vers
     la page de connexion, dont on lit le message. ---------- */
  var formConnexion = $('#formConnexion');
  if (formConnexion) {
    var erreurCx = $('#erreurConnexion');
    formConnexion.addEventListener('submit', function (e) {
      e.preventDefault();
      var btnCx = $('#btnConnexion'); btnCx.disabled = true; btnCx.setAttribute('aria-busy', 'true');
      var donneesCx = new FormData(formConnexion);
      (window.perlineAttendre ? window.perlineAttendre() : Promise.resolve())
        .then(function () { return fetch(formConnexion.action, { method: 'POST', body: donneesCx, credentials: 'same-origin' }); })
        .then(function (r) {
          var chemin = new URL(r.url, location.href).pathname;
          if (r.ok && chemin === location.pathname) { location.reload(); return null; }
          return r.text();
        })
        .then(function (html) {
          if (html === null) { return; }
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var msg = doc.querySelector('.connexion .message--erreur');
          var texte = msg ? msg.textContent.replace(/\s+/g, ' ').replace(/^\s*Connexion impossible\s*/, '').replace(/Vérifiez votre saisie.*$/, '').trim() : 'Adresse e-mail ou mot de passe incorrect.';
          $('[data-texte]', erreurCx).textContent = ' ' + texte;
          $('[data-confirmation]', erreurCx).hidden = !/confirm/i.test(texte);
          alerte(erreurCx, true); erreurCx.focus();
          btnCx.disabled = false; btnCx.removeAttribute('aria-busy');
          // Le formulaire a besoin d'un nouveau jeton après une tentative : celui de la page de connexion renvoyée
          var j = doc.querySelector('input[name="_csrf_token"]'); if (j) { formConnexion.elements._csrf_token.value = j.value; }
        })
        .catch(function () { $('[data-texte]', erreurCx).textContent = ' Connexion impossible pour le moment. Réessayez.'; alerte(erreurCx, true); btnCx.disabled = false; btnCx.removeAttribute('aria-busy'); });
    });
  }

  /* ---------- Visiteur : création du compte (POST /paiement/creer-compte), puis retour sur cette page, connecté ---------- */
  var formCompte = $('#formCompte');
  if (formCompte) {
    var NOMS = { prenom: 'Prénom', nom: 'Nom', email: 'Adresse e-mail', mot_de_passe: 'Mot de passe', telephone: 'Téléphone' };
    function erreurs(liste) {
      $$('.champ', formCompte).forEach(function (c) { c.classList.remove('est-erreur'); });
      $$('.erreur-champ', formCompte).forEach(function (p) { p.hidden = true; p.textContent = ''; });
      $$('input', formCompte).forEach(function (inp) { inp.removeAttribute('aria-invalid'); });
      var resume = $('#resumeErreurs'), cles = Object.keys(liste || {});
      if (!cles.length) { alerte(resume, false); return; }
      var items = [];
      cles.forEach(function (k) {
        var texte = [].concat(liste[k]).join(' ');
        var champ = document.getElementById(k), zone = document.getElementById('e-' + k);
        if (champ && zone) { zone.textContent = texte; zone.hidden = false; champ.setAttribute('aria-invalid', 'true'); champ.setAttribute('aria-describedby', 'e-' + k); champ.closest('.champ').classList.add('est-erreur'); items.push('<li><a href="#' + k + '">' + (NOMS[k] || '') + ' : ' + texte.replace(/[<>&"]/g, '') + '</a></li>'); }
        else { items.push('<li>' + texte.replace(/[<>&"]/g, '') + '</li>'); }
      });
      $('h2', resume).textContent = items.length > 1 ? 'Il y a ' + items.length + ' problèmes à corriger' : 'Il y a un problème à corriger';
      $('ul', resume).innerHTML = items.join('');
      alerte(resume, true); resume.focus();
    }
    formCompte.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!$('#cgv').checked) { erreurs({ general: 'Merci d\'accepter les conditions générales de vente et la politique de confidentialité.' }); return; }
      var btn = $('#btnCompte'); btn.disabled = true; btn.setAttribute('aria-busy', 'true');
      var d = { _token: formCompte.dataset.jeton };
      ['prenom', 'nom', 'email', 'mot_de_passe', 'telephone'].forEach(function (k) { d[k] = formCompte.elements[k].value; });
      fetch(formCompte.action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(d) })
        .then(function (r) { return r.json().catch(function () { return { success: false, error: 'Création du compte impossible pour le moment. Réessayez.' }; }); })
        .then(function (r) {
          if (r && r.success) { window.location.href = r.redirect || window.location.pathname; return; }
          erreurs(r && r.errors ? r.errors : { general: (r && r.error) || 'Création du compte impossible pour le moment. Réessayez.' });
          btn.disabled = false; btn.removeAttribute('aria-busy');
        })
        .catch(function () { erreurs({ general: 'Connexion impossible. Vérifiez votre connexion et réessayez.' }); btn.disabled = false; btn.removeAttribute('aria-busy'); });
    });
    /* Récapitulatif du visiteur : lu sur /panier/api */
    var recap = $('#recapVisiteur');
    if (recap) {
      var lectureRecap = fetch(recap.dataset.api, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
      if (window.perlineSuivre) { window.perlineSuivre(lectureRecap); }
      lectureRecap.then(function (r) { return r.json(); }).then(function (p) {
        var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
        var eur = function (n) { return (Number(n) || 0).toFixed(2).replace('.', ',') + ' €'; };
        recap.innerHTML = '<ul class="pay-lignes">' + (p.items || []).map(function (l) { return '<li><div><strong>' + esc(l.quantite) + ' × ' + esc(l.nom) + '</strong></div><span class="pay-prix">' + eur(l.sous_total) + '</span></li>'; }).join('') + '</ul>' +
          '<dl class="pay-totaux"><div><dt>Sous-total</dt><dd>' + eur(p.total) + '</dd></div><div><dt>Livraison</dt><dd>' + (Number(p.frais_livraison) === 0 ? 'Offerte' : 'dès ' + eur(p.frais_livraison)) + '</dd></div></dl>';
      }).catch(function () { recap.innerHTML = '<p class="aide">Récapitulatif indisponible pour le moment.</p>'; });
    }
  }

  /* ---------- Client connecté : mode, adresse, paiement ---------- */
  var mode = pay.dataset.mode || '';
  var adresseChoisie = null;
  if (connecte) {
    var LIB = JSON.parse(pay.dataset.libelles || '{}');
    var possible = pay.dataset.livraisonPossible === '1';
    var btn = $('#checkout-btn');
    var libelle = function () { return $('[data-libelle-payer]', btn); };

    var majMode = function () {
      var choisi = $('input[name="mode"]:checked', pay);
      if (!choisi) { return; }
      mode = choisi.value;
      $('#bloc-adresse').hidden = mode !== 'livraison';
      $('#bloc-retrait').hidden = mode !== 'retrait';
      $('#recap-frais').textContent = LIB[mode].frais;
      $('#recap-frais-label').textContent = LIB[mode].label;
      var est = $('#recap-estimation'); if (est) { est.textContent = LIB[mode].estimation; }
      var bar = $('#recap-livraison-offerte'); if (bar) { bar.hidden = mode !== 'livraison'; }
      $('#recap-total').textContent = LIB[mode].total;
      var m = $('#rTotalM'); if (m) { m.textContent = LIB[mode].total; }
      $('#aPayer').textContent = LIB[mode].total;
      libelle().textContent = 'Payer ' + LIB[mode].total;
      btn.disabled = mode === 'livraison' && !possible;
      alerte($('#adresse-warning'), false);
    };
    $$('input[name="mode"]', pay).forEach(function (r) { r.addEventListener('change', majMode); });
    majMode();

    /* Adresses : cartes sélectionnables (souris, clavier) ; l'adresse choisie est gardée par le serveur */
    var choisir = function (carte) {
      if (!carte || carte.getAttribute('aria-disabled') === 'true') { return; }
      $$('.adresse-card', pay).forEach(function (c) { c.classList.remove('selected'); c.setAttribute('aria-checked', 'false'); });
      carte.classList.add('selected'); carte.setAttribute('aria-checked', 'true');
      adresseChoisie = carte.dataset.id;
      fetch(pay.dataset.choisir, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ adresse_id: parseInt(adresseChoisie, 10) }) });
      alerte($('#adresse-warning'), false);
    };
    $$('.adresse-card', pay).forEach(function (c) {
      c.addEventListener('click', function () { choisir(c); });
      c.addEventListener('keydown', function (e) { if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); choisir(c); } });
    });
    choisir($('.adresse-card.selected', pay));

    var caseA = $('#caseAllerg');
    if (caseA) { caseA.addEventListener('change', function () { if (caseA.checked) { alerte($('#allergenes-warning'), false); caseA.removeAttribute('aria-invalid'); } }); }

    btn.addEventListener('click', function () {
      if (mode === 'livraison' && !adresseChoisie) { alerte($('#adresse-warning'), true); afficher(2, true); return; }
      var allerg = $('#caseAllerg');
      if (allerg && !allerg.checked) {
        alerte($('#allergenes-warning'), true);
        allerg.setAttribute('aria-invalid', 'true'); allerg.setAttribute('aria-describedby', 'allergenes-warning'); allerg.focus();
        return;
      }
      btn.disabled = true; btn.setAttribute('aria-busy', 'true'); libelle().textContent = 'Redirection vers le paiement…';
      var retablir = function () { btn.disabled = false; btn.removeAttribute('aria-busy'); libelle().textContent = 'Payer ' + LIB[mode].total; };
      fetch(pay.dataset.session, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ mode: mode, allergenes_verifies: !!(allerg && allerg.checked) }) })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.redirect) { window.location.href = d.redirect; return; } // session expirée : reconnexion
          if (d.sessionId && typeof Stripe !== 'undefined') { Stripe(pay.dataset.stripe).redirectToCheckout({ sessionId: d.sessionId }); return; }
          message(d.error || 'Erreur lors du paiement', d.stock_insuffisant ? 'warning' : 'error');
          retablir();
        })
        .catch(function () { message('Erreur réseau : merci de réessayer.', 'error'); retablir(); });
    });
  }

  afficher(courante, false);
})();
