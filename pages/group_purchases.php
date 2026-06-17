<?php
$page_title = 'Group Purchases';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);
sync_all_group_purchase_property_statuses($pdo, (int) $_SESSION['user_id']);

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $groupPurchaseId = (int) ($_POST['group_purchase_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    $note = trim((string) ($_POST['admin_review_note'] ?? ''));

    $statusMap = [
        'approve' => 'Approved',
        'reject' => 'Rejected',
        'request_documents' => 'More Documents Required',
        'mark_funding_complete' => 'Funding Complete',
        'move_documentation' => 'Documentation Stage',
        'mark_completed' => 'Completed',
    ];

    if ((!isset($statusMap[$action]) && !in_array($action, ['suspend_funding', 'resume_funding'], true)) || $groupPurchaseId <= 0) {
        $errors[] = 'Select a valid group purchase action.';
    } elseif (in_array($action, ['reject', 'request_documents'], true) && $note === '') {
        $errors[] = $action === 'reject' ? 'Rejection reason is required.' : 'Document request note is required.';
    } elseif ($action === 'suspend_funding' && $note === '') {
        $errors[] = 'Suspension reason is required.';
    } else {
        $groupPurchase = get_group_purchase($pdo, $groupPurchaseId);

        if (!$groupPurchase) {
            $errors[] = 'Group purchase could not be found.';
        } else {
            $currentStatus = (string) $groupPurchase['status'];
            $initialReviewStatuses = ['Submitted', 'Pending Review', 'More Documents Required'];

            if (in_array($action, ['approve', 'reject', 'request_documents'], true) && !in_array($currentStatus, $initialReviewStatuses, true)) {
                $errors[] = 'Approve/reject actions are only available before funding starts.';
            }

            if ($action === 'suspend_funding' && !in_array($currentStatus, ['Approved', 'Funding Started'], true)) {
                $errors[] = 'Only approved or funding-started applications can be suspended from this review modal.';
            }

            if ($action === 'resume_funding' && $currentStatus !== 'Suspended') {
                $errors[] = 'Only suspended applications can be resumed.';
            }

            if ($action === 'move_documentation' && $currentStatus !== 'Funding Complete') {
                $errors[] = 'Only funding-complete applications can move to documentation stage.';
            }

            if ($action === 'mark_funding_complete' && in_array($currentStatus, ['Rejected', 'Cancelled', 'Documentation Stage', 'Completed'], true)) {
                $errors[] = 'Only active funding applications can be marked funding complete.';
            }

            if ($action === 'mark_completed' && $currentStatus !== 'Documentation Stage') {
                $errors[] = 'Only documentation-stage applications can be marked completed.';
            }

            if ($errors !== []) {
                // Fall through to render the page with friendly errors.
            } elseif ($action === 'suspend_funding') {
                $statement = $pdo->prepare(
                    'UPDATE group_purchases
                     SET status = :status, suspended_reason = :suspended_reason, suspended_at = :suspended_at, suspended_by = :suspended_by
                     WHERE id = :id'
                );
                $statement->execute([
                    'status' => 'Suspended',
                    'suspended_reason' => $note,
                    'suspended_at' => date('Y-m-d H:i:s'),
                    'suspended_by' => (int) $_SESSION['user_id'],
                    'id' => $groupPurchaseId,
                ]);

                log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'funding_suspended', 'Funding suspended. Reason: ' . $note);
                sync_property_status_from_group_purchase($pdo, (int) $groupPurchase['property_id'], (int) $_SESSION['user_id']);
                notify_group_participants($pdo, $groupPurchaseId, 'application_suspended', ['admin_note' => $note]);
                header('Location: ' . app_url('pages/group_purchases.php?status_updated=1'));
                exit;
            } elseif ($action === 'resume_funding') {
                $resumeStatus = (float) ($groupPurchase['total_paid_amount'] ?? 0) > 0 ? 'Funding Started' : 'Approved';
                $statement = $pdo->prepare('UPDATE group_purchases SET status = :status WHERE id = :id');
                $statement->execute([
                    'status' => $resumeStatus,
                    'id' => $groupPurchaseId,
                ]);

                log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'funding_resumed', 'Funding resumed.');
                sync_property_status_from_group_purchase($pdo, (int) $groupPurchase['property_id'], (int) $_SESSION['user_id']);
                notify_group_participants($pdo, $groupPurchaseId, 'application_resumed');
                header('Location: ' . app_url('pages/group_purchases.php?status_updated=1'));
                exit;
            } else {
                $status = $statusMap[$action];
                $pdo->beginTransaction();

                $statement = $pdo->prepare(
                    'UPDATE group_purchases
                     SET status = :status,
                         admin_review_note = :admin_review_note,
                         approved_by = :approved_by,
                         approved_at = :approved_at
                     WHERE id = :id'
                );
                $statement->execute([
                    'status' => $status,
                    'admin_review_note' => $note !== '' ? $note : null,
                    'approved_by' => $action === 'approve' ? (int) $_SESSION['user_id'] : ($groupPurchase['approved_by'] ?? null),
                    'approved_at' => $action === 'approve' ? date('Y-m-d H:i:s') : ($groupPurchase['approved_at'] ?? null),
                    'id' => $groupPurchaseId,
                ]);

                log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'status_changed', 'Status changed to ' . $status . '.');
                sync_property_status_from_group_purchase($pdo, (int) $groupPurchase['property_id'], (int) $_SESSION['user_id']);

                $templateKey = match ($status) {
                    'Approved' => 'application_approved',
                    'Rejected' => 'application_rejected',
                    'More Documents Required' => 'more_documents_requested',
                    'Funding Complete' => 'funding_complete',
                    'Documentation Stage' => 'documentation_started',
                    default => null,
                };

                if ($templateKey !== null) {
                    notify_group_participants($pdo, $groupPurchaseId, $templateKey, ['admin_note' => $note]);
                }

                if ($status === 'Completed') {
                    create_group_purchase_notifications($pdo, $groupPurchaseId, 'property_completed');
                }

                $pdo->commit();

                header('Location: ' . app_url('pages/group_purchases.php?status_updated=1'));
                exit;
            }
        }
    }
}

