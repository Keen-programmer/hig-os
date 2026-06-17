<?php
require_once __DIR__ . '/settings_helpers.php';
$buyerPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$companyName = get_company_name($pdo ?? null);
$companyShortName = get_company_short_name($pdo ?? null);
?>

<nav class="buyer-nav">
    <a class="buyer-brand" href="<?php echo e(app_url('pages/group_dashboard.php')); ?>">
        <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-sidebar'); ?>
        <span>
            <strong title="<?php echo e($companyName); ?>"><?php echo e($companyShortName); ?> Group Purchase</strong>
            <small>Buyer Dashboard</small>
        </span>
    </a>
    <div class="buyer-nav-links">
        <a class="<?php echo $buyerPage === 'group_dashboard.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_dashboard.php')); ?>">
            <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
        <a class="<?php echo $buyerPage === 'group_application_view.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_dashboard.php#applications')); ?>">
            <i class="bi bi-folder2-open"></i> My Applications
        </a>
        <a class="<?php echo in_array($buyerPage, ['group_property_select.php', 'group_application_create.php'], true) ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_property_select.php')); ?>">
            <i class="bi bi-plus-circle"></i> Start Group Purchase
        </a>
        <a href="<?php echo e(app_url('pages/group_logout.php')); ?>">
            <i class="bi bi-box-arrow-right"></i> Logout
        </a>
    </div>
</nav>
