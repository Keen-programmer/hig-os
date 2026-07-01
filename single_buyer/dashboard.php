<?php
$page_title = 'Property Workspace';
require_once __DIR__ . '/auth.php';

$buyer = require_single_buyer_user($pdo);
$buyerId = (int) $buyer['id'];
cleanupInvalidReservationsForBuyer($pdo, $buyerId);
$requests = single_buyer_get_requests($pdo, $buyerId);
$recentStageUpdates = single_buyer_get_recent_stage_updates($pdo, $buyerId, 3);
$totalRequests = count($requests);
$activeProjects = count(array_filter($requests, fn($request) => !single_buyer_payment_blocks_project($request) && !in_array($request['status'], ['submitted', 'payment_pending', 'payment_submitted', 'completed', 'cancelled', 'rejected'], true)));
$pendingFees = count(array_filter($requests, fn($request) => in_array(single_buyer_consultation_fee_action($request), ['required', 'submitted'], true) || (single_buyer_requires_consultation_fee($request) && ($request['consultation_fee_status'] ?? 'pending') === 'pending')));
$completedProjects = count(array_filter($requests, fn($request) => ($request['status'] ?? '') === 'completed'));
$recentProjects = array_slice($requests, 0, 3);
$portfolioRequests = array_values(array_filter($requests, fn($request) => ($request['request_type'] ?? '') === 'portfolio_investment'));
$latestPortfolioRequest = $portfolioRequests[0] ?? null;
$primaryWorkflowCard = null;
$recentProjectSummaries = [];

function single_buyer_dashboard_current_payment_is_confirmed(array $request): bool
{
    if ((string) ($request['request_type'] ?? '') === 'portfolio_investment') {
        return in_array((string) ($request['payment_status'] ?? ''), ['confirmed', 'payment_confirmed'], true)
            || in_array((string) ($request['status'] ?? ''), ['payment_confirmed', 'documentation', 'allocation', 'completed'], true)
            || (string) ($request['full_payment_status'] ?? '') === 'payment_confirmed';
    }

    if (single_buyer_request_uses_full_payment($request)) {
        return (string) ($request['full_payment_status'] ?? '') === 'payment_confirmed'
            || in_array((string) ($request['payment_status'] ?? ''), ['confirmed', 'payment_confirmed'], true)
            || in_array((string) ($request['status'] ?? ''), ['payment_confirmed', 'documentation', 'allocation', 'completed'], true);
    }

    return (string) ($request['consultation_fee_status'] ?? '') === 'paid';
}

function single_buyer_dashboard_card(
    int $priority,
    array $request,
    string $icon,
    string $kicker,
    string $title,
    array $message,
    ?string $button = null,
    ?string $url = null
): array {
    return [
        'priority' => $priority,
        'updated_at' => (string) ($request['updated_at'] ?? $request['created_at'] ?? ''),
        'icon' => $icon,
        'kicker' => $kicker,
        'title' => $title,
        'message' => $message,
        'button' => $button,
        'url' => $url,
    ];
}

