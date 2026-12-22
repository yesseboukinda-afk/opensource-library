<?php
require_once 'includes/session_config.php';
require_once 'includes/db.php';

if (!isset($_SESSION['user_id'])) {

}


// Ne pas forcer l'authentification ici : la page d'accueil est publique

$sql = "SELECT * FROM livres ORDER BY date_ajout DESC LIMIT 10";
$result = $conn->query($sql);
if (!$result) {
    die("Erreur SQL : " . $conn->error);
}
$sqlTop = "SELECT * FROM livres ORDER BY telechargements DESC LIMIT 10";
               
// Top 3 des livres les plus téléchargés
$sqlTop = "SELECT * FROM livres ORDER BY telechargements DESC LIMIT 3";
$resultTop = $conn->query($sqlTop);
if (!$resultTop) {
    die("Erreur SQL Top 3 : " . $conn->error);
}
// Total des téléchargements (utilise la fonction réutilisable)
$totalTelechargements = function_exists('get_total_telechargements') ? get_total_telechargements($conn) : 0;

?>

<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <link rel="stylesheet" href="css/global.css">
  <link rel="stylesheet" href="css/index.css?v=6">
 
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Opensource-Library</title>
  <link rel="icon" type="image/svg+xml" href="/images/logo.png" sizes="80x80">
  <link rel="icon" href="images/logo.png?v=1" type="image/svg+xml">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
  <link rel="stylesheet" href="css/lightbox.css">
  <link rel="stylesheet" href="css/progress.css">
</head>
<body>

<!-- ====== BANNIÈRE AVEC LOGO + NAVIGATION ====== -->
<header class="main-header">
    <div class="logo-container">
        <img src="logo.png" alt="Logo">
        <h1 class="site-title">Opensource-Library</h1>
    </div>
    <div class="user-container">
        <div class="nav-header">
            <a href="bibliotheque.php" class="nav-btn">
                <i class="fas fa-book"></i> <span>Explorer la bibliothèque</span>
            </a>
            <?php if(!isset($_SESSION['user_id'])): ?>
                <a href="connexion.php" class="nav-btn" style="background: rgba(255,255,255,0.1); color: white; border: 1px solid var(--glass-border);">Connexion</a>
            <?php else: ?>
                <a href="mybooks.php" class="nav-btn" style="background: rgba(255,255,255,0.1); color: white; border: 1px solid var(--glass-border);">Mon Espace</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php if (isset($_SESSION['sandbox_alert'])): ?>
    <div class="alert alert-success container" style="margin-top: 80px; margin-bottom: -40px; position: relative; z-index: 10;">
        <i class="fas fa-check-circle"></i>
        <span><?= htmlspecialchars($_SESSION['sandbox_alert']) ?></span>
        <?php unset($_SESSION['sandbox_alert']); ?>
    </div>
<?php endif; ?>

<main class="container">
    <div class="glass-title">
        <span class="home-eyebrow"><i class="fas fa-book-open"></i> Ressources documentaires INPTIC</span>
        <h1>La bibliothèque numérique libre</h1>
        <p>Publiez, explorez et consultez gratuitement des ouvrages, cours et documents numériques.</p>
        <div class="stats">
            <i class="fas fa-download"></i>
            <span><strong><?= number_format($totalTelechargements, 0, ',', ' ') ?></strong> téléchargements au total</span>
        </div>
    </div>


    <section class="top3-section">
        <h2><i class="fas fa-star"></i> Les plus consultés</h2>
        <div class="livres-grid">
            <?php while ($livre = $resultTop->fetch_assoc()): ?>
                <?php 
                $titreFichier = pathinfo($livre['fichier_pdf'], PATHINFO_FILENAME);
                $imagePath = 'images/' . $titreFichier . '.jpg';
                if (!file_exists($imagePath)) { $imagePath = 'images/default.jpg'; }
                $pdfPath = !empty($livre['fichier_pdf']) ? 'livres/' . rawurlencode($livre['fichier_pdf']) : ($livre['lien'] ?? '');
                ?>
                <div class="livre">
                    <img src="<?= htmlspecialchars($imagePath) ?>" alt="Couverture" loading="lazy">
                    <div class="livre-info">
                        <h2><?= htmlspecialchars($livre['titre']) ?></h2>
                        <p><?= htmlspecialchars($livre['auteur']) ?></p>
                        <div class="livre-actions">
                            <?php if (!empty($pdfPath)): ?>
                                <a href="javascript:void(0)" class="nav-btn open-pdf" data-id="<?= intval($livre['id']) ?>" data-pdf="<?= htmlspecialchars($pdfPath) ?>" style="padding: 8px 15px; font-size: 0.8rem;">Lire</a>
                                <a href="telechargement.php?id=<?= intval($livre['id']) ?>" class="logout-button" style="padding: 8px 15px; font-size: 0.8rem; border-color: var(--accent-cyan); color: var(--accent-cyan); background: transparent;">Télécharger</a>
                            <?php else: ?>
                                <span class="error">Indisponible</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    </section>



    <section class="recent-section" style="max-width: 100vw;">
        <h2 style="justify-content: center; width: 90%; margin: 0 auto 1.5rem;"><i class="fas fa-clock"></i> Nouveautés</h2>
        <div class="livres-marquee">
            <div class="marquee-track">
                <?php 
                // On récupère les livres et on les affiche deux fois pour le scroll infini
                $booksArray = [];
                while ($row = $result->fetch_assoc()) { $booksArray[] = $row; }
                
                // On boucle deux fois sur le même tableau pour la continuité visuelle
                for ($i = 0; $i < 2; $i++):
                    foreach ($booksArray as $livre): 
                        $titreFichier = pathinfo($livre['fichier_pdf'], PATHINFO_FILENAME);
                        $pdfPath = !empty($livre['fichier_pdf']) ? 'livres/' . rawurlencode($livre['fichier_pdf']) : ($livre['lien'] ?? '');
                        $imagePath = 'images/' . $titreFichier . '.jpg';
                        if (!file_exists($imagePath)) { $imagePath = 'images/default.jpg'; }
                ?>
                    <div class="livre-card">
                        <img src="<?= htmlspecialchars($imagePath) ?>" alt="Couverture" loading="lazy">
                        <div class="livre-overlay">
                            <div class="overlay-content">
                                <h3><?= htmlspecialchars($livre['titre']) ?></h3>
                                <p><?= htmlspecialchars($livre['auteur']) ?></p>
                                <div class="card-links">
                                    <a href="javascript:void(0)" class="open-pdf" data-id="<?= intval($livre['id']) ?>" data-pdf="<?= htmlspecialchars($pdfPath) ?>"><i class="fas fa-eye"></i></a>
                                    <a href="telechargement.php?id=<?= intval($livre['id']) ?>"><i class="fas fa-download"></i></a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; endfor; ?>
            </div>
        </div>
    </section>
</main>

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
<script src="js/index.js?v=2"></script>

</body>
</html>
