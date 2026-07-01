<?php
$page_title = 'Request Details';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$requestId = (int) ($_GET['id'] ?? 0);
$request = $requestId > 0 ? single_buyer_get_request($pdo, $requestId, (int) $buyer['id']) : null;
$flashMessages = get_flash_messages();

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $formKey = 'buyer_upload_signed_agreement_' . $requestId;
    $errors = [];

    if ($action === 'upload_signed_agreement') {
        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (single_buyer_submit_signed_agreement($pdo, $request, $_FILES['signed_agreement'] ?? [], $errors)) {
            invalidateFormToken($formKey);
            set_flash_message('success', 'Your signed agreement has been submitted. HIG will review it shortly.');
            header('Location: ' . app_url('single_buyer/request_details.php?id=' . $requestId));
            exit;
        }

        foreach ($errors as $error) {
            set_flash_message('danger', $error);
        }
        header('Location: ' . app_url('single_buyer/request_details.php?id=' . $requestId));
        exit;
    }
}

$documents = single_buyer_get_documents($pdo, $requestId, (int) $buyer['id']);
$agreement = single_buyer_get_agreement($pdo, $requestId, (int) $buyer['id']);
$requiresAgreement = single_buyer_requires_agreement($request);
$agreementStatus = single_buyer_agreement_status_for_request($request, $agreement);
$feeStatus = (string) ($request['consultation_fee_status'] ?? 'pending');
$consultationAction = single_buyer_consultation_fee_action($request);
$isPortfolioInvestment = (string) ($request['request_type'] ?? '') === 'portfolio_investment';
$usesFullPayment = single_buyer_request_uses_full_payment($request);
$fullPaymentStatus = (string) ($request['full_payment_status'] ?? 'pending');
$agreementGateActive = !$isPortfolioInvestment
    && $requiresAgreement
    && single_buyer_consultation_ready_for_agreement($request)
    && single_buyer_payment_confirmed_for_agreement($request)
    && $agreementStatus !== 'confirmed';
$agreementCopy = $agreementGateActive ? single_buyer_agreement_gate_copy($agreementStatus) : null;
$requestInactive = single_buyer_request_is_inactive($request);
if ($requestInactive) {
    releaseRejectedRequestReservation($pdo, $requestId);
    $request = single_buyer_get_request($pdo, $requestId, (int) $buyer['id']) ?: $request;
}
$inactiveBrowseUrl = (string) ($request['request_type'] ?? '') === 'turnkey_existing_land'
    ? app_url('single_buyer/turnkey_available_lands.php')
    : app_url('single_buyer/portfolio_investment.php');
$inactiveStartUrl = (string) ($request['request_type'] ?? '') === 'turnkey_existing_land'
    ? app_url('single_buyer/turnkey_land_details.php?id=' . (int) ($request['selected_property_id'] ?? 0))
    : app_url('single_buyer/portfolio_land_details.php?id=' . (int) ($request['selected_property_id'] ?? 0));
$hasFee = $request['consultation_fee_amount'] !== null && $request['consultation_fee_amount'] !== '';
$requestAmountValue = $isPortfolioInvestment
    ? ($request['budget'] ?? null)
    : ($usesFullPayment ? ($request['full_payment_amount'] ?? null) : ($request['consultation_fee_amount'] ?? null));
$requestAmountReady = $isPortfolioInvestment
    || ($usesFullPayment ? (float) ($request['full_payment_amount'] ?? 0) > 0 : $hasFee);
$requestAmountLabel = $requestAmountReady ? format_money_short($requestAmountValue) : 'Not ready';
$requestAmountFullLabel = $requestAmountReady ? single_buyer_format_money($requestAmountValue) : $requestAmountLabel;
$nextMessage = $feeStatus === 'pending'
    ? 'HIG is reviewing your request. You will be notified once the consultation fee is ready.'
    : 'Your consultation fee is ready. Please proceed with payment to continue.';

if ($requestInactive) {
    $nextMessage = 'This request could not continue. You can start a new request for this property if it is still available.';
}

if ($isPortfolioInvestment) {
    $nextMessage = match ((string) ($request['status'] ?? 'submitted')) {
        'payment_pending', 'payment_started' => 'Your land has been selected. Upload payment proof to continue.',
        'payment_submitted' => 'Your payment proof has been submitted. HIG will confirm it shortly.',
        'payment_confirmed' => 'Your payment has been confirmed. Documentation is next.',
        'documentation' => 'Your documentation is in progress.',
        'allocation' => 'Your allocation is in progress.',
        'completed' => 'Your portfolio investment is complete.',
        default => 'HIG is reviewing your portfolio investment.',
    };
} elseif ($feeStatus === 'payment_submitted') {
    $nextMessage = 'Your payment proof has been submitted. HIG will confirm it shortly.';
} elseif ($feeStatus === 'paid') {
    $nextMessage = 'Your consultation payment has been confirmed. Your project timeline will be updated by HIG.';
}