function single_buyer_dashboard_workflow_card(PDO $pdo, array $request, int $buyerId): ?array
{
    if (single_buyer_request_is_inactive($request)) {
        return null;
    }

    $requestId = (int) $request['id'];
    $detailsUrl = app_url('single_buyer/project_tracker_details.php?id=' . $requestId);
    $requestDetailsUrl = app_url('single_buyer/request_details.php?id=' . $requestId);
    $isPortfolio = (string) ($request['request_type'] ?? '') === 'portfolio_investment';
    $usesFullPayment = single_buyer_request_uses_full_payment($request);
    $paymentConfirmed = single_buyer_dashboard_current_payment_is_confirmed($request);

    if (!$paymentConfirmed && $isPortfolio) {
        $portfolioProof = single_buyer_latest_full_payment_proof(single_buyer_get_documents($pdo, $requestId, $buyerId));
        $portfolioAction = single_buyer_portfolio_payment_action($request, $portfolioProof);

        if ($portfolioAction === 'rejected') {
            return single_buyer_dashboard_card(1, $request, 'bi-exclamation-circle', 'Action Required', 'Payment Needs Attention', ['Your payment proof could not be confirmed.', 'Please upload a new proof so HIG can continue with your land investment.'], 'Upload New Proof', app_url('single_buyer/portfolio_payment.php?id=' . $requestId));
        }

        if ($portfolioAction === 'submitted') {
            return single_buyer_dashboard_card(1, $request, 'bi-hourglass-split', 'Waiting for HIG Review', 'Payment Submitted', ['Your payment proof has been submitted.', 'HIG is reviewing your payment and will notify you once it is confirmed.'], 'View Tracker', $detailsUrl);
        }

        if ($portfolioAction === 'pending') {
            return single_buyer_dashboard_card(1, $request, 'bi-wallet2', 'Action Required', 'Payment Required', ['Complete your payment to continue with this land investment.'], 'Make Payment', app_url('single_buyer/portfolio_payment.php?id=' . $requestId));
        }
    }

    if (!$paymentConfirmed && !$isPortfolio && $usesFullPayment) {
        $fullStatus = (string) ($request['full_payment_status'] ?? 'pending');

        if ($fullStatus === 'quote_sent') {
            return single_buyer_dashboard_card(1, $request, 'bi-wallet2', 'Action Required', 'Payment Required', ['Your full payment amount is ready.', 'Please make payment and upload your proof so HIG can continue.'], 'Open Payment', app_url('single_buyer/full_payment.php?id=' . $requestId));
        }

        if ($fullStatus === 'rejected') {
            return single_buyer_dashboard_card(1, $request, 'bi-exclamation-circle', 'Action Required', 'Payment Needs Attention', ['Your full payment proof could not be confirmed.', 'Please upload a new proof so HIG can continue.'], 'Upload New Proof', app_url('single_buyer/full_payment.php?id=' . $requestId));
        }

        if ($fullStatus === 'payment_submitted') {
            return single_buyer_dashboard_card(1, $request, 'bi-hourglass-split', 'Waiting for HIG Review', 'Payment Submitted', ['Your payment proof has been submitted.', 'HIG is reviewing your payment and will notify you once it is confirmed.'], 'View Payment', app_url('single_buyer/full_payment.php?id=' . $requestId));
        }

        return single_buyer_dashboard_card(1, $request, 'bi-hourglass-split', 'Status Update', 'Payment Quote Pending', ['HIG is preparing your full payment cost.', 'You will be notified as soon as the amount is ready.'], 'View Request', $requestDetailsUrl);
    }

    $consultationAction = single_buyer_consultation_fee_action($request);
    if (!$paymentConfirmed && $consultationAction === 'required') {
        return single_buyer_dashboard_card(1, $request, 'bi-wallet2', 'Action Required', 'Payment Required', ['Please upload your consultation payment proof so HIG can review your request and begin the next step.'], 'Pay Consultation Fee', app_url('single_buyer/pay_consultation_fee.php?id=' . $requestId));
    }

    if (!$paymentConfirmed && $consultationAction === 'submitted') {
        return single_buyer_dashboard_card(1, $request, 'bi-hourglass-split', 'Waiting for HIG Review', 'Payment Submitted', ['Your consultation payment proof has been submitted.', 'HIG is reviewing the payment and will notify you once it is confirmed.'], 'View Request', $requestDetailsUrl);
    }

    $requiresAgreement = single_buyer_requires_agreement($request);
    $agreement = $requiresAgreement ? single_buyer_get_agreement($pdo, $requestId, $buyerId) : null;
    $agreementStatus = single_buyer_agreement_status_for_request($request, $agreement);

    if ($paymentConfirmed && $requiresAgreement && single_buyer_consultation_ready_for_agreement($request)) {
        $agreementCopy = single_buyer_agreement_gate_copy($agreementStatus);

        if ($agreementStatus === 'awaiting_buyer_signature' || $agreementStatus === 'rejected') {
            return single_buyer_dashboard_card(3, $request, 'bi-file-earmark-text', $agreementCopy['kicker'], $agreementCopy['title'], [$agreementCopy['message']], 'Review Agreement', $requestDetailsUrl);
        }

        if ($agreementStatus === 'signed_submitted') {
            return single_buyer_dashboard_card(4, $request, 'bi-hourglass-split', $agreementCopy['kicker'], $agreementCopy['title'], [$agreementCopy['message']], null, null);
        }

        if ($agreementStatus !== 'confirmed') {
            return single_buyer_dashboard_card(2, $request, 'bi-check2-circle', $agreementCopy['kicker'], $agreementCopy['title'], [$agreementCopy['message']], null, null);
        }
    }

    $stages = single_buyer_get_request_stages($pdo, $requestId);
    $stageActionsAllowed = !single_buyer_payment_blocks_project(array_merge($request, ['agreement_status' => $agreementStatus]));

    if ($stageActionsAllowed) {
        foreach ($stages as $stage) {
            if (($stage['status'] ?? '') === 'awaiting_buyer_review' && ($stage['buyer_review_status'] ?? 'waiting') === 'waiting') {
                return single_buyer_dashboard_card(5, $request, 'bi-patch-check', 'Action Required', 'Buyer Approval Required', ['A project stage is ready for your review.', 'Please review the update and approve it, or request clarification if something needs attention.'], 'Review Stage', $detailsUrl);
            }
        }

        foreach ($stages as $stage) {
            if (($stage['buyer_review_status'] ?? '') === 'clarification_requested') {
                return single_buyer_dashboard_card(5, $request, 'bi-chat-left-text', 'Waiting for HIG Review', 'Clarification Requested', ['Your clarification request has been sent to HIG.', 'HIG will respond with the details you need.'], 'View Tracker', $detailsUrl);
            }
        }

        foreach ($stages as $stage) {
            $stagePaymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_configured');
            if (
                single_buyer_stage_can_have_payment($stage)
                && single_buyer_stage_payment_required($stage)
                && ($stage['status'] ?? '') === 'pending_payment'
                && in_array($stagePaymentStatus, ['pending', 'rejected'], true)
                && (float) ($stage['stage_amount'] ?? 0) > 0
            ) {
                return single_buyer_dashboard_card(6, $request, 'bi-wallet2', 'Action Required', 'Next Stage Payment Required', ['The next stage of your project requires payment before HIG can continue.'], 'Open Tracker', $detailsUrl);
            }
        }

        if (($request['status'] ?? '') === 'completed' || ($stages !== [] && single_buyer_stage_progress($stages, (string) ($request['request_type'] ?? '')) >= 100)) {
            return single_buyer_dashboard_card(8, $request, 'bi-patch-check', 'Project Completed', 'Project Completed', ['Your project workflow is complete.'], 'View Project', $detailsUrl);
        }

        return single_buyer_dashboard_card(7, $request, 'bi-kanban', 'Status Update', 'Project In Progress', ['HIG will now begin the next phase of your project.'], 'View Tracker', $detailsUrl);
    }

    return null;
}

