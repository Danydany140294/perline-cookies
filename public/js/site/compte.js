/* Espace client : onglets (adresse #onglet, clavier), modification des informations (prénom, nom, téléphone, date de
   naissance), photo de profil compressée dans le navigateur avant l'envoi. Messages : afficherBandeau. */
(function () {
  'use strict';
  var racine = document.getElementById('compte');
  if (!racine) { return; }
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  function message(t, type) { if (window.afficherBandeau) { window.afficherBandeau(t, type || 'error'); } }

  /* ---------- Onglets ---------- */
  var CLES = ['profil', 'commandes', 'informations', 'adresses'];
  function onglet(cle, focus) {
    if (CLES.indexOf(cle) === -1) { cle = 'profil'; }
    $$('.compte__panneau', racine).forEach(function (p) { p.hidden = p.id !== 'tab-' + cle; });
    $$('[data-tab]', racine).forEach(function (a) {
      var on = a.dataset.tab === cle;
      a.setAttribute('aria-selected', String(on)); a.tabIndex = on ? 0 : -1;
      if (on) { a.setAttribute('aria-current', 'page'); } else { a.removeAttribute('aria-current'); }
    });
    if (focus) { var p = $('#tab-' + cle); if (p) { p.focus({ preventScroll: true }); } }
  }
  $$('[data-tab]', racine).forEach(function (a) {
    a.addEventListener('click', function (e) { e.preventDefault(); history.replaceState(null, '', '#' + a.dataset.tab); onglet(a.dataset.tab, true); });
    a.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') { return; }
      var liste = $$('[data-tab]', racine), i = liste.indexOf(a) + (e.key === 'ArrowRight' ? 1 : -1);
      var cible = liste[(i + liste.length) % liste.length]; cible.focus(); cible.click();
    });
  });
  $$('[data-vers]', racine).forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); history.replaceState(null, '', '#' + a.dataset.vers); onglet(a.dataset.vers, true); }); });
  window.addEventListener('hashchange', function () { onglet(location.hash.slice(1), false); });
  onglet(location.hash.slice(1), false);

  /* ---------- Mes informations : lecture seule, puis « Modifier » ---------- */
  var form = $('#formInfos'), champs = ['prenom', 'nom', 'telephone', 'dateNaissance'];
  var btnModifier = $('#btn-modifier'), btnEnregistrer = $('#btn-enregistrer'), btnAnnuler = $('#btn-annuler');
  var origine = {};
  function edition(oui) {
    champs.forEach(function (c) { var inp = $('#edit-' + c); inp.readOnly = !oui; if (oui) { origine[c] = inp.value; } });
    btnModifier.hidden = oui; btnEnregistrer.hidden = !oui; btnAnnuler.hidden = !oui;
    if (oui) { $('#edit-prenom').focus(); }
  }
  if (form) {
    btnModifier.addEventListener('click', function () { edition(true); });
    btnAnnuler.addEventListener('click', function () { champs.forEach(function (c) { $('#edit-' + c).value = origine[c]; }); edition(false); });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var donnees = {}; champs.forEach(function (c) { donnees[c] = $('#edit-' + c).value; });
      btnEnregistrer.disabled = true;
      fetch(racine.dataset.profil, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': racine.dataset.jeton }, body: JSON.stringify(donnees) })
        .then(function (r) { return r.json().catch(function () { return { success: false }; }); })
        .then(function (d) {
          if (d && d.success) { edition(false); message('Informations enregistrées.', 'success'); }
          else { message((d && d.error) || 'Enregistrement impossible pour le moment. Réessayez.', 'error'); }
        })
        .catch(function () { message('Connexion impossible. Vérifiez votre connexion et réessayez.', 'error'); })
        .finally(function () { btnEnregistrer.disabled = false; });
    });
  }

  /* ---------- Photo de profil : réduite à 800 px (JPEG) avant l'envoi ---------- */
  var apercu = $('#avatar-preview'), fichier = $('#input-avatar');
  function compresser(f, max, qualite) {
    return new Promise(function (ok, ko) {
      var img = new Image(), url = URL.createObjectURL(f);
      img.onload = function () {
        URL.revokeObjectURL(url);
        var l = img.width, h = img.height, r = Math.min(1, max / Math.max(l, h));
        var c = document.createElement('canvas'); c.width = Math.round(l * r); c.height = Math.round(h * r);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(function (b) { if (b) { ok(b); } else { ko(new Error('Compression impossible')); } }, 'image/jpeg', qualite);
      };
      img.onerror = function () { ko(new Error('Image illisible')); };
      img.src = url;
    });
  }
  if (apercu && fichier) {
    apercu.addEventListener('click', function () { fichier.click(); });
    fichier.addEventListener('change', function () {
      var f = fichier.files[0]; if (!f) { return; }
      compresser(f, 800, 0.85).then(function (blob) {
        var fd = new FormData(); fd.append('avatar', blob, f.name);
        return fetch(racine.dataset.avatar, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': racine.dataset.jeton }, body: fd });
      }).then(function (r) { return r.json(); }).then(function (d) {
        if (d && d.success) { apercu.textContent = ''; apercu.classList.add('avec-photo'); apercu.style.backgroundImage = 'url("' + d.avatarUrl + '?t=' + Date.now() + '")'; message('Photo de profil mise à jour.', 'success'); }
        else { message((d && d.error) || 'Envoi de la photo impossible.', 'error'); }
      }).catch(function () { message('Envoi de la photo impossible. Réessayez avec une autre image.', 'error'); });
    });
  }
})();
