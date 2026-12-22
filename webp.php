<?php
/**
 * webp.php — Serveur d'images avec conversion WebP à la volée + caching HTTP.
 *
 * Usage: <img src="webp.php?img=images/monimage.jpg&w=300">
 *
 * - Convertit automatiquement JPG/PNG en WebP si le navigateur le supporte
 * - Redimensionne à la largeur demandée (max 800px)
 * - Cache les fichiers WebP dans images/cache/
 * - En-têtes HTTP de cache (7 jours)
 */

// ── Paramètres ────────────────────────────────────────────────────────────
$imgParam  = $_GET['img'] ?? '';
$maxWidth  = min(800, max(50, intval($_GET['w'] ?? 400)));

// ── Sécurité: valider le chemin ───────────────────────────────────────────
$imgParam = ltrim($imgParam, '/');
$fullPath = realpath(__DIR__ . '/' . $imgParam);
$baseDir  = realpath(__DIR__ . '/images');

// Rejeter les chemins hors du répertoire images
if ($fullPath === false || strpos($fullPath, $baseDir) !== 0) {
    http_response_code(403);
    exit;
}

if (!file_exists($fullPath) || !is_readable($fullPath)) {
    // Servir l'image default
    $fullPath = __DIR__ . '/images/default.jpg';
    if (!file_exists($fullPath)) { http_response_code(404); exit; }
}

$ext      = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
$mimeMap  = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp'];
$origMime = $mimeMap[$ext] ?? null;
if (!$origMime) { http_response_code(415); exit; }

// ── Détecter support WebP ────────────────────────────────────────────────
$acceptWebP = isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'image/webp');
$gdWebP     = function_exists('imagewebp');

// ── Cache dir ────────────────────────────────────────────────────────────
$cacheDir = __DIR__ . '/images/cache/';
if (!is_dir($cacheDir)) mkdir($cacheDir, 0755, true);

// ── Générer nom du cache ──────────────────────────────────────────────────
$cacheKey  = md5($fullPath . '_' . $maxWidth . '_' . ($acceptWebP && $gdWebP ? 'webp' : $ext));
$useWebP   = $acceptWebP && $gdWebP && $ext !== 'gif';
$cacheExt  = $useWebP ? 'webp' : $ext;
$cachePath = $cacheDir . $cacheKey . '.' . $cacheExt;
$outputMime = $useWebP ? 'image/webp' : $origMime;

// ── En-têtes de cache HTTP ────────────────────────────────────────────────
$maxAge    = 604800; // 7 jours
$etag      = '"' . md5($fullPath . filemtime($fullPath) . $maxWidth) . '"';
$lastMod   = gmdate('D, d M Y H:i:s', filemtime($fullPath)) . ' GMT';

header('Cache-Control: public, max-age=' . $maxAge . ', stale-while-revalidate=86400');
header('ETag: ' . $etag);
header('Last-Modified: ' . $lastMod);
header('Vary: Accept');

// Vérifier If-None-Match
if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag) {
    http_response_code(304);
    exit;
}

// ── Servir depuis cache si dispo ──────────────────────────────────────────
if (file_exists($cachePath) && filemtime($cachePath) >= filemtime($fullPath)) {
    header('Content-Type: ' . $outputMime);
    header('X-Cache: HIT');
    header('Content-Length: ' . filesize($cachePath));
    readfile($cachePath);
    exit;
}

// ── Créer l'image GD ─────────────────────────────────────────────────────
$src = match($ext) {
    'jpg', 'jpeg' => @imagecreatefromjpeg($fullPath),
    'png'         => @imagecreatefrompng($fullPath),
    'gif'         => @imagecreatefromgif($fullPath),
    'webp'        => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($fullPath) : false,
    default       => false
};

if (!$src) {
    // Servir l'original si GD échoue
    header('Content-Type: ' . $origMime);
    header('X-Cache: MISS-ORIGINAL');
    readfile($fullPath);
    exit;
}

// ── Redimensionner si nécessaire ──────────────────────────────────────────
$origW = imagesx($src);
$origH = imagesy($src);

if ($origW > $maxWidth) {
    $ratio  = $maxWidth / $origW;
    $newW   = $maxWidth;
    $newH   = intval($origH * $ratio);
    $resized = imagecreatetruecolor($newW, $newH);

    // Préserver transparence pour PNG
    if (in_array($ext, ['png','gif'])) {
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        $transparent = imagecolorallocatealpha($resized, 0,0,0,127);
        imagefill($resized, 0, 0, $transparent);
    }

    imagecopyresampled($resized, $src, 0,0,0,0, $newW,$newH, $origW,$origH);
    imagedestroy($src);
    $src = $resized;
}

// ── Sauvegarder dans le cache & envoyer ──────────────────────────────────
ob_start();
if ($useWebP) {
    imagewebp($src, null, 82);
} elseif ($ext === 'png') {
    imagepng($src, null, 7);
} elseif ($ext === 'gif') {
    imagegif($src);
} else {
    imagejpeg($src, null, 85);
}
$imgData = ob_get_clean();
imagedestroy($src);

// Écrire dans le cache
file_put_contents($cachePath, $imgData);

header('Content-Type: ' . $outputMime);
header('X-Cache: MISS');
header('Content-Length: ' . strlen($imgData));
echo $imgData;
