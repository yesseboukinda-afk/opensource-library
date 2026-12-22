<?php
require_once 'includes/session_config.php';
require_once 'includes/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Non connecté']);
    exit;
}

$userId = intval($_SESSION['user_id']);
$livreId = isset($_GET['livre_id']) ? intval($_GET['livre_id']) : 0;

if ($livreId <= 0) {
    echo json_encode(['success' => false, 'error' => 'Paramètre invalide']);
    exit;
}

$stmt = $conn->prepare("SELECT page_courante, nb_pages FROM progression_lecture WHERE user_id = ? AND livre_id = ?");
$stmt->bind_param("ii", $userId, $livreId);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    echo json_encode([
        'success' => true,
        'page_courante' => intval($row['page_courante']),
        'nb_pages' => intval($row['nb_pages'])
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Aucune progression trouvée'
    ]);
}
