<?php
$singleCurrentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$singleNav = [
    ['page' => 'dashboard.php', 'icon' => 'bi-grid-1x2-fill', 'label' => 'Overview'],
    ['page' => 'portfolio_investment.php', 'icon' => 'bi-graph-up-arrow', 'label' => 'Portfolio Investment'],
    ['page' => 'turnkey_start.php', 'icon' => 'bi-house-heart', 'label' => 'Turnkey Development', 'matches' => ['turnkey_start.php', 'turnkey_custom_location.php', 'turnkey_own_land.php', 'turnkey_existing_land.php', 'turnkey_available_lands.php', 'turnkey_land_details.php', 'turnkey_select_design.php']],
    ['page' => 'interior_finishing_request.php', 'icon' => 'bi-brush', 'label' => 'Interior Finishing'],
    ['page' => 'project_tracker.php', 'icon' => 'bi-kanban', 'label' => 'Project Tracker', 'matches' => ['project_tracker.php', 'project_tracker_details.php']],
    ['page' => 'documents.php', 'icon' => 'bi-folder2-open', 'label' => 'Documents'],
    ['page' => 'profile.php', 'icon' => 'bi-person-circle', 'label' => 'Profile'],
];
$companyName = get_company_name($pdo ?? null);
$companyShortName = get_company_short_name($pdo ?? null);
?>
<aside class="single-sidebar group-sidebar app-sidebar" id="singleBuyerSidebar">
    <div class="single-sidebar-head sidebar-header group-sidebar-head">
        <a class="single-brand brand group-sidebar-brand" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-sidebar'); ?>
            <span>
                <strong title="<?php echo e($companyName); ?>"><?php echo e($companyShortName); ?></strong>
                <small>Single Buyer</small>
            </span>
        </a>
        <button class="single-icon-button single-sidebar-toggle sidebar-toggle sidebar-close" type="button" data-sidebar-toggle aria-label="Toggle sidebar">
            <i class="bi bi-list"></i>
        </button>
    </div>
    <nav class="single-nav sidebar-menu group-sidebar-nav" aria-label="Single buyer navigation">
        <?php foreach ($singleNav as $item): ?>
            <?php $matches = $item['matches'] ?? [$item['page']]; ?>
            <a class="single-nav-link sidebar-link <?php echo in_array($singleCurrentPage, $matches, true) ? 'active' : ''; ?>" href="<?php echo e(app_url('single_buyer/' . $item['page'])); ?>">
                <i class="bi <?php echo e($item['icon']); ?>"></i>
                <span><?php echo e($item['label']); ?></span>
            </a>
        <?php endforeach; ?>
        <a class="single-nav-link sidebar-link single-logout-link" href="<?php echo e(app_url('single_buyer/logout.php')); ?>" data-confirm-logout>
            <i class="bi bi-box-arrow-right"></i>
            <span>Logout</span>
        </a>
    </nav>
</aside>
