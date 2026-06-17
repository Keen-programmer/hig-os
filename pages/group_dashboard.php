<?php
$page_title = 'Buyer Dashboard';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_group_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);
sync_all_group_purchase_property_statuses($pdo);

$buyerId = (int) $_SESSION['group_user_id'];
$groupUser = get_group_user($pdo, $buyerId);

if (!$groupUser) {
    unset($_SESSION['group_user_id'], $_SESSION['group_user_name'], $_SESSION['group_user_email']);
    header('Location: ' . app_url('pages/group_login.php'));
    exit;
}

$applicationIds = get_buyer_group_purchase_ids($pdo, $buyerId);
$statement = $pdo->prepare(
    'SELECT group_purchases.*, properties.title AS property_title, properties.location, properties.featured_image
     FROM group_purchases
     INNER JOIN properties ON properties.id = group_purchases.property_id
     WHERE group_purchases.group_user_id = :group_user_id
     ORDER BY group_purchases.created_at DESC'
);
$statement->execute([
    'group_user_id' => $buyerId,
]);
$applications = $statement->fetchAll();

$recentLogs = [];
$recentDocuments = [];

if ($applicationIds !== []) {
    $placeholders = implode(',', array_fill(0, count($applicationIds), '?'));
    $logsStatement = $pdo->prepare(
        "SELECT group_purchase_logs.*, group_purchases.group_name
         FROM group_purchase_logs
         INNER JOIN group_purchases ON group_purchases.id = group_purchase_logs.group_purchase_id
         WHERE group_purchase_logs.group_purchase_id IN ({$placeholders})
           AND group_purchases.group_user_id = ?
         ORDER BY group_purchase_logs.created_at DESC
         LIMIT 6"
    );
    $logsStatement->execute(array_merge($applicationIds, [$buyerId]));
    $recentLogs = $logsStatement->fetchAll();

    $documentsStatement = $pdo->prepare(
        "SELECT group_documents.*, group_purchases.group_name
         FROM group_documents
         INNER JOIN group_purchases ON group_purchases.id = group_documents.group_purchase_id
         WHERE group_documents.group_purchase_id IN ({$placeholders})
           AND group_purchases.group_user_id = ?
         ORDER BY group_documents.created_at DESC
         LIMIT 5"
    );
    $documentsStatement->execute(array_merge($applicationIds, [$buyerId]));
    $recentDocuments = $documentsStatement->fetchAll();
}

$activeApplication = $applications[0] ?? null;
$activeProgress = $activeApplication ? group_progress_percent((float) $activeApplication['total_paid_amount'], (float) $activeApplication['total_property_cost']) : 0;
$hasFundingCompleteApplication = (bool) array_filter($applications, fn($application) => group_is_funding_complete($application));
$buyerName = (string) ($_SESSION['group_user_name'] ?? 'Buyer');
$buyerInitials = strtoupper(substr($buyerName, 0, 1));

require_once __DIR__ . '/../includes/group_header.php';
?>

<header class="group-page-heading buyer-dashboard-topbar">
    <div>
        <span class="page-kicker">Buyer Dashboard</span>
        <h1>Welcome, <?php echo e($buyerName); ?></h1>
        <p>Track applications, funding progress, recent documents, and next steps for your joint property purchase.</p>
    </div>
    <div class="buyer-topbar-actions">
        <button class="group-icon-button group-notification-button" type="button" aria-label="Notifications" data-notification-toggle>
            <i class="bi bi-bell"></i>
            <span data-notification-badge></span>
        </button>
        <a class="group-mobile-avatar buyer-desktop-avatar" href="<?php echo e(app_url('pages/group_profile.php')); ?>" aria-label="Profile"><?php echo e($buyerInitials); ?></a>
        <a class="btn btn-primary" href="<?php echo e(app_url('pages/group_property_select.php')); ?>"><i class="bi bi-plus-lg"></i> Start New Application</a>
    </div>
</header>

