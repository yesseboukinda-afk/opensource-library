<?php
require_once 'includes/session_config.php';

// Charger configuration DB si disponible
$cfgFile = __DIR__ . '/includes/config.php';
if (file_exists($cfgFile)) {
    $cfg = include $cfgFile;
    $host = $cfg['db_host'] ?? 'localhost';
    $user = $cfg['db_user'] ?? '';
    $pass = $cfg['db_pass'] ?? '';
    $dbname = $cfg['db_name'] ?? '';
    $charset = $cfg['db_charset'] ?? 'utf8';
} else {
    $host = getenv('DB_HOST') ?: 'localhost';
    $user = getenv('DB_USER') ?: '';
    $pass = getenv('DB_PASS') ?: '';
    $dbname = getenv('DB_NAME') ?: '';
    $charset = 'utf8';
}
require_once __DIR__ . '/includes/rate_limit.php';

try {
    $conn_pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=$charset", $user, $pass);
    $conn_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn = $conn_pdo; // alias pour PDO
} catch (Exception $e) {
    die("Erreur : " . $e->getMessage());
}

// Ensure $cfg exists for later checks
$cfg = isset($cfg) && is_array($cfg) ? $cfg : [];

// HTTP Basic protection (optional) using includes/config.php credentials
if (!empty($cfg['admin_basic_user'])) {
    $basUser = $cfg['admin_basic_user'];
    $basPass = $cfg['admin_basic_pass'] ?? '';
    if (!isset($_SERVER['PHP_AUTH_USER']) || $_SERVER['PHP_AUTH_USER'] !== $basUser || $_SERVER['PHP_AUTH_PW'] !== $basPass) {
        header('WWW-Authenticate: Basic realm="Admin Area"');
        header('HTTP/1.0 401 Unauthorized');
        echo 'Authentification requise.';
        exit;
    }
}

// CSRF helpers
require_once __DIR__ . '/includes/csrf.php';

// Fonction utilitaire

function nettoyer_nom($str) {
    $str = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $str);
    $str = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $str);
    return strtolower($str);
}


//  Déconnexion

if (isset($_GET['logout'])) {
    // Clear session and cookie securely
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'], $params['secure'], $params['httponly']
        );
    }
    session_destroy();
    header("Location: admin.php");
    exit();
}


// ── Connexion admin avec rate limiting ───────────────────────────────────
if (isset($_POST['login'])) {
    // Utiliser mysqli $conn_raw pour le rate limiting
    $connRaw = new mysqli($host, $user, $pass, $dbname);
    $connRaw->set_charset($charset ?? 'utf8mb4');

    if (rl_is_blocked($connRaw, 'admin_login')) {
        $error = "Trop de tentatives. Réessayez dans " . ceil(rl_remaining_seconds($connRaw, 'admin_login') / 60) . " minute(s).";
    } else {
        $email = $_POST['email'];
        $password = $_POST['password'];

        $stmt = $conn->prepare("SELECT * FROM admin WHERE email=? AND (role='admin' OR role='superadmin')");
        $stmt->execute([$email]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($admin && password_verify($password, $admin['password'])) {
            rl_reset($connRaw, 'admin_login');
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $admin['id'];
        } else {
            rl_record_fail($connRaw, 'admin_login', 5, 600, 1800);
            $error = "Identifiants incorrects.";
        }
        $connRaw->close();
    }
}


//  Suppression d’un admin

if (isset($_GET['delete_user']) && isset($_SESSION['admin_id'])) {
    // CSRF check (GET token)
    if (!verify_csrf_token($_GET['token'] ?? null)) {
        header("Location: admin.php");
        exit();
    }
    $uid = intval($_GET['delete_user']);
    if ($uid !== $_SESSION['admin_id']) {
        $conn->prepare("DELETE FROM admin WHERE id=?")->execute([$uid]);
    }
    header("Location: admin.php");
    exit();
}


//  Suppression livre (unitaire)

if (isset($_GET['delete_book']) && isset($_SESSION['admin_id'])) {
    if (!verify_csrf_token($_GET['token'] ?? null)) {
        header("Location: admin.php");
        exit();
    }
    $bid = intval($_GET['delete_book']);
    $stmt = $conn->prepare("SELECT fichier_pdf FROM livres WHERE id=?");
    $stmt->execute([$bid]);
    $book = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($book && file_exists(__DIR__ . '/livres/' . $book['fichier_pdf'])) {
        unlink(__DIR__ . '/livres/' . $book['fichier_pdf']);
    }
    $conn->prepare("DELETE FROM livres WHERE id=?")->execute([$bid]);
    header("Location: admin.php");
    exit();
}


//  Suppression multiple

if (isset($_POST['delete_selected']) && isset($_POST['selected_books']) && isset($_SESSION['admin_id'])) {
    // CSRF check for POST actions
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        header("Location: admin.php");
        exit();
    }
    foreach ($_POST['selected_books'] as $bid) {
        $bid = intval($bid);
        $stmt = $conn->prepare("SELECT fichier_pdf FROM livres WHERE id=?");
        $stmt->execute([$bid]);
        $book = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($book && file_exists(__DIR__ . '/livres/' . $book['fichier_pdf'])) {
            unlink(__DIR__ . '/livres/' . $book['fichier_pdf']);
        }
        $conn->prepare("DELETE FROM livres WHERE id=?")->execute([$bid]);
    }
    header("Location: admin.php");
    exit();
}


