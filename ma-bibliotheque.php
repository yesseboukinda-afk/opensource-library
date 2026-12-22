<?php
require_once 'includes/session_config.php';
require_once 'includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: connexion.php?next=' . urlencode('ma-bibliotheque.php'));
    exit;
}

$userId = intval($_SESSION['user_id']);

// Créer les tables si besoin
$conn->query("CREATE TABLE IF NOT EXISTS favoris (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, livre_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_fav (user_id, livre_id), INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// --- AJAX : Suppression Avatar ---
if (isset($_POST['action']) && $_POST['action'] === 'delete_avatar') {
    $uStmt = $conn->prepare("SELECT avatar FROM utilisateurs WHERE id=?");
    $uStmt->bind_param('i', $userId);
    $uStmt->execute();
    $curr = $uStmt->get_result()->fetch_assoc()['avatar'] ?? '';
    if ($curr && $curr !== 'default.png' && file_exists(__DIR__ . '/uploads/avatar/' . $curr)) {
        @unlink(__DIR__ . '/uploads/avatar/' . $curr);
    }
    $conn->query("UPDATE utilisateurs SET avatar='default.png' WHERE id=$userId");
    echo json_encode(['success' => true]);
    exit;
}

// --- AJAX : Upload Avatar ---
if (isset($_FILES['avatar_file'])) {
    $f = $_FILES['avatar_file'];
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','gif'];
    if (in_array($ext, $allowed) && $f['size'] <= 5 * 1024 * 1024) {
        $targetDir = __DIR__ . '/uploads/avatar/';
        if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);
        $safeName = 'avatar_' . $userId . '_' . time() . '.' . $ext;
        if (move_uploaded_file($f['tmp_name'], $targetDir . $safeName)) {
            $uStmt = $conn->prepare("SELECT avatar FROM utilisateurs WHERE id=?");
            $uStmt->bind_param('i', $userId);
            $uStmt->execute();
            $curr = $uStmt->get_result()->fetch_assoc()['avatar'] ?? '';
            if ($curr && $curr !== 'default.png' && file_exists($targetDir . $curr)) {
                @unlink($targetDir . $curr);
            }
            $stmtUpdate = $conn->prepare("UPDATE utilisateurs SET avatar=? WHERE id=?");
            $stmtUpdate->bind_param('si', $safeName, $userId);
            $stmtUpdate->execute();
            echo json_encode(['success' => true, 'new_avatar' => 'uploads/avatar/' . $safeName]);
            exit;
        }
    }
    echo json_encode(['success' => false, 'error' => 'Format invalide ou fichier trop lourd (max 5 Mo).']);
    exit;
}

// Infos utilisateur
$uStmt = $conn->prepare("SELECT nom, prenom, avatar FROM utilisateurs WHERE id=?");
$uStmt->bind_param('i', $userId);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();

