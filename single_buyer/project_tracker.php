<?php
$page_title = 'Project Tracker';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);
$buyerId = (int) $buyer['id'];
cleanupInvalidReservationsForBuyer($pdo, $buyerId);

$requests = single_buyer_get_requests($pdo, $buyerId);
$projectRows = [];

foreach ($requests as $request) {
    $stages = single_buyer_get_request_stages($pdo, (int) $request['id']);
    $activeStage = null;
    $nextStage = null;
    $consultationAction = single_buyer_consultation_fee_action($request);
    $agreementStatus = single_buyer_agreement_status_for_request($request);
    $agreementGateActive = single_buyer_requires_agreement($request)
        && single_buyer_consultation_ready_for_agreement($request)
        && single_buyer_payment_confirmed_for_agreement($request)
        && $agreementStatus !== 'confirmed';

    if (($consultationAction === 'none' || $consultationAction === 'paid') && !$agreementGateActive) {
        foreach ($stages as $stage) {
            if (in_array((string) ($stage['status'] ?? ''), ['active', 'awaiting_buyer_review', 'pending_payment'], true) || in_array((string) ($stage['stage_payment_status'] ?? ''), ['not_configured', 'pending', 'payment_submitted', 'rejected'], true)) {
                $activeStage = $stage;
                break;
            }
        }
    }

    foreach ($stages as $stage) {
        if (($stage['status'] ?? '') === 'pending') {
            $nextStage = $stage;
            break;
        }
    }

    $progress = single_buyer_payment_blocks_project($request) ? 0 : single_buyer_stage_progress($stages, (string) $request['request_type']);
    $projectRows[] = [
        'request' => $request,
        'stages' => $stages,
        'payment_proof' => (string) ($request['request_type'] ?? '') === 'portfolio_investment' ? single_buyer_latest_full_payment_proof(single_buyer_get_documents($pdo, (int) $request['id'], $buyerId)) : null,
        'progress' => $progress,
        'active_stage' => $activeStage,
        'next_stage' => $nextStage,
        'location' => single_buyer_request_location($request),
        'type_label' => single_buyer_request_type_label((string) $request['request_type']),
        'consultation_action' => $consultationAction,
        'agreement_status' => $agreementStatus,
        'agreement_gate_active' => $agreementGateActive,
    ];
}

$totalProjects = count($projectRows);
$activeProjectStatuses = ['consultation_paid', 'approved', 'in_progress', 'payment_started', 'payment_confirmed', 'documentation', 'allocation'];
$pendingProjectStatuses = ['submitted', 'payment_pending', 'under_review', 'consultation_assigned', 'consultation_payment_submitted', 'payment_submitted'];
$activeProjects = count(array_filter($projectRows, fn($project) => !single_buyer_payment_blocks_project($project['request']) && in_array((string) $project['request']['status'], $activeProjectStatuses, true)));
$pendingProjects = count(array_filter($projectRows, fn($project) => in_array((string) $project['request']['status'], $pendingProjectStatuses, true)));
$completedProjects = count(array_filter($projectRows, fn($project) => (string) $project['request']['status'] === 'completed'));

$filter = (string) ($_GET['filter'] ?? 'all');
$search = trim((string) ($_GET['search'] ?? ''));
$sort = (string) ($_GET['sort'] ?? 'newest');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$allowedFilters = ['all', 'active', 'pending', 'completed'];
$allowedSorts = ['newest', 'oldest', 'highest_progress', 'lowest_progress', 'recently_updated'];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

if (!in_array($sort, $allowedSorts, true)) {
    $sort = 'newest';
}

$projectRows = array_values(array_filter($projectRows, function (array $project) use ($filter, $search): bool {
    $status = (string) $project['request']['status'];

    if ($filter === 'active' && (single_buyer_payment_blocks_project($project['request']) || !in_array($status, ['consultation_paid', 'approved', 'in_progress', 'payment_started', 'payment_confirmed', 'documentation', 'allocation'], true))) {
        return false;
    }

    if ($filter === 'pending' && !in_array($status, ['submitted', 'payment_pending', 'under_review', 'consultation_assigned', 'consultation_payment_submitted', 'payment_submitted'], true)) {
        return false;
    }

    if ($filter === 'completed' && $status !== 'completed') {
        return false;
    }

    if ($search === '') {
        return true;
    }

    $haystack = strtolower(implode(' ', [
        $project['type_label'],
        $project['location'],
        (string) ($project['request']['property_type'] ?? ''),
        (string) ($project['request']['title'] ?? ''),
    ]));

    return str_contains($haystack, strtolower($search));
}));