<section class="group-welcome-card buyer-summary-card">
    <div>
        <span class="page-kicker">Group Purchase Portal</span>
        <h2><?php echo $activeApplication ? e($activeApplication['group_name']) : 'Your shared ownership workspace'; ?></h2>
        <p><?php echo $activeApplication ? e($activeApplication['property_title'] . ' - ' . $activeApplication['location']) : 'Keep your group application organized from property selection through admin review, funding, and documentation.'; ?></p>
    </div>
    <div class="buyer-summary-progress">
        <strong><?php echo e(number_format($activeProgress, 1)); ?>%</strong>
        <span>funded</span>
        <div class="group-progress-track">
            <div style="width: <?php echo e((string) $activeProgress); ?>%"></div>
        </div>
    </div>
</section>

<?php if ($hasFundingCompleteApplication): ?>
    <section class="group-complete-banner">
        <div>
            <span class="badge text-bg-success">Funding Complete</span>
            <h2>Congratulations, your group funding milestone is complete.</h2>
            <p>Your 100% funded application is ready for admin payment review and documentation processing.</p>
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

<section class="group-kpi-grid">
    <article class="group-kpi-card">
        <i class="bi bi-folder2-open"></i>
        <span>Total Applications</span>
        <strong><?php echo number_format(count($applications)); ?></strong>
        <small>All submitted groups</small>
    </article>
    <article class="group-kpi-card">
        <i class="bi bi-hourglass-split"></i>
        <span>Pending Review</span>
        <strong><?php echo number_format(count(array_filter($applications, fn($item) => in_array($item['status'], ['Submitted', 'Pending Review'], true)))); ?></strong>
        <small>Awaiting admin action</small>
    </article>
    <article class="group-kpi-card">
        <i class="bi bi-wallet2"></i>
        <span>Funding Active</span>
        <strong><?php echo number_format(count(array_filter($applications, fn($item) => in_array($item['status'], ['Approved', 'Funding Started'], true)))); ?></strong>
        <small>Contribution in progress</small>
    </article>
    <article class="group-kpi-card">
        <i class="bi bi-patch-check"></i>
        <span>Completed</span>
        <strong><?php echo number_format(count(array_filter($applications, fn($item) => in_array($item['status'], ['Funding Complete', 'Documentation Stage', 'Completed'], true)))); ?></strong>
        <small>Funded or documented</small>
    </article>
</section>