// Récupérer les favoris
$stmt = $conn->prepare("
    SELECT l.id, l.titre, l.auteur, l.fichier_pdf, l.categorie, l.langue,
           l.telechargements, l.likes_count, l.nb_pages, f.created_at AS fav_date,
           pl.page_courante, pl.nb_pages AS pl_nb_pages
    FROM favoris f
    JOIN livres l ON l.id = f.livre_id
    LEFT JOIN progression_lecture pl ON pl.livre_id = l.id AND pl.user_id = f.user_id
    WHERE f.user_id = ?
    ORDER BY f.created_at DESC
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();

$favoris = [];
while ($r = $result->fetch_assoc()) $favoris[] = $r;

// Récupérer les likes de l'utilisateur
$likeStmt = $conn->prepare("
    SELECT l.id, l.titre, l.auteur, l.fichier_pdf, l.categorie, l.likes_count, lk.created_at AS like_date,
           pl.page_courante, pl.nb_pages AS pl_nb_pages
    FROM likes lk
    JOIN livres l ON l.id = lk.livre_id
    LEFT JOIN progression_lecture pl ON pl.livre_id = l.id AND pl.user_id = lk.user_id
    WHERE lk.user_id = ?
    ORDER BY lk.created_at DESC
    LIMIT 12
");
$likeStmt->bind_param('i', $userId);
$likeStmt->execute();
$likes = $likeStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$avatar = $user['avatar'] ?? 'default.png';
$displayName = trim(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '')) ?: 'Utilisateur';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ma Bibliothèque — Opensource-Library</title>
    <meta name="description" content="Vos livres favoris et vos likes sur Opensource-Library.">
    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/mybooks.css">
    <link rel="stylesheet" href="css/mybooks.css">
    <link rel="stylesheet" href="css/lightbox.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* ── Page spécifique Ma Bibliothèque ── */
        .mb-hero {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            padding: 2.5rem 2rem 1.5rem;
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .avatar-wrapper {
            position: relative;
            display: inline-block;
            width: 80px;
            height: 80px;
        }
        .mb-avatar {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--accent-blue);
            box-shadow: 0 0 20px rgba(59,130,246,.4);
            transition: all 0.3s;
        }
        .avatar-overlay {
            position: absolute;
            inset: 0;
            background: rgba(0,0,0,0.6);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            opacity: 0;
            cursor: pointer;
            transition: opacity 0.3s;
            border: 3px solid transparent;
        }
        .avatar-wrapper:hover .avatar-overlay {
            opacity: 1;
        }
        .btn-delete-avatar {
            position: absolute;
            bottom: -5px;
            right: -5px;
            background: var(--accent-red);
            color: white;
            border: none;
            border-radius: 50%;
            width: 26px;
            height: 26px;
            font-size: 0.75rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 10px rgba(239,68,68,0.5);
            transition: transform 0.2s;
            z-index: 2;
        }
        .btn-delete-avatar:hover {
            transform: scale(1.15);
        }

        .mb-hero-info h2 { font-size: 1.8rem; margin-bottom: .25rem; }
        .mb-hero-info p  { color: var(--text-muted); }

        .mb-tabs {
            display: flex;
            gap: .5rem;
            padding: 0 2rem;
            max-width: 1200px;
            margin: 0 auto 1.5rem;
            border-bottom: 1px solid var(--glass-border);
        }
        .mb-tab {
            padding: .6rem 1.2rem;
            background: none;
            border: none;
            border-bottom: 3px solid transparent;
            color: var(--text-muted);
            font-size: 1rem;
            cursor: pointer;
            transition: all .2s;
        }
        .mb-tab.active, .mb-tab:hover {
            color: var(--accent-blue);
            border-bottom-color: var(--accent-blue);
        }

        .mb-section { display: none; padding: 0 2rem; max-width: 1200px; margin: 0 auto 3rem; }
        .mb-section.visible { display: block; }

        .mb-empty {
            text-align: center;
            padding: 4rem 1rem;
            color: var(--text-muted);
        }
        .mb-empty i { font-size: 3rem; display: block; margin-bottom: 1rem; opacity: .4; }

        /* ── Cartes compactes ── */
        .fav-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1.2rem;
        }
        .fav-card {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            padding: 1rem;
            position: relative;
            transition: transform .2s, box-shadow .2s;
        }
        .fav-card:hover { transform: translateY(-4px); box-shadow: 0 12px 30px rgba(0,0,0,.3); }
        .fav-card img {
            width: 100%;
            height: 140px;
            object-fit: cover;
            border-radius: 8px;
            margin-bottom: .8rem;
        }
        .fav-card h3 { font-size: .95rem; margin-bottom: .3rem; line-height: 1.3; }
        .fav-card p  { font-size: .8rem; color: var(--text-muted); margin-bottom: .6rem; }
        .fav-card-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
        .fav-card-actions a,
        .fav-card-actions button {
            flex: 1;
            min-width: 60px;
            padding: .4rem .6rem;
            border-radius: 8px;
            font-size: .78rem;
            text-align: center;
            border: none;
            cursor: pointer;
            transition: all .2s;
            text-decoration: none;
        }
        .btn-view-fav {
            background: rgba(59,130,246,.15);
            color: var(--accent-blue);
        }
        .btn-dl-fav {
            background: rgba(16,185,129,.15);
            color: #10b981;
        }
        .btn-rm-fav {
            background: rgba(239,68,68,.1);
            color: var(--accent-red);
        }
        .btn-view-fav:hover { background: rgba(59,130,246,.3); }
        .btn-dl-fav:hover   { background: rgba(16,185,129,.3); }
        .btn-rm-fav:hover   { background: rgba(239,68,68,.25); }

        .fav-badge {
            position: absolute;
            top: .5rem;
            right: .5rem;
            background: var(--accent-red);
            color: white;
            border-radius: 50%;
            width: 22px;
            height: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: .7rem;
        }
        .stats-bar {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
        }
        .stat-item { text-align: center; min-width: 80px; }
        .stat-item .num { font-size: 1.8rem; font-weight: 700; color: var(--accent-blue); }
        .stat-item .lbl { font-size: .78rem; color: var(--text-muted); }
    </style>
