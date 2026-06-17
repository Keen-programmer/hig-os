<?php
$page_title = 'Group Purchase Details';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);

$groupPurchaseId = (int) ($_GET['id'] ?? ($_POST['group_purchase_id'] ?? 0));
$groupPurchase = $groupPurchaseId > 0 ? get_group_purchase($pdo, $groupPurchaseId) : null;

if (!$groupPurchase) {
    http_response_code(404);
    exit('Group purchase not found.');
}

sync_property_status_from_group_purchase($pdo, (int) $groupPurchase['property_id'], (int) $_SESSION['user_id']);
$groupPurchase = get_group_purchase($pdo, $groupPurchaseId);

$errors = [];
$success = '';

if (isset($_GET['created']) && $_GET['created'] === '1') {
    $success = 'Group purchase application submitted for admin review.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'record_payment') {
        $contributorId = (int) ($_POST['contributor_id'] ?? 0);
        $amount = normalize_group_money($_POST['amount'] ?? null);
        $paymentMethod = trim((string) ($_POST['payment_method'] ?? ''));
        $paymentReference = trim((string) ($_POST['payment_reference'] ?? ''));
        $paymentNote = trim((string) ($_POST['payment_note'] ?? ''));
        $paymentDate = trim((string) ($_POST['payment_date'] ?? ''));

        $date = DateTime::createFromFormat('Y-m-d', $paymentDate);

        if ($contributorId <= 0) {
            $errors[] = 'Select a contributor.';
        }

        if ($amount === null || (float) $amount <= 0) {
            $errors[] = 'Enter a valid payment amount.';
        }

        if (!in_array($paymentMethod, GROUP_PAYMENT_METHODS, true)) {
            $errors[] = 'Select a valid payment method.';
        }

        if (!$date instanceof DateTime) {
            $errors[] = 'Select a valid payment date.';
        }

        $contributorStatement = $pdo->prepare('SELECT * FROM group_contributors WHERE id = :id AND group_purchase_id = :group_purchase_id LIMIT 1');
        $contributorStatement->execute([
            'id' => $contributorId,
            'group_purchase_id' => $groupPurchaseId,
        ]);
        $paymentContributor = $contributorStatement->fetch();

        if (!$paymentContributor) {
            $errors[] = 'Contributor does not belong to this group purchase.';
        }

        if ($errors === []) {
            $pdo->beginTransaction();

            $insertPayment = $pdo->prepare(
                'INSERT INTO group_payments (
                    group_purchase_id, contributor_id, amount, payment_method, payment_reference, payment_note, recorded_by, payment_date
                 )
                 VALUES (
                    :group_purchase_id, :contributor_id, :amount, :payment_method, :payment_reference, :payment_note, :recorded_by, :payment_date
                 )'
            );
            $insertPayment->execute([
                'group_purchase_id' => $groupPurchaseId,
                'contributor_id' => $contributorId,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'payment_reference' => $paymentReference !== '' ? $paymentReference : null,
                'payment_note' => $paymentNote !== '' ? $paymentNote : null,
                'recorded_by' => (int) $_SESSION['user_id'],
                'payment_date' => $paymentDate,
            ]);

            $updateContributor = $pdo->prepare('UPDATE group_contributors SET paid_amount = paid_amount + :amount WHERE id = :id');
            $updateContributor->execute([
                'amount' => $amount,
                'id' => $contributorId,
            ]);

            recalculate_group_totals($pdo, $groupPurchaseId, (int) $_SESSION['user_id']);
            log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'payment_recorded', 'Payment of ' . format_group_money($amount) . ' recorded for ' . $paymentContributor['full_name'] . '.');
            create_group_purchase_notifications($pdo, $groupPurchaseId, 'payment_recorded', ['amount' => format_group_money($amount)]);

            $freshGroupPurchase = get_group_purchase($pdo, $groupPurchaseId);
            if (($freshGroupPurchase['status'] ?? '') === 'Funding Complete' && $groupPurchase['status'] !== 'Funding Complete') {
                notify_group_participants($pdo, $groupPurchaseId, 'funding_complete');
            }

            $pdo->commit();
            header('Location: ' . app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId . '&payment_recorded=1'));
            exit;
        }
    }

    if ($action === 'status_action') {
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));
        $adminReviewNote = trim((string) ($_POST['admin_review_note'] ?? ''));
        $currentStatus = (string) ($groupPurchase['status'] ?? '');

        $allowedStatusActions = [
            'Approved',
            'Rejected',
            'More Documents Required',
            'Funding Complete',
            'Documentation Stage',
            'Completed',
        ];

        if (!in_array($newStatus, $allowedStatusActions, true)) {
            $errors[] = 'Select a valid status action.';
        }

        if (in_array($newStatus, ['Rejected', 'More Documents Required'], true) && $adminReviewNote === '') {
            $errors[] = $newStatus === 'Rejected' ? 'Rejection reason is required.' : 'Document request note is required.';
        }

        if (in_array($currentStatus, GROUP_PROTECTED_FUNDING_STATUSES, true) && in_array($newStatus, ['Approved', 'Rejected', 'More Documents Required'], true)) {
            $errors[] = 'Normal approval/rejection review is closed after funding has started.';
        }

        if ($errors === []) {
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
                'status' => $newStatus,
                'admin_review_note' => $adminReviewNote !== '' ? $adminReviewNote : $groupPurchase['admin_review_note'],
                'approved_by' => $newStatus === 'Approved' ? (int) $_SESSION['user_id'] : ($groupPurchase['approved_by'] ?? null),
                'approved_at' => $newStatus === 'Approved' ? date('Y-m-d H:i:s') : ($groupPurchase['approved_at'] ?? null),
                'id' => $groupPurchaseId,
            ]);

            log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'status_changed', 'Status changed to ' . $newStatus . '.');
            sync_property_status_from_group_purchase($pdo, (int) $groupPurchase['property_id'], (int) $_SESSION['user_id']);

            $templateKey = match ($newStatus) {
                'Approved' => 'application_approved',
                'Rejected' => 'application_rejected',
                'More Documents Required' => 'more_documents_requested',
                'Funding Complete' => 'funding_complete',
                'Documentation Stage' => 'documentation_started',
                default => null,
            };

            if ($templateKey !== null) {
                notify_group_participants($pdo, $groupPurchaseId, $templateKey, ['admin_note' => $adminReviewNote]);
            }

            if ($newStatus === 'Completed') {
                create_group_purchase_notifications($pdo, $groupPurchaseId, 'property_completed');
            }

            $pdo->commit();

            header('Location: ' . app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId . '&status_updated=1'));
            exit;
        }
    }

    if ($action === 'suspend_funding') {
        $reason = trim((string) ($_POST['suspended_reason'] ?? ''));

        if ($reason === '') {
            $errors[] = 'Suspension reason is required.';
        }

        if ($errors === []) {
            $statement = $pdo->prepare(
                'UPDATE group_purchases
                 SET status = :status, suspended_reason = :suspended_reason, suspended_at = :suspended_at, suspended_by = :suspended_by
                 WHERE id = :id'
            );
            $statement->execute([
                'status' => 'Suspended',
                'suspended_reason' => $reason,
                'suspended_at' => date('Y-m-d H:i:s'),
                'suspended_by' => (int) $_SESSION['user_id'],
                'id' => $groupPurchaseId,
            ]);
            log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'funding_suspended', 'Funding suspended. Reason: ' . $reason);
            sync_property_status_from_group_purchase($pdo, (int) $groupPurchase['property_id'], (int) $_SESSION['user_id']);
            notify_group_participants($pdo, $groupPurchaseId, 'application_suspended', ['admin_note' => $reason]);
            header('Location: ' . app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId . '&status_updated=1'));
            exit;
        }
    }

    if ($action === 'resume_funding') {
        $resumeStatus = (float) ($groupPurchase['total_paid_amount'] ?? 0) > 0 ? 'Funding Started' : 'Approved';
        $statement = $pdo->prepare('UPDATE group_purchases SET status = :status WHERE id = :id');
        $statement->execute(['status' => $resumeStatus, 'id' => $groupPurchaseId]);
        log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'funding_resumed', 'Funding resumed.');
        sync_property_status_from_group_purchase($pdo, (int) $groupPurchase['property_id'], (int) $_SESSION['user_id']);
        notify_group_participants($pdo, $groupPurchaseId, 'application_resumed');
        header('Location: ' . app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId . '&status_updated=1'));
        exit;
    }

    if ($action === 'kyc_status') {
        $kycStatus = trim((string) ($_POST['kyc_status'] ?? ''));
        $kycNote = trim((string) ($_POST['kyc_note'] ?? ''));

        if (!in_array($kycStatus, GROUP_LEADER_KYC_STATUSES, true)) {
            $errors[] = 'Select a valid KYC status.';
        }

        if ($kycStatus === 'Rejected' && $kycNote === '') {
            $errors[] = 'KYC rejection note is required.';
        }

        if ($errors === []) {
            $statement = $pdo->prepare('UPDATE group_leaders SET kyc_status = :kyc_status WHERE group_purchase_id = :group_purchase_id');
            $statement->execute([
                'kyc_status' => $kycStatus,
                'group_purchase_id' => $groupPurchaseId,
            ]);
            log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'leader_kyc_changed', 'Leader KYC status changed to ' . $kycStatus . ($kycNote !== '' ? '. Note: ' . $kycNote : '.'));
            create_group_purchase_notifications($pdo, $groupPurchaseId, 'leader_kyc_updated', ['note' => $kycNote]);
            $kycTemplateKey = match ($kycStatus) {
                'Verified' => 'leader_kyc_verified',
                'Rejected' => 'leader_kyc_rejected',
                'Pending Verification' => 'leader_kyc_pending',
                default => null,
            };

            if ($kycTemplateKey !== null) {
                notify_group_leader($pdo, $groupPurchaseId, $kycTemplateKey, ['admin_note' => $kycNote]);
            }
            header('Location: ' . app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId . '&kyc_updated=1'));
            exit;
        }
    }

    if ($action === 'upload_document') {
        $documentType = trim((string) ($_POST['document_type'] ?? ''));
        $documentTitle = trim((string) ($_POST['document_title'] ?? ''));

        if (!in_array($documentType, GROUP_DOCUMENT_TYPES, true)) {
            $errors[] = 'Select a valid document type.';
        }

        if ($documentTitle === '') {
            $errors[] = 'Document title is required.';
        }

        if ($errors === []) {
            [$documentPath, $uploadError] = upload_group_document_file($_FILES['document_file'] ?? [], 'completion-document');

            if ($uploadError !== null || $documentPath === null) {
                $errors[] = $uploadError ?? 'Upload a valid document file.';
            } else {
                $statement = $pdo->prepare(
                    'INSERT INTO group_documents (group_purchase_id, document_type, document_title, document_path, uploaded_by)
                     VALUES (:group_purchase_id, :document_type, :document_title, :document_path, :uploaded_by)'
                );
                $statement->execute([
                    'group_purchase_id' => $groupPurchaseId,
                    'document_type' => $documentType,
                    'document_title' => $documentTitle,
                    'document_path' => $documentPath,
                    'uploaded_by' => (int) $_SESSION['user_id'],
                ]);
                log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'document_uploaded', $documentTitle . ' uploaded.');
                notify_group_participants($pdo, $groupPurchaseId, 'documentation_started');
                header('Location: ' . app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId . '&document_uploaded=1'));
                exit;
            }
        }
    }

    if ($action === 'delete_document') {
        $documentId = (int) ($_POST['document_id'] ?? 0);
        $statement = $pdo->prepare('SELECT * FROM group_documents WHERE id = :id AND group_purchase_id = :group_purchase_id LIMIT 1');
        $statement->execute(['id' => $documentId, 'group_purchase_id' => $groupPurchaseId]);
        $document = $statement->fetch();

        if ($document) {
            $delete = $pdo->prepare('DELETE FROM group_documents WHERE id = :id AND group_purchase_id = :group_purchase_id');
            $delete->execute(['id' => $documentId, 'group_purchase_id' => $groupPurchaseId]);
            delete_group_upload_file($document['document_path']);
            log_group_purchase($pdo, $groupPurchaseId, (int) $_SESSION['user_id'], 'document_deleted', $document['document_title'] . ' deleted.');
        }

        header('Location: ' . app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId . '&document_deleted=1'));
        exit;
    }
}

