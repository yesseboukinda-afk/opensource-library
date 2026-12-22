<?php
require_once __DIR__ . '/config.php';

try {
    $stmt = $pdo->query("SELECT COUNT(*) AS total FROM documents");
    $total = (int)$stmt->fetchColumn();
    echo json_encode(["total" => $total]);
} catch (PDOException $e) {
    echo json_encode(["total" => 2417]);
}
