<?php
$page_title = 'Manage Project Stages';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}
require_once __DIR__ . '/../includes/single_buyer_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_single_buyer_schema($pdo);

$requestId = (int) ($_GET['id'] ?? $_POST['request_id'] ?? 0);
$request = $requestId > 0 ? single_buyer_get_request($pdo, $requestId) : null;
$errors = $_SESSION['stage_update_errors'] ?? [];
$success = (string) ($_SESSION['stage_update_success'] ?? '');
unset($_SESSION['stage_update_errors'], $_SESSION['stage_update_success']);

function single_buyer_stage_manager_redirect(int $requestId, array $query = []): void
{
    $query = array_merge(['id' => $requestId], $query);
    header('Location: ' . app_url('pages/single_buyer_project_stages.php?' . http_build_query($query)));
    exit;
}

function single_buyer_flash_success(string $message): void
{
    $_SESSION['stage_update_success'] = $message;
}

function single_buyer_flash_errors(array $messages): void
{
    $_SESSION['stage_update_errors'] = $messages;
}

function single_buyer_stage_update_form_token(int $stageId): string
{
    $_SESSION['stage_update_tokens'] ??= [];
    $_SESSION['stage_update_tokens'][$stageId] = bin2hex(random_bytes(24));

    return $_SESSION['stage_update_tokens'][$stageId];
}

function single_buyer_consume_stage_update_form_token(int $stageId, string $token): bool
{
    $storedToken = (string) ($_SESSION['stage_update_tokens'][$stageId] ?? '');

    if ($storedToken === '' || $token === '' || !hash_equals($storedToken, $token)) {
        return false;
    }

    unset($_SESSION['stage_update_tokens'][$stageId]);

    return true;
}

