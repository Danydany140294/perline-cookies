<?php
/**
 * Génère les icônes du site (favicon, icône d'application, image d'aperçu pour le partage) à partir du logo de la marque.
 * Usage : php bin/generer-icones.php [logo.png] [x y largeur hauteur]   (zone du logo à utiliser pour les icônes carrées)
 * Par défaut : public/asset/originales/logo/perline.png, zone « cookie + banderole » (80 0 460 282 : choix du point 19,
 * version B). Pour une autre marque, passer son logo et la zone voulue. Aucune image n'est « inventée » :
 * tout vient du logo et d'une photo existante (accueil) ; l'aperçu de partage recadre la photo d'accueil.
 */
$racine = dirname(__DIR__);
$logo = $argv[1] ?? $racine . '/public/asset/originales/logo/perline.png';
$zone = isset($argv[5]) ? array_map('intval', array_slice($argv, 2, 4)) : [80, 0, 460, 282];
$photo = $racine . '/public/asset/originales/accueil/Cookiebackhome.png';
$sortie = $racine . '/public';

$source = imagecreatefrompng($logo);
imagealphablending($source, false);
imagesavealpha($source, true);

/** Zone du logo centrée dans un carré de côté $cote (fond $fond : null = transparent, ou [r, g, b]). */
function carre($source, array $zone, int $cote, ?array $fond, float $marge = 0.08)
{
    [$x, $y, $l, $h] = $zone;
    $im = imagecreatetruecolor($cote, $cote);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, $fond === null ? imagecolorallocatealpha($im, 0, 0, 0, 127) : imagecolorallocate($im, ...$fond));
    imagealphablending($im, true);
    $utile = $cote * (1 - 2 * $marge);
    $echelle = min($utile / $l, $utile / $h);
    $lw = (int) round($l * $echelle);
    $lh = (int) round($h * $echelle);
    imagecopyresampled($im, $source, (int) (($cote - $lw) / 2), (int) (($cote - $lh) / 2), $x, $y, $lw, $lh, $l, $h);
    imagealphablending($im, false);
    imagesavealpha($im, true);

    return $im;
}

$creme = [250, 247, 242];
foreach ([['favicon-16.png', 16, null, 0.0], ['favicon-32.png', 32, null, 0.0], ['icon-192.png', 192, $creme, 0.08], ['icon-512.png', 512, $creme, 0.08], ['apple-touch-icon.png', 180, $creme, 0.08]] as [$nom, $cote, $fond, $marge]) {
    imagepng(carre($source, $zone, $cote, $fond, $marge), "$sortie/$nom");
    echo "$nom\n";
}

// favicon.ico : une image PNG de 32 px dans un conteneur ICO (accepté par tous les navigateurs récents)
ob_start();
imagepng(carre($source, $zone, 32, null, 0.0));
$png = ob_get_clean();
file_put_contents("$sortie/favicon.ico", pack('vvv', 0, 1, 1) . pack('CCCCvvVV', 32, 32, 0, 0, 1, 32, strlen($png), 22) . $png);
echo "favicon.ico\n";

// Image d'aperçu pour le partage (Open Graph, 1200 x 630) : photo d'accueil recadrée au centre + logo sur un bandeau crème
if (is_file($photo)) {
    $ph = imagecreatefrompng($photo);
    $pl = imagesx($ph);
    $pa = imagesy($ph);
    $og = imagecreatetruecolor(1200, 630);
    $ratio = max(1200 / $pl, 630 / $pa);
    $w = (int) ceil($pl * $ratio);
    $h = (int) ceil($pa * $ratio);
    imagecopyresampled($og, $ph, (int) ((1200 - $w) / 2), (int) ((630 - $h) / 2), 0, 0, $w, $h, $pl, $pa);
    $voile = imagecolorallocatealpha($og, 250, 247, 242, 8);
    imagefilledrectangle($og, 0, 0, 470, 630, $voile);
    imagealphablending($og, true);
    $sl = imagesx($source);
    $sa = imagesy($source);
    $lw = 380;
    $lh = (int) round($sa * $lw / $sl);
    imagecopyresampled($og, $source, 45, (int) ((630 - $lh) / 2), 0, 0, $lw, $lh, $sl, $sa);
    imagejpeg($og, "$sortie/asset/og-image.jpg", 86);
    echo "asset/og-image.jpg\n";
}
