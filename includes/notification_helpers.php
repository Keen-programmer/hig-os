<?php

require_once __DIR__ . '/config.php';

function ensure_notifications_schema(PDO $pdo): void
{
    static $schemaEnsured = false;

    if ($schemaEnsured) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS notifications (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            recipient_type ENUM('admin', 'buyer') NOT NULL,
            recipient_id INT UNSIGNED NOT NULL DEFAULT 0,
            title VARCHAR(190) NOT NULL,
            message TEXT NOT NULL,
            notification_type VARCHAR(40) NOT NULL DEFAULT 'info',
            related_type VARCHAR(60) NULL,
            related_id INT UNSIGNED NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY notifications_recipient_index (recipient_type, recipient_id, is_read, created_at),
            KEY notifications_related_index (related_type, related_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $schemaEnsured = true;
}

function create_notification(PDO $pdo, string $recipientType, int $recipientId, string $title, string $message, string $type = 'info', ?string $relatedType = null, ?int $relatedId = null): void
{
    if (!in_array($recipientType, ['admin', 'buyer'], true)) {
        return;
    }

    ensure_notifications_schema($pdo);

    $statement = $pdo->prepare(
        'INSERT INTO notifications (recipient_type, recipient_id, title, message, notification_type, related_type, related_id)
         VALUES (:recipient_type, :recipient_id, :title, :message, :notification_type, :related_type, :related_id)'
    );
    $statement->execute([
        'recipient_type' => $recipientType,
        'recipient_id' => max(0, $recipientId),
        'title' => substr(trim($title), 0, 190),
        'message' => trim($message),
        'notification_type' => substr(trim($type) ?: 'info', 0, 40),
        'related_type' => $relatedType !== null ? substr($relatedType, 0, 60) : null,
        'related_id' => $relatedId,
    ]);
}

function notify_all_admins(PDO $pdo, string $title, string $message, string $type = 'info', ?string $relatedType = null, ?int $relatedId = null): void
{
    ensure_notifications_schema($pdo);

    $statement = $pdo->query("SELECT id FROM users WHERE role = 'admin'");
    $adminIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));

    if ($adminIds === []) {
        create_notification($pdo, 'admin', 0, $title, $message, $type, $relatedType, $relatedId);
        return;
    }

    foreach ($adminIds as $adminId) {
        create_notification($pdo, 'admin', $adminId, $title, $message, $type, $relatedType, $relatedId);
    }
}

function recipient_notification_scope(string $recipientType): string
{
    if ($recipientType === 'admin') {
        return '(recipient_id = :recipient_id OR recipient_id = 0)';
    }

    return 'recipient_id = :recipient_id';
}

function recipient_related_ownership_scope(string $recipientType): string
{
    if ($recipientType !== 'buyer') {
        return '1 = 1';
    }

    return "(related_type IS NULL
        OR related_type <> 'group_purchase'
        OR EXISTS (
            SELECT 1
            FROM group_purchases
            WHERE group_purchases.id = notifications.related_id
              AND group_purchases.group_user_id = notifications.recipient_id
        ))";
}

function get_unread_notifications_count(PDO $pdo, string $recipientType, int $recipientId): int
{
    ensure_notifications_schema($pdo);

    $params = [
        'recipient_type' => $recipientType,
        'recipient_id' => $recipientId,
    ];
    $recipientScope = recipient_notification_scope($recipientType);
    $relatedOwnershipScope = recipient_related_ownership_scope($recipientType);
    $statement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM notifications
         WHERE recipient_type = :recipient_type
           AND {$recipientScope}
           AND is_read = 0
           AND {$relatedOwnershipScope}"
    );
    $statement->execute($params);

    return (int) $statement->fetchColumn();
}

function get_recent_notifications(PDO $pdo, string $recipientType, int $recipientId, int $limit = 10): array
{
    ensure_notifications_schema($pdo);

    $limit = max(1, min(50, $limit));
    $params = [
        'recipient_type' => $recipientType,
        'recipient_id' => $recipientId,
    ];
    $recipientScope = recipient_notification_scope($recipientType);
    $relatedOwnershipScope = recipient_related_ownership_scope($recipientType);
    $statement = $pdo->prepare(
        "SELECT *
         FROM notifications
         WHERE recipient_type = :recipient_type
           AND {$recipientScope}
           AND {$relatedOwnershipScope}
         ORDER BY created_at DESC, id DESC
         LIMIT {$limit}"
    );
    $statement->execute($params);

    return $statement->fetchAll();
}

