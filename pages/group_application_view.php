<?php
$page_title = 'My Group Application';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_group_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);

$groupPurchaseId = (int) ($_GET['id'] ?? 0);
$buyerId = (int) $_SESSION['group_user_id'];
$groupPurchase = $groupPurchaseId > 0 ? get_buyer_group_purchase($pdo, $groupPurchaseId, $buyerId) : null;

if (!$groupPurchase) {
    http_response_code(404);
    exit('Application not found.');
}

sync_property_status_from_group_purchase($pdo, (int) $groupPurchase['property_id']);
$groupPurchase = get_buyer_group_purchase($pdo, $groupPurchaseId, $buyerId);

if (!$groupPurchase) {
    http_response_code(404);
    exit('Application not found.');
}

$leaderStatement = $pdo->prepare(
    'SELECT group_leaders.*
     FROM group_leaders
     INNER JOIN group_purchases ON group_purchases.id = group_leaders.group_purchase_id
     WHERE group_leaders.group_purchase_id = :group_purchase_id
       AND group_purchases.group_user_id = :group_user_id
     LIMIT 1'
);
$leaderStatement->execute([
    'group_purchase_id' => $groupPurchaseId,
    'group_user_id' => $buyerId,
]);
$leader = $leaderStatement->fetch() ?: null;

$contributorsStatement = $pdo->prepare(
    'SELECT group_contributors.*
     FROM group_contributors
     INNER JOIN group_purchases ON group_purchases.id = group_contributors.group_purchase_id
     WHERE group_contributors.group_purchase_id = :group_purchase_id
       AND group_purchases.group_user_id = :group_user_id
     ORDER BY group_contributors.id ASC'
);
$contributorsStatement->execute([
    'group_purchase_id' => $groupPurchaseId,
    'group_user_id' => $buyerId,
]);
$contributors = $contributorsStatement->fetchAll();

$documentsStatement = $pdo->prepare(
    'SELECT group_documents.*
     FROM group_documents
     INNER JOIN group_purchases ON group_purchases.id = group_documents.group_purchase_id
     WHERE group_documents.group_purchase_id = :group_purchase_id
       AND group_purchases.group_user_id = :group_user_id
     ORDER BY group_documents.created_at DESC'
);
$documentsStatement->execute([
    'group_purchase_id' => $groupPurchaseId,
    'group_user_id' => $buyerId,
]);
$documents = $documentsStatement->fetchAll();

$logsStatement = $pdo->prepare(
    'SELECT group_purchase_logs.*
     FROM group_purchase_logs
     INNER JOIN group_purchases ON group_purchases.id = group_purchase_logs.group_purchase_id
     WHERE group_purchase_logs.group_purchase_id = :group_purchase_id
       AND group_purchases.group_user_id = :group_user_id
     ORDER BY group_purchase_logs.created_at DESC'
);
$logsStatement->execute([
    'group_purchase_id' => $groupPurchaseId,
    'group_user_id' => $buyerId,
]);
$logs = $logsStatement->fetchAll();

$paymentsStatement = $pdo->prepare(
    'SELECT group_payments.*, group_contributors.full_name AS contributor_name
     FROM group_payments
     INNER JOIN group_contributors ON group_contributors.id = group_payments.contributor_id
     INNER JOIN group_purchases ON group_purchases.id = group_payments.group_purchase_id
     WHERE group_payments.group_purchase_id = :group_purchase_id
       AND group_purchases.group_user_id = :group_user_id
     ORDER BY group_payments.payment_date DESC, group_payments.created_at DESC'
);
$paymentsStatement->execute([
    'group_purchase_id' => $groupPurchaseId,
    'group_user_id' => $buyerId,
]);
$payments = $paymentsStatement->fetchAll();

$targetAmount = (float) $groupPurchase['total_property_cost'];
$amountRaised = (float) $groupPurchase['total_paid_amount'];
$remainingAmount = max(0, $targetAmount - $amountRaised);
$progressPercent = group_progress_percent($amountRaised, $targetAmount);
$isFundingComplete = group_is_funding_complete($groupPurchase);

require_once __DIR__ . '/../includes/group_header.php';
?>