$workflowCards = [];
foreach ($requests as $request) {
    $workflowCard = single_buyer_dashboard_workflow_card($pdo, $request, $buyerId);
    if ($workflowCard !== null) {
        $workflowCards[] = $workflowCard;
    }
}

usort($workflowCards, static function (array $a, array $b): int {
    $priorityComparison = $a['priority'] <=> $b['priority'];
    if ($priorityComparison !== 0) {
        return $priorityComparison;
    }

    return strcmp((string) $b['updated_at'], (string) $a['updated_at']);
});

$primaryWorkflowCard = $workflowCards[0] ?? null;

foreach ($recentProjects as $request) {
    $stages = single_buyer_get_request_stages($pdo, (int) $request['id']);
    $activeStage = null;
    $consultationAction = single_buyer_consultation_fee_action($request);
    $requiresAgreement = single_buyer_requires_agreement($request);
    $agreementStatus = single_buyer_agreement_status_for_request($request);
    $agreementCopy = $requiresAgreement ? single_buyer_agreement_gate_copy($agreementStatus) : null;
    $agreementBlocksProject = $requiresAgreement
        && single_buyer_consultation_ready_for_agreement($request)
        && $agreementStatus !== 'confirmed';

    if (($consultationAction === 'none' || $consultationAction === 'paid') && !$agreementBlocksProject) {
        foreach ($stages as $stage) {
            if (in_array((string) ($stage['status'] ?? ''), ['active', 'awaiting_buyer_review', 'pending_payment'], true) || in_array((string) ($stage['stage_payment_status'] ?? ''), ['not_configured', 'pending', 'payment_submitted', 'rejected'], true)) {
                $activeStage = $stage;
                break;
            }
        }
    }

    $recentProjectSummaries[(int) $request['id']] = [
        'progress' => single_buyer_payment_blocks_project($request) ? 0 : single_buyer_stage_progress($stages, (string) $request['request_type']),
        'current_stage' => single_buyer_request_uses_full_payment($request) && (string) ($request['full_payment_status'] ?? 'pending') !== 'payment_confirmed'
            ? single_buyer_full_payment_status_label((string) ($request['full_payment_status'] ?? 'pending'))
            : ($agreementBlocksProject && $agreementCopy
                ? $agreementCopy['title']
            : match ($consultationAction) {
                'required' => 'Consultation Fee Required',
                'submitted' => 'Payment Submitted',
                default => $stages === [] ? 'Timeline pending' : (string) ($activeStage['stage_name'] ?? 'Awaiting next stage'),
            }),
        'current_stage_label' => single_buyer_request_uses_full_payment($request) && (string) ($request['full_payment_status'] ?? 'pending') !== 'payment_confirmed'
            ? single_buyer_full_payment_status_label((string) ($request['full_payment_status'] ?? 'pending'))
            : ($agreementBlocksProject
                ? single_buyer_agreement_status_label($agreementStatus)
            : match ($consultationAction) {
                'required' => 'Upload Payment Proof',
                'submitted' => 'HIG Review',
                'paid' => 'Consultation Paid',
                default => $activeStage ? single_buyer_stage_workflow_label($activeStage) : 'Awaiting next stage',
            }),
    ];
}

