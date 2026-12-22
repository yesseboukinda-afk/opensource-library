<?php
require_once 'includes/session_config.php';
require_once 'includes/db.php';

$email = '';
$name = '';
$is_sandbox = false;

// 1. Détecter si on provient de la simulation Sandbox (envoi de simulated_email)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simulated_email'])) {
    $email = filter_var($_POST['simulated_email'], FILTER_SANITIZE_EMAIL);
    $name = trim($_POST['simulated_name'] ?? '');
    $is_sandbox = true;
} 
// 2. Traitement d'un vrai callback Apple OAuth (Apple renvoie en POST)
elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_token'])) {
    $id_token = $_POST['id_token'];
    
    // Apple renvoie les détails de l'utilisateur (nom, email) dans un objet JSON 'user' lors de la 1ère connexion
    if (isset($_POST['user'])) {
        $user_data = json_decode($_POST['user'], true);
        if (!empty($user_data['email'])) {
            $email = filter_var($user_data['email'], FILTER_SANITIZE_EMAIL);
        }
    }
    
    // Si l'e-mail n'est pas dans le paramètre 'user', on le décode depuis le JWT id_token (méthode standard Apple)
    if (empty($email)) {
        $jwt_parts = explode('.', $id_token);
        if (count($jwt_parts) >= 2) {
            // Remplacer les caractères Base64URL pour du Base64 standard
            $payload_b64 = str_replace(['-', '_'], ['+', '/'], $jwt_parts[1]);
            // Compléter le padding si nécessaire
            $payload_b64 .= str_repeat('=', (4 - strlen($payload_b64) % 4) % 4);
            
            $payload = json_decode(base64_decode($payload_b64), true);
            if (!empty($payload['email'])) {
                $email = filter_var($payload['email'], FILTER_SANITIZE_EMAIL);
            }
        }
    }
}

// 3. Procéder à l'authentification/inscription en base de données
if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
    // Vérifier si l'utilisateur existe déjà
    $stmt = $conn->prepare("SELECT id FROM utilisateurs WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        // L'utilisateur existe, on récupère son ID
        $stmt->bind_result($user_id);
        $stmt->fetch();
    } else {
        // L'utilisateur n'existe pas, on l'inscrit automatiquement
        $stmt2 = $conn->prepare("INSERT INTO utilisateurs (email, motdepasse) VALUES (?, '')");
        $stmt2->bind_param("s", $email);
        $stmt2->execute();
        
        $user_id = $stmt2->insert_id;
        $stmt2->close();
    }
    $stmt->close();

    // Régénérer la session pour des raisons de sécurité
    session_regenerate_id(true);

    // Initialiser les variables de session
    $_SESSION['user_id'] = $user_id;
    $_SESSION['email']   = $email;

    // Ajouter un message flash s'il s'agit du mode Sandbox pour informer l'utilisateur
    if ($is_sandbox) {
        $_SESSION['sandbox_alert'] = "Connexion réussie avec le compte Apple de simulation : " . htmlspecialchars($email);
    }

    // Rediriger vers l'accueil
    header("Location: index.php");
    exit();
}

// En cas d'erreur de traitement
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Erreur d'authentification Apple</title>
    <link rel="stylesheet" href="css/global.css">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: var(--bg);
        }
        .error-card {
            background: var(--bg-card);
            border: 1px solid var(--red);
            border-radius: var(--radius-lg);
            padding: var(--space-lg);
            max-width: 480px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        .error-card i {
            font-size: 3rem;
            color: var(--red);
            margin-bottom: var(--space-sm);
        }
        .error-card h1 {
            font-size: var(--text-xl);
            margin-bottom: var(--space-xs);
            color: #fff;
        }
        .error-card p {
            color: var(--muted);
            font-size: var(--text-sm);
            margin-bottom: var(--space-md);
        }
    </style>
</head>
<body>
    <div class="error-card">
        <i class="fas fa-circle-exclamation"></i>
        <h1>Échec de la connexion</h1>
        <p>Nous n'avons pas pu valider votre identifiant ou récupérer votre adresse e-mail depuis Apple OAuth.</p>
        <a href="connexion.php" class="nav-btn">Retour à la connexion</a>
    </div>
</body>
</html>
