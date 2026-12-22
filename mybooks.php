<?php
require_once 'includes/db.php';
require_once 'includes/session_config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: connexion.php');
    exit;
}

$userId = intval($_SESSION['user_id']);
$msg = '';
$err = '';

// ===== Récupération infos utilisateur =====
$stmt = $conn->prepare("SELECT id, email, nom, prenom, avatar, bio, date_naissance FROM utilisateurs WHERE id=?");
if (!$stmt) {
    die("Erreur SQL (préparation) : " . $conn->error);
}

$stmt->bind_param('i', $userId);

if (!$stmt->execute()) {
    die("Erreur SQL (exécution) : " . $stmt->error);
}

$user = $stmt->get_result()->fetch_assoc();

// ===== Mise à jour profil =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $nom = htmlspecialchars(trim($_POST['nom'] ?? ''), ENT_QUOTES, 'UTF-8');
    $prenom = htmlspecialchars(trim($_POST['prenom'] ?? ''), ENT_QUOTES, 'UTF-8');
    $bio = htmlspecialchars(trim($_POST['bio'] ?? ''), ENT_QUOTES, 'UTF-8');
    $email = htmlspecialchars(trim($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8');
    $date_naissance = $_POST['date_naissance'] ?? null;

    // Gestion avatar/photo
    $avatarPath = $user['avatar'] ?? 'default.png';
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $f = $_FILES['avatar'];
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','gif'];
        if (in_array($ext, $allowed)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $f['tmp_name']);
            finfo_close($finfo);
            if (in_array($mime, ['image/jpeg', 'image/png', 'image/gif'])) {
                $targetDir = __DIR__ . '/uploads/avatar/';
                if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);
                $safeName = 'avatar_' . $userId . '_' . time() . '.' . $ext;
                move_uploaded_file($f['tmp_name'], $targetDir . $safeName);
                $avatarPath = $safeName;
            } else {
                $err = 'Format MIME invalide. Utilisez jpg, png, gif.';
            }
        } else {
            $err = 'Extension invalide (jpg, png, gif uniquement).';
        }
    }

 if (!$err) {
    $stmt = $conn->prepare("UPDATE utilisateurs SET nom=?, prenom=?, bio=?, email=?, date_naissance=?, avatar=? WHERE id=?");
    $stmt->bind_param('ssssssi', $nom, $prenom, $bio, $email, $date_naissance, $avatarPath, $userId);
    if ($stmt->execute()) {
        $msg = "Profil mis à jour !";
        $_SESSION['email'] = $email;

        // Récupérer les nouvelles données utilisateur
        $stmt2 = $conn->prepare("SELECT * FROM utilisateurs WHERE id=?");
        $stmt2->bind_param('i', $userId);
        $stmt2->execute();
        $user = $stmt2->get_result()->fetch_assoc();

    } else {
        $err = "Erreur lors de la mise à jour.";
    }
}
}

// ===== CRUD Livres =====
$createSql = "CREATE TABLE IF NOT EXISTS user_livres (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    livre_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
$conn->query($createSql);

// Compter les livres de l'utilisateur
$stmtCount = $conn->prepare("SELECT COUNT(*) AS cnt FROM user_livres WHERE user_id = ?");
$stmtCount->bind_param('i', $userId);
$stmtCount->execute();
$countRes = $stmtCount->get_result()->fetch_assoc();
$myBooksCount = intval($countRes['cnt'] ?? 0);

$msg = '';
$err = '';

function mb_log($line)
{
    $logfile = __DIR__ . '/mybooks_debug.log';
    @file_put_contents($logfile, date('c') . ' ' . $line . "\n", FILE_APPEND);
}

