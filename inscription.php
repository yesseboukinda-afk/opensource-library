<?php
require_once 'includes/session_config.php';
require_once 'includes/db.php';
require_once 'includes/rate_limit.php';

$erreur = '';

// Rate limit: max 3 inscriptions par IP par heure
if (rl_is_blocked($conn, 'inscription')) {
    $remaining = rl_remaining_seconds($conn, 'inscription');
    $erreur = 'Trop de tentatives d\'inscription. Réessayez dans ' . ceil($remaining / 60) . ' minute(s).';
}

// URL de redirection Google
$googleLoginUrl = 'google_login.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($erreur)) {
    $email = trim($_POST['email'] ?? '');
    $mdp   = $_POST['motdepasse']  ?? '';
    $mdp2  = $_POST['motdepasse2'] ?? '';

    // Validation de base
    if (strlen($mdp) < 8) {
        $erreur = "Le mot de passe doit contenir au moins 8 caractères.";
    } elseif ($mdp !== $mdp2) {
        $erreur = "Les mots de passe ne correspondent pas.";
        rl_record_fail($conn, 'inscription', 3, 3600, 3600);
    } else {
        $email = filter_var($email, FILTER_SANITIZE_EMAIL);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreur = "Adresse email invalide.";
        } else {
            $stmt_check = $conn->prepare("SELECT id FROM utilisateurs WHERE email = ?");
            $stmt_check->bind_param("s", $email);
            $stmt_check->execute();
            $stmt_check->store_result();

            if ($stmt_check->num_rows > 0) {
                $erreur = "Un compte avec cet email existe déjà.";
            } else {
                $hash = password_hash($mdp, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO utilisateurs (email, motdepasse) VALUES (?, ?)");
                $stmt->bind_param("ss", $email, $hash);

                if ($stmt->execute()) {
                    rl_reset($conn, 'inscription');
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $stmt->insert_id;
                    $_SESSION['email']   = $email;
                    header('Location: index.php');
                    exit();
                } else {
                    $erreur = "Erreur lors de la création du compte.";
                    rl_record_fail($conn, 'inscription', 3, 3600, 3600);
                }
                $stmt->close();
            }
            $stmt_check->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription — Opensource-Library</title>
    <meta name="description" content="Créez votre compte gratuit sur Opensource-Library pour accéder à des milliers de livres.">
    <link rel="stylesheet" href="css/global.css?v=2">
    <link rel="stylesheet" href="css/inscription.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>

<div class="auth-container">
    <h2>Inscription</h2>

    <?php if ($erreur): ?>
        <p class="message error"><?= htmlspecialchars($erreur) ?></p>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email" required placeholder="votre@email.com" value="<?= isset($email) ? htmlspecialchars($email) : '' ?>">
        </div>

        <div class="form-group">
            <label>Mot de passe</label>
            <input type="password" name="motdepasse" required placeholder="••••••••">
        </div>

        <div class="form-group">
            <label>Confirmez le mot de passe</label>
            <input type="password" name="motdepasse2" required placeholder="••••••••">
        </div>

        <button type="submit">S'inscrire</button>

        <div class="auth-divider"><span>ou</span></div>

        <div class="social-login-row">
            <a href="<?= $googleLoginUrl ?>" class="btn-social google" title="Continuer avec Google">
                <img src="images/google.png" alt="Google">
            </a>
            <a href="apple_login.php" class="btn-social apple" title="Continuer avec Apple">
                <img src="images/apple.png" alt="Apple">
            </a>
        </div>
    </form>

    <div class="auth-footer">
        <p>Déjà inscrit ? <a href="connexion.php">Se connecter</a></p>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const appleBtn = document.querySelector('.btn-social.apple');
    if (appleBtn) {
        appleBtn.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Supprimer l'ancien toast s'il existe
            const existing = document.querySelector('.toast');
            if (existing) existing.remove();
            
            // Créer le toast avec le logo Apple
            const toast = document.createElement('div');
            toast.className = 'toast';
            toast.style.display = 'flex';
            toast.style.alignItems = 'center';
            toast.style.gap = '10px';
            toast.innerHTML = `<i class="fab fa-apple" style="font-size:1.1rem;color:#fff;"></i> <span>Connexion Apple bientôt disponible !</span>`;
            document.body.appendChild(toast);
            
            // Transition de disparition fluide après 3.5s
            setTimeout(() => {
                toast.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
                toast.style.opacity = '0';
                toast.style.transform = 'translateX(-50%) translateY(12px)';
                setTimeout(() => toast.remove(), 400);
            }, 3500);
        });
    }
});
</script>

</body>
</html>