// Ajout d’un livre

if (isset($_POST['add_book']) && isset($_SESSION['admin_id'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = "Jeton CSRF invalide.";
    } else {
    $title = trim($_POST['title']);
    $author = trim($_POST['author']);
    $categorie = trim($_POST['categorie']);
    $pages = intval($_POST['pages']);
    $langue = trim($_POST['langue']);
    $edition = trim($_POST['edition']);

    $stmt_check = $conn->prepare("SELECT id FROM livres WHERE titre=? AND auteur=?");
    $stmt_check->execute([$title, $author]);
    $exists = $stmt_check->fetch();

    if ($exists) {
        $error = "Ce livre existe déjà !";
    } else {
        $target_dir = __DIR__ . "/livres/";
        $image_dir = __DIR__ . "/images/";
        if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
        if (!file_exists($image_dir)) mkdir($image_dir, 0777, true);

        $file_name = time() . "_" . nettoyer_nom(basename($_FILES["book_file"]["name"]));
        $target_file = $target_dir . $file_name;

        // Validate upload: size and MIME
        $maxSize = 50 * 1024 * 1024; // 50 MB
        if (!isset($_FILES['book_file']) || $_FILES['book_file']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Fichier invalide.';
        } elseif ($_FILES['book_file']['size'] > $maxSize) {
            $error = 'Le fichier est trop volumineux (max 50MB).';
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $_FILES['book_file']['tmp_name']);
            finfo_close($finfo);
            if ($mime !== 'application/pdf') {
                $error = 'Le fichier doit être un PDF.';
            } else {
                if (move_uploaded_file($_FILES["book_file"]["tmp_name"], $target_file)) {
                    @chmod($target_file, 0644);
            $image_name = pathinfo($file_name, PATHINFO_FILENAME) . ".jpg";
            $image_path = $image_dir . $image_name;
            include_once("convertimg.php");
            convert_pdf_to_image($target_file, $image_path);

            try {
                $stmt = $conn->prepare("
                    INSERT INTO livres (titre, auteur, fichier_pdf, image, nb_pages, categorie, langue, edition)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$title, $author, $file_name, $image_name, $pages, $categorie, $langue, $edition]);
                $success = "Livre ajouté avec succès !";
            } catch (PDOException $e) {
                $error = "Erreur SQL : " . $e->getMessage();
            }
        } else {
            $error = "Erreur lors de l’upload du fichier.";
        }
    }
    }
}
}
}
//  Édition d’un livre

