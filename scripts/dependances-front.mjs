// Copie dans public/vendor/ les bibliothèques du front (Swiper) : le site ne charge RIEN depuis Internet (sauf Stripe.js,
// que Stripe interdit de copier). À relancer après une mise à jour de package.json :  npm ci && npm run front
// Les fichiers produits sont suivis par Git (le serveur n'a pas besoin de Node).
// Phase 5 : plus de Tailwind ni de Font Awesome (CSS maison dans public/css/site, icônes SVG en ligne).
import { cpSync, mkdirSync, rmSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const RACINE = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const nm = (...p) => path.join(RACINE, 'node_modules', ...p);
const vendor = (...p) => path.join(RACINE, 'public', 'vendor', ...p);

const copies = [
  [nm('swiper', 'swiper-bundle.min.css'), vendor('swiper', 'swiper-bundle.min.css')],
  [nm('swiper', 'swiper-bundle.min.js'), vendor('swiper', 'swiper-bundle.min.js')],
  [nm('swiper', 'LICENSE'), vendor('swiper', 'LICENSE')],
];
for (const dossier of ['swiper']) rmSync(vendor(dossier), { recursive: true, force: true });
for (const [de, vers] of copies) {
  mkdirSync(path.dirname(vers), { recursive: true });
  cpSync(de, vers, { recursive: true });
  console.log('copié', path.relative(RACINE, vers));
}

