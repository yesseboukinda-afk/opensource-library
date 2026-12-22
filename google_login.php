<?php
// AUCUNE session, AUCUN include ici

$cfgFile = __DIR__ . '/includes/config.php';
$cfg = file_exists($cfgFile) ? include $cfgFile : [];
$client_id = $cfg['google_client_id'] ?? getenv('GOOGLE_CLIENT_ID') ?: '';
$redirect_uri = $cfg['google_redirect_uri'] ?? 'https://opensource.gt.tc/google_callback.php';

if ($client_id === '') {
    http_response_code(500);
    echo 'Configuration Google OAuth manquante.';
    exit;
}

$auth_url = "https://accounts.google.com/o/oauth2/v2/auth?"
    . "scope=email%20profile&"
    . "response_type=code&"
    . "client_id=$client_id&"
    . "redirect_uri=$redirect_uri"
    . "&access_type=offline"
    . "&prompt=select_account";

header("Location: $auth_url");
exit;
?>
