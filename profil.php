<?php
require_once 'includes/db.php';
require_once 'includes/session_config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: connexion.php');
    exit;
}

$userId = intval($_SESSION['user_id']);
$stmt = $conn->prepare("SELECT id, nom, email, avatar, created_at FROM utilisateurs WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$avatar = $user['avatar'] ?: 'default.png';

// Nombre de livres
$stmtCount = $conn->prepare("SELECT COUNT(*) AS cnt FROM user_livres WHERE user_id = ?");
$stmtCount->bind_param('i', $userId);
$stmtCount->execute();
$cnt = $stmtCount->get_result()->fetch_assoc();
$bookCount = intval($cnt['cnt'] ?? 0);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Mon Profil</title>
    <link rel="stylesheet" href="css/index.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        .profile-card {
            max-width:700px;
            margin:40px auto;
            background:#1b1b1b;
            padding:25px;
            border-radius:10px;
            color:#fff;
        }
        .profile-avatar {
            width:130px;height:130px;border-radius:50%;object-fit:cover;border:3px solid #333;display:block;margin:0 auto 12px;
        }
        .profile-info { text-align:center; margin-top:10px; line-height:1.8; }
        .profile-actions { display:flex; justify-content:center; gap:10px; margin-top:15px; }
        .profile-actions a { background:#555; color:#fff; padding:8px 14px; border-radius:6px; text-decoration:none; }
        .profile-stats { display:flex; justify-content:center; gap:16px; margin-top:12px; }
        .stat { background:#222; padding:8px 12px; border-radius:8px; }
    </style>
</head>
<body>
<div class="profile-card">
    <img src="uploads/avatars/<?= htmlspecialchars($avatar) ?>" class="profile-avatar" alt="avatar">
    <h2 style="text-align:center;"><i class="fa-solid fa-user"></i> <?= htmlspecialchars($user['nom'] ?: $user['email']) ?></h2>

    <div class="profile-info">
        <strong>ID :</strong> <?= $user['id'] ?><br>
        <strong>Email :</strong> <?= htmlspecialchars($user['email']) ?><br>
        <strong>Membre depuis :</strong> <?= htmlspecialchars($user['created_at']) ?><br>
    </div>

    <div class="profile-stats">
        <div class="stat"><strong><?= $bookCount ?></strong><br>Documents</div>
    </div>

    <div class="profile-actions">
        <a href="modifier_profil.php"><i class="fa-solid fa-pen"></i> Modifier le profil</a>
        <a href="bibliotheque.php"><i class="fa-solid fa-home"></i> Accueil</a>
        <a href="deconnexion.php"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
    </div>
</div>
</body>
</html>
