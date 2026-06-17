<?php
$page_title = 'New Group Application';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_group_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);

$propertyId = (int) ($_GET['property_id'] ?? ($_POST['property_id'] ?? 0));
if ($propertyId > 0) {
    sync_property_status_from_group_purchase($pdo, $propertyId);
}
$property = $propertyId > 0 ? get_property($pdo, $propertyId) : null;

if (!$property) {
    http_response_code(404);
    exit('Property not found.');
}

$userStatement = $pdo->prepare('SELECT * FROM group_users WHERE id = :id AND account_status = :status LIMIT 1');
$userStatement->execute([
    'id' => (int) $_SESSION['group_user_id'],
    'status' => 'Active',
]);
$groupUser = $userStatement->fetch();

if (!$groupUser) {
    unset($_SESSION['group_user_id'], $_SESSION['group_user_name'], $_SESSION['group_user_email']);
    header('Location: ' . app_url('pages/group_login.php'));
    exit;
}

$errors = [];
$old = $_POST;
$propertyUnavailableMessage = 'This property is no longer available for group purchase.';
$propertyHasActiveGroupPurchase = property_has_active_group_purchase($pdo, $propertyId);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($property['status'] ?? '') !== 'Available' || $propertyHasActiveGroupPurchase)) {
    $errors[] = $propertyUnavailableMessage;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $groupName = trim((string) ($_POST['group_name'] ?? ''));
    $groupCategory = trim((string) ($_POST['group_category'] ?? ''));
    $groupPurchaseReason = trim((string) ($_POST['group_purchase_reason'] ?? ''));
    $numberOfContributors = (int) ($_POST['number_of_contributors'] ?? 0);
    $purpose = trim((string) ($_POST['purpose'] ?? ''));
    $preferredPaymentPlan = trim((string) ($_POST['preferred_payment_plan'] ?? ''));
    $isRegisteredCooperative = !empty($_POST['is_registered_cooperative']) ? 1 : 0;
    $cooperativeName = trim((string) ($_POST['cooperative_name'] ?? ''));
    $cooperativeRegistrationNumber = trim((string) ($_POST['cooperative_registration_number'] ?? ''));

    $leaderNationality = trim((string) ($_POST['leader_nationality'] ?? ''));
    $leaderNin = trim((string) ($_POST['leader_nin'] ?? ''));
    $leaderAddress = trim((string) ($_POST['leader_address'] ?? ''));
    $leaderOwnershipPercentage = (float) preg_replace('/[^\d.]/', '', (string) ($_POST['leader_ownership_percentage'] ?? '0'));

    $contributorNames = $_POST['contributor_full_name'] ?? [];
    $contributorPhones = $_POST['contributor_phone'] ?? [];
    $contributorEmails = $_POST['contributor_email'] ?? [];
    $contributorNationalities = $_POST['contributor_nationality'] ?? [];
    $contributorRelationships = $_POST['relationship_to_leader'] ?? [];
    $contributorPercentages = $_POST['ownership_percentage'] ?? [];

    $contributors = [];
    $ownershipTotal = $leaderOwnershipPercentage;
    $totalPropertyCost = (float) $property['price'];

    foreach ($contributorNames as $index => $name) {
        $fullName = trim((string) $name);
        $phone = trim((string) ($contributorPhones[$index] ?? ''));
        $email = trim((string) ($contributorEmails[$index] ?? ''));
        $nationality = trim((string) ($contributorNationalities[$index] ?? ''));
        $relationship = trim((string) ($contributorRelationships[$index] ?? ''));
        $percentage = (float) preg_replace('/[^\d.]/', '', (string) ($contributorPercentages[$index] ?? '0'));

        if ($fullName === '' && $phone === '' && $nationality === '' && $percentage <= 0) {
            continue;
        }

        $contributors[] = [
            'index' => (int) $index,
            'full_name' => $fullName,
            'phone' => $phone,
            'email' => $email,
            'nationality' => $nationality,
            'relationship_to_leader' => $relationship,
            'ownership_percentage' => $percentage,
            'expected_amount' => number_format(($totalPropertyCost * $percentage) / 100, 2, '.', ''),
        ];
        $ownershipTotal += $percentage;
    }

    if ($groupName === '') {
        $errors[] = 'Group name is required.';
    }

    if (!in_array($groupCategory, GROUP_CATEGORIES, true)) {
        $errors[] = 'Select a valid group category.';
    }

    if ($groupPurchaseReason === '') {
        $errors[] = 'Purpose / reason is required.';
    }

    if ($numberOfContributors < 1 || $numberOfContributors > 20) {
        $errors[] = 'Number of contributors must be between 1 and 20.';
    }

    if (!in_array($preferredPaymentPlan, GROUP_PAYMENT_PLANS, true)) {
        $errors[] = 'Select a valid payment plan.';
    }

    if ($isRegisteredCooperative === 1 && ($cooperativeName === '' || $cooperativeRegistrationNumber === '')) {
        $errors[] = 'Cooperative name and registration number are required.';
    }

    if ($leaderNationality === '' || $leaderNin === '' || $leaderAddress === '') {
        $errors[] = 'Complete leader nationality, NIN, and address.';
    }

    if ($leaderOwnershipPercentage <= 0 || $leaderOwnershipPercentage > 100) {
        $errors[] = 'Leader ownership percentage must be between 0.01% and 100%.';
    }

    if ($contributors === []) {
        $errors[] = 'Add at least one contributor.';
    }

    if (count($contributors) > 20) {
        $errors[] = 'Maximum contributors is 20.';
    }

    if (abs($ownershipTotal - 100.0) > 0.01) {
        $errors[] = 'Ownership percentages must total exactly 100%.';
    }

    foreach ($contributors as $position => $contributor) {
        $rowNumber = $position + 1;

        if ($contributor['full_name'] === '' || $contributor['phone'] === '' || $contributor['nationality'] === '') {
            $errors[] = 'Contributor ' . $rowNumber . ' requires full name, phone, and nationality.';
        }

        if ($contributor['email'] !== '' && !filter_var($contributor['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Contributor ' . $rowNumber . ' email address is invalid.';
        }
    }

    $uploadedFiles = [];

    if ($errors === []) {
        [$cooperativeCertificate, $uploadError] = upload_group_file($_FILES['cooperative_certificate'] ?? [], 'buyer-cooperative');
        if ($uploadError !== null) {
            $errors[] = $uploadError;
        } elseif ($cooperativeCertificate !== null) {
            $uploadedFiles[] = $cooperativeCertificate;
        }

        [$leaderPassportPhoto, $uploadError] = upload_group_file($_FILES['leader_passport_photo'] ?? [], 'buyer-leader-photo');
        if ($uploadError !== null) {
            $errors[] = $uploadError;
        } elseif ($leaderPassportPhoto !== null) {
            $uploadedFiles[] = $leaderPassportPhoto;
        }

        [$leaderSignatureUpload, $uploadError] = upload_group_file($_FILES['leader_signature_upload'] ?? [], 'buyer-leader-signature');
        if ($uploadError !== null) {
            $errors[] = $uploadError;
        } elseif ($leaderSignatureUpload !== null) {
            $uploadedFiles[] = $leaderSignatureUpload;
        }

        foreach ($contributors as $position => $contributor) {
            [$kycDocument, $uploadError] = upload_group_file_from_collection($_FILES['contributor_kyc_document'] ?? [], $contributor['index'], 'buyer-contributor-kyc');
            if ($uploadError !== null) {
                $errors[] = 'Contributor ' . ($position + 1) . ': ' . $uploadError;
            } elseif ($kycDocument !== null) {
                $uploadedFiles[] = $kycDocument;
            }

            $contributors[$position]['kyc_document'] = $kycDocument;
            $contributors[$position]['kyc_status'] = $kycDocument !== null ? 'Submitted' : 'Pending';
        }
    }

    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            $propertyLockStatement = $pdo->prepare('SELECT id, status FROM properties WHERE id = :id FOR UPDATE');
            $propertyLockStatement->execute(['id' => $propertyId]);
            $lockedProperty = $propertyLockStatement->fetch();

            if (
                !$lockedProperty
                || (string) $lockedProperty['status'] !== 'Available'
                || property_has_active_group_purchase($pdo, $propertyId)
            ) {
                throw new RuntimeException($propertyUnavailableMessage);
            }

            $groupCode = generate_group_code($pdo);
            $insertGroup = $pdo->prepare(
                'INSERT INTO group_purchases (
                    group_code, property_id, group_user_id, group_name, group_category, group_purchase_reason, number_of_contributors,
                    purpose, preferred_payment_plan, is_registered_cooperative, cooperative_name, cooperative_registration_number,
                    cooperative_certificate, total_property_cost, total_expected_amount, total_paid_amount, status, created_by
                )
                VALUES (
                    :group_code, :property_id, :group_user_id, :group_name, :group_category, :group_purchase_reason, :number_of_contributors,
                    :purpose, :preferred_payment_plan, :is_registered_cooperative, :cooperative_name, :cooperative_registration_number,
                    :cooperative_certificate, :total_property_cost, :total_expected_amount, 0.00, :status, NULL
                )'
            );
            $insertGroup->execute([
                'group_code' => $groupCode,
                'property_id' => $propertyId,
                'group_user_id' => (int) $_SESSION['group_user_id'],
                'group_name' => $groupName,
                'group_category' => $groupCategory,
                'group_purchase_reason' => $groupPurchaseReason,
                'number_of_contributors' => count($contributors) + 1,
                'purpose' => $purpose,
                'preferred_payment_plan' => $preferredPaymentPlan,
                'is_registered_cooperative' => $isRegisteredCooperative,
                'cooperative_name' => $cooperativeName !== '' ? $cooperativeName : null,
                'cooperative_registration_number' => $cooperativeRegistrationNumber !== '' ? $cooperativeRegistrationNumber : null,
                'cooperative_certificate' => $cooperativeCertificate,
                'total_property_cost' => number_format($totalPropertyCost, 2, '.', ''),
                'total_expected_amount' => number_format($totalPropertyCost, 2, '.', ''),
                'status' => 'Pending Review',
            ]);

            $groupPurchaseId = (int) $pdo->lastInsertId();

            if (sync_property_status_from_group_purchase($pdo, $propertyId) !== 'Reserved') {
                throw new RuntimeException($propertyUnavailableMessage);
            }

            $leaderStatement = $pdo->prepare(
                'INSERT INTO group_leaders (
                    group_purchase_id, full_name, phone, email, nationality, nin, passport_photo, address, signature_upload, kyc_status
                )
                VALUES (
                    :group_purchase_id, :full_name, :phone, :email, :nationality, :nin, :passport_photo, :address, :signature_upload, :kyc_status
                )'
            );
            $leaderStatement->execute([
                'group_purchase_id' => $groupPurchaseId,
                'full_name' => $groupUser['full_name'],
                'phone' => $groupUser['phone'],
                'email' => $groupUser['email'],
                'nationality' => $leaderNationality,
                'nin' => $leaderNin,
                'passport_photo' => $leaderPassportPhoto,
                'address' => $leaderAddress,
                'signature_upload' => $leaderSignatureUpload,
                'kyc_status' => 'Pending Verification',
            ]);

            $contributorStatement = $pdo->prepare(
                'INSERT INTO group_contributors (
                    group_purchase_id, full_name, phone, email, nationality, relationship_to_leader, ownership_percentage,
                    expected_amount, paid_amount, invite_token, invite_status, kyc_status, kyc_document, is_leader, agreement_accepted, agreement_accepted_at
                )
                VALUES (
                    :group_purchase_id, :full_name, :phone, :email, :nationality, :relationship_to_leader, :ownership_percentage,
                    :expected_amount, 0.00, :invite_token, :invite_status, :kyc_status, :kyc_document, :is_leader, 0, NULL
                )'
            );

            $contributorStatement->execute([
                'group_purchase_id' => $groupPurchaseId,
                'full_name' => $groupUser['full_name'],
                'phone' => $groupUser['phone'],
                'email' => $groupUser['email'],
                'nationality' => $leaderNationality,
                'relationship_to_leader' => 'Group Leader',
                'ownership_percentage' => number_format($leaderOwnershipPercentage, 2, '.', ''),
                'expected_amount' => number_format(($totalPropertyCost * $leaderOwnershipPercentage) / 100, 2, '.', ''),
                'invite_token' => bin2hex(random_bytes(24)),
                'invite_status' => 'Joined',
                'kyc_status' => 'Submitted',
                'kyc_document' => $leaderPassportPhoto,
                'is_leader' => 1,
            ]);

            foreach ($contributors as $contributor) {
                $contributorStatement->execute([
                    'group_purchase_id' => $groupPurchaseId,
                    'full_name' => $contributor['full_name'],
                    'phone' => $contributor['phone'],
                    'email' => $contributor['email'] !== '' ? $contributor['email'] : null,
                    'nationality' => $contributor['nationality'],
                    'relationship_to_leader' => $contributor['relationship_to_leader'] !== '' ? $contributor['relationship_to_leader'] : null,
                    'ownership_percentage' => number_format($contributor['ownership_percentage'], 2, '.', ''),
                    'expected_amount' => $contributor['expected_amount'],
                    'invite_token' => bin2hex(random_bytes(24)),
                    'invite_status' => 'Invited',
                    'kyc_status' => $contributor['kyc_status'],
                    'kyc_document' => $contributor['kyc_document'],
                    'is_leader' => 0,
                ]);
            }

            log_group_purchase($pdo, $groupPurchaseId, null, 'buyer_application_created', 'Buyer submitted group purchase application for admin review.');
            create_group_purchase_notifications($pdo, $groupPurchaseId, 'leader_kyc_submitted');
            notify_group_leader($pdo, $groupPurchaseId, 'application_submitted');
            $pdo->commit();

            header('Location: ' . app_url('pages/group_dashboard.php?created=1'));
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            foreach ($uploadedFiles as $uploadedFile) {
                delete_group_upload_file($uploadedFile);
            }

            $errors[] = $exception->getMessage() === $propertyUnavailableMessage
                ? $propertyUnavailableMessage
                : 'Application could not be submitted. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/group_header.php';
