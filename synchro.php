<?php
require_once 'includes/db.php';

$dir = __DIR__ . '/livres/'; // dossier contenant PDF et images
$updated = 0;

// Parcours tous les fichiers
$files = scandir($dir);
foreach ($files as $file) {
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

    // On ne traite que les images
    if ($ext === 'jpg' || $ext === 'png') {
        $baseName = pathinfo($file, PATHINFO_FILENAME);

        // Cherche un PDF correspondant
        $pdfFiles = glob($dir . $baseName . '.*pdf');
        foreach ($pdfFiles as $pdf) {
            $pdfName = basename($pdf);

            // Met à jour la base de données
            $stmt = $conn->prepare("UPDATE livres SET image = ? WHERE fichier_pdf = ?");
            $stmt->bind_param('ss', $file, $pdfName);
            if ($stmt->execute()) {
                echo "✅ PDF '$pdfName' associé à l'image '$file'<br>";
                $updated++;
            } else {
                echo "❌ Erreur : " . $conn->error . "<br>";
            }
        }
    }
}

echo "<br>✅ $updated fichiers synchronisés avec succès.";
?>
