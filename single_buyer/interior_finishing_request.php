<?php
$page_title = 'Interior Finishing Request';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$errors = [];
$success = '';
$formKey = 'single_buyer_interior_finishing';
$old = ['preferred_location' => '', 'property_type' => '', 'description' => '', 'payment_plan' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = array_merge($old, $_POST);
    $input = $_POST;
    $currentStage = trim((string) ($_POST['current_stage'] ?? ''));
    if ($currentStage !== '') {
        $input['description'] = trim('Current stage: ' . $currentStage . "\n\n" . (string) ($_POST['description'] ?? ''));
    }
    if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } else {
        [$data, $errors] = single_buyer_validate_request($input, 'interior_finishing');
    }

    if ($errors === []) {
        $requestId = single_buyer_create_request($pdo, (int) $buyer['id'], $data);
        if ($requestId <= 0) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } else {
            single_buyer_upload_documents($pdo, (int) $buyer['id'], $requestId, [
                'property_images' => 'property_image',
            ], $errors);
        }

        if ($errors === [] && $requestId > 0) {
            invalidateFormToken($formKey);
            set_flash_message('success', $data['payment_plan'] === 'full'
                ? 'Your request has been received. HIG will review your project details and prepare the full payment cost for you. You will be notified once the amount is ready.'
                : 'Your request has been submitted successfully.');
            header('Location: ' . app_url('single_buyer/request_details.php?id=' . $requestId));
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div><span class="single-kicker">Interior Finishing</span><h1>Finish My Building</h1><p>Tell HIG what stage the property is in and what finishing work you need.</p></div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>"><i class="bi bi-arrow-left"></i> Overview</a>
</header>

<section class="single-panel">
    <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
    <form method="post" action="<?php echo e(app_url('single_buyer/interior_finishing_request.php')); ?>" class="single-form-grid" enctype="multipart/form-data" data-prevent-double-submit>
        <?php echo form_token_input($formKey); ?>
        <div class="single-form-section">
            <h2>Step 1: Property Information</h2>
            <label class="form-label" for="preferred_location">Where do you want this project?</label>
            <input class="form-control mb-3" id="preferred_location" name="preferred_location" value="<?php echo e((string) $old['preferred_location']); ?>" required>
            <small class="single-help">Enter the city, estate, district, or area you prefer.</small>
            <label class="form-label" for="property_type">What do you want to build?</label>
            <select class="form-select" id="property_type" name="property_type" required>
                <option value="">Select building type</option>
                <?php foreach (SINGLE_BUYER_PROPERTY_TYPES as $type): ?><option value="<?php echo e($type); ?>" <?php echo $old['property_type'] === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option><?php endforeach; ?>
            </select>
            <small class="single-help">Select the kind of structure you want HIG to design and build.</small>
        </div>
        <div class="single-form-section">
            <h2>Step 2: Current Stage of Building</h2>
            <label class="form-label" for="current_stage">Current Stage</label>
            <input class="form-control" id="current_stage" name="current_stage" placeholder="e.g. carcass, roofing completed, plastering, painted shell">
        </div>
        <div class="single-form-section">
            <h2>Step 3: What finishing work do you need?</h2>
            <label class="form-label" for="description">Tell us more about what you want</label>
            <small class="single-help">Share any extra details that will help HIG understand your request.</small>
            <textarea class="form-control" id="description" name="description" rows="6" placeholder="Describe flooring, POP, lighting, kitchen, wardrobe, furniture, appliances, or setup needs."><?php echo e((string) $old['description']); ?></textarea>
        </div>
        <div class="single-form-section">
            <h2>Step 4: Upload Photos</h2>
            <label class="form-label" for="property_images">Property Images</label>
            <input class="form-control" type="file" id="property_images" name="property_images[]" accept=".jpg,.jpeg,.png,.webp" multiple>
            <small class="single-help">Upload clear property photos. JPG, PNG, and WEBP files only, 5MB each.</small>
        </div>
        <?php render_single_buyer_payment_preference((string) ($old['payment_plan'] ?? 'staged')); ?>
        <div class="single-form-actions">
            <span class="single-muted">Step 5: Submit Request</span>
            <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Submit Request</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