if (isset($_GET['payment_recorded']) && $_GET['payment_recorded'] === '1') {
    $success = 'Payment recorded and funding progress updated.';
}

if (isset($_GET['status_updated']) && $_GET['status_updated'] === '1') {
    $success = 'Group purchase status updated.';
}
if (isset($_GET['kyc_updated']) && $_GET['kyc_updated'] === '1') {
    $success = 'Leader KYC status updated.';
}
if (isset($_GET['document_uploaded']) && $_GET['document_uploaded'] === '1') {
    $success = 'Document uploaded and buyer notified.';
}
if (isset($_GET['document_deleted']) && $_GET['document_deleted'] === '1') {
    $success = 'Document deleted.';
}

$groupPurchase = get_group_purchase($pdo, $groupPurchaseId);
$leader = get_group_leader($pdo, $groupPurchaseId);
$contributors = get_group_contributors($pdo, $groupPurchaseId);
$documents = get_group_documents($pdo, $groupPurchaseId);
$logs = get_group_logs($pdo, $groupPurchaseId);

$paymentsStatement = $pdo->prepare(
    'SELECT group_payments.*, group_contributors.full_name AS contributor_name, users.name AS recorded_by_name
     FROM group_payments
     INNER JOIN group_contributors ON group_contributors.id = group_payments.contributor_id
     LEFT JOIN users ON users.id = group_payments.recorded_by
     WHERE group_payments.group_purchase_id = :group_purchase_id
     ORDER BY group_payments.payment_date DESC, group_payments.created_at DESC'
);
$paymentsStatement->execute(['group_purchase_id' => $groupPurchaseId]);
$payments = $paymentsStatement->fetchAll();

