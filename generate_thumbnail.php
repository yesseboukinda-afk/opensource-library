<?php
/* Générateur de vignette à la première page d'un PDF.
 Usage: generate_thumbnail.php?file=livres/monfichier.pdf
*/

declare(strict_types=1);

// Sécurité: ne permettre que les fichiers dans le dossier /livres et extension .pdf
$file = isset($_GET['file']) ? $_GET['file'] : '';
if ($file === '') {
    http_response_code(400);
    echo 'Paramètre file manquant';
    exit;
}

$file = str_replace("..", "", $file); // simple protection contre parcours
$requested = __DIR__ . '/' . ltrim($file, "/");

// se rappeler qu'il faut que le fichier d=soit bien dans livre
$realRequested = realpath($requested);
$booksDir = realpath(__DIR__ . '/livres');
if ($realRequested === false || strpos($realRequested, $booksDir) !== 0) {
    http_response_code(404);
    echo 'Fichier non autorisé';
    exit;
}

// Extension PDF uniquement
if (strtolower(pathinfo($realRequested, PATHINFO_EXTENSION)) !== 'pdf') {
    http_response_code(415);
    echo 'Type de fichier non supporté';
    exit;
}

$base = pathinfo($realRequested, PATHINFO_FILENAME);
$thumbDir = __DIR__ . '/images';
if (!is_dir($thumbDir)) {
    @mkdir($thumbDir, 0755, true);
}
$thumbPath = $thumbDir . '/' . $base . '.jpg';

// Si la vignette existe, ça s'affiche directement
if (file_exists($thumbPath)) {
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=86400');
    readfile($thumbPath);
    exit;
}

// si la vignette ne passe pas on ça essaie avec imagick
try {
    if (class_exists('Imagick')) {
        // Instanciation dynamique pour éviter les warnings des outils d'analyse statique
        $imagickClass = 'Imagick';
        $im = new $imagickClass();
        // Lire uniquement la première page
        $im->setResolution(150, 150);
        $im->readImage($realRequested . '[0]');
        $im->setImageFormat('jpeg');
        // Redimensionner si nécessaire
        $im->thumbnailImage(800, 0);
        // Qualité
        $im->setImageCompressionQuality(82);
        $im->writeImage($thumbPath);
        $im->clear();
        $im->destroy();

        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=86400');
        readfile($thumbPath);
        exit;
    }
} catch (Exception $e) {
    // ne pas révéler trop d'infos; on essaiera la CLI ensuite
}

// Fallback: essayer la commande `convert` (ImageMagick) si disponible
// Note: c'est asynchrone et dépend de la config du serveur (sécurité, disponibilité)
$escapedPdf = escapeshellarg($realRequested . '[0]');
$escapedThumb = escapeshellarg($thumbPath);
$convertCmd = "convert -density 150 $escapedPdf -quality 82 -thumbnail x800 $escapedThumb";
exec($convertCmd, $out, $rc);
if ($rc === 0 && file_exists($thumbPath)) {
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=86400');
    readfile($thumbPath);
    exit;
}

// Si tout échoue, renvoyer une erreur simple
http_response_code(501);
header('Content-Type: text/plain; charset=utf-8');
echo 'Impossible de generer la vignette .';
exit;

?>
