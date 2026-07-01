<?php
$page_title = 'Portfolio Payment';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$requestId = (int) ($_GET['id'] ?? $_POST['request_id'] ?? 0);
$request = $requestId > 0 ? single_buyer_get_request($pdo, $requestId, (int) $buyer['id']) : null;
$errors = [];
$flashMessages = get_flash_messages();
$formKey = 'single_buyer_portfolio_payment_' . $requestId;
$inquiryFormKey = 'single_buyer_portfolio_payment_inquiry_' . $requestId;

if (!$request || (string) ($request['request_type'] ?? '') !== 'portfolio_investment' || (int) ($request['selected_property_id'] ?? 0) <= 0) {
    http_response_code(404);
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-exclamation-circle"></i>
            <h2>Investment not found</h2>
            <p class="single-muted">We could not find this portfolio investment in your account.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/portfolio_investment.php')); ?>">Start Portfolio Investment</a>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if (single_buyer_request_is_inactive($request)) {
    releaseRejectedRequestReservation($pdo, $requestId);
    $request = single_buyer_get_request($pdo, $requestId, (int) $buyer['id']) ?: $request;
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-x-circle"></i>
            <h2>This request is no longer active.</h2>
            <p class="single-muted">This request could not continue. You can start a new request for this property if it is still available.</p>
            <div class="single-form-actions">
                <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/portfolio_investment.php')); ?>">Browse Available Properties</a>
                <?php if (strtolower((string) ($request['selected_property_status'] ?? '')) === 'available'): ?>
                    <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/portfolio_land_details.php?id=' . (int) $request['selected_property_id'])); ?>">Start New Request</a>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'submit_payment_proof');

    if ($action === 'send_inquiry') {
        $propertyId = (int) ($request['selected_property_id'] ?? 0);
        if (!validateFormToken($inquiryFormKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (single_buyer_create_portfolio_inquiry($pdo, (int) $buyer['id'], $requestId, $propertyId, (string) ($_POST['subject'] ?? ''), (string) ($_POST['message'] ?? ''), $errors)) {
            invalidateFormToken($inquiryFormKey);
            set_flash_message('success', 'Your message has been sent to HIG.');
            header('Location: ' . app_url('single_buyer/portfolio_payment.php?id=' . $requestId));
            exit;
        }
    } elseif (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } elseif (single_buyer_submit_full_payment($pdo, $request, $_FILES['payment_proof'] ?? [], $errors, (string) ($_POST['payment_note'] ?? ''))) {
        invalidateFormToken($formKey);
        set_flash_message('success', 'Your payment proof has been submitted. HIG will review it and get back to you.');
        header('Location: ' . app_url('single_buyer/portfolio_payment.php?id=' . $requestId));
        exit;
    }
}

$request = single_buyer_get_request($pdo, $requestId, (int) $buyer['id']);
$documents = single_buyer_get_documents($pdo, $requestId, (int) $buyer['id']);
$paymentProof = single_buyer_latest_full_payment_proof($documents);
$paymentStatus = (string) ($request['full_payment_status'] ?? 'pending');
$paymentAction = single_buyer_portfolio_payment_action($request, $paymentProof);
$requestCompleted = in_array((string) ($request['status'] ?? ''), ['documentation', 'allocation', 'completed'], true);
$propertySold = strtolower((string) ($request['selected_property_status'] ?? '')) === 'sold';
$paymentLocked = in_array($paymentAction, ['submitted', 'confirmed'], true) || $requestCompleted;
$paymentAmount = $request['full_payment_amount'] ?? $request['budget'] ?? $request['selected_property_price'] ?? null;
$reservationExpiresAt = (string) ($request['selected_property_reservation_expires_at'] ?? '');
$reservationEnabled = (int) ($request['selected_property_reservation_enabled'] ?? 1) === 1;
$reservationLost = !empty($request['selected_property_id'])
    && !$paymentLocked
    && (
        (int) ($request['selected_property_reserved_request_id'] ?? 0) > 0
            ? (int) ($request['selected_property_reserved_request_id'] ?? 0) !== $requestId
            : strtolower((string) ($request['selected_property_status'] ?? '')) === 'available'
    );
$reservationExpired = $reservationEnabled
    && $reservationExpiresAt !== ''
    && strtotime($reservationExpiresAt) < time()
    && !$paymentLocked;
$reservationExpired = $reservationExpired || $reservationLost || ($propertySold && !$paymentLocked);
$steps = [
    ['Review Land Details', 'Confirm the land, location, size, and investment amount.'],
    ['Make Payment', 'Use the payment details provided by HIG.'],
    ['Upload Payment Proof', 'Attach your receipt or payment confirmation for review.'],
    ['HIG Reviews Payment', 'Our team checks and confirms your submitted proof.'],
    ['Allocation & Documentation Begins', 'Once confirmed, allocation and documentation move forward.'],
];

require_once __DIR__ . '/includes/header.php';
?>

<?php foreach ($flashMessages as $flash): ?><div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div><?php endforeach; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Portfolio Payment</span>
        <h1><?php echo e((string) $request['selected_property_title']); ?></h1>
        <p>Review the selected land, follow the payment steps, and upload proof when ready.</p>
    </div>
    <div class="single-page-actions">
        <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#portfolioInquiryModal"><i class="bi bi-chat-dots"></i> Contact HIG About This Land</button>
        <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . $requestId)); ?>"><i class="bi bi-kanban"></i> View Tracker</a>
    </div>
