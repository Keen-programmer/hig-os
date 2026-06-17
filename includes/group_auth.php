<?php
require_once __DIR__ . '/config.php';

function is_group_authenticated(): bool
{
    return !empty($_SESSION['group_user_id']) && !empty($_SESSION['group_user_name']) && !empty($_SESSION['group_user_email']);
}

function require_group_auth(): void
{
    if (!is_group_authenticated()) {
        header('Location: ' . app_url('pages/group_login.php'));
        exit;
    }
}

function redirect_group_if_authenticated(): void
{
    if (is_group_authenticated()) {
        header('Location: ' . app_url('pages/group_dashboard.php'));
        exit;
    }
}
