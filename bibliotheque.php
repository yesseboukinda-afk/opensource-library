<?php
require_once 'includes/db.php';
require_once 'includes/download_tokens.php';
require_once 'includes/session_config.php';

// ──── Paramètres de recherche avancée ────────────────────────────────────
$search    = trim($_GET['search']    ?? '');
$categorie = trim($_GET['categorie'] ?? '');
$langue    = trim($_GET['langue']    ?? '');
$auteur    = trim($_GET['auteur']    ?? '');
$sort      = in_array($_GET['sort'] ?? '', ['date','downloads','likes','titre']) ? $_GET['sort'] : 'date';
$initial   = strtoupper(trim($_GET['initial'] ?? ''));
$page      = max(1, intval($_GET['page'] ?? 1));
$perPage   = 24;
$offset    = ($page - 1) * $perPage;

// ──── Colonnes likes_count (migration auto) ───────────────────────────────
$chk = $conn->query("SHOW COLUMNS FROM livres LIKE 'likes_count'");
if ($chk->num_rows === 0) {
    $conn->query("ALTER TABLE livres ADD COLUMN likes_count INT UNSIGNED NOT NULL DEFAULT 0");
}

// ──── Requête principale avec filtres ────────────────────────────────────
$where  = ['1'];
$params = [];
$types  = '';

if ($search !== '') {
    $where[]  = "(titre LIKE ? OR auteur LIKE ? OR description LIKE ?)";
    $like     = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= 'sss';
}
if ($categorie !== '' && $categorie !== 'all') {
    $where[]  = "categorie = ?";
    $params[] = $categorie;
    $types   .= 's';
}
if ($langue !== '' && $langue !== 'all') {
    $where[]  = "langue LIKE ?";
    $params[] = "%$langue%";
    $types   .= 's';
}
if ($auteur !== '') {
    $where[]  = "auteur LIKE ?";
    $params[] = "%$auteur%";
    $types   .= 's';
}
if ($initial !== '' && $initial !== 'ALL') {
    if ($initial === '#') {
        $where[] = "UPPER(SUBSTRING(titre, 1, 1)) NOT REGEXP '[A-Z]'";
    } else if (strlen($initial) === 1) {
        $where[] = "UPPER(titre) LIKE ?";
        $params[] = $initial . '%';
        $types .= 's';
    }
}

$orderMap = [
    'date'      => 'date_ajout DESC',
    'downloads' => 'telechargements DESC',
    'likes'     => 'likes_count DESC',
    'titre'     => 'titre ASC',
];
$orderBy = $orderMap[$sort];

$whereStr = implode(' AND ', $where);

// Total pour pagination
$countSql  = "SELECT COUNT(*) AS total FROM livres WHERE $whereStr";
$countStmt = $conn->prepare($countSql);
if ($types !== '') $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalRows = intval($countStmt->get_result()->fetch_assoc()['total']);
$totalPages = max(1, ceil($totalRows / $perPage));

$statsResult = $conn->query("SELECT COUNT(*) AS books, COALESCE(SUM(telechargements), 0) AS downloads FROM livres");
$libraryStats = $statsResult->fetch_assoc();
$totalDownloads = intval($libraryStats['downloads'] ?? 0);

// Livres de la page courante
$sql  = "SELECT * FROM livres WHERE $whereStr ORDER BY $orderBy LIMIT ? OFFSET ?";
$allParams = [...$params, $perPage, $offset];
$allTypes  = $types . 'ii';
$stmt = $conn->prepare($sql);
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$result = $stmt->get_result();

// ──── Catégories et langues disponibles (pour filtres dynamiques) ─────────
$catsResult  = $conn->query("SELECT DISTINCT categorie FROM livres WHERE categorie != '' ORDER BY categorie");
$categories  = [];
while ($r = $catsResult->fetch_assoc()) $categories[] = $r['categorie'];

$langResult = $conn->query("SELECT DISTINCT langue FROM livres WHERE langue != '' AND langue IS NOT NULL ORDER BY langue");
$langues    = [];
while ($r = $langResult->fetch_assoc()) $langues[] = $r['langue'];

// ──── IDs favoris et likes de l'utilisateur connecté ─────────────────────
$userId    = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
$myFavIds  = [];
$myLikeIds = [];

