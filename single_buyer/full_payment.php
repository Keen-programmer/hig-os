<?php
$page_title = 'Full Payment';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$requestId = (int) ($_GET['id'] ?? $_POST['request_id'] ?? 0);
$request = $requestId > 0 ? single_buyer_get_request($pdo, $requestId, (int) $buyer['id']) : null;
$errors = [];
$flashMessages = get_flash_messages();
$formKey = 'single_buyer_full_payment_' . $requestId;

if (!$request || !single_buyer_request_uses_full_payment($request)) {
    http_response_code(404);
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-exclamation-circle"></i>
            <h2>Full payment not found</h2>
            <p class="single-muted">We could not find a full payment request in your account.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>">Back to Overview</a>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if ((string) ($request['request_type'] ?? '') === 'portfolio_investment') {
    header('Location: ' . app_url('single_buyer/portfolio_payment.php?id=' . $requestId));
    exit;
}

if (single_buyer_request_is_inactive($request)) {
    releaseRejectedRequestReservation($pdo, $requestId);
    $request = single_buyer_get_request($pdo, $requestId, (int) $buyer['id']) ?: $request;
    $browseUrl = (string) ($request['request_type'] ?? '') === 'turnkey_existing_land'
        ? app_url('single_buyer/turnkey_available_lands.php')
        : app_url('single_buyer/portfolio_investment.php');
    $startUrl = (string) ($request['request_type'] ?? '') === 'turnkey_existing_land'
        ? app_url('single_buyer/turnkey_land_details.php?id=' . (int) ($request['selected_property_id'] ?? 0))
        : app_url('single_buyer/portfolio_land_details.php?id=' . (int) ($request['selected_property_id'] ?? 0));
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-x-circle"></i>
            <h2>This request is no longer active.</h2>
            <p class="single-muted">This request could not continue. You can start a new request for this property if it is still available.</p>
            <div class="single-form-actions">
                <a class="btn btn-outline-primary" href="<?php echo e($browseUrl); ?>">Start New Request</a>
                <?php if ((int) ($request['selected_property_id'] ?? 0) > 0 && strtolower((string) ($request['selected_property_status'] ?? '')) === 'available'): ?>
                    <a class="btn btn-primary" href="<?php echo e($startUrl); ?>">Start Again</a>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } elseif (single_buyer_submit_full_payment($pdo, $request, $_FILES['payment_proof'] ?? [], $errors, (string) ($_POST['payment_note'] ?? ''))) {
        invalidateFormToken($formKey);
        set_flash_message('success', 'Your full payment proof has been submitted. HIG will review it and get back to you.');
        header('Location: ' . app_url('single_buyer/full_payment.php?id=' . $requestId));
        exit;
    }
}

$request = single_buyer_get_request($pdo, $requestId, (int) $buyer['id']);
$documents = single_buyer_get_documents($pdo, $requestId, (int) $buyer['id']);
$paymentProof = single_buyer_latest_full_payment_proof($documents);
$paymentStatus = (string) ($request['full_payment_status'] ?? 'pending');
$amount = (string) ($request['request_type'] ?? '') === 'portfolio_investment'
    ? ($request['budget'] ?? $request['selected_property_price'] ?? null)
    : ($request['full_payment_amount'] ?? null);
$canUpload = in_array($paymentStatus, ['quote_sent', 'rejected'], true) && (float) ($amount ?? 0) > 0;

require_once __DIR__ . '/includes/header.php';
?>

<?php foreach ($flashMessages as $flash): ?><div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div><?php endforeach; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Full Payment</span>
        <h1><?php echo e((string) $request['title']); ?></h1>
        <p><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?> · <?php echo e(single_buyer_payment_plan_label((string) $request['payment_plan'])); ?></p>
    </div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . $requestId)); ?>"><i class="bi bi-kanban"></i> View Tracker</a>
</header>

<section class="single-land-payment-layout">
    <article class="single-panel single-payment-summary">
        <div class="single-section-head">
        <div><span class="single-kicker">Payment Summary</span><h2><?php echo $paymentStatus === 'quote_sent' ? 'Full Payment Quote Ready' : 'Full Payment'; ?></h2></div>
            <span class="badge <?php echo e(single_buyer_full_payment_status_badge_class($paymentStatus)); ?>"><?php echo e(single_buyer_full_payment_status_label($paymentStatus)); ?></span>
        </div>
        <div class="single-payment-facts">
            <div><span>Request</span><strong><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></strong></div>
            <div><span>Selected Property / Project</span><strong><?php echo e((string) (($request['selected_property_title'] ?? '') ?: $request['title'])); ?></strong></div>
            <div><span>Location</span><strong><?php echo e(single_buyer_request_location($request)); ?></strong></div>
            <div><span>Status</span><strong><?php echo e(single_buyer_full_payment_status_label($paymentStatus)); ?></strong></div>
        </div>
        <div class="single-payment-amount">
            <span>Full Amount</span>
            <strong><?php echo e(single_buyer_format_money($amount)); ?></strong>
        </div>
        <?php if (!empty($request['full_payment_note'])): ?>
            <div class="single-stage-note-box mt-3">
                <span>HIG Note</span>
                <p class="mb-0"><?php echo nl2br(e((string) $request['full_payment_note'])); ?></p>
            </div>
        <?php endif; ?>
    </article>

    <aside class="single-panel single-payment-instructions">
        <?php render_single_buyer_payment_details($pdo); ?>

        <?php if ($paymentProof): ?>
            <div class="alert alert-info mt-3">
                Payment proof uploaded on <?php echo e(date('M j, Y', strtotime((string) $paymentProof['created_at']))); ?>.
                <a href="<?php echo e(app_url((string) $paymentProof['file_path'])); ?>" target="_blank" rel="noopener">Open proof</a>
            </div>
        <?php endif; ?>

        <?php if ($paymentStatus === 'pending'): ?>
            <div class="alert alert-warning"><strong>Full Payment Quote Pending.</strong> HIG is preparing your full payment cost.</div>
        <?php elseif ($paymentStatus === 'payment_submitted'): ?>
            <div class="alert alert-info"><strong>Payment Submitted.</strong> HIG is reviewing your payment.</div>
        <?php elseif ($paymentStatus === 'payment_confirmed'): ?>
            <div class="alert alert-success"><strong>Payment Confirmed.</strong> Stage payments are no longer required for this project.</div>
        <?php elseif (!$canUpload): ?>
            <div class="alert alert-warning">HIG is preparing the full payment amount. Please check back soon or contact support.</div>
        <?php else: ?>
            <form method="post" enctype="multipart/form-data" action="<?php echo e(app_url('single_buyer/full_payment.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                <?php echo form_token_input($formKey); ?>
                <label class="form-label" for="payment_proof">Upload Payment Proof</label>
                <input class="form-control mb-3" id="payment_proof" type="file" name="payment_proof" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                <label class="form-label" for="payment_note">Payment note or reference <span class="single-muted">(optional)</span></label>
                <input class="form-control mb-3" id="payment_note" name="payment_note" maxlength="190" placeholder="Transfer reference, teller number, or note">
                <small class="single-help mb-3">Accepted files: PDF, JPG, JPEG, PNG, WEBP. Maximum size: 5MB.</small>
                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-upload"></i> Upload Payment Proof</button>
            </form>
        <?php endif; ?>
    </aside>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