if (isset($_GET['status_updated']) && $_GET['status_updated'] === '1') {
    $success = 'Group purchase status updated.';
}

if (isset($_GET['manual_disabled']) && $_GET['manual_disabled'] === '1') {
    $success = 'Group purchases now start from the buyer portal. Admin can review, approve, request documents, reject, and record payments here.';
}

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$propertyFilter = (int) ($_GET['property_id'] ?? 0);
$dateFilter = trim((string) ($_GET['date'] ?? ''));
$groupNameFilter = trim((string) ($_GET['group_name'] ?? ''));

$where = ['group_purchases.group_user_id IS NOT NULL'];
$params = [];

if (in_array($statusFilter, GROUP_PURCHASE_STATUSES, true)) {
    $where[] = 'group_purchases.status = :status';
    $params['status'] = $statusFilter;
}

if ($propertyFilter > 0) {
    $where[] = 'group_purchases.property_id = :property_id';
    $params['property_id'] = $propertyFilter;
}

if ($dateFilter !== '') {
    $date = DateTime::createFromFormat('Y-m-d', $dateFilter);
    if ($date instanceof DateTime) {
        $where[] = 'DATE(group_purchases.created_at) = :created_date';
        $params['created_date'] = $dateFilter;
    }
}

if ($groupNameFilter !== '') {
    $where[] = '(group_purchases.group_name LIKE :group_name OR group_purchases.group_code LIKE :group_code)';
    $params['group_name'] = '%' . $groupNameFilter . '%';
    $params['group_code'] = '%' . $groupNameFilter . '%';
}

$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$statement = $pdo->prepare(
    "SELECT group_purchases.*, properties.title AS property_title, properties.status AS property_status, group_leaders.full_name AS leader_name,
            group_users.full_name AS group_user_name, group_users.email AS group_user_email
     FROM group_purchases
     INNER JOIN properties ON properties.id = group_purchases.property_id
     LEFT JOIN group_leaders ON group_leaders.group_purchase_id = group_purchases.id
     INNER JOIN group_users ON group_users.id = group_purchases.group_user_id
     {$whereSql}
     ORDER BY group_purchases.created_at DESC"
);
$statement->execute($params);
$groupPurchases = $statement->fetchAll();

