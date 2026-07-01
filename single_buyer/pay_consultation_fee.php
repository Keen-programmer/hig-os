<?php
$page_title = 'Pay Consultation Fee';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$requestId = (int) ($_GET['id'] ?? $_POST['request_id'] ?? 0);
$request = $requestId > 0 ? single_buyer_get_request($pdo, $requestId, (int) $buyer['id']) : null;
$errors = [];
$success = '';
$formKey = 'single_buyer_payment_proof_' . $requestId;

if (!$request) {
    http_response_code(404);
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-exclamation-circle"></i>
            <h2>Request not found</h2>
            <p class="single-muted">We could not find this request in your account.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>">Back to Overview</a>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if (single_buyer_request_is_inactive($request)) {
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-x-circle"></i>
            <h2>This request is no longer active.</h2>
            <p class="single-muted">This request could not continue. You can start a new request if the service is still available.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>">Start New Request</a>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$feeStatus = (string) ($request['consultation_fee_status'] ?? 'pending');
$feeAmount = $request['consultation_fee_amount'] ?? null;
$consultationAction = single_buyer_consultation_fee_action($request);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } elseif ($consultationAction !== 'required') {
        $errors[] = 'Payment proof can be uploaded once your consultation fee is ready.';
    } else {
        $existingDocumentCount = count(single_buyer_get_documents($pdo, $requestId, (int) $buyer['id']));
        single_buyer_upload_documents($pdo, (int) $buyer['id'], $requestId, [
            'payment_proof' => 'consultation_payment_proof',
        ], $errors);
        $newDocumentCount = count(single_buyer_get_documents($pdo, $requestId, (int) $buyer['id']));

        if ($errors === [] && $newDocumentCount <= $existingDocumentCount) {
            $errors[] = 'Upload your consultation payment proof before submitting.';
        }

        if ($errors === []) {
            $statement = $pdo->prepare(
                "UPDATE single_buyer_requests
                 SET consultation_fee_status = 'payment_submitted', status = 'consultation_payment_submitted'
                 WHERE id = :id AND buyer_id = :buyer_id"
            );
            $statement->execute([
                'id' => $requestId,
                'buyer_id' => (int) $buyer['id'],
            ]);
            single_buyer_update_project_stages($pdo, $requestId, (string) $request['request_type'], 'consultation_payment_submitted');
            single_buyer_log_activity($pdo, (int) $buyer['id'], $requestId, 'payment_proof_submitted', 'Your consultation payment proof has been submitted for confirmation.');
            notify_all_admins($pdo, 'Consultation payment submitted', 'A buyer uploaded consultation payment proof for ' . (string) $request['title'] . '.', 'info', 'single_buyer_request', $requestId);
            invalidateFormToken($formKey);
            set_flash_message('success', 'Your payment proof has been submitted for confirmation.');
            header('Location: ' . app_url('single_buyer/request_details.php?id=' . $requestId));
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Consultation Fee</span>
        <h1><?php echo e((string) $request['title']); ?></h1>
        <p>Upload your payment proof after making the consultation fee payment. HIG will confirm and continue your request.</p>
    </div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/request_details.php?id=' . $requestId)); ?>"><i class="bi bi-arrow-left"></i> Request Details</a>
</header>

<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
<?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>

<section class="single-panel">
    <div class="single-detail-grid">
        <div class="single-form-section">
            <h2>Request Type</h2>
            <p class="mb-0"><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></p>
        </div>
        <div class="single-form-section">
            <h2>Fee Amount</h2>
            <p class="single-fee-amount mb-0"><?php echo e($feeAmount !== null ? single_buyer_format_money($feeAmount) : 'Not ready yet'); ?></p>
        </div>
        <div class="single-form-section">
            <h2>Fee Status</h2>
            <p class="mb-0"><?php echo e(single_buyer_consultation_fee_status_label($feeStatus)); ?></p>
        </div>
        <div class="single-form-section single-form-wide">
            <?php render_single_buyer_payment_details($pdo); ?>
            <?php if (!empty($request['consultation_fee_note'])): ?>
                <hr>
                <p class="mb-0"><?php echo nl2br(e((string) $request['consultation_fee_note'])); ?></p>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Payment Proof</span>
            <h2>Pay / Upload Payment Proof</h2>
        </div>
    </div>

    <?php if ($consultationAction === 'submitted'): ?>
        <div class="single-empty-state">
            <i class="bi bi-hourglass-split"></i>
            <h2>Payment Submitted</h2>
            <p class="single-muted">HIG is reviewing your consultation payment.</p>
        </div>
    <?php elseif ($consultationAction !== 'required'): ?>
        <div class="single-empty-state">
            <i class="bi bi-hourglass-split"></i>
            <h2>Fee not ready yet</h2>
            <p class="single-muted">HIG is still reviewing your request. You can upload payment proof once your fee is assigned.</p>
        </div>
    <?php else: ?>
        <form method="post" action="<?php echo e(app_url('single_buyer/pay_consultation_fee.php')); ?>" enctype="multipart/form-data" class="single-form-grid" data-prevent-double-submit>
            <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
            <?php echo form_token_input($formKey); ?>
            <div class="single-form-section single-form-wide">
                <label class="form-label" for="payment_proof">Payment Proof</label>
                <input class="form-control" type="file" id="payment_proof" name="payment_proof" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                <small class="single-help">Upload a receipt or transfer screenshot. PDF or image files only, 5MB maximum.</small>
            </div>
            <div class="single-form-actions">
                <span class="single-muted">HIG will confirm your payment from the admin portal.</span>
                <button class="btn btn-primary" type="submit"><i class="bi bi-upload"></i> Submit Payment Proof</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