?>

<header class="group-page-heading">
    <div>
        <span class="page-kicker">Group Application</span>
        <h1>Start Group Purchase</h1>
        <p>Complete your group details, leader KYC, and ownership split for admin review.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/group_property_select.php')); ?>"><i class="bi bi-arrow-left"></i> Properties</a>
</header>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $error): ?>
                    <div><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (($property['status'] ?? '') !== 'Available' || $propertyHasActiveGroupPurchase): ?>
            <div class="dashboard-panel module-panel">
                <div class="alert alert-warning mb-0"><?php echo e($propertyUnavailableMessage); ?></div>
            </div>
        <?php else: ?>
        <form method="post" enctype="multipart/form-data" action="<?php echo e(app_url('pages/group_application_create.php?property_id=' . $propertyId)); ?>" data-group-purchase-form>
            <input type="hidden" name="property_id" value="<?php echo (int) $propertyId; ?>">

            <section class="property-profile-hero group-create-hero">
                <div class="property-profile-media">
                    <?php if (!empty($property['featured_image'])): ?>
                        <img class="property-featured-img" src="<?php echo e(app_url($property['featured_image'])); ?>" alt="<?php echo e($property['title']); ?>">
                    <?php else: ?>
                        <span><i class="bi bi-buildings"></i></span>
                    <?php endif; ?>
                </div>
                <div class="dashboard-panel module-panel property-profile-summary">
                    <div class="section-heading">
                        <div>
                            <span class="page-kicker">Selected Property</span>
                            <h2><?php echo e($property['title']); ?></h2>
                        </div>
                        <span class="badge <?php echo e(property_status_badge_class($property['status'])); ?>"><?php echo e($property['status']); ?></span>
                    </div>
                    <strong class="property-profile-price"><?php echo e(format_property_money($property['price'])); ?></strong>
                    <dl class="detail-list mt-4">
                        <div><dt>Location</dt><dd><?php echo e($property['location']); ?></dd></div>
                        <div><dt>Property Code</dt><dd><?php echo e($property['property_code']); ?></dd></div>
                        <div><dt>Type</dt><dd><?php echo e($property['property_type']); ?></dd></div>
                        <div><dt>Status</dt><dd><?php echo e($property['status']); ?></dd></div>
                    </dl>
                </div>
            </section>

            <section class="dashboard-panel module-panel">
                <div class="section-heading"><div><span class="page-kicker">A</span><h2>Group Information</h2></div></div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="group_name">Group Name</label>
                        <input class="form-control" id="group_name" name="group_name" value="<?php echo e((string) ($old['group_name'] ?? '')); ?>" placeholder="e.g. Johnson Family Land Project" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="group_category">Group Category</label>
                        <select class="form-select" id="group_category" name="group_category" required>
                            <option value="">Select category</option>
                            <?php foreach (GROUP_CATEGORIES as $category): ?>
                                <option value="<?php echo e($category); ?>" <?php echo (($old['group_category'] ?? '') === $category) ? 'selected' : ''; ?>><?php echo e($category); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="number_of_contributors">Number of Contributors</label>
                        <input class="form-control" type="number" min="1" max="20" id="number_of_contributors" name="number_of_contributors" value="<?php echo e((string) ($old['number_of_contributors'] ?? '2')); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="purpose">Purpose</label>
                        <input class="form-control" id="purpose" name="purpose" value="<?php echo e((string) ($old['purpose'] ?? '')); ?>" placeholder="e.g. Family housing or investment">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="preferred_payment_plan">Preferred Payment Plan</label>
                        <select class="form-select" id="preferred_payment_plan" name="preferred_payment_plan" required>
                            <option value="">Select plan</option>
                            <?php foreach (GROUP_PAYMENT_PLANS as $plan): ?>
                                <option value="<?php echo e($plan); ?>" <?php echo (($old['preferred_payment_plan'] ?? '') === $plan) ? 'selected' : ''; ?>><?php echo e($plan); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="group_purchase_reason">Purpose / Reason for Group Purchase</label>
                        <textarea class="form-control" id="group_purchase_reason" name="group_purchase_reason" rows="4" placeholder="Explain why your group wants to purchase this property" required><?php echo e((string) ($old['group_purchase_reason'] ?? '')); ?></textarea>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_registered_cooperative" name="is_registered_cooperative" value="1" <?php echo !empty($old['is_registered_cooperative']) ? 'checked' : ''; ?> data-cooperative-toggle>
                            <label class="form-check-label fw-bold" for="is_registered_cooperative">Registered Cooperative</label>
                        </div>
                    </div>
                    <div class="col-md-4 cooperative-fields">
                        <label class="form-label" for="cooperative_name">Cooperative Name</label>
                        <input class="form-control" id="cooperative_name" name="cooperative_name" value="<?php echo e((string) ($old['cooperative_name'] ?? '')); ?>" placeholder="Enter cooperative name">
                    </div>
                    <div class="col-md-4 cooperative-fields">
                        <label class="form-label" for="cooperative_registration_number">Registration Number</label>
                        <input class="form-control" id="cooperative_registration_number" name="cooperative_registration_number" value="<?php echo e((string) ($old['cooperative_registration_number'] ?? '')); ?>" placeholder="Enter registration number">
                    </div>
                    <div class="col-md-4 cooperative-fields">
                        <label class="form-label" for="cooperative_certificate">Certificate Upload</label>
                        <input class="form-control" type="file" id="cooperative_certificate" name="cooperative_certificate" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf">
                    </div>
                </div>
            </section>

            <section class="dashboard-panel module-panel">
                <div class="section-heading"><div><span class="page-kicker">B</span><h2>Group Leader Information</h2></div></div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Full Name</label>
                        <input class="form-control" value="<?php echo e($groupUser['full_name']); ?>" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email</label>
                        <input class="form-control" value="<?php echo e($groupUser['email']); ?>" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Phone</label>
                        <input class="form-control" value="<?php echo e($groupUser['phone']); ?>" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="leader_nationality">Nationality</label>
                        <input class="form-control" id="leader_nationality" name="leader_nationality" value="<?php echo e((string) ($old['leader_nationality'] ?? '')); ?>" placeholder="e.g. Nigerian" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="leader_nin">NIN</label>
                        <input class="form-control" id="leader_nin" name="leader_nin" value="<?php echo e((string) ($old['leader_nin'] ?? '')); ?>" placeholder="Enter your NIN" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="leader_passport_photo">Passport Photograph</label>
                        <input class="form-control" type="file" id="leader_passport_photo" name="leader_passport_photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="leader_address">Address</label>
                        <textarea class="form-control" id="leader_address" name="leader_address" rows="3" placeholder="Enter your residential address" required><?php echo e((string) ($old['leader_address'] ?? '')); ?></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="leader_signature_upload">Signature Upload</label>
                        <input class="form-control" type="file" id="leader_signature_upload" name="leader_signature_upload" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="leader_ownership_percentage">Leader Ownership %</label>
                        <input class="form-control ownership-input" type="number" min="0.01" max="100" step="0.01" id="leader_ownership_percentage" name="leader_ownership_percentage" value="<?php echo e((string) ($old['leader_ownership_percentage'] ?? '')); ?>" placeholder="e.g. 40" required>
                    </div>
                </div>
            </section>

            <section class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div><span class="page-kicker">C</span><h2>Other Contributors</h2></div>
                    <button class="btn btn-outline-primary" type="button" data-add-contributor><i class="bi bi-plus-lg"></i> Add Contributor</button>
                </div>
                <div class="group-total-meter mb-3">
                    <span>Ownership total</span>
                    <strong data-ownership-total>0%</strong>
                    <div class="progress"><div class="progress-bar" data-ownership-bar style="width: 0%"></div></div>
                </div>
                <div class="alert alert-warning d-none" data-ownership-error></div>
                <div class="contributor-rows" data-contributor-rows>
                    <article class="contributor-row">
                        <div class="row g-3">
                            <div class="col-md-3"><label class="form-label">Full Name</label><input class="form-control" name="contributor_full_name[]" placeholder="Enter full name" required></div>
                            <div class="col-md-2"><label class="form-label">Phone</label><input class="form-control" name="contributor_phone[]" placeholder="e.g. 08012345678" required></div>
                            <div class="col-md-3"><label class="form-label">Email</label><input class="form-control" type="email" name="contributor_email[]" placeholder="e.g. name@example.com"></div>
                            <div class="col-md-2"><label class="form-label">Nationality</label><input class="form-control" name="contributor_nationality[]" placeholder="e.g. Nigerian" required></div>
                            <div class="col-md-2"><label class="form-label">Ownership %</label><input class="form-control ownership-input" type="number" min="0.01" max="100" step="0.01" name="ownership_percentage[]" placeholder="e.g. 40" required></div>
                            <div class="col-md-4"><label class="form-label">Relationship</label><input class="form-control" name="relationship_to_leader[]" placeholder="e.g. Sibling, friend, partner"></div>
                            <div class="col-md-7"><label class="form-label">KYC Document Optional</label><input class="form-control" type="file" name="contributor_kyc_document[]" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"></div>
                            <div class="col-md-1 d-flex align-items-end justify-content-end"><button class="btn btn-outline-danger" type="button" data-remove-contributor aria-label="Remove contributor"><i class="bi bi-trash"></i></button></div>
                        </div>
                    </article>
                </div>
                <div class="d-flex justify-content-end mt-4">
                    <button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-send-check"></i> Submit Application</button>
                </div>
            </section>
        </form>
        <?php endif; ?>