// ===== AJOUT DE LIVRE =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_book'])) {
    $title = htmlspecialchars(trim($_POST['title'] ?? ''), ENT_QUOTES, 'UTF-8');
    $author = htmlspecialchars(trim($_POST['author'] ?? ''), ENT_QUOTES, 'UTF-8');
    $categorie = htmlspecialchars(trim($_POST['categorie'] ?? ''), ENT_QUOTES, 'UTF-8');
    $langue = htmlspecialchars(trim($_POST['langue'] ?? ''), ENT_QUOTES, 'UTF-8');
    $edition = htmlspecialchars(trim($_POST['edition'] ?? ''), ENT_QUOTES, 'UTF-8');
    $pages = intval($_POST['pages'] ?? 0);

    if (!isset($_FILES['book_file']) || $_FILES['book_file']['error'] !== UPLOAD_ERR_OK) {
        $err = 'Fichier PDF requis.';
    } elseif ($_FILES['book_file']['size'] > 25 * 1024 * 1024) {
        $err = 'Le fichier dépasse la taille maximale autorisée (25 Mo).';
    } else {
        $f = $_FILES['book_file'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $f['tmp_name']);
        finfo_close($finfo);

        if ($mime !== 'application/pdf') {
            $err = 'Le fichier doit être un PDF.';
        } else {
            $targetDir = __DIR__ . '/livres/';
            if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

            $origName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($f['name']));
            $safeName = $origName;
            $targetPath = $targetDir . $safeName;
            $counter = 1;
            while (file_exists($targetPath)) {
                $nameOnly = pathinfo($origName, PATHINFO_FILENAME);
                $ext = pathinfo($origName, PATHINFO_EXTENSION);
                $safeName = $nameOnly . '_' . time() . '_' . $counter . ($ext ? '.' . $ext : '');
                $targetPath = $targetDir . $safeName;
                $counter++;
            }

            if (move_uploaded_file($f['tmp_name'], $targetPath)) {
                @chmod($targetPath, 0644);

                // Insérer en base
                $stmt = $conn->prepare("INSERT INTO livres (titre, auteur, fichier_pdf, image, nb_pages, categorie, langue, edition) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $imageName = '';
                $stmt->bind_param('sssissss', $title, $author, $safeName, $imageName, $pages, $categorie, $langue, $edition);

                if ($stmt->execute()) {
                    $livreId = $conn->insert_id;

                    // Association à l'utilisateur
                    $stmt2 = $conn->prepare("INSERT INTO user_livres (user_id, livre_id) VALUES (?, ?)");
                    $stmt2->bind_param('ii', $userId, $livreId);
                    $stmt2->execute();

                    // Génération de vignette (si tu as le script)
                    $genUrl = 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . dirname($_SERVER['REQUEST_URI']) . '/generate_thumbnail.php?file=' . rawurlencode('livres/' . $safeName) . '&precache=1';
                    @file_get_contents($genUrl);

                    $msg = 'Livre ajouté avec succès !';
                } else {
                    $err = 'Erreur lors de l’insertion en base : ' . $conn->error;
                }
            } else {
                $err = 'Impossible de déplacer le fichier uploadé.';
            }
        }
    }
}

// ===== SUPPRESSION =====
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delId = intval($_GET['delete']);
    $stmt = $conn->prepare("SELECT livre_id FROM user_livres WHERE id=? AND user_id=?");
    $stmt->bind_param('ii', $delId, $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $livreId = intval($row['livre_id']);
        $stmt2 = $conn->prepare("SELECT fichier_pdf FROM livres WHERE id=?");
        $stmt2->bind_param('i', $livreId);
        $stmt2->execute();
        $r2 = $stmt2->get_result();
        if ($b = $r2->fetch_assoc()) {
            $file = __DIR__ . '/livres/' . $b['fichier_pdf'];
            if (file_exists($file)) @unlink($file);
        }
        $stmt3 = $conn->prepare("DELETE FROM livres WHERE id=?");
        $stmt3->bind_param('i', $livreId);
        $stmt3->execute();

        $stmt4 = $conn->prepare("DELETE FROM user_livres WHERE id=?");
        $stmt4->bind_param('i', $delId);
        $stmt4->execute();

        $msg = 'Livre supprimé avec succès.';
    }
    header('Location: mybooks.php');
    exit;
}

// ===== MODIFICATION =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_book'], $_POST['user_livre_id'])) {
    $uid = intval($_POST['user_livre_id']);
    $title = htmlspecialchars(trim($_POST['title'] ?? ''), ENT_QUOTES, 'UTF-8');
    $author = htmlspecialchars(trim($_POST['author'] ?? ''), ENT_QUOTES, 'UTF-8');
    $categorie = htmlspecialchars(trim($_POST['categorie'] ?? ''), ENT_QUOTES, 'UTF-8');
    $langue = htmlspecialchars(trim($_POST['langue'] ?? ''), ENT_QUOTES, 'UTF-8');
    $edition = htmlspecialchars(trim($_POST['edition'] ?? ''), ENT_QUOTES, 'UTF-8');
    $pages = intval($_POST['pages'] ?? 0);

    $stmt = $conn->prepare("SELECT livre_id FROM user_livres WHERE id=? AND user_id=?");
    $stmt->bind_param('ii', $uid, $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $livreId = intval($row['livre_id']);
        $stmt2 = $conn->prepare("UPDATE livres SET titre=?, auteur=?, nb_pages=?, categorie=?, langue=?, edition=? WHERE id=?");
        $stmt2->bind_param('ssisssi', $title, $author, $pages, $categorie, $langue, $edition, $livreId);
        if ($stmt2->execute()) {
            $msg = 'Document mis à jour avec succès.';
        } else {
            $err = 'Erreur lors de la mise à jour.';
        }
    }
}

// ===== RÉCUPÉRATION =====
$sql = "SELECT ul.id AS ul_id, l.id AS livre_id, l.titre, l.auteur, l.fichier_pdf, l.nb_pages, l.categorie, l.langue, l.edition, ul.created_at
        FROM user_livres ul
        LEFT JOIN livres l ON l.id = ul.livre_id
        WHERE ul.user_id = ?
        ORDER BY ul.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();
