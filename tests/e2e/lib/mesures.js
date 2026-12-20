// Mesures de mise en page, exécutées dans la page (page.evaluate) : espace avant le pied de page, débordements.

// Pages publiques et pages du compte (le client de test est connecté) contrôlées sur toutes les largeurs
export const PAGES_SITE = ['/', '/produits', '/box', '/produits/1/x', '/box/1/x', '/faq', '/contact', '/mentions-legales',
  '/conditions-generales-de-vente', '/politique-de-confidentialite', '/gestion-des-cookies', '/panier', '/login', '/register',
  '/reset-password', '/user/mon-compte', '/compte/adresses', '/compte/mes-donnees', '/compte/mot-de-passe', '/compte/email'];

// Espace (px) entre le bas du dernier bloc VISIBLE du contenu (texte, image, champ, fond, bordure ou ombre) et le haut du
// pied de page. Ce qui est rogné par un parent (overflow) compte jusqu'au bord de ce parent ; les fenêtres fermées, le
// bandeau des cookies et les éléments fixés à l'écran ne comptent pas. Une bande pleine largeur (fond d'une section de
// l'accueil) n'est pas un bloc : c'est son contenu qui compte.
export function espaceAvantPied() {
  const pied = document.querySelector('footer'), main = document.querySelector('main'), large = document.documentElement.clientWidth - 1;
  const transparent = (c) => c === 'rgba(0, 0, 0, 0)' || c === 'transparent';
  let bas = -Infinity, quoi = '';
  for (const e of main.querySelectorAll('*')) {
    const c = getComputedStyle(e), r = e.getBoundingClientRect();
    if (!r.width || !r.height || c.visibility === 'hidden' || c.position === 'fixed' || e.closest('dialog, [hidden], .bandeau-cookies, [aria-hidden="true"]')) continue;
    const texte = [...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim());
    const objet = /^(img|svg|video|canvas|input|button|select|textarea)$/i.test(e.tagName);
    const decor = !transparent(c.backgroundColor) || c.backgroundImage !== 'none' || c.boxShadow !== 'none' || parseFloat(c.borderBottomWidth) > 0;
    if (!texte && !objet && !(decor && r.width < large)) continue;
    let b = r.bottom;
    for (let p = e.parentElement; p && p !== main; p = p.parentElement) {
      const cp = getComputedStyle(p);
      if (cp.overflowX !== 'visible' || cp.overflowY !== 'visible') b = Math.min(b, p.getBoundingClientRect().bottom);
    }
    if (b > bas) { bas = b; quoi = `${e.tagName.toLowerCase()}${e.classList[0] ? '.' + e.classList[0] : ''}`; }
  }
  return { espace: Math.round(pied.getBoundingClientRect().top - bas), quoi };
}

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