</head>
<body>

<!-- ─── Header ─────────────────────────────────────────────────── -->
<header class="main-header">
    <div class="logo-container">
        <img src="logo.png" alt="Logo">
        <h1 class="site-title">Ma Bibliothèque</h1>
    </div>
    <div class="user-container">
        <div class="nav-header">
            <a href="bibliotheque.php" class="nav-btn"><i class="fas fa-arrow-left"></i> Bibliothèque</a>
            <a href="mybooks.php" class="nav-btn" style="background:rgba(255,255,255,0.1);color:white;border:1px solid var(--glass-border);">
                <i class="fas fa-upload"></i> Mes Publications
            </a>
            <a href="deconnexion.php" class="nav-btn" style="background:rgba(239,68,68,0.1);color:var(--accent-red);border:1px solid var(--accent-red);">
                Déconnexion
            </a>
        </div>
    </div>
</header>

<!-- ─── Hero ───────────────────────────────────────────────────── -->
<div class="mb-hero">
    <div class="avatar-wrapper">
        <img src="uploads/avatar/<?= htmlspecialchars($avatar) ?>"
             onerror="this.src='images/default-avatar.png'"
             class="mb-avatar" alt="Avatar" id="userAvatar">
        <div class="avatar-overlay" onclick="document.getElementById('avatarInput').click();" title="Modifier la photo">
            <i class="fas fa-camera"></i>
        </div>
        <?php if ($avatar !== 'default.png'): ?>
            <button class="btn-delete-avatar" onclick="deleteAvatar()" title="Supprimer la photo" id="btnDeleteAvatar">
                <i class="fas fa-trash"></i>
            </button>
        <?php endif; ?>
    </div>
    <input type="file" id="avatarInput" accept=".jpg, .jpeg, .png, .gif" style="display:none;" onchange="uploadAvatar(this)">
    
    <div class="mb-hero-info">
        <h2><?= htmlspecialchars($displayName) ?></h2>
        <p><?= count($favoris) ?> favori<?= count($favoris) > 1 ? 's' : '' ?> · <?= count($likes) ?> like<?= count($likes) > 1 ? 's' : '' ?></p>
    </div>
</div>

<!-- ─── Tabs ───────────────────────────────────────────────────── -->
<div class="mb-tabs">
    <button class="mb-tab active" onclick="showTab('favoris', this)">
        <i class="fas fa-heart"></i> Mes Favoris (<?= count($favoris) ?>)
    </button>
    <button class="mb-tab" onclick="showTab('likes', this)">
        <i class="fas fa-thumbs-up"></i> Mes Likes (<?= count($likes) ?>)
    </button>
</div>

