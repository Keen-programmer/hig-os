<?php
$page_title = 'Single Buyer Dashboard';
require_once __DIR__ . '/auth.php';

$buyer = require_single_buyer_user($pdo);
$buyerId = (int) $buyer['id'];
$requests = single_buyer_get_requests($pdo, $buyerId);
$totalRequests = count($requests);
$activeProjects = count(array_filter($requests, fn($request) => !in_array($request['status'], ['submitted', 'completed', 'cancelled', 'rejected'], true)));
$pendingFees = count(array_filter($requests, fn($request) => ($request['consultation_fee_status'] ?? 'pending') === 'pending'));
$completedProjects = count(array_filter($requests, fn($request) => ($request['status'] ?? '') === 'completed'));

$serviceCards = [
    ['icon' => 'bi-graph-up-arrow', 'title' => 'Portfolio Investment', 'text' => 'Buy land and grow your real estate portfolio.', 'url' => 'portfolio_investment.php', 'button' => 'Start Investment'],
    ['icon' => 'bi-house-heart', 'title' => 'Turnkey Development', 'text' => 'Let HIG help you acquire, design, build, finish, and hand over your property.', 'url' => 'turnkey_start.php', 'button' => 'Start Turnkey'],
    ['icon' => 'bi-brush', 'title' => 'Interior Finishing', 'text' => 'Request finishing, furnishing, or setup for your existing building.', 'url' => 'interior_finishing_request.php', 'button' => 'Request Finishing'],
    ['icon' => 'bi-kanban', 'title' => 'Project Tracker', 'text' => 'Follow every stage of your project with clear progress updates.', 'url' => 'project_tracker.php', 'button' => 'Open Tracker'],
];

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Private Buyer Workspace</span>
        <h1>Welcome to Your Property Portal</h1>
        <p>Track your requests, manage your projects, and follow every step of your property journey.</p>
    </div>
    <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/turnkey_start.php')); ?>"><i class="bi bi-plus-lg"></i> Start Request</a>
</header>

<section class="single-kpi-grid">
    <article class="single-kpi-card"><i class="bi bi-folder2-open"></i><span>Total Requests</span><strong><?php echo number_format($totalRequests); ?></strong><small>All submitted services</small></article>
    <article class="single-kpi-card"><i class="bi bi-lightning-charge"></i><span>Active Projects</span><strong><?php echo number_format($activeProjects); ?></strong><small>Currently moving forward</small></article>
    <article class="single-kpi-card"><i class="bi bi-wallet2"></i><span>Pending Consultation Fees</span><strong><?php echo number_format($pendingFees); ?></strong><small>Awaiting payment setup</small></article>
    <article class="single-kpi-card"><i class="bi bi-patch-check"></i><span>Completed Projects</span><strong><?php echo number_format($completedProjects); ?></strong><small>Finished handovers</small></article>
</section>

<section class="single-service-grid">
    <?php foreach ($serviceCards as $card): ?>
        <article class="single-service-card">
            <div class="single-service-icon"><i class="bi <?php echo e($card['icon']); ?>"></i></div>
            <h2><?php echo e($card['title']); ?></h2>
            <p><?php echo e($card['text']); ?></p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/' . $card['url'])); ?>"><?php echo e($card['button']); ?></a>
        </article>
    <?php endforeach; ?>
</section>

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Recent Requests</span>
            <h2>Your service requests</h2>
        </div>
        <a class="btn btn-outline-primary btn-sm" href="<?php echo e(app_url('single_buyer/project_tracker.php')); ?>">Open Tracker</a>
    </div>

    <?php if ($requests === []): ?>
        <div class="single-empty-state">
            <i class="bi bi-house-add"></i>
            <h2>No request yet</h2>
            <p class="single-muted">Start a request and HIG will guide you through the next steps.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/turnkey_start.php')); ?>">Start New Request</a>
        </div>
    <?php else: ?>
        <div class="single-request-list">
            <?php foreach (array_slice($requests, 0, 4) as $request): ?>
                <?php
                $stages = single_buyer_get_request_stages($pdo, (int) $request['id']);
                $stages = $stages !== [] ? $stages : single_buyer_default_stage_preview((string) $request['request_type']);
                $progress = single_buyer_stage_progress($stages, (string) $request['request_type']);
                $location = single_buyer_request_location($request);
                $nextStep = single_buyer_request_next_step($stages);
                ?>
                <article class="single-request-card">
                    <div class="single-request-icon"><i class="bi <?php echo e(single_buyer_request_icon((string) $request['request_type'])); ?>"></i></div>
                    <div class="single-request-body">
                        <div class="single-request-topline">
                            <div>
                                <h3><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></h3>
                                <p class="mb-0 single-muted"><i class="bi bi-geo-alt"></i> <?php echo e($location); ?></p>
                            </div>
                            <span class="badge <?php echo e(single_buyer_status_badge_class((string) $request['status'])); ?>"><?php echo e(single_buyer_status_label((string) $request['status'])); ?></span>
                        </div>
                        <div class="single-request-meta">
                            <span>Building Type: <?php echo e((string) ($request['property_type'] ?: 'To be discussed')); ?></span>
                            <span>Budget: <?php echo e(single_buyer_format_money($request['budget'] ?? null)); ?></span>
                            <span>Submitted: <?php echo e(date('M j, Y', strtotime($request['created_at']))); ?></span>
                        </div>
                        <div class="single-request-progress">
                            <div><strong>Progress</strong><span><?php echo (int) $progress; ?>%</span></div>
                            <div class="single-progress-track"><div style="width: <?php echo (int) $progress; ?>%"></div></div>
                        </div>
                        <p class="single-next-step mb-0"><strong>Next step:</strong> <?php echo e($nextStep); ?></p>
                    </div>
                    <a class="btn btn-outline-primary btn-sm single-request-action" href="<?php echo e(app_url('single_buyer/project_tracker.php')); ?>">View Details</a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
