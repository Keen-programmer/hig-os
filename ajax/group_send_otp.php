<?php

ob_start();

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

function group_otp_json(array $payload, int $statusCode = 200): void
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
    group_otp_json(['success' => false, 'message' => 'Service unavailable.'], 503);
}

if (empty($_SESSION['group_user_id'])) {
    group_otp_json(['success' => false, 'message' => 'Create your account before requesting an OTP.'], 401);
}

ensure_group_purchase_schema($pdo);

$groupUser = get_group_user($pdo, (int) $_SESSION['group_user_id']);

if (!$groupUser) {
    group_otp_json(['success' => false, 'message' => 'Create your account before requesting an OTP.'], 401);
}

if ((int) ($groupUser['phone_verified'] ?? 0) === 1) {
    group_otp_json(['success' => true, 'message' => 'Phone number already verified.']);
}

[$sent, $message, $localOtp] = group_generate_phone_otp($pdo, (int) $groupUser['id'], (string) $groupUser['phone']);

$payload = [
    'success' => $sent,
    'message' => $message,
    'expires_in' => 600,
];

if ($localOtp !== null) {
    $payload['debug_otp'] = $localOtp;
}

group_otp_json($payload, $sent ? 200 : 429);