<!-- ─── Section Favoris ────────────────────────────────────────── -->
<div id="tab-favoris" class="mb-section visible" style="max-width:1200px;">
    <?php if (empty($favoris)): ?>
        <div class="mb-empty">
            <i class="fas fa-heart-broken"></i>
            <p>Vous n'avez aucun favori pour l'instant.</p>
            <a href="bibliotheque.php" class="nav-btn" style="display:inline-block;margin-top:1rem;">Explorer la bibliothèque</a>
        </div>
    <?php else: ?>
        <div class="stats-bar">
            <div class="stat-item">
                <div class="num"><?= count($favoris) ?></div>
                <div class="lbl">Favoris</div>
            </div>
            <?php
            $cats = array_unique(array_column($favoris, 'categorie'));
            sort($cats);
            foreach (array_slice($cats, 0, 4) as $cat):
            ?>
            <div class="stat-item">
                <div class="num" style="font-size:1rem;line-height:2;"><?= htmlspecialchars($cat) ?></div>
                <div class="lbl">catégorie</div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="fav-grid">
            <?php foreach ($favoris as $fav):
                $id           = intval($fav['id']);
                $pdfFile      = $fav['fichier_pdf'] ?? '';
                $titreFichier = pathinfo($pdfFile, PATHINFO_FILENAME);
                $imagePath    = 'images/' . $titreFichier . '.jpg';
                if (!file_exists(__DIR__ . '/' . $imagePath)) $imagePath = 'images/default.jpg';
                
                // Progression
                $pageCourante = isset($fav['page_courante']) ? intval($fav['page_courante']) : 0;
                $totalLivrePages = isset($fav['pl_nb_pages']) && intval($fav['pl_nb_pages']) > 0 ? intval($fav['pl_nb_pages']) : (isset($fav['nb_pages']) ? intval($fav['nb_pages']) : 0);
                $pct = 0;
                if ($pageCourante > 0 && $totalLivrePages > 0) {
                    $pct = min(100, round(($pageCourante / $totalLivrePages) * 100));
                }
            ?>
            <div class="fav-card" id="fav-card-<?= $id ?>">
                <div class="fav-badge"><i class="fas fa-heart"></i></div>
                <div style="position: relative; border-radius: 8px; overflow: hidden; height: 140px; margin-bottom: .8rem;">
                    <img src="<?= htmlspecialchars($imagePath) ?>"
                         onerror="this.src='images/default.jpg'"
                         alt="<?= htmlspecialchars($fav['titre']) ?>"
                         style="width:100%;height:100%;object-fit:cover;"
                         loading="lazy">
                    <?php if ($pct > 0): ?>
                        <div class="reading-progress-track">
                            <div class="reading-progress-fill" style="width:<?= $pct ?>%"></div>
                        </div>
                    <?php endif; ?>
                </div>
                <h3><?= htmlspecialchars($fav['titre']) ?></h3>
                <p><?= htmlspecialchars($fav['auteur'] ?? 'Inconnu') ?></p>
                <?php if ($pct > 0): ?>
                    <p class="reading-progress-badge">
                        <i class="fas fa-book-open"></i> Lu à <?= $pct ?>%
                    </p>
                <?php endif; ?>
                <p style="font-size:.75rem;opacity:.6;"><?= htmlspecialchars($fav['categorie'] ?? '') ?></p>
                <div class="fav-card-actions">
                    <a href="javascript:void(0)"
                       class="btn-view-fav open-pdf"
                       data-id="<?= $id ?>"
                       data-pdf="livres/<?= htmlspecialchars(rawurlencode($pdfFile)) ?>">
                        <i class="fas fa-eye"></i> <?= $pct > 0 ? 'Reprendre (' . $pct . '%)' : 'Lire' ?>
                    </a>
                    <button class="btn-dl-fav btn-download-secure" data-id="<?= $id ?>">
                        <i class="fas fa-download"></i>
                    </button>
                    <button class="btn-rm-fav" onclick="removeFav(<?= $id ?>)">
                        <i class="fas fa-heart-broken"></i>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ─── Section Likes ──────────────────────────────────────────── -->