if (isset($_POST['edit_book']) && isset($_SESSION['admin_id'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        header("Location: admin.php");
        exit();
    }
    $edit_id = intval($_POST['edit_book_id']);
    $edit_title = trim($_POST['edit_title']);
    $edit_author = trim($_POST['edit_author']);
    $edit_pages = intval($_POST['edit_pages']);
    $edit_categorie = trim($_POST['edit_categorie']);
    $edit_langue = trim($_POST['edit_langue']);
    $edit_edition = trim($_POST['edit_edition']);

    $stmt = $conn->prepare("UPDATE livres SET titre=?, auteur=?, nb_pages=?, categorie=?, langue=?, edition=? WHERE id=?");
    $stmt->execute([$edit_title, $edit_author, $edit_pages, $edit_categorie, $edit_langue, $edit_edition, $edit_id]);

    header("Location: admin.php");
    exit();
}


//  Récupération des données

$admins = $conn->query("SELECT id, email, role, created_at FROM admin")->fetchAll();


//  Recherche de livres (par titre, auteur, catégorie)

$search_clauses = [];
$params = [];
if (!empty($_GET['title'])) {
    $search_clauses[] = "titre LIKE ?";
    $params[] = "%" . trim($_GET['title']) . "%";
}
if (!empty($_GET['author'])) {
    $search_clauses[] = "auteur LIKE ?";
    $params[] = "%" . trim($_GET['author']) . "%";
}
if (!empty($_GET['categorie'])) {
    $search_clauses[] = "categorie LIKE ?";
    $params[] = "%" . trim($_GET['categorie']) . "%";
}

$sql = "SELECT id, titre, auteur, fichier_pdf, nb_pages, categorie, langue, edition, telechargements, COALESCE(likes_count,0) AS likes_count FROM livres";
if ($search_clauses) {
    $sql .= " WHERE " . implode(" AND ", $search_clauses);
}
$sql .= " ORDER BY id DESC";
$stmt = $conn->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

// ── Statistiques globales ─────────────────────────────────────────────────
$stats = [];
try {
    $stats['total_livres']    = $conn->query("SELECT COUNT(*) FROM livres")->fetchColumn();
    $stats['total_users']     = $conn->query("SELECT COUNT(*) FROM utilisateurs")->fetchColumn();
    $stats['total_downloads'] = $conn->query("SELECT SUM(telechargements) FROM livres")->fetchColumn() ?? 0;

    // Likes
    $likesCheck = $conn->query("SHOW TABLES LIKE 'likes'")->fetchColumn();
    $stats['total_likes'] = $likesCheck ? $conn->query("SELECT COUNT(*) FROM likes")->fetchColumn() : 0;

    // Favoris
    $favCheck = $conn->query("SHOW TABLES LIKE 'favoris'")->fetchColumn();
    $stats['total_favoris'] = $favCheck ? $conn->query("SELECT COUNT(*) FROM favoris")->fetchColumn() : 0;

    // IPs bloquées
    $rlCheck = $conn->query("SHOW TABLES LIKE 'rate_limits'")->fetchColumn();
    $stats['blocked_ips'] = $rlCheck ? $conn->query("SELECT COUNT(*) FROM rate_limits WHERE blocked_until > NOW()")->fetchColumn() : 0;

    // Top 5 livres
    $topBooks = $conn->query("SELECT titre, telechargements, likes_count FROM livres ORDER BY telechargements DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $topBooks = [];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administration - Opensource-Library</title>
    <link rel="icon" type="image/svg+xml" href="/images/logo.png" sizes="80x80">
    <link rel="stylesheet" href="css/admin.css">
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/lightbox.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js"></script>
</head>
<body>

<header class="main-header" style="position: relative; margin-bottom: 40px;">
    <div class="logo-container">
        <img src="logo.png" alt="Logo">
        <h1 class="site-title">Administration</h1>
    </div>
    <div class="user-container">
        <a href="index.php" class="nav-btn"><i class="fas fa-home"></i> Accueil</a>
    </div>
</header>

<?php if(isset($_SESSION['admin_id'])): ?>
<?php
$admin_email = $conn->prepare("SELECT email FROM admin WHERE id=?");
$admin_email->execute([$_SESSION['admin_id']]);
$admin_email = $admin_email->fetchColumn();
?>
<div class="blur-box">
    <span><i class="fa fa-user"></i> <?= htmlspecialchars($admin_email) ?></span>
    <a href="admin.php?logout=1" class="logout-btn">Déconnexion</a>
</div>

<!-- ─── Statistiques ──────────────────────────────────────────── -->
<div style="max-width:1200px;margin:0 auto 2rem;padding:0 20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px;">
    <?php
    $statItems = [
        ['icon'=>'fa-book','label'=>'Livres','value'=>$stats['total_livres'],'color'=>'var(--accent-cyan)'],
        ['icon'=>'fa-users','label'=>'Utilisateurs','value'=>$stats['total_users'],'color'=>'var(--accent-blue)'],
        ['icon'=>'fa-download','label'=>'Téléchargements','value'=>number_format(intval($stats['total_downloads'])),'color'=>'var(--accent-green)'],
        ['icon'=>'fa-thumbs-up','label'=>'Likes','value'=>$stats['total_likes'],'color'=>'#a78bfa'],
        ['icon'=>'fa-heart','label'=>'Favoris','value'=>$stats['total_favoris'],'color'=>'var(--accent-red)'],
        ['icon'=>'fa-shield-alt','label'=>'IPs bloquées','value'=>$stats['blocked_ips'],'color'=>'#f59e0b'],
    ];
    foreach ($statItems as $s): ?>
    <div style="background:var(--glass-bg);border:1px solid var(--glass-border);border-radius:16px;padding:1.2rem;text-align:center;">
        <i class="fas <?= $s['icon'] ?>" style="font-size:1.6rem;color:<?= $s['color'] ?>;display:block;margin-bottom:.5rem;"></i>
        <div style="font-size:1.6rem;font-weight:700;color:<?= $s['color'] ?>;"><?= $s['value'] ?></div>
        <div style="font-size:.78rem;color:var(--text-muted);margin-top:.2rem;"><?= $s['label'] ?></div>
    </div>
    <?php endforeach; ?>
</div>

<!-- ─── Top livres ────────────────────────────────────────────── -->
<?php if (!empty($topBooks)): ?>
<div style="max-width:1200px;margin:0 auto 2rem;padding:0 20px;">
    <h2 style="margin-bottom:1rem;"><i class="fas fa-trophy" style="color:#f59e0b;"></i> Top 5 livres</h2>
    <div style="background:var(--glass-bg);border:1px solid var(--glass-border);border-radius:16px;overflow:hidden;">
    <?php foreach ($topBooks as $i => $tb): ?>
        <div style="display:flex;align-items:center;gap:1rem;padding:.8rem 1.2rem;border-bottom:1px solid var(--glass-border);">
            <span style="font-size:1.2rem;font-weight:700;color:<?= $i === 0 ? '#f59e0b' : 'var(--text-muted)' ?>;min-width:24px;">#<?= $i+1 ?></span>
            <span style="flex:1;font-weight:500;"><?= htmlspecialchars($tb['titre']) ?></span>
            <span style="color:var(--accent-green);font-size:.85rem;"><i class="fas fa-download"></i> <?= number_format(intval($tb['telechargements'])) ?></span>
            <span style="color:#a78bfa;font-size:.85rem;"><i class="fas fa-thumbs-up"></i> <?= intval($tb['likes_count'] ?? 0) ?></span>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<h2><i class="fas fa-user-shield"></i> Administrateurs</h2>
<div class="table-container">
    <table>
        <thead>
            <tr><th>ID</th><th>Email</th><th>Role</th><th>Créé le</th><th>Action</th></tr>
        </thead>
        <tbody>
            <?php foreach($admins as $a): ?>
            <tr>
                <td data-label="ID"><?= $a['id'] ?></td>
                <td data-label="Email"><?= htmlspecialchars($a['email']) ?></td>
                <td data-label="Role"><?= htmlspecialchars($a['role']) ?></td>
                <td data-label="Créé le"><?= htmlspecialchars($a['created_at']) ?></td>
                <td data-label="Action">
                    <?php if($a['id']!=$_SESSION['admin_id']): ?>
                        <a href="?delete_user=<?= $a['id'] ?>&token=<?= htmlspecialchars(csrf_token()) ?>" class="logout-btn" style="padding: 5px 10px;" onclick="return confirm('Supprimer cet admin ?');"><i class="fa fa-trash"></i></a>
                    <?php else: ?>
                        <span class="badge">Moi</span>
                    <?php endif;?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<h2><i class="fas fa-plus-circle"></i> Ajouter un livre</h2>
<?php if(isset($error)) echo "<p class='error'>$error</p>"; ?>
<?php if(isset($success)) echo "<p class='success'>$success</p>"; ?>
<div class="blur-box" style="flex-direction:column; max-width: 800px;">
    <form method="post" enctype="multipart/form-data" style="width: 100%; display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <?= csrf_input() ?>
        <div class="form-group"><label>Titre</label><input type="text" name="title" required></div>
        <div class="form-group"><label>Auteur</label><input type="text" name="author" required></div>
        <div class="form-group"><label>Catégorie</label><input type="text" name="categorie" required></div>
        <div class="form-group"><label>Langue</label><input type="text" name="langue" required></div>
        <div class="form-group"><label>Édition</label><input type="text" name="edition" required></div>
        <div class="form-group"><label>Pages</label><input type="number" name="pages" required></div>
        <div class="form-group" style="grid-column: 1 / -1;"><label>Fichier PDF</label><input type="file" name="book_file" accept=".pdf" required></div>
        <button type="submit" name="add_book" style="grid-column: 1 / -1;">Ajouter au catalogue</button>
    </form>
</div>

<h2><i class="fas fa-search"></i> Gestion du catalogue</h2>
<div class="blur-box" style="max-width: 900px; padding: 20px;">
    <form method="get" action="admin.php" style="width: 100%; display: flex; gap: 15px; flex-wrap: wrap;">
        <input type="text" name="title" placeholder="Titre" value="<?= isset($_GET['title']) ? htmlspecialchars($_GET['title']) : '' ?>" style="flex:1; min-width: 150px; margin: 0;">
        <input type="text" name="author" placeholder="Auteur" value="<?= isset($_GET['author']) ? htmlspecialchars($_GET['author']) : '' ?>" style="flex:1; min-width: 150px; margin: 0;">
        <input type="text" name="categorie" placeholder="Catégorie" value="<?= isset($_GET['categorie']) ? htmlspecialchars($_GET['categorie']) : '' ?>" style="flex:1; min-width: 150px; margin: 0;">
        <button type="submit" style="padding: 10px 20px;">Filtrer</button>
        <a href="admin.php" class="nav-btn" style="background: rgba(255,255,255,0.1); border: 1px solid var(--glass-border);">Reset</a>
    </form>
</div>

<form method="post" id="booksForm">
    <?= csrf_input() ?>
    <div style="text-align: right; margin-bottom: 20px; width: 95%; max-width: 1200px; margin: 0 auto 20px;">
        <button type="submit" name="delete_selected" class="logout-btn" onclick="return confirm('Supprimer la sélection ?');">
            <i class="fas fa-trash-alt"></i> Supprimer la sélection
        </button>
    </div>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th><input type="checkbox" id="selectAll" onclick="toggleAllBooks(this)"></th>
                    <th>ID</th><th>Titre</th><th>Auteur</th><th>Pages</th><th>Catégorie</th><th>⬇️ DL</th><th>❤️ Likes</th><th>PDF</th><th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($books as $b): ?>
                <tr>
                    <td data-label="Sél."><input type="checkbox" name="selected_books[]" value="<?= $b['id'] ?>"></td>
                    <td data-label="ID"><?= $b['id'] ?></td>
                    <td data-label="Titre"><?= htmlspecialchars($b['titre'] ?? '') ?></td>
                    <td data-label="Auteur"><?= htmlspecialchars($b['auteur'] ?? '') ?></td>
                    <td data-label="Pages"><?= htmlspecialchars($b['nb_pages'] ?? '') ?></td>
                    <td data-label="Catégorie"><?= htmlspecialchars($b['categorie'] ?? '') ?></td>
                    <td data-label="⬇️"><?= intval($b['telechargements'] ?? 0) ?></td>
                    <td data-label="❤️"><?= intval($b['likes_count'] ?? 0) ?></td>
                    <td data-label="PDF"><a href="javascript:void(0)" class="nav-btn open-pdf" data-pdf="livres/<?= htmlspecialchars($b['fichier_pdf']) ?>" style="padding: 5px 10px; font-size: 0.8rem;">Voir</a></td>
                    <td data-label="Action">
                        <div style="display: flex; gap: 5px; justify-content: center;">
                            <button type="button" class="nav-btn" style="padding: 5px 10px; font-size: 0.8rem;" onclick="document.getElementById('edit-book-<?= $b['id'] ?>').style.display='table-row';"><i class="fas fa-edit"></i></button>
                            <a href="?delete_book=<?= $b['id'] ?>&token=<?= htmlspecialchars(csrf_token()) ?>" class="logout-btn" style="padding: 5px 10px; font-size: 0.8rem;" onclick="return confirm('Supprimer ce livre ?');"><i class="fas fa-trash"></i></a>
                        </div>
                    </td>
                </tr>
                <tr id="edit-book-<?= $b['id'] ?>" style="display:none; background: rgba(59, 130, 246, 0.05);">
                    <td colspan="8">
                        <form method="post" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; padding: 20px;">
                            <?= csrf_input() ?>
                            <input type="hidden" name="edit_book_id" value="<?= $b['id'] ?>">
                            <input type="text" name="edit_title" value="<?= htmlspecialchars($b['titre']) ?>" placeholder="Titre" required>
                            <input type="text" name="edit_author" value="<?= htmlspecialchars($b['auteur']) ?>" placeholder="Auteur" required>
                            <input type="number" name="edit_pages" value="<?= htmlspecialchars($b['nb_pages']) ?>" placeholder="Pages" min="1">
                            <input type="text" name="edit_categorie" value="<?= htmlspecialchars($b['categorie']) ?>" placeholder="Catégorie">
                            <input type="text" name="edit_langue" value="<?= htmlspecialchars($b['langue']) ?>" placeholder="Langue">
                            <input type="text" name="edit_edition" value="<?= htmlspecialchars($b['edition']) ?>" placeholder="Édition">
                            <div style="display: flex; gap: 10px;">
                                <button type="submit" name="edit_book" style="flex: 1;">OK</button>
                                <button type="button" onclick="document.getElementById('edit-book-<?= $b['id'] ?>').style.display='none';" style="flex: 1; background: #666;">Annuler</button>
                            </div>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</form>

<script>
function toggleAllBooks(source){
document.querySelectorAll('input[name="selected_books[]"]').forEach(cb=>cb.checked=source.checked);
}
</script>

<?php else: ?>
<h2>Connexion administrateur</h2>
<?php if(isset($error)) echo "<p class='error'>$error</p>"; ?>
<form method="post" class="blur-box" style="flex-direction:column;width:300px;">
<input type="email" name="email" placeholder="Email" required>
<input type="password" name="password" placeholder="Mot de passe" required>
<button type="submit" name="login">Connexion</button>
</form>
<?php endif; ?>
<script src="js/lightbox.js"></script>
</body>
</html>