$propertiesStatement = $pdo->query('SELECT id, title, property_code FROM properties ORDER BY title ASC');
$properties = $propertiesStatement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Group Purchase</span>
                <h1>Group Purchases</h1>
                <p>Review joint property applications, KYC readiness, ownership splits, and funding status.</p>
            </div>
        </header>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $error): ?>
                    <div><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="alert alert-success"><?php echo e($success); ?></div>
        <?php endif; ?>

        <section class="dashboard-panel module-panel">
            <form class="row g-3 align-items-end" method="get" action="<?php echo e(app_url('pages/group_purchases.php')); ?>">
                <div class="col-md-6 col-lg-3">
                    <label class="form-label" for="group_name">Group Name</label>
                    <input class="form-control" id="group_name" name="group_name" value="<?php echo e($groupNameFilter); ?>" placeholder="Name or code">
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label" for="property_id">Property</label>
                    <select class="form-select" id="property_id" name="property_id">
                        <option value="">All properties</option>
                        <?php foreach ($properties as $property): ?>
                            <option value="<?php echo (int) $property['id']; ?>" <?php echo $propertyFilter === (int) $property['id'] ? 'selected' : ''; ?>>
                                <?php echo e($property['title']); ?> (<?php echo e($property['property_code']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach (GROUP_PURCHASE_STATUSES as $status): ?>
                            <option value="<?php echo e($status); ?>" <?php echo $statusFilter === $status ? 'selected' : ''; ?>><?php echo e($status); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label" for="date">Date</label>
                    <input class="form-control" type="date" id="date" name="date" value="<?php echo e($dateFilter); ?>">
                </div>
                <div class="col-lg-1 d-grid">
                    <button class="btn btn-primary" type="submit" aria-label="Filter group purchases"><i class="bi bi-search"></i></button>
                </div>
            </form>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Applications</span>
                    <h2>All Group Purchases</h2>
                </div>
                <span class="status-pill"><?php echo number_format(count($groupPurchases)); ?> records</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle crm-table">
                    <thead>
                        <tr>
                            <th>Group Code</th>
                            <th>Group Name</th>
                            <th>Property</th>
                            <th>Submitted By</th>
                            <th>Leader</th>
                            <th>Members</th>
                            <th>Total Cost</th>
                            <th>Amount Paid</th>
                            <th>Status</th>
                            <th>Date Submitted</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($groupPurchases === []): ?>
                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">No group purchases found.</td>
                            </tr>
                        <?php endif; ?>

                        <?php foreach ($groupPurchases as $groupPurchase): ?>
                            <tr>
                                <td><strong><?php echo e($groupPurchase['group_code']); ?></strong></td>
                                <td>
                                    <?php echo e($groupPurchase['group_name']); ?>
                                    <small class="d-block text-muted"><?php echo e($groupPurchase['group_category']); ?></small>
                                </td>
                                <td><?php echo e($groupPurchase['property_title']); ?></td>
                                <td>
                                    <?php if (!empty($groupPurchase['group_user_id'])): ?>
                                        <strong><?php echo e($groupPurchase['group_user_name'] ?? 'Group buyer'); ?></strong>
                                        <small class="d-block text-muted"><?php echo e($groupPurchase['group_user_email'] ?? 'Buyer portal'); ?></small>
                                    <?php else: ?>
                                        <strong>Admin / Staff</strong>
                                        <small class="d-block text-muted">Internal entry</small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e($groupPurchase['leader_name'] ?? '-'); ?></td>
                                <td><?php echo (int) $groupPurchase['number_of_contributors']; ?></td>
                                <td><?php echo e(format_group_money($groupPurchase['total_property_cost'])); ?></td>
                                <td><?php echo e(format_group_money($groupPurchase['total_paid_amount'])); ?></td>
                                <td><span class="badge <?php echo e(group_status_badge_class($groupPurchase['status'])); ?>"><?php echo e($groupPurchase['status']); ?></span></td>
                                <td><?php echo e(date('M j, Y', strtotime($groupPurchase['created_at']))); ?></td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a class="btn btn-outline-primary" href="<?php echo e(app_url('pages/group_purchase_view.php?id=' . (int) $groupPurchase['id'])); ?>">View</a>
                                        <button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#reviewModal<?php echo (int) $groupPurchase['id']; ?>">Review</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php foreach ($groupPurchases as $groupPurchase): ?>
            <?php
            $reviewStatus = (string) $groupPurchase['status'];
            $canInitialReview = in_array($reviewStatus, ['Submitted', 'Pending Review', 'More Documents Required'], true);
            $canSuspend = in_array($reviewStatus, ['Approved', 'Funding Started'], true);
            $canResume = $reviewStatus === 'Suspended';
            $canMarkFundingComplete = in_array($reviewStatus, ['Approved', 'Funding Started', 'Suspended'], true);
            $canMoveDocumentation = $reviewStatus === 'Funding Complete';
            $canComplete = $reviewStatus === 'Documentation Stage';
            $isViewOnly = $reviewStatus === 'Completed';
            ?>
            <div class="modal fade" id="reviewModal<?php echo (int) $groupPurchase['id']; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="post" action="<?php echo e(app_url('pages/group_purchases.php')); ?>">
                            <div class="modal-header">
                                <h2 class="modal-title fs-5">Review <?php echo e($groupPurchase['group_name']); ?></h2>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="group_purchase_id" value="<?php echo (int) $groupPurchase['id']; ?>">
                                <div class="alert alert-light border">
                                    <strong>Status:</strong> <?php echo e($reviewStatus); ?>
                                </div>
                                <?php if ($isViewOnly): ?>
                                    <p class="text-muted mb-0">This group purchase is completed. Open the detail view to review records and documents.</p>
                                <?php else: ?>
                                    <label class="form-label" for="admin_review_note_<?php echo (int) $groupPurchase['id']; ?>">
                                        <?php echo $canSuspend ? 'Suspension Reason' : 'Admin Review Note'; ?>
                                    </label>
                                    <textarea class="form-control" id="admin_review_note_<?php echo (int) $groupPurchase['id']; ?>" name="admin_review_note" rows="4" placeholder="<?php echo $canSuspend ? 'Required when suspending funding' : 'Required when rejecting or requesting more documents'; ?>"></textarea>
                                <?php endif; ?>
                            </div>
                            <div class="modal-footer">
                                <a class="btn btn-outline-primary" href="<?php echo e(app_url('pages/group_purchase_view.php?id=' . (int) $groupPurchase['id'])); ?>">View Details</a>
                                <?php if ($canInitialReview): ?>
                                    <button class="btn btn-outline-danger" type="submit" name="action" value="reject"><i class="bi bi-x-circle"></i> Reject</button>
                                    <button class="btn btn-outline-secondary" type="submit" name="action" value="request_documents"><i class="bi bi-file-earmark-plus"></i> Request Documents</button>
                                    <button class="btn btn-primary" type="submit" name="action" value="approve"><i class="bi bi-check2-circle"></i> Approve</button>
                                <?php elseif ($canSuspend): ?>
                                    <button class="btn btn-outline-danger" type="submit" name="action" value="suspend_funding"><i class="bi bi-pause-circle"></i> Suspend Funding</button>
                                <?php elseif ($canResume): ?>
                                    <button class="btn btn-success" type="submit" name="action" value="resume_funding"><i class="bi bi-play-circle"></i> Resume Funding</button>
                                <?php elseif ($canMarkFundingComplete): ?>
                                    <button class="btn btn-primary" type="submit" name="action" value="mark_funding_complete"><i class="bi bi-check2-square"></i> Mark Funding Complete</button>
                                <?php elseif ($canMoveDocumentation): ?>
                                    <button class="btn btn-primary" type="submit" name="action" value="move_documentation"><i class="bi bi-folder-check"></i> Move to Documentation Stage</button>
                                <?php elseif ($canComplete): ?>
                                    <button class="btn btn-primary" type="submit" name="action" value="mark_completed"><i class="bi bi-award"></i> Mark Completed</button>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
