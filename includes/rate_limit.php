<?php
/**
 * Rate Limiting — protection contre bruteforce login et abus téléchargements.
 * Stocke les tentatives en base (table rate_limits).
 */

function rl_ensure_table(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS rate_limits (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        ip          VARCHAR(45) NOT NULL,
        action      VARCHAR(64) NOT NULL,
        attempts    INT UNSIGNED NOT NULL DEFAULT 1,
        first_try   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_try    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        blocked_until DATETIME DEFAULT NULL,
        INDEX idx_ip_action (ip, action)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
}

/**
 * Récupère l'IP réelle (derrière un reverse-proxy si besoin).
 */
function rl_get_ip(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    // Support InfinityFree / Cloudflare headers
    foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_REAL_IP','HTTP_X_FORWARDED_FOR'] as $h) {
        if (!empty($_SERVER[$h])) {
            $candidate = trim(explode(',', $_SERVER[$h])[0]);
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                $ip = $candidate;
                break;
            }
        }
    }
    return $ip;
}

/**
 * Vérifie si l'IP est actuellement bloquée pour cette action.
 * @return bool true = bloquée
 */
function rl_is_blocked(mysqli $conn, string $action): bool {
    rl_ensure_table($conn);
    $ip = rl_get_ip();
    $stmt = $conn->prepare(
        "SELECT blocked_until FROM rate_limits WHERE ip=? AND action=? LIMIT 1"
    );
    $stmt->bind_param('ss', $ip, $action);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        if ($row['blocked_until'] !== null && strtotime($row['blocked_until']) > time()) {
            return true;
        }
    }
    return false;
}

/**
 * Enregistre une tentative échouée. Bloque l'IP si le seuil est dépassé.
 *
 * @param int $maxAttempts  Nombre max de tentatives avant blocage
 * @param int $windowSec    Fenêtre glissante (secondes)
 * @param int $blockSec     Durée du blocage (secondes)
 */
function rl_record_fail(mysqli $conn, string $action, int $maxAttempts = 5, int $windowSec = 300, int $blockSec = 900): void {
    rl_ensure_table($conn);
    $ip = rl_get_ip();

    // Supprimer les entrées hors fenêtre
    $conn->query("DELETE FROM rate_limits WHERE last_try < DATE_SUB(NOW(), INTERVAL {$windowSec} SECOND) AND blocked_until IS NULL");

    $stmt = $conn->prepare("SELECT id, attempts FROM rate_limits WHERE ip=? AND action=? LIMIT 1");
    $stmt->bind_param('ss', $ip, $action);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();

    if ($row) {
        $newAttempts = $row['attempts'] + 1;
        if ($newAttempts >= $maxAttempts) {
            $blockedUntil = date('Y-m-d H:i:s', time() + $blockSec);
            $upd = $conn->prepare("UPDATE rate_limits SET attempts=?, last_try=NOW(), blocked_until=? WHERE id=?");
            $upd->bind_param('isi', $newAttempts, $blockedUntil, $row['id']);
            $upd->execute();
        } else {
            $upd = $conn->prepare("UPDATE rate_limits SET attempts=?, last_try=NOW() WHERE id=?");
            $upd->bind_param('ii', $newAttempts, $row['id']);
            $upd->execute();
        }
    } else {
        $ins = $conn->prepare("INSERT INTO rate_limits (ip, action, attempts) VALUES (?,?,1)");
        $ins->bind_param('ss', $ip, $action);
        $ins->execute();
    }
}

/**
 * Réinitialise le compteur après un succès.
 */
function rl_reset(mysqli $conn, string $action): void {
    rl_ensure_table($conn);
    $ip = rl_get_ip();
    $stmt = $conn->prepare("DELETE FROM rate_limits WHERE ip=? AND action=?");
    $stmt->bind_param('ss', $ip, $action);
    $stmt->execute();
}

/**
 * Retourne le nombre de secondes restantes de blocage (0 si pas bloqué).
 */
function rl_remaining_seconds(mysqli $conn, string $action): int {
    rl_ensure_table($conn);
    $ip = rl_get_ip();
    $stmt = $conn->prepare("SELECT blocked_until FROM rate_limits WHERE ip=? AND action=? LIMIT 1");
    $stmt->bind_param('ss', $ip, $action);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $remaining = strtotime($row['blocked_until'] ?? '0') - time();
        return max(0, $remaining);
    }
    return 0;
}
