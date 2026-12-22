<?php
require_once __DIR__ . '/config.php';

$type = isset($_GET['type']) ? $_GET['type'] : 'recent';
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;

$base_site = "https://opensource.gt.tc/";

try {
    if ($type === 'popular') {
        $stmt = $pdo->prepare("SELECT id, titre, auteur, categorie, langue, description, image AS couverture_url, pdf AS pdf_url, vues, telechargements, date_ajout FROM documents ORDER BY vues DESC, telechargements DESC LIMIT :limit");
    } else {
        $stmt = $pdo->prepare("SELECT id, titre, auteur, categorie, langue, description, image AS couverture_url, pdf AS pdf_url, vues, telechargements, date_ajout FROM documents ORDER BY id DESC LIMIT :limit");
    }
    
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $books = $stmt->fetchAll();

    // Compléter les URLs complètes si chemins relatifs
    foreach ($books as &$book) {
        if (!empty($book['couverture_url']) && !str_starts_with($book['couverture_url'], 'http')) {
            $book['couverture_url'] = $base_site . ltrim($book['couverture_url'], '/');
        }
        if (!empty($book['pdf_url']) && !str_starts_with($book['pdf_url'], 'http')) {
            $book['pdf_url'] = $base_site . ltrim($book['pdf_url'], '/');
        }
    }

    echo json_encode($books);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["error" => "Erreur lors de la récupération des livres."]);
}