function get_notifications(PDO $pdo, string $recipientType, int $recipientId, string $filter = 'all', int $limit = 100): array
{
    ensure_notifications_schema($pdo);

    $where = [
        'recipient_type = :recipient_type',
        recipient_notification_scope($recipientType),
        recipient_related_ownership_scope($recipientType),
    ];
    $params = [
        'recipient_type' => $recipientType,
        'recipient_id' => $recipientId,
    ];

    if ($filter === 'read') {
        $where[] = 'is_read = 1';
    } elseif ($filter === 'unread') {
        $where[] = 'is_read = 0';
    }

    $limit = max(1, min(200, $limit));
    $statement = $pdo->prepare(
        'SELECT * FROM notifications WHERE ' . implode(' AND ', $where) . " ORDER BY created_at DESC, id DESC LIMIT {$limit}"
    );
    $statement->execute($params);

    return $statement->fetchAll();
}

function mark_notification_read(PDO $pdo, int $notificationId, string $recipientType, int $recipientId): bool
{
    ensure_notifications_schema($pdo);

    $statement = $pdo->prepare(
        'UPDATE notifications
         SET is_read = 1
         WHERE id = :id
           AND recipient_type = :recipient_type
           AND ' . recipient_notification_scope($recipientType) . '
           AND ' . recipient_related_ownership_scope($recipientType)
    );
    $statement->execute([
        'id' => $notificationId,
        'recipient_type' => $recipientType,
        'recipient_id' => $recipientId,
    ]);

    return $statement->rowCount() > 0;
}

function mark_all_notifications_read(PDO $pdo, string $recipientType, int $recipientId): void
{
    ensure_notifications_schema($pdo);

    $statement = $pdo->prepare(
        'UPDATE notifications
         SET is_read = 1
         WHERE recipient_type = :recipient_type
           AND ' . recipient_notification_scope($recipientType) . '
           AND ' . recipient_related_ownership_scope($recipientType)
    );
    $statement->execute([
        'recipient_type' => $recipientType,
        'recipient_id' => $recipientId,
    ]);
}

function resolve_notification_link(array $notification, string $audience): string
{
    $relatedType = (string) ($notification['related_type'] ?? '');
    $relatedId = (int) ($notification['related_id'] ?? 0);

    if ($relatedId <= 0) {
        return match ($audience) {
            'buyer' => 'pages/group_notifications.php',
            'single_buyer' => 'single_buyer/notifications.php',
            default => 'pages/notifications.php',
        };
    }

    if ($audience === 'single_buyer') {
        return match ($relatedType) {
            'single_buyer_request' => 'single_buyer/project_tracker_details.php?id=' . $relatedId,
            'group_purchase' => 'pages/group_application_view.php?id=' . $relatedId,
            default => 'single_buyer/notifications.php',
        };
    }

    if ($audience === 'buyer') {
        return match ($relatedType) {
            'group_purchase' => 'pages/group_application_view.php?id=' . $relatedId,
            'single_buyer_request' => 'single_buyer/project_tracker_details.php?id=' . $relatedId,
            default => 'pages/group_notifications.php',
        };
    }

    return match ($relatedType) {
        'group_purchase' => 'pages/group_purchase_view.php?id=' . $relatedId,
        'single_buyer_request' => 'pages/single_buyer_request_view.php?id=' . $relatedId,
        'property' => 'pages/property_view.php?id=' . $relatedId,
        'lead' => 'pages/lead_view.php?id=' . $relatedId,
        'group_user' => 'pages/group_user_view.php?id=' . $relatedId,
        default => 'pages/notifications.php',
    };
}

function notification_time_ago(?string $dateTime): string
{
    if (!$dateTime) {
        return '';
    }

    $timestamp = strtotime($dateTime);
    if (!$timestamp) {
        return '';
    }

    $seconds = max(1, time() - $timestamp);
    if ($seconds < 60) {
        return 'Just now';
    }
    if ($seconds < 3600) {
        return floor($seconds / 60) . 'm ago';
    }
    if ($seconds < 86400) {
        return floor($seconds / 3600) . 'h ago';
    }

    return date('M j, Y', $timestamp);
}