if (!$isPortfolioInvestment && $usesFullPayment) {
    $nextMessage = match ($fullPaymentStatus) {
        'pending' => 'HIG will review your project details and prepare the full payment cost for you. You will be notified once the amount is ready.',
        'quote_sent' => 'Your full payment quote is ready. Upload payment proof after making payment.',
        'payment_submitted' => 'Your payment proof has been submitted. HIG is reviewing your payment.',
        'payment_confirmed' => 'Your full payment has been confirmed. Your project can continue without stage payment requests.',
        default => $nextMessage,
    };
}

if ($agreementGateActive && $agreementCopy) {
    $nextMessage = $agreementCopy['message'];
}

require_once __DIR__ . '/includes/header.php';
?>

<?php foreach ($flashMessages as $flash): ?>
    <div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div>
<?php endforeach; ?>

<header class="single-page-head">
    <div>
        <span class="single-kicker"><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></span>
        <h1><?php echo e((string) $request['title']); ?></h1>
        <p><?php echo e($nextMessage); ?></p>
    </div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>"><i class="bi bi-arrow-left"></i> Overview</a>
</header>

<section class="single-kpi-grid">
    <article class="single-kpi-card"><i class="bi bi-clock-history"></i><span>Status</span><strong><?php echo e(single_buyer_status_label((string) $request['status'])); ?></strong><small>Current review stage</small></article>
    <article class="single-kpi-card"><i class="bi bi-wallet2"></i><span><?php echo $isPortfolioInvestment || $usesFullPayment ? 'Payment' : 'Consultation Fee'; ?></span><strong><?php echo e($isPortfolioInvestment ? single_buyer_payment_status_label(single_buyer_payment_status($request)) : ($usesFullPayment ? single_buyer_full_payment_status_label($fullPaymentStatus) : single_buyer_consultation_fee_status_label($feeStatus))); ?></strong><small>Payment readiness</small></article>
    <article class="single-kpi-card"><i class="bi bi-cash-stack"></i><span><?php echo $isPortfolioInvestment ? 'Land Price' : ($usesFullPayment ? 'Full Amount' : 'Fee Amount'); ?></span><strong title="<?php echo e($requestAmountFullLabel); ?>"><?php echo e($requestAmountLabel); ?></strong><small><?php echo $isPortfolioInvestment ? 'Selected land amount' : 'Assigned by HIG'; ?></small></article>
    <article class="single-kpi-card"><i class="bi bi-calendar2-check"></i><span>Submitted</span><strong><?php echo e(date('M j, Y', strtotime((string) $request['created_at']))); ?></strong><small>Request date</small></article>
</section>

<?php if ($requestInactive): ?>
    <section class="single-panel single-action-required-panel">
        <div class="single-dashboard-payment-action">
            <span class="single-stage-action-icon"><i class="bi bi-x-circle"></i></span>
            <div>
                <span class="single-kicker">Request Not Approved</span>
                <h2>Request Not Approved</h2>
                <p>This request could not continue. You can start a new request for this property if it is still available.</p>
            </div>
            <div class="single-form-actions">
                <a class="btn btn-outline-primary" href="<?php echo e($inactiveBrowseUrl); ?>">Browse Available Properties</a>
                <?php if ((int) ($request['selected_property_id'] ?? 0) > 0 && strtolower((string) ($request['selected_property_status'] ?? '')) === 'available'): ?>
                    <a class="btn btn-primary" href="<?php echo e($inactiveStartUrl); ?>">Start Again</a>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php elseif ($consultationAction === 'required'): ?>
    <section class="single-panel single-action-required-panel">
        <div class="single-dashboard-payment-action">
            <span class="single-stage-action-icon"><i class="bi bi-wallet2"></i></span>
            <div class="single-payment-action-copy">
                <span class="single-kicker">Action Required</span>
                <h2>Consultation Fee Required</h2>
                <p>Please upload your payment proof so HIG can review your request and begin the next step.</p>
                <div class="single-payment-action-meta">
                    <div>
                        <span>Payment Amount</span>
                        <strong class="single-stage-payment-amount"><?php echo e(single_buyer_format_money($request['consultation_fee_amount'] ?? null)); ?></strong>
                    </div>
                    <div>
                        <span>Status</span>
                        <strong>Payment Required</strong>
                    </div>
                </div>
                <?php if (!empty($request['consultation_fee_note'])): ?>
                    <p class="single-muted mb-0"><?php echo nl2br(e((string) $request['consultation_fee_note'])); ?></p>
                <?php endif; ?>
            </div>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/pay_consultation_fee.php?id=' . $requestId)); ?>"><i class="bi bi-upload"></i> Complete Payment Now</a>
        </div>
    </section>
