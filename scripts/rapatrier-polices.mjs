// Rapatrie UNE FOIS les polices Google Fonts du site dans public/vendor/polices/ (fichiers .woff2 + une feuille de
// style par demande), pour ne plus rien charger depuis Google. Les fichiers obtenus sont suivis par Git : ce script ne
// sert qu'à les refaire (ajout d'une police). Licences : SIL Open Font License / Apache 2.0 (auto-hébergement permis).
import { mkdirSync, writeFileSync, rmSync } from 'node:fs';
import path from 'node:path';
import { createHash } from 'node:crypto';
import { fileURLToPath } from 'node:url';

const RACINE = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const DOSSIER = path.join(RACINE, 'public', 'vendor', 'polices');
// Navigateur récent : Google renvoie alors des fichiers .woff2
const NAVIGATEUR = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

// Feuille locale => adresse Google d'origine (celle que les gabarits chargeaient)
export const POLICES = {
  'bungee-spice.css': 'https://fonts.googleapis.com/css2?family=Bungee+Spice&display=swap',
  'playfair-inter.css': 'https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,600;0,700;1,400&family=Inter:wght@300;400;500;600&display=swap',
  'quicksand-pacifico.css': 'https://fonts.googleapis.com/css2?family=Quicksand:wght@400;500;600;700&family=Pacifico&display=swap',
  'material-symbols.css': 'https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined',
  'material-symbols-variable.css': 'https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap',
};

rmSync(DOSSIER, { recursive: true, force: true });
mkdirSync(path.join(DOSSIER, 'fichiers'), { recursive: true });
for (const [feuille, adresse] of Object.entries(POLICES)) {
  let css = await (await fetch(adresse, { headers: { 'User-Agent': NAVIGATEUR } })).text();
  const fichiers = [...new Set([...css.matchAll(/url\((https:\/\/fonts\.gstatic\.com\/[^)]+)\)/g)].map((m) => m[1]))];
  for (const url of fichiers) {
    const octets = Buffer.from(await (await fetch(url)).arrayBuffer());
    const nom = createHash('sha1').update(url).digest('hex').slice(0, 16) + path.extname(new URL(url).pathname);
    writeFileSync(path.join(DOSSIER, 'fichiers', nom), octets);
    css = css.split(url).join(`fichiers/${nom}`);
  }
  writeFileSync(path.join(DOSSIER, feuille), `/* Copie locale de ${adresse} (scripts/rapatrier-polices.mjs) */\n${css}`);
  console.log(feuille, fichiers.length, 'fichier(s)');
}
