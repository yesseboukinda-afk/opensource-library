<?php
// Connexion à MySQL
$pdo = new PDO('mysql:host=localhost;dbname=bibliotheque;charset=utf8', 'root', '');

// Dossier contenant les fichiers PDF renommés
$livresDir = __DIR__ . '/livres';
$files = scandir($livresDir);

// Fonction pour nettoyer les noms
function cleanFilename($filename) {
    $filename = str_replace(' ', '_', $filename); // espaces → _
    $filename = iconv('UTF-8', 'ASCII//TRANSLIT', $filename); // accents → non accentués
    $filename = preg_replace('/[^A-Za-z0-9_\-\.]/', '', $filename); // caractères spéciaux
    return $filename;
}

foreach ($files as $file) {
    if (pathinfo($file, PATHINFO_EXTENSION) !== 'pdf') continue;

    $cleanName = cleanFilename($file);

    if ($file !== $cleanName) {
        $oldPath = $livresDir . '/' . $file;
        $newPath = $livresDir . '/' . $cleanName;

        // Renomme le fichier
        if (rename($oldPath, $newPath)) {
            echo "Renommé : $file → $cleanName\n";

            // Mise à jour dans la base de données
            $stmt = $pdo->prepare("UPDATE livres SET nom_fichier = ? WHERE nom_fichier = ?");
            $stmt->execute([$cleanName, $file]);

            if ($stmt->rowCount() > 0) {
                echo " db mise à jour pour : $file\n";
            } else {
                echo "Aucune ligne modifiée pour : $file\n";
            }
        } else {
            echo " Erreur lors du renommage : $file\n";
        }
    }
}
