<?php
// Exemple de configuration DB — copier en includes/config.php et remplir.
return [
    'db_host' => 'DB_HOST',
    'db_user' => 'DB_USER',
    'db_pass' => 'DB_PASS',
    'db_name' => 'DB_NAME',
    'db_charset' => 'utf8mb4',
    // HTTP Basic for admin panel (leave empty to disable)
    'admin_basic_user' => '',
    'admin_basic_pass' => '',
    'admin_creation_code' => '',
    'google_client_id' => '',
    'google_client_secret' => '',
    'google_redirect_uri' => 'https://example.com/google_callback.php',
];
