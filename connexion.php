<?php
require_once 'includes/session_config.php';
require_once 'includes/db.php';
require_once 'includes/rate_limit.php';

$erreur = '';
$blocked = false;
$remainingSec = 0;

// Vérifier si l'IP est bloquée
if (rl_is_blocked($conn, 'login')) {
    $blocked = true;
    $remainingSec = rl_remaining_seconds($conn, 'login');
    $minutes = ceil($remainingSec / 60);
    $erreur = "Trop de tentatives. Réessayez dans {$minutes} minute(s).";
}

if (!$blocked && $_SERVER["REQUEST_METHOD"] === "POST") {
    $email     = trim($_POST['email'] ?? '');
    $motdepasse = $_POST['motdepasse'] ?? '';

    if (empty($email) || empty($motdepasse)) {
        $erreur = "Veuillez remplir tous les champs.";
    } else {
        $stmt = $conn->prepare("SELECT id, email, motdepasse FROM utilisateurs WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows === 1) {
            $stmt->bind_result($id, $email_db, $motdepasse_hash);
            $stmt->fetch();

            if (password_verify($motdepasse, $motdepasse_hash)) {
                // ✅ Connexion réussie — réinitialiser le rate limit
                rl_reset($conn, 'login');
                session_regenerate_id(true);
                $_SESSION['user_id'] = $id;
                $_SESSION['email']   = $email_db;

                // Redirection vers la page demandée ou index
                $next = isset($_GET['next']) ? urldecode($_GET['next']) : 'index.php';
                // Sécurité: s'assurer que $next est un chemin relatif local
                if (!preg_match('/^[a-zA-Z0-9_.\/\?\=\&\-%]+$/', $next) || str_starts_with($next, '//')) {
                    $next = 'index.php';
                }
                header("Location: $next");
                exit();
            } else {
                rl_record_fail($conn, 'login', 5, 300, 900);
                $erreur = "Mot de passe incorrect.";
                if (rl_is_blocked($conn, 'login')) {
                    $remainingSec = rl_remaining_seconds($conn, 'login');
                    $minutes = ceil($remainingSec / 60);
                    $erreur = "Trop de tentatives. Compte temporairement bloqué pendant {$minutes} minute(s).";
                }
            }
        } else {
            rl_record_fail($conn, 'login', 5, 300, 900);
            $erreur = "Aucun utilisateur trouvé avec cet email.";
        }

        $stmt->close();
    }
}

$googleLoginUrl = 'google_login.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Connexion — Opensource-Library</title>
<meta name="description" content="Connectez-vous à votre compte Opensource-Library.">
<link rel="stylesheet" href="css/global.css?v=2">
<link rel="stylesheet" href="css/connexion.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>

<div class="auth-container">
    <h2>Connexion</h2>

    <?php if (!empty($erreur)): ?>
        <p class="message error">
            <i class="fas fa-shield-alt"></i>
            <?= htmlspecialchars($erreur) ?>
        </p>
    <?php endif; ?>

    <?php if (!$blocked): ?>
    <form method="POST" action="connexion.php<?= isset($_GET['next']) ? '?next='.urlencode($_GET['next']) : '' ?>">
        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email" required placeholder="votre@email.com"
                   value="<?= isset($email) ? htmlspecialchars($email) : '' ?>"
                   autocomplete="email">
        </div>

        <div class="form-group">
            <label>Mot de passe</label>
            <input type="password" name="motdepasse" placeholder="••••••••" required autocomplete="current-password">
        </div>

        <button type="submit" id="btn-login">Se connecter</button>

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
    <?php else: ?>
        <div style="text-align:center;padding:1rem 0;">
            <i class="fas fa-lock" style="font-size:3rem;color:var(--accent-red);margin-bottom:1rem;display:block;"></i>
            <p style="color:var(--text-muted);">Réessayez dans <?= ceil($remainingSec/60) ?> minute(s).</p>
        </div>
    <?php endif; ?>

    <div class="auth-footer">
        <p>Pas encore inscrit ? <a href="inscription.php">Créer un compte</a></p>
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
