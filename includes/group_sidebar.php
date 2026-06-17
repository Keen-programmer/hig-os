<?php
require_once __DIR__ . '/settings_helpers.php';

$groupCurrentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$isGroupOverview = $groupCurrentPage === 'group_dashboard.php';
$isGroupApplications = in_array($groupCurrentPage, ['group_application_view.php', 'group_application_create.php'], true);
$isGroupProperties = $groupCurrentPage === 'group_property_select.php';
$isGroupPayments = false;
$isGroupProfile = in_array($groupCurrentPage, ['group_profile.php', 'group_notifications.php'], true);
$companyName = get_company_name($pdo ?? null);
$companyShortName = get_company_short_name($pdo ?? null);
?>

<aside class="group-sidebar app-sidebar" id="groupSidebar">
    <div class="sidebar-header group-sidebar-head">
        <a class="brand" href="<?php echo e(app_url('pages/group_dashboard.php')); ?>">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-sidebar'); ?>
            <span>
                <strong title="<?php echo e($companyName); ?>"><?php echo e($companyShortName); ?></strong>
                <small>Group Buyer</small>
            </span>
        </a>
        <button class="sidebar-close" type="button" data-group-sidebar-toggle aria-label="Toggle sidebar">
            <i class="bi bi-list"></i>
        </button>
    </div>

    <nav class="sidebar-menu" aria-label="Group buyer navigation">
        <a class="sidebar-link <?php echo $isGroupOverview ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_dashboard.php')); ?>" title="Dashboard">
            <i class="bi bi-grid-1x2-fill"></i>
            <span>Dashboard</span>
        </a>

        <div class="sidebar-group">
            <button class="sidebar-link sidebar-dropdown-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#buyerApplicationsMenu" aria-expanded="<?php echo $isGroupApplications ? 'true' : 'false'; ?>" aria-controls="buyerApplicationsMenu" title="Applications">
                <i class="bi bi-folder2-open"></i>
                <span>Applications</span>
                <i class="bi bi-chevron-down ms-auto"></i>
            </button>
            <div class="collapse sidebar-submenu <?php echo $isGroupApplications ? 'show' : ''; ?>" id="buyerApplicationsMenu">
                <a class="sidebar-sublink <?php echo $groupCurrentPage === 'group_application_view.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_dashboard.php#applications')); ?>" title="My Applications">
                    <span>My Applications</span>
                </a>
                <a class="sidebar-sublink <?php echo $groupCurrentPage === 'group_application_create.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_property_select.php')); ?>" title="Start New Application">
                    <span>Start New Application</span>
                </a>
            </div>
        </div>

        <div class="sidebar-group">
            <button class="sidebar-link sidebar-dropdown-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#buyerPropertiesMenu" aria-expanded="<?php echo $isGroupProperties ? 'true' : 'false'; ?>" aria-controls="buyerPropertiesMenu" title="Properties">
                <i class="bi bi-buildings"></i>
                <span>Properties</span>
                <i class="bi bi-chevron-down ms-auto"></i>
            </button>
            <div class="collapse sidebar-submenu <?php echo $isGroupProperties ? 'show' : ''; ?>" id="buyerPropertiesMenu">
                <a class="sidebar-sublink <?php echo $isGroupProperties ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_property_select.php')); ?>" title="Browse Properties">
                    <span>Browse Properties</span>
                </a>
            </div>
        </div>

        <div class="sidebar-group">
            <button class="sidebar-link sidebar-dropdown-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#buyerPaymentsMenu" aria-expanded="<?php echo $isGroupPayments ? 'true' : 'false'; ?>" aria-controls="buyerPaymentsMenu" title="Payments">
                <i class="bi bi-wallet2"></i>
                <span>Payments</span>
                <i class="bi bi-chevron-down ms-auto"></i>
            </button>
            <div class="collapse sidebar-submenu <?php echo $isGroupPayments ? 'show' : ''; ?>" id="buyerPaymentsMenu">
                <a class="sidebar-sublink <?php echo $isGroupPayments ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_dashboard.php#applications')); ?>" title="Funding Progress">
                    <span>Funding Progress</span>
                </a>
                <a class="sidebar-sublink <?php echo $isGroupPayments ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_dashboard.php#applications')); ?>" title="Payment History">
                    <span>Payment History</span>
                </a>
            </div>
        </div>

        <div class="sidebar-group">
            <button class="sidebar-link sidebar-dropdown-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#buyerAccountMenu" aria-expanded="<?php echo $isGroupProfile ? 'true' : 'false'; ?>" aria-controls="buyerAccountMenu" title="Account">
                <i class="bi bi-person-circle"></i>
                <span>Account</span>
                <i class="bi bi-chevron-down ms-auto"></i>
            </button>
            <div class="collapse sidebar-submenu <?php echo $isGroupProfile ? 'show' : ''; ?>" id="buyerAccountMenu">
                <a class="sidebar-sublink <?php echo $groupCurrentPage === 'group_profile.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_profile.php')); ?>" title="Profile">
                    <span>Profile</span>
                </a>
                <a class="sidebar-sublink <?php echo $groupCurrentPage === 'group_notifications.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_notifications.php')); ?>" title="Notifications">
                    <span>Notifications</span>
                </a>
                <a class="sidebar-sublink" href="<?php echo e(app_url('pages/group_logout.php')); ?>" data-confirm-logout title="Logout">
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </nav>
</aside>
