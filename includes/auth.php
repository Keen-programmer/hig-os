<?php
require_once __DIR__ . '/config.php';

function is_authenticated(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['name']) && !empty($_SESSION['role']);
}

function require_auth(): void
{
    if (!is_authenticated()) {
        header('Location: ' . app_url('pages/login.php'));
        exit;
    }
}
