<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/settings_helpers.php';

$page_title = $page_title ?? APP_NAME;
$groupLayout = $group_layout ?? 'app';
$bodyClass = $groupLayout === 'public' ? 'group-public-body' : 'group-app-body';
$companyName = get_company_name($pdo ?? null);
$companyShortName = get_company_short_name($pdo ?? null);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($page_title); ?> | <?php echo e($companyName); ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?php echo e(asset_url('css/style.css')); ?>" rel="stylesheet">
    <link href="<?php echo e(asset_url('css/group.css')); ?>" rel="stylesheet">
    <script>window.HIG_BASE_URL = <?php echo json_encode(BASE_URL); ?>;</script>
</head>
<body class="<?php echo e($bodyClass); ?>">
<?php if ($groupLayout === 'app'): ?>
    <div class="group-app-shell">
        <?php require __DIR__ . '/group_sidebar.php'; ?>
        <div class="group-sidebar-backdrop" data-group-sidebar-close></div>
        <main class="group-main">
            <header class="group-mobile-header">
                <button class="group-icon-button" type="button" data-group-sidebar-toggle aria-label="Open navigation">
                    <i class="bi bi-list"></i>
                </button>
                <a class="group-mobile-brand" href="<?php echo e(app_url('pages/group_dashboard.php')); ?>">
                    <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-sidebar'); ?>
                    <span title="<?php echo e($companyName); ?>"><?php echo e($companyShortName); ?> Group</span>
                </a>
                <div class="group-mobile-actions">
                    <button class="group-icon-button group-notification-button" type="button" aria-label="Notifications" data-notification-toggle>
                        <i class="bi bi-bell"></i>
                        <span data-notification-badge></span>
                    </button>
                    <a class="group-mobile-avatar" href="<?php echo e(app_url('pages/group_profile.php')); ?>" aria-label="Profile">
                        <?php echo e(strtoupper(substr((string) ($_SESSION['group_user_name'] ?? 'B'), 0, 1))); ?>
                    </a>
                </div>
            </header>
            <div class="group-main-inner">
<?php endif; ?>