<template id="contributorRowTemplate">
    <article class="contributor-row">
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label">Full Name</label><input class="form-control" name="contributor_full_name[]" placeholder="Enter full name" required></div>
            <div class="col-md-2"><label class="form-label">Phone</label><input class="form-control" name="contributor_phone[]" placeholder="e.g. 08012345678" required></div>
            <div class="col-md-3"><label class="form-label">Email</label><input class="form-control" type="email" name="contributor_email[]" placeholder="e.g. name@example.com"></div>
            <div class="col-md-2"><label class="form-label">Nationality</label><input class="form-control" name="contributor_nationality[]" placeholder="e.g. Nigerian" required></div>
            <div class="col-md-2"><label class="form-label">Ownership %</label><input class="form-control ownership-input" type="number" min="0.01" max="100" step="0.01" name="ownership_percentage[]" placeholder="e.g. 40" required></div>
            <div class="col-md-4"><label class="form-label">Relationship</label><input class="form-control" name="relationship_to_leader[]" placeholder="e.g. Sibling, friend, partner"></div>
            <div class="col-md-7"><label class="form-label">KYC Document Optional</label><input class="form-control" type="file" name="contributor_kyc_document[]" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"></div>
            <div class="col-md-1 d-flex align-items-end justify-content-end"><button class="btn btn-outline-danger" type="button" data-remove-contributor aria-label="Remove contributor"><i class="bi bi-trash"></i></button></div>
        </div>
    </article>
