<?php
require_once 'includes/session_config.php';
$success = $error = '';
$cfgFile = __DIR__ . '/includes/config.php';
$cfg = file_exists($cfgFile) ? include $cfgFile : [];
$host = $cfg['db_host'] ?? getenv('DB_HOST') ?: 'localhost';
$user = $cfg['db_user'] ?? getenv('DB_USER') ?: '';
$pass = $cfg['db_pass'] ?? getenv('DB_PASS') ?: '';
$dbname = $cfg['db_name'] ?? getenv('DB_NAME') ?: '';
try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    die("Erreur : " . $e->getMessage());
}

$code_secret = $cfg['admin_creation_code'] ?? getenv('ADMIN_CREATION_CODE') ?: '';

if (isset($_POST['create_admin'])) {
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = isset($_POST['role']) ? $_POST['role'] : 'admin';
    $code = isset($_POST['code']) ? trim($_POST['code']) : '';

    if ($code !== $code_secret) {
        $error = "Code de sécurité incorrect.";
    } else {
        // Vérifie si l'admin existe déjà
        $stmt = $conn->prepare("SELECT id FROM admin WHERE email=?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = "Cet email est déjà utilisé.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO admin (email, password, role) VALUES (?, ?, ?)");
            $stmt->execute([$email, $hash, $role]);
            $success = "Admin créé avec succès !";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Créer un administrateur</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
    <style>
        body {
            background: rgb(4, 47, 92);
            font-family: 'Avenir Next', Arial, sans-serif;
            color: #fff;
            margin: 0;
            padding: 0;
            text-decoration: none;
        }
        .top-btn-bar {
            width: 100%;
            display: flex;
            justify-content: flex-start;
            align-items: center;
            margin-top: 24px;
            margin-bottom: -10px;
            text-decoration: none;
            text-decoration: none;
        }
        .top-btn-bar .home-btn {
            background: linear-gradient(90deg,#1a1a2e 60%,#0fbb40ff 100%);
            color: #fff;
            border-radius: 50px;
            font-weight: 600;
            text-decoration: none;
            box-shadow: 0 2px 8px rgba(0,0,0,0.12);
            transition: background 0.2s, color 0.2s;
            padding: 10px 22px;
            margin-left: 24px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: none;
            text-decoration: none;
            
        }
        .top-btn-bar .home-btn:hover {
            background: #0fbb40ff;
            color: #fff;
            text-decoration: none;
        }
        .form-box {
            background: rgba(255,255,255,0.08);
            backdrop-filter: blur(10px);
            border-radius: 18px;
            box-shadow: 0 2px 16px rgba(0,0,0,0.18);
            padding: 30px 40px;
            margin: 60px auto 20px auto;
            width: 350px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        
        h2 {
            text-align: center;
            margin-bottom: 18px;
            font-weight: 700;
        }
        label {
            font-weight: 600;
            color: #0fbb40ff;
            margin-bottom: 2px;
            letter-spacing: 0.5px;
        }
        input, select {
            padding: 8px;
            border-radius: 8px;
            border: none;
            background: rgba(255,255,255,0.18);
            color: #222;
            font-size: 15px;
            margin-bottom: 12px;
            width: 100%;
        }
        button {
            padding: 10px 0;
            background: linear-gradient(90deg, #0fbb40ff 60%, #1a1a2e 100%);
            color: #fff;
            border: none;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 700;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
            transition: background 0.2s;
            cursor: pointer;
            width: 100%;
            text-decoration: none;
            
        }
        button:hover {
            background: #a71d2a;
            text-decoration: none;
        }
        .error {
            color: #ff4d4d;
            font-weight: 600;
            text-align: center;
        }
        .success {
            color: #0fbb40ff;
            font-weight: 600;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="top-btn-bar">
        <a href="index.php" class="home-btn"><i class="fa fa-arrow-left"></i> Retour à l'accueil</a>
    </div>
    <div class="form-box">
        <h2><i class="fa fa-user-shield"></i> Créer un administrateur</h2>
        <?php if($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if($success): ?><div class="success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <form method="post">
            <label for="email"><i class="fa fa-envelope"></i> Email</label>
            <input type="email" name="email" id="email" required placeholder="admin@email.com">

            <label for="password"><i class="fa fa-lock"></i> Mot de passe</label>
            <input type="password" name="password" id="password" required placeholder="Mot de passe">

            <label for="role"><i class="fa fa-user-tag"></i> Rôle</label>
            <select name="role" id="role">
                <option value="admin">Administrateur</option>
                <option value="superadmin">Super Admin</option>
            </select>

            <label for="code"><i class="fa fa-key"></i> Code de sécurité</label>
            <input type="password" name="code" id="code" required placeholder="Code requis pour quitter">

            <button type="submit" name="create_admin"><i class="fa fa-plus"></i> Créer</button>
        </form>
        <a href="admin.php" class="switch-btn" style="margin-top:18px;display:inline-block;padding:8px 22px;background:#0fbb40ff;color:#fff;border-radius:50px;font-weight:600;text-decoration:none;box-shadow:0 2px 8px rgba(0,0,0,0.12);transition:background 0.2s;">
            <i class="fa fa-arrow-right"></i> aller au panneau admin
        </a>
    </div>
</body>
</html>
