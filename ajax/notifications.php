<?php

ob_start();

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_once __DIR__ . '/../includes/notification_helpers.php';

function notification_json_response(array $payload, int $statusCode = 200): void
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
    notification_json_response(['ok' => false, 'success' => false, 'message' => 'Service unavailable'], 503);
}

$recipientType = '';
$recipientId = 0;
$context = (string) ($_POST['context'] ?? $_GET['context'] ?? '');
$action = (string) ($_POST['action'] ?? $_GET['action'] ?? 'fetch_recent');
$hasBuyerSession = !empty($_SESSION['group_user_id']);
$hasSingleBuyerSession = !empty($_SESSION['single_buyer_id']);

if ($context === 'single_buyer' && $hasSingleBuyerSession) {
    $recipientType = 'buyer';
    $recipientId = (int) $_SESSION['single_buyer_id'];
} elseif ($context === 'buyer' && $hasBuyerSession) {
    $recipientType = 'buyer';
    $recipientId = (int) $_SESSION['group_user_id'];
} elseif (is_authenticated()) {
    $recipientType = 'admin';
    $recipientId = (int) $_SESSION['user_id'];
} elseif ($hasBuyerSession) {
    $recipientType = 'buyer';
    $recipientId = (int) $_SESSION['group_user_id'];
} elseif ($hasSingleBuyerSession) {
    $recipientType = 'buyer';
    $recipientId = (int) $_SESSION['single_buyer_id'];
}

if ($recipientType === '' || $recipientId <= 0) {
    if ($action === 'fetch_recent') {
        notification_json_response([
            'ok' => true,
            'success' => true,
            'unread_count' => 0,
            'notifications' => [],
            'view_all_url' => app_url($context === 'single_buyer' ? 'single_buyer/notifications.php' : ($context === 'buyer' ? 'pages/group_notifications.php' : 'pages/notifications.php')),
        ]);
    }

    notification_json_response(['ok' => false, 'success' => false, 'message' => 'Unauthorized'], 401);
}

function notification_payload(array $notification, string $audience): array
{
    return [
        'id' => (int) $notification['id'],
        'title' => (string) $notification['title'],
        'message' => (string) $notification['message'],
        'type' => (string) $notification['notification_type'],
        'is_read' => (int) $notification['is_read'],
        'created_at' => (string) $notification['created_at'],
        'time' => notification_time_ago($notification['created_at'] ?? null),
        'time_ago' => notification_time_ago($notification['created_at'] ?? null),
        'url' => app_url(resolve_notification_link($notification, $audience)),
    ];
}

try {
    if ($action === 'fetch_recent') {
        $notifications = get_recent_notifications($pdo, $recipientType, $recipientId, 10);
        $audience = $context === 'single_buyer' ? 'single_buyer' : $recipientType;
        notification_json_response([
            'ok' => true,
            'success' => true,
            'unread_count' => get_unread_notifications_count($pdo, $recipientType, $recipientId),
            'notifications' => array_map(fn($item) => notification_payload($item, $audience), $notifications),
            'view_all_url' => app_url($context === 'single_buyer' ? 'single_buyer/notifications.php' : ($recipientType === 'buyer' ? 'pages/group_notifications.php' : 'pages/notifications.php')),
        ]);
    }

    if ($action === 'mark_read') {
        $notificationId = (int) ($_POST['id'] ?? 0);
        if ($notificationId <= 0) {
            throw new RuntimeException('Invalid notification.');
        }

        mark_notification_read($pdo, $notificationId, $recipientType, $recipientId);
        notification_json_response([
            'ok' => true,
            'success' => true,
            'unread_count' => get_unread_notifications_count($pdo, $recipientType, $recipientId),
        ]);
    }

    if ($action === 'mark_all_read') {
        mark_all_notifications_read($pdo, $recipientType, $recipientId);
        notification_json_response(['ok' => true, 'success' => true, 'unread_count' => 0]);
    }

    notification_json_response(['ok' => false, 'success' => false, 'message' => 'Unsupported action'], 400);
} catch (Throwable $exception) {
    notification_json_response(['ok' => false, 'success' => false, 'message' => 'Notification action failed.'], 400);
}
