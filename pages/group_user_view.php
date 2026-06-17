<?php
$page_title = 'Buyer Profile';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);

$buyerId = (int) ($_GET['id'] ?? 0);
$statement = $pdo->prepare('SELECT * FROM group_users WHERE id = :id LIMIT 1');
$statement->execute(['id' => $buyerId]);
$buyer = $statement->fetch();

if (!$buyer) {
    http_response_code(404);
    exit('Buyer not found.');
}

$applicationsStatement = $pdo->prepare(
    'SELECT group_purchases.*, properties.title AS property_title, properties.location
     FROM group_purchases
     INNER JOIN properties ON properties.id = group_purchases.property_id
     WHERE group_purchases.group_user_id = :group_user_id
     ORDER BY group_purchases.created_at DESC'
);
$applicationsStatement->execute(['group_user_id' => $buyerId]);
$applications = $applicationsStatement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Buyer Profile</span>
                <h1><?php echo e($buyer['full_name']); ?></h1>
                <p><?php echo e($buyer['email']); ?> - <?php echo e($buyer['phone']); ?></p>
            </div>
            <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/group_purchases.php')); ?>"><i class="bi bi-arrow-left"></i> Group Purchases</a>
        </header>

        <section class="dashboard-panel">
            <div class="detail-list">
                <div><dt>Full Name</dt><dd><?php echo e($buyer['full_name']); ?></dd></div>
                <div><dt>Email</dt><dd><?php echo e($buyer['email']); ?></dd></div>
                <div><dt>Phone</dt><dd><?php echo e($buyer['phone']); ?></dd></div>
                <div><dt>Status</dt><dd><span class="badge text-bg-primary"><?php echo e($buyer['account_status']); ?></span></dd></div>
                <div><dt>Joined</dt><dd><?php echo e(date('M j, Y', strtotime($buyer['created_at']))); ?></dd></div>
            </div>
        </section>

        <section class="dashboard-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Applications</span>
                    <h2>Group Purchases</h2>
                </div>
            </div>

            <?php if ($applications === []): ?>
                <p class="text-muted mb-0">This buyer has not submitted a group purchase application yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table crm-table align-middle">
                        <thead>
                            <tr>
                                <th>Group</th>
                                <th>Property</th>
                                <th>Status</th>
                                <th>Funding</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $application): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo e($application['group_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo e($application['group_code']); ?></small>
                                    </td>
                                    <td><?php echo e($application['property_title']); ?><br><small class="text-muted"><?php echo e($application['location']); ?></small></td>
                                    <td><span class="badge <?php echo e(group_status_badge_class($application['status'])); ?>"><?php echo e($application['status']); ?></span></td>
                                    <td><?php echo e(format_group_money($application['total_paid_amount'])); ?> / <?php echo e(format_group_money($application['total_property_cost'])); ?></td>
                                    <td><a class="btn btn-sm btn-primary" href="<?php echo e(app_url('pages/group_purchase_view.php?id=' . (int) $application['id'])); ?>">View</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
