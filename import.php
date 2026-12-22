<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Connexion PDO
$cfgFile = __DIR__ . '/includes/config.php';
$cfg = file_exists($cfgFile) ? include $cfgFile : [];
$host = $cfg['db_host'] ?? getenv('DB_HOST') ?: 'localhost';
$dbname = $cfg['db_name'] ?? getenv('DB_NAME') ?: '';
$user = $cfg['db_user'] ?? getenv('DB_USER') ?: '';
$pass = $cfg['db_pass'] ?? getenv('DB_PASS') ?: '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✅ Connexion réussie<br>";
} catch (PDOException $e) {
    die("❌ Erreur de connexion : " . $e->getMessage());
}

// Dossiers
$livresDir = __DIR__ . '/livres';
$imagesDir = __DIR__ . '/images';
if (!is_dir($imagesDir)) mkdir($imagesDir, 0755, true);

// Parcours des PDF
$files = scandir($livresDir);
foreach ($files as $file) {
    if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'pdf') continue;

    $pdfPath = $livresDir . '/' . $file;
    $nomFichier = pathinfo($file, PATHINFO_FILENAME);

    // Utilise le nom original du fichier
    $nomNettoye = $nomFichier; 
    $nouveauNom = $file;

    // Nom image correspondante
    $imageName = $nomNettoye . '.jpg';
    $imagePath = $imagesDir . '/' . $imageName;

    // Copie l'image par défaut si elle n'existe pas
    if (!file_exists($imagePath)) {
        copy(__DIR__ . '/default.jpg', $imagePath);
        echo "📸 Image par défaut utilisée : $imageName<br>";
    }

    // Vérifie si le PDF est déjà en base
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM livres WHERE fichier_pdf = ?");
    $stmt->execute([$nouveauNom]);
    if ($stmt->fetchColumn() > 0) {
        echo "⚠️ Déjà présent : $nouveauNom<br>";
        continue;
    }

    // Insertion en base
    try {
        $stmt = $pdo->prepare("INSERT INTO livres (titre, auteur, fichier_pdf, image) VALUES (?, ?, ?, ?)");
        $stmt->execute([$nomNettoye, 'Inconnu', $nouveauNom, $imageName]);
        echo "📚 Livre ajouté : $nomNettoye<br>";
    } catch (PDOException $e) {
        echo "❌ Erreur SQL : " . $e->getMessage() . "<br>";
    }
}
?>
