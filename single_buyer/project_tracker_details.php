<?php
$page_title = 'Tracker Details';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$requestId = (int) ($_GET['id'] ?? 0);
$request = $requestId > 0 ? single_buyer_get_request($pdo, $requestId, (int) $buyer['id']) : null;

if (!$request) {
    http_response_code(404);
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-exclamation-circle"></i>
            <h2>Tracker not found</h2>
            <p class="single-muted">We could not find this project tracker in your account.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/project_tracker.php')); ?>">Back to Project Tracker</a>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$consultationAction = single_buyer_consultation_fee_action($request);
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
$documents = single_buyer_get_documents($pdo, $requestId, (int) $buyer['id']);
$agreement = single_buyer_get_agreement($pdo, $requestId, (int) $buyer['id']);
$requiresAgreement = single_buyer_requires_agreement($request);
$agreementStatus = single_buyer_agreement_status_for_request($request, $agreement);
$agreementGateActive = !$requestInactive
    && $requiresAgreement
    && single_buyer_consultation_ready_for_agreement($request)
    && single_buyer_payment_confirmed_for_agreement($request)
    && $agreementStatus !== 'confirmed';
$agreementCopy = $agreementGateActive ? single_buyer_agreement_gate_copy($agreementStatus) : null;
$requestWorkflowState = array_merge($request, ['agreement_status' => $agreementStatus]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $stageId = (int) ($_POST['stage_id'] ?? 0);
    $errors = [];

    if ($requestInactive) {
        $_SESSION['single_buyer_tracker_errors'] = ['This request is no longer active.'];
        header('Location: ' . app_url('single_buyer/project_tracker_details.php?id=' . $requestId));
        exit;
    }

    if ($action === 'send_portfolio_inquiry') {
        $formKey = 'buyer_portfolio_inquiry_' . $requestId;
        $propertyId = (int) ($request['selected_property_id'] ?? 0);

        if ((string) ($request['request_type'] ?? '') !== 'portfolio_investment') {
            $errors[] = 'This action is only available for portfolio investments.';
        } elseif (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (single_buyer_create_portfolio_inquiry($pdo, (int) $buyer['id'], $requestId, $propertyId, (string) ($_POST['subject'] ?? ''), (string) ($_POST['message'] ?? ''), $errors)) {
            invalidateFormToken($formKey);
            $_SESSION['single_buyer_tracker_success'] = 'Your message has been sent to HIG.';
            header('Location: ' . app_url('single_buyer/project_tracker_details.php?id=' . $requestId . '&inquiry_sent=1'));
            exit;
        }

        $_SESSION['single_buyer_tracker_errors'] = $errors !== [] ? $errors : ['We could not send that message. Please try again.'];
        header('Location: ' . app_url('single_buyer/project_tracker_details.php?id=' . $requestId . '&action_error=1'));
        exit;
    }

    if ($action === 'upload_signed_agreement') {
        $formKey = 'buyer_upload_signed_agreement_' . $requestId;

        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (single_buyer_submit_signed_agreement($pdo, $request, $_FILES['signed_agreement'] ?? [], $errors)) {
            invalidateFormToken($formKey);
            $_SESSION['single_buyer_tracker_success'] = 'Your signed agreement has been submitted. HIG will review it shortly.';
            header('Location: ' . app_url('single_buyer/project_tracker_details.php?id=' . $requestId . '&agreement_submitted=1'));
            exit;
        }

        $_SESSION['single_buyer_tracker_errors'] = $errors !== [] ? $errors : ['We could not upload the signed agreement. Please try again.'];
        header('Location: ' . app_url('single_buyer/project_tracker_details.php?id=' . $requestId . '&action_error=1'));
        exit;
    }

    $stage = $stageId > 0 ? single_buyer_get_stage($pdo, $requestId, $stageId) : null;
    $formKey = 'buyer_stage_' . $action . '_' . $requestId . '_' . $stageId;

    if (!$stage) {
        $errors[] = 'Select a valid project stage.';
    } elseif (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } elseif ($action === 'submit_stage_payment') {
        if (single_buyer_submit_stage_payment($pdo, $request, $stageId, $_FILES['stage_payment_proof'] ?? [], $errors)) {
            invalidateFormToken($formKey);
            $_SESSION['single_buyer_tracker_success'] = 'Payment proof uploaded. HIG will review it shortly.';
            header('Location: ' . app_url('single_buyer/project_tracker_details.php?id=' . $requestId . '&payment_submitted=1'));
            exit;
        }
    } elseif ($action === 'approve_stage') {
        if (empty($_POST['review_confirmed'])) {
            $errors[] = 'Please confirm that you have reviewed this stage.';
        } elseif (single_buyer_approve_stage_by_buyer($pdo, $request, $stageId)) {
            invalidateFormToken($formKey);
            $_SESSION['single_buyer_tracker_success'] = 'Stage approved. Thank you for reviewing it.';
            header('Location: ' . app_url('single_buyer/project_tracker_details.php?id=' . $requestId . '&stage_approved=1'));
            exit;
        } else {
            $errors[] = 'This stage cannot be approved right now.';
        }
    } elseif ($action === 'request_clarification') {
        $note = trim((string) ($_POST['buyer_review_note'] ?? ''));
        if ($note === '') {
            $errors[] = 'Tell HIG what needs clarification.';
        } elseif (single_buyer_request_stage_clarification($pdo, $request, $stageId, $note)) {
            invalidateFormToken($formKey);
            $_SESSION['single_buyer_tracker_success'] = 'Your clarification request has been sent to HIG.';
            header('Location: ' . app_url('single_buyer/project_tracker_details.php?id=' . $requestId . '&clarification_requested=1'));
            exit;
        } else {
            $errors[] = 'Clarification could not be sent right now.';
        }
    }

    $_SESSION['single_buyer_tracker_errors'] = $errors !== [] ? $errors : ['We could not complete that action. Please try again.'];
    header('Location: ' . app_url('single_buyer/project_tracker_details.php?id=' . $requestId . '&action_error=1'));
    exit;
}

$formErrors = $_SESSION['single_buyer_tracker_errors'] ?? [];
$formSuccess = (string) ($_SESSION['single_buyer_tracker_success'] ?? '');
unset($_SESSION['single_buyer_tracker_errors'], $_SESSION['single_buyer_tracker_success']);

if (!$requestInactive && !$agreementGateActive) {
    single_buyer_sync_project_stages($pdo, $request);
}
$stages = single_buyer_get_request_stages($pdo, $requestId);
$governmentApprovalGate = single_buyer_get_government_approval_gate($pdo, $requestId);
$governmentApprovalPending = $governmentApprovalGate && (string) ($governmentApprovalGate['status'] ?? '') === 'pending';
$governmentApprovalApproved = $governmentApprovalGate && (string) ($governmentApprovalGate['status'] ?? '') === 'approved';
$portfolioPaymentProof = single_buyer_latest_full_payment_proof($documents);
$portfolioPaymentAction = (string) ($request['request_type'] ?? '') === 'portfolio_investment'
    ? single_buyer_portfolio_payment_action($request, $portfolioPaymentProof)
    : '';
$usesFullPayment = single_buyer_request_uses_full_payment($request);
$isPortfolioInvestment = (string) ($request['request_type'] ?? '') === 'portfolio_investment';
$fullPaymentStatus = (string) ($request['full_payment_status'] ?? 'pending');
$showFullPaymentAction = !$requestInactive && !$isPortfolioInvestment && $usesFullPayment && in_array($fullPaymentStatus, ['pending', 'quote_sent', 'payment_submitted', 'rejected'], true);
$showPortfolioPaymentAction = !$requestInactive && $isPortfolioInvestment && in_array($portfolioPaymentAction, ['pending', 'submitted', 'rejected'], true);
$showConsultationPaymentAction = !$requestInactive && !$usesFullPayment && in_array($consultationAction, ['required', 'submitted'], true);
$showAgreementAction = $agreementGateActive && $agreement && in_array($agreementStatus, ['awaiting_buyer_signature', 'rejected', 'signed_submitted'], true);
$showAgreementPending = $agreementGateActive && !$agreement;
$stageUpdates = single_buyer_get_stage_updates($pdo, $requestId);
$updatesByStage = [];
foreach ($stageUpdates as $update) {
    $updatesByStage[(int) $update['stage_id']][] = $update;
}
$progress = single_buyer_payment_blocks_project($requestWorkflowState) ? 0 : single_buyer_stage_progress($stages, (string) $request['request_type']);
$activeStage = null;
$nextStage = null;

if (($consultationAction === 'none' || $consultationAction === 'paid') && !$agreementGateActive) {
    foreach ($stages as $stage) {
        if (in_array((string) ($stage['status'] ?? ''), ['active', 'pending_payment'], true)) {
            $activeStage = $stage;
            break;
        }
    }
}

if ($activeStage) {
    foreach ($stages as $stage) {
        if ((int) $stage['stage_order'] > (int) $activeStage['stage_order'] && in_array((string) ($stage['status'] ?? ''), ['pending_payment', 'pending'], true)) {
            $nextStage = $stage;
            break;
        }
    }
} else {
    foreach ($stages as $stage) {
        if (in_array((string) ($stage['status'] ?? ''), ['pending_payment', 'pending'], true)) {
            $nextStage = $stage;
            break;
        }
    }
}

$adminNotes = array_values(array_filter($stages, fn($stage) => trim((string) ($stage['admin_note'] ?? '')) !== ''));
$stageActionsAllowed = !single_buyer_payment_blocks_project($requestWorkflowState);
$paymentSetupStages = $stageActionsAllowed ? array_values(array_filter($stages, fn($stage) => single_buyer_stage_can_have_payment($stage) && ($stage['status'] ?? '') === 'pending_payment' && in_array((string) ($stage['stage_payment_status'] ?? ''), ['not_configured', 'pending'], true) && (float) ($stage['stage_amount'] ?? 0) <= 0)) : [];
$paymentRequiredStages = $stageActionsAllowed ? array_values(array_filter($stages, fn($stage) => single_buyer_stage_can_have_payment($stage) && ($stage['status'] ?? '') === 'pending_payment' && in_array((string) ($stage['stage_payment_status'] ?? ''), ['pending', 'rejected'], true) && (float) ($stage['stage_amount'] ?? 0) > 0)) : [];
$noPaymentStages = $stageActionsAllowed ? array_values(array_filter($stages, fn($stage) => single_buyer_stage_can_have_payment($stage) && !single_buyer_stage_payment_required($stage) && ($stage['status'] ?? '') === 'active' && ($stage['stage_payment_status'] ?? '') === 'not_required')) : [];
$reviewStages = $stageActionsAllowed ? array_values(array_filter($stages, fn($stage) => ($stage['status'] ?? '') === 'awaiting_buyer_review' && ($stage['buyer_review_status'] ?? 'waiting') === 'waiting')) : [];
$clarificationStages = $stageActionsAllowed ? array_values(array_filter($stages, fn($stage) => ($stage['status'] ?? '') === 'awaiting_buyer_review' && ($stage['buyer_review_status'] ?? '') === 'clarification_requested')) : [];
$nextStepMessage = $stages === []
    ? 'Your project timeline will appear once HIG reviews your request.'
    : 'HIG will share the next update here as your project moves forward.';

if ($activeStage && ($activeStage['status'] ?? '') === 'pending_payment') {
    $nextStepMessage = (float) ($activeStage['stage_amount'] ?? 0) > 0
        ? 'Payment is required before HIG begins ' . (string) $activeStage['stage_name'] . '.'
        : 'HIG is preparing the payment details for ' . (string) $activeStage['stage_name'] . '.';
} elseif ($activeStage) {
    $nextStepMessage = !empty($activeStage['admin_note'])
        ? (string) $activeStage['admin_note']
        : 'HIG is working on ' . (string) $activeStage['stage_name'] . '.';
} elseif ($progress >= 100) {
    $nextStepMessage = 'Your project timeline is complete.';
}

if ($consultationAction === 'required') {
    $nextStepMessage = 'Upload your consultation payment proof so HIG can review your request and begin the next step.';
} elseif ($consultationAction === 'submitted') {
    $nextStepMessage = 'HIG is reviewing your consultation payment.';
}

if ($usesFullPayment && $fullPaymentStatus !== 'payment_confirmed') {
    $nextStepMessage = $isPortfolioInvestment
        ? ($fullPaymentStatus === 'payment_submitted'
            ? 'HIG is reviewing your full property payment.'
            : 'Make your full property payment so documentation can continue.')
        : match ($fullPaymentStatus) {
            'pending' => 'HIG is preparing your full payment cost.',
            'payment_submitted' => 'HIG is reviewing your full payment.',
            default => 'Your full payment quote is ready. Upload payment proof after making payment.',
        };
}

if ($agreementGateActive && $agreementCopy) {
    $nextStepMessage = $agreementCopy['message'];
}

if ($governmentApprovalPending) {
    $nextStepMessage = 'HIG is processing the required approval for your design. Construction will begin once approval is received.';
}

if ($requestInactive) {
    $nextStepMessage = 'This request could not continue. You can start a new request for this property if it is still available.';
}

function single_buyer_stage_update_files_for_stage(array $updates): array
{
    $files = [];
    foreach ($updates as $update) {
        foreach (($update['files'] ?? []) as $file) {
            $files[] = $file;
        }
    }
    return $files;
}

function render_single_stage_update_files(array $files, string $context = 'timeline'): void
{
    if ($files === []) {
        return;
    }
    ?>
    <div class="single-stage-file-gallery <?php echo e('is-' . $context); ?>">
        <?php foreach ($files as $file): ?>
            <?php if (($file['file_type'] ?? '') === 'image'): ?>
                <button class="single-stage-image-link" type="button" data-stage-image-preview="<?php echo e(app_url((string) $file['file_path'])); ?>" data-stage-image-title="<?php echo e((string) (($file['original_name'] ?? '') ?: 'Stage photo')); ?>" aria-label="Preview stage image">
                    <img src="<?php echo e(app_url((string) $file['file_path'])); ?>" alt="<?php echo e((string) (($file['original_name'] ?? '') ?: 'Stage photo')); ?>">
                </button>
            <?php else: ?>
                <div class="single-stage-document-preview">
                    <i class="bi bi-file-earmark-pdf"></i>
                    <span><?php echo e((string) (($file['original_name'] ?? '') ?: 'Document')); ?></span>
                    <a class="btn btn-outline-primary btn-sm" href="<?php echo e(app_url((string) $file['file_path'])); ?>" target="_blank" rel="noopener">View Document</a>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php
}

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div>
        <span class="single-kicker"><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></span>
        <h1><?php echo e((string) $request['title']); ?></h1>
        <p><?php echo e(single_buyer_request_location($request)); ?><?php echo !empty($request['property_type']) ? ' - ' . e((string) $request['property_type']) : ''; ?></p>
    </div>
    <div class="single-page-actions">
        <?php if ((string) ($request['request_type'] ?? '') === 'portfolio_investment'): ?>
            <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#portfolioInquiryModal"><i class="bi bi-chat-dots"></i> Contact HIG About This Land</button>
        <?php endif; ?>
        <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/project_tracker.php')); ?>"><i class="bi bi-arrow-left"></i> Back to Project Tracker</a>
    </div>
</header>

<?php foreach ($formErrors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
<?php if ($formSuccess !== ''): ?><div class="alert alert-success"><?php echo e($formSuccess); ?></div><?php endif; ?>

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
<?php elseif ($showAgreementPending || $showAgreementAction || $showFullPaymentAction || $showPortfolioPaymentAction || $showConsultationPaymentAction || $governmentApprovalGate || $paymentSetupStages !== [] || $paymentRequiredStages !== [] || $noPaymentStages !== [] || $reviewStages !== [] || $clarificationStages !== []): ?>
    <section class="single-panel single-action-required-panel">
        <div class="single-section-head">
            <div>
                <span class="single-kicker">Action Required</span>
                <h2>Your next step</h2>
            </div>
        </div>
        <div class="single-action-card-grid">
            <?php if ($showAgreementPending && $agreementCopy): ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-file-earmark-text"></i></div>
                    <div>
                        <span class="badge <?php echo e(single_buyer_agreement_status_badge_class($agreementStatus)); ?>"><?php echo e(single_buyer_agreement_status_label($agreementStatus)); ?></span>
                        <h3><?php echo e((string) $agreementCopy['title']); ?></h3>
                        <p class="single-muted mb-0"><?php echo e((string) $agreementCopy['message']); ?></p>
                    </div>
                </article>
            <?php endif; ?>

            <?php if ($showAgreementAction): ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-file-earmark-text"></i></div>
                    <div>
                        <?php if ($agreementStatus === 'signed_submitted'): ?>
                            <span class="badge text-bg-info">Signed Copy Submitted</span>
                            <h3><?php echo e((string) $agreementCopy['title']); ?></h3>
                            <p class="single-muted mb-0"><?php echo e((string) $agreementCopy['message']); ?></p>
                        <?php else: ?>
                            <span class="badge <?php echo e(single_buyer_agreement_status_badge_class($agreementStatus)); ?>"><?php echo e($agreementStatus === 'rejected' ? 'Correction Required' : 'Agreement Ready'); ?></span>
                            <h3><?php echo e((string) $agreementCopy['title']); ?></h3>
                            <p><?php echo e((string) $agreementCopy['message']); ?></p>
                            <ol class="single-muted">
                                <li>Download Agreement</li>
                                <li>Sign Agreement</li>
                                <li>Upload Signed Copy</li>
                                <li>Wait for HIG Review</li>
                            </ol>
                            <strong class="d-block"><?php echo e((string) $agreement['agreement_title']); ?></strong>
                            <?php if (!empty($agreement['scope_summary'])): ?><small class="d-block single-muted">Scope: <?php echo e((string) $agreement['scope_summary']); ?></small><?php endif; ?>
                            <?php if (!empty($agreement['project_duration'])): ?><small class="d-block single-muted mb-2">Duration: <?php echo e((string) $agreement['project_duration']); ?></small><?php endif; ?>
                            <?php if (!empty($agreement['agreement_note'])): ?><p class="single-muted"><?php echo nl2br(e((string) $agreement['agreement_note'])); ?></p><?php endif; ?>
                            <?php if ($agreementStatus === 'rejected' && !empty($agreement['rejection_reason'])): ?><div class="alert alert-danger"><?php echo e((string) $agreement['rejection_reason']); ?></div><?php endif; ?>
                            <a class="btn btn-outline-primary mb-3" href="<?php echo e(app_url((string) $agreement['admin_file_path'])); ?>" target="_blank" rel="noopener">Download Agreement</a>
                            <form method="post" action="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . $requestId)); ?>" enctype="multipart/form-data" data-prevent-double-submit>
                                <input type="hidden" name="action" value="upload_signed_agreement">
                                <?php echo form_token_input('buyer_upload_signed_agreement_' . $requestId); ?>
                                <label class="form-label" for="tracker_signed_agreement">Upload Signed Agreement</label>
                                <input class="form-control mb-2" id="tracker_signed_agreement" type="file" name="signed_agreement" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required>
                                <small class="single-muted d-block mb-2">PDF, DOC, DOCX, JPG, JPEG, or PNG. Max 10MB.</small>
                                <button class="btn btn-primary" type="submit">Upload Signed Copy</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endif; ?>

            <?php if ($showFullPaymentAction): ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-wallet2"></i></div>
                    <div>
                        <?php if ($fullPaymentStatus === 'pending'): ?>
                            <span class="badge text-bg-warning">Full Payment Quote Pending</span>
                            <h3>Full Payment Quote Pending</h3>
                            <p class="single-muted mb-0">HIG is preparing your full payment cost.</p>
                        <?php elseif ($fullPaymentStatus === 'payment_submitted'): ?>
                            <span class="badge text-bg-info">Payment Submitted</span>
                            <h3>Payment Submitted</h3>
                            <p class="single-muted mb-0">HIG is reviewing your payment.</p>
                        <?php elseif ($fullPaymentStatus === 'rejected'): ?>
                            <span class="badge text-bg-danger">Payment Rejected</span>
                            <h3>Upload New Payment Proof</h3>
                            <p>Your full payment proof could not be confirmed. Please upload a new proof.</p>
                            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/full_payment.php?id=' . $requestId)); ?>">Upload New Proof</a>
                        <?php else: ?>
                            <span class="badge text-bg-primary">Full Payment Quote Ready</span>
                            <h3>Full Payment Quote Ready</h3>
                            <p>Your full payment amount is ready. Upload payment proof after making payment.</p>
                            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/full_payment.php?id=' . $requestId)); ?>">Complete Payment Now</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endif; ?>

            <?php if ($showPortfolioPaymentAction): ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-wallet2"></i></div>
                    <div>
                        <?php if ($portfolioPaymentAction === 'submitted'): ?>
                            <span class="badge text-bg-info">Payment Submitted</span>
                            <h3>Payment Submitted</h3>
                            <p class="single-muted mb-0">HIG is reviewing your payment proof. You will be notified once it is confirmed.</p>
                        <?php elseif ($portfolioPaymentAction === 'rejected'): ?>
                            <span class="badge text-bg-danger">Payment Needs Attention</span>
                            <h3>Payment Needs Attention</h3>
                            <p>Your payment proof could not be confirmed. Please review the note and upload a new proof.</p>
                            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/portfolio_payment.php?id=' . $requestId)); ?>">Upload New Proof</a>
                        <?php else: ?>
                            <span class="badge text-bg-warning">Payment Required</span>
                            <h3>Payment Required</h3>
                            <p>Complete your payment to continue with this land investment.</p>
                            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/portfolio_payment.php?id=' . $requestId)); ?>">Make Payment</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endif; ?>

            <?php if ($showConsultationPaymentAction): ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-wallet2"></i></div>
                    <div>
                        <?php if ($consultationAction === 'submitted'): ?>
                            <span class="badge text-bg-info">Payment Submitted</span>
                            <h3>Payment Submitted</h3>
                            <p class="single-muted mb-0">HIG is reviewing your consultation payment.</p>
                        <?php else: ?>
                            <span class="badge text-bg-warning">Consultation Fee Required</span>
                            <h3>Consultation Fee Required</h3>
                            <p>Please upload your payment proof so HIG can review your request and begin the next step.</p>
                            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/pay_consultation_fee.php?id=' . $requestId)); ?>">Pay Consultation Fee</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endif; ?>

            <?php if ($governmentApprovalPending): ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-bank"></i></div>
                    <div>
                        <span class="badge text-bg-warning">Government Approval Required</span>
                        <h3>Government Approval Required</h3>
                        <p class="single-muted mb-0">Your design has been approved. HIG will now process the required government approval before construction begins. You will be notified once approval is received.</p>
                    </div>
                </article>
            <?php elseif ($governmentApprovalApproved): ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-patch-check"></i></div>
                    <div>
                        <span class="badge text-bg-success">Government Approval Received</span>
                        <h3>Government Approval Received</h3>
                        <?php if (!empty($governmentApprovalGate['approval_reference'])): ?><p class="single-muted mb-1"><strong>Reference:</strong> <?php echo e((string) $governmentApprovalGate['approval_reference']); ?></p><?php endif; ?>
                        <?php if (!empty($governmentApprovalGate['approved_at'])): ?><p class="single-muted mb-1"><strong>Approval date:</strong> <?php echo e(date('M j, Y', strtotime((string) $governmentApprovalGate['approved_at']))); ?></p><?php endif; ?>
                        <?php if (!empty($governmentApprovalGate['approval_note'])): ?><p class="single-muted mb-2"><?php echo e((string) $governmentApprovalGate['approval_note']); ?></p><?php endif; ?>
                        <?php if (!empty($governmentApprovalGate['approval_file_path'])): ?><a class="btn btn-outline-primary btn-sm" href="<?php echo e(app_url((string) $governmentApprovalGate['approval_file_path'])); ?>" target="_blank" rel="noopener">View Approval Document</a><?php endif; ?>
                    </div>
                </article>
            <?php endif; ?>

            <?php foreach ($paymentSetupStages as $stage): ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-hourglass-split"></i></div>
                    <div>
                        <span class="badge text-bg-info">Payment Setup</span>
                        <h3>Payment setup in progress</h3>
                        <p class="single-muted mb-0">HIG is preparing the payment details for this stage.</p>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php foreach ($paymentRequiredStages as $stage): ?>
                <?php
                $stageId = (int) $stage['id'];
                $isTurnkeyLandPayment = (string) ($request['request_type'] ?? '') === 'turnkey_existing_land' && (string) ($stage['stage_name'] ?? '') === 'Land Payment';
                ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-wallet2"></i></div>
                    <div>
                        <span class="badge <?php echo ($stage['stage_payment_status'] ?? '') === 'rejected' ? 'text-bg-danger' : 'text-bg-warning'; ?>"><?php echo ($stage['stage_payment_status'] ?? '') === 'rejected' ? 'Payment Rejected' : 'Payment Required'; ?></span>
                        <h3><?php echo ($stage['stage_payment_status'] ?? '') === 'rejected' ? 'Upload New Payment Proof' : ($isTurnkeyLandPayment ? 'Payment Required' : 'Stage Payment Required'); ?></h3>
                        <p class="single-muted mb-2"><?php echo e((string) $stage['stage_name']); ?></p>
                        <div class="single-stage-payment-amount" title="<?php echo e(single_buyer_format_money($stage['stage_amount'] ?? 0)); ?>"><?php echo e(format_money_short($stage['stage_amount'] ?? 0)); ?></div>
                        <?php $paymentNote = (string) (($stage['payment_note'] ?? '') ?: ($stage['stage_payment_description'] ?? '')); ?>
                        <?php if ($paymentNote !== ''): ?><p><?php echo e($paymentNote); ?></p><?php endif; ?>
                        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#stagePaymentModal_<?php echo $stageId; ?>"><?php echo $isTurnkeyLandPayment ? 'Make Land Payment' : 'Upload Payment Proof'; ?></button>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php foreach ($noPaymentStages as $stage): ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-check2-circle"></i></div>
                    <div>
                        <span class="badge text-bg-success">No Payment Required</span>
                        <h3><?php echo e((string) $stage['stage_name']); ?></h3>
                        <p class="single-muted mb-0">Stage is now in progress.</p>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php foreach ($reviewStages as $stage): ?>
                <?php
                $stageId = (int) $stage['id'];
                $stageUpdateRows = $updatesByStage[$stageId] ?? [];
                $latestUpdate = $stageUpdateRows[0] ?? null;
                $stageFiles = single_buyer_stage_update_files_for_stage($stageUpdateRows);
                ?>
                <article class="single-stage-action-card single-stage-review-card">
                    <div class="single-stage-action-icon"><i class="bi bi-patch-check"></i></div>
                    <div>
                        <span class="badge <?php echo e(single_buyer_stage_workflow_badge_class($stage)); ?>"><?php echo e(single_buyer_stage_workflow_label($stage)); ?></span>
                        <h3>Stage Ready for Your Review</h3>
                        <p>Please review the updates, photos, and documents uploaded by HIG before approving this stage.</p>
                        <div class="single-stage-review-meta">
                            <span><strong>Stage</strong><?php echo e((string) $stage['stage_name']); ?></span>
                            <span><strong>Date sent for review</strong><?php echo !empty($stage['admin_sent_for_review_at']) ? e(date('M j, Y g:ia', strtotime((string) $stage['admin_sent_for_review_at']))) : 'Date not recorded'; ?></span>
                            <span><strong>Latest updates</strong><?php echo count($stageUpdateRows); ?> update<?php echo count($stageUpdateRows) === 1 ? '' : 's'; ?>, <?php echo count($stageFiles); ?> file<?php echo count($stageFiles) === 1 ? '' : 's'; ?></span>
                        </div>
                        <?php if (!empty($stage['admin_note']) || $latestUpdate): ?>
                            <div class="single-stage-review-summary">
                                <strong>Admin summary</strong>
                                <p><?php echo e((string) (($stage['admin_note'] ?? '') ?: ($latestUpdate['update_note'] ?? $latestUpdate['update_title'] ?? 'HIG has uploaded updates for your review.'))); ?></p>
                            </div>
                        <?php endif; ?>
                        <div class="single-stage-review-actions">
                            <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#reviewUpdatesModal_<?php echo $stageId; ?>">Review Updates</button>
                            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#approveStageModal_<?php echo $stageId; ?>">Approve Stage</button>
                            <button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#clarificationModal_<?php echo $stageId; ?>">Request Clarification</button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php foreach ($clarificationStages as $stage): ?>
                <?php $stageId = (int) $stage['id']; ?>
                <article class="single-stage-action-card">
                    <div class="single-stage-action-icon"><i class="bi bi-chat-left-text"></i></div>
                    <div>
                        <span class="badge text-bg-danger">Clarification Needed</span>
                        <h3><?php echo e((string) $stage['stage_name']); ?></h3>
                        <p class="single-muted">HIG will use your note to clarify this stage.</p>
                        <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#stageCollapse_<?php echo $stageId; ?>">View Admin Response</button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<section class="single-kpi-grid">
    <article class="single-kpi-card"><i class="bi bi-clock-history"></i><span>Status</span><strong><?php echo e(single_buyer_status_label((string) $request['status'])); ?></strong><small>Current request status</small></article>
    <article class="single-kpi-card"><i class="bi bi-wallet2"></i><span>Consultation Fee</span><strong><?php echo e(single_buyer_consultation_fee_status_label((string) ($request['consultation_fee_status'] ?? 'pending'))); ?></strong><small>Payment status</small></article>
    <article class="single-kpi-card"><i class="bi bi-flag"></i><span>Current Stage</span><strong><?php echo e($governmentApprovalPending ? 'Government Approval Required' : ($agreementGateActive && $agreementCopy ? (string) $agreementCopy['title'] : match ($consultationAction) {
        'required' => 'Consultation Fee Required',
        'submitted' => 'Payment Submitted',
        default => $stages === [] ? 'Pending' : (string) ($activeStage['stage_name'] ?? 'Awaiting next stage'),
    })); ?></strong><small><?php echo e($governmentApprovalPending ? 'Waiting for approval' : ($agreementGateActive ? single_buyer_agreement_status_label($agreementStatus) : match ($consultationAction) {
        'required' => 'Upload Payment Proof',
        'submitted' => 'HIG Review',
        'paid' => 'Consultation Paid',
        default => $activeStage ? single_buyer_stage_workflow_label($activeStage) : 'Project movement',
    })); ?></small></article>
    <article class="single-kpi-card"><i class="bi bi-graph-up-arrow"></i><span>Progress</span><strong><?php echo (int) $progress; ?>%</strong><small>Completed stages</small></article>
</section>

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Project Summary</span>
            <h2>Tracker overview</h2>
        </div>
    </div>
    <div class="single-detail-grid">
        <div class="single-form-section"><h2>Request Type</h2><p class="mb-0"><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></p></div>
        <div class="single-form-section"><h2>Location</h2><p class="mb-0"><?php echo e(single_buyer_request_location($request)); ?></p></div>
        <div class="single-form-section"><h2>What You Want</h2><p class="mb-0"><?php echo e((string) ($request['property_type'] ?: 'To be discussed')); ?></p></div>
        <div class="single-form-section"><h2>Next Stage</h2><p class="mb-0"><?php echo e($governmentApprovalPending ? 'Construction: Starts after approval' : ($agreementGateActive && $agreementCopy ? (string) $agreementCopy['title'] : ($stages === [] ? 'Timeline pending' : (string) ($nextStage['stage_name'] ?? 'No pending stage')))); ?></p></div>
        <div class="single-form-section single-form-wide"><h2>Next Step</h2><p class="mb-0"><?php echo e($nextStepMessage); ?></p></div>
        <div class="single-form-section single-form-wide">
            <h2>Progress</h2>
            <div class="single-project-progress mb-0">
                <div><strong><?php echo (int) $progress; ?>% Complete</strong><span><?php echo count(array_filter($stages, fn($stage) => ($stage['status'] ?? '') === 'completed')); ?> of <?php echo count($stages); ?> stages</span></div>
                <div class="single-progress-track"><div style="width: <?php echo (int) $progress; ?>%"></div></div>
            </div>
        </div>
    </div>
</section>

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Timeline</span>
            <h2>Full project timeline</h2>
        </div>
    </div>

    <?php if ($stages === []): ?>
        <div class="single-empty-state">
            <i class="bi bi-hourglass-split"></i>
            <h2>Your project timeline will appear once HIG reviews your request.</h2>
            <p class="single-muted">You can check back here after HIG updates your project.</p>
        </div>
    <?php else: ?>
        <div class="single-stage-accordion accordion" id="singleStageAccordion">
            <?php foreach ($stages as $stage): ?>
                <?php
                $stageId = (int) $stage['id'];
                $stageStatus = (string) ($stage['status'] ?? 'pending');
                $stageUpdateRows = $updatesByStage[$stageId] ?? [];
                $visibleUpdates = array_slice($stageUpdateRows, 0, 3);
                $hiddenUpdates = array_slice($stageUpdateRows, 3);
                $collapseId = 'stageCollapse_' . $stageId;
                $headingId = 'stageHeading_' . $stageId;
                $extraUpdatesId = 'stageExtraUpdates_' . $stageId;
                $isOpen = in_array($stageStatus, ['active', 'awaiting_buyer_review', 'pending_payment'], true) || (single_buyer_stage_can_have_payment($stage) && in_array(($stage['stage_payment_status'] ?? ''), ['pending', 'payment_submitted'], true));
                ?>
                <article class="single-stage-accordion-item <?php echo e(single_buyer_stage_badge_class($stageStatus)); ?>">
                    <h3 class="single-stage-accordion-heading" id="<?php echo e($headingId); ?>">
                        <button class="single-stage-accordion-button <?php echo $isOpen ? '' : 'collapsed'; ?>" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo e($collapseId); ?>" aria-expanded="<?php echo $isOpen ? 'true' : 'false'; ?>" aria-controls="<?php echo e($collapseId); ?>">
                            <span class="single-stage-title-group">
                                <strong><?php echo e((string) $stage['stage_name']); ?></strong>
                                <small>
                                    <?php if (!empty($stage['completed_at'])): ?>
                                        Completed <?php echo e(date('M j, Y', strtotime((string) $stage['completed_at']))); ?>
                                    <?php else: ?>
                                        <?php echo e(single_buyer_stage_workflow_label($stage)); ?>
                                    <?php endif; ?>
                                </small>
                            </span>
                            <span class="single-stage-header-meta">
                                <span class="badge <?php echo e(single_buyer_stage_workflow_badge_class($stage)); ?>"><?php echo e(single_buyer_stage_workflow_label($stage)); ?></span>
                                <span class="single-stage-update-count"><?php echo count($stageUpdateRows); ?> update<?php echo count($stageUpdateRows) === 1 ? '' : 's'; ?></span>
                                <i class="bi bi-chevron-down"></i>
                            </span>
                        </button>
                    </h3>

                    <div id="<?php echo e($collapseId); ?>" class="accordion-collapse collapse <?php echo $isOpen ? 'show' : ''; ?>" aria-labelledby="<?php echo e($headingId); ?>">
                        <div class="single-stage-accordion-body">
                            <div class="single-stage-note-box">
                                <span>Stage Note</span>
                                <?php if ($stageStatus === 'pending_payment' && (string) ($stage['stage_payment_status'] ?? '') === 'not_configured'): ?>
                                    <p>Payment setup in progress. HIG is preparing the payment details for this stage.</p>
                                <?php elseif ($stageStatus === 'pending_payment'): ?>
                                    <p>Payment required before this stage can begin.</p>
                                <?php else: ?>
                                    <p><?php echo e((string) (($stage['admin_note'] ?? '') ?: 'No note has been added for this stage yet.')); ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="single-stage-updates-head">
                                <h4>Updates and Files</h4>
                                <small><?php echo count($stageUpdateRows); ?> item<?php echo count($stageUpdateRows) === 1 ? '' : 's'; ?></small>
                            </div>

                            <?php if ($stageUpdateRows === []): ?>
                                <div class="single-stage-empty-update">No update has been added for this stage yet.</div>
                            <?php else: ?>
                                <div class="single-stage-update-list">
                                    <?php foreach ($visibleUpdates as $update): ?>
                                        <article class="single-stage-update-card">
                                            <div class="single-stage-update-copy">
                                                <strong><?php echo e((string) $update['update_title']); ?></strong>
                                                <small><?php echo e(date('M j, Y', strtotime((string) $update['created_at']))); ?></small>
                                                <?php if (!empty($update['update_note'])): ?><p><?php echo e((string) $update['update_note']); ?></p><?php endif; ?>
                                            </div>
                                            <?php render_single_stage_update_files($update['files'] ?? []); ?>
                                        </article>
                                    <?php endforeach; ?>
                                </div>

                                <?php if ($hiddenUpdates !== []): ?>
                                    <div class="collapse" id="<?php echo e($extraUpdatesId); ?>">
                                        <div class="single-stage-update-list single-stage-update-list-extra">
                                            <?php foreach ($hiddenUpdates as $update): ?>
                                                <article class="single-stage-update-card">
                                                    <div class="single-stage-update-copy">
                                                        <strong><?php echo e((string) $update['update_title']); ?></strong>
                                                        <small><?php echo e(date('M j, Y', strtotime((string) $update['created_at']))); ?></small>
                                                        <?php if (!empty($update['update_note'])): ?><p><?php echo e((string) $update['update_note']); ?></p><?php endif; ?>
                                                    </div>
                                                    <?php render_single_stage_update_files($update['files'] ?? []); ?>
                                                </article>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <button class="btn btn-outline-primary btn-sm single-stage-view-all" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo e($extraUpdatesId); ?>" aria-expanded="false" aria-controls="<?php echo e($extraUpdatesId); ?>">
                                        View all updates
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
                <?php if ($governmentApprovalGate && single_buyer_stage_is_design_planning($stage)): ?>
                    <article class="single-stage-accordion-item <?php echo $governmentApprovalApproved ? 'is-completed' : 'is-active'; ?>">
                        <h3 class="single-stage-accordion-heading">
                            <button class="single-stage-accordion-button <?php echo $governmentApprovalPending ? '' : 'collapsed'; ?>" type="button" data-bs-toggle="collapse" data-bs-target="#governmentApprovalGate" aria-expanded="<?php echo $governmentApprovalPending ? 'true' : 'false'; ?>" aria-controls="governmentApprovalGate">
                                <span class="single-stage-title-group">
                                    <strong><?php echo $governmentApprovalApproved ? 'Government Approval Received' : 'Government Approval Required'; ?></strong>
                                    <small><?php echo $governmentApprovalApproved && !empty($governmentApprovalGate['approved_at']) ? e('Approved ' . date('M j, Y', strtotime((string) $governmentApprovalGate['approved_at']))) : 'Construction starts after approval'; ?></small>
                                </span>
                                <span class="single-stage-header-meta">
                                    <span class="badge <?php echo $governmentApprovalApproved ? 'text-bg-success' : 'text-bg-warning'; ?>"><?php echo $governmentApprovalApproved ? 'Approved' : 'Pending'; ?></span>
                                    <i class="bi bi-chevron-down"></i>
                                </span>
                            </button>
                        </h3>
                        <div id="governmentApprovalGate" class="accordion-collapse collapse <?php echo $governmentApprovalPending ? 'show' : ''; ?>">
                            <div class="single-stage-accordion-body">
                                <div class="single-stage-note-box">
                                    <span><?php echo $governmentApprovalApproved ? 'Approval Details' : 'Approval Gate'; ?></span>
                                    <?php if ($governmentApprovalPending): ?>
                                        <p>HIG is processing the required approval for your design. Construction will begin once approval is received.</p>
                                    <?php else: ?>
                                        <p>Government approval has been received. Construction can now proceed according to your project payment setup.</p>
                                    <?php endif; ?>
                                </div>
                                <?php if ($governmentApprovalApproved): ?>
                                    <div class="single-detail-grid">
                                        <?php if (!empty($governmentApprovalGate['approval_reference'])): ?><div class="single-form-section"><h2>Approval Reference</h2><p class="mb-0"><?php echo e((string) $governmentApprovalGate['approval_reference']); ?></p></div><?php endif; ?>
                                        <?php if (!empty($governmentApprovalGate['approved_at'])): ?><div class="single-form-section"><h2>Approval Date</h2><p class="mb-0"><?php echo e(date('M j, Y', strtotime((string) $governmentApprovalGate['approved_at']))); ?></p></div><?php endif; ?>
                                        <?php if (!empty($governmentApprovalGate['approval_note'])): ?><div class="single-form-section single-form-wide"><h2>Approval Note</h2><p class="mb-0"><?php echo e((string) $governmentApprovalGate['approval_note']); ?></p></div><?php endif; ?>
                                    </div>
                                    <?php if (!empty($governmentApprovalGate['approval_file_path'])): ?>
                                        <a class="btn btn-outline-primary btn-sm mt-3" href="<?php echo e(app_url((string) $governmentApprovalGate['approval_file_path'])); ?>" target="_blank" rel="noopener">View Approval Document</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($adminNotes !== []): ?>
    <section class="single-panel">
        <div class="single-section-head">
            <div>
                <span class="single-kicker">HIG Notes</span>
                <h2>Latest notes</h2>
            </div>
        </div>
        <div class="single-activity-list">
            <?php foreach ($adminNotes as $stage): ?>
                <div class="single-activity-item">
                    <i class="bi bi-chat-left-text"></i>
                    <div>
                        <strong><?php echo e((string) $stage['stage_name']); ?></strong>
                        <small><?php echo e((string) $stage['admin_note']); ?></small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($documents !== []): ?>
    <section class="single-panel">
        <div class="single-section-head">
            <div>
                <span class="single-kicker">Documents</span>
                <h2>Uploaded documents</h2>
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

<?php foreach ($paymentRequiredStages as $stage): ?>
    <?php
    $stageId = (int) $stage['id'];
    $isTurnkeyLandPayment = (string) ($request['request_type'] ?? '') === 'turnkey_existing_land' && (string) ($stage['stage_name'] ?? '') === 'Land Payment';
    ?>
    <div class="modal fade" id="stagePaymentModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . $requestId)); ?>" enctype="multipart/form-data" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5"><?php echo $isTurnkeyLandPayment ? 'Make Land Payment' : 'Upload Payment Proof'; ?></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="submit_stage_payment">
                        <?php echo form_token_input('buyer_stage_submit_stage_payment_' . $requestId . '_' . $stageId); ?>
                        <?php if ($isTurnkeyLandPayment): ?>
                            <div class="single-stage-note-box mb-3">
                                <span>Selected Land</span>
                                <p class="mb-1"><strong><?php echo e((string) (($request['selected_property_title'] ?? '') ?: 'Selected HIG land')); ?></strong></p>
                                <p class="mb-1"><?php echo e((string) (($request['selected_property_location'] ?? '') ?: single_buyer_request_location($request))); ?></p>
                                <p class="mb-1">Land size: <?php echo e((string) (($request['selected_property_size'] ?? '') ?: ($request['land_size'] ?? 'Size on request'))); ?></p>
                                <p class="mb-0">Full price: <?php echo e(single_buyer_format_money($stage['stage_amount'] ?? ($request['selected_property_price'] ?? 0))); ?></p>
                            </div>
                        <?php else: ?>
                            <p class="single-muted"><?php echo e((string) $stage['stage_name']); ?> - <?php echo e(single_buyer_format_money($stage['stage_amount'] ?? 0)); ?></p>
                        <?php endif; ?>
                        <?php render_single_buyer_payment_details($pdo); ?>
                        <label class="form-label" for="stage_payment_proof_<?php echo $stageId; ?>">Payment proof</label>
                        <input class="form-control" id="stage_payment_proof_<?php echo $stageId; ?>" type="file" name="stage_payment_proof" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit">Upload Payment Proof</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php foreach ($reviewStages as $stage): ?>
    <?php
    $stageId = (int) $stage['id'];
    $stageUpdateRows = $updatesByStage[$stageId] ?? [];
    ?>
    <div class="modal fade" id="reviewUpdatesModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Review Updates</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="single-stage-review-modal-head">
                        <span class="badge <?php echo e(single_buyer_stage_workflow_badge_class($stage)); ?>"><?php echo e(single_buyer_stage_workflow_label($stage)); ?></span>
                        <h3><?php echo e((string) $stage['stage_name']); ?></h3>
                        <p>Please review the updates, photos, and documents uploaded by HIG before approving this stage.</p>
                    </div>

                    <?php if ($stageUpdateRows === []): ?>
                        <div class="single-stage-empty-update">No update has been added for this stage yet.</div>
                    <?php else: ?>
                        <div class="single-stage-review-update-list">
                            <?php foreach ($stageUpdateRows as $update): ?>
                                <article class="single-stage-review-update">
                                    <div class="single-stage-update-copy">
                                        <strong><?php echo e((string) $update['update_title']); ?></strong>
                                        <small><?php echo e(date('M j, Y g:ia', strtotime((string) $update['created_at']))); ?></small>
                                        <?php if (!empty($update['update_note'])): ?><p><?php echo e((string) $update['update_note']); ?></p><?php endif; ?>
                                    </div>
                                    <?php render_single_stage_update_files($update['files'] ?? [], 'review'); ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button class="btn btn-primary" type="button" data-bs-target="#approveStageModal_<?php echo $stageId; ?>" data-bs-toggle="modal">Approve Stage</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="approveStageModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . $requestId)); ?>" data-stage-approve-form data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Approve This Stage?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="approve_stage">
                        <?php echo form_token_input('buyer_stage_approve_stage_' . $requestId . '_' . $stageId); ?>
                        <p>Please confirm that you have reviewed the updates and are satisfied with this stage.</p>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="review_confirmed" value="1" id="review_confirmed_<?php echo $stageId; ?>" data-stage-approve-checkbox>
                            <label class="form-check-label" for="review_confirmed_<?php echo $stageId; ?>">I have reviewed the stage updates and approve this stage.</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit" disabled data-stage-approve-submit>Approve Stage</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="clarificationModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Request Clarification</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="request_clarification">
                        <?php echo form_token_input('buyer_stage_request_clarification_' . $requestId . '_' . $stageId); ?>
                        <p>Tell HIG what you need more clarity on.</p>
                        <label class="form-label" for="buyer_review_note_<?php echo $stageId; ?>">Clarification note</label>
                        <textarea class="form-control" id="buyer_review_note_<?php echo $stageId; ?>" name="buyer_review_note" rows="5" required></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit">Send Request</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php if ((string) ($request['request_type'] ?? '') === 'portfolio_investment'): ?>
    <div class="modal fade" id="portfolioInquiryModal" tabindex="-1" aria-labelledby="portfolioInquiryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content single-contact-modal">
                <form method="post" action="<?php echo e(app_url('single_buyer/project_tracker_details.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <div>
                            <span class="single-kicker">Land Inquiry</span>
                            <h2 class="modal-title" id="portfolioInquiryModalLabel">Contact HIG About This Land</h2>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="single-muted">Need more information or want to discuss this land? Send HIG a message.</p>
                        <input type="hidden" name="action" value="send_portfolio_inquiry">
                        <?php echo form_token_input('buyer_portfolio_inquiry_' . $requestId); ?>
                        <label class="form-label" for="portfolio_subject">Subject</label>
                        <input class="form-control mb-3" id="portfolio_subject" name="subject" maxlength="190" value="Question about <?php echo e((string) (($request['selected_property_title'] ?? '') ?: 'this land')); ?>" required>
                        <label class="form-label" for="portfolio_message">Message</label>
                        <textarea class="form-control" id="portfolio_message" name="message" rows="5" required></textarea>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit">Send Message</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="modal fade" id="stageImagePreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content single-stage-lightbox">
            <div class="modal-header">
                <h2 class="modal-title fs-5" data-stage-image-preview-title>Stage photo</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <img src="" alt="Stage preview" data-stage-image-preview-img>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-stage-approve-form]').forEach(function (form) {
        var checkbox = form.querySelector('[data-stage-approve-checkbox]');
        var submit = form.querySelector('[data-stage-approve-submit]');

        if (!checkbox || !submit) {
            return;
        }

        checkbox.addEventListener('change', function () {
            submit.disabled = !checkbox.checked;
        });
    });

    var imageModalElement = document.getElementById('stageImagePreviewModal');
    var imageModal = imageModalElement && window.bootstrap ? new bootstrap.Modal(imageModalElement) : null;
    var imagePreview = imageModalElement ? imageModalElement.querySelector('[data-stage-image-preview-img]') : null;
    var imageTitle = imageModalElement ? imageModalElement.querySelector('[data-stage-image-preview-title]') : null;

    document.querySelectorAll('[data-stage-image-preview]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (!imageModal || !imagePreview) {
                window.open(button.dataset.stageImagePreview, '_blank', 'noopener');
                return;
            }

            imagePreview.src = button.dataset.stageImagePreview;
            imagePreview.alt = button.dataset.stageImageTitle || 'Stage preview';
            if (imageTitle) {
                imageTitle.textContent = button.dataset.stageImageTitle || 'Stage photo';
            }
            imageModal.show();
        });
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
