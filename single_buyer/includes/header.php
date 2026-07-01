<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/settings_helpers.php';

$page_title = $page_title ?? 'Single Buyer Portal';
$singleBuyerLayout = $single_buyer_layout ?? 'app';
$bodyClass = $singleBuyerLayout === 'auth' ? 'single-buyer-auth-body' : 'single-buyer-body';
$companyName = get_company_name($pdo ?? null);
$companyShortName = get_company_short_name($pdo ?? null);
$singleBuyerName = (string) ($_SESSION['single_buyer_name'] ?? 'Buyer');
$singleBuyerEmail = (string) ($_SESSION['single_buyer_email'] ?? '');
$singleBuyerInitials = strtoupper(substr(trim($singleBuyerName) !== '' ? trim($singleBuyerName) : 'B', 0, 1));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($page_title); ?> | <?php echo e($companyName); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?php echo e(asset_url('css/style.css')); ?>" rel="stylesheet">
    <link href="<?php echo e(app_url('single_buyer/assets/single-buyer.css')); ?>" rel="stylesheet">
    <script>window.HIG_BASE_URL = <?php echo json_encode(BASE_URL); ?>;</script>
</head>
<body class="<?php echo e($bodyClass); ?>">
<?php if ($singleBuyerLayout === 'app'): ?>
    <div class="single-app-shell">
        <?php require __DIR__ . '/sidebar.php'; ?>
        <div class="single-sidebar-overlay single-sidebar-backdrop" data-sidebar-overlay data-sidebar-close></div>
        <main class="single-main">
            <header class="single-mobile-topbar single-mobile-header mobile-topbar">
                <button class="single-mobile-menu-btn single-icon-button single-sidebar-toggle sidebar-toggle" type="button" data-sidebar-toggle aria-label="Open menu">
                    <i class="bi bi-list"></i>
                </button>
                <a class="single-mobile-logo-wrap" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>" aria-label="<?php echo e($companyName); ?>">
                    <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-sidebar single-mobile-logo'); ?>
                </a>
                <div class="single-mobile-topbar-actions mobile-topbar-actions">
                    <button class="single-mobile-notification-btn single-icon-button" type="button" aria-label="Notifications" data-notification-toggle>
                        <i class="bi bi-bell"></i>
                        <span data-notification-badge></span>
                    </button>
                    <button class="single-mobile-profile-btn single-icon-button" type="button" aria-label="<?php echo e($singleBuyerName); ?> menu" data-single-profile-toggle aria-expanded="false">
                        <span><?php echo e($singleBuyerInitials); ?></span>
                    </button>
                </div>
            </header>
            <header class="single-desktop-topbar" aria-label="Single buyer page toolbar">
                <div class="single-topbar-copy">
                    <h1><?php echo e($page_title); ?></h1>
                </div>
                <div class="single-topbar-actions">
                    <button class="single-topbar-icon-button" type="button" aria-label="Notifications" data-notification-toggle>
                        <i class="bi bi-bell"></i>
                        <span data-notification-badge></span>
                    </button>
                    <button class="single-topbar-user-chip" type="button" aria-label="<?php echo e($singleBuyerName); ?> menu" data-single-profile-toggle aria-expanded="false">
                        <span><?php echo e($singleBuyerInitials); ?></span>
                        <strong><?php echo e($singleBuyerName); ?></strong>
                        <i class="bi bi-chevron-down"></i>
                    </button>
                </div>
            </header>
            <div class="single-profile-dropdown" data-single-profile-dropdown role="menu" aria-label="Profile menu">
                <div class="single-profile-dropdown-head">
                    <span><?php echo e($singleBuyerInitials); ?></span>
                    <div>
                        <strong><?php echo e($singleBuyerName); ?></strong>
                        <?php if ($singleBuyerEmail !== ''): ?><small><?php echo e($singleBuyerEmail); ?></small><?php endif; ?>
                    </div>
                </div>
                <a href="<?php echo e(app_url('single_buyer/profile.php')); ?>" role="menuitem"><i class="bi bi-person-circle"></i> My Profile</a>
                <a href="<?php echo e(app_url('single_buyer/project_tracker.php')); ?>" role="menuitem"><i class="bi bi-kanban"></i> Project Tracker</a>
                <a href="<?php echo e(app_url('single_buyer/logout.php')); ?>" role="menuitem" data-confirm-logout><i class="bi bi-box-arrow-right"></i> Logout</a>
            </div>
            <div class="single-main-inner">
<?php endif; ?>