<?php elseif ($consultationAction === 'submitted'): ?>
    <section class="single-panel single-dashboard-status-panel">
        <i class="bi bi-hourglass-split"></i>
        <span>Payment Submitted. HIG is reviewing your consultation payment.</span>
        <a href="<?php echo e(app_url('single_buyer/pay_consultation_fee.php?id=' . $requestId)); ?>">View payment</a>
    </section>
<?php elseif (!$isPortfolioInvestment && $usesFullPayment && $fullPaymentStatus === 'pending'): ?>
    <section class="single-panel single-dashboard-status-panel">
        <i class="bi bi-hourglass-split"></i>
        <span>Your request has been received. HIG will review your project details and prepare the full payment cost for you. You will be notified once the amount is ready.</span>
        <a href="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . $requestId)); ?>">View Request</a>
    </section>
<?php elseif (!$isPortfolioInvestment && $usesFullPayment && $fullPaymentStatus === 'quote_sent'): ?>
    <section class="single-panel single-action-required-panel">
        <div class="single-dashboard-payment-action">
            <span class="single-stage-action-icon"><i class="bi bi-wallet2"></i></span>
            <div class="single-payment-action-copy">
                <span class="single-kicker">Action Required</span>
                <h2>Full Payment Quote Ready</h2>
                <p>Your full payment amount is ready. Upload payment proof after making payment.</p>
                <div class="single-payment-action-meta">
                    <div>
                        <span>Payment Amount</span>
                        <strong class="single-stage-payment-amount"><?php echo e(single_buyer_format_money($request['full_payment_amount'] ?? null)); ?></strong>
                    </div>
                    <div>
                        <span>Status</span>
                        <strong>Payment Required</strong>
                    </div>
                </div>
                <?php if (!empty($request['full_payment_note'])): ?><p class="single-muted mb-0"><?php echo nl2br(e((string) $request['full_payment_note'])); ?></p><?php endif; ?>
            </div>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/full_payment.php?id=' . $requestId)); ?>"><i class="bi bi-upload"></i> Complete Payment Now</a>
        </div>
    </section>
<?php endif; ?>

