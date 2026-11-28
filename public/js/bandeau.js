// ========================================
// MESSAGES PERSISTANTS (erreurs, avertissements, confirmations) : afficherBandeau(message, 'error' | 'warning' | 'success')
// Même habillage que les messages de la page (.message) ; se ferme avec la croix ou après quelques secondes. Remplace alert().
// Les toasts (window.perlineToast) sont réservés à l'ajout et au retrait du panier.
// ========================================
(function () {
    var TYPES = { success: 'succes', warning: 'alerte', error: 'erreur' };
    var ICONES = {
        succes: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        alerte: '<path d="M12 4 3 19.5h18z"/><path d="M12 10v4.5M12 17v.01"/>',
        erreur: '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>'
    };

    window.afficherBandeau = function (message, type, dureeMs) {
        if (!message) { return; }
        var t = TYPES[type] || 'erreur';
        var hote = document.querySelector('dialog[open]') || document.body;
        var conteneur = hote.querySelector(':scope > .messages-flottants');
        if (!conteneur) {
            conteneur = document.createElement('div');
            conteneur.className = 'messages-flottants';
            conteneur.id = hote === document.body ? 'bandeau-messages' : '';
            hote.appendChild(conteneur);
        }
        var m = document.createElement('div');
        m.className = 'message message--' + t;
        m.setAttribute('role', t === 'succes' ? 'status' : 'alert');
        m.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONES[t] + '</svg>' +
            '<div class="message__texte"></div><button type="button" class="message__fermer" aria-label="Fermer le message"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>';
        m.querySelector('.message__texte').textContent = message; // textContent : jamais de HTML injecté
        m.querySelector('.message__fermer').addEventListener('click', function () { m.remove(); });
        conteneur.appendChild(m);
        setTimeout(function () { m.remove(); }, dureeMs || 8000);
    };
})();
