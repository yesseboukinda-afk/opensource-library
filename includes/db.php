<?php
// Charger la configuration si fournie (includes/config.php)
$cfgFile = __DIR__ . '/config.php';
if (file_exists($cfgFile)) {
    $cfg = include $cfgFile;
    $host = $cfg['db_host'] ?? 'localhost';
    $user = $cfg['db_user'] ?? '';
    $pass = $cfg['db_pass'] ?? '';
    $dbname = $cfg['db_name'] ?? '';
    $charset = $cfg['db_charset'] ?? 'utf8mb4';
} else {
    $host = getenv('DB_HOST') ?: 'localhost';
    $user = getenv('DB_USER') ?: '';
    $pass = getenv('DB_PASS') ?: '';
    $dbname = getenv('DB_NAME') ?: '';
    $charset = 'utf8mb4';
}

// Connexion à MariaDB
$conn = new mysqli($host, $user, $pass, $dbname);
$conn->set_charset($charset);

// Vérification de la connexion
if ($conn->connect_error) {
    die("Connexion échouée : " . $conn->connect_error);
}

/**
   ça renvoie le total des téléchargements pour tous les livres.
 /* @param mysqli $conn
 * @return int
 */

function get_total_telechargements($conn) {
    $total = 0;
    $sql = "SELECT SUM(telechargements) AS total FROM livres";
    if ($res = $conn->query($sql)) {
        if ($row = $res->fetch_assoc()) {
            $total = intval($row['total']);
        }
        $res->free();
    }
    return $total;
}

?>
