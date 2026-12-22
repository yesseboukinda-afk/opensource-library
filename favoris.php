<?php
/**
 * Favoris (bookmarks) utilisateur — API AJAX endpoint.
 * Actions: toggle, list
 * Retourne JSON.
 */
require_once 'includes/session_config.php';
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/json; charset=utf-8');

// Créer la table si elle n'existe pas
$conn->query("CREATE TABLE IF NOT EXISTS favoris (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    user_id  INT NOT NULL,
    livre_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_fav (user_id, livre_id),
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'auth_required']);
    exit;
}

$userId = intval($_SESSION['user_id']);
$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    // ─── Toggle favori ────────────────────────────────────────────────
    case 'toggle':
        $livreId = intval($_POST['livre_id'] ?? 0);
        if ($livreId <= 0) {
            echo json_encode(['success' => false, 'error' => 'invalid_id']);
            exit;
        }
        // Vérifier existence du livre
        $chk = $conn->prepare("SELECT id FROM livres WHERE id=? LIMIT 1");
        $chk->bind_param('i', $livreId);
        $chk->execute();
        if ($chk->get_result()->num_rows === 0) {
            echo json_encode(['success' => false, 'error' => 'livre_not_found']);
            exit;
        }
        // Vérifier si déjà favori
        $exists = $conn->prepare("SELECT id FROM favoris WHERE user_id=? AND livre_id=? LIMIT 1");
        $exists->bind_param('ii', $userId, $livreId);
        $exists->execute();
        $existsResult = $exists->get_result();

        if ($existsResult->num_rows > 0) {
            // Supprimer le favori
            $del = $conn->prepare("DELETE FROM favoris WHERE user_id=? AND livre_id=?");
            $del->bind_param('ii', $userId, $livreId);
            $del->execute();
            echo json_encode(['success' => true, 'status' => 'removed', 'livre_id' => $livreId]);
        } else {
            // Ajouter le favori
            $ins = $conn->prepare("INSERT INTO favoris (user_id, livre_id) VALUES (?,?)");
            $ins->bind_param('ii', $userId, $livreId);
            $ins->execute();
            echo json_encode(['success' => true, 'status' => 'added', 'livre_id' => $livreId]);
        }
        break;

    // ─── Liste favoris de l'utilisateur ───────────────────────────────
    case 'list':
        $stmt = $conn->prepare("
            SELECT l.id, l.titre, l.auteur, l.fichier_pdf, l.categorie, l.telechargements, f.created_at AS fav_date
            FROM favoris f
            JOIN livres l ON l.id = f.livre_id
            WHERE f.user_id = ?
            ORDER BY f.created_at DESC
        ");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $favoris = [];
        while ($row = $res->fetch_assoc()) {
            $favoris[] = $row;
        }
        echo json_encode(['success' => true, 'favoris' => $favoris]);
        break;

    // ─── IDs des favoris de l'utilisateur (pour affichage ♥) ──────────
    case 'ids':
        $stmt = $conn->prepare("SELECT livre_id FROM favoris WHERE user_id=?");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $ids[] = intval($row['livre_id']);
        }
        echo json_encode(['success' => true, 'ids' => $ids]);
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'unknown_action']);
}
