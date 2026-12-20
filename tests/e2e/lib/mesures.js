// Mesures de mise en page, exécutées dans la page (page.evaluate) : débordements.

// Pages publiques et pages du compte (le client de test est connecté) contrôlées sur toutes les largeurs
export const PAGES_SITE = ['/', '/produits', '/box', '/produits/1/x', '/box/1/x', '/faq', '/contact', '/mentions-legales',
  '/conditions-generales-de-vente', '/politique-de-confidentialite', '/gestion-des-cookies', '/panier', '/login', '/register',
  '/reset-password', '/user/mon-compte', '/compte/adresses', '/compte/mes-donnees', '/compte/mot-de-passe', '/compte/email'];

// Largeur du document et de la fenêtre, et éléments qui dépassent à droite (débordement masqué compris : Safari sur
// iPhone dézoome la page pour montrer ce qui dépasse, même si html ou body le rognent)
export function debordement() {
  const de = document.documentElement, cw = de.clientWidth, style = document.createElement('style');
  style.textContent = 'html, body, body[class] { overflow-x: visible !important; }';
  document.head.append(style);
  const masque = de.scrollWidth;
  const coupables = [];
  for (const e of document.body.querySelectorAll('*')) {
    const r = e.getBoundingClientRect();
    if (!r.width || r.right <= cw + 1) continue;
    let rogne = false;
    for (let p = e.parentElement; p && p !== document.body; p = p.parentElement) { if (getComputedStyle(p).overflowX !== 'visible') { rogne = true; break; } }
    if (!rogne) coupables.push(`${e.tagName.toLowerCase()}${e.classList[0] ? '.' + e.classList[0] : ''} (${Math.round(r.right)} px)`);
  }
  style.remove();
  return { largeur: cw, document: de.scrollWidth, sansRognage: masque, coupables: coupables.slice(0, 5) };
}
