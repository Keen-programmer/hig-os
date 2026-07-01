<?php
$page_title = 'Single Buyer Request';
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
$errors = [];
$success = '';
$flashMessages = get_flash_messages();

if (!$request) {
    http_response_code(404);
    require_once __DIR__ . '/../includes/header.php';
    ?>
    <div class="app-layout">
        <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
        <main class="main-content">
            <section class="dashboard-panel module-panel">
                <h1>Request not found</h1>
                <p class="text-muted">This request could not be found.</p>
                <a class="btn btn-primary" href="<?php echo e(app_url('pages/single_buyer_requests.php')); ?>">Back to Requests</a>
            </section>
        </main>
    </div>
    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $formKey = 'admin_single_buyer_' . $action . '_' . $requestId;

    if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    }

    if ($errors === [] && $action === 'update_status') {
        $newStatus = (string) ($_POST['status'] ?? '');
        $statusNote = trim((string) ($_POST['status_note'] ?? ''));
        if (!in_array($newStatus, SINGLE_BUYER_REQUEST_STATUSES, true)) {
            $errors[] = 'Select a valid request status.';
        } elseif ($newStatus === 'rejected' && $statusNote === '') {
            $errors[] = 'Enter a rejection reason.';
        } elseif (
            single_buyer_requires_consultation_fee($request)
            && in_array($newStatus, ['consultation_paid', 'approved', 'in_progress'], true)
            && (string) ($request['consultation_fee_status'] ?? '') !== 'paid'
        ) {
            $errors[] = 'Confirm the consultation payment before moving this request forward.';
        } elseif (
            single_buyer_requires_agreement($request)
            && in_array($newStatus, ['approved', 'in_progress'], true)
            && single_buyer_consultation_ready_for_agreement($request)
            && (string) ($request['agreement_status'] ?? '') !== 'confirmed'
        ) {
            $errors[] = 'Confirm the signed agreement before moving this request forward.';
        } else {
            $paymentStatus = single_buyer_payment_status($request);
            if ((string) $request['request_type'] === 'portfolio_investment') {
                $paymentStatus = match ($newStatus) {
                    'payment_submitted' => 'submitted',
                    'payment_confirmed', 'documentation', 'allocation', 'completed' => 'confirmed',
                    'payment_started' => 'rejected',
                    default => $paymentStatus,
                };
            }
            $statement = $pdo->prepare('UPDATE single_buyer_requests SET status = :status, payment_status = :payment_status WHERE id = :id');
            $statement->execute(['status' => $newStatus, 'payment_status' => $paymentStatus, 'id' => $requestId]);
            if ($newStatus === 'rejected') {
                $statusStatement = $pdo->prepare(
                    "UPDATE single_buyer_requests
                     SET payment_status = 'rejected',
                         full_payment_status = CASE WHEN full_payment_status = 'not_required' THEN full_payment_status ELSE 'rejected' END
                     WHERE id = :id"
                );
                $statusStatement->execute(['id' => $requestId]);
                $stageStatement = $pdo->prepare(
                    "UPDATE turnkey_project_stages
                     SET stage_payment_status = 'rejected'
                     WHERE request_id = :request_id
                       AND stage_payment_status IN ('pending', 'payment_submitted')"
                );
                $stageStatement->execute(['request_id' => $requestId]);
                single_buyer_add_note($pdo, $requestId, (int) ($_SESSION['user_id'] ?? 0), 'Rejection reason: ' . $statusNote);
                releaseRejectedRequestReservation($pdo, $requestId);
            }
            if ((string) $request['request_type'] === 'portfolio_investment' && !empty($request['selected_property_id'])) {
                if ($newStatus === 'payment_confirmed') {
                    $property = single_buyer_get_property_for_reservation($pdo, (int) $request['selected_property_id']);
                    if ($property && (string) ($property['status'] ?? '') === 'Available') {
                        single_buyer_reserve_property_for_request($pdo, $property, (int) $request['buyer_id'], $requestId);
                    }
                } elseif ($newStatus === 'completed') {
                    $propertyStatement = $pdo->prepare("UPDATE properties SET status = 'Sold', reservation_expires_at = NULL WHERE id = :id");
                    $propertyStatement->execute(['id' => (int) $request['selected_property_id']]);
                }
            }
            $stageEvent = $newStatus === 'approved' ? 'request_approved' : 'stage_advanced';
            if (in_array($newStatus, ['submitted', 'under_review'], true)) {
                $stageEvent = 'request_submitted';
            } elseif ($newStatus === 'consultation_assigned') {
                $stageEvent = 'consultation_assigned';
            } elseif ($newStatus === 'consultation_payment_submitted') {
                $stageEvent = 'consultation_payment_submitted';
            } elseif ($newStatus === 'consultation_paid') {
                $stageEvent = 'consultation_paid';
            }
            single_buyer_update_project_stages($pdo, $requestId, (string) $request['request_type'], $stageEvent);
            single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'status_updated', 'HIG updated your request status to ' . single_buyer_status_label($newStatus) . '.');
            invalidateFormToken($formKey);
            set_flash_message('success', 'Request status updated.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    if ($errors === [] && $action === 'assign_fee') {
        $amount = single_buyer_money($_POST['consultation_fee_amount'] ?? null);
        $note = trim((string) ($_POST['consultation_fee_note'] ?? ''));

        if ($amount === null || (float) $amount <= 0) {
            $errors[] = 'Enter a valid consultation fee amount.';
        } else {
            $statement = $pdo->prepare(
                "UPDATE single_buyer_requests
                 SET consultation_fee_amount = :amount,
                     consultation_fee_note = :note,
                     consultation_fee_status = 'assigned',
                     status = 'consultation_assigned'
                 WHERE id = :id"
            );
            $statement->execute([
                'amount' => $amount,
                'note' => $note !== '' ? $note : null,
                'id' => $requestId,
            ]);
            single_buyer_update_project_stages($pdo, $requestId, (string) $request['request_type'], 'consultation_assigned');
            single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'consultation_fee_assigned', 'Your consultation fee is ready for payment.');
            invalidateFormToken($formKey);
            set_flash_message('success', 'Consultation fee assigned.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    if ($errors === [] && $action === 'add_note') {
        $note = trim((string) ($_POST['note'] ?? ''));
        if ($note === '') {
            $errors[] = 'Enter a note before saving.';
        } else {
            single_buyer_add_note($pdo, $requestId, (int) ($_SESSION['user_id'] ?? 0), $note);
            invalidateFormToken($formKey);
            set_flash_message('success', 'Admin note saved.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    if ($errors === [] && $action === 'upload_agreement') {
        if (single_buyer_save_admin_agreement(
            $pdo,
            $request,
            (int) ($_SESSION['user_id'] ?? 0),
            (string) ($_POST['agreement_title'] ?? ''),
            (string) ($_POST['scope_summary'] ?? ''),
            (string) ($_POST['project_duration'] ?? ''),
            (string) ($_POST['agreement_note'] ?? ''),
            $_FILES['agreement_document'] ?? [],
            $errors
        )) {
            invalidateFormToken($formKey);
            set_flash_message('success', 'Contract agreement uploaded. The buyer has been notified.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    if ($errors === [] && $action === 'confirm_agreement') {
        if (single_buyer_confirm_agreement($pdo, $request, (int) ($_SESSION['user_id'] ?? 0))) {
            invalidateFormToken($formKey);
            set_flash_message('success', 'Signed agreement confirmed. Project stages can continue.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
        $errors[] = 'Signed agreement is not ready for confirmation.';
    }

    if ($errors === [] && $action === 'reject_agreement') {
        if (single_buyer_reject_agreement($pdo, $request, (int) ($_SESSION['user_id'] ?? 0), (string) ($_POST['rejection_reason'] ?? ''), $errors)) {
            invalidateFormToken($formKey);
            set_flash_message('success', 'Signed agreement rejected. The buyer can upload a corrected copy.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    if ($errors === [] && $action === 'set_full_payment_amount') {
        $amount = single_buyer_money($_POST['full_payment_amount'] ?? null);
        $note = trim((string) ($_POST['full_payment_note'] ?? ''));

        if ((string) ($request['request_type'] ?? '') === 'portfolio_investment') {
            $errors[] = 'Portfolio investment uses the selected property price as the full payment amount.';
        } elseif (!single_buyer_request_uses_full_payment($request)) {
            $errors[] = 'This request is set to Pay in Stages.';
        } elseif ($amount === null || (float) $amount <= 0) {
            $errors[] = 'Enter a valid full payment amount.';
        } elseif ($note === '') {
            $errors[] = 'Enter what this full payment covers.';
        } else {
            $statement = $pdo->prepare(
                "UPDATE single_buyer_requests
                 SET full_payment_amount = :amount,
                     full_payment_note = :note,
                     full_payment_status = 'quote_sent'
                 WHERE id = :id AND payment_plan = 'full'"
            );
            $statement->execute([
                'amount' => $amount,
                'note' => $note !== '' ? $note : null,
                'id' => $requestId,
            ]);
            single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'full_payment_quote_sent', 'HIG has sent your full payment quote.');
            create_notification($pdo, 'buyer', (int) $request['buyer_id'], 'Full payment quote ready', 'Your full payment amount is ready. Upload payment proof when you have made payment.', 'warning', 'single_buyer_request', $requestId);
            invalidateFormToken($formKey);
            set_flash_message('success', 'Full payment quote sent.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    if ($errors === [] && $action === 'confirm_full_payment') {
        if (single_buyer_confirm_full_payment($pdo, $request)) {
            single_buyer_update_project_stages($pdo, $requestId, (string) $request['request_type'], (string) $request['request_type'] === 'portfolio_investment' ? 'portfolio_payment_confirmed' : 'consultation_paid');
            invalidateFormToken($formKey);
            set_flash_message('success', 'Full payment confirmed. Stage payments are now disabled for this request.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
        $errors[] = 'Full payment proof is not ready for confirmation.';
    }

    if ($errors === [] && $action === 'reject_full_payment') {
        $reason = trim((string) ($_POST['rejection_reason'] ?? ''));
        if ($reason === '') {
            $errors[] = 'Enter a rejection reason.';
        } elseif (single_buyer_reject_full_payment($pdo, $request, $reason)) {
            invalidateFormToken($formKey);
            set_flash_message('success', 'Full payment rejected. The request was closed and the reservation was released.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        } else {
            $errors[] = 'Full payment proof is not ready for rejection.';
        }
    }

    if ($errors === [] && $action === 'confirm_payment') {
        $proofStatement = $pdo->prepare(
            "SELECT COUNT(*) FROM buyer_project_documents
             WHERE request_id = :request_id
               AND document_type = 'consultation_payment_proof'"
        );
        $proofStatement->execute(['request_id' => $requestId]);

        if (!single_buyer_requires_consultation_fee($request)) {
            $errors[] = 'This request does not use consultation fee confirmation.';
        } elseif ((int) $proofStatement->fetchColumn() <= 0) {
            $errors[] = 'Payment proof must be uploaded before confirmation.';
        } else {
            $statement = $pdo->prepare(
                "UPDATE single_buyer_requests
                 SET consultation_fee_status = 'paid', status = 'consultation_paid'
                 WHERE id = :id"
            );
            $statement->execute(['id' => $requestId]);
            single_buyer_update_project_stages($pdo, $requestId, (string) $request['request_type'], 'consultation_paid');
            single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'consultation_payment_confirmed', 'HIG has confirmed your consultation payment.');
            invalidateFormToken($formKey);
            set_flash_message('success', 'Consultation payment confirmed and project stages created.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    if ($errors === [] && $action === 'confirm_portfolio_payment') {
        if ((string) $request['request_type'] !== 'portfolio_investment') {
            $errors[] = 'This action is only available for portfolio investments.';
        } else {
            $pdo->beginTransaction();
            try {
                $statement = $pdo->prepare("UPDATE single_buyer_requests SET status = 'payment_confirmed', payment_status = 'confirmed' WHERE id = :id");
                $statement->execute(['id' => $requestId]);

                if (!empty($request['selected_property_id'])) {
                    $property = single_buyer_get_property_for_reservation($pdo, (int) $request['selected_property_id']);
                    if ($property && (string) ($property['status'] ?? '') === 'Available') {
                        single_buyer_reserve_property_for_request($pdo, $property, (int) $request['buyer_id'], $requestId);
                    }
                }

                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            single_buyer_update_project_stages($pdo, $requestId, 'portfolio_investment', 'portfolio_payment_confirmed');
            single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'portfolio_payment_confirmed', 'HIG has confirmed your portfolio investment payment.');
            invalidateFormToken($formKey);
            set_flash_message('success', 'Portfolio payment confirmed. The selected property remains reserved.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    if ($errors === [] && $action === 'reject_portfolio_payment') {
        $reason = trim((string) ($_POST['rejection_reason'] ?? ''));

        if ((string) $request['request_type'] !== 'portfolio_investment') {
            $errors[] = 'This action is only available for portfolio investments.';
        } elseif ($reason === '') {
            $errors[] = 'Enter a rejection reason.';
        } else {
            $statement = $pdo->prepare(
                "UPDATE single_buyer_requests
                 SET status = 'rejected',
                     payment_status = 'rejected',
                     full_payment_status = CASE WHEN full_payment_status = 'not_required' THEN full_payment_status ELSE 'rejected' END
                 WHERE id = :id"
            );
            $statement->execute(['id' => $requestId]);
            $stageStatement = $pdo->prepare(
                "UPDATE turnkey_project_stages
                 SET stage_payment_status = 'rejected'
                 WHERE request_id = :request_id
                   AND stage_payment_status IN ('pending', 'payment_submitted')"
            );
            $stageStatement->execute(['request_id' => $requestId]);
            single_buyer_add_note($pdo, $requestId, (int) ($_SESSION['user_id'] ?? 0), 'Portfolio payment rejection reason: ' . $reason);
            releaseRejectedRequestReservation($pdo, $requestId);
            single_buyer_update_project_stages($pdo, $requestId, 'portfolio_investment', 'request_submitted');
            $message = 'HIG could not approve your portfolio payment proof. This request could not continue. Reason: ' . $reason;
            single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'portfolio_payment_rejected', $message);
            create_notification($pdo, 'buyer', (int) $request['buyer_id'], 'Request not approved', $message, 'danger', 'single_buyer_request', $requestId);
            invalidateFormToken($formKey);
            set_flash_message('success', 'Portfolio payment rejected. The request was closed and the reservation was released.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    if ($errors === [] && $action === 'move_portfolio_stage') {
        $newStatus = (string) ($_POST['portfolio_status'] ?? '');
        $allowedPortfolioStatuses = ['documentation', 'allocation', 'completed'];

        if ((string) $request['request_type'] !== 'portfolio_investment') {
            $errors[] = 'This action is only available for portfolio investments.';
        } elseif (!in_array($newStatus, $allowedPortfolioStatuses, true)) {
            $errors[] = 'Select a valid portfolio stage.';
        } else {
            $pdo->beginTransaction();
            try {
                $paymentStatus = in_array($newStatus, ['documentation', 'allocation', 'completed'], true) ? 'confirmed' : single_buyer_payment_status($request);
                $statement = $pdo->prepare('UPDATE single_buyer_requests SET status = :status, payment_status = :payment_status WHERE id = :id');
                $statement->execute(['status' => $newStatus, 'payment_status' => $paymentStatus, 'id' => $requestId]);

                if ($newStatus === 'completed' && !empty($request['selected_property_id'])) {
                    $propertyStatement = $pdo->prepare("UPDATE properties SET status = 'Sold', reservation_expires_at = NULL WHERE id = :id");
                    $propertyStatement->execute(['id' => (int) $request['selected_property_id']]);
                }

                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            single_buyer_update_project_stages($pdo, $requestId, 'portfolio_investment', 'portfolio_payment_confirmed');
            single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'portfolio_stage_updated', 'HIG moved your portfolio investment to ' . single_buyer_status_label($newStatus) . '.');
            invalidateFormToken($formKey);
            set_flash_message('success', 'Portfolio investment stage updated.');
            header('Location: ' . app_url('pages/single_buyer_request_view.php?id=' . $requestId));
            exit;
        }
    }

    $request = single_buyer_get_request($pdo, $requestId);
}

if ($request) {
    single_buyer_sync_project_stages($pdo, $request);
}

$documents = single_buyer_get_documents($pdo, $requestId);
$notes = single_buyer_get_notes($pdo, $requestId);
$stages = single_buyer_get_request_stages($pdo, $requestId);
$progress = single_buyer_stage_progress($stages, (string) $request['request_type']);
$activeStage = null;
foreach ($stages as $stage) {
    if (($stage['status'] ?? '') === 'active') {
        $activeStage = $stage;
        break;
    }
}
$latestStageUpdate = $stages !== [] ? (single_buyer_get_stage_updates($pdo, $requestId)[0] ?? null) : null;
$hasPaymentProof = count(array_filter($documents, fn($document) => ($document['document_type'] ?? '') === 'consultation_payment_proof')) > 0;
$portfolioPaymentProof = single_buyer_latest_portfolio_payment_proof($documents);
$fullPaymentProof = single_buyer_latest_full_payment_proof($documents);
$usesFullPayment = single_buyer_request_uses_full_payment($request);
$isPortfolioInvestment = (string) ($request['request_type'] ?? '') === 'portfolio_investment';
$agreement = single_buyer_get_agreement($pdo, $requestId);
$agreementStatus = (string) ($agreement['status'] ?? 'pending_admin_upload');
$requiresAgreement = single_buyer_requires_agreement($request);
$agreementReadyForAdmin = $requiresAgreement && single_buyer_consultation_ready_for_agreement($request);
$portfolioPropertyId = !empty($request['selected_property_id']) ? (int) $request['selected_property_id'] : null;
if ($isPortfolioInvestment) {
    single_buyer_mark_portfolio_inquiries_reviewed($pdo, $requestId, $portfolioPropertyId);
}
$portfolioInquiries = $isPortfolioInvestment ? single_buyer_get_portfolio_inquiries($pdo, $requestId, $portfolioPropertyId) : [];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Single Buyer Review</span>
                <h1><?php echo e((string) $request['title']); ?></h1>
                <p><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?> submitted by <?php echo e((string) $request['buyer_name']); ?>.</p>
            </div>
            <a class="btn btn-outline-primary" href="<?php echo e(app_url('pages/single_buyer_requests.php')); ?>"><i class="bi bi-arrow-left"></i> Requests</a>
        </header>

        <?php foreach ($flashMessages as $flash): ?><div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div><?php endforeach; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
        <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>

        <section class="kpi-grid">
            <div class="kpi-card"><div class="kpi-icon bg-blue"><i class="bi bi-person"></i></div><span>Buyer</span><strong><?php echo e((string) $request['buyer_name']); ?></strong><p><?php echo e((string) $request['buyer_email']); ?></p></div>
            <div class="kpi-card"><div class="kpi-icon bg-green"><i class="bi bi-clock"></i></div><span>Status</span><strong><?php echo e(single_buyer_status_label((string) $request['status'])); ?></strong><p>Current request status</p></div>
            <div class="kpi-card"><div class="kpi-icon bg-amber"><i class="bi bi-wallet2"></i></div><span><?php echo $isPortfolioInvestment ? 'Payment Status' : 'Fee Status'; ?></span><strong><?php echo e($isPortfolioInvestment ? single_buyer_full_payment_status_label_for_request($request) : single_buyer_consultation_fee_status_label((string) $request['consultation_fee_status'])); ?></strong><p><?php echo e($isPortfolioInvestment ? single_buyer_format_money($request['full_payment_amount'] ?? $request['budget'] ?? null) : single_buyer_format_money($request['consultation_fee_amount'] ?? null)); ?></p></div>
            <div class="kpi-card"><div class="kpi-icon bg-red"><i class="bi bi-calendar"></i></div><span>Submitted</span><strong><?php echo e(date('M j, Y', strtotime((string) $request['created_at']))); ?></strong><p>Single Buyer Portal</p></div>
        </section>

        <div class="row g-4">
            <div class="col-lg-8">
                <section class="dashboard-panel module-panel">
                    <div class="section-heading"><div><span class="page-kicker">Details</span><h2>Request Details</h2></div></div>
                    <div class="row g-3">
                        <div class="col-md-6"><strong>Location</strong><p><?php echo e(single_buyer_request_location($request)); ?></p></div>
                        <div class="col-md-6"><strong>Budget</strong><p><?php echo e(single_buyer_format_money($request['budget'] ?? null)); ?></p></div>
                        <div class="col-md-6"><strong><?php echo $isPortfolioInvestment ? 'Payment Type' : 'Payment Preference'; ?></strong><p><?php echo e($isPortfolioInvestment ? 'Full Property Payment' : single_buyer_payment_plan_label((string) ($request['payment_plan'] ?? 'staged'))); ?></p></div>
                        <div class="col-md-6"><strong>Land Size</strong><p><?php echo e((string) ($request['land_size'] ?: 'Not set')); ?></p></div>
                        <div class="col-md-6"><strong>What Buyer Wants</strong><p><?php echo e((string) ($request['property_type'] ?: 'Not set')); ?></p></div>
                        <?php if (!empty($request['selected_property_title'])): ?><div class="col-md-6"><strong>Selected Property</strong><p><?php echo e((string) $request['selected_property_title']); ?><?php if (!empty($request['selected_property_id'])): ?> <a href="<?php echo e(app_url('pages/property_view.php?id=' . (int) $request['selected_property_id'])); ?>">View land</a><?php endif; ?></p></div><?php endif; ?>
                        <?php if (!empty($request['selected_design_title'])): ?><div class="col-md-6"><strong>Selected Design</strong><p><?php echo e((string) $request['selected_design_title']); ?></p></div><?php endif; ?>
                        <div class="col-12"><strong>Description</strong><p><?php echo nl2br(e((string) ($request['description'] ?: 'No description provided.'))); ?></p></div>
                    </div>
                </section>

                <section class="dashboard-panel module-panel">
                    <div class="section-heading"><div><span class="page-kicker">Documents</span><h2>Uploaded Documents</h2></div></div>
                    <?php if ($documents === []): ?>
                        <p class="text-muted mb-0">No documents uploaded yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle crm-table">
                                <thead><tr><th>Type</th><th>Uploaded By</th><th>Date</th><th class="text-end">File</th></tr></thead>
                                <tbody>
                                <?php foreach ($documents as $document): ?>
                                    <tr>
                                        <td><?php echo e(ucwords(str_replace('_', ' ', (string) $document['document_type']))); ?></td>
                                        <td><?php echo e(ucfirst((string) $document['uploaded_by'])); ?></td>
                                        <td><?php echo e(date('M j, Y', strtotime((string) $document['created_at']))); ?></td>
                                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo e(app_url((string) $document['file_path'])); ?>" target="_blank" rel="noopener">Open</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <?php if ($isPortfolioInvestment): ?>
                    <section class="dashboard-panel module-panel">
                        <div class="section-heading"><div><span class="page-kicker">Land Inquiries</span><h2>Buyer Land Inquiries</h2></div></div>
                        <?php if ($portfolioInquiries === []): ?>
                            <p class="text-muted mb-0">No inquiry has been sent for this land yet.</p>
                        <?php else: ?>
                            <div class="single-admin-inquiry-list">
                                <?php foreach ($portfolioInquiries as $inquiry): ?>
                                    <article class="border rounded-3 p-3 mb-2">
                                        <div class="d-flex justify-content-between gap-3 flex-wrap">
                                            <div>
                                                <strong><?php echo e((string) ($inquiry['buyer_name'] ?: $request['buyer_name'])); ?></strong>
                                                <small class="d-block text-muted">
                                                    <?php echo e((string) ($inquiry['buyer_email'] ?: $request['buyer_email'])); ?>
                                                    <?php echo !empty($inquiry['buyer_phone']) ? ' - ' . e((string) $inquiry['buyer_phone']) : ''; ?>
                                                </small>
                                            </div>
                                            <div class="text-end">
                                                <span class="badge <?php echo e(single_buyer_inquiry_status_badge_class((string) $inquiry['status'])); ?>"><?php echo e(ucwords(str_replace('_', ' ', (string) $inquiry['status']))); ?></span>
                                                <small class="d-block text-muted"><?php echo e(date('M j, Y g:ia', strtotime((string) $inquiry['created_at']))); ?></small>
                                            </div>
                                        </div>
                                        <h3 class="fs-6 mt-3 mb-2"><?php echo e((string) $inquiry['subject']); ?></h3>
                                        <p class="mb-0"><?php echo nl2br(e((string) $inquiry['message'])); ?></p>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <section class="dashboard-panel module-panel">
                    <div class="section-heading"><div><span class="page-kicker">Notes</span><h2>Admin Notes</h2></div></div>
                    <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" class="mb-4" data-prevent-double-submit>
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="action" value="add_note">
                        <?php echo form_token_input('admin_single_buyer_add_note_' . $requestId); ?>
                        <label class="form-label" for="note">Add Note</label>
                        <textarea class="form-control mb-3" id="note" name="note" rows="4"></textarea>
                        <button class="btn btn-primary" type="submit">Save Note</button>
                    </form>
                    <?php if ($notes === []): ?>
                        <p class="text-muted mb-0">No admin notes yet.</p>
                    <?php else: ?>
                        <?php foreach ($notes as $note): ?>
                            <div class="border rounded-3 p-3 mb-2">
                                <strong><?php echo e((string) ($note['admin_name'] ?: 'Admin')); ?></strong>
                                <small class="d-block text-muted"><?php echo e(date('M j, Y g:ia', strtotime((string) $note['created_at']))); ?></small>
                                <p class="mb-0 mt-2"><?php echo nl2br(e((string) $note['note'])); ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
            </div>

            <div class="col-lg-4">
                <section class="dashboard-panel module-panel">
                    <div class="section-heading"><div><span class="page-kicker">Actions</span><h2>Review Actions</h2></div></div>
                    <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" class="mb-4" data-prevent-double-submit>
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="action" value="update_status">
                        <?php echo form_token_input('admin_single_buyer_update_status_' . $requestId); ?>
                        <label class="form-label" for="status">Request Status</label>
                        <select class="form-select mb-3" id="status" name="status">
                            <?php foreach (SINGLE_BUYER_REQUEST_STATUSES as $status): ?>
                                <option value="<?php echo e($status); ?>" <?php echo (string) $request['status'] === $status ? 'selected' : ''; ?>><?php echo e(single_buyer_status_label($status)); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label class="form-label" for="status_note">Rejection Reason</label>
                        <textarea class="form-control mb-3" id="status_note" name="status_note" rows="3" placeholder="Required when setting status to Rejected"></textarea>
                        <button class="btn btn-outline-primary w-100" type="submit">Update Status</button>
                    </form>

                    <div class="border rounded-3 p-3 mb-4">
                        <strong class="d-block mb-2"><?php echo $isPortfolioInvestment ? 'Payment Type' : 'Payment Preference'; ?></strong>
                        <p class="mb-0"><?php echo e(single_buyer_payment_type_label($request)); ?></p>
                    </div>

                    <?php if ($requiresAgreement): ?>
                        <div class="border rounded-3 p-3 mb-4">
                            <div class="d-flex justify-content-between gap-2 align-items-start mb-3">
                                <div>
                                    <strong class="d-block">Contract Agreement</strong>
                                    <small class="text-muted">Required before project stages begin.</small>
                                </div>
                                <span class="badge <?php echo e(single_buyer_agreement_status_badge_class($agreementStatus)); ?>"><?php echo e(single_buyer_agreement_status_label($agreementStatus)); ?></span>
                            </div>

                            <?php if (!$agreementReadyForAdmin): ?>
                                <p class="text-muted mb-0">Contract agreement will be available after consultation payment is confirmed.</p>
                            <?php elseif (!$agreement || in_array($agreementStatus, ['pending_admin_upload'], true)): ?>
                                <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" enctype="multipart/form-data" data-prevent-double-submit>
                                    <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                                    <input type="hidden" name="action" value="upload_agreement">
                                    <?php echo form_token_input('admin_single_buyer_upload_agreement_' . $requestId); ?>
                                    <label class="form-label" for="agreement_title">Agreement Title</label>
                                    <input class="form-control mb-3" id="agreement_title" name="agreement_title" maxlength="190" required>
                                    <label class="form-label" for="scope_summary">Scope Summary</label>
                                    <textarea class="form-control mb-3" id="scope_summary" name="scope_summary" rows="3"></textarea>
                                    <label class="form-label" for="project_duration">Project Duration</label>
                                    <input class="form-control mb-3" id="project_duration" name="project_duration" maxlength="100">
                                    <label class="form-label" for="agreement_note">Note to Buyer</label>
                                    <textarea class="form-control mb-3" id="agreement_note" name="agreement_note" rows="3"></textarea>
                                    <label class="form-label" for="agreement_document">Upload Agreement Document</label>
                                    <input class="form-control mb-3" id="agreement_document" type="file" name="agreement_document" accept=".pdf,.doc,.docx" required>
                                    <small class="text-muted d-block mb-3">PDF, DOC, or DOCX. Max 10MB.</small>
                                    <button class="btn btn-primary w-100" type="submit">Upload Agreement</button>
                                </form>
                            <?php else: ?>
                                <div class="mb-3">
                                    <strong class="d-block"><?php echo e((string) ($agreement['agreement_title'] ?? 'Contract Agreement')); ?></strong>
                                    <?php if (!empty($agreement['scope_summary'])): ?><small class="text-muted d-block"><?php echo e((string) $agreement['scope_summary']); ?></small><?php endif; ?>
                                    <?php if (!empty($agreement['project_duration'])): ?><small class="text-muted d-block">Duration: <?php echo e((string) $agreement['project_duration']); ?></small><?php endif; ?>
                                </div>
                                <a class="btn btn-outline-primary w-100 mb-2" href="<?php echo e(app_url((string) $agreement['admin_file_path'])); ?>" target="_blank" rel="noopener">View Original Agreement</a>

                                <?php if ($agreementStatus === 'awaiting_buyer_signature'): ?>
                                    <p class="text-muted mb-0">Waiting for the buyer to upload a signed copy.</p>
                                <?php elseif ($agreementStatus === 'signed_submitted'): ?>
                                    <div class="alert alert-info">
                                        <strong>Signed Agreement Submitted</strong>
                                        <p class="mb-0">Open the signed copy before confirming or rejecting it.</p>
                                    </div>
                                    <?php if (!empty($agreement['signed_file_path'])): ?><a class="btn btn-outline-primary w-100 mb-3" href="<?php echo e(app_url((string) $agreement['signed_file_path'])); ?>" target="_blank" rel="noopener">View Signed Agreement</a><?php endif; ?>
                                    <button class="btn btn-success w-100 mb-2" type="button" data-bs-toggle="modal" data-bs-target="#confirmAgreementModal">Confirm Agreement</button>
                                    <button class="btn btn-outline-danger w-100" type="button" data-bs-toggle="modal" data-bs-target="#rejectAgreementModal">Reject Agreement</button>
                                <?php elseif ($agreementStatus === 'confirmed'): ?>
                                    <?php if (!empty($agreement['signed_file_path'])): ?><a class="btn btn-outline-primary w-100 mb-2" href="<?php echo e(app_url((string) $agreement['signed_file_path'])); ?>" target="_blank" rel="noopener">View Signed Agreement</a><?php endif; ?>
                                    <p class="text-muted mb-0">Agreement confirmed. Project stages can continue.</p>
                                <?php elseif ($agreementStatus === 'rejected'): ?>
                                    <p class="text-muted mb-0">Waiting for the buyer to upload a corrected signed agreement.</p>
                                    <?php if (!empty($agreement['rejection_reason'])): ?><div class="alert alert-danger mt-3 mb-0"><?php echo e((string) $agreement['rejection_reason']); ?></div><?php endif; ?>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($usesFullPayment): ?>
                        <div class="border rounded-3 p-3 mb-4">
                            <div class="d-flex justify-content-between gap-2 align-items-start mb-3">
                                <div>
                                    <strong class="d-block"><?php echo $isPortfolioInvestment ? 'Full Property Payment' : (((string) ($request['full_payment_status'] ?? '') === 'pending') ? 'Full Payment Quote Required' : 'Full Payment Setup'); ?></strong>
                                    <small class="text-muted"><?php echo e(single_buyer_full_payment_status_label_for_request($request)); ?></small>
                                </div>
                                <span class="badge <?php echo e(single_buyer_full_payment_status_badge_class((string) ($request['full_payment_status'] ?? 'pending'))); ?>"><?php echo e(single_buyer_full_payment_status_label_for_request($request)); ?></span>
                            </div>
                            <?php if ($isPortfolioInvestment): ?>
                                <div class="mb-3">
                                    <small class="text-muted d-block">Property Price</small>
                                    <strong><?php echo e(single_buyer_format_money($request['full_payment_amount'] ?? $request['budget'] ?? null)); ?></strong>
                                </div>
                            <?php else: ?>
                                <?php if ((string) ($request['full_payment_status'] ?? '') === 'pending'): ?>
                                    <div class="alert alert-warning">
                                        <strong>Full Payment Quote Required</strong>
                                        <p class="mb-0">This buyer wants to make full payment. Set the total project cost so the buyer can proceed.</p>
                                    </div>
                                <?php endif; ?>
                                <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" class="mb-3" data-prevent-double-submit>
                                    <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                                    <input type="hidden" name="action" value="set_full_payment_amount">
                                    <?php echo form_token_input('admin_single_buyer_set_full_payment_amount_' . $requestId); ?>
                                    <label class="form-label" for="full_payment_amount">Full Payment Amount</label>
                                    <input class="form-control mb-3" id="full_payment_amount" name="full_payment_amount" type="number" min="1" step="0.01" inputmode="decimal" value="<?php echo e((string) ($request['full_payment_amount'] ?? '')); ?>" required>
                                    <label class="form-label" for="full_payment_note">Payment Note / What this covers</label>
                                    <textarea class="form-control mb-3" id="full_payment_note" name="full_payment_note" rows="3" required><?php echo e((string) ($request['full_payment_note'] ?? '')); ?></textarea>
                                    <button class="btn btn-primary w-100" type="submit">Send Full Payment Quote</button>
                                </form>
                            <?php endif; ?>

                            <?php if ($fullPaymentProof): ?>
                                <a class="btn btn-outline-primary w-100 mb-3" href="<?php echo e(app_url((string) $fullPaymentProof['file_path'])); ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-check"></i> View Payment Proof</a>
                            <?php endif; ?>

                            <?php if ((string) ($request['full_payment_status'] ?? '') === 'payment_submitted'): ?>
                                <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" class="mb-3" data-prevent-double-submit>
                                    <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                                    <input type="hidden" name="action" value="confirm_full_payment">
                                    <?php echo form_token_input('admin_single_buyer_confirm_full_payment_' . $requestId); ?>
                                    <button class="btn btn-success w-100" type="submit"><i class="bi bi-check-circle"></i> <?php echo $isPortfolioInvestment ? 'Confirm Full Property Payment' : 'Confirm Full Payment'; ?></button>
                                </form>
                                <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" data-prevent-double-submit>
                                    <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                                    <input type="hidden" name="action" value="reject_full_payment">
                                    <?php echo form_token_input('admin_single_buyer_reject_full_payment_' . $requestId); ?>
                                    <label class="form-label" for="full_payment_rejection_reason">Reject Reason</label>
                                    <textarea class="form-control mb-3" id="full_payment_rejection_reason" name="rejection_reason" rows="3" required></textarea>
                                    <button class="btn btn-outline-danger w-100" type="submit"><?php echo $isPortfolioInvestment ? 'Reject Full Property Payment' : 'Reject Full Payment'; ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="border rounded-3 p-3 mb-4">
                            <strong class="d-block mb-2">Stage payment workflow is enabled.</strong>
                            <a class="btn btn-primary w-100" href="<?php echo e(app_url('admin/single_buyer_project_stages.php?id=' . $requestId)); ?>"><i class="bi bi-kanban"></i> Manage Project Stages</a>
                        </div>
                    <?php endif; ?>

                    <?php if (!$isPortfolioInvestment && !$usesFullPayment): ?>
                        <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" class="mb-4" data-prevent-double-submit>
                            <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                            <input type="hidden" name="action" value="assign_fee">
                            <?php echo form_token_input('admin_single_buyer_assign_fee_' . $requestId); ?>
                            <label class="form-label" for="consultation_fee_amount">Consultation Fee Amount</label>
                            <input class="form-control mb-3" id="consultation_fee_amount" name="consultation_fee_amount" inputmode="decimal" value="<?php echo e((string) ($request['consultation_fee_amount'] ?? '')); ?>">
                            <label class="form-label" for="consultation_fee_note">Fee Note</label>
                            <textarea class="form-control mb-3" id="consultation_fee_note" name="consultation_fee_note" rows="3"><?php echo e((string) ($request['consultation_fee_note'] ?? '')); ?></textarea>
                            <button class="btn btn-primary w-100" type="submit">Assign Consultation Fee</button>
                        </form>

                        <?php if ($hasPaymentProof && (string) $request['consultation_fee_status'] !== 'paid'): ?>
                            <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" data-prevent-double-submit>
                                <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                                <input type="hidden" name="action" value="confirm_payment">
                                <?php echo form_token_input('admin_single_buyer_confirm_payment_' . $requestId); ?>
                                <button class="btn btn-success w-100" type="submit"><i class="bi bi-check-circle"></i> Confirm Consultation Payment</button>
                            </form>
                        <?php endif; ?>
                    <?php elseif (!$usesFullPayment): ?>
                        <div class="border rounded-3 p-3 mb-4">
                            <strong class="d-block mb-2">Portfolio Payment Proof</strong>
                            <?php if ($portfolioPaymentProof): ?>
                                <a class="btn btn-outline-primary w-100 mb-3" href="<?php echo e(app_url((string) $portfolioPaymentProof['file_path'])); ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-check"></i> View Payment Proof</a>
                                <?php if ((string) $request['status'] === 'payment_submitted'): ?>
                                    <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" class="mb-3" data-prevent-double-submit>
                                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                                        <input type="hidden" name="action" value="confirm_portfolio_payment">
                                        <?php echo form_token_input('admin_single_buyer_confirm_portfolio_payment_' . $requestId); ?>
                                        <button class="btn btn-success w-100" type="submit"><i class="bi bi-check-circle"></i> Confirm Payment</button>
                                    </form>
                                    <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" data-prevent-double-submit>
                                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                                        <input type="hidden" name="action" value="reject_portfolio_payment">
                                        <?php echo form_token_input('admin_single_buyer_reject_portfolio_payment_' . $requestId); ?>
                                        <label class="form-label" for="rejection_reason">Reject Reason</label>
                                        <textarea class="form-control mb-3" id="rejection_reason" name="rejection_reason" rows="3" required></textarea>
                                        <button class="btn btn-outline-danger w-100" type="submit">Reject Payment Proof</button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <p class="text-muted mb-0">No portfolio payment proof uploaded yet.</p>
                            <?php endif; ?>
                        </div>

                        <?php if (in_array((string) $request['status'], ['payment_confirmed', 'documentation', 'allocation'], true)): ?>
                            <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" data-prevent-double-submit>
                                <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                                <input type="hidden" name="action" value="move_portfolio_stage">
                                <?php echo form_token_input('admin_single_buyer_move_portfolio_stage_' . $requestId); ?>
                                <label class="form-label" for="portfolio_status">Move Portfolio Stage</label>
                                <select class="form-select mb-3" id="portfolio_status" name="portfolio_status">
                                    <option value="documentation" <?php echo (string) $request['status'] === 'documentation' ? 'selected' : ''; ?>>Documentation</option>
                                    <option value="allocation" <?php echo (string) $request['status'] === 'allocation' ? 'selected' : ''; ?>>Allocation</option>
                                    <option value="completed">Completed</option>
                                </select>
                                <button class="btn btn-primary w-100" type="submit">Update Portfolio Stage</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>

                <section class="dashboard-panel module-panel">
                    <div class="section-heading">
                        <div>
                            <span class="page-kicker">Project Progress</span>
                            <h2>Stage Summary</h2>
                        </div>
                    </div>
                    <div class="single-progress-track mb-3"><div style="width: <?php echo (int) $progress; ?>%"></div></div>
                    <div class="row g-3 mb-3">
                        <div class="col-12">
                            <strong>Current Stage</strong>
                            <p class="mb-0"><?php echo e($stages === [] ? 'Stages not created yet' : (string) ($activeStage['stage_name'] ?? 'No active stage')); ?></p>
                        </div>
                        <div class="col-12">
                            <strong>Progress</strong>
                            <p class="mb-0"><?php echo (int) $progress; ?>% complete</p>
                        </div>
                        <div class="col-12">
                            <strong>Last Update</strong>
                            <p class="mb-0"><?php echo $latestStageUpdate ? e(date('M j, Y g:ia', strtotime((string) $latestStageUpdate['created_at']))) : 'No stage update yet'; ?></p>
                        </div>
                    </div>
                    <a class="btn btn-primary w-100" href="<?php echo e(app_url('admin/single_buyer_project_stages.php?id=' . $requestId)); ?>">
                        <i class="bi bi-kanban"></i> <?php echo $isPortfolioInvestment ? 'View Portfolio Stages' : 'Manage Project Stages'; ?>
                    </a>
                </section>
            </div>
        </div>
    </main>
</div>

<?php if ($requiresAgreement && $agreementStatus === 'signed_submitted'): ?>
    <div class="modal fade" id="confirmAgreementModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Confirm Agreement?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="action" value="confirm_agreement">
                        <?php echo form_token_input('admin_single_buyer_confirm_agreement_' . $requestId); ?>
                        <p>Are you sure you want to confirm this agreement?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-success" type="submit">Yes, Confirm Agreement</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="rejectAgreementModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post" action="<?php echo e(app_url('pages/single_buyer_request_view.php')); ?>" data-prevent-double-submit>
                    <div class="modal-header">
                        <h2 class="modal-title fs-5">Reject Agreement?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
                        <input type="hidden" name="action" value="reject_agreement">
                        <?php echo form_token_input('admin_single_buyer_reject_agreement_' . $requestId); ?>
                        <label class="form-label" for="agreement_rejection_reason">Rejection Reason</label>
                        <textarea class="form-control" id="agreement_rejection_reason" name="rejection_reason" rows="4" required></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-danger" type="submit">Reject Agreement</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
