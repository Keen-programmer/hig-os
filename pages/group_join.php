<?php
$page_title = 'Contributor Invitation';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);

$token = trim((string) ($_GET['token'] ?? ''));
$contributor = null;

if ($token !== '') {
    $statement = $pdo->prepare(
        'SELECT group_contributors.*, group_purchases.group_name, group_purchases.group_code
         FROM group_contributors
         INNER JOIN group_purchases ON group_purchases.id = group_contributors.group_purchase_id
         WHERE group_contributors.invite_token = :invite_token
         LIMIT 1'
    );
    $statement->execute(['invite_token' => $token]);
    $contributor = $statement->fetch() ?: null;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Contributor Invitation</span>
                <h1>Group Purchase Invitation</h1>
                <p>Contributor invitation system will be activated soon.</p>
            </div>
            <div class="topbar-actions">
                <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/group_purchases.php')); ?>"><i class="bi bi-arrow-left"></i> Group Purchases</a>
            </div>
        </header>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Coming Soon</span>
                    <h2>Contributor Portal Placeholder</h2>
                </div>
            </div>
            <?php if ($contributor): ?>
                <p><strong><?php echo e($contributor['full_name']); ?></strong> has been invited to join <strong><?php echo e($contributor['group_name']); ?></strong> (<?php echo e($contributor['group_code']); ?>).</p>
            <?php else: ?>
                <p>Contributor invitation system will be activated soon.</p>
            <?php endif; ?>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
