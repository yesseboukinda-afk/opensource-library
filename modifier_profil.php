<?php
require_once 'includes/db.php';
require_once 'includes/session_config.php';

require_once __DIR__ . '/includes/csrf.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: connexion.php');
    exit;
}

$userId = intval($_SESSION['user_id']);
$msg = '';
$err = '';

$stmt = $conn->prepare("SELECT nom, email, avatar FROM utilisateurs WHERE id=?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $err = "Jeton CSRF invalide.";
    }
    $nom = trim($_POST['nom'] ?? '');
    $email = trim($_POST['email'] ?? '');

    // Validate basic
    if ($nom === '' || $email === '') {
        $err = "Nom et email requis.";
    }

    // Upload avatar si fourni
    $newAvatar = $user['avatar'];
    if (empty($err) && !empty($_FILES['avatar']['name'])) {
        $targetDir = __DIR__ . '/uploads/avatars/';
        if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

        // sanitize filename
        $ext = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
        $allowed = ['png','jpg','jpeg','gif'];
        $maxAvatar = 5 * 1024 * 1024; // 5MB
        if (!in_array(strtolower($ext), $allowed)) {
            $err = "Formats autorisés : png, jpg, jpeg, gif.";
        } elseif ($_FILES['avatar']['size'] > $maxAvatar) {
            $err = "Image trop volumineuse (max 5MB).";
        } else {
            // verify MIME type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $_FILES['avatar']['tmp_name']);
            finfo_close($finfo);
            $validMimes = ['image/png','image/jpeg','image/gif'];
            if (!in_array($mime, $validMimes)) {
                $err = "Type d'image invalide.";
            } else {
                $fileName = time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($_FILES['avatar']['name']));
                $targetPath = $targetDir . $fileName;
                if (move_uploaded_file($_FILES['avatar']['tmp_name'], $targetPath)) {
                    @chmod($targetPath, 0644);
                // supprimer ancien avatar si pas default
                if (!empty($user['avatar']) && $user['avatar'] !== 'default.png' && file_exists($targetDir . $user['avatar'])) {
                    @unlink($targetDir . $user['avatar']);
                }
                $newAvatar = $fileName;
            } else {
                $err = "Impossible d'uploader l'image.";
            }
        }
    }

    // Changement de mot de passe (optionnel)
    $passwordUpdated = false;
    if (empty($err) && (!empty($_POST['current_password']) || !empty($_POST['new_password']) || !empty($_POST['new_password_confirm']))) {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['new_password_confirm'] ?? '';

        if ($current === '' || $new === '' || $confirm === '') {
            $err = "Pour changer de mot de passe, remplis tous les champs de mot de passe.";
        } elseif ($new !== $confirm) {
            $err = "Le nouveau mot de passe et sa confirmation ne correspondent pas.";
        } else {
            // Vérifier mot de passe actuel
            $stmtPass = $conn->prepare("SELECT motdepasse FROM utilisateurs WHERE id=?");
            $stmtPass->bind_param('i', $userId);
            $stmtPass->execute();
            $resP = $stmtPass->get_result()->fetch_assoc();
            $hash = $resP['motdepasse'] ?? '';

            if (!password_verify($current, $hash)) {
                $err = "Mot de passe actuel incorrect.";
            } else {
                $newHash = password_hash($new, PASSWORD_DEFAULT);
                $stmtUpPass = $conn->prepare("UPDATE utilisateurs SET motdepasse=? WHERE id=?");
                $stmtUpPass->bind_param('si', $newHash, $userId);
                $stmtUpPass->execute();
                $passwordUpdated = true;
            }
        }
    }

    // Sauvegarde nom/email/avatar
    if (empty($err)) {
        $stmtUpdate = $conn->prepare("UPDATE utilisateurs SET nom=?, email=?, avatar=? WHERE id=?");
        $stmtUpdate->bind_param('sssi', $nom, $email, $newAvatar, $userId);
        if ($stmtUpdate->execute()) {
            $msg = "Profil mis à jour avec succès." . ($passwordUpdated ? " Mot de passe changé." : "");
            // Mettre à jour $user pour affichage
            $user['nom'] = $nom;
            $user['email'] = $email;
            $user['avatar'] = $newAvatar;
            $_SESSION['email'] = $email;
        } else {
            $err = "Erreur lors de la mise à jour du profil.";
        }
    }
}
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Modifier Profil</title>
    <link rel="stylesheet" href="css/index.css">
    <style>
        .profile-card { max-width:600px;margin:40px auto;background:#1b1b1b;padding:20px;border-radius:8px;color:#fff; }
        .profile-avatar { width:100px;height:100px;border-radius:50%;object-fit:cover;border:2px solid #333;display:block;margin-bottom:10px; }
        label { display:block;margin-top:10px; }
        input[type="text"], input[type="email"], input[type="password"] { width:100%; padding:8px; border-radius:4px; border:1px solid #444; background:#111; color:#fff; }
        .actions { margin-top:12px; display:flex; gap:8px; }
        .alert-success { background:#183a18; padding:8px; border-radius:6px; color:#b7f7b7; }
        .alert-error { background:#3a1818; padding:8px; border-radius:6px; color:#f7b7b7; }
    </style>
</head>
<body>
<div class="profile-card">
    <h2><i class="fa-solid fa-pen"></i> Modifier mon profil</h2>

    <?php if ($msg): ?><div class="alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-error"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <?= csrf_input() ?>
        <label>Nom</label>
        <input type="text" name="nom" value="<?= htmlspecialchars($user['nom'] ?? '') ?>" required>

        <label>Email</label>
        <input type="email" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>

        <label>Avatar actuel</label>
        <img src="uploads/avatars/<?= htmlspecialchars($user['avatar'] ?? 'default.png') ?>" class="profile-avatar" alt="avatar">

        <label>Changer d'avatar (PNG/JPG/GIF)</label>
        <input type="file" name="avatar" accept="image/*">

        <hr style="border-color:#333;margin:12px 0;">

        <strong>Changer le mot de passe (optionnel)</strong>
        <label>Mot de passe actuel</label>
        <input type="password" name="current_password" autocomplete="current-password">
        <label>Nouveau mot de passe</label>
        <input type="password" name="new_password" autocomplete="new-password">
        <label>Confirmer nouveau mot de passe</label>
        <input type="password" name="new_password_confirm" autocomplete="new-password">

        <div class="actions">
            <button type="submit">Enregistrer</button>
            <button type="button" onclick="window.location.href='profil.php'">Annuler</button>
        </div>
    </form>
</div>
</body>
</html>
