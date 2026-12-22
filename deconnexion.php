<?php
require_once 'includes/session_config.php';
session_destroy();
header('Location: connexion.php');
exit();