$portfolioCardText = 'Buy land and grow your real estate portfolio.';
$portfolioCardUrl = 'portfolio_investment.php';
$portfolioCardButton = 'Start Portfolio Investment';

if ($latestPortfolioRequest) {
    $portfolioCardText = 'Selected land: ' . (string) (($latestPortfolioRequest['selected_property_title'] ?? '') ?: 'Land selected')
        . '. Payment: ' . single_buyer_status_label((string) ($latestPortfolioRequest['status'] ?? 'submitted'))
        . '. Allocation: ' . (in_array((string) ($latestPortfolioRequest['status'] ?? ''), ['allocation', 'completed'], true) ? single_buyer_status_label((string) $latestPortfolioRequest['status']) : 'Pending');
    $portfolioCardUrl = 'project_tracker_details.php?id=' . (int) $latestPortfolioRequest['id'];
    $portfolioCardButton = 'View Investment';
}

$serviceCards = [
    ['icon' => 'bi-graph-up-arrow', 'title' => 'Portfolio Investment', 'text' => $portfolioCardText, 'url' => $portfolioCardUrl, 'button' => $portfolioCardButton],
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

<?php if ($primaryWorkflowCard !== null): ?>
    <section class="single-panel single-action-required-panel single-dashboard-action-panel">
        <div class="single-dashboard-payment-action">
            <span class="single-stage-action-icon"><i class="bi <?php echo e((string) $primaryWorkflowCard['icon']); ?>"></i></span>
            <div>
                <span class="single-kicker"><?php echo e((string) $primaryWorkflowCard['kicker']); ?></span>
                <h2><?php echo e((string) $primaryWorkflowCard['title']); ?></h2>
                <?php foreach ($primaryWorkflowCard['message'] as $message): ?>
                    <p class="single-muted mb-0"><?php echo e((string) $message); ?></p>
                <?php endforeach; ?>
            </div>
            <?php if (!empty($primaryWorkflowCard['button']) && !empty($primaryWorkflowCard['url'])): ?>
                <a class="btn btn-primary" href="<?php echo e((string) $primaryWorkflowCard['url']); ?>"><?php echo e((string) $primaryWorkflowCard['button']); ?></a>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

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
            <span class="single-kicker">Recent Projects</span>
            <h2>Your latest trackers</h2>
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
            <?php foreach ($recentProjects as $request): ?>
                <?php
                $location = single_buyer_request_location($request);
                $summary = $recentProjectSummaries[(int) $request['id']] ?? ['progress' => 0, 'current_stage' => 'Timeline pending'];
                $consultationAction = single_buyer_consultation_fee_action($request);
                $cardUsesFullPayment = (string) ($request['request_type'] ?? '') !== 'portfolio_investment' && single_buyer_request_uses_full_payment($request);
                $cardFullPaymentStatus = (string) ($request['full_payment_status'] ?? 'pending');
                ?>
                <article class="single-request-card">
                    <div class="single-request-icon"><i class="bi <?php echo e(single_buyer_request_icon((string) $request['request_type'])); ?>"></i></div>
                    <div class="single-request-body">
                        <div class="single-request-topline">
                            <div>
                                <h3><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></h3>
                                <p class="mb-0 single-muted"><i class="bi bi-geo-alt"></i> <?php echo e($location); ?></p>
                            </div>
                            <?php if ($cardUsesFullPayment): ?>
                                <span class="badge <?php echo e(single_buyer_full_payment_status_badge_class($cardFullPaymentStatus)); ?>"><?php echo e(single_buyer_full_payment_status_label($cardFullPaymentStatus)); ?></span>
                            <?php elseif ($consultationAction === 'required'): ?>
                                <span class="badge text-bg-warning">Consultation Fee Required</span>
                            <?php elseif ($consultationAction === 'submitted'): ?>
                                <span class="badge text-bg-info">Payment Under Review</span>
                            <?php elseif ($consultationAction === 'paid'): ?>
                                <span class="badge text-bg-success">Consultation Paid</span>
                            <?php else: ?>
                                <span class="badge <?php echo e(single_buyer_status_badge_class((string) $request['status'])); ?>"><?php echo e(single_buyer_status_label((string) $request['status'])); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="single-request-meta">
                            <span>Progress: <?php echo (int) $summary['progress']; ?>%</span>
                            <?php if ((string) ($request['request_type'] ?? '') === 'portfolio_investment'): ?><span>Land Price: <?php echo e(format_money_short($request['budget'] ?? null)); ?></span><?php endif; ?>
                            <span>Current Stage: <?php echo e((string) $summary['current_stage']); ?> - <?php echo e((string) $summary['current_stage_label']); ?></span>
                            <span>Updated: <?php echo e(date('M j, Y', strtotime($request['updated_at']))); ?></span>
                        </div>
                        <div class="single-request-progress">
                            <div><strong>Progress</strong><span><?php echo (int) $summary['progress']; ?>%</span></div>
                            <div class="single-progress-track"><div style="width: <?php echo (int) $summary['progress']; ?>%"></div></div>
                        </div>
                    </div>
                    <?php if ($cardUsesFullPayment && $cardFullPaymentStatus === 'quote_sent'): ?>
                        <a class="btn btn-primary btn-sm single-request-action" href="<?php echo e(app_url('single_buyer/full_payment.php?id=' . (int) $request['id'])); ?>">Complete Payment Now</a>
                    <?php elseif ($consultationAction === 'required'): ?>
                        <a class="btn btn-primary btn-sm single-request-action" href="<?php echo e(app_url('single_buyer/pay_consultation_fee.php?id=' . (int) $request['id'])); ?>">Pay Consultation Fee</a>
                    <?php else: ?>
                        <a class="btn btn-outline-primary btn-sm single-request-action" href="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . (int) $request['id'])); ?>">View</a>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="single-panel-actions">
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/project_tracker.php')); ?>">View All Projects</a>
        </div>
    <?php endif; ?>
</section>

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Recent Project Updates</span>
            <h2>Latest progress from HIG</h2>
        </div>
        <a class="btn btn-outline-primary btn-sm" href="<?php echo e(app_url('single_buyer/project_tracker.php')); ?>">Open Tracker</a>
    </div>

    <?php if ($recentStageUpdates === []): ?>
        <div class="single-empty-state">
            <i class="bi bi-chat-square-text"></i>
            <h2>No project updates yet</h2>
            <p class="single-muted">HIG updates will appear here once your project starts moving through its stages.</p>
        </div>
    <?php else: ?>
        <div class="single-update-grid">
            <?php foreach ($recentStageUpdates as $update): ?>
                <article class="single-update-card">
                    <span class="single-kicker"><?php echo e((string) $update['stage_name']); ?></span>
                    <h3><?php echo e((string) $update['request_title']); ?></h3>
                    <p><?php echo e((string) (($update['update_note'] ?? '') ?: $update['update_title'])); ?></p>
                    <div>
                        <small><?php echo e(date('M j, Y', strtotime((string) $update['created_at']))); ?></small>
                        <a class="btn btn-outline-primary btn-sm" href="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . (int) $update['request_id'])); ?>">View Tracker</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
