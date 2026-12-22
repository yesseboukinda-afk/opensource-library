<?php
/**
 * Likes système — API AJAX endpoint.
 * Actions: toggle, count, my_likes
 */
require_once 'includes/session_config.php';
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/json; charset=utf-8');

// Créer la table likes si elle n'existe pas
$conn->query("CREATE TABLE IF NOT EXISTS likes (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    user_id  INT NOT NULL,
    livre_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_like (user_id, livre_id),
    INDEX idx_livre (livre_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// Ajouter la colonne likes_count à livres si elle n'existe pas
$checkCol = $conn->query("SHOW COLUMNS FROM livres LIKE 'likes_count'");
if ($checkCol->num_rows === 0) {
    $conn->query("ALTER TABLE livres ADD COLUMN likes_count INT UNSIGNED NOT NULL DEFAULT 0");
}

$userId  = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
$action  = $_POST['action'] ?? $_GET['action'] ?? '';
$livreId = intval($_POST['livre_id'] ?? $_GET['livre_id'] ?? 0);

switch ($action) {
    // ─── Toggle like ──────────────────────────────────────────────────
    case 'toggle':
        if (!$userId) {
            echo json_encode(['success' => false, 'error' => 'auth_required']);
            exit;
        }
        if ($livreId <= 0) {
            echo json_encode(['success' => false, 'error' => 'invalid_id']);
            exit;
        }

        $exists = $conn->prepare("SELECT id FROM likes WHERE user_id=? AND livre_id=? LIMIT 1");
        $exists->bind_param('ii', $userId, $livreId);
        $exists->execute();

        if ($exists->get_result()->num_rows > 0) {
            // Retirer le like
            $del = $conn->prepare("DELETE FROM likes WHERE user_id=? AND livre_id=?");
            $del->bind_param('ii', $userId, $livreId);
            $del->execute();
            $conn->query("UPDATE livres SET likes_count = GREATEST(0, likes_count - 1) WHERE id = $livreId");
            $liked = false;
        } else {
            // Ajouter le like
            $ins = $conn->prepare("INSERT INTO likes (user_id, livre_id) VALUES (?,?)");
            $ins->bind_param('ii', $userId, $livreId);
            $ins->execute();
            $conn->query("UPDATE livres SET likes_count = likes_count + 1 WHERE id = $livreId");
            $liked = true;
        }

        // Retourner le nouveau total
        $cnt = $conn->query("SELECT likes_count FROM livres WHERE id=$livreId")->fetch_assoc();
        echo json_encode([
            'success'     => true,
            'liked'       => $liked,
            'likes_count' => intval($cnt['likes_count'] ?? 0),
            'livre_id'    => $livreId,
        ]);
        break;

    // ─── Comptage likes pour plusieurs livres ─────────────────────────
    case 'counts':
        $ids = $_GET['ids'] ?? '';
        $idList = array_filter(array_map('intval', explode(',', $ids)));
        if (empty($idList)) {
            echo json_encode(['success' => true, 'counts' => []]);
            exit;
        }
        $placeholders = implode(',', $idList);
        $res = $conn->query("SELECT id, likes_count FROM livres WHERE id IN ($placeholders)");
        $counts = [];
        while ($row = $res->fetch_assoc()) {
            $counts[intval($row['id'])] = intval($row['likes_count']);
        }
        // Likes de l'utilisateur courant
        $myLikes = [];
        if ($userId) {
            $res2 = $conn->query("SELECT livre_id FROM likes WHERE user_id=$userId AND livre_id IN ($placeholders)");
            while ($row = $res2->fetch_assoc()) {
                $myLikes[] = intval($row['livre_id']);
            }
        }
        echo json_encode(['success' => true, 'counts' => $counts, 'my_likes' => $myLikes]);
        break;

    // ─── Mes likes ────────────────────────────────────────────────────
    case 'my_likes':
        if (!$userId) {
            echo json_encode(['success' => false, 'error' => 'auth_required']);
            exit;
        }
        $stmt = $conn->prepare("
            SELECT l.id, l.titre, l.auteur, l.categorie, l.likes_count, lk.created_at AS liked_at
            FROM likes lk JOIN livres l ON l.id = lk.livre_id
            WHERE lk.user_id = ?
            ORDER BY lk.created_at DESC
        ");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $items = [];
        while ($row = $res->fetch_assoc()) $items[] = $row;
        echo json_encode(['success' => true, 'likes' => $items]);
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'unknown_action']);
}
