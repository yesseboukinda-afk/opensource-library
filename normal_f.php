<?php
$directory = __DIR__ . '/livres';

// Vérifie que le dossier existe
if (!is_dir($directory)) {
    die("❌ Dossier non trouvé : $directory\n");
}

// Fonction pour supprimer les accents
function remove_accents($string) {
    $string = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $string);
    return preg_replace('/[^A-Za-z0-9_\-\.]/', '', $string);
}

$files = scandir($directory);

foreach ($files as $file) {
    if ($file === '.' || $file === '..') continue;

    $oldPath = $directory . '/' . $file;

    // Ignore les dossiers
    if (is_dir($oldPath)) continue;

    // Normalisation du nom
    $name = pathinfo($file, PATHINFO_FILENAME);
    $ext  = pathinfo($file, PATHINFO_EXTENSION);

    // Étapes : accents → espaces → tout en minuscule
    $name = remove_accents($name);
    $name = str_replace(' ', '_', $name);
    $name = strtolower($name); // optionnel

    $newFile = $name . '.' . $ext;
    $newPath = $directory . '/' . $newFile;

    // Si le nom est différent, on renomme
    if ($oldPath !== $newPath) {
        if (!file_exists($newPath)) {
            rename($oldPath, $newPath);
            echo "✅ Renommé : $file → $newFile\n";
        } else {
            echo "⚠️  Existe déjà : $newFile (ignoré)\n";
        }
    }
}
?>
