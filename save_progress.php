<?php
require_once 'includes/session_config.php';
require_once 'includes/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Non connecté']);
    exit;
}

$userId = intval($_SESSION['user_id']);
$livreId = isset($_POST['livre_id']) ? intval($_POST['livre_id']) : 0;
$page = isset($_POST['page']) ? intval($_POST['page']) : 1;
$nbPages = isset($_POST['nb_pages']) ? intval($_POST['nb_pages']) : 0;

if ($livreId <= 0 || $page <= 0) {
    echo json_encode(['success' => false, 'error' => 'Paramètres invalides']);
    exit;
}

// Insérer ou mettre à jour la progression de lecture
$stmt = $conn->prepare("
    INSERT INTO progression_lecture (user_id, livre_id, page_courante, nb_pages)
    VALUES (?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE page_courante = VALUES(page_courante), nb_pages = IF(VALUES(nb_pages) > 0, VALUES(nb_pages), nb_pages)
");
$stmt->bind_param("iiii", $userId, $livreId, $page, $nbPages);
$success = $stmt->execute();

echo json_encode(['success' => $success]);
