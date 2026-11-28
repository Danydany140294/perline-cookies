// Copie dans public/vendor/ les bibliothèques du front et compile Tailwind : le site ne charge plus RIEN depuis
// Internet (sauf Stripe.js, que Stripe interdit de copier). À relancer après une mise à jour de package.json ou
// après avoir ajouté des classes Tailwind dans un gabarit :  npm ci && npm run front
// Les fichiers produits sont suivis par Git (le serveur n'a pas besoin de Node) ; l'image Docker recompile Tailwind.
import { cpSync, mkdirSync, rmSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const RACINE = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const nm = (...p) => path.join(RACINE, 'node_modules', ...p);
const vendor = (...p) => path.join(RACINE, 'public', 'vendor', ...p);

const copies = [
  [nm('@fortawesome', 'fontawesome-free', 'css', 'all.min.css'), vendor('fontawesome', 'css', 'all.min.css')],
  [nm('@fortawesome', 'fontawesome-free', 'webfonts'), vendor('fontawesome', 'webfonts')],
  [nm('@fortawesome', 'fontawesome-free', 'LICENSE.txt'), vendor('fontawesome', 'LICENSE.txt')],
  [nm('swiper', 'swiper-bundle.min.css'), vendor('swiper', 'swiper-bundle.min.css')],
  [nm('swiper', 'swiper-bundle.min.js'), vendor('swiper', 'swiper-bundle.min.js')],
  [nm('swiper', 'LICENSE'), vendor('swiper', 'LICENSE')],
];
for (const dossier of ['fontawesome', 'swiper']) rmSync(vendor(dossier), { recursive: true, force: true });
for (const [de, vers] of copies) {
  mkdirSync(path.dirname(vers), { recursive: true });
  cpSync(de, vers, { recursive: true });
  console.log('copié', path.relative(RACINE, vers));
}

execFileSync(process.execPath, [nm('tailwindcss', 'lib', 'cli.js'), '-c', 'tailwind.config.js', '-i', 'assets/tailwind.css', '-o', 'public/css/tailwind.css', '--minify'], { cwd: RACINE, stdio: 'inherit' });
