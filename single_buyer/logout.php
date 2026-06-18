<?php
require_once __DIR__ . '/auth.php';

unset($_SESSION['single_buyer_id'], $_SESSION['single_buyer_name'], $_SESSION['single_buyer_email'], $_SESSION['single_buyer_logged_in']);
session_regenerate_id(true);

header('Location: ' . app_url('single_buyer/login.php'));
exit;
