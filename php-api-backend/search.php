<?php
require_once __DIR__ . '/config.php';

$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$categorie = isset($_GET['categorie']) ? trim($_GET['categorie']) : '';
$langue = isset($_GET['langue']) ? trim($_GET['langue']) : '';
$base_site = "https://opensource.gt.tc/";

$sql = "SELECT id, titre, auteur, categorie, langue, description, image AS couverture_url, pdf AS pdf_url, vues, telechargements, date_ajout FROM documents WHERE 1=1";
$params = [];

if (!empty($q)) {
    $sql .= " AND (titre LIKE :q OR auteur LIKE :q OR description LIKE :q)";
    $params[':q'] = "%{$q}%";
}

if (!empty($categorie) && $categorie !== 'Toutes catégories' && $categorie !== 'all') {
    $sql .= " AND categorie = :categorie";
    $params[':categorie'] = $categorie;
}

if (!empty($langue) && $langue !== 'Toutes langues' && $langue !== 'all') {
    $sql .= " AND langue = :langue";
    $params[':langue'] = $langue;
}

$sql .= " ORDER BY id DESC LIMIT 50";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll();

    foreach ($results as &$book) {
        if (!empty($book['couverture_url']) && !str_starts_with($book['couverture_url'], 'http')) {
            $book['couverture_url'] = $base_site . ltrim($book['couverture_url'], '/');
        }
        if (!empty($book['pdf_url']) && !str_starts_with($book['pdf_url'], 'http')) {
            $book['pdf_url'] = $base_site . ltrim($book['pdf_url'], '/');
        }
    }

    echo json_encode($results);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["error" => "Erreur lors de la recherche"]);
}
