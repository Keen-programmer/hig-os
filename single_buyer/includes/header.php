<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/settings_helpers.php';

$page_title = $page_title ?? 'Single Buyer Portal';
$singleBuyerLayout = $single_buyer_layout ?? 'app';
$bodyClass = $singleBuyerLayout === 'auth' ? 'single-buyer-auth-body' : 'single-buyer-body';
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?php echo e(asset_url('css/style.css')); ?>" rel="stylesheet">
    <link href="<?php echo e(app_url('single_buyer/assets/single-buyer.css')); ?>" rel="stylesheet">
</head>
<body class="<?php echo e($bodyClass); ?>">
<?php if ($singleBuyerLayout === 'app'): ?>
    <div class="single-app-shell">
        <?php require __DIR__ . '/sidebar.php'; ?>
        <div class="single-sidebar-overlay single-sidebar-backdrop" data-single-sidebar-close></div>
        <button class="single-sidebar-mobile-handle" type="button" data-single-sidebar-toggle aria-label="Open navigation">
            <i class="bi bi-list"></i>
        </button>
        <main class="single-main">
            <div class="single-main-inner">
<?php endif; ?>