<div id="tab-likes" class="mb-section" style="max-width:1200px;">
    <?php if (empty($likes)): ?>
        <div class="mb-empty">
            <i class="fas fa-thumbs-up" style="opacity:.3;"></i>
            <p>Vous n'avez encore aimé aucun livre.</p>
            <a href="bibliotheque.php" class="nav-btn" style="display:inline-block;margin-top:1rem;">Découvrir des livres</a>
        </div>
    <?php else: ?>
        <div class="fav-grid">
            <?php foreach ($likes as $lk):
                $id           = intval($lk['id']);
                $pdfFile      = $lk['fichier_pdf'] ?? '';
                $titreFichier = pathinfo($pdfFile, PATHINFO_FILENAME);
                $imagePath    = 'images/' . $titreFichier . '.jpg';
                if (!file_exists(__DIR__ . '/' . $imagePath)) $imagePath = 'images/default.jpg';
                
                // Progression
                $pageCourante = isset($lk['page_courante']) ? intval($lk['page_courante']) : 0;
                $totalLivrePages = isset($lk['pl_nb_pages']) && intval($lk['pl_nb_pages']) > 0 ? intval($lk['pl_nb_pages']) : (isset($lk['nb_pages']) ? intval($lk['nb_pages']) : 0);
                $pct = 0;
                if ($pageCourante > 0 && $totalLivrePages > 0) {
                    $pct = min(100, round(($pageCourante / $totalLivrePages) * 100));
                }
            ?>
            <div class="fav-card">
                <div class="fav-badge" style="background:var(--accent-blue);"><i class="fas fa-thumbs-up"></i></div>
                <div style="position: relative; border-radius: 8px; overflow: hidden; height: 140px; margin-bottom: .8rem;">
                    <img src="<?= htmlspecialchars($imagePath) ?>"
                         onerror="this.src='images/default.jpg'"
                         alt="<?= htmlspecialchars($lk['titre']) ?>"
                         style="width:100%;height:100%;object-fit:cover;"
                         loading="lazy">
                    <?php if ($pct > 0): ?>
                        <div class="reading-progress-track">
                            <div class="reading-progress-fill" style="width:<?= $pct ?>%"></div>
                        </div>
                    <?php endif; ?>
                </div>
                <h3><?= htmlspecialchars($lk['titre']) ?></h3>
                <p><?= htmlspecialchars($lk['auteur'] ?? '') ?></p>
                <?php if ($pct > 0): ?>
                    <p class="reading-progress-badge">
                        <i class="fas fa-book-open"></i> Lu à <?= $pct ?>%
                    </p>
                <?php endif; ?>
                <div class="fav-card-actions">
                    <a href="javascript:void(0)"
                       class="btn-view-fav open-pdf"
                       data-id="<?= $id ?>"
                       data-pdf="livres/<?= htmlspecialchars(rawurlencode($pdfFile)) ?>">
                        <i class="fas fa-eye"></i> <?= $pct > 0 ? 'Reprendre (' . $pct . '%)' : 'Lire' ?>
                    </a>
                    <button class="btn-dl-fav btn-download-secure" data-id="<?= $id ?>">
                        <i class="fas fa-download"></i>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ─── Toast ─────────────────────────────────────────────────── -->
<div id="toast" class="toast" style="display:none;"></div>

<footer>
    <div class="footer-content">
        <img src="logo.png" alt="Logo">
        <p>&copy; <?= date('Y') ?> | Opensource-Library</p>
        <div class="footer-links">
            <a href="mailto:yessemabicka@gmail.com">Contact Support</a>
        </div>
    </div>
