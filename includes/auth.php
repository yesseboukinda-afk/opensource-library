<?php
// Démarrer la session uniquement si elle n'est pas déjà active
if (session_status() === PHP_SESSION_NONE) {
    // Detect HTTPS correctly for all server types
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
             || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
             || (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    
    // Get the domain from HTTP_HOST
    $domain = '';
    if (!empty($_SERVER['HTTP_HOST'])) {
        // Remove port if present
        $domain = explode(':', $_SERVER['HTTP_HOST'])[0];
    }
    
    // Configure session cookie params
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => $domain,  // Use actual domain for better compatibility
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    
    session_start();
}

// Vérifier si l'utilisateur est connecté
if (empty($_SESSION['user_id']) || empty($_SESSION['email'])) {
    // Rediriger vers la page de connexion
    header('Location: connexion.php');
    exit();
}