usort($projectRows, function (array $a, array $b) use ($sort): int {
    return match ($sort) {
        'oldest' => strtotime((string) $a['request']['created_at']) <=> strtotime((string) $b['request']['created_at']),
        'highest_progress' => $b['progress'] <=> $a['progress'],
        'lowest_progress' => $a['progress'] <=> $b['progress'],
        'recently_updated' => strtotime((string) $b['request']['updated_at']) <=> strtotime((string) $a['request']['updated_at']),
        default => strtotime((string) $b['request']['created_at']) <=> strtotime((string) $a['request']['created_at']),
    };
});

$filteredTotal = count($projectRows);
$totalPages = max(1, (int) ceil($filteredTotal / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$visibleProjects = array_slice($projectRows, $offset, $perPage);

$filterLinks = [
    'all' => 'All Projects',
    'active' => 'Active',
    'pending' => 'Pending',
    'completed' => 'Completed',
];
$queryState = [
    'filter' => $filter,
    'search' => $search,
    'sort' => $sort,
    'page' => $page,
];

function single_buyer_tracker_query(array $state, array $overrides = []): string
{
    $query = array_merge($state, $overrides);
    foreach ($query as $key => $value) {
        if ($value === '' || $value === null || ($key === 'page' && (int) $value <= 1)) {
            unset($query[$key]);
        }
    }

    return http_build_query($query);
}

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Project Tracker</span>
        <h1>Project Tracker</h1>
        <p>Track all your property requests in one place.</p>
    </div>
    <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/turnkey_start.php')); ?>"><i class="bi bi-plus-lg"></i> Start New Request</a>
</header>

<section class="single-kpi-grid">
    <article class="single-kpi-card"><i class="bi bi-folder2-open"></i><span>Total Projects</span><strong><?php echo number_format($totalProjects); ?></strong><small>All requests</small></article>
    <article class="single-kpi-card"><i class="bi bi-lightning-charge"></i><span>Active Projects</span><strong><?php echo number_format($activeProjects); ?></strong><small>Moving forward</small></article>
    <article class="single-kpi-card"><i class="bi bi-hourglass-split"></i><span>Pending Projects</span><strong><?php echo number_format($pendingProjects); ?></strong><small>Awaiting review or payment</small></article>
    <article class="single-kpi-card"><i class="bi bi-patch-check"></i><span>Completed Projects</span><strong><?php echo number_format($completedProjects); ?></strong><small>Finished projects</small></article>
</section>

<?php if ($requests === []): ?>
    <section class="single-panel">
        <div class="single-empty-state single-empty-premium">
            <i class="bi bi-kanban"></i>
            <h2>No projects yet</h2>
            <p class="single-muted">Start a request and HIG will guide you through every step.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/turnkey_start.php')); ?>">Start New Request</a>
        </div>
    </section>
<?php else: ?>
    <section class="single-panel">
        <form class="single-tracker-controls" method="get" action="<?php echo e(app_url('single_buyer/project_tracker.php')); ?>">
            <div class="single-filter-pills" aria-label="Project filters">
                <?php foreach ($filterLinks as $filterKey => $filterLabel): ?>
                    <?php $query = single_buyer_tracker_query($queryState, ['filter' => $filterKey, 'page' => 1]); ?>
                    <a class="<?php echo $filter === $filterKey ? 'active' : ''; ?>" href="<?php echo e(app_url('single_buyer/project_tracker.php' . ($query !== '' ? '?' . $query : ''))); ?>"><?php echo e($filterLabel); ?></a>
                <?php endforeach; ?>
            </div>
            <input type="hidden" name="filter" value="<?php echo e($filter); ?>">
            <div class="single-tracker-search">
                <i class="bi bi-search"></i>
                <input class="form-control" type="search" name="search" value="<?php echo e($search); ?>" placeholder="Search by type, location, or building type">
            </div>
            <select class="form-select" name="sort" aria-label="Sort projects">
                <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>Newest First</option>
                <option value="oldest" <?php echo $sort === 'oldest' ? 'selected' : ''; ?>>Oldest First</option>
                <option value="highest_progress" <?php echo $sort === 'highest_progress' ? 'selected' : ''; ?>>Highest Progress</option>
                <option value="lowest_progress" <?php echo $sort === 'lowest_progress' ? 'selected' : ''; ?>>Lowest Progress</option>
                <option value="recently_updated" <?php echo $sort === 'recently_updated' ? 'selected' : ''; ?>>Recently Updated</option>
            </select>
            <button class="btn btn-primary" type="submit">Apply</button>
        </form>
    </section>

    <section class="single-tracker-card-grid">
        <?php if ($visibleProjects === []): ?>
            <div class="single-panel">
                <div class="single-empty-state">
                    <i class="bi bi-search"></i>
                    <h2>No matching projects</h2>
                    <p class="single-muted">Try a different search, filter, or sorting option.</p>
                </div>
            </div>
        <?php endif; ?>

        <?php foreach ($visibleProjects as $project): ?>
            <?php
            $request = $project['request'];
            $requestInactive = single_buyer_request_is_inactive($request);
            $stages = $project['stages'];
            $paymentProof = $project['payment_proof'];
            $portfolioPaymentAction = (string) ($request['request_type'] ?? '') === 'portfolio_investment'
                ? single_buyer_portfolio_payment_action($request, $paymentProof)
                : '';
            $activeStage = $project['active_stage'];
            $consultationAction = (string) ($project['consultation_action'] ?? 'none');
            $agreementStatus = (string) ($project['agreement_status'] ?? 'pending_admin_upload');
            $agreementGateActive = (bool) ($project['agreement_gate_active'] ?? false);
            $agreementCopy = $agreementGateActive ? single_buyer_agreement_gate_copy($agreementStatus) : null;
            $showTurnkeyLandPaymentAction = !$requestInactive
                && !$agreementGateActive
                && (string) ($request['request_type'] ?? '') === 'turnkey_existing_land'
                && $activeStage
                && (string) ($activeStage['stage_name'] ?? '') === 'Land Payment'
                && (string) ($activeStage['status'] ?? '') === 'pending_payment'
                && in_array((string) ($activeStage['stage_payment_status'] ?? ''), ['pending', 'rejected'], true)
                && (float) ($activeStage['stage_amount'] ?? 0) > 0;
            $currentStage = match ($consultationAction) {
                'required' => 'Consultation Fee Required',
                'submitted' => 'Payment Submitted',
                default => $agreementGateActive && $agreementCopy ? (string) $agreementCopy['title'] : ($stages === [] ? 'Timeline pending' : (string) ($activeStage['stage_name'] ?? 'Awaiting next stage')),
            };
            $currentStageLabel = match ($consultationAction) {
                'required' => 'Upload Payment Proof',
                'submitted' => 'HIG Review',
                'paid' => $agreementGateActive ? single_buyer_agreement_status_label($agreementStatus) : 'Consultation Paid',
                default => $agreementGateActive ? single_buyer_agreement_status_label($agreementStatus) : ($activeStage ? single_buyer_stage_workflow_label($activeStage) : 'Awaiting next stage'),
            };
            ?>
            <article class="single-project-card">
                <div class="single-project-card-head">
                    <div>
                        <span class="single-kicker"><?php echo e($project['type_label']); ?></span>
                        <h2><?php echo e($project['type_label']); ?></h2>
                    </div>
                    <?php if ($consultationAction === 'required'): ?>
                        <span class="badge text-bg-warning">Consultation Fee Required</span>
                    <?php elseif ($consultationAction === 'submitted'): ?>
                        <span class="badge text-bg-info">Payment Under Review</span>
                    <?php elseif ($consultationAction === 'paid'): ?>
                        <span class="badge text-bg-success">Consultation Paid</span>
                    <?php else: ?>
                        <span class="badge <?php echo e(single_buyer_status_badge_class((string) $request['status'])); ?>"><?php echo e(single_buyer_status_label((string) $request['status'])); ?></span>
                    <?php endif; ?>
                </div>
                <div class="single-project-meta">
                    <span><i class="bi bi-geo-alt"></i><?php echo e($project['location']); ?></span>
                    <span><i class="bi bi-house-heart"></i><?php echo e((string) ($request['selected_property_title'] ?: ($request['property_type'] ?: 'To be discussed'))); ?></span>
                    <span><i class="bi bi-wallet2"></i><?php echo e((string) $request['request_type'] === 'portfolio_investment' ? single_buyer_status_label((string) $request['status']) : single_buyer_consultation_fee_status_label((string) ($request['consultation_fee_status'] ?? 'pending'))); ?></span>
                    <span><i class="bi bi-flag"></i><?php echo e($currentStage . ' - ' . $currentStageLabel); ?></span>
                </div>
                <div class="single-project-progress">
                    <div><strong>Progress</strong><span><?php echo (int) $project['progress']; ?>%</span></div>
                    <div class="single-progress-track"><div style="width: <?php echo (int) $project['progress']; ?>%"></div></div>
                </div>
                <?php if ($stages === []): ?>
                    <p class="single-muted mb-0">Your project timeline will appear once HIG reviews your request.</p>
                <?php endif; ?>
                <?php if (!$requestInactive && (string) ($request['request_type'] ?? '') === 'portfolio_investment' && in_array($portfolioPaymentAction, ['pending', 'submitted', 'rejected'], true)): ?>
                    <div class="single-inline-action-card">
                        <?php if ($portfolioPaymentAction === 'submitted'): ?>
                            <span class="badge text-bg-info">Payment Submitted</span>
                            <strong>Payment Submitted</strong>
                            <p>HIG is reviewing your payment proof. You will be notified once it is confirmed.</p>
                        <?php elseif ($portfolioPaymentAction === 'rejected'): ?>
                            <span class="badge text-bg-danger">Payment Needs Attention</span>
                            <strong>Payment Needs Attention</strong>
                            <p>Your payment proof could not be confirmed. Please review the note and upload a new proof.</p>
                            <a class="btn btn-primary btn-sm" href="<?php echo e(app_url('single_buyer/portfolio_payment.php?id=' . (int) $request['id'])); ?>">Upload New Proof</a>
                        <?php else: ?>
                            <span class="badge text-bg-warning">Payment Required</span>
                            <strong>Payment Required</strong>
                            <p>Complete your payment to continue with this land investment.</p>
                            <a class="btn btn-primary btn-sm" href="<?php echo e(app_url('single_buyer/portfolio_payment.php?id=' . (int) $request['id'])); ?>">Make Payment</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($showTurnkeyLandPaymentAction): ?>
                    <div class="single-inline-action-card">
                        <span class="badge <?php echo ($activeStage['stage_payment_status'] ?? '') === 'rejected' ? 'text-bg-danger' : 'text-bg-warning'; ?>"><?php echo ($activeStage['stage_payment_status'] ?? '') === 'rejected' ? 'Payment Needs Attention' : 'Payment Required'; ?></span>
                        <strong><?php echo ($activeStage['stage_payment_status'] ?? '') === 'rejected' ? 'Upload New Payment Proof' : 'Payment Required'; ?></strong>
                        <p>Complete your land payment to continue this turnkey project.</p>
                        <a class="btn btn-primary btn-sm" href="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . (int) $request['id'])); ?>">Make Land Payment</a>
                    </div>
                <?php endif; ?>
                <?php if (!$requestInactive && $agreementGateActive && $agreementCopy): ?>
                    <div class="single-inline-action-card">
                        <span class="badge <?php echo e(single_buyer_agreement_status_badge_class($agreementStatus)); ?>"><?php echo e(single_buyer_agreement_status_label($agreementStatus)); ?></span>
                        <strong><?php echo e((string) $agreementCopy['title']); ?></strong>
                        <p><?php echo e((string) $agreementCopy['message']); ?></p>
                        <?php if (in_array($agreementStatus, ['awaiting_buyer_signature', 'rejected'], true)): ?>
                            <a class="btn btn-primary btn-sm" href="<?php echo e(app_url('single_buyer/request_details.php?id=' . (int) $request['id'])); ?>">Review Agreement</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($consultationAction === 'required' || $consultationAction === 'submitted'): ?>
                    <div class="single-inline-action-card">
                        <?php if ($consultationAction === 'submitted'): ?>
                            <span class="badge text-bg-info">Payment Submitted</span>
                            <strong>Payment Submitted</strong>
                            <p>HIG is reviewing your consultation payment.</p>
                        <?php else: ?>
                            <span class="badge text-bg-warning">Consultation Fee Required</span>
                            <strong>Consultation Fee Required</strong>
                            <p>Upload your payment proof before this project can move forward.</p>
                            <a class="btn btn-primary btn-sm" href="<?php echo e(app_url('single_buyer/pay_consultation_fee.php?id=' . (int) $request['id'])); ?>">Pay Consultation Fee</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="single-project-card-foot">
                    <small>Last updated <?php echo e(date('M j, Y', strtotime((string) $request['updated_at']))); ?></small>
                    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . (int) $request['id'])); ?>">View Tracker</a>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <?php if ($totalPages > 1): ?>
        <nav class="single-pagination" aria-label="Project pagination">
            <?php $prevQuery = single_buyer_tracker_query($queryState, ['page' => max(1, $page - 1)]); ?>
            <a class="<?php echo $page <= 1 ? 'disabled' : ''; ?>" href="<?php echo e($page <= 1 ? '#' : app_url('single_buyer/project_tracker.php?' . $prevQuery)); ?>">Previous</a>
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <?php $pageQuery = single_buyer_tracker_query($queryState, ['page' => $i]); ?>
                <a class="<?php echo $i === $page ? 'active' : ''; ?>" href="<?php echo e(app_url('single_buyer/project_tracker.php' . ($pageQuery !== '' ? '?' . $pageQuery : ''))); ?>"><?php echo $i; ?></a>
            <?php endfor; ?>
            <?php $nextQuery = single_buyer_tracker_query($queryState, ['page' => min($totalPages, $page + 1)]); ?>
            <a class="<?php echo $page >= $totalPages ? 'disabled' : ''; ?>" href="<?php echo e($page >= $totalPages ? '#' : app_url('single_buyer/project_tracker.php?' . $nextQuery)); ?>">Next</a>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
