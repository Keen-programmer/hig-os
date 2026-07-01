<?php
$page_title = 'Turnkey Own Land';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$errors = [];
$success = '';
$formKey = 'single_buyer_turnkey_own_land';
$old = ['preferred_location' => '', 'land_size' => '', 'property_type' => '', 'description' => '', 'payment_plan' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = array_merge($old, $_POST);
    if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } else {
        [$data, $errors] = single_buyer_validate_request($_POST, 'turnkey_own_land');
    }

    if ($errors === []) {
        $requestId = single_buyer_create_request($pdo, (int) $buyer['id'], $data);
        if ($requestId <= 0) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } else {
            single_buyer_upload_documents($pdo, (int) $buyer['id'], $requestId, [
                'survey_plan' => 'survey_plan',
                'c_of_o' => 'c_of_o',
                'deed_of_assignment' => 'deed_of_assignment',
                'other_land_document' => 'other_land_document',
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
    <div><span class="single-kicker">Turnkey Development</span><h1>Build on My Land</h1><p>Share your land details, building goal, and useful documents.</p></div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/turnkey_start.php')); ?>"><i class="bi bi-arrow-left"></i> Options</a>
</header>

<section class="single-panel">
    <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
    <form method="post" action="<?php echo e(app_url('single_buyer/turnkey_own_land.php')); ?>" class="single-form-grid" enctype="multipart/form-data" data-prevent-double-submit>
        <?php echo form_token_input($formKey); ?>
        <div class="single-form-section">
            <h2>Step 1: Land Information</h2>
            <label class="form-label" for="preferred_location">Where do you want this project?</label>
            <input class="form-control mb-3" id="preferred_location" name="preferred_location" value="<?php echo e((string) $old['preferred_location']); ?>" placeholder="Full site address or area" required>
            <small class="single-help">Enter the city, estate, district, or area you prefer.</small>
            <label class="form-label" for="land_size">Land Size</label>
            <input class="form-control" id="land_size" name="land_size" value="<?php echo e((string) $old['land_size']); ?>" placeholder="e.g. 600sqm, 1 hectare">
        </div>
        <div class="single-form-section">
            <h2>Step 2: What do you want to build?</h2>
            <label class="form-label" for="property_type">What do you want to build?</label>
            <select class="form-select" id="property_type" name="property_type" required>
                <option value="">Select building type</option>
                <?php foreach (SINGLE_BUYER_PROPERTY_TYPES as $type): ?><option value="<?php echo e($type); ?>" <?php echo $old['property_type'] === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option><?php endforeach; ?>
            </select>
            <small class="single-help">Select the kind of structure you want HIG to design and build.</small>
        </div>
        <div class="single-form-section">
            <h2>Step 3: Upload Land Documents</h2>
            <label class="form-label" for="survey_plan">Survey Plan</label>
            <input class="form-control mb-3" type="file" id="survey_plan" name="survey_plan" accept=".pdf,.jpg,.jpeg,.png,.webp">
            <label class="form-label" for="c_of_o">C of O</label>
            <input class="form-control mb-3" type="file" id="c_of_o" name="c_of_o" accept=".pdf,.jpg,.jpeg,.png,.webp">
            <label class="form-label" for="deed_of_assignment">Deed of Assignment</label>
            <input class="form-control mb-3" type="file" id="deed_of_assignment" name="deed_of_assignment" accept=".pdf,.jpg,.jpeg,.png,.webp">
            <label class="form-label" for="other_land_document">Other Land Document</label>
            <input class="form-control" type="file" id="other_land_document" name="other_land_document" accept=".pdf,.jpg,.jpeg,.png,.webp">
            <small class="single-help">Upload PDF or image files only. Each file must be 5MB or less.</small>
        </div>
        <div class="single-form-section">
            <h2>Step 4: Project Details</h2>
            <label class="form-label" for="description">Tell us more about what you want</label>
            <small class="single-help">Share any extra details that will help HIG understand your request.</small>
            <textarea class="form-control" id="description" name="description" rows="6" placeholder="Describe access roads, land status, preferred structure, and timeline."><?php echo e((string) $old['description']); ?></textarea>
        </div>
        <?php render_single_buyer_payment_preference((string) ($old['payment_plan'] ?? 'staged')); ?>
        <div class="single-form-actions">
            <span class="single-muted">Step 5: Submit Request</span>
            <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Submit Request</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