$targetAmount = (float) $groupPurchase['total_property_cost'];
$amountRaised = (float) $groupPurchase['total_paid_amount'];
$remainingAmount = max(0, $targetAmount - $amountRaised);
$progressPercent = group_progress_percent($amountRaised, $targetAmount);
$isFundingWorkflowStarted = in_array((string) $groupPurchase['status'], GROUP_PROTECTED_FUNDING_STATUSES, true);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Group Funding Dashboard</span>
                <h1><?php echo e($groupPurchase['group_name']); ?></h1>
                <p><?php echo e($groupPurchase['group_code']); ?> - <?php echo e($groupPurchase['property_title']); ?> - <?php echo e($groupPurchase['group_category']); ?></p>
            </div>
            <div class="topbar-actions d-flex gap-2">
                <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/group_purchases.php')); ?>"><i class="bi bi-arrow-left"></i> Group Purchases</a>
                <a class="btn btn-outline-primary" href="<?php echo e(app_url('pages/property_view.php?id=' . (int) $groupPurchase['property_id'])); ?>"><i class="bi bi-buildings"></i> Property</a>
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

        <section class="group-dashboard-shell">
            <div class="group-funding-hero">
                <div>
                    <span class="page-kicker">Funding Progress</span>
                    <h2><?php echo e(format_group_money($amountRaised)); ?> raised</h2>
                    <p>Raised <?php echo e(format_group_money($amountRaised)); ?> of <?php echo e(format_group_money($targetAmount)); ?>. <?php echo e(number_format($progressPercent, 2)); ?>% complete.</p>
                </div>
                <span class="badge <?php echo e(group_status_badge_class($groupPurchase['status'])); ?>"><?php echo e($groupPurchase['status']); ?></span>
                <div class="group-progress-track">
                    <div style="width: <?php echo e((string) $progressPercent); ?>%"></div>
                </div>
            </div>

            <div class="group-kpi-grid">
                <article class="group-kpi-card">
                    <span>Target Amount</span>
                    <strong><?php echo e(format_group_money($targetAmount)); ?></strong>
                </article>
                <article class="group-kpi-card">
                    <span>Amount Raised</span>
                    <strong><?php echo e(format_group_money($amountRaised)); ?></strong>
                </article>
                <article class="group-kpi-card">
                    <span>Remaining</span>
                    <strong><?php echo e(format_group_money($remainingAmount)); ?></strong>
                </article>
                <article class="group-kpi-card">
                    <span>Percentage Funded</span>
                    <strong><?php echo e(number_format($progressPercent, 2)); ?>%</strong>
                </article>
            </div>
        </section>

        <section class="lead-detail-grid">
            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Summary</span>
                        <h2>Group Summary</h2>
                    </div>
                    <span class="badge <?php echo e(group_status_badge_class($groupPurchase['status'])); ?>"><?php echo e($groupPurchase['status']); ?></span>
                </div>
                <dl class="detail-list">
                    <div>
                        <dt>Group Name</dt>
                        <dd><?php echo e($groupPurchase['group_name']); ?></dd>
                    </div>
                    <div>
                        <dt>Group Code</dt>
                        <dd><?php echo e($groupPurchase['group_code']); ?></dd>
                    </div>
                    <div>
                        <dt>Property</dt>
                        <dd><?php echo e($groupPurchase['property_title']); ?></dd>
                    </div>
                    <div>
                        <dt>Property Code</dt>
                        <dd><?php echo e($groupPurchase['property_code']); ?></dd>
                    </div>
                    <div>
                        <dt>Submitted By</dt>
                        <dd>
                            <?php if (!empty($groupPurchase['group_user_id'])): ?>
                                <?php echo e($groupPurchase['group_user_name'] ?? 'Group buyer'); ?>
                                <?php echo !empty($groupPurchase['group_user_email']) ? ' - ' . e($groupPurchase['group_user_email']) : ''; ?>
                            <?php else: ?>
                                Admin / Staff
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div>
                        <dt>Total Cost</dt>
                        <dd><?php echo e(format_group_money($targetAmount)); ?></dd>
                    </div>
                    <div>
                        <dt>Amount Raised</dt>
                        <dd><?php echo e(format_group_money($amountRaised)); ?></dd>
                    </div>
                    <div>
                        <dt>Remaining Balance</dt>
                        <dd><?php echo e(format_group_money($remainingAmount)); ?></dd>
                    </div>
                    <div>
                        <dt>Progress</dt>
                        <dd><?php echo e(number_format($progressPercent, 2)); ?>%</dd>
                    </div>
                </dl>
                <div class="property-copy-block">
                    <h3>Admin Review Basis</h3>
                    <p><strong>Category:</strong> <?php echo e($groupPurchase['group_category']); ?></p>
                    <p><strong>Reason:</strong> <?php echo nl2br(e($groupPurchase['group_purchase_reason'])); ?></p>
                    <?php if (!empty($groupPurchase['admin_review_note'])): ?>
                        <p><strong>Admin Review Note:</strong> <?php echo nl2br(e($groupPurchase['admin_review_note'])); ?></p>
                    <?php endif; ?>
                    <?php if (($groupPurchase['status'] ?? '') === 'Suspended' && !empty($groupPurchase['suspended_reason'])): ?>
                        <div class="alert alert-warning mt-3 mb-0">
                            <strong>Funding suspended:</strong> <?php echo nl2br(e($groupPurchase['suspended_reason'])); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Leader KYC</span>
                        <h2>Leader Information</h2>
                    </div>
                    <?php if ($leader): ?>
                        <span class="badge text-bg-primary"><?php echo e($leader['kyc_status']); ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($leader): ?>
                    <dl class="detail-list">
                        <div>
                            <dt>Name</dt>
                            <dd><?php echo e($leader['full_name']); ?></dd>
                        </div>
                        <div>
                            <dt>Phone</dt>
                            <dd><?php echo e($leader['phone']); ?></dd>
                        </div>
                        <div>
                            <dt>Email</dt>
                            <dd><?php echo e($leader['email']); ?></dd>
                        </div>
                        <div>
                            <dt>Nationality</dt>
                            <dd><?php echo e($leader['nationality']); ?></dd>
                        </div>
                        <div>
                            <dt>NIN</dt>
                            <dd><?php echo e($leader['nin']); ?></dd>
                        </div>
                        <div>
                            <dt>KYC Status</dt>
                            <dd><?php echo e($leader['kyc_status']); ?></dd>
                        </div>
                    </dl>
                    <div class="document-link-grid mt-4">
                        <?php if (!empty($leader['passport_photo'])): ?>
                            <a class="document-link" href="<?php echo e(app_url($leader['passport_photo'])); ?>" target="_blank" rel="noopener"><i class="bi bi-person-badge"></i> Passport Photograph</a>
                        <?php endif; ?>
                        <?php if (!empty($leader['signature_upload'])): ?>
                            <a class="document-link" href="<?php echo e(app_url($leader['signature_upload'])); ?>" target="_blank" rel="noopener"><i class="bi bi-pen"></i> Signature Upload</a>
                        <?php endif; ?>
                        <?php if (!empty($groupPurchase['cooperative_certificate'])): ?>
                            <a class="document-link" href="<?php echo e(app_url($groupPurchase['cooperative_certificate'])); ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-check"></i> Cooperative Certificate</a>
                        <?php endif; ?>
                    </div>
                    <div class="property-copy-block">
                        <h3>Address</h3>
                        <p><?php echo nl2br(e($leader['address'])); ?></p>
                    </div>
                    <form class="row g-3 mt-3" method="post" action="<?php echo e(app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId)); ?>">
                        <input type="hidden" name="action" value="kyc_status">
                        <input type="hidden" name="group_purchase_id" value="<?php echo (int) $groupPurchaseId; ?>">
                        <div class="col-md-6">
                            <label class="form-label" for="kyc_status">KYC Status</label>
                            <select class="form-select" id="kyc_status" name="kyc_status" required>
                                <?php foreach (GROUP_LEADER_KYC_STATUSES as $status): ?>
                                    <option value="<?php echo e($status); ?>" <?php echo ($leader['kyc_status'] ?? '') === $status ? 'selected' : ''; ?>><?php echo e($status); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="kyc_note">Reason / Note</label>
                            <input class="form-control" id="kyc_note" name="kyc_note" placeholder="Required if rejected">
                        </div>
                        <div class="col-12 d-flex justify-content-end">
                            <button class="btn btn-primary" type="submit"><i class="bi bi-person-check"></i> Update KYC</button>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="text-muted mb-0">No leader information found.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Members</span>
                    <h2>Contributors</h2>
                </div>
                <span class="status-pill"><?php echo number_format(count($contributors)); ?> members</span>
            </div>

            <div class="contributor-card-grid">
                <?php foreach ($contributors as $contributor): ?>
                    <?php
                    $contributorProgress = group_progress_percent((float) $contributor['paid_amount'], (float) $contributor['expected_amount']);
                    ?>
                    <article class="contributor-progress-card">
                        <div>
                            <strong><?php echo e($contributor['full_name']); ?></strong>
                            <span><?php echo e($contributor['ownership_percentage']); ?>% ownership</span>
                        </div>
                        <div class="group-progress-track small">
                            <div style="width: <?php echo e((string) $contributorProgress); ?>%"></div>
                        </div>
                        <small><?php echo e(format_group_money($contributor['paid_amount'])); ?> of <?php echo e(format_group_money($contributor['expected_amount'])); ?></small>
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
                            <th>Progress</th>
                            <th>Status</th>
                            <th>Invite</th>
                            <th>KYC Document</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($contributors as $contributor): ?>
                            <?php $contributorProgress = group_progress_percent((float) $contributor['paid_amount'], (float) $contributor['expected_amount']); ?>
                            <tr>
                                <td>
                                    <strong><?php echo e($contributor['full_name']); ?></strong>
                                    <small class="d-block text-muted"><?php echo e($contributor['relationship_to_leader'] ?? '-'); ?></small>
                                </td>
                                <td><?php echo e($contributor['phone']); ?></td>
                                <td><?php echo e($contributor['nationality']); ?></td>
                                <td><?php echo e($contributor['ownership_percentage']); ?>%</td>
                                <td><?php echo e(format_group_money($contributor['expected_amount'])); ?></td>
                                <td><?php echo e(format_group_money($contributor['paid_amount'])); ?></td>
                                <td><?php echo e(number_format($contributorProgress, 2)); ?>%</td>
                                <td>
                                    <span class="badge text-bg-primary"><?php echo e($contributor['kyc_status']); ?></span>
                                    <small class="d-block text-muted"><?php echo e($contributor['invite_status']); ?></small>
                                </td>
                                <td><small><?php echo e(app_url('pages/group_join.php?token=' . $contributor['invite_token'])); ?></small></td>
                                <td>
                                    <?php if (!empty($contributor['kyc_document'])): ?>
                                        <a class="btn btn-sm btn-outline-primary" href="<?php echo e(app_url($contributor['kyc_document'])); ?>" target="_blank" rel="noopener">View</a>
                                    <?php else: ?>
                                        <span class="text-muted">Pending</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="lead-detail-grid">
            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Manual Confirmation</span>
                        <h2>Record Payment</h2>
                    </div>
                </div>
                <form class="row g-3" method="post" action="<?php echo e(app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId)); ?>">
                    <input type="hidden" name="action" value="record_payment">
                    <input type="hidden" name="group_purchase_id" value="<?php echo (int) $groupPurchaseId; ?>">
                    <div class="col-md-6">
                        <label class="form-label" for="contributor_id">Contributor</label>
                        <select class="form-select" id="contributor_id" name="contributor_id" required>
                            <option value="">Select contributor</option>
                            <?php foreach ($contributors as $contributor): ?>
                                <option value="<?php echo (int) $contributor['id']; ?>"><?php echo e($contributor['full_name']); ?> - <?php echo e(format_group_money($contributor['paid_amount'])); ?> paid</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="amount">Amount</label>
                        <input class="form-control" id="amount" name="amount" inputmode="decimal" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="payment_method">Payment Method</label>
                        <select class="form-select" id="payment_method" name="payment_method" required>
                            <option value="">Select method</option>
                            <?php foreach (GROUP_PAYMENT_METHODS as $method): ?>
                                <option value="<?php echo e($method); ?>"><?php echo e($method); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="payment_date">Payment Date</label>
                        <input class="form-control" type="date" id="payment_date" name="payment_date" value="<?php echo e(date('Y-m-d')); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="payment_reference">Reference</label>
                        <input class="form-control" id="payment_reference" name="payment_reference">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="payment_note">Note</label>
                        <input class="form-control" id="payment_note" name="payment_note">
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-cash-stack"></i> Record Payment</button>
                    </div>
                </form>
            </div>

            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Admin Decision</span>
                        <h2>Review Actions</h2>
                    </div>
                </div>
                <form method="post" action="<?php echo e(app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId)); ?>">
                    <input type="hidden" name="action" value="status_action">
                    <input type="hidden" name="group_purchase_id" value="<?php echo (int) $groupPurchaseId; ?>">
                    <label class="form-label" for="admin_review_note">Admin Review Note</label>
                    <textarea class="form-control" id="admin_review_note" name="admin_review_note" rows="4" placeholder="Required for rejection or more document requests"><?php echo e($groupPurchase['admin_review_note'] ?? ''); ?></textarea>
                    <div class="group-action-grid mt-3">
                        <?php if (!$isFundingWorkflowStarted): ?>
                            <button class="btn btn-primary" type="submit" name="new_status" value="Approved"><i class="bi bi-check2-circle"></i> Approve</button>
                            <button class="btn btn-outline-danger" type="submit" name="new_status" value="Rejected"><i class="bi bi-x-circle"></i> Reject</button>
                            <button class="btn btn-outline-secondary" type="submit" name="new_status" value="More Documents Required"><i class="bi bi-file-earmark-plus"></i> Request More Documents</button>
                        <?php endif; ?>
                        <button class="btn btn-outline-primary" type="submit" name="new_status" value="Funding Complete"><i class="bi bi-check2-square"></i> Mark Funding Complete</button>
                        <button class="btn btn-outline-primary" type="submit" name="new_status" value="Documentation Stage"><i class="bi bi-folder-check"></i> Move to Documentation Stage</button>
                        <button class="btn btn-outline-primary" type="submit" name="new_status" value="Completed"><i class="bi bi-award"></i> Mark Completed</button>
                    </div>
                </form>
                <div class="border-top mt-4 pt-4">
                    <?php if (($groupPurchase['status'] ?? '') === 'Suspended'): ?>
                        <form method="post" action="<?php echo e(app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId)); ?>">
                            <input type="hidden" name="action" value="resume_funding">
                            <button class="btn btn-success" type="submit"><i class="bi bi-play-circle"></i> Resume Funding</button>
                        </form>
                    <?php else: ?>
                        <form class="row g-3" method="post" action="<?php echo e(app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId)); ?>">
                            <input type="hidden" name="action" value="suspend_funding">
                            <div class="col-12">
                                <label class="form-label" for="suspended_reason">Suspend Funding Reason</label>
                                <textarea class="form-control" id="suspended_reason" name="suspended_reason" rows="3" required></textarea>
                            </div>
                            <div class="col-12 d-flex justify-content-end">
                                <button class="btn btn-outline-danger" type="submit"><i class="bi bi-pause-circle"></i> Suspend Funding</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="lead-detail-grid">
            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div><span class="page-kicker">Completion</span><h2>Upload Documents</h2></div>
                </div>
                <form class="row g-3" method="post" enctype="multipart/form-data" action="<?php echo e(app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId)); ?>">
                    <input type="hidden" name="action" value="upload_document">
                    <input type="hidden" name="group_purchase_id" value="<?php echo (int) $groupPurchaseId; ?>">
                    <div class="col-md-6">
                        <label class="form-label" for="document_type">Document Type</label>
                        <select class="form-select" id="document_type" name="document_type" required>
                            <option value="">Select type</option>
                            <?php foreach (GROUP_DOCUMENT_TYPES as $documentType): ?>
                                <option value="<?php echo e($documentType); ?>"><?php echo e($documentType); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="document_title">Document Title</label>
                        <input class="form-control" id="document_title" name="document_title" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="document_file">File</label>
                        <input class="form-control" type="file" id="document_file" name="document_file" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" required>
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-cloud-arrow-up"></i> Upload Document</button>
                    </div>
                </form>
            </div>

            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div><span class="page-kicker">Documents</span><h2>Uploaded Documents</h2></div>
                </div>
                <div class="document-link-grid">
                    <?php if ($documents === []): ?>
                        <p class="text-muted mb-0">No completion documents uploaded yet.</p>
                    <?php endif; ?>
                    <?php foreach ($documents as $document): ?>
                        <div class="document-admin-item">
                            <a class="document-link" href="<?php echo e(app_url($document['document_path'])); ?>" target="_blank" rel="noopener">
                                <i class="bi bi-file-earmark-arrow-down"></i> <?php echo e($document['document_title']); ?>
                                <small><?php echo e($document['document_type']); ?></small>
                            </a>
                            <form method="post" action="<?php echo e(app_url('pages/group_purchase_view.php?id=' . $groupPurchaseId)); ?>">
                                <input type="hidden" name="action" value="delete_document">
                                <input type="hidden" name="document_id" value="<?php echo (int) $document['id']; ?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="lead-detail-grid">
            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Agreement Preview</span>
                        <h2>Joint Ownership Agreement</h2>
                    </div>
                </div>
                <div class="agreement-preview">
                    <p>This Joint Ownership Agreement preview records that <strong><?php echo e($groupPurchase['group_name']); ?></strong> intends to jointly purchase <strong><?php echo e($groupPurchase['property_title']); ?></strong> with property code <strong><?php echo e($groupPurchase['property_code']); ?></strong>.</p>
                    <p>The contributors listed below agree to the ownership allocation shown, subject to HIG admin KYC review, risk review, property verification, payment confirmation, and final documentation.</p>
                    <ul>
                        <?php foreach ($contributors as $contributor): ?>
                            <li><?php echo e($contributor['full_name']); ?> - <?php echo e($contributor['ownership_percentage']); ?>% ownership</li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Timeline</span>
                        <h2>Audit Log</h2>
                    </div>
                </div>
                <div class="timeline">
                    <?php if ($logs === []): ?>
                        <p class="text-muted mb-0">No activity yet.</p>
                    <?php endif; ?>
                    <?php foreach ($logs as $log): ?>
                        <article class="timeline-item">
                            <span class="timeline-dot"></span>
                            <div>
                                <strong><?php echo e($log['description']); ?></strong>
                                <small><?php echo e($log['user_name'] ?? 'System'); ?> - <?php echo e(date('M j, Y g:i A', strtotime($log['created_at']))); ?></small>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Payments</span>
                    <h2>Recorded Payments</h2>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle crm-table">
                    <thead>
                        <tr>
                            <th>Contributor</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Reference</th>
                            <th>Date</th>
                            <th>Recorded By</th>
                            <th>Note</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($payments === []): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No payments recorded yet.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?php echo e($payment['contributor_name']); ?></td>
                                <td><?php echo e(format_group_money($payment['amount'])); ?></td>
                                <td><?php echo e($payment['payment_method']); ?></td>
                                <td><?php echo e($payment['payment_reference'] ?? '-'); ?></td>
                                <td><?php echo e(date('M j, Y', strtotime($payment['payment_date']))); ?></td>
                                <td><?php echo e($payment['recorded_by_name'] ?? '-'); ?></td>
                                <td><?php echo e($payment['payment_note'] ?? '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
