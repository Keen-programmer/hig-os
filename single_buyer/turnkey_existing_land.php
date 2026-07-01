<?php
require_once __DIR__ . '/auth.php';
require_single_buyer_user($pdo);

header('Location: ' . app_url('single_buyer/turnkey_available_lands.php'));
exit;
