<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/single_buyer_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_single_buyer_schema($pdo);

function is_single_buyer_authenticated(): bool
{
    return !empty($_SESSION['single_buyer_logged_in'])
        && !empty($_SESSION['single_buyer_id'])
        && !empty($_SESSION['single_buyer_name']);
}

function require_single_buyer_auth(): void
{
    if (!is_single_buyer_authenticated()) {
        header('Location: ' . app_url('single_buyer/login.php'));
        exit;
    }
}

function redirect_single_buyer_if_authenticated(): void
{
    if (is_single_buyer_authenticated()) {
        header('Location: ' . app_url('single_buyer/dashboard.php'));
        exit;
    }
}

function single_buyer_current_user(PDO $pdo): ?array
{
    if (empty($_SESSION['single_buyer_id'])) {
        return null;
    }

    $statement = $pdo->prepare(
        'SELECT * FROM group_users
         WHERE id = :id AND single_buyer_enabled = 1 AND account_status = :status
         LIMIT 1'
    );
    $statement->execute([
        'id' => (int) $_SESSION['single_buyer_id'],
        'status' => 'Active',
    ]);
    $buyer = $statement->fetch();

    return $buyer ?: null;
}

function require_single_buyer_user(PDO $pdo): array
{
    require_single_buyer_auth();
    $buyer = single_buyer_current_user($pdo);

    if (!$buyer) {
        unset($_SESSION['single_buyer_id'], $_SESSION['single_buyer_name'], $_SESSION['single_buyer_email'], $_SESSION['single_buyer_logged_in']);
        header('Location: ' . app_url('single_buyer/login.php'));
        exit;
    }

    return $buyer;
}
