<?php
require_once 'includes/session_config.php';
$userId = $_SESSION['user_id'] ?? null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mentions Légales — Opensource-Library</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" href="images/logo.png" type="image/png">
    <style>
        .legal-container {
            max-width: 900px;
            margin: 120px auto 60px;
            padding: var(--space-xl);
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            backdrop-filter: blur(16px);
            color: var(--text);
        }
        .legal-container h1 {
            font-size: 2.5rem;
            margin-bottom: var(--space-lg);
            background: linear-gradient(135deg, #fff, var(--accent-cyan));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-align: center;
        }
        .legal-container h2 {
            font-size: 1.5rem;
            color: var(--cyan);
            margin-top: var(--space-lg);
            margin-bottom: var(--space-sm);
            border-bottom: 1px solid var(--border);
            padding-bottom: 8px;
        }
        .legal-container p, .legal-container ul {
            margin-bottom: var(--space-md);
            line-height: 1.7;
            color: var(--text-muted);
        }
        .legal-container ul {
            padding-left: 20px;
        }
        .legal-container li {
            margin-bottom: 8px;
        }
    </style>
</head>
<body>

<header class="main-header">
    <div class="logo-container">
        <a href="index.php" style="display:flex; align-items:center; text-decoration:none; gap:10px;">
            <img src="logo.png" alt="Logo" style="height:40px;">
            <h1 class="site-title" style="color:#fff; font-size:1.2rem; margin:0;">Opensource-Library</h1>
        </a>
    </div>
    <div class="user-container">
        <a href="bibliotheque.php" class="nav-btn"><i class="fas fa-book"></i> Bibliothèque</a>
        <?php if ($userId): ?>
            <a href="ma-bibliotheque.php" class="nav-btn"><i class="fas fa-user"></i> Mon Espace</a>
            <a href="deconnexion.php" class="logout-button"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
        <?php else: ?>
            <a href="connexion.php" class="login-button"><i class="fas fa-sign-in-alt"></i> Connexion</a>
        <?php endif; ?>
    </div>
</header>

<main class="legal-container">
    <h1>Mentions Légales</h1>
    
    <h2>1. Éditeur du site</h2>
    <p>Le site <strong>Opensource-Library</strong> est édité par Ghosters links .<br>
    Contact : <a href="mailto:yessemabicka@gmail.com" style="color:var(--accent-cyan);">yessemabicka@gmail.com</a></p>

    <h2>2. Hébergement</h2>
    <p>Ce site est hébergé par <strong>InfinityFree</strong>.<br>
    Site web : <a href="https://infinityfree.net" target="_blank" rel="noopener noreferrer" style="color:var(--accent-cyan);">infinityfree.net</a><br>
    L'hébergeur possède les moyens matériels nécessaires pour assurer la sécurité et la pérennité du site internet.</p>

    <h2>3. Propriété intellectuelle</h2>
    <p>La structure générale du site, ainsi que les textes, graphiques, images, sons et vidéos la composant, sont la propriété de l'éditeur ou de ses partenaires. Toute représentation et/ou reproduction et/ou exploitation partielle ou totale de ce site, par quelque procédé que ce soit, sans l'autorisation préalable et par écrit de l'éditeur est strictement interdite et serait susceptible de constituer une contrefaçon.</p>

    <h2>4. Contenu utilisateur et responsabilité</h2>
    <p>Opensource-Library est une plateforme permettant à ses utilisateurs de partager des documents (livres, thèses, cours). Les utilisateurs sont seuls responsables des documents qu'ils mettent en ligne. Ils s'engagent à s'assurer qu'ils disposent des droits d'auteur nécessaires pour partager ces documents publiquement.</p>
    <p>L'éditeur d'Opensource-Library ne saurait être tenu responsable du contenu publié par les utilisateurs. Toutefois, en cas de signalement d'un contenu illicite ou violant des droits d'auteur (DMCA), l'éditeur s'engage à retirer le document concerné dans les plus brefs délais.</p>

    <h2>5. Données personnelles</h2>
    <p>Conformément à la réglementation en vigueur (RGPD), les données personnelles collectées lors de l'inscription (nom, prénom, email) sont exclusivement destinées au fonctionnement du site (gestion des comptes, favoris, etc.). Ces données ne seront en aucun cas cédées, vendues ou louées à des tiers.</p>
    <p>Vous disposez d'un droit d'accès, de rectification, d'effacement et d'opposition concernant vos données personnelles. Pour exercer ce droit, veuillez nous contacter à l'adresse email mentionnée plus haut.</p>

    <h2>6. Cookies</h2>
    <p>Le site Opensource-Library utilise uniquement des cookies strictement nécessaires au fonctionnement de la plateforme (comme les sessions de connexion). Aucun cookie de traçage publicitaire intrusif n'est utilisé.</p>

</main>

<footer style="text-align:center; padding: 40px; border-top: 1px solid var(--border); margin-top: 40px;">
    <p style="color: var(--text-muted);">&copy; <?= date('Y') ?> | Opensource-Library</p>
</footer>

</body>
</html>
