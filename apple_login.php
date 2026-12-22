<?php
require_once 'includes/session_config.php';

// 1. Lire la configuration locale si elle existe
$cfgFile = __DIR__ . '/includes/config.php';
$apple_configured = false;
$client_id = '';
$redirect_uri = '';

if (file_exists($cfgFile)) {
    $cfg = include $cfgFile;
    if (!empty($cfg['apple_client_id']) && !empty($cfg['apple_redirect_uri'])) {
        $apple_configured = true;
        $client_id = $cfg['apple_client_id'];
        $redirect_uri = $cfg['apple_redirect_uri'];
    }
}

// 2. Si configuré pour la production, rediriger vers Apple OAuth officiel
if ($apple_configured && !isset($_GET['demo'])) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $state;

    // Apple exige 'form_post' si le scope 'email' ou 'name' est requis
    $auth_url = "https://appleid.apple.com/auth/authorize?" . http_build_query([
        'client_id'     => $client_id,
        'redirect_uri'  => $redirect_uri,
        'response_type' => 'code id_token',
        'scope'         => 'name email',
        'response_mode' => 'form_post',
        'state'         => $state
    ]);

    header("Location: $auth_url");
    exit();
}

// 3. Sinon, afficher l'interface premium de simulation Sandbox / Guide d'intégration
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sandbox Apple Sign-In — Opensource-Library</title>
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: var(--space-lg) var(--px);
            background: var(--bg);
        }
        .sandbox-container {
            width: 100%;
            max-width: 680px;
            animation: fadeUp .6s ease-out;
        }
        .sandbox-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            padding: var(--space-lg);
            backdrop-filter: blur(24px);
            box-shadow: var(--shadow);
        }
        .header-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: rgba(167, 139, 250, 0.1);
            color: var(--purple);
            border: 1px solid rgba(167, 139, 250, 0.25);
            border-radius: 30px;
            font-size: var(--text-xs);
            font-weight: 600;
            margin-bottom: var(--space-sm);
        }
        .title {
            font-size: var(--text-2xl);
            font-weight: 700;
            background: linear-gradient(135deg, #fff, var(--purple));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: var(--space-sm);
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .desc {
            color: var(--muted);
            font-size: var(--text-sm);
            margin-bottom: var(--space-md);
            line-height: 1.6;
        }
        .section-title {
            font-size: var(--text-base);
            font-weight: 600;
            color: #fff;
            margin-top: var(--space-md);
            margin-bottom: var(--space-xs);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .sim-form {
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: var(--space-md);
            margin-top: var(--space-md);
        }
        .code-block {
            background: rgba(0, 0, 0, 0.4);
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            padding: var(--space-sm);
            font-family: 'Courier New', Courier, monospace;
            font-size: 0.85rem;
            color: #a78bfa;
            overflow-x: auto;
            margin: var(--space-xs) 0 var(--space-md) 0;
        }
        .step-list {
            margin: var(--space-sm) 0;
            padding-left: 20px;
            color: var(--muted);
            font-size: var(--text-sm);
        }
        .step-list li {
            margin-bottom: 8px;
            line-height: 1.5;
        }
        .step-list strong {
            color: #fff;
        }
        .btn-sandbox-submit {
            width: 100%;
            padding: 13px;
            background: linear-gradient(135deg, var(--purple), #8b5cf6);
            color: #fff;
            border: none;
            border-radius: var(--radius-sm);
            font-size: var(--text-base);
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 8px 24px rgba(139, 92, 246, 0.25);
            transition: transform .2s, box-shadow .2s;
        }
        .btn-sandbox-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 32px rgba(139, 92, 246, 0.4);
        }
    </style>
</head>
<body>

<div class="sandbox-container">
    <div class="sandbox-card">
        <div class="header-badge">
            <i class="fas fa-flask"></i> Environnement Sandbox / Dev
        </div>
        
        <h1 class="title">
            <i class="fab fa-apple"></i> Connexion avec Apple
        </h1>
        
        <p class="desc">
            Vous voyez cet écran car le module <strong>Sign in with Apple</strong> n'est pas encore configuré avec vos identifiants réels Apple Developer. Pour éviter tout blocage technique pendant vos tests, cette Sandbox simule le flux complet d'authentification.
        </p>

        <div class="section-title">
            <i class="fas fa-gears"></i> Comment configurer la production ?
        </div>
        <p class="desc">
            Pour activer la vraie connexion Apple, modifiez le fichier <a href="file:///home/yesse/Bureau/projets/bbliotheque_update/includes/config.php" style="color:var(--cyan); text-decoration:underline;">includes/config.php</a> et ajoutez-y vos clés Apple Developer :
        </p>
        
        <div class="code-block">
return [
    // ... config bdd
    'apple_client_id'     => 'votre.service.id', // Ex: com.bibliotheque.signin
    'apple_team_id'       => 'VOTRE_TEAM_ID',    // Ex: 10 caractères
    'apple_key_id'        => 'VOTRE_KEY_ID',     // Ex: Identifiant de clé
    'apple_redirect_uri'  => 'https://opensource.gt.tc/apple_callback.php',
];
        </div>

        <div class="sim-form">
            <div class="section-title" style="margin-top:0;">
                <i class="fas fa-circle-play"></i> Simuler un utilisateur Apple
            </div>
            <p class="desc" style="margin-bottom: var(--space-sm);">
                Entrez un e-mail fictif ci-dessous pour simuler l'envoi des données sécurisées par Apple et valider le comportement du site.
            </p>

            <form action="apple_callback.php" method="POST">
                <input type="hidden" name="state" value="simulated_state">
                <input type="hidden" name="code" value="simulated_oauth_code_xyz">
                
                <div class="form-group" style="margin-bottom: var(--space-md);">
                    <label>Adresse e-mail Apple de test</label>
                    <input type="email" name="simulated_email" required placeholder="nom@icloud.com" value="user.apple@icloud.com">
                </div>

                <div class="form-group" style="margin-bottom: var(--space-md);">
                    <label>Nom complet (optionnel)</label>
                    <input type="text" name="simulated_name" placeholder="Jean Dupont" value="Utilisateur Apple">
                </div>

                <button type="submit" class="btn-sandbox-submit">
                    <i class="fab fa-apple"></i> Simuler la connexion Apple
                </button>
            </form>
        </div>
    </div>
</div>

</body>
</html>
