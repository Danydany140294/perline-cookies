/* Formulaires du compte (connexion, inscription, mot de passe) : bouton « Afficher / Masquer » le mot de passe ;
   bouton d'envoi désactivé pendant l'envoi (pas de double envoi) ; résumé des erreurs mis en avant. */
(function () {
  'use strict';
  document.addEventListener('click', function (e) {
    var m = e.target.closest('[data-montre-mdp]');
    if (!m) { return; }
    var champ = document.getElementById(m.getAttribute('aria-controls')) || m.parentNode.querySelector('input');
    var voir = champ.type === 'password';
    champ.type = voir ? 'text' : 'password';
    m.textContent = voir ? 'Masquer' : 'Afficher';
    m.setAttribute('aria-pressed', String(voir));
  });
  document.querySelectorAll('.connexion form').forEach(function (f) {
    f.addEventListener('submit', function () {
      var b = f.querySelector('.connexion__envoi');
      if (b) { setTimeout(function () { b.disabled = true; b.setAttribute('aria-busy', 'true'); }, 0); }
    });
  });
  var resume = document.querySelector('.connexion .resume-erreurs');
  if (resume) { resume.focus(); }
  // Site de démonstration : « Remplir » recopie les identifiants d'un compte de démonstration dans le formulaire
  document.querySelectorAll('[data-compte-demo]').forEach(function (b) {
    b.addEventListener('click', function () {
      var email = document.getElementById('email');
      var mdp = document.getElementById('password');
      if (email && mdp) { email.value = b.dataset.email; mdp.value = b.dataset.mdp; mdp.focus(); }
    });
  });
})();