<section class="group-dashboard-grid">
    <div>
        <section class="dashboard-panel module-panel" id="applications">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">My Applications</span>
                    <h2>Group Purchase Applications</h2>
                </div>
            </div>

            <?php if ($applications === []): ?>
                <div class="buyer-empty-state">
                    <i class="bi bi-folder-plus"></i>
                    <h2>You have not started any group purchase application yet.</h2>
                    <p>Select a property and create your first group application.</p>
                    <a class="btn btn-primary" href="<?php echo e(app_url('pages/group_property_select.php')); ?>">Start Group Purchase</a>
                </div>
            <?php else: ?>
                <div class="buyer-application-grid">
                    <?php foreach ($applications as $application): ?>
                        <?php
                        $progress = group_progress_percent((float) $application['total_paid_amount'], (float) $application['total_property_cost']);
                        $pendingAction = match ($application['status']) {
                            'More Documents Required' => 'Admin requested more documents',
                            'Rejected' => 'Application rejected',
                            'Approved', 'Funding Started' => 'Funding in progress',
                            'Funding Complete' => 'Await documentation stage',
                            default => 'Await admin review',
                        };
                        ?>
                        <article class="buyer-application-card">
                            <div class="buyer-application-media">
                                <?php if (!empty($application['featured_image'])): ?>
                                    <img src="<?php echo e(app_url($application['featured_image'])); ?>" alt="<?php echo e($application['property_title']); ?>">
                                <?php else: ?>
                                    <i class="bi bi-buildings"></i>
                                <?php endif; ?>
                            </div>
                            <div class="buyer-application-body">
                                <div class="property-card-topline">
                                    <span><?php echo e($application['group_code']); ?></span>
                                    <span class="badge <?php echo e(group_status_badge_class($application['status'])); ?>"><?php echo e($application['status']); ?></span>
                                </div>
                                <h3><?php echo e($application['group_name']); ?></h3>
                                <p><?php echo e($application['property_title']); ?> - <?php echo e($application['location']); ?></p>
                                <div class="group-progress-track small">
                                    <div style="width: <?php echo e((string) $progress); ?>%"></div>
                                </div>
                                <small><?php echo e(format_group_money($application['total_paid_amount'])); ?> of <?php echo e(format_group_money($application['total_property_cost'])); ?> funded</small>
                                <div class="buyer-card-footer">
                                    <span><?php echo e($pendingAction); ?></span>
                                    <a class="btn btn-sm btn-outline-primary" href="<?php echo e(app_url('pages/group_application_view.php?id=' . (int) $application['id'])); ?>">View</a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <aside>
        <section class="group-insight-card">
            <h2>Funding Progress</h2>
            <?php if ($activeApplication): ?>
                <p class="text-muted mb-3"><?php echo e($activeApplication['group_name']); ?></p>
                <div class="group-progress-track">
                    <div style="width: <?php echo e((string) $activeProgress); ?>%"></div>
                </div>
                <div class="d-flex justify-content-between gap-3 mt-3">
                    <strong><?php echo e(number_format($activeProgress, 2)); ?>%</strong>
                    <span class="text-muted"><?php echo e(format_group_money($activeApplication['total_paid_amount'])); ?> raised</span>
                </div>
            <?php else: ?>
                <p class="text-muted mb-0">Start an application to activate funding progress tracking.</p>
            <?php endif; ?>
        </section>

        <section class="group-action-card mt-3">
            <h2>Quick Actions</h2>
            <div class="buyer-action-grid">
                <a class="buyer-action-tile primary" href="<?php echo e(app_url('pages/group_property_select.php')); ?>">
                    <i class="bi bi-plus-lg"></i>
                    <strong>New Application</strong>
                    <span>Start a group purchase</span>
                </a>
                <a class="buyer-action-tile success" href="<?php echo e(app_url('pages/group_property_select.php')); ?>">
                    <i class="bi bi-buildings"></i>
                    <strong>Browse Properties</strong>
                    <span>Find available homes</span>
                </a>
                <a class="buyer-action-tile slate" href="#applications">
                    <i class="bi bi-credit-card"></i>
                    <strong>Payment History</strong>
                    <span>Review funding status</span>
                </a>
                <a class="buyer-action-tile violet" href="<?php echo e(app_url('pages/group_profile.php')); ?>">
                    <i class="bi bi-person-gear"></i>
                    <strong>Profile</strong>
                    <span>Manage your account</span>
                </a>
            </div>
        </section>

        <section class="group-insight-card mt-3">
            <h2>Documents</h2>
            <div class="document-link-grid">
                <?php if ($recentDocuments === []): ?>
                    <p class="text-muted mb-0">No documents uploaded yet.</p>
                <?php endif; ?>
                <?php foreach ($recentDocuments as $document): ?>
                    <a class="document-link" href="<?php echo e(app_url($document['document_path'])); ?>" target="_blank" rel="noopener">
                        <i class="bi bi-file-earmark-arrow-down"></i>
                        <?php echo e($document['document_title']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="group-insight-card mt-3">
            <h2>Recent Activity</h2>
            <div class="group-mini-timeline">
                <?php if ($recentLogs === []): ?>
                    <p class="text-muted mb-0">No activity yet.</p>
                <?php endif; ?>
                <?php foreach ($recentLogs as $log): ?>
                    <article>
                        <span></span>
                        <div>
                            <strong><?php echo e($log['description']); ?></strong>
                            <small><?php echo e($log['group_name']); ?> - <?php echo e(date('M j, Y g:i A', strtotime($log['created_at']))); ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </aside>
</section>

<?php require_once __DIR__ . '/../includes/group_footer.php'; ?>
