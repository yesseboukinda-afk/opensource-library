<?php
require_once 'includes/session_config.php';
require_once 'includes/db.php';

// Désactiver l'affichage des erreurs en production
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

// ici la  c'est pour creer la table downloads automatiquement si ça par miracle ça disparait encore
$createDownloads = "CREATE TABLE IF NOT EXISTS downloads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    livre_id INT NOT NULL,
    user_id INT DEFAULT NULL,
    ip VARCHAR(45) DEFAULT NULL,
    user_agent TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
if (!$conn->query($createDownloads)) {
    // Si la création échoue, on affiche une erreur lisible pendant le debug
    error_log('Erreur création table downloads: ' . $conn->error);
}

// Vérifie si l'ID du livre est passé
if (!isset($_GET['id'])) {
    die("ID du livre manquant.");
}

// sanitize id
$idLivre = isset($_GET['id']) ? intval($_GET['id']) : 0;
// initialiser variables d'utilisateur pour logs
$userId = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
$ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
if ($idLivre <= 0) {
    die("ID du livre invalide.");
}

// Récupérer les informations du livre de façon sécurisée
$stmt = $conn->prepare("SELECT id, titre, fichier_pdf FROM livres WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $idLivre);
$stmt->execute();
$result = $stmt->get_result();
if (!$result || $result->num_rows === 0) {
    die("Livre introuvable.");
}
$livre = $result->fetch_assoc();
$stmt->close();

// Construire le chemin attendu sur le serveur à partir de la colonne 'fichier_pdf'
$filename = $livre['fichier_pdf'];
// Ensure path is within livres directory
$fichier = realpath(__DIR__ . '/livres/' . $filename);
$booksDir = realpath(__DIR__ . '/livres');
if ($fichier === false || strpos($fichier, $booksDir) !== 0 || !is_readable($fichier)) {
    die("Fichier introuvable.");
}
// Seulement les utilisateurs connectés peuvent télécharger
if (!isset($_SESSION['user_id'])) {
    // Rediriger vers la page de connexion en conservant la cible
    $current = 'telechargement.php?id=' . intval($idLivre);
    $next = urlencode($current);
    header('Location: connexion.php?next=' . $next);
    exit();
}

/* ça Vérifie si y'a eu telechargement récent existe pour cet utilisateur
 0.01 jour pour que le compteur publique s'incremente directement a chaque telechargement si je remet 1 ça va faire 24h et la je vais encorre wanda
*/
$checkSql = "SELECT COUNT(*) AS cnt FROM downloads WHERE livre_id = ? AND user_id = ? AND created_at >= (NOW() - INTERVAL 0.01 DAY)";
$stmtCheck = $conn->prepare($checkSql);
$stmtCheck->bind_param('ii', $idLivre, $userId);
$recentCount = 0;
if ($stmtCheck) {
    $stmtCheck->execute();
    $resCheck = $stmtCheck->get_result();
    if ($resCheck && $row = $resCheck->fetch_assoc()) {
        $recentCount = intval($row['cnt']);
    }
    $stmtCheck->close();
}

$shouldIncrement = ($recentCount === 0);

// Insérer l'événement de téléchargement dans logs `downloads`
$ins = $conn->prepare("INSERT INTO downloads (livre_id, user_id, ip, user_agent) VALUES (?, ?, ?, ?)");
if ($ins) {
    $ins->bind_param('iiss', $idLivre, $userId, $ip, $ua);
    $ins->execute();
    $ins->close();
}

//  incrémenter le compteur public
if ($shouldIncrement) {
    $stmt2 = $conn->prepare("UPDATE livres SET telechargements = telechargements + 1 WHERE id = ?");
    if ($stmt2) {
        $stmt2->bind_param('i', $idLivre);
        $stmt2->execute();
        $stmt2->close();
    }
}

// Forcer le téléchargement du fichier
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($fichier) . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($fichier));
// flush output buffers
if (ob_get_level()) ob_end_clean();
readfile($fichier);
exit();

