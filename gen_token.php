<?php
/**
 * gen_token.php — Génère un token de téléchargement presigné (AJAX).
 * Requiert une session utilisateur connecté.
 */
require_once 'includes/session_config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/download_tokens.php';
require_once __DIR__ . '/includes/rate_limit.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'auth_required']);
    exit;
}

// Rate limiting: max 20 tokens par heure par IP
if (rl_is_blocked($conn, 'gen_token')) {
    echo json_encode(['error' => 'rate_limit', 'message' => 'Trop de demandes. Réessayez dans quelques minutes.']);
    exit;
}

$livreId = intval($_GET['livre_id'] ?? 0);
$userId  = intval($_SESSION['user_id']);

if ($livreId <= 0) {
    echo json_encode(['error' => 'invalid_id']);
    exit;
}

// Vérifier que le livre existe
$chk = $conn->prepare("SELECT id, titre FROM livres WHERE id=? LIMIT 1");
$chk->bind_param('i', $livreId);
$chk->execute();
$livre = $chk->get_result()->fetch_assoc();

if (!$livre) {
    echo json_encode(['error' => 'livre_not_found']);
    exit;
}

// Générer le token (valable 30 minutes)
$url = dl_generate_token($conn, $livreId, $userId, 1800);

echo json_encode(['success' => true, 'url' => $url, 'titre' => $livre['titre']]);
