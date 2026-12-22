<?php
require_once 'includes/session_config.php';
require_once 'includes/db.php';

$cfgFile = __DIR__ . '/includes/config.php';
$cfg = file_exists($cfgFile) ? include $cfgFile : [];
$client_id = $cfg['google_client_id'] ?? getenv('GOOGLE_CLIENT_ID') ?: '';
$client_secret = $cfg['google_client_secret'] ?? getenv('GOOGLE_CLIENT_SECRET') ?: '';
$redirect_uri = $cfg['google_redirect_uri'] ?? 'https://opensource.gt.tc/google_callback.php';

if ($client_id === '' || $client_secret === '') {
    http_response_code(500);
    echo 'Configuration Google OAuth manquante.';
    exit;
}

if (isset($_GET['code'])) {

    // Obtenir token Google
    $token_request = curl_init("https://oauth2.googleapis.com/token");
    curl_setopt_array($token_request, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'code' => $_GET['code'],
            'client_id' => $client_id,
            'client_secret' => $client_secret,
            'redirect_uri' => $redirect_uri,
            'grant_type' => 'authorization_code'
        ]),
        CURLOPT_RETURNTRANSFER => true
    ]);
    $response = curl_exec($token_request);
    curl_close($token_request);

    $data = json_decode($response, true);
    $access_token = $data['access_token'] ?? null;

    if ($access_token) {

        // Infos utilisateur Google
        $user_info_request = curl_init("https://www.googleapis.com/oauth2/v2/userinfo");
        curl_setopt_array($user_info_request, [
            CURLOPT_HTTPHEADER => ["Authorization: Bearer $access_token"],
            CURLOPT_RETURNTRANSFER => true
        ]);
        $user_data = json_decode(curl_exec($user_info_request), true);
        curl_close($user_info_request);

        if (!empty($user_data['email'])) {
            $email = $user_data['email'];

            // Vérifier si l’utilisateur existe
            $stmt = $conn->prepare("SELECT id FROM utilisateurs WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {
                // Récupérer ID
                $stmt->bind_result($user_id);
                $stmt->fetch();
            } else {
                // Créer compte
                $stmt2 = $conn->prepare("INSERT INTO utilisateurs (email, motdepasse) VALUES (?, '')");
                $stmt2->bind_param("s", $email);
                $stmt2->execute();

                // Récupérer l'id du nouveau compte
                $user_id = $stmt2->insert_id;
                $stmt2->close();
            }

            $stmt->close();

            // Définir la session correcte
            $_SESSION['user_id'] = $user_id;

            // Redirection accueil
            header("Location: index.php");
            exit;
        }
    }
}
echo "Erreur lors de la connexion avec Google.";
?>