</header>

<section class="single-land-payment-layout">
    <article class="single-panel single-payment-summary">
        <div class="single-section-head">
            <div>
                <span class="single-kicker">Investment Summary</span>
                <h2>Selected land</h2>
            </div>
            <span class="badge <?php echo e(single_buyer_status_badge_class((string) $request['status'])); ?>"><?php echo e(single_buyer_status_label((string) $request['status'])); ?></span>
        </div>
        <div class="single-payment-land">
            <?php if (!empty($request['selected_property_image'])): ?>
                <img src="<?php echo e(app_url((string) $request['selected_property_image'])); ?>" alt="<?php echo e((string) $request['selected_property_title']); ?>">
            <?php else: ?>
                <span><i class="bi bi-map"></i></span>
            <?php endif; ?>
            <div>
                <h3><?php echo e((string) $request['selected_property_title']); ?></h3>
                <p><i class="bi bi-geo-alt"></i> <?php echo e(single_buyer_request_location($request)); ?></p>
                <small><?php echo e((string) (($request['land_size'] ?? '') ?: 'Land size to be confirmed')); ?></small>
            </div>
        </div>
        <div class="single-payment-facts">
            <div><span>Location</span><strong><?php echo e(single_buyer_request_location($request)); ?></strong></div>
            <div><span>Land Size</span><strong><?php echo e((string) (($request['land_size'] ?? '') ?: 'Size on request')); ?></strong></div>
            <div><span>Request Status</span><strong><?php echo e(single_buyer_status_label((string) $request['status'])); ?></strong></div>
            <div><span>Payment Status</span><strong><?php echo e(single_buyer_full_payment_status_label_for_request($request)); ?></strong></div>
        </div>
        <div class="single-payment-amount">
            <span>Full Property Payment</span>
            <strong><?php echo e(single_buyer_format_money($paymentAmount)); ?></strong>
        </div>
    </article>

    <aside class="single-panel single-payment-instructions">
        <?php render_single_buyer_payment_details($pdo); ?>

        <?php if ($paymentAction === 'submitted'): ?>
            <div class="alert alert-info">
                <strong>Payment Submitted.</strong> HIG is reviewing your full property payment proof. You will be notified once it is confirmed.
            </div>
        <?php elseif ($paymentAction === 'confirmed'): ?>
            <div class="alert alert-success">
                <strong>Payment Confirmed.</strong> Documentation can continue.
            </div>
        <?php endif; ?>

        <?php if ($paymentProof): ?>
            <div class="alert alert-info">
                Payment proof uploaded on <?php echo e(date('M j, Y', strtotime((string) $paymentProof['created_at']))); ?>.
                <a href="<?php echo e(app_url((string) $paymentProof['file_path'])); ?>" target="_blank" rel="noopener">Open proof</a>
            </div>
        <?php endif; ?>

        <?php if ($reservationExpired): ?>
            <div class="alert alert-danger"><?php echo $propertySold ? 'This property is no longer available.' : 'Your reservation has expired.'; ?></div>
            <a class="btn btn-primary w-100" href="<?php echo e(app_url('single_buyer/portfolio_investment.php')); ?>">Browse Available Properties</a>
        <?php else: ?>
            <div class="alert alert-warning">
                <?php if ($reservationEnabled && $reservationExpiresAt !== ''): ?>
                    This property is reserved for you until:<br>
                    <strong><?php echo e(date('M j, Y g:i A', strtotime($reservationExpiresAt))); ?></strong>
                <?php else: ?>
                    This property is reserved for you while HIG reviews your purchase.
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!$reservationExpired && (!$paymentLocked || $paymentAction === 'rejected')): ?>
            <form method="post" enctype="multipart/form-data" action="<?php echo e(app_url('single_buyer/portfolio_payment.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                <input type="hidden" name="action" value="submit_payment_proof">
                <?php echo form_token_input($formKey); ?>
                <label class="form-label" for="payment_proof">Upload Payment Proof</label>
                <input class="form-control mb-3" id="payment_proof" type="file" name="payment_proof" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                <label class="form-label" for="payment_note">Payment note or reference <span class="single-muted">(optional)</span></label>
                <input class="form-control mb-3" id="payment_note" name="payment_note" maxlength="190" placeholder="Transfer reference, teller number, or note">
                <small class="single-help mb-3">Accepted files: PDF, JPG, JPEG, PNG, WEBP. Maximum size: 5MB.</small>
                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-upload"></i> Upload Payment Proof</button>
            </form>
        <?php elseif (!$reservationExpired): ?>
            <p class="single-muted mb-0"><?php echo $paymentAction === 'confirmed' ? 'Your payment has been confirmed. Documentation can continue.' : 'HIG is reviewing your payment proof. You will be notified once it is confirmed.'; ?></p>
        <?php endif; ?>
    </aside>