if ($userId) {
    // Favoris
    $conn->query("CREATE TABLE IF NOT EXISTS favoris (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, livre_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_fav (user_id, livre_id), INDEX idx_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    $fRes = $conn->query("SELECT livre_id FROM favoris WHERE user_id=$userId");
    while ($r = $fRes->fetch_assoc()) $myFavIds[] = intval($r['livre_id']);

    // Likes
    $conn->query("CREATE TABLE IF NOT EXISTS likes (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, livre_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_like (user_id, livre_id), INDEX idx_livre (livre_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    $lRes = $conn->query("SELECT livre_id FROM likes WHERE user_id=$userId");
    while ($r = $lRes->fetch_assoc()) $myLikeIds[] = intval($r['livre_id']);
}

// ──── Génération des tokens de téléchargement ─────────────────────────────
// Les tokens sont générés côté JS via AJAX pour éviter la surcharge serveur.

$isSearch = ($search !== '' || ($categorie !== '' && $categorie !== 'all') || $langue !== '' || $auteur !== '' || $initial !== '' && $initial !== 'ALL');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bibliothèque<?= $search ? ' — '.htmlspecialchars($search) : '' ?> — Opensource-Library</title>
    <meta name="description" content="Bibliothèque numérique gratuite — livres, ebooks et documents à télécharger.">
    <meta name="keywords" content="bibliothèque, livres, téléchargement, ebooks, lecture en ligne">
    <link rel="icon" href="images/logo.png" type="image/png">

    <link rel="stylesheet" href="css/global.css">
    <link rel="stylesheet" href="css/bibliotheque.css">
    <link rel="stylesheet" href="css/lightbox.css">
    <link rel="stylesheet" href="css/notif.css">
    <link rel="stylesheet" href="css/progress.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<!-- ─── Header ─────────────────────────────────────────────────────── -->
<header class="main-header">
    <div class="logo-container">
        <img src="logo.png" alt="Logo">
        <h1 class="site-title">Opensource-Library</h1>
    </div>
    <div class="user-container">
        <div class="nav-header">
            <a href="index.php" class="nav-btn"><i class="fas fa-home"></i> Accueil</a>
            <?php if (!$userId): ?>
                <a href="connexion.php" class="nav-btn" style="background:rgba(255,255,255,0.1);color:white;border:1px solid var(--glass-border);">Connexion</a>
            <?php else: ?>
                <a href="ma-bibliotheque.php" class="nav-btn" style="background:rgba(255,255,255,0.1);color:white;border:1px solid var(--glass-border);">
                    <i class="fas fa-heart"></i> Mes Favoris
                </a>
                <a href="mybooks.php" class="nav-btn" style="background:rgba(255,255,255,0.1);color:white;border:1px solid var(--glass-border);">Mon Espace</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<section class="library-hero">
    <div class="library-hero-inner">
        <div class="library-hero-copy">
            <span class="library-eyebrow"><i class="fas fa-book-open"></i> Ressources documentaires INPTIC</span>
            <h1>La bibliothèque numérique</h1>
            <p>Explorez les ouvrages et reprenez votre lecture depuis votre espace personnel.</p>
        </div>
        <div class="library-hero-actions">
            <?php if ($userId): ?>
                <a href="ma-bibliotheque.php" class="library-space-btn"><i class="fas fa-user"></i> Mon espace</a>
            <?php else: ?>
                <a href="connexion.php?next=bibliotheque.php" class="library-space-btn"><i class="fas fa-user"></i> Mon espace</a>
            <?php endif; ?>
            <?php if ($userId): ?>
                <a href="mybooks.php" class="library-space-btn library-space-btn-secondary"><i class="fas fa-bookmark"></i> Mes lectures</a>
            <?php endif; ?>
        </div>
        <div class="library-hero-stats">
            <i class="fas fa-book"></i>
            <strong><?= number_format(intval($libraryStats['books'] ?? 0), 0, ',', ' ') ?></strong> ouvrage<?= intval($libraryStats['books'] ?? 0) > 1 ? 's' : '' ?>
            <span>·</span>
            <strong><?= number_format($totalDownloads, 0, ',', ' ') ?></strong> téléchargements au total
        </div>
    </div>
</section>

<!-- ─── Catalogue ─────────────────────────────────────────────────── -->
<main class="library-catalog">
<div class="search-container library-search">
    <form method="get" action="" class="search-form" id="searchForm">
        <!-- Barre principale -->
        <div class="search-group">
            <i class="fas fa-search"></i>
            <input type="text" name="search" id="searchInput"
                   placeholder="Titre, auteur, description..."
                   value="<?= htmlspecialchars($search) ?>"
                   autocomplete="off">
        </div>

        <!-- Filtres avancés -->
        <div class="filters-row">
            <select name="categorie" id="filterCategorie">
                <option value="all">📂 Toutes catégories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= htmlspecialchars($cat) ?>" <?= $categorie === $cat ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="langue" id="filterLangue">
                <option value="all">🌍 Toutes langues</option>
                <?php foreach ($langues as $lng): ?>
                    <option value="<?= htmlspecialchars($lng) ?>" <?= stripos($langue, $lng) !== false ? 'selected' : '' ?>>
                        <?= htmlspecialchars($lng) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="sort" id="filterSort">
                <option value="date"      <?= $sort === 'date'      ? 'selected' : '' ?>>📅 Plus récents</option>
                <option value="downloads" <?= $sort === 'downloads' ? 'selected' : '' ?>>⬇️ Plus téléchargés</option>
                <option value="likes"     <?= $sort === 'likes'     ? 'selected' : '' ?>>❤️ Plus aimés</option>
                <option value="titre"     <?= $sort === 'titre'     ? 'selected' : '' ?>>🔤 Titre A-Z</option>
            </select>

            <button type="submit" class="nav-btn" id="btnSearch">
                <i class="fas fa-filter"></i> Filtrer
            </button>
            <?php if ($isSearch || $sort !== 'date'): ?>
                <a href="bibliotheque.php" class="nav-btn btn-reset">
                    <i class="fas fa-times"></i> Réinitialiser
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<nav class="alphabet-nav" aria-label="Filtrer les livres par initiale">
    <?php foreach (array_merge(range('A', 'Z'), ['#', 'ALL']) as $letter): ?>
        <?php
        $alphabetQuery = http_build_query(array_filter([
            'search' => $search,
            'categorie' => $categorie,
            'langue' => $langue,
            'auteur' => $auteur,
            'sort' => $sort !== 'date' ? $sort : '',
            'initial' => $letter === 'ALL' ? '' : $letter,
        ]));
        ?>
        <a href="bibliotheque.php<?= $alphabetQuery ? '?' . $alphabetQuery : '' ?>"
           class="<?= (($initial === '' && $letter === 'ALL') || $initial === $letter) ? 'active' : '' ?>"
           aria-label="<?= $letter === 'ALL' ? 'Toutes les lettres' : 'Livres commençant par ' . $letter ?>">
            <?= $letter ?>
        </a>
    <?php endforeach; ?>
</nav>

<div class="catalog-results">
    <p><strong><?= $totalRows ?></strong> ouvrage<?= $totalRows > 1 ? 's' : '' ?> dans le catalogue</p>
</div>

<?php if ($result && $result->num_rows > 0):
    // Regrouper par catégorie uniquement si pas de filtre actif
    $livresData = [];
    while ($livre = $result->fetch_assoc()) {
        $livresData[] = $livre;
    }

    if (!$isSearch || $initial !== '') {
        $byInitial = [];
        foreach ($livresData as $livre) {
            $first = strtoupper(substr(trim($livre['titre'] ?? '#'), 0, 1));
            $ascii = iconv('UTF-8', 'ASCII//TRANSLIT', $first);
            $first = $ascii ? strtoupper(substr($ascii, 0, 1)) : '#';
            if (!preg_match('/^[A-Z]$/', $first)) $first = '#';
            $byInitial[$first][] = $livre;
        }
        ksort($byInitial);
        foreach ($byInitial as $letter => $livres): ?>
        <section class="catalog-section">
            <h2><?= htmlspecialchars($letter) ?></h2>
            <div class="livres-grid">
                <?php foreach ($livres as $livre): ?>
                    <?= renderLivreCard($livre, $myFavIds, $myLikeIds, $userId) ?>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endforeach;
    } else {
        // Affichage plat (résultats de recherche ou tri)
        echo '<div class="livres-grid livres-flat">';
        foreach ($livresData as $livre) {
            echo renderLivreCard($livre, $myFavIds, $myLikeIds, $userId);
        }
        echo '</div>';
    }
else: ?>
    <div style="text-align:center;padding:4rem 1rem;color:var(--text-muted);">
        <i class="fas fa-book-open" style="font-size:3rem;margin-bottom:1rem;display:block;opacity:.4;"></i>
        <p>Aucun livre trouvé pour votre recherche.</p>
        <a href="bibliotheque.php" class="nav-btn" style="display:inline-block;margin-top:1rem;">Voir tous les livres</a>
    </div>
<?php endif; ?>
</main>

<!-- ─── Pagination ─────────────────────────────────────────────────── -->
<?php if ($totalPages > 1): ?>
<nav class="pagination" aria-label="Navigation pages">
    <?php
    $baseQuery = http_build_query(array_filter([
        'search'    => $search,
        'categorie' => $categorie,
        'langue'    => $langue,
        'auteur'    => $auteur,
        'sort'      => $sort !== 'date' ? $sort : '',
        'initial'   => $initial !== 'ALL' ? $initial : '',
    ]));

    $prev = $page - 1;
    $next = $page + 1;
    ?>
    <?php if ($page > 1): ?>
        <a href="?<?= $baseQuery ?>&page=<?= $prev ?>" class="page-btn"><i class="fas fa-chevron-left"></i></a>
    <?php endif; ?>

    <?php
    $start = max(1, $page - 2);
    $end   = min($totalPages, $page + 2);
    if ($start > 1) echo '<span class="page-dots">…</span>';
    for ($p = $start; $p <= $end; $p++): ?>
        <a href="?<?= $baseQuery ?>&page=<?= $p ?>"
           class="page-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
    <?php endfor;
    if ($end < $totalPages) echo '<span class="page-dots">…</span>'; ?>

    <?php if ($page < $totalPages): ?>
        <a href="?<?= $baseQuery ?>&page=<?= $next ?>" class="page-btn"><i class="fas fa-chevron-right"></i></a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<!-- ─── Footer ─────────────────────────────────────────────────────── -->
<footer>
    <div class="footer-content">
        <img src="logo.png" alt="Logo">
        <p>&copy; <?= date('Y') ?> | Opensource-Library</p>
        <div class="footer-links">
            <a href="mailto:yessemabicka@gmail.com">Contact Support</a>
            <a href="mentions_legales.php">Mentions Légales</a>
        </div>
    </div>
</footer>

<button id="backToTop" class="back-to-top" aria-label="Retour en haut">
    <i class="fas fa-arrow-up"></i>
</button>

<!-- ─── Toast notification ─────────────────────────────────────────── -->
<div id="toast" class="toast" style="display:none;"></div>

<script src="js/bibliotheque.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/page-flip@2.0.7/dist/js/page-flip.browser.min.js"></script>
<script src="js/lightbox.js?v=10"></script>
<script src="js/notif.js"></script>
<script>
// ─── Données session utilisateur ──────────────────────────────────
const IS_LOGGED = <?= $userId ? 'true' : 'false' ?>;
const MY_FAV_IDS  = <?= json_encode($myFavIds) ?>;
const MY_LIKE_IDS = <?= json_encode($myLikeIds) ?>;

// ─── Favoris AJAX ─────────────────────────────────────────────────
document.querySelectorAll('.btn-fav').forEach(btn => {
    const livreId = parseInt(btn.dataset.id);
    if (MY_FAV_IDS.includes(livreId)) btn.classList.add('active');

    btn.addEventListener('click', async e => {
        e.preventDefault();
        e.stopPropagation();
        if (!IS_LOGGED) {
            window.location = 'connexion.php?next=' + encodeURIComponent(window.location.href);
            return;
        }
        btn.disabled = true;
        try {
            const fd = new FormData();
            fd.append('action', 'toggle');
            fd.append('livre_id', livreId);
            const res  = await fetch('favoris.php', { method:'POST', body: fd });
            const data = await res.json();
            if (data.success) {
                const added = data.status === 'added';
                btn.classList.toggle('active', added);
                btn.title = added ? 'Retirer des favoris' : 'Ajouter aux favoris';
                showToast(added ? '❤️ Ajouté aux favoris' : '💔 Retiré des favoris');
            }
        } catch(err) { showToast('Erreur réseau', 'error'); }
        btn.disabled = false;
    });
});

// ─── Likes AJAX ───────────────────────────────────────────────────
document.querySelectorAll('.btn-like').forEach(btn => {
    const livreId = parseInt(btn.dataset.id);
    if (MY_LIKE_IDS.includes(livreId)) btn.classList.add('active');

    btn.addEventListener('click', async e => {
        e.preventDefault();
        e.stopPropagation();
        if (!IS_LOGGED) {
            window.location = 'connexion.php?next=' + encodeURIComponent(window.location.href);
            return;
        }
        btn.disabled = true;
        try {
            const fd = new FormData();
            fd.append('action', 'toggle');
            fd.append('livre_id', livreId);
            const res  = await fetch('likes.php', { method:'POST', body: fd });
            const data = await res.json();
            if (data.success) {
                btn.classList.toggle('active', data.liked);
                const countEl = btn.querySelector('.like-count');
                if (countEl) countEl.textContent = data.likes_count;
                showToast(data.liked ? '👍 Aimé !' : '👎 Like retiré');
            }
        } catch(err) { showToast('Erreur réseau', 'error'); }
        btn.disabled = false;
    });
});

// ─── Token de téléchargement presigné + Progress ─────────────────
document.querySelectorAll('.btn-download-secure').forEach(btn => {
    btn.addEventListener('click', async e => {
        e.preventDefault();
        if (!IS_LOGGED) {
            window.location = 'connexion.php?next=' + encodeURIComponent('bibliotheque.php');
            return;
        }
        const livreId = btn.dataset.id;
        const fileName = btn.closest('.livre').querySelector('h2').textContent || 'document';
        
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        btn.disabled = true;
        try {
            const res  = await fetch(`gen_token.php?livre_id=${livreId}`);
            const data = await res.json();
            
            if (data.url) {
                // Utiliser overlay global si présent, sinon simple redirect
                const overlay = document.querySelector('.progress-overlay');
                if (overlay) {
                    const circle = overlay.querySelector('.progress-circle');
                    const value = overlay.querySelector('.progress-value');
                    const text = overlay.querySelector('.progress-text');
                    
                    text.textContent = 'Téléchargement...';
                    circle.style.setProperty('--p', '0%');
                    value.textContent = '0%';
                    overlay.classList.add('active');
                    
                    const xhr = new XMLHttpRequest();
                    xhr.open('GET', data.url, true);
                    xhr.responseType = 'blob';
                    
                    xhr.onprogress = (event) => {
                        if (event.lengthComputable) {
                            const percent = (event.loaded / event.total) * 100;
                            circle.style.setProperty('--p', `${percent}%`);
                            value.textContent = `${Math.round(percent)}%`;
                        } else {
                            let p = parseFloat(circle.style.getPropertyValue('--p')) || 0;
                            p = (p + 5) % 100;
                            circle.style.setProperty('--p', `${p}%`);
                            value.textContent = `${Math.round(p)}%`;
                        }
                    };
                    
                    xhr.onload = () => {
                        if (xhr.status === 200) {
                            circle.style.setProperty('--p', `100%`);
                            value.textContent = `100%`;
                            setTimeout(() => overlay.classList.remove('active'), 500);
                            
                            const blob = xhr.response;
                            const blobUrl = URL.createObjectURL(blob);
                            const a = document.createElement('a');
                            a.href = blobUrl;
                            a.download = fileName + '.pdf';
                            document.body.appendChild(a);
                            a.click();
                            document.body.removeChild(a);
                            URL.revokeObjectURL(blobUrl);
                            showToast('✅ Téléchargement terminé');
                        } else {
                            overlay.classList.remove('active');
                            showToast('Le lien a expiré ou erreur', 'error');
                        }
                        btn.innerHTML = '<i class="fas fa-download"></i> Télécharger';
                        btn.disabled = false;
                    };
                    
                    xhr.onerror = () => {
                        overlay.classList.remove('active');
                        showToast('Erreur réseau', 'error');
                        btn.innerHTML = '<i class="fas fa-download"></i> Télécharger';
                        btn.disabled = false;
                    };
                    
                    xhr.send();
                } else {
                    window.location.href = data.url;
                    btn.innerHTML = '<i class="fas fa-download"></i> Télécharger';
                    btn.disabled = false;
                }
            } else {
                showToast(data.error || 'Erreur', 'error');
                btn.innerHTML = '<i class="fas fa-download"></i> Télécharger';
                btn.disabled = false;
            }
        } catch(err) {
            showToast('Erreur réseau', 'error');
            btn.innerHTML = '<i class="fas fa-download"></i> Télécharger';
            btn.disabled = false;
        }
    });
});

// ─── Toast helper ─────────────────────────────────────────────────
function showToast(msg, type='success') {
    const t = document.getElementById('toast');
    t.textContent = msg;
    t.className = 'toast ' + type;
    t.style.display = 'block';
    setTimeout(() => { t.style.display = 'none'; }, 3000);
}
</script>
<script src="js/progress.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/page-flip@2.0.7/dist/js/page-flip.browser.min.js"></script>
<script src="js/lightbox.js?v=10"></script>
<script src="js/bibliotheque.js"></script>
</body>
</html>
<?php

// ─── Helper: rendu d'une carte livre ──────────────────────────────────────
function renderLivreCard(array $livre, array $myFavIds, array $myLikeIds, ?int $userId): string {
    $id           = intval($livre['id']);
    $titre        = htmlspecialchars($livre['titre'] ?? '');
    $auteur       = htmlspecialchars($livre['auteur'] ?? 'Inconnu');
    $pages        = intval($livre['nb_pages'] ?? 0);
    $edition      = htmlspecialchars($livre['edition'] ?? '');
    $downloads    = intval($livre['telechargements'] ?? 0);
    $likesCount   = intval($livre['likes_count'] ?? 0);
    $pdfFile      = $livre['fichier_pdf'] ?? '';
    $pdfPath      = 'livres/' . $pdfFile;
    $titreFichier = pathinfo($pdfFile, PATHINFO_FILENAME);
    $imagePath    = 'images/' . $titreFichier . '.jpg';
    $usePdf       = false;

    if (!file_exists(__DIR__ . '/' . $imagePath)) {
        if (file_exists(__DIR__ . '/' . $pdfPath)) $usePdf = true;
        else $imagePath = 'images/default.jpg';
    }

    $isFav  = in_array($id, $myFavIds);
    $isLike = in_array($id, $myLikeIds);

    ob_start(); ?>
    <div class="livre" data-id="<?= $id ?>">
        <!-- Bouton favori -->
        <button class="btn-fav <?= $isFav ? 'active' : '' ?>"
                data-id="<?= $id ?>"
                title="<?= $isFav ? 'Retirer des favoris' : 'Ajouter aux favoris' ?>"
                aria-label="Favori">
            <i class="fas fa-heart"></i>
        </button>

        <a href="javascript:void(0)" class="open-pdf"
           data-id="<?= $id ?>"
           data-pdf="<?= htmlspecialchars($pdfPath) ?>"
           style="text-decoration:none;color:inherit;display:block;">
            <?php if ($usePdf): ?>
                <canvas class="pdf-preview" data-pdf="<?= htmlspecialchars($pdfPath) ?>"></canvas>
            <?php else: ?>
                <img src="<?= htmlspecialchars($imagePath) ?>" alt="<?= $titre ?>" loading="lazy">
            <?php endif; ?>
            <h2><?= $titre ?></h2>
            <p><strong>Auteur</strong> <span><?= $auteur ?></span></p>
            <?php if ($pages > 0): ?>
                <p><strong>Pages</strong> <span><?= $pages ?></span></p>
            <?php endif; ?>
            <?php if ($edition): ?>
                <p><strong>Édition</strong> <span><?= $edition ?></span></p>
            <?php endif; ?>
        </a>

        <!-- Actions -->
        <div class="livre-actions">
            <!-- Like -->
            <button class="btn-like <?= $isLike ? 'active' : '' ?>"
                    data-id="<?= $id ?>"
                    title="J'aime"
                    aria-label="Aimer ce livre">
                <i class="fas fa-thumbs-up"></i>
                <span class="like-count"><?= $likesCount ?></span>
            </button>

            <!-- Téléchargements count -->
            <span class="dl-count" title="Téléchargements">
                <i class="fas fa-download"></i> <?= $downloads ?>
            </span>

            <!-- Bouton téléchargement sécurisé -->
            <button class="btn-download-secure download-btn" data-id="<?= $id ?>">
                <i class="fas fa-download"></i> Télécharger
            </button>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
