<?php
$page_title = 'Start Turnkey Project';
require_once __DIR__ . '/auth.php';
require_single_buyer_user($pdo);

$options = [
    [
        'icon' => 'bi-geo-alt',
        'title' => 'Find Land and Build',
        'text' => 'I have a preferred location, but I need HIG to help me find land and build.',
        'url' => 'turnkey_custom_location.php',
    ],
    [
        'icon' => 'bi-map',
        'title' => 'Build on My Land',
        'text' => 'I already have land and want HIG to design, build, finish, and hand over.',
        'url' => 'turnkey_own_land.php',
    ],
    [
        'icon' => 'bi-buildings',
        'title' => 'Use HIG Available Land',
        'text' => 'I want to choose from HIG’s available lands and start a turnkey project.',
        'url' => 'turnkey_available_lands.php',
    ],
    [
        'icon' => 'bi-brush',
        'title' => 'Finish My Building',
        'text' => 'I already have a building and need finishing, furnishing, or setup.',
        'url' => 'interior_finishing_request.php',
    ],
];

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Step 1 of 4</span>
        <h1>Start Your Turnkey Journey</h1>
        <p>Choose the option that best describes your need. We will guide you from there.</p>
    </div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>"><i class="bi bi-arrow-left"></i> Overview</a>
</header>

<div class="single-progress-steps" aria-label="Turnkey onboarding progress">
    <span class="is-active"></span><span></span><span></span><span></span>
</div>

<section class="single-choice-grid">
    <?php foreach ($options as $option): ?>
        <a class="single-choice-card" href="<?php echo e(app_url('single_buyer/' . $option['url'])); ?>">
            <span class="single-choice-icon"><i class="bi <?php echo e($option['icon']); ?>"></i></span>
            <div>
                <h2><?php echo e($option['title']); ?></h2>
                <p><?php echo e($option['text']); ?></p>
                <em>Continue <i class="bi bi-arrow-right"></i></em>
            </div>
        </a>
    <?php endforeach; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
