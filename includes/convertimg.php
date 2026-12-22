<?php
// Désactiver l'affichage des erreurs en production
ini_set('display_errors', 0);
error_reporting(0);

// Note: Windows-specific terminal code removed for portability

// Dossiers source et destination
$livresDir = __DIR__ . '/livres';
$imagesDir = __DIR__ . '/images';

// Crée le dossier images/ s'il n'existe pas
if (!is_dir($imagesDir)) {
    mkdir($imagesDir, 0755, true);
}

// Liste des fichiers
$files = scandir($livresDir);

// Convertit les noms en UTF-8
$files = array_map(function($f) {
    return mb_convert_encoding($f, 'UTF-8','auto');
}, $files);

foreach ($files as $file) {
    // Ignore les fichiers non-PDF
    if (pathinfo($file, PATHINFO_EXTENSION) !== 'pdf') continue;

    $pdfPath = $livresDir . '/' . $file;
    $imageName = pathinfo($file, PATHINFO_FILENAME) . '.jpg';
    $imagePath = $imagesDir . '/' . $imageName;

    // Vérifie si l'image a déjà été générée
    if (file_exists($imagePath)) {
        echo "✅ Déjà converti : $file\n";
        continue;
    }

    echo "🔄 Conversion en cours : $file\n";

    // Si le nom pose problème, copie temporairement le PDF
    $tempPdfPath = $livresDir . '/___temp_convert.pdf';
    copy($pdfPath, $tempPdfPath);

    // Prépare les chemins échappés
    $escapedPdf = escapeshellarg($tempPdfPath . '[0]');
    $escapedImage = escapeshellarg(mb_convert_encoding($imagePath, 'UTF-8'));

    // Prefer using Imagick extension when available
    $status = 1;
    $output = [];
    if (class_exists('Imagick')) {
        try {
            $im = new Imagick();
            $im->setResolution(150, 150);
            $im->readImage($tempPdfPath . '[0]');
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(90);
            $im->writeImage($imagePath);
            $im->clear();
            $im->destroy();
            $status = 0;
        } catch (Exception $e) {
            $output[] = $e->getMessage();
            $status = 1;
        }
    }

    // Fallback to CLI ImageMagick if Imagick not available
    if ($status !== 0) {
        // try 'magick' then 'convert'
        $candidates = ['magick', 'convert'];
        foreach ($candidates as $bin) {
            $cmd = escapeshellcmd($bin) . ' ' . $escapedPdf . ' -quality 90 -background white -alpha remove ' . $escapedImage;
            exec($cmd . ' 2>&1', $output, $status);
            if ($status === 0) break;
        }
    }

    // Supprime le fichier temporaire
    unlink($tempPdfPath);

    // Résultat
    if ($status === 0) {
        echo "✅ Converti : $file → $imageName\n";
    } else {
        echo "❌ Erreur ImageMagick pour : $file\n";
        echo implode("\n", $output) . "\n";
    }
}
