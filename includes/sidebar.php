<?php
require_once __DIR__ . '/settings_helpers.php';
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$leadPages = ['leads.php', 'lead_create.php', 'lead_view.php', 'lead_edit.php'];
$propertyPages = ['properties.php', 'property_create.php', 'property_view.php', 'property_edit.php'];
$groupPurchasePages = ['group_purchases.php', 'group_purchase_create.php', 'group_purchase_view.php', 'group_join.php'];
$singleBuyerPages = ['single_buyer_requests.php', 'single_buyer_request_view.php'];
$settingsPages = ['settings.php', 'email_templates.php', 'notifications.php', 'payment_settings.php'];
$settingsTab = (string) ($_GET['tab'] ?? 'general');
$isLeadSection = in_array($currentPage, $leadPages, true);
$isPipelineSection = in_array($currentPage, ['pipeline.php'], true);
$isPropertySection = in_array($currentPage, $propertyPages, true);
$isGroupPurchaseSection = in_array($currentPage, $groupPurchasePages, true);
$isSingleBuyerSection = in_array($currentPage, $singleBuyerPages, true);
$isSettingsSection = in_array($currentPage, $settingsPages, true);
$companyName = get_company_name($pdo ?? null);
$companyShortName = get_company_short_name($pdo ?? null);
$adminName = (string) ($_SESSION['name'] ?? 'Admin');
?>

<div class="mobile-backdrop" data-sidebar-close></div>

<aside class="app-sidebar" id="appSidebar">
    <div class="sidebar-header">
        <a class="brand" href="<?php echo e(app_url('pages/dashboard.php')); ?>">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-sidebar'); ?>
            <span>
                <strong title="<?php echo e($companyName); ?>"><?php echo e($companyShortName); ?></strong>
                <small>Real Estate ERP</small>
            </span>
        </a>
        <button class="sidebar-close" type="button" data-sidebar-toggle aria-label="Toggle sidebar">
            <i class="bi bi-list"></i>
        </button>
    </div>

    <nav class="sidebar-menu">
        <a class="sidebar-link <?php echo $currentPage === 'dashboard.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/dashboard.php')); ?>">
            <i class="bi bi-grid-1x2-fill"></i>
            <span>Dashboard</span>
        </a>
        <div class="sidebar-group">
            <button class="sidebar-link sidebar-dropdown-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#leadsMenu" aria-expanded="<?php echo $isLeadSection ? 'true' : 'false'; ?>" aria-controls="leadsMenu">
                <i class="bi bi-people"></i>
                <span>Leads</span>
                <i class="bi bi-chevron-down ms-auto"></i>
            </button>
            <div class="collapse sidebar-submenu <?php echo $isLeadSection ? 'show' : ''; ?>" id="leadsMenu">
                <a class="sidebar-sublink <?php echo in_array($currentPage, ['leads.php', 'lead_view.php', 'lead_edit.php'], true) ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/leads.php')); ?>">
                    <span>All Leads</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'lead_create.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/lead_create.php')); ?>">
                    <span>Add New Lead</span>
                </a>
            </div>
        </div>
        <a class="sidebar-link <?php echo $isPipelineSection ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/pipeline.php')); ?>">
            <i class="bi bi-kanban"></i>
            <span>Pipeline</span>
        </a>
        <div class="sidebar-group">
            <button class="sidebar-link sidebar-dropdown-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#propertiesMenu" aria-expanded="<?php echo $isPropertySection ? 'true' : 'false'; ?>" aria-controls="propertiesMenu">
                <i class="bi bi-buildings"></i>
                <span>Properties</span>
                <i class="bi bi-chevron-down ms-auto"></i>
            </button>
            <div class="collapse sidebar-submenu <?php echo $isPropertySection ? 'show' : ''; ?>" id="propertiesMenu">
                <a class="sidebar-sublink <?php echo in_array($currentPage, ['properties.php', 'property_view.php', 'property_edit.php'], true) ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/properties.php')); ?>">
                    <span>All Properties</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'property_create.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/property_create.php')); ?>">
                    <span>Add New Property</span>
                </a>
            </div>
        </div>
        <a class="sidebar-link <?php echo $isGroupPurchaseSection ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/group_purchases.php')); ?>">
            <i class="bi bi-people-fill"></i>
            <span>Group Purchases</span>
        </a>
        <a class="sidebar-link <?php echo $isSingleBuyerSection ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/single_buyer_requests.php')); ?>">
            <i class="bi bi-person-workspace"></i>
            <span>Single Buyer Requests</span>
        </a>
        <a class="sidebar-link <?php echo $currentPage === 'payment_settings.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('admin/payment_settings.php')); ?>">
            <i class="bi bi-bank"></i>
            <span>Payment Settings</span>
        </a>
        <div class="sidebar-group">
            <button class="sidebar-link sidebar-dropdown-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#settingsMenu" aria-expanded="<?php echo $isSettingsSection ? 'true' : 'false'; ?>" aria-controls="settingsMenu">
                <i class="bi bi-gear"></i>
                <span>Settings</span>
                <i class="bi bi-chevron-down ms-auto"></i>
            </button>
            <div class="collapse sidebar-submenu <?php echo $isSettingsSection ? 'show' : ''; ?>" id="settingsMenu">
                <a class="sidebar-sublink <?php echo $currentPage === 'settings.php' && $settingsTab === 'general' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/settings.php?tab=general')); ?>">
                    <span>General Settings</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'settings.php' && $settingsTab === 'branding' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/settings.php?tab=branding')); ?>">
                    <span>Branding</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'settings.php' && $settingsTab === 'company' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/settings.php?tab=company')); ?>">
                    <span>Company Info</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'settings.php' && $settingsTab === 'profile' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/settings.php?tab=profile')); ?>">
                    <span>Admin Profile</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'settings.php' && $settingsTab === 'security' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/settings.php?tab=security')); ?>">
                    <span>Security</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'settings.php' && $settingsTab === 'preferences' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/settings.php?tab=preferences')); ?>">
                    <span>Preferences</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'settings.php' && $settingsTab === 'notifications' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/settings.php?tab=notifications')); ?>">
                    <span>Email &amp; SMTP Settings</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'email_templates.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/email_templates.php')); ?>">
                    <span>Email Templates</span>
                </a>
                <a class="sidebar-sublink <?php echo $currentPage === 'notifications.php' ? 'active' : ''; ?>" href="<?php echo e(app_url('pages/notifications.php')); ?>">
                    <span>Notifications</span>
                </a>
            </div>
        </div>
        <a class="sidebar-link" href="<?php echo e(app_url('logout.php')); ?>" data-confirm-logout>
            <i class="bi bi-box-arrow-right"></i>
            <span>Logout</span>
        </a>
    </nav>
</aside>

<header class="admin-mobile-topbar" aria-label="Admin mobile navigation">
    <button class="menu-toggle admin-mobile-menu-toggle" type="button" data-sidebar-toggle aria-label="Open navigation">
        <i class="bi bi-list"></i>
    </button>
    <div class="admin-mobile-topbar-actions">
        <button class="admin-mobile-icon-button" type="button" aria-label="Notifications" data-notification-toggle>
            <i class="bi bi-bell"></i>
            <span data-notification-badge></span>
        </button>
        <a class="admin-mobile-profile-button" href="<?php echo e(app_url('pages/settings.php?tab=profile')); ?>" aria-label="<?php echo e($adminName); ?> profile">
            <i class="bi bi-person-circle"></i>
        </a>
    </div>
</header>
