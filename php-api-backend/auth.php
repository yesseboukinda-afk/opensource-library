<?php
require_once __DIR__ . '/config.php';

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

$action = $data['action'] ?? '';

if ($action === 'login') {
    $email = trim($data['email'] ?? '');
    $mdp = $data['mdp'] ?? '';

    if (empty($email) || empty($mdp)) {
        echo json_encode(["success" => false, "message" => "Veuillez remplir tous les champs"]);
        exit();
    }

    $stmt = $pdo->prepare("SELECT id, nom, prenom, email, password FROM utilisateurs WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if ($user && password_verify($mdp, $user['password'])) {
        unset($user['password']);
        echo json_encode(["success" => true, "user" => $user]);
    } else {
        echo json_encode(["success" => false, "message" => "Identifiants incorrects"]);
    }
} elseif ($action === 'register') {
    $nom = trim($data['nom'] ?? '');
    $prenom = trim($data['prenom'] ?? '');
    $email = trim($data['email'] ?? '');
    $mdp = $data['mdp'] ?? '';

    if (empty($nom) || empty($email) || empty($mdp)) {
        echo json_encode(["success" => false, "message" => "Champs obligatoires manquants"]);
        exit();
    }

    $stmt = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    if ($stmt->fetch()) {
        echo json_encode(["success" => false, "message" => "Cette adresse email est déjà utilisée"]);
        exit();
    }

    $hash = password_hash($mdp, PASSWORD_BCRYPT);
    $insert = $pdo->prepare("INSERT INTO utilisateurs (nom, prenom, email, password, date_inscription) VALUES (:nom, :prenom, :email, :password, NOW())");
    $insert->execute([
        ':nom' => $nom,
        ':prenom' => $prenom,
        ':email' => $email,
        ':password' => $hash
    ]);

    $id = $pdo->lastInsertId();
    echo json_encode([
        "success" => true,
        "user" => [
            "id" => $id,
            "nom" => $nom,
            "prenom" => $prenom,
            "email" => $email
        ]
    ]);
} else {
    echo json_encode(["error" => "Action non reconnue"]);
}
