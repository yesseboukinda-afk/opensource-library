<?php
/**
 * Endpoint de téléchargement sécurisé par token presigné.
 * Remplace telechargement.php pour les liens à durée limitée.
 */
require_once 'includes/session_config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/download_tokens.php';

ini_set('display_errors', 0);
error_reporting(0);

$token = isset($_GET['token']) ? trim($_GET['token']) : '';

if (empty($token)) {
    http_response_code(400);
    die('Token manquant.');
}

$livre = dl_validate_token($conn, $token);

if ($livre === false) {
    http_response_code(410);
    // Page d'erreur élégante
    ?><!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Lien expiré</title>
    <link rel="stylesheet" href="css/connexion.css">
    <style>
        body { display:flex; align-items:center; justify-content:center; min-height:100vh; }
        .expired-box { text-align:center; padding:3rem; max-width:400px; }
        .expired-box .icon { font-size:4rem; margin-bottom:1rem; }
        .expired-box h2 { font-size:1.5rem; margin-bottom:0.5rem; }
        .expired-box p { color:var(--text-muted); margin-bottom:1.5rem; }
    </style>
</head>
<body>
<div class="expired-box">
    <div class="icon">⏳</div>
    <h2>Lien expiré ou invalide</h2>
    <p>Ce lien de téléchargement n'est plus valide. Retournez à la bibliothèque pour générer un nouveau lien.</p>
    <a href="bibliotheque.php" class="nav-btn" style="display:inline-block;padding:.6rem 1.4rem;">Retour à la bibliothèque</a>
</div>
</body>
</html>
<?php
    exit;
}

// Construire le chemin du fichier
$filename = $livre['fichier_pdf'];
$fichier  = realpath(__DIR__ . '/livres/' . $filename);
$booksDir = realpath(__DIR__ . '/livres');

if ($fichier === false || strpos($fichier, $booksDir) !== 0 || !is_readable($fichier)) {
    http_response_code(404);
    die('Fichier introuvable sur le serveur.');
}

// Incrémenter compteur de téléchargements (si nouvelle session)
$userId = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
$livreId = intval($livre['livre_id']);

$ins = $conn->prepare("INSERT INTO downloads (livre_id, user_id, ip, user_agent) VALUES (?,?,?,?)");
if ($ins) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $ins->bind_param('iiss', $livreId, $userId, $ip, $ua);
    $ins->execute();
}
$conn->query("UPDATE livres SET telechargements = telechargements + 1 WHERE id = $livreId");

// Envoyer le fichier
header('Content-Description: File Transfer');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . rawurlencode(basename($fichier)) . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Content-Length: ' . filesize($fichier));
if (ob_get_level()) ob_end_clean();
readfile($fichier);
exit;