function create_group_purchase_notifications(PDO $pdo, int $groupPurchaseId, string $eventKey, array $context = []): void
{
    $groupPurchase = function_exists('get_group_purchase') ? get_group_purchase($pdo, $groupPurchaseId) : null;

    if (!$groupPurchase) {
        return;
    }

    $groupName = (string) ($groupPurchase['group_name'] ?? 'Group purchase');
    $propertyTitle = (string) ($groupPurchase['property_title'] ?? 'the selected property');
    $note = trim((string) ($context['note'] ?? $context['admin_note'] ?? ''));
    $amount = (string) ($context['amount'] ?? '');

    $adminEvents = [
        'application_submitted' => ['New group purchase application', $groupName . ' was submitted for ' . $propertyTitle . '.', 'group_purchase', $groupPurchaseId, 'info'],
        'leader_kyc_submitted' => ['Leader KYC submitted', 'Leader KYC is ready for review on ' . $groupName . '.', 'group_purchase', $groupPurchaseId, 'info'],
        'leader_kyc_updated' => ['Leader KYC updated', 'Leader KYC status changed on ' . $groupName . '.', 'group_purchase', $groupPurchaseId, 'info'],
        'payment_recorded' => ['Payment recorded', ($amount !== '' ? $amount . ' was' : 'A payment was') . ' recorded for ' . $groupName . '.', 'group_purchase', $groupPurchaseId, 'success'],
        'funding_complete' => ['Funding reached 100%', $groupName . ' has reached full funding.', 'group_purchase', $groupPurchaseId, 'success'],
        'property_reserved' => ['Property reserved', $propertyTitle . ' is now reserved by ' . $groupName . '.', 'property', (int) $groupPurchase['property_id'], 'warning'],
        'property_sold' => ['Property sold', $propertyTitle . ' is now sold/completed for ' . $groupName . '.', 'property', (int) $groupPurchase['property_id'], 'success'],
    ];

    $buyerEvents = [
        'application_submitted' => ['Application submitted', 'Your application for ' . $groupName . ' was submitted successfully.', 'info'],
        'application_approved' => ['Application approved', 'Your application for ' . $groupName . ' has been approved.', 'success'],
        'application_rejected' => ['Application rejected', 'Your application for ' . $groupName . ' was rejected.' . ($note !== '' ? ' Note: ' . $note : ''), 'danger'],
        'application_suspended' => ['Application suspended', 'Funding for ' . $groupName . ' has been suspended.' . ($note !== '' ? ' Note: ' . $note : ''), 'warning'],
        'application_resumed' => ['Application resumed', 'Funding for ' . $groupName . ' has resumed.', 'success'],
        'more_documents_requested' => ['More documents requested', 'More documents were requested for ' . $groupName . '.' . ($note !== '' ? ' Note: ' . $note : ''), 'warning'],
        'leader_kyc_verified' => ['Leader KYC verified', 'Leader KYC for ' . $groupName . ' has been verified.', 'success'],
        'leader_kyc_rejected' => ['Leader KYC rejected', 'Leader KYC for ' . $groupName . ' was rejected.' . ($note !== '' ? ' Note: ' . $note : ''), 'danger'],
        'payment_recorded' => ['Payment recorded', ($amount !== '' ? $amount . ' was' : 'A payment was') . ' recorded for ' . $groupName . '.', 'success'],
        'funding_complete' => ['Funding complete', $groupName . ' has reached 100% funding.', 'success'],
        'document_uploaded' => ['Document uploaded', 'A new document was uploaded for ' . $groupName . '.', 'info'],
        'property_completed' => ['Property completed', $propertyTitle . ' has been marked sold/completed for ' . $groupName . '.', 'success'],
    ];

    if (isset($adminEvents[$eventKey])) {
        [$title, $message, $relatedType, $relatedId, $type] = $adminEvents[$eventKey];
        notify_all_admins($pdo, $title, $message, $type, $relatedType, (int) $relatedId);
    }

    if (isset($buyerEvents[$eventKey])) {
        [$title, $message, $type] = $buyerEvents[$eventKey];
        $buyerIds = function_exists('get_group_purchase_buyer_recipient_ids')
            ? get_group_purchase_buyer_recipient_ids($pdo, $groupPurchaseId)
            : array_filter([(int) ($groupPurchase['group_user_id'] ?? 0)]);

        foreach ($buyerIds as $buyerId) {
            create_notification($pdo, 'buyer', (int) $buyerId, $title, $message, $type, 'group_purchase', $groupPurchaseId);
        }
    }
}