<?php if (!$requestInactive && $agreementGateActive && $agreementCopy): ?>
    <section class="single-panel single-action-required-panel">
        <div class="single-section-head">
            <div>
                <span class="single-kicker"><?php echo e((string) $agreementCopy['kicker']); ?></span>
                <h2><?php echo e((string) $agreementCopy['title']); ?></h2>
            </div>
            <span class="badge <?php echo e(single_buyer_agreement_status_badge_class($agreementStatus)); ?>"><?php echo e(single_buyer_agreement_status_label($agreementStatus)); ?></span>
        </div>
        <?php if ($agreementStatus === 'signed_submitted'): ?>
            <div class="single-next-step-card">
                <i class="bi bi-hourglass-split"></i>
                <p class="mb-0"><?php echo e((string) $agreementCopy['message']); ?></p>
            </div>
        <?php elseif (!$agreement): ?>
            <div class="single-next-step-card">
                <i class="bi bi-file-earmark-text"></i>
                <p class="mb-0"><?php echo e((string) $agreementCopy['message']); ?></p>
            </div>
        <?php else: ?>
            <div class="single-dashboard-payment-action">
                <span class="single-stage-action-icon"><i class="bi bi-file-earmark-text"></i></span>
                <div>
                    <p><?php echo e((string) $agreementCopy['message']); ?></p>
                    <ol class="single-muted mb-3">
                        <li>Download Agreement</li>
                        <li>Sign Agreement</li>
                        <li>Upload Signed Copy</li>
                        <li>Wait for HIG Review</li>
                    </ol>
                    <strong class="d-block"><?php echo e((string) $agreement['agreement_title']); ?></strong>
                    <?php if (!empty($agreement['scope_summary'])): ?><small class="d-block single-muted">Scope: <?php echo e((string) $agreement['scope_summary']); ?></small><?php endif; ?>
                    <?php if (!empty($agreement['project_duration'])): ?><small class="d-block single-muted">Duration: <?php echo e((string) $agreement['project_duration']); ?></small><?php endif; ?>
                    <?php if (!empty($agreement['agreement_note'])): ?><p class="single-muted mb-0"><?php echo nl2br(e((string) $agreement['agreement_note'])); ?></p><?php endif; ?>
                    <?php if ($agreementStatus === 'rejected' && !empty($agreement['rejection_reason'])): ?><div class="alert alert-danger mt-3 mb-0"><?php echo e((string) $agreement['rejection_reason']); ?></div><?php endif; ?>
                </div>
                <div class="single-form-actions">
                    <a class="btn btn-outline-primary" href="<?php echo e(app_url((string) $agreement['admin_file_path'])); ?>" target="_blank" rel="noopener">Download Agreement</a>
                    <form method="post" action="<?php echo e(app_url('single_buyer/request_details.php?id=' . $requestId)); ?>" enctype="multipart/form-data" data-prevent-double-submit>
                        <input type="hidden" name="action" value="upload_signed_agreement">
                        <?php echo form_token_input('buyer_upload_signed_agreement_' . $requestId); ?>
                        <label class="form-label" for="signed_agreement">Upload Signed Agreement</label>
                        <input class="form-control mb-2" id="signed_agreement" type="file" name="signed_agreement" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required>
                        <small class="single-muted d-block mb-2">PDF, DOC, DOCX, JPG, JPEG, or PNG. Max 10MB.</small>
                        <button class="btn btn-primary" type="submit">Upload Signed Copy</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Request Summary</span>
            <h2>Your request details</h2>
        </div>
        <?php if (!$requestInactive && $isPortfolioInvestment && in_array(single_buyer_portfolio_payment_action($request, single_buyer_latest_full_payment_proof($documents)), ['pending', 'rejected'], true)): ?>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/portfolio_payment.php?id=' . $requestId)); ?>"><i class="bi bi-credit-card"></i> Open Payment</a>
        <?php elseif (!$requestInactive && $consultationAction === 'required'): ?>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/pay_consultation_fee.php?id=' . $requestId)); ?>"><i class="bi bi-credit-card"></i> Complete Payment Now</a>
        <?php endif; ?>
    </div>

    <div class="single-detail-grid">
        <div class="single-form-section"><h2>Location</h2><p class="mb-0"><?php echo e(single_buyer_request_location($request)); ?></p></div>
        <div class="single-form-section"><h2>Budget</h2><p class="mb-0"><?php echo e(single_buyer_format_money($request['budget'] ?? null)); ?></p></div>
        <div class="single-form-section"><h2>What You Want</h2><p class="mb-0"><?php echo e((string) ($request['property_type'] ?: 'To be discussed')); ?></p></div>
        <div class="single-form-section"><h2>Land Size</h2><p class="mb-0"><?php echo e((string) ($request['land_size'] ?: 'To be confirmed')); ?></p></div>
        <?php if (!empty($request['selected_property_title'])): ?><div class="single-form-section"><h2>Selected HIG Land</h2><p class="mb-0"><?php echo e((string) $request['selected_property_title']); ?></p></div><?php endif; ?>
        <?php if (!empty($request['selected_design_title'])): ?><div class="single-form-section"><h2>Selected Design</h2><p class="mb-0"><?php echo e((string) $request['selected_design_title']); ?></p></div><?php endif; ?>
        <div class="single-form-section single-form-wide"><h2>Description</h2><p class="mb-0"><?php echo nl2br(e((string) ($request['description'] ?: 'No extra details provided.'))); ?></p></div>
    </div>
</section>

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Next Step</span>
            <h2>What happens next</h2>
        </div>
    </div>
    <div class="single-next-step-card">
        <i class="bi bi-stars"></i>
        <p class="mb-0"><?php echo e($nextMessage); ?></p>
    </div>
</section>

<?php if ($documents !== []): ?>
    <section class="single-panel">
        <div class="single-section-head">
            <div>
                <span class="single-kicker">Documents</span>
                <h2>Uploaded files</h2>
            </div>
        </div>
        <div class="single-doc-grid">
            <?php foreach ($documents as $document): ?>
                <article class="single-form-section">
                    <h2><?php echo e(ucwords(str_replace('_', ' ', (string) $document['document_type']))); ?></h2>
                    <p class="single-muted"><?php echo e(date('M j, Y', strtotime((string) $document['created_at']))); ?></p>
                    <a class="btn btn-outline-primary btn-sm" href="<?php echo e(app_url((string) $document['file_path'])); ?>" target="_blank" rel="noopener">Open File</a>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
