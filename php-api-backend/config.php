<?php
// En-têtes CORS pour autoriser les requêtes de l'application mobile
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Paramètres de connexion MySQL (Adaptez avec vos identifiants InfinityFree / MySQL)
$cfgFile = dirname(__DIR__) . '/includes/config.php';
$cfg = file_exists($cfgFile) ? include $cfgFile : [];
$host = $cfg['db_host'] ?? getenv('DB_HOST') ?: 'localhost';
$db_name = $cfg['db_name'] ?? getenv('DB_NAME') ?: '';
$username = $cfg['db_user'] ?? getenv('DB_USER') ?: '';
$password = $cfg['db_pass'] ?? getenv('DB_PASS') ?: '';
try {
    $pdo = new PDO("mysql:host={$host};dbname={$db_name};charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    // Ne pas exposer $e->getMessage() en production pour éviter les fuites d'informations
    error_log("Database Connection Error: " . $e->getMessage());
    echo json_encode(["error" => "Erreur de connexion base de données"]);
    exit();
}