if (!$request) {
    http_response_code(404);
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="app-layout">
        <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
        <main class="main-content">
            <section class="dashboard-panel module-panel">
                <h1>Project not found</h1>
                <p class="text-muted">This single buyer request could not be found.</p>
                <a class="btn btn-primary" href="<?php echo e(app_url('pages/single_buyer_requests.php')); ?>">Back to Requests</a>
            </section>
        </main>
    </div>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$requestType = (string) ($request['request_type'] ?? '');
$paymentPlan = (string) ($request['payment_plan'] ?? '');
$usesFullPayment = isset($request['payment_plan']) && $request['payment_plan'] === 'full';
$isPortfolioInvestment = isset($request['request_type']) && $request['request_type'] === 'portfolio_investment';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $errors = [];
    $stageId = (int) ($_POST['stage_id'] ?? 0);
    $stage = $stageId > 0 ? single_buyer_get_stage($pdo, $requestId, $stageId) : null;
    $stageRequired = !in_array($action, ['record_government_approval'], true);

    if ($stageRequired && !$stage) {
        $errors[] = 'Select a valid project stage.';
    }

    if ($errors === [] && $action === 'record_government_approval') {
        $formKey = 'admin_record_government_approval_' . $requestId;
        $approvalReference = trim((string) ($_POST['approval_reference'] ?? ''));
        $approvalDate = trim((string) ($_POST['approval_date'] ?? ''));
        $approvalNote = trim((string) ($_POST['approval_note'] ?? ''));

        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (single_buyer_record_government_approval($pdo, $request, $approvalReference, $approvalDate, $approvalNote, $_FILES['approval_document'] ?? [], $errors)) {
            invalidateFormToken($formKey);
            single_buyer_flash_success('Government approval recorded. Construction can now proceed.');
            single_buyer_stage_manager_redirect($requestId, ['government_approval_recorded' => 1]);
        }
    }

    if ($errors === [] && $isPortfolioInvestment && in_array($action, ['assign_stage_fee', 'save_stage_payment_setup', 'approve_stage_payment', 'mark_stage_payment_not_required', 'reject_stage_payment'], true)) {
        $errors[] = 'Portfolio investment uses full property payment only.';
    }

    if ($errors === [] && $usesFullPayment && in_array($action, ['assign_stage_fee', 'save_stage_payment_setup', 'approve_stage_payment', 'mark_stage_payment_not_required', 'reject_stage_payment'], true)) {
        $errors[] = 'This request uses full payment. Stage payments are not required.';
    }

    if ($errors === [] && $action === 'assign_stage_fee') {
        $formKey = 'admin_stage_assign_fee_' . $requestId . '_' . $stageId;
        $amount = (float) (single_buyer_money($_POST['stage_amount'] ?? null) ?? 0);
        $description = trim((string) ($_POST['stage_payment_description'] ?? ''));

        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif ($amount <= 0) {
            $errors[] = 'Enter a stage fee greater than zero.';
        } elseif (single_buyer_assign_stage_fee($pdo, $request, $stageId, $amount, $description)) {
            invalidateFormToken($formKey);
            single_buyer_flash_success('Stage fee assigned.');
            single_buyer_stage_manager_redirect($requestId, ['fee_assigned' => 1]);
        } else {
            $errors[] = 'This stage fee could not be assigned.';
        }
    }

    if ($errors === [] && $action === 'save_stage_payment_setup') {
        $formKey = 'admin_stage_payment_setup_' . $requestId . '_' . $stageId;
        $paymentRequirement = (string) ($_POST['payment_requirement'] ?? '');
        $amount = (float) (single_buyer_money($_POST['stage_amount'] ?? null) ?? 0);
        $description = trim((string) ($_POST['stage_payment_description'] ?? ''));

        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (!in_array($paymentRequirement, ['required', 'not_required'], true)) {
            $errors[] = 'Select whether this stage requires payment.';
        } elseif ($paymentRequirement === 'required' && $amount <= 0) {
            $errors[] = 'Enter a stage fee greater than zero.';
        } elseif ($paymentRequirement === 'required' && single_buyer_save_stage_payment_setup($pdo, $request, $stageId, true, $amount, $description)) {
            invalidateFormToken($formKey);
            single_buyer_flash_success('Payment setup saved. This stage will request payment when it reaches its turn.');
            single_buyer_stage_manager_redirect($requestId, ['payment_setup_saved' => 1]);
        } elseif ($paymentRequirement === 'not_required' && single_buyer_save_stage_payment_setup($pdo, $request, $stageId, false, 0, $description)) {
            invalidateFormToken($formKey);
            single_buyer_flash_success('No payment required saved. This stage will start when it reaches its turn.');
            single_buyer_stage_manager_redirect($requestId, ['payment_setup_saved' => 1]);
        } else {
            $errors[] = 'This payment setup could not be saved.';
        }
    }

    if ($errors === [] && $action === 'approve_stage_payment') {
        $formKey = 'admin_stage_approve_payment_' . $requestId . '_' . $stageId;
        $confirmed = (string) ($_POST['confirm_payment_reviewed'] ?? '') === '1';

        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (!$confirmed) {
            $errors[] = 'Confirm that you reviewed the payment proof before approving payment.';
        } elseif (single_buyer_approve_stage_payment($pdo, $request, $stageId)) {
            invalidateFormToken($formKey);
            single_buyer_flash_success('Payment approved. The stage is now in progress.');
            single_buyer_stage_manager_redirect($requestId, ['payment_approved' => 1]);
        } else {
            $errors[] = 'Payment cannot be approved yet. Check that previous stages are completed.';
        }
    }

    if ($errors === [] && $action === 'mark_stage_payment_not_required') {
        $formKey = 'admin_stage_no_payment_' . $requestId . '_' . $stageId;
        $confirmed = (string) ($_POST['confirm_no_payment_required'] ?? '') === '1';

        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (!$confirmed) {
            $errors[] = 'Confirm this stage does not require payment.';
        } elseif (single_buyer_mark_stage_payment_not_required($pdo, $request, $stageId)) {
            invalidateFormToken($formKey);
            $message = ($stage['status'] ?? '') === 'pending_payment'
                ? 'No payment required. The stage is now in progress.'
                : 'No payment required saved. This stage will start when it reaches its turn.';
            single_buyer_flash_success($message);
            single_buyer_stage_manager_redirect($requestId, ['no_payment_required' => 1]);
        } else {
            $errors[] = 'This stage could not be started without payment. Check that previous stages are completed.';
        }
    }

    if ($errors === [] && $action === 'reject_stage_payment') {
        $formKey = 'admin_stage_reject_payment_' . $requestId . '_' . $stageId;
        $rejectionReason = trim((string) ($_POST['rejection_reason'] ?? ''));

        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif ($rejectionReason === '') {
            $errors[] = 'Enter a reason before rejecting this payment.';
        } elseif (single_buyer_reject_stage_payment($pdo, $request, $stageId, $rejectionReason)) {
            invalidateFormToken($formKey);
            single_buyer_flash_success('Payment proof rejected. The request was closed and the property reservation was released.');
            single_buyer_stage_manager_redirect($requestId, ['payment_rejected' => 1]);
        } else {
            $errors[] = 'Payment proof could not be rejected.';
        }
    }

    if ($errors === [] && $action === 'send_stage_review') {
        $formKey = 'admin_stage_send_review_' . $requestId . '_' . $stageId;
        $confirmed = (string) ($_POST['confirm_ready_for_review'] ?? '') === '1';

        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (!$confirmed) {
            $errors[] = 'Confirm this stage is ready for buyer review before sending.';
        } elseif (single_buyer_send_stage_for_review($pdo, $request, $stageId)) {
            invalidateFormToken($formKey);
            single_buyer_flash_success('Stage sent for buyer review.');
            single_buyer_stage_manager_redirect($requestId, ['sent_for_review' => 1]);
        } else {
            $errors[] = 'Add at least one update before sending this stage for review.';
        }
    }

    if ($errors === [] && $action === 'set_stage_active') {
        $formKey = 'admin_stage_set_active_' . $requestId . '_' . $stageId;
        $confirmed = (string) ($_POST['confirm_set_active'] ?? '') === '1';

        if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (!$confirmed) {
            $errors[] = 'Confirm that this stage should be set active.';
        } elseif (
            single_buyer_agreement_blocks_project($request)
        ) {
            $errors[] = 'Confirm the signed agreement before setting a project stage active.';
        } elseif (
            single_buyer_requires_government_approval_gate($request)
            && single_buyer_stage_is_construction($stage)
            && !single_buyer_government_approval_received($pdo, $requestId)
        ) {
            $errors[] = 'Record government approval before starting Construction.';
        } elseif (
            single_buyer_stage_can_have_payment($stage)
            && (string) ($stage['stage_payment_status'] ?? 'not_required') !== 'payment_confirmed'
            && (single_buyer_stage_payment_required($stage) || (string) ($stage['stage_payment_status'] ?? 'not_required') !== 'not_required')
        ) {
            $errors[] = 'This stage cannot be activated until payment is confirmed or marked not required.';
        } elseif (single_buyer_set_stage_active($pdo, $requestId, $stageId)) {
            invalidateFormToken($formKey);
            single_buyer_flash_success('Stage set active.');
            single_buyer_stage_manager_redirect($requestId, ['stage_active' => 1]);
        } else {
            $errors[] = 'This stage could not be set active. Check that previous stages are completed.';
        }
    }

    if ($errors === [] && $action === 'save_stage_update') {
        $updateTitle = trim((string) ($_POST['update_title'] ?? ''));
        $updateNote = trim((string) ($_POST['update_note'] ?? ''));
        $formToken = (string) ($_POST['form_token'] ?? '');
        $adminId = (int) ($_SESSION['user_id'] ?? 0);
        $finalTitle = $updateTitle !== '' ? $updateTitle : 'Project Update';
        $submissionHash = single_buyer_stage_update_hash($requestId, $stageId, $adminId, $finalTitle, $updateNote);
        $isClarificationResponse = ($stage['buyer_review_status'] ?? '') === 'clarification_requested';
        $stageAllowsUpdate = (($stage['status'] ?? '') === 'active') || $isClarificationResponse;

        if (!single_buyer_consume_stage_update_form_token($stageId, $formToken)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (!$stageAllowsUpdate) {
            $errors[] = 'Updates can only be added to a stage that is in progress.';
        } elseif (single_buyer_payment_blocks_project($request)) {
            $errors[] = single_buyer_agreement_blocks_project($request)
                ? 'Confirm the signed agreement before adding project stage updates.'
                : (single_buyer_request_uses_full_payment($request)
                ? 'Confirm the full payment before adding project stage updates.'
                : 'Confirm the consultation payment before adding project stage updates.');
        } elseif (
            single_buyer_stage_can_have_payment($stage)
            && (string) ($stage['stage_payment_status'] ?? 'not_required') !== 'payment_confirmed'
            && (single_buyer_stage_payment_required($stage) || (string) ($stage['stage_payment_status'] ?? 'not_required') !== 'not_required')
        ) {
            $errors[] = 'Confirm this stage payment before adding updates.';
        } elseif ($updateTitle === '' && $updateNote === '' && !single_buyer_stage_update_input_has_files($_FILES['update_files'] ?? null) && !single_buyer_stage_update_input_has_files($_FILES['stage_file'] ?? null)) {
            $errors[] = 'Add an update title, note, or file before saving.';
        } elseif (single_buyer_stage_update_recent_duplicate_exists($pdo, $requestId, $stageId, $adminId, $finalTitle, $updateNote, $submissionHash)) {
            $errors[] = 'This update has already been submitted.';
        } else {
            $filePath = null;
            $fileType = null;
            $uploadedFiles = [];

            if (single_buyer_stage_update_input_has_files($_FILES['update_files'] ?? null)) {
                $uploadedFiles = single_buyer_stage_update_uploads_from_input($_FILES['update_files'], $errors);
            } elseif (single_buyer_stage_update_input_has_files($_FILES['stage_file'] ?? null)) {
                $uploadedFiles = single_buyer_stage_update_uploads_from_input($_FILES['stage_file'], $errors);
            }

            if ($uploadedFiles !== []) {
                $filePath = $uploadedFiles[0]['file_path'];
                $fileType = $uploadedFiles[0]['file_type'];
            }

            if ($errors !== []) {
                single_buyer_delete_stage_update_files($uploadedFiles);
            }

            if ($errors === []) {
                if ($updateNote !== '') {
                    $updateStage = $pdo->prepare(
                        "UPDATE turnkey_project_stages
                         SET admin_note = :admin_note,
                             status = CASE WHEN buyer_review_status = 'clarification_requested' THEN 'active' ELSE status END,
                             buyer_review_status = CASE WHEN buyer_review_status = 'clarification_requested' THEN 'waiting' ELSE buyer_review_status END
                         WHERE id = :id AND request_id = :request_id"
                    );
                    $updateStage->execute([
                        'admin_note' => $updateNote,
                        'id' => $stageId,
                        'request_id' => $requestId,
                    ]);
                } elseif ($isClarificationResponse) {
                    $updateStage = $pdo->prepare(
                        "UPDATE turnkey_project_stages
                         SET status = 'active',
                             buyer_review_status = 'waiting'
                         WHERE id = :id AND request_id = :request_id"
                    );
                    $updateStage->execute([
                        'id' => $stageId,
                        'request_id' => $requestId,
                    ]);
                }

                $stageUpdateId = single_buyer_add_stage_update(
                    $pdo,
                    $requestId,
                    $stageId,
                    $adminId,
                    $finalTitle,
                    $updateNote,
                    $filePath,
                    $fileType,
                    $submissionHash,
                    $uploadedFiles
                );

                if ($stageUpdateId <= 0) {
                    single_buyer_flash_errors(['This form has already been submitted or expired. Please refresh and try again.']);
                    single_buyer_stage_manager_redirect($requestId, ['duplicate_rejected' => 1]);
                }

                single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_update_added', 'HIG added an update for ' . (string) $stage['stage_name'] . '.');
                single_buyer_flash_success('Stage update saved.');
                single_buyer_stage_manager_redirect($requestId, ['updated' => 1]);
            }
        }
    }

    if ($errors !== []) {
        single_buyer_flash_errors($errors);
        single_buyer_stage_manager_redirect($requestId, ['error' => 1]);
    }
}

single_buyer_sync_project_stages($pdo, $request);

$request = single_buyer_get_request($pdo, $requestId);
$requestType = (string) ($request['request_type'] ?? '');
$paymentPlan = (string) ($request['payment_plan'] ?? '');
$usesFullPayment = isset($request['payment_plan']) && $request['payment_plan'] === 'full';
$isPortfolioInvestment = isset($request['request_type']) && $request['request_type'] === 'portfolio_investment';
$agreementBlocksProject = single_buyer_agreement_blocks_project($request);
$agreementStatus = (string) ($request['agreement_status'] ?? 'pending_admin_upload');
$stages = single_buyer_get_request_stages($pdo, $requestId);
$governmentApprovalGate = single_buyer_get_government_approval_gate($pdo, $requestId);
$governmentApprovalPending = $governmentApprovalGate && (string) ($governmentApprovalGate['status'] ?? '') === 'pending';
$progress = single_buyer_stage_progress($stages, (string) $request['request_type']);
$stageUpdates = single_buyer_get_stage_updates($pdo, $requestId);
$updatesByStage = [];
foreach ($stageUpdates as $update) {
    $updatesByStage[(int) $update['stage_id']][] = $update;
}

function admin_stage_normalize_note(string $note): string
{
    return preg_replace('/\s+/', ' ', strtolower(trim($note))) ?? '';
}

function admin_stage_note_duplicates_update(array $stage, array $updates): bool
{
    $stageNote = admin_stage_normalize_note((string) ($stage['admin_note'] ?? ''));

    if ($stageNote === '') {
        return false;
    }

    foreach ($updates as $update) {
        if ($stageNote === admin_stage_normalize_note((string) ($update['update_note'] ?? ''))) {
            return true;
        }
    }

    return false;
}

function admin_stage_file_payload(array $files): array
{
    return array_map(static function (array $file): array {
        $filePath = (string) ($file['file_path'] ?? '');

        return [
            'name' => (string) (($file['original_name'] ?? '') ?: basename($filePath)),
            'url' => app_url($filePath),
            'type' => (string) ($file['file_type'] ?? 'file'),
        ];
    }, $files);
}

function render_admin_stage_files_button(array $files): void
{
    $fileCount = count($files);
    ?>
    <div class="admin-stage-update-actions">
        <span class="admin-stage-attachment-count">
            <i class="bi bi-paperclip"></i>
            <?php echo $fileCount; ?> attachment<?php echo $fileCount === 1 ? '' : 's'; ?>
        </span>
        <?php if ($fileCount > 0): ?>
            <button
                class="btn btn-outline-primary btn-sm admin-stage-view-files"
                type="button"
                data-bs-toggle="modal"
                data-bs-target="#adminStageFilesModal"
                data-files="<?php echo e(json_encode(admin_stage_file_payload($files), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)); ?>"
            >
                <i class="bi bi-folder2-open"></i> View Files
            </button>
        <?php endif; ?>
    </div>
    <?php
}

function render_admin_stage_update_card(array $update): void
{
    $files = $update['files'] ?? [];
    ?>
    <div class="admin-stage-update">
        <span><?php echo e((string) $update['update_title']); ?></span>
        <?php if (!empty($update['update_note'])): ?><p><?php echo e((string) $update['update_note']); ?></p><?php endif; ?>
        <small><?php echo e(date('M j, Y g:ia', strtotime((string) $update['created_at']))); ?></small>
        <?php render_admin_stage_files_button($files); ?>
    </div>
    <?php
}

function render_admin_stage_update_summary(array $updates): void
{
    if ($updates === []) {
        echo '<p class="text-muted mb-0">No updates yet.</p>';
        return;
    }

    foreach (array_slice($updates, 0, 3) as $update) {
        render_admin_stage_update_card($update);
    }
}

function render_admin_stage_files_modal(): void
{
    ?>
    <div class="modal fade" id="adminStageFilesModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content admin-stage-files-modal">
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Stage Update Files</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="admin-stage-file-gallery" data-stage-file-gallery></div>
                    <div class="admin-stage-document-grid" data-stage-document-grid></div>
                    <p class="text-muted mb-0 d-none" data-stage-file-empty>No files attached to this update.</p>
                </div>
            </div>
        </div>
    </div>
    <?php
}

function admin_stage_can_add_update(array $stage): bool
{
    $stageStatus = (string) ($stage['status'] ?? 'pending');
    $paymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_required');

    if ($stageStatus !== 'active') {
        return false;
    }

    if (!single_buyer_stage_can_have_payment($stage)) {
        return true;
    }

    return $paymentStatus === 'payment_confirmed' || (!single_buyer_stage_payment_required($stage) && $paymentStatus === 'not_required');
}

function admin_stage_can_activate(array $stage, int $requestId, PDO $pdo): bool
{
    if (($stage['status'] ?? '') !== 'pending') {
        return false;
    }

    $request = single_buyer_get_request($pdo, $requestId);
    if ($request && single_buyer_requires_government_approval_gate($request) && single_buyer_stage_is_construction($stage) && !single_buyer_government_approval_received($pdo, $requestId)) {
        return false;
    }

    if (!single_buyer_previous_stages_completed($pdo, $requestId, (int) $stage['stage_order'])) {
        return false;
    }

    if (single_buyer_stage_can_have_payment($stage)) {
        $paymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_required');
        return $paymentStatus === 'payment_confirmed' || (!single_buyer_stage_payment_required($stage) && $paymentStatus === 'not_required');
    }

    return true;
}

function admin_stage_payment_setup_label(array $stage): string
{
    if (!single_buyer_stage_can_have_payment($stage)) {
        return 'No stage payment';
    }

    $paymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_configured');
    if (in_array($paymentStatus, ['payment_submitted', 'payment_confirmed', 'rejected'], true)) {
        return single_buyer_stage_payment_status_label($paymentStatus);
    }

    if (!single_buyer_stage_payment_required($stage)) {
        return 'No Payment Required';
    }

    if ($paymentStatus === 'not_configured') {
        return 'Payment Setup Required';
    }

    if ((float) ($stage['stage_amount'] ?? 0) > 0) {
        return 'Payment Required';
    }

    return 'Payment Setup Required';
}

function admin_stage_payment_setup_badge_class(array $stage): string
{
    return match (admin_stage_payment_setup_label($stage)) {
        'Payment Required' => 'text-bg-warning',
        'Payment Submitted' => 'text-bg-info',
        'Payment Confirmed', 'No Payment Required' => 'text-bg-success',
        'Payment Rejected' => 'text-bg-danger',
        'No stage payment' => 'text-bg-secondary',
        default => 'text-bg-info',
    };
}

function admin_stage_next_expected_step(?array $stage): string
{
    if (!$stage) {
        return 'All stages have been completed.';
    }

    if (($stage['status'] ?? '') === 'completed') {
        return 'Completed';
    }

    if (($stage['status'] ?? '') === 'pending_payment') {
        return (float) ($stage['stage_amount'] ?? 0) > 0
            ? 'Waiting for buyer payment.'
            : 'Payment setup required before the buyer can continue.';
    }

    return match ((string) ($stage['stage_payment_status'] ?? 'not_required')) {
        'not_configured' => 'Set the payment amount or mark no payment required.',
        'pending' => (float) ($stage['stage_amount'] ?? 0) > 0 ? 'Buyer payment is required.' : 'Set the payment amount or mark no payment required.',
        'payment_submitted' => 'Admin must review the payment proof.',
        'payment_confirmed' => 'Stage can continue.',
        default => 'Set active when the project reaches this stage.',
    };
}

function admin_stage_primary_action(array $stage, array $stageUpdates): array
{
    $stageStatus = (string) ($stage['status'] ?? 'pending');
    $paymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_required');
    $reviewStatus = (string) ($stage['buyer_review_status'] ?? 'waiting');
    $canHavePayment = single_buyer_stage_can_have_payment($stage);

    if ($canHavePayment && $paymentStatus === 'not_configured' && $stageStatus !== 'completed') {
        return ['label' => 'Set Payment Requirement', 'kind' => 'modal', 'target' => 'assignFeeModal_', 'class' => 'btn-primary'];
    }

    if ($canHavePayment && $paymentStatus === 'pending' && $stageStatus !== 'completed') {
        return ['label' => 'Waiting for Buyer Payment', 'kind' => 'disabled', 'class' => 'btn-outline-secondary'];
    }

    if ($canHavePayment && $paymentStatus === 'payment_submitted') {
        return ['label' => 'Review Payment', 'kind' => 'collapse', 'target' => 'paymentReview_', 'class' => 'btn-primary'];
    }

    if ($reviewStatus === 'clarification_requested') {
        return ['label' => 'Add Response / Update', 'kind' => 'modal', 'target' => 'addUpdateModal_', 'class' => 'btn-primary'];
    }

    if ($stageStatus === 'active' && $stageUpdates !== []) {
        return ['label' => 'Send for Buyer Review', 'kind' => 'modal', 'target' => 'sendReviewModal_', 'class' => 'btn-warning'];
    }

    if ($stageStatus === 'active') {
        return ['label' => 'Add Update', 'kind' => 'modal', 'target' => 'addUpdateModal_', 'class' => 'btn-primary'];
    }

    if ($stageStatus === 'awaiting_buyer_review') {
        return ['label' => 'Waiting for Buyer Approval', 'kind' => 'disabled', 'class' => 'btn-outline-secondary'];
    }

    if ($stageStatus === 'completed') {
        return ['label' => 'Stage Completed', 'kind' => 'disabled', 'class' => 'btn-outline-success'];
    }

    return ['label' => 'View Details', 'kind' => 'collapse', 'target' => 'currentStageDetails_', 'class' => 'btn-outline-primary'];
}

function render_admin_stage_action_button(array $action, int $stageId): void
{
    $class = e((string) ($action['class'] ?? 'btn-primary'));
    $label = e((string) ($action['label'] ?? 'View Details'));
    $kind = (string) ($action['kind'] ?? 'collapse');

    if ($kind === 'modal') {
        echo '<button class="btn ' . $class . ' admin-current-primary" type="button" data-bs-toggle="modal" data-bs-target="#' . e((string) $action['target'] . $stageId) . '">' . $label . '</button>';
        return;
    }

    if ($kind === 'disabled') {
        echo '<button class="btn ' . $class . ' admin-current-primary" type="button" disabled>' . $label . '</button>';
        return;
    }

    echo '<button class="btn ' . $class . ' admin-current-primary" type="button" data-bs-toggle="collapse" data-bs-target="#' . e((string) $action['target'] . $stageId) . '">' . $label . '</button>';
}

function render_admin_current_stage_card(?array $stage, array $updatesByStage, int $requestId, PDO $pdo): void
{
    if (!$stage) {
        ?>
        <section class="dashboard-panel module-panel admin-current-stage-card">
            <span class="page-kicker">Current Stage</span>
            <h2>No current stage</h2>
            <p class="text-muted mb-0">There are no project stages ready for action yet.</p>
        </section>
        <?php
        return;
    }

    $stageId = (int) $stage['id'];
    $stageStatus = (string) ($stage['status'] ?? 'pending');
    $paymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_required');
    $reviewStatus = (string) ($stage['buyer_review_status'] ?? 'waiting');
    $stageUpdates = $updatesByStage[$stageId] ?? [];
    $proof = single_buyer_get_stage_payment_proof($pdo, $requestId, $stageId);
    $canHavePayment = single_buyer_stage_can_have_payment($stage);
    $canAddUpdate = admin_stage_can_add_update($stage) || $reviewStatus === 'clarification_requested';
    $canSendReview = $stageStatus === 'active' && $canAddUpdate && $stageUpdates !== [];
    $latestUpdate = $stageUpdates[0] ?? null;
    $primaryAction = admin_stage_primary_action($stage, $stageUpdates);
    $paymentReviewId = 'paymentReview_' . $stageId;
    $detailsId = 'currentStageDetails_' . $stageId;
    ?>
    <section class="dashboard-panel module-panel admin-current-stage-card <?php echo e('is-' . $stageStatus); ?>">
        <div class="admin-current-stage-head">
            <div>
                <span class="page-kicker">Current Stage</span>
                <h2><?php echo e((string) $stage['stage_name']); ?></h2>
                <?php if ($reviewStatus === 'clarification_requested'): ?>
                    <span class="badge text-bg-warning">Clarification Requested</span>
                <?php endif; ?>
            </div>
            <span class="badge <?php echo e(single_buyer_stage_workflow_badge_class($stage)); ?>"><?php echo e(single_buyer_stage_workflow_label($stage)); ?></span>
        </div>

        <div class="admin-stage-workflow-meta">
            <div>
                <span>Current Status</span>
                <strong><?php echo e(single_buyer_status_label($stageStatus)); ?></strong>
            </div>
            <div>
                <span>Payment Status</span>
                <strong><?php echo e($canHavePayment ? admin_stage_payment_setup_label($stage) : 'No stage payment'); ?></strong>
            </div>
            <div>
                <span>Buyer Review</span>
                <strong><?php echo e(single_buyer_stage_review_status_label($reviewStatus)); ?></strong>
            </div>
            <div>
                <span>Stage Fee</span>
                <strong><?php echo $canHavePayment ? e(single_buyer_format_money($stage['stage_amount'] ?? 0)) : 'N/A'; ?></strong>
                <?php $paymentNote = (string) (($stage['payment_note'] ?? '') ?: ($stage['stage_payment_description'] ?? '')); ?>
                <?php if ($paymentNote !== ''): ?><small><?php echo e($paymentNote); ?></small><?php endif; ?>
            </div>
        </div>

        <div class="admin-latest-update">
            <?php if ($stageStatus === 'pending_payment' && in_array($paymentStatus, ['not_configured', 'pending'], true) && !single_buyer_stage_payment_setup_configured($stage)): ?>
                <span>Payment Setup Required</span>
                <strong>Stage Payment Setup Required</strong>
                <p>Set the payment amount for this stage or mark it as no payment required.</p>
            <?php else: ?>
                <span>Latest Update</span>
                <?php if ($latestUpdate): ?>
                    <?php render_admin_stage_update_card($latestUpdate); ?>
                <?php else: ?>
                    <strong>No update yet</strong>
                    <p>Save at least one update before sending this stage for buyer review.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($reviewStatus === 'clarification_requested' && !empty($stage['buyer_review_note'])): ?>
            <div class="alert alert-warning mb-0">
                <strong>Buyer Requested Clarification</strong>
                <p class="mb-0"><?php echo e((string) $stage['buyer_review_note']); ?></p>
            </div>
        <?php endif; ?>

        <div class="admin-current-actions">
            <?php render_admin_stage_action_button($primaryAction, $stageId); ?>
            <?php if ($stageStatus === 'pending_payment' && $paymentStatus === 'not_configured' && $canHavePayment && single_buyer_stage_payment_required($stage)): ?>
                <button class="btn btn-outline-primary admin-current-primary" type="button" data-bs-toggle="modal" data-bs-target="#noPaymentRequiredModal_<?php echo $stageId; ?>">Mark No Payment Required</button>
            <?php endif; ?>
            <div class="dropdown">
                <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More Actions</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><button class="dropdown-item" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo e($detailsId); ?>">View Details</button></li>
                    <?php if ($canAddUpdate && $primaryAction['label'] !== 'Add Update' && $primaryAction['label'] !== 'Add Response / Update'): ?>
                        <li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#addUpdateModal_<?php echo $stageId; ?>">Add Update</button></li>
                    <?php endif; ?>
                    <?php if ($proof): ?><li><a class="dropdown-item" href="<?php echo e(app_url((string) $proof['file_path'])); ?>" target="_blank" rel="noopener">View Payment Proof</a></li><?php endif; ?>
                    <?php if ($stageStatus === 'pending_payment' && $paymentStatus === 'not_configured' && $canHavePayment && single_buyer_stage_payment_required($stage)): ?><li><button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#noPaymentRequiredModal_<?php echo $stageId; ?>">Mark No Payment Required</button></li><?php endif; ?>
                </ul>
            </div>
        </div>

        <div class="collapse admin-stage-details" id="<?php echo e($paymentReviewId); ?>">
            <div class="admin-payment-review-box">
                <div>
                    <strong>Review Payment</strong>
                    <p>Open the buyer payment proof before confirming or rejecting this payment.</p>
                </div>
                <?php if ($proof): ?><a class="btn btn-outline-primary" href="<?php echo e(app_url((string) $proof['file_path'])); ?>" target="_blank" rel="noopener">View Proof</a><?php endif; ?>
                <button class="btn btn-success" type="button" data-bs-toggle="modal" data-bs-target="#confirmPaymentModal_<?php echo $stageId; ?>">Confirm Payment</button>
                <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#rejectPaymentModal_<?php echo $stageId; ?>">Reject Payment</button>
            </div>
        </div>

        <div class="collapse admin-stage-details" id="<?php echo e($detailsId); ?>">
            <?php if (!empty($stage['admin_note']) && !admin_stage_note_duplicates_update($stage, $stageUpdates)): ?>
                <p class="admin-stage-note"><?php echo e((string) $stage['admin_note']); ?></p>
            <?php endif; ?>
            <div class="admin-stage-updates">
                <div class="admin-stage-updates-head">
                    <strong>Stage Updates</strong>
                    <small><?php echo count($stageUpdates); ?> item<?php echo count($stageUpdates) === 1 ? '' : 's'; ?></small>
                </div>
                <?php render_admin_stage_update_summary($stageUpdates); ?>
            </div>
        </div>
    </section>
    <?php
}

function render_admin_stage_preview(?array $stage, string $variant): void
{
    $isPrevious = $variant === 'previous';
    ?>
    <article class="admin-stage-preview-card <?php echo $isPrevious ? 'is-previous' : 'is-next'; ?>">
        <span class="page-kicker"><?php echo $isPrevious ? 'Previous Stage' : 'Next Stage'; ?></span>
        <?php if ($stage): ?>
            <div class="admin-stage-preview-head">
                <h3><?php echo e((string) $stage['stage_name']); ?></h3>
                <span class="badge <?php echo e(single_buyer_stage_workflow_badge_class($stage)); ?>"><?php echo e(single_buyer_stage_workflow_label($stage)); ?></span>
            </div>
            <?php if ($isPrevious): ?>
                <p>Completed <?php echo !empty($stage['completed_at']) ? e(date('M j, Y', strtotime((string) $stage['completed_at']))) : 'date not recorded'; ?></p>
            <?php else: ?>
                <p><?php echo e(admin_stage_next_expected_step($stage)); ?></p>
            <?php endif; ?>
        <?php else: ?>
            <h3><?php echo $isPrevious ? 'No previous stage' : 'No next stage'; ?></h3>
            <p><?php echo $isPrevious ? 'This is the first project stage.' : 'This project has reached the final listed stage.'; ?></p>
        <?php endif; ?>
    </article>
    <?php
}

function render_admin_stage_compact_list_modal(string $id, string $title, array $stages, array $updatesByStage, int $requestId, PDO $pdo, string $type): void
{
    ?>
    <div class="modal fade" id="<?php echo e($id); ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5"><?php echo e($title); ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php if ($stages === []): ?>
                        <p class="text-muted mb-0">No stages to show.</p>
                    <?php else: ?>
                        <div class="admin-compact-stage-list">
                            <?php foreach ($stages as $stage): ?>
                                <?php
                                $stageId = (int) $stage['id'];
                                $collapseId = $type . 'StageSummary_' . $stageId;
                                ?>
                                <div class="admin-compact-stage-row">
                                    <div>
                                        <strong><?php echo e((string) $stage['stage_name']); ?></strong>
                                        <?php if ($type === 'previous'): ?>
                                            <small><?php echo !empty($stage['completed_at']) ? e(date('M j, Y', strtotime((string) $stage['completed_at']))) : 'Completed date not recorded'; ?></small>
                                        <?php else: ?>
                                            <small><?php echo e(single_buyer_stage_workflow_label($stage)); ?></small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="admin-compact-stage-actions">
                                        <?php if ($type === 'previous'): ?>
                                            <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo e($collapseId); ?>">View Summary</button>
                                        <?php elseif (admin_stage_can_activate($stage, $requestId, $pdo)): ?>
                                            <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#setActiveModal_<?php echo $stageId; ?>">Set Active</button>
                                        <?php else: ?>
                                            <span class="badge <?php echo e(single_buyer_stage_workflow_badge_class($stage)); ?>"><?php echo e(single_buyer_stage_workflow_label($stage)); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($type === 'previous'): ?>
                                        <div class="collapse admin-compact-stage-summary" id="<?php echo e($collapseId); ?>">
                                            <?php render_admin_stage_update_summary($updatesByStage[$stageId] ?? []); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
}

function render_admin_pending_stages_setup_modal(
    array $stages,
    int $requestId,
    bool $allowPaymentSetup = true,
    string $requestType = '',
    string $paymentPlan = ''
): void
{
    $usesFullPayment = $paymentPlan === 'full';
    $isPortfolioInvestment = $requestType === 'portfolio_investment';
    $blockedPaymentSetupMessage = $isPortfolioInvestment
        ? 'Portfolio investment stages use full property payment only.'
        : 'This buyer selected full payment. Stage payments will not be required once full payment is confirmed.';
    ?>
    <div class="modal fade" id="pendingStagesModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
            <div class="modal-content admin-pending-stages-modal">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title fs-5">Pending Stages</h2>
                        <p class="text-muted mb-0"><?php echo $allowPaymentSetup ? 'Prepare payment rules now. Stages will still wait for their turn.' : e($blockedPaymentSetupMessage); ?></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php if ($stages === []): ?>
                        <p class="text-muted mb-0">No pending stages to configure.</p>
                    <?php else: ?>
                        <div class="accordion admin-pending-stage-accordion" id="pendingStageSetupAccordion">
                            <?php foreach ($stages as $stage): ?>
                                <?php
                                $stageId = (int) $stage['id'];
                                $headingId = 'pendingStageHeading_' . $stageId;
                                $collapseId = 'pendingStageSetup_' . $stageId;
                                $paymentRequired = single_buyer_stage_payment_required($stage);
                                $hasAmount = (float) ($stage['stage_amount'] ?? 0) > 0;
                                $requiresPaymentChecked = $paymentRequired && $hasAmount;
                                $noPaymentChecked = !$paymentRequired;
                                ?>
                                <div class="accordion-item admin-pending-stage-item">
                                    <h3 class="accordion-header" id="<?php echo e($headingId); ?>">
                                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo e($collapseId); ?>" aria-expanded="false" aria-controls="<?php echo e($collapseId); ?>">
                                            <span class="admin-pending-stage-title">
                                                <strong><?php echo e((string) $stage['stage_name']); ?></strong>
                                                <small><?php echo e(single_buyer_status_label((string) ($stage['status'] ?? 'pending'))); ?></small>
                                            </span>
                                            <span class="admin-pending-stage-summary">
                                                <span class="badge <?php echo e(admin_stage_payment_setup_badge_class($stage)); ?>"><?php echo e(admin_stage_payment_setup_label($stage)); ?></span>
                                                <?php if ($hasAmount): ?><span><?php echo e(single_buyer_format_money($stage['stage_amount'] ?? 0)); ?></span><?php endif; ?>
                                            </span>
                                        </button>
                                    </h3>
                                    <div id="<?php echo e($collapseId); ?>" class="accordion-collapse collapse" aria-labelledby="<?php echo e($headingId); ?>" data-bs-parent="#pendingStageSetupAccordion">
                                        <div class="accordion-body">
                                            <div class="admin-pending-stage-existing">
                                                <div>
                                                    <span>Current setup</span>
                                                    <strong><?php echo e(admin_stage_payment_setup_label($stage)); ?></strong>
                                                </div>
                                                <div>
                                                    <span>Stage amount</span>
                                                    <strong><?php echo $hasAmount ? e(single_buyer_format_money($stage['stage_amount'] ?? 0)) : 'Not assigned'; ?></strong>
                                                </div>
                                                <div>
                                                    <span>Payment note</span>
                                                    <strong><?php echo !empty($stage['payment_note'] ?? $stage['stage_payment_description'] ?? '') ? e((string) (($stage['payment_note'] ?? '') ?: ($stage['stage_payment_description'] ?? ''))) : 'No note added'; ?></strong>
                                                </div>
                                            </div>

                                            <?php if ($allowPaymentSetup): ?>
                                                <form class="admin-stage-payment-setup-form" method="post" action="<?php echo e(app_url('pages/single_buyer_project_stages.php?id=' . $requestId)); ?>" data-stage-payment-setup-form data-prevent-double-submit>
                                                    <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                                                    <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                                                    <input type="hidden" name="action" value="save_stage_payment_setup">
                                                    <?php echo form_token_input('admin_stage_payment_setup_' . $requestId . '_' . $stageId); ?>
                                                    <div class="admin-payment-choice-grid" role="radiogroup" aria-label="Payment Requirement">
                                                        <label class="admin-payment-choice">
                                                            <input type="radio" name="payment_requirement" value="required" <?php echo $requiresPaymentChecked ? 'checked' : ''; ?> required>
                                                            <span>
                                                                <strong>Requires Payment</strong>
                                                                <small>Buyer will pay this amount before the stage starts.</small>
                                                            </span>
                                                        </label>
                                                        <label class="admin-payment-choice">
                                                            <input type="radio" name="payment_requirement" value="not_required" <?php echo $noPaymentChecked ? 'checked' : ''; ?> required>
                                                            <span>
                                                                <strong>No Payment Required</strong>
                                                                <small>Amount is saved as 0 and the stage starts on its turn.</small>
                                                            </span>
                                                        </label>
                                                    </div>

                                                    <div class="admin-payment-required-fields <?php echo $requiresPaymentChecked ? '' : 'd-none'; ?>" data-payment-required-fields>
                                                        <label class="form-label" for="pending_stage_amount_<?php echo $stageId; ?>">Stage Amount</label>
                                                        <input class="form-control mb-3" id="pending_stage_amount_<?php echo $stageId; ?>" name="stage_amount" inputmode="decimal" value="<?php echo $hasAmount ? e((string) ($stage['stage_amount'] ?? '')) : ''; ?>" placeholder="20000000" data-payment-amount>
                                                        <label class="form-label" for="pending_stage_payment_description_<?php echo $stageId; ?>">Payment Description / Note</label>
                                                        <textarea class="form-control" id="pending_stage_payment_description_<?php echo $stageId; ?>" name="stage_payment_description" rows="3" placeholder="Land acquisition balance"><?php echo e((string) (($stage['payment_note'] ?? '') ?: ($stage['stage_payment_description'] ?? ''))); ?></textarea>
                                                    </div>

                                                    <div class="admin-stage-payment-setup-actions">
                                                        <?php if ($requiresPaymentChecked || $noPaymentChecked): ?>
                                                            <span class="badge <?php echo e(admin_stage_payment_setup_badge_class($stage)); ?>"><?php echo e(admin_stage_payment_setup_label($stage)); ?></span>
                                                        <?php else: ?>
                                                            <span class="badge text-bg-info">Set payment requirement</span>
                                                        <?php endif; ?>
                                                        <button class="btn btn-primary" type="submit">Save Payment Setup</button>
                                                    </div>
                                                </form>
                                            <?php else: ?>
                                                <div class="alert alert-info mb-0">
                                                    <?php if ($isPortfolioInvestment): ?>
                                                        No stage payment setup is available for portfolio investment.
                                                    <?php elseif ($usesFullPayment): ?>
                                                        This buyer selected full payment. Stage payments will not be required once full payment is confirmed.
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
}

function render_assign_fee_modal(array $stage, int $requestId): void
{
    $stageId = (int) $stage['id'];
    ?>
    <div class="modal fade" id="assignFeeModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_project_stages.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Assign Stage Fee</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="assign_stage_fee">
                        <?php echo form_token_input('admin_stage_assign_fee_' . $requestId . '_' . $stageId); ?>
                        <label class="form-label" for="stage_amount_<?php echo $stageId; ?>">Amount</label>
                        <input class="form-control mb-3" id="stage_amount_<?php echo $stageId; ?>" name="stage_amount" inputmode="decimal" value="<?php echo e((string) ($stage['stage_amount'] ?? '')); ?>" placeholder="20000000" required>
                        <label class="form-label" for="stage_payment_description_<?php echo $stageId; ?>">Description</label>
                        <textarea class="form-control" id="stage_payment_description_<?php echo $stageId; ?>" name="stage_payment_description" rows="3" placeholder="Land Acquisition Fee"><?php echo e((string) (($stage['payment_note'] ?? '') ?: ($stage['stage_payment_description'] ?? ''))); ?></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
}

function render_no_payment_required_modal(array $stage, int $requestId): void
{
    $stageId = (int) $stage['id'];
    ?>
    <div class="modal fade" id="noPaymentRequiredModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_project_stages.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">No Payment Required?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="mark_stage_payment_not_required">
                        <?php echo form_token_input('admin_stage_no_payment_' . $requestId . '_' . $stageId); ?>
                        <p>This will allow this stage to begin without requesting payment from the buyer.</p>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="confirm_no_payment_required_<?php echo $stageId; ?>" name="confirm_no_payment_required" required>
                            <label class="form-check-label" for="confirm_no_payment_required_<?php echo $stageId; ?>">I confirm this stage does not require payment.</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit">Mark No Payment Required</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
}

function render_admin_stage_update_modal(array $stage, int $requestId): void
{
    $stageId = (int) $stage['id'];
    ?>
    <div class="modal fade" id="addUpdateModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_project_stages.php?id=' . $requestId)); ?>" enctype="multipart/form-data" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Add Update: <?php echo e((string) $stage['stage_name']); ?></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="save_stage_update">
                        <input type="hidden" name="form_token" value="<?php echo e(single_buyer_stage_update_form_token($stageId)); ?>">
                        <label class="form-label" for="update_title_<?php echo $stageId; ?>">Update title</label>
                        <input class="form-control mb-3" id="update_title_<?php echo $stageId; ?>" name="update_title" placeholder="e.g. Site inspection completed">
                        <label class="form-label" for="update_note_<?php echo $stageId; ?>">Update note</label>
                        <textarea class="form-control mb-3" id="update_note_<?php echo $stageId; ?>" name="update_note" rows="4" placeholder="Write a simple update the buyer can understand."></textarea>
                        <label class="form-label" for="update_files_<?php echo $stageId; ?>">Upload photos/documents</label>
                        <input class="form-control" type="file" id="update_files_<?php echo $stageId; ?>" name="update_files[]" accept=".pdf,.jpg,.jpeg,.png,.webp" multiple data-file-count-target="#update_files_count_<?php echo $stageId; ?>">
                        <small class="text-muted" id="update_files_count_<?php echo $stageId; ?>">PDF or image only, maximum 5MB per file.</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit">Save Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
}

function render_send_review_modal(array $stage, int $requestId): void
{
    $stageId = (int) $stage['id'];
    ?>
    <div class="modal fade" id="sendReviewModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_project_stages.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Send Stage for Buyer Review?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="send_stage_review">
                        <?php echo form_token_input('admin_stage_send_review_' . $requestId . '_' . $stageId); ?>
                        <p>The buyer will be asked to review and approve this stage before the project continues.</p>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="confirm_ready_for_review_<?php echo $stageId; ?>" name="confirm_ready_for_review" required>
                            <label class="form-check-label" for="confirm_ready_for_review_<?php echo $stageId; ?>">I confirm this stage is ready for buyer review.</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-warning" type="submit">Send for Review</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
}

function render_confirm_payment_modal(array $stage, int $requestId): void
{
    $stageId = (int) $stage['id'];
    ?>
    <div class="modal fade" id="confirmPaymentModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_project_stages.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Confirm Payment?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="approve_stage_payment">
                        <?php echo form_token_input('admin_stage_approve_payment_' . $requestId . '_' . $stageId); ?>
                        <p>Are you sure you want to confirm this payment? This will allow the project stage to continue.</p>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="confirm_payment_reviewed_<?php echo $stageId; ?>" name="confirm_payment_reviewed" required>
                            <label class="form-check-label" for="confirm_payment_reviewed_<?php echo $stageId; ?>">I have reviewed the payment proof and confirm this payment.</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-success" type="submit">Yes, Confirm Payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
}

function render_reject_payment_modal(array $stage, int $requestId): void
{
    $stageId = (int) $stage['id'];
    ?>
    <div class="modal fade" id="rejectPaymentModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_project_stages.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Reject Payment?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="reject_stage_payment">
                        <?php echo form_token_input('admin_stage_reject_payment_' . $requestId . '_' . $stageId); ?>
                        <p>Please confirm why this payment is being rejected.</p>
                        <label class="form-label" for="rejection_reason_<?php echo $stageId; ?>">Reason for rejection</label>
                        <textarea class="form-control" id="rejection_reason_<?php echo $stageId; ?>" name="rejection_reason" rows="4" required></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-danger" type="submit">Reject Payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
}

function render_set_active_modal(array $stage, int $requestId): void
{
    $stageId = (int) $stage['id'];
    ?>
    <div class="modal fade" id="setActiveModal_<?php echo $stageId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_project_stages.php?id=' . $requestId)); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Set Stage Active?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="stage_id" value="<?php echo $stageId; ?>">
                        <input type="hidden" name="action" value="set_stage_active">
                        <?php echo form_token_input('admin_stage_set_active_' . $requestId . '_' . $stageId); ?>
                        <p>This will make <?php echo e((string) $stage['stage_name']); ?> the active project stage.</p>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="confirm_set_active_<?php echo $stageId; ?>" name="confirm_set_active" required>
                            <label class="form-check-label" for="confirm_set_active_<?php echo $stageId; ?>">I confirm this stage should be active now.</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit">Set Stage Active</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
}

function render_admin_government_approval_card(array $gate, int $requestId): void
{
    ?>
    <section class="dashboard-panel module-panel admin-current-stage-card">
        <div class="admin-current-stage-head">
            <div>
                <span class="page-kicker">Approval Gate</span>
                <h2>Government Approval Pending</h2>
            </div>
            <span class="badge text-bg-warning">Pending</span>
        </div>
        <p class="text-muted">The buyer has approved the design. Please update this section once government approval has been received.</p>
        <div class="admin-current-actions">
            <button class="btn btn-primary admin-current-primary" type="button" data-bs-toggle="modal" data-bs-target="#recordGovernmentApprovalModal">
                Record Government Approval
            </button>
        </div>
    </section>
    <?php
}

function render_record_government_approval_modal(int $requestId): void
{
    ?>
    <div class="modal fade" id="recordGovernmentApprovalModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_project_stages.php?id=' . $requestId)); ?>" enctype="multipart/form-data" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Record Government Approval</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="action" value="record_government_approval">
                        <?php echo form_token_input('admin_record_government_approval_' . $requestId); ?>
                        <label class="form-label" for="approval_reference">Approval Reference</label>
                        <input class="form-control mb-3" id="approval_reference" name="approval_reference" maxlength="150" placeholder="Optional reference number">
                        <label class="form-label" for="approval_date">Approval Date</label>
                        <input class="form-control mb-3" id="approval_date" name="approval_date" type="date" value="<?php echo e(date('Y-m-d')); ?>" required>
                        <label class="form-label" for="approval_note">Approval Note</label>
                        <textarea class="form-control mb-3" id="approval_note" name="approval_note" rows="4" placeholder="Optional note for the buyer"></textarea>
                        <label class="form-label" for="approval_document">Upload Approval Document</label>
                        <input class="form-control" id="approval_document" name="approval_document" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp">
                        <small class="text-muted">PDF, JPG, JPEG, PNG, or WEBP. Maximum 5MB.</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit">Save Approval</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php
}

$currentStage = null;
foreach ($stages as $stage) {
    if (in_array((string) ($stage['status'] ?? ''), ['active', 'awaiting_buyer_review', 'pending_payment'], true)) {
        $currentStage = $stage;
        break;
    }
}
if (!$currentStage) {
    foreach ($stages as $stage) {
        if (($stage['stage_payment_status'] ?? '') === 'payment_submitted') {
            $currentStage = $stage;
            break;
        }
    }
}
if (!$currentStage) {
    foreach ($stages as $stage) {
        if (in_array((string) ($stage['status'] ?? ''), ['pending_payment', 'pending'], true)) {
            $currentStage = $stage;
            break;
        }
    }
}
if (!$currentStage && $stages !== []) {
    $currentStage = $stages[array_key_last($stages)];
}

$currentOrder = $currentStage ? (int) $currentStage['stage_order'] : 0;
$previousStages = array_values(array_filter($stages, static fn(array $stage): bool => ($stage['status'] ?? '') === 'completed'));
$pendingStages = array_values(array_filter($stages, static fn(array $stage): bool => in_array((string) ($stage['status'] ?? ''), ['pending_payment', 'pending'], true)));
$previousStage = null;
$nextStage = null;
foreach ($stages as $stage) {
    $stageOrder = (int) $stage['stage_order'];
    if ($currentStage && $stageOrder < $currentOrder && ($stage['status'] ?? '') === 'completed') {
        $previousStage = $stage;
    }
    if ($currentStage && $stageOrder > $currentOrder && !$nextStage) {
        $nextStage = $stage;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Milestone Workflow</span>
                <h1><?php echo e((string) $request['title']); ?></h1>
                <p><?php echo e((string) $request['buyer_name']); ?> - <?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?> - <?php echo e(single_buyer_request_location($request)); ?></p>
            </div>
            <a class="btn btn-outline-primary" href="<?php echo e(app_url('pages/single_buyer_request_view.php?id=' . $requestId)); ?>"><i class="bi bi-arrow-left"></i> Back to Request</a>
        </header>

        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
        <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
        <?php if ($agreementBlocksProject): ?>
            <div class="alert alert-warning">
                <strong>Waiting for Signed Agreement</strong>
                <p class="mb-0">Project stages are paused until the contract agreement is confirmed. Current agreement status: <?php echo e(single_buyer_agreement_status_label($agreementStatus)); ?>.</p>
            </div>
        <?php endif; ?>

        <section class="dashboard-panel module-panel admin-project-summary">
            <div>
                <span class="page-kicker">Project Summary</span>
                <h2><?php echo e((string) $request['title']); ?></h2>
                <div class="admin-summary-list">
                    <span><strong>Buyer</strong><?php echo e((string) $request['buyer_name']); ?></span>
                    <span><strong>Project Type</strong><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></span>
                    <span><strong>Location</strong><?php echo e(single_buyer_request_location($request)); ?></span>
                </div>
            </div>
            <div class="admin-project-summary-meter">
                <strong><?php echo (int) $progress; ?>%</strong>
                <div class="single-progress-track"><div style="width: <?php echo (int) $progress; ?>%"></div></div>
                <small><?php echo count(array_filter($stages, fn($stage) => ($stage['status'] ?? '') === 'completed')); ?> of <?php echo count($stages); ?> stages completed</small>
            </div>
            <div class="admin-project-summary-current">
                <span>Current Stage</span>
                <strong><?php echo e($currentStage ? (string) $currentStage['stage_name'] : 'No stage in progress'); ?></strong>
            </div>
        </section>

        <?php if ($stages === []): ?>
            <section class="dashboard-panel module-panel">
                <p class="text-muted mb-0">No project stages have been created yet. Confirm consultation payment first to create the project timeline.</p>
            </section>
        <?php else: ?>
            <?php if ($governmentApprovalPending): ?>
                <?php render_admin_government_approval_card($governmentApprovalGate, $requestId); ?>
            <?php endif; ?>
            <div class="admin-stage-workflow-shell">
                <?php render_admin_stage_preview($previousStage, 'previous'); ?>
                <?php render_admin_current_stage_card($currentStage, $updatesByStage, $requestId, $pdo); ?>
                <?php render_admin_stage_preview($nextStage, 'next'); ?>
            </div>

            <section class="stage-nav-actions">
                <button class="btn btn-outline-primary stage-nav-btn" type="button" data-bs-toggle="modal" data-bs-target="#previousStagesModal">View Previous Stages</button>
                <button class="btn btn-outline-primary stage-nav-btn" type="button" data-bs-toggle="modal" data-bs-target="#pendingStagesModal">View Pending Stages</button>
            </section>
        <?php endif; ?>
    </main>
</div>

<?php foreach ($stages as $stage): ?>
    <?php if (!$isPortfolioInvestment && !$usesFullPayment): ?><?php render_assign_fee_modal($stage, $requestId); ?><?php endif; ?>
    <?php if (!$isPortfolioInvestment && !$usesFullPayment): ?><?php render_no_payment_required_modal($stage, $requestId); ?><?php endif; ?>
    <?php render_admin_stage_update_modal($stage, $requestId); ?>
    <?php render_send_review_modal($stage, $requestId); ?>
    <?php if (!$isPortfolioInvestment && !$usesFullPayment): ?><?php render_confirm_payment_modal($stage, $requestId); ?><?php endif; ?>
    <?php if (!$isPortfolioInvestment && !$usesFullPayment): ?><?php render_reject_payment_modal($stage, $requestId); ?><?php endif; ?>
    <?php if (admin_stage_can_activate($stage, $requestId, $pdo)): ?><?php render_set_active_modal($stage, $requestId); ?><?php endif; ?>
<?php endforeach; ?>
<?php render_admin_stage_compact_list_modal('previousStagesModal', 'Previous Stages', $previousStages, $updatesByStage, $requestId, $pdo, 'previous'); ?>
<?php render_admin_pending_stages_setup_modal($pendingStages, $requestId, !$isPortfolioInvestment && !$usesFullPayment, $requestType, $paymentPlan); ?>
<?php if ($governmentApprovalPending): ?><?php render_record_government_approval_modal($requestId); ?><?php endif; ?>
<?php render_admin_stage_files_modal(); ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('input[type="file"][data-file-count-target]').forEach(function (input) {
        var target = document.querySelector(input.dataset.fileCountTarget);
        var defaultText = target ? target.textContent : '';

        input.addEventListener('change', function () {
            if (!target) {
                return;
            }

            var count = input.files ? input.files.length : 0;
            target.textContent = count > 0 ? count + ' file' + (count === 1 ? '' : 's') + ' selected. Maximum 5MB per file.' : defaultText;
        });
    });

    var filesModal = document.getElementById('adminStageFilesModal');
    if (filesModal) {
        filesModal.addEventListener('show.bs.modal', function (event) {
            var trigger = event.relatedTarget;
            var gallery = filesModal.querySelector('[data-stage-file-gallery]');
            var documents = filesModal.querySelector('[data-stage-document-grid]');
            var empty = filesModal.querySelector('[data-stage-file-empty]');
            var files = [];

            gallery.innerHTML = '';
            documents.innerHTML = '';
            empty.classList.add('d-none');

            try {
                files = JSON.parse(trigger ? (trigger.getAttribute('data-files') || '[]') : '[]');
            } catch (error) {
                files = [];
            }

            files.forEach(function (file) {
                if (file.type === 'image') {
                    var link = document.createElement('a');
                    link.className = 'admin-stage-image-tile';
                    link.href = file.url;
                    link.target = '_blank';
                    link.rel = 'noopener';

                    var image = document.createElement('img');
                    image.src = file.url;
                    image.alt = file.name || 'Stage update image';
                    image.loading = 'lazy';
                    link.appendChild(image);
                    gallery.appendChild(link);
                    return;
                }

                var card = document.createElement('article');
                card.className = 'admin-stage-document-card';

                var icon = document.createElement('i');
                icon.className = 'bi bi-file-earmark-pdf';

                var name = document.createElement('span');
                name.textContent = file.name || 'Document';

                var button = document.createElement('a');
                button.className = 'btn btn-outline-primary btn-sm';
                button.href = file.url;
                button.target = '_blank';
                button.rel = 'noopener';
                button.textContent = 'View Document';

                card.appendChild(icon);
                card.appendChild(name);
                card.appendChild(button);
                documents.appendChild(card);
            });

            gallery.classList.toggle('d-none', gallery.children.length === 0);
            documents.classList.toggle('d-none', documents.children.length === 0);
            empty.classList.toggle('d-none', files.length > 0);
        });
    }

    document.querySelectorAll('[data-stage-payment-setup-form]').forEach(function (form) {
        var fields = form.querySelector('[data-payment-required-fields]');
        var amount = form.querySelector('[data-payment-amount]');

        function syncPaymentFields() {
            var selected = form.querySelector('input[name="payment_requirement"]:checked');
            var requiresPayment = selected && selected.value === 'required';

            if (fields) {
                fields.classList.toggle('d-none', !requiresPayment);
            }

            if (amount) {
                amount.required = requiresPayment;
                if (!requiresPayment) {
                    amount.value = '0';
                } else if (amount.value === '0') {
                    amount.value = '';
                }
            }
        }

        form.querySelectorAll('input[name="payment_requirement"]').forEach(function (input) {
            input.addEventListener('change', syncPaymentFields);
        });

        syncPaymentFields();
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
