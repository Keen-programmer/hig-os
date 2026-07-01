<?php
$page_title = 'Select Turnkey Design';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$requestId = (int) ($_GET['id'] ?? $_POST['request_id'] ?? 0);
$request = $requestId > 0 ? single_buyer_get_request($pdo, $requestId, (int) $buyer['id']) : null;
$errors = [];
$flashMessages = get_flash_messages();
$formKey = 'single_buyer_turnkey_select_design_' . $requestId;
$buildingOptions = [
    '4 Bedroom Duplex',
    '5 Bedroom Duplex',
    'Bungalow',
    'Terrace Duplex',
    'Block of Flats',
    'Apartment Building',
    'Commercial Building',
    'Hotel / Shortlet',
    'Warehouse',
    'Other',
];

if (!$request || (string) ($request['request_type'] ?? '') !== 'turnkey_existing_land') {
    http_response_code(404);
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-exclamation-circle"></i>
            <h2>Request not found</h2>
            <p class="single-muted">This turnkey setup could not be found.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/turnkey_available_lands.php')); ?>">Browse Available Lands</a>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$designStatement = $pdo->query(
    "SELECT id, title, property_type, bedrooms, description, estimated_build_cost, image_path
     FROM turnkey_designs
     WHERE status = 'active'
     ORDER BY created_at DESC, id DESC"
);
$designs = $designStatement->fetchAll();
$designsById = [];
foreach ($designs as $design) {
    $designsById[(int) $design['id']] = $design;
}