</section>

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Payment Journey</span>
            <h2>Next steps</h2>
        </div>
    </div>
    <div class="single-payment-step-grid">
        <?php foreach ($steps as $index => [$title, $text]): ?>
            <article class="single-payment-step">
                <span><?php echo $index + 1; ?></span>
                <h3><?php echo e($title); ?></h3>
                <p><?php echo e($text); ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<div class="modal fade" id="portfolioInquiryModal" tabindex="-1" aria-labelledby="portfolioInquiryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content single-contact-modal">
            <form method="post" action="<?php echo e(app_url('single_buyer/portfolio_payment.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                <div class="modal-header">
                    <div>
                        <span class="single-kicker">Land Inquiry</span>
                        <h2 class="modal-title" id="portfolioInquiryModalLabel">Contact HIG About This Land</h2>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="single-muted">Need more information or want to discuss this land? Send HIG a message.</p>
                    <input type="hidden" name="action" value="send_inquiry">
                    <?php echo form_token_input($inquiryFormKey); ?>
                    <label class="form-label" for="subject">Subject</label>
                    <input class="form-control mb-3" id="subject" name="subject" maxlength="190" value="Payment question about <?php echo e((string) $request['selected_property_title']); ?>" required>
                    <label class="form-label" for="message">Message</label>
                    <textarea class="form-control" id="message" name="message" rows="5" required></textarea>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" type="submit">Send Message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
