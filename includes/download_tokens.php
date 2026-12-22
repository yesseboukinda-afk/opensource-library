<?php
/**
 * Presigned download links — liens de téléchargement à durée limitée.
 * Génère un token unique valable X secondes, stocké en base.
 * Usage: generate_token($conn, $livreId, $userId, 3600) → URL
 *        validate_token($conn, $token) → livre ou false
 */

function dl_ensure_table(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS download_tokens (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        token      CHAR(64) NOT NULL UNIQUE,
        livre_id   INT NOT NULL,
        user_id    INT DEFAULT NULL,
        expires_at DATETIME NOT NULL,
        used_at    DATETIME DEFAULT NULL,
        ip         VARCHAR(45) DEFAULT NULL,
        INDEX idx_token (token),
        INDEX idx_expires (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
}

/**
 * Génère un token de téléchargement sécurisé.
 *
 * @param int $ttlSeconds  Durée de validité en secondes (défaut 1 heure)
 * @return string          URL complète du téléchargement
 */
function dl_generate_token(mysqli $conn, int $livreId, ?int $userId, int $ttlSeconds = 3600): string {
    dl_ensure_table($conn);

    // Nettoyer les tokens expirés
    $conn->query("DELETE FROM download_tokens WHERE expires_at < NOW()");

    $token     = bin2hex(random_bytes(32)); // 64 chars hex
    $expiresAt = date('Y-m-d H:i:s', time() + $ttlSeconds);
    $ip        = $_SERVER['REMOTE_ADDR'] ?? null;

    $stmt = $conn->prepare(
        "INSERT INTO download_tokens (token, livre_id, user_id, expires_at, ip) VALUES (?,?,?,?,?)"
    );
    $stmt->bind_param('siiss', $token, $livreId, $userId, $expiresAt, $ip);
    $stmt->execute();

    // Construire l'URL absolue
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir    = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');

    return "$scheme://$host$dir/download.php?token=$token";
}

/**
 * Valide un token et retourne les infos du livre (ou false si invalide/expiré).
 * Marque le token comme utilisé (single-use).
 *
 * @return array|false
 */
function dl_validate_token(mysqli $conn, string $token): array|false {
    dl_ensure_table($conn);

    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;

    $stmt = $conn->prepare(
        "SELECT dt.id, dt.livre_id, dt.user_id, dt.expires_at, dt.used_at, l.titre, l.fichier_pdf
         FROM download_tokens dt
         JOIN livres l ON l.id = dt.livre_id
         WHERE dt.token = ? AND dt.expires_at > NOW()
         LIMIT 1"
    );
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();

    if (!$row) return false;

    // Marquer comme utilisé
    $upd = $conn->prepare("UPDATE download_tokens SET used_at=NOW() WHERE id=?");
    $upd->bind_param('i', $row['id']);
    $upd->execute();

    return $row;
}