</footer>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/page-flip@2.0.7/dist/js/page-flip.browser.min.js"></script>
<script src="js/lightbox.js?v=10"></script>
<script>
function showTab(name, btn) {
    document.querySelectorAll('.mb-section').forEach(s => s.classList.remove('visible'));
    document.querySelectorAll('.mb-tab').forEach(b => b.classList.remove('active'));
    document.getElementById('tab-' + name).classList.add('visible');
    btn.classList.add('active');
}

async function removeFav(livreId) {
    if (!confirm('Retirer ce livre de vos favoris ?')) return;
    const fd = new FormData();
    fd.append('action', 'toggle');
    fd.append('livre_id', livreId);
    const res  = await fetch('favoris.php', { method:'POST', body: fd });
    const data = await res.json();
    if (data.success && data.status === 'removed') {
        const card = document.getElementById('fav-card-' + livreId);
        if (card) {
            card.style.opacity = '0';
            card.style.transform = 'scale(.9)';
            card.style.transition = 'all .3s';
            setTimeout(() => card.remove(), 300);
        }
        showToast('💔 Retiré des favoris');
    }
}

async function uploadAvatar(input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    
    // basic validation
    if (file.size > 5 * 1024 * 1024) {
        showToast('Le fichier dépasse 5 Mo.', 'error');
        return;
    }
    
    const fd = new FormData();
    fd.append('avatar_file', file);
    
    showToast('Upload en cours...', 'success');
    
    try {
        const res = await fetch('ma-bibliotheque.php', { method: 'POST', body: fd });
        const data = await res.json();
        
        if (data.success) {
            document.getElementById('userAvatar').src = data.new_avatar + '?t=' + new Date().getTime();
            showToast('Photo de profil mise à jour !', 'success');
            // Show delete button if not present
            if (!document.getElementById('btnDeleteAvatar')) {
                const btn = document.createElement('button');
                btn.className = 'btn-delete-avatar';
                btn.id = 'btnDeleteAvatar';
                btn.title = 'Supprimer la photo';
                btn.innerHTML = '<i class="fas fa-trash"></i>';
                btn.onclick = deleteAvatar;
                document.querySelector('.avatar-wrapper').appendChild(btn);
            }
        } else {
            showToast(data.error || 'Erreur lors de la mise à jour', 'error');
        }
    } catch(err) {
        showToast('Erreur réseau', 'error');
    }
    input.value = ''; // Reset
}

async function deleteAvatar() {
    if (!confirm('Voulez-vous vraiment supprimer votre photo de profil ?')) return;
    
    const fd = new FormData();
    fd.append('action', 'delete_avatar');
    
    try {
        const res = await fetch('ma-bibliotheque.php', { method: 'POST', body: fd });
        const data = await res.json();
        
        if (data.success) {
            document.getElementById('userAvatar').src = 'images/default-avatar.png';
            showToast('Photo supprimée avec succès.', 'success');
            const btn = document.getElementById('btnDeleteAvatar');
            if (btn) btn.remove();
        } else {
            showToast('Erreur lors de la suppression', 'error');
        }
    } catch(err) {
        showToast('Erreur réseau', 'error');
    }
}

document.querySelectorAll('.btn-download-secure').forEach(btn => {
    btn.addEventListener('click', async e => {
        e.preventDefault();
        const livreId = btn.dataset.id;
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        btn.disabled = true;
        try {
            const res  = await fetch(`gen_token.php?livre_id=${livreId}`);
            const data = await res.json();
            if (data.url) {
                window.location.href = data.url;
                showToast('📥 Téléchargement démarré');
            } else {
                showToast(data.error || 'Erreur', 'error');
            }
        } catch(err) { showToast('Erreur réseau', 'error'); }
        btn.innerHTML = orig;
        btn.disabled = false;
    });
});

function showToast(msg, type='success') {
    const t = document.getElementById('toast');
    t.textContent = msg;
    t.className = 'toast ' + type;
    t.style.display = 'block';
    setTimeout(() => { t.style.display = 'none'; }, 3000);
}
</script>
</body>
</html>