</template>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('[data-group-purchase-form]');
    const rows = document.querySelector('[data-contributor-rows]');
    const template = document.getElementById('contributorRowTemplate');
    const addButton = document.querySelector('[data-add-contributor]');
    const totalText = document.querySelector('[data-ownership-total]');
    const totalBar = document.querySelector('[data-ownership-bar]');
    const errorBox = document.querySelector('[data-ownership-error]');
    const cooperativeToggle = document.querySelector('[data-cooperative-toggle]');
    const cooperativeFields = document.querySelectorAll('.cooperative-fields');

    function setCooperativeVisibility() {
        const visible = cooperativeToggle && cooperativeToggle.checked;
        cooperativeFields.forEach(function (field) {
            field.classList.toggle('d-none', !visible);
            field.querySelectorAll('input').forEach(function (input) {
                if (input.id !== 'cooperative_certificate') input.required = visible;
            });
        });
    }

    function contributorCount() {
        return rows.querySelectorAll('.contributor-row').length;
    }

    function calculateOwnership() {
        let total = 0;
        document.querySelectorAll('.ownership-input').forEach(function (input) {
            total += Number.parseFloat(input.value || '0') || 0;
        });
        const rounded = Math.round(total * 100) / 100;
        totalText.textContent = rounded.toFixed(2).replace(/\.00$/, '') + '%';
        totalBar.style.width = Math.min(100, Math.max(0, rounded)) + '%';
        totalBar.classList.toggle('bg-success', Math.abs(rounded - 100) < 0.01);
        totalBar.classList.toggle('bg-danger', rounded > 100);

        if (Math.abs(rounded - 100) < 0.01) {
            errorBox.classList.add('d-none');
            errorBox.textContent = '';
        } else {
            errorBox.classList.remove('d-none');
            errorBox.textContent = 'Ownership percentages must total exactly 100%. Current total is ' + rounded.toFixed(2) + '%.';
        }
        return rounded;
    }

    addButton.addEventListener('click', function () {
        if (contributorCount() >= 20) {
            errorBox.classList.remove('d-none');
            errorBox.textContent = 'Maximum contributors is 20.';
            return;
        }
        rows.appendChild(template.content.cloneNode(true));
        calculateOwnership();
    });

    rows.addEventListener('click', function (event) {
        const button = event.target.closest('[data-remove-contributor]');
        if (!button || contributorCount() <= 1) return;
        button.closest('.contributor-row').remove();
        calculateOwnership();
    });

    rows.addEventListener('input', function (event) {
        if (event.target.classList.contains('ownership-input')) calculateOwnership();
    });

    form.addEventListener('input', function (event) {
        if (event.target.classList.contains('ownership-input')) calculateOwnership();
    });

    form.addEventListener('submit', function (event) {
        if (Math.abs(calculateOwnership() - 100) >= 0.01) {
            event.preventDefault();
            errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    cooperativeToggle.addEventListener('change', setCooperativeVisibility);
    setCooperativeVisibility();
    calculateOwnership();
});
</script>

<?php require_once __DIR__ . '/../includes/group_footer.php'; ?>