?> 

<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Opensource-library</title>
<link rel="stylesheet" href="css/mybooks.css">
<link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/lightbox.css">
    <link rel="stylesheet" href="css/progress.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
</head>
<body>
<header class="main-header">
    <div class="logo-container">
        <img src="logo.png" alt="Logo">
        <h1 class="site-title">Mon Espace</h1>
    </div>
    <div class="user-container">
        <div class="nav-header">
            <a href="bibliotheque.php" class="nav-btn"><i class="fas fa-arrow-left"></i> Retour</a>
            <a href="deconnexion.php" class="nav-btn" style="background: rgba(239, 68, 68, 0.1); color: var(--accent-red); border: 1px solid var(--accent-red);">Déconnexion</a>
        </div>
    </div>
</header>

<div class="container">
    <div style="margin-top: 40px; text-align: center;">
        <h1 style="font-size: 2.5rem; margin-bottom: 10px;">Tableau de bord</h1>
        <p style="color: var(--text-muted);">Gérez vos documents et votre profil</p>
    </div>

    <?php if($msg): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?>
        </div>
    <?php endif; ?>
    
    <?php if($err): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($err) ?>
        </div>
    <?php endif; ?>

    <div class="grid">
        <!-- Section Ajout -->
        <div class="card">
            <h2><i class="fas fa-cloud-upload-alt"></i> Publier un livre</h2>
            <form method="post" enctype="multipart/form-data" id="uploadForm" style="display: flex; flex-direction: column;">
                <div class="form-group"><label>Titre</label><input type="text" name="title" required></div>
                <div class="form-group"><label>Auteur</label><input type="text" name="author" required></div>
                <div class="form-group"><label>Catégorie</label><input type="text" name="categorie"></div>
                <div class="form-group"><label>Pages</label><input type="number" name="pages"></div>
                <div class="form-group"><label>Fichier PDF (Max 25Mo)</label><input type="file" name="book_file" accept=".pdf" required></div>
                <button type="submit" name="add_book"><i class="fas fa-upload"></i> Mettre en ligne</button>
            </form>
        </div>

        <!-- Section Liste -->
        <div class="card">
            <h2><i class="fas fa-list"></i> Mes publications</h2>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr><th>Titre</th><th>Auteur</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                        <?php while ($r = $result->fetch_assoc()): ?>
                            <tr>
                                <td data-label="Titre"><?= htmlspecialchars($r['titre'] ?? '') ?></td>
                                <td data-label="Auteur"><?= htmlspecialchars($r['auteur'] ?? '') ?></td>
                                <td data-label="Action" class="actions">
                                    <a href="javascript:void(0)" class="btn-view open-pdf" data-id="<?= intval($r['livre_id']) ?>" data-pdf="livres/<?= htmlspecialchars(rawurlencode($r['fichier_pdf'])) ?>" title="Voir"><i class="fas fa-eye"></i></a>
                                    <button type="button" class="btn-edit" onclick="document.getElementById('edit-<?= $r['ul_id'] ?>').style.display='table-row';"><i class="fas fa-edit"></i></button>
                                    <button type="button" class="btn-delete" onclick="if(confirm('Supprimer ce livre ?')) window.location.href='mybooks.php?delete=<?= $r['ul_id'] ?>'"><i class="fas fa-trash"></i></button>
                                </td>
                            </tr>
                            <tr id="edit-<?= $r['ul_id'] ?>" style="display:none; background: rgba(59, 130, 246, 0.05);">
                                <td colspan="3">
                                    <form method="post" style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; padding: 15px;">
                                        <input type="hidden" name="user_livre_id" value="<?= $r['ul_id'] ?>">
                                        <input type="text" name="title" value="<?= htmlspecialchars($r['titre']) ?>" placeholder="Titre">
                                        <input type="text" name="author" value="<?= htmlspecialchars($r['auteur']) ?>" placeholder="Auteur">
                                        <div style="grid-column: span 2; display: flex; gap: 10px;">
                                            <button type="submit" name="edit_book" class="btn-edit" style="flex: 1;">Enregistrer</button>
                                            <button type="button" onclick="document.getElementById('edit-<?= $r['ul_id'] ?>').style.display='none';" class="btn-view" style="flex: 1;">Annuler</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<footer>
    <div class="footer-content">
        <img src="logo.png" alt="Logo">
        <p>&copy; <?= date('Y'); ?> | Opensource-Library</p>
        <div class="footer-links">
            <a href="mailto:yessemabicka@gmail.com">Contact Support</a>
            <a href="mentions_legales.php">Mentions Légales</a>
        </div>
    </div>
</footer>

<script src="js/progress.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/page-flip@2.0.7/dist/js/page-flip.browser.min.js"></script>
<script src="js/lightbox.js?v=10"></script>
</body>
</html>
