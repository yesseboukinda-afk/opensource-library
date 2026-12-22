<?php
/**
 * Session Configuration
 * Configure secure session cookies before any session_start()
 */

// Only configure if session hasn't started yet
if (session_status() === PHP_SESSION_NONE) {
    // Detect HTTPS correctly (works with most server configs)
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
             || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
             || (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    
    // Get domain from HTTP_HOST
    $domain = '';
    if (!empty($_SERVER['HTTP_HOST'])) {
        $domain = explode(':', $_SERVER['HTTP_HOST'])[0];
    }
    
    // Set secure cookie parameters
    session_set_cookie_params([
        'lifetime' => 0,      // Session expires when browser closes
        'path' => '/',        // Available to entire site
        'domain' => $domain,  // Current domain only
        'secure' => $isSecure, // HTTPS only if available
        'httponly' => true,   // No JavaScript access
        'samesite' => 'Lax'   // CSRF protection
    ]);
    
    // Start session
    session_start();
}
?>