$old = [
    'selected_design_id' => (int) ($request['selected_design_id'] ?? 0),
    'property_type' => (string) ($request['property_type'] ?? ''),
    'description' => (string) ($request['description'] ?? ''),
    'payment_plan' => (string) ($request['status'] ?? '') === 'payment_pending' ? '' : (string) ($request['payment_plan'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = array_merge($old, $_POST);

    if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    }

    $selectedDesignId = (int) ($_POST['selected_design_id'] ?? 0);
    $propertyType = trim((string) ($_POST['property_type'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $paymentPlanInput = (string) ($_POST['payment_plan'] ?? '');
    $paymentPlan = single_buyer_normalize_payment_plan($paymentPlanInput);

    if (!in_array($paymentPlanInput, ['full', 'staged'], true)) {
        $errors[] = 'Choose a payment preference.';
    }

    if ($selectedDesignId > 0 && !isset($designsById[$selectedDesignId])) {
        $errors[] = 'Select a valid turnkey design.';
    }

    if ($selectedDesignId > 0 && $propertyType === '') {
        $propertyType = (string) ($designsById[$selectedDesignId]['property_type'] ?? '');
    }

    if ($propertyType === '') {
        $errors[] = 'Select what you want to build.';
    } elseif (!in_array($propertyType, $buildingOptions, true) && !in_array($propertyType, SINGLE_BUYER_PROPERTY_TYPES, true)) {
        $errors[] = 'Select a valid building type.';
    }

    if ($errors === []) {
        $statement = $pdo->prepare(
            "UPDATE single_buyer_requests
             SET selected_design_id = :selected_design_id,
                 property_type = :property_type,
                 description = :description,
                 payment_plan = :payment_plan,
                 full_payment_status = :full_payment_status,
                 full_payment_amount = :full_payment_amount,
                 full_payment_note = :full_payment_note,
                 status = 'submitted'
             WHERE id = :request_id
               AND buyer_id = :buyer_id
               AND request_type = 'turnkey_existing_land'"
        );
        $statement->execute([
            'selected_design_id' => $selectedDesignId > 0 ? $selectedDesignId : null,
            'property_type' => $propertyType,
            'description' => $description !== '' ? $description : null,
            'payment_plan' => $paymentPlan,
            'full_payment_status' => $paymentPlan === 'full' ? 'pending' : 'not_required',
            'full_payment_amount' => null,
            'full_payment_note' => null,
            'request_id' => $requestId,
            'buyer_id' => (int) $buyer['id'],
        ]);

        single_buyer_update_project_stages($pdo, $requestId, 'turnkey_existing_land', 'request_submitted');
        single_buyer_log_activity($pdo, (int) $buyer['id'], $requestId, 'turnkey_design_selected', 'You selected what you want HIG to build.');
        notify_all_admins($pdo, 'Turnkey design selected', 'A buyer completed design selection for a turnkey land request.', 'info', 'single_buyer_request', $requestId);
        if ($paymentPlan === 'full') {
            notify_all_admins($pdo, 'Full payment quotation requested', 'A buyer requested a full payment quotation for ' . (string) $request['title'] . '.', 'warning', 'single_buyer_request', $requestId);
        }
        invalidateFormToken($formKey);
        set_flash_message('success', $paymentPlan === 'full'
            ? 'Your request has been received. HIG will review your project details and prepare the full payment cost for you. You will be notified once the amount is ready.'
            : 'Your turnkey request has been submitted.');
        header('Location: ' . app_url('single_buyer/request_details.php?id=' . $requestId));
        exit;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<?php foreach ($flashMessages as $flash): ?><div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div><?php endforeach; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Step 2 of 4</span>
        <h1>What do you want to build?</h1>
        <p>Select a turnkey design or tell HIG the building type you want on your selected land.</p>
    </div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/turnkey_land_details.php?id=' . (int) $request['selected_property_id'])); ?>"><i class="bi bi-arrow-left"></i> Land Details</a>
</header>

<section class="single-panel single-selected-land-panel">
    <div class="single-payment-land">
        <?php if (!empty($request['selected_property_image'])): ?>
            <img src="<?php echo e(app_url((string) $request['selected_property_image'])); ?>" alt="<?php echo e((string) $request['selected_property_title']); ?>">
        <?php else: ?>
            <span><i class="bi bi-image"></i></span>
        <?php endif; ?>
        <div>
            <span class="single-kicker">Selected Land</span>
            <h3><?php echo e((string) ($request['selected_property_title'] ?: $request['title'])); ?></h3>
            <p class="mb-1"><i class="bi bi-geo-alt"></i> <?php echo e((string) ($request['selected_property_location'] ?: $request['preferred_location'])); ?></p>
            <small><i class="bi bi-rulers"></i> <?php echo e((string) (($request['selected_property_size'] ?? '') ?: ($request['land_size'] ?: 'Size on request'))); ?> · <?php echo e(single_buyer_format_money($request['selected_property_price'] ?? $request['budget'])); ?></small>
        </div>
    </div>
</section>

<section class="single-panel">
    <form method="post" action="<?php echo e(app_url('single_buyer/turnkey_select_design.php?id=' . $requestId)); ?>" class="single-form-grid" data-prevent-double-submit>
        <input type="hidden" name="request_id" value="<?php echo $requestId; ?>">
        <?php echo form_token_input($formKey); ?>

        <?php if ($designs !== []): ?>
            <div class="single-form-section single-form-wide">
                <h2>Available Turnkey Designs</h2>
                <div class="single-design-grid">
                    <?php foreach ($designs as $design): ?>
                        <?php $designId = (int) $design['id']; ?>
                        <label class="single-design-card">
                            <input type="radio" name="selected_design_id" value="<?php echo $designId; ?>" <?php echo (int) $old['selected_design_id'] === $designId ? 'checked' : ''; ?>>
                            <?php if (!empty($design['image_path'])): ?>
                                <img src="<?php echo e(app_url((string) $design['image_path'])); ?>" alt="<?php echo e((string) $design['title']); ?>">
                            <?php else: ?>
                                <span><i class="bi bi-house-heart"></i></span>
                            <?php endif; ?>
                            <strong><?php echo e((string) $design['title']); ?></strong>
                            <small><?php echo e((string) $design['property_type']); ?><?php echo !empty($design['bedrooms']) ? ' · ' . (int) $design['bedrooms'] . ' bedrooms' : ''; ?></small>
                            <?php if (!empty($design['estimated_build_cost'])): ?><em><?php echo e(format_money_short($design['estimated_build_cost'])); ?></em><?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <small class="single-help">Leave design unselected if HIG should advise a custom design.</small>
            </div>
        <?php endif; ?>

        <?php render_single_buyer_payment_preference((string) ($old['payment_plan'] ?? 'staged')); ?>

        <div class="single-form-section">
            <h2>Building Type</h2>
            <label class="form-label" for="property_type">What do you want to build?</label>
            <select class="form-select" id="property_type" name="property_type" required>
                <option value="">Select building type</option>
                <?php foreach ($buildingOptions as $type): ?>
                    <option value="<?php echo e($type); ?>" <?php echo (string) $old['property_type'] === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="single-form-section">
            <h2>Project Notes</h2>
            <label class="form-label" for="description">Tell us more about what you want</label>
            <textarea class="form-control" id="description" name="description" rows="6" placeholder="Share room needs, preferred style, budget expectations, timeline, or design changes."><?php echo e((string) $old['description']); ?></textarea>
        </div>

        <div class="single-form-actions">
            <span class="single-muted">HIG will review your land and design selection before issuing the full project estimate.</span>
            <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Submit Turnkey Request</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
