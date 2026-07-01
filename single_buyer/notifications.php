<?php
$page_title = 'Notifications';
require_once __DIR__ . '/auth.php';

$buyer = require_single_buyer_user($pdo);
$buyerId = (int) $buyer['id'];

$filter = (string) ($_GET['filter'] ?? 'all');
if (!in_array($filter, ['all', 'read', 'unread'], true)) {
    $filter = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'mark_all_read') {
        mark_all_notifications_read($pdo, 'buyer', $buyerId);
    } elseif ($action === 'mark_read') {
        mark_notification_read($pdo, (int) ($_POST['notification_id'] ?? 0), 'buyer', $buyerId);
    }

    header('Location: ' . app_url('single_buyer/notifications.php?filter=' . urlencode($filter)));
    exit;
}

$notifications = get_notifications($pdo, 'buyer', $buyerId, $filter, 150);

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head single-notifications-head">
    <div>
        <span class="single-kicker">Notifications</span>
        <h1>Your Updates</h1>
        <p>Review recent request, payment, and project stage updates from HIG.</p>
    </div>
    <form method="post">
        <input type="hidden" name="action" value="mark_all_read">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check2-all"></i> Mark all as read</button>
    </form>
</header>

<section class="single-panel single-notifications-panel">
    <div class="single-section-head">
        <div class="btn-group single-notification-filters" role="group" aria-label="Notification filter">
            <?php foreach (['all' => 'All', 'unread' => 'Unread', 'read' => 'Read'] as $key => $label): ?>
                <a class="btn <?php echo $filter === $key ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="<?php echo e(app_url('single_buyer/notifications.php?filter=' . $key)); ?>"><?php echo e($label); ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="notification-page-list single-notification-page-list">
        <?php if ($notifications === []): ?>
            <div class="notification-page-empty">
                <i class="bi bi-bell"></i>
                <h2>No notifications found.</h2>
                <p>New HIG updates will appear here.</p>
            </div>
        <?php endif; ?>

        <?php foreach ($notifications as $notification): ?>
            <article class="notification-page-item <?php echo (int) $notification['is_read'] === 0 ? 'is-unread' : ''; ?>">
                <div>
                    <span class="notification-page-dot"></span>
                    <div>
                        <h2><?php echo e((string) $notification['title']); ?></h2>
                        <p><?php echo e((string) $notification['message']); ?></p>
                        <small><?php echo e(notification_time_ago((string) $notification['created_at'])); ?></small>
                    </div>
                </div>
                <div class="notification-page-actions">
                    <?php if ((int) $notification['is_read'] === 0): ?>
                        <form method="post">
                            <input type="hidden" name="action" value="mark_read">
                            <input type="hidden" name="notification_id" value="<?php echo (int) $notification['id']; ?>">
                            <button class="btn btn-sm btn-outline-secondary" type="submit">Mark read</button>
                        </form>
                    <?php endif; ?>
                    <a class="btn btn-sm btn-primary" href="<?php echo e(app_url(resolve_notification_link($notification, 'single_buyer'))); ?>">Open</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
