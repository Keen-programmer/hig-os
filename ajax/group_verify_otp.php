<?php

ob_start();

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

function group_verify_otp_json(array $payload, int $statusCode = 200): void
{
    if (ob_get_length() !== false) {
        ob_clean();
    }

    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if (!$pdo instanceof PDO) {
    group_verify_otp_json(['success' => false, 'message' => 'Service unavailable.'], 503);
}

if (empty($_SESSION['group_user_id'])) {
    group_verify_otp_json(['success' => false, 'message' => 'Create your account before verifying your phone.'], 401);
}

ensure_group_purchase_schema($pdo);

[$verified, $message] = group_verify_phone_otp($pdo, (int) $_SESSION['group_user_id'], (string) ($_POST['otp'] ?? ''));

group_verify_otp_json([
    'success' => $verified,
    'message' => $message,
    'next_step' => $verified ? 'intent' : 'verify',
], $verified ? 200 : 422);
