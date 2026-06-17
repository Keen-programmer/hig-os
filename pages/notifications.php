<?php
$page_title = 'Notifications';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/notification_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_notifications_schema($pdo);

$filter = (string) ($_GET['filter'] ?? 'all');
if (!in_array($filter, ['all', 'read', 'unread'], true)) {
    $filter = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'mark_all_read') {
        mark_all_notifications_read($pdo, 'admin', (int) $_SESSION['user_id']);
    } elseif ($action === 'mark_read') {
        mark_notification_read($pdo, (int) ($_POST['notification_id'] ?? 0), 'admin', (int) $_SESSION['user_id']);
    }

    header('Location: ' . app_url('pages/notifications.php?filter=' . urlencode($filter)));
    exit;
}

$notifications = get_notifications($pdo, 'admin', (int) $_SESSION['user_id'], $filter, 150);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Admin Center</span>
                <h1>Notifications</h1>
                <p>Review system activity, application updates, and operational alerts.</p>
            </div>
            <form method="post">
                <input type="hidden" name="action" value="mark_all_read">
                <button class="btn btn-primary" type="submit"><i class="bi bi-check2-all"></i> Mark all as read</button>
            </form>
        </header>

        <section class="dashboard-panel">
            <div class="section-heading">
                <div class="btn-group" role="group" aria-label="Notification filter">
                    <?php foreach (['all' => 'All', 'unread' => 'Unread', 'read' => 'Read'] as $key => $label): ?>
                        <a class="btn <?php echo $filter === $key ? 'btn-primary' : 'btn-outline-secondary'; ?>" href="<?php echo e(app_url('pages/notifications.php?filter=' . $key)); ?>"><?php echo e($label); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="notification-page-list">
                <?php if ($notifications === []): ?>
                    <div class="notification-page-empty">
                        <i class="bi bi-bell"></i>
                        <h2>No notifications found.</h2>
                        <p>New activity will appear here as it happens.</p>
                    </div>
                <?php endif; ?>

                <?php foreach ($notifications as $notification): ?>
                    <article class="notification-page-item <?php echo (int) $notification['is_read'] === 0 ? 'is-unread' : ''; ?>">
                        <div>
                            <span class="notification-page-dot"></span>
                            <div>
                                <h2><?php echo e($notification['title']); ?></h2>
                                <p><?php echo e($notification['message']); ?></p>
                                <small><?php echo e(notification_time_ago($notification['created_at'])); ?></small>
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
                            <a class="btn btn-sm btn-primary" href="<?php echo e(app_url(resolve_notification_link($notification, 'admin'))); ?>">Open</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
