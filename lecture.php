<?php
require_once 'includes/db.php';

// Récupérer l'ID du livre depuis l'URL
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id <= 0) {
    die("Livre invalide.");
}

// Récupérer les infos du livre
$stmt = $conn->prepare("SELECT titre, fichier_pdf FROM livres WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    die("Livre non trouvé.");
}

$livre = $result->fetch_assoc();
$fichier = $livre['fichier_pdf'];

if (!$fichier || !file_exists($fichier)) {
    die("Fichier PDF non disponible.");
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Lecture du livre : <?= htmlspecialchars($livre['titre']) ?></title>
    <style>
        body, html {
            margin: 0; padding: 0; height: 100%;
        }
        iframe {
            width: 100%;
            height: 100vh;
            border: none;
        }
    </style>
</head>
<body>
    <h1>Lecture du livre : <?= htmlspecialchars($livre['titre']) ?></h1>
    <iframe src="<?= htmlspecialchars($fichier) ?>" allowfullscreen></iframe>
</body>
</html>
