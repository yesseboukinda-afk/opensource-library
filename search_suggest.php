<?php
/**
 * search_suggest.php — Autocomplete de recherche (livres + auteurs).
 * Retourne JSON: { suggestions: [{label, value, type}] }
 */
require_once __DIR__ . '/includes/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2 || strlen($q) > 100) {
    echo json_encode(['suggestions' => []]);
    exit;
}

$like = '%' . $conn->real_escape_string($q) . '%';

// Titres
$titreStmt = $conn->prepare(
    "SELECT DISTINCT titre AS label, titre AS value, 'titre' AS type
     FROM livres WHERE titre LIKE ? LIMIT 5"
);
$titreStmt->bind_param('s', $like);
$titreStmt->execute();
$titreRes = $titreStmt->get_result();

// Auteurs
$auteurStmt = $conn->prepare(
    "SELECT DISTINCT auteur AS label, auteur AS value, 'auteur' AS type
     FROM livres WHERE auteur LIKE ? AND auteur != 'Inconnu' LIMIT 4"
);
$auteurStmt->bind_param('s', $like);
$auteurStmt->execute();
$auteurRes = $auteurStmt->get_result();

$suggestions = [];
while ($r = $titreRes->fetch_assoc())  $suggestions[] = $r;
while ($r = $auteurRes->fetch_assoc()) $suggestions[] = $r;

// Dédupliquer et limiter
$seen = [];
$unique = [];
foreach ($suggestions as $s) {
    $key = $s['type'] . ':' . mb_strtolower($s['label']);
    if (!isset($seen[$key])) {
        $seen[$key] = true;
        $unique[] = $s;
    }
}

echo json_encode(['suggestions' => array_slice($unique, 0, 8)]);