<header class="group-page-heading">
    <div>
        <span class="page-kicker">My Application</span>
        <h1><?php echo e($groupPurchase['group_name']); ?></h1>
        <p><?php echo e($groupPurchase['group_code']); ?> - <?php echo e($groupPurchase['property_title']); ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/group_dashboard.php')); ?>"><i class="bi bi-arrow-left"></i> Dashboard</a>
</header>

<section class="group-dashboard-shell">
            <div class="group-funding-hero">
                <div>
                    <span class="page-kicker">Buyer Funding Dashboard</span>
                    <h2><?php echo e(format_group_money($amountRaised)); ?> raised</h2>
                    <p>Raised <?php echo e(format_group_money($amountRaised)); ?> of <?php echo e(format_group_money($targetAmount)); ?>. <?php echo e(number_format($progressPercent, 2)); ?>% complete.</p>
                </div>
                <span class="badge <?php echo e(group_status_badge_class($groupPurchase['status'])); ?>"><?php echo e($groupPurchase['status']); ?></span>
                <div class="group-progress-track"><div style="width: <?php echo e((string) $progressPercent); ?>%"></div></div>
            </div>

            <div class="group-kpi-grid">
                <article class="group-kpi-card"><span>Target Property Price</span><strong><?php echo e(format_group_money($targetAmount)); ?></strong></article>
                <article class="group-kpi-card"><span>Amount Raised</span><strong><?php echo e(format_group_money($amountRaised)); ?></strong></article>
                <article class="group-kpi-card"><span>Remaining Balance</span><strong><?php echo e(format_group_money($remainingAmount)); ?></strong></article>
                <article class="group-kpi-card"><span>Funding Percentage</span><strong><?php echo e(number_format($progressPercent, 2)); ?>%</strong></article>
            </div>
        </section>

        <?php if ($isFundingComplete): ?>
            <section class="group-complete-banner">
                <div>
                    <span class="badge text-bg-success">Funding Complete</span>
                    <h2>Congratulations, your group has reached 100% funding.</h2>
                    <p>HIG has received the full funding target. The admin team will now review payments and begin the documentation path toward completion.</p>
                </div>
                <ol>
                    <li>HIG admin will review payment completion.</li>
                    <li>Documentation processing will begin.</li>
                    <li>Ownership documents will be prepared.</li>
                    <li>Group leader will be contacted for final confirmation.</li>
                    <li>Property allocation/completion will be updated.</li>
                </ol>
            </section>
        <?php endif; ?>

        <section class="lead-detail-grid">
            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div><span class="page-kicker">Property</span><h2>Selected Property</h2></div>
                    <span class="badge <?php echo e(property_status_badge_class($groupPurchase['property_status'])); ?>"><?php echo e($groupPurchase['property_status']); ?></span>
                </div>
                <dl class="detail-list">
                    <div><dt>Property</dt><dd><?php echo e($groupPurchase['property_title']); ?></dd></div>
                    <div><dt>Property Code</dt><dd><?php echo e($groupPurchase['property_code']); ?></dd></div>
                    <div><dt>Location</dt><dd><?php echo e($groupPurchase['location']); ?></dd></div>
                    <div><dt>Total Cost</dt><dd><?php echo e(format_group_money($targetAmount)); ?></dd></div>
                </dl>
            </div>

            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div><span class="page-kicker">Admin Review</span><h2>Status</h2></div>
                    <span class="badge <?php echo e(group_status_badge_class($groupPurchase['status'])); ?>"><?php echo e($groupPurchase['status']); ?></span>
                </div>
                <dl class="detail-list">
                    <div><dt>Group Category</dt><dd><?php echo e($groupPurchase['group_category']); ?></dd></div>
                    <div><dt>Payment Plan</dt><dd><?php echo e($groupPurchase['preferred_payment_plan'] ?? '-'); ?></dd></div>
                    <div><dt>Leader KYC</dt><dd><?php echo e($leader['kyc_status'] ?? 'Pending Verification'); ?></dd></div>
                    <div><dt>Members</dt><dd><?php echo number_format(count($contributors)); ?></dd></div>
                </dl>
                <div class="property-copy-block">
                    <h3>Reason for Group Purchase</h3>
                    <p><?php echo nl2br(e($groupPurchase['group_purchase_reason'])); ?></p>
                </div>
                <?php if (!empty($groupPurchase['admin_review_note'])): ?>
                    <div class="property-copy-block">
                        <h3>Admin Note</h3>
                        <p><?php echo nl2br(e($groupPurchase['admin_review_note'])); ?></p>
                    </div>
                <?php endif; ?>
                <?php if (($groupPurchase['status'] ?? '') === 'Suspended' && !empty($groupPurchase['suspended_reason'])): ?>
                    <div class="alert alert-warning mt-3">
                        <strong>Funding suspended:</strong> <?php echo nl2br(e($groupPurchase['suspended_reason'])); ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div><span class="page-kicker">Contributions</span><h2>Contributor Progress</h2></div>
            </div>
            <div class="contributor-card-grid">
                <?php foreach ($contributors as $contributor): ?>
                    <?php $contributorProgress = group_progress_percent((float) $contributor['paid_amount'], (float) $contributor['expected_amount']); ?>
                    <article class="contributor-progress-card">
                        <div>
                            <strong><?php echo e($contributor['full_name']); ?></strong>
                            <span><?php echo e($contributor['ownership_percentage']); ?>% ownership</span>
                        </div>
                        <small>Expected: <?php echo e(format_group_money($contributor['expected_amount'])); ?></small>
                        <small>Paid: <?php echo e(format_group_money($contributor['paid_amount'])); ?></small>
                        <div class="group-progress-track small"><div style="width: <?php echo e((string) $contributorProgress); ?>%"></div></div>
                        <small><?php echo e(number_format($contributorProgress, 2)); ?>%</small>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="table-responsive mt-4">
                <table class="table table-hover align-middle crm-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>Nationality</th>
                            <th>Ownership</th>
                            <th>Expected</th>
                            <th>Paid</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($contributors as $contributor): ?>
                            <tr>
                                <td><strong><?php echo e($contributor['full_name']); ?></strong><small class="d-block text-muted"><?php echo e($contributor['relationship_to_leader'] ?? '-'); ?></small></td>
                                <td><?php echo e($contributor['phone']); ?></td>
                                <td><?php echo e($contributor['nationality']); ?></td>
                                <td><?php echo e($contributor['ownership_percentage']); ?>%</td>
                                <td><?php echo e(format_group_money($contributor['expected_amount'])); ?></td>
                                <td><?php echo e(format_group_money($contributor['paid_amount'])); ?></td>
                                <td><span class="badge text-bg-primary"><?php echo e($contributor['kyc_status']); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div><span class="page-kicker">Documents</span><h2>Completion Documents</h2></div>
            </div>
            <div class="document-link-grid">
                <?php if ($documents === []): ?>
                    <p class="text-muted mb-0">No completion documents have been uploaded yet.</p>
                <?php endif; ?>
                <?php foreach ($documents as $document): ?>
                    <a class="document-link" href="<?php echo e(app_url($document['document_path'])); ?>" target="_blank" rel="noopener">
                        <i class="bi bi-file-earmark-arrow-down"></i>
                        <?php echo e($document['document_title']); ?>
                        <small><?php echo e($document['document_type']); ?></small>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="lead-detail-grid">
            <div class="dashboard-panel module-panel">
                <div class="section-heading"><div><span class="page-kicker">Payments</span><h2>Payment Records</h2></div></div>
                <div class="responsive-table-wrap" aria-label="Payment records table">
                    <table class="table table-hover align-middle crm-table">
                        <thead><tr><th>Contributor</th><th>Amount</th><th>Method</th><th>Date</th><th>Reference</th></tr></thead>
                        <tbody>
                            <?php if ($payments === []): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">No payments recorded yet.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td><?php echo e($payment['contributor_name']); ?></td>
                                    <td><?php echo e(format_group_money($payment['amount'])); ?></td>
                                    <td><?php echo e($payment['payment_method']); ?></td>
                                    <td><?php echo e(date('M j, Y', strtotime($payment['payment_date']))); ?></td>
                                    <td><?php echo e($payment['payment_reference'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="dashboard-panel module-panel">
                <div class="section-heading"><div><span class="page-kicker">Timeline</span><h2>Activity</h2></div></div>
                <div class="timeline">
                    <?php foreach ($logs as $log): ?>
                        <article class="timeline-item">
                            <span class="timeline-dot"></span>
                            <div>
                                <strong><?php echo e($log['description']); ?></strong>
                                <small><?php echo e(date('M j, Y g:i A', strtotime($log['created_at']))); ?></small>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

<?php require_once __DIR__ . '/../includes/group_footer.php'; ?>
