<?php
$page_title = 'Turnkey Custom Location';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$errors = [];
$success = '';
$formKey = 'single_buyer_turnkey_custom_location';
$old = ['preferred_location' => '', 'budget' => '', 'land_size' => '', 'property_type' => '', 'description' => '', 'payment_plan' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = array_merge($old, $_POST);
    if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } else {
        [$data, $errors] = single_buyer_validate_request($_POST, 'turnkey_custom_location');
    }

    if ($errors === []) {
        $requestId = single_buyer_create_request($pdo, (int) $buyer['id'], $data);
        if ($requestId <= 0) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } else {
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
    <div><span class="single-kicker">Turnkey Development</span><h1>Find Land and Build</h1><p>Share your location, budget, land size, and building vision.</p></div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/turnkey_start.php')); ?>"><i class="bi bi-arrow-left"></i> Options</a>
</header>

<section class="single-panel">
    <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
    <form method="post" action="<?php echo e(app_url('single_buyer/turnkey_custom_location.php')); ?>" class="single-form-grid" data-prevent-double-submit>
        <?php echo form_token_input($formKey); ?>
        <div class="single-form-section">
            <h2>Step 1: Project Location</h2>
            <label class="form-label" for="preferred_location">Where do you want this project?</label>
            <input class="form-control" id="preferred_location" name="preferred_location" value="<?php echo e((string) $old['preferred_location']); ?>" placeholder="e.g. Ibeju-Lekki, Guzape, Lugbe" required>
            <small class="single-help">Enter the city, estate, district, or area you prefer.</small>
        </div>
        <div class="single-form-section">
            <h2>Step 2: Budget and Land Size</h2>
            <label class="form-label" for="budget">Target Budget</label>
            <input class="form-control mb-3" id="budget" name="budget" value="<?php echo e((string) $old['budget']); ?>" placeholder="Total land/build target">
            <label class="form-label" for="land_size">Preferred Land Size</label>
            <input class="form-control" id="land_size" name="land_size" value="<?php echo e((string) $old['land_size']); ?>" placeholder="e.g. 500sqm">
        </div>
        <div class="single-form-section">
            <h2>Step 3: What do you want to build?</h2>
            <label class="form-label" for="property_type">What do you want to build?</label>
            <select class="form-select" id="property_type" name="property_type" required>
                <option value="">Select building type</option>
                <?php foreach (SINGLE_BUYER_PROPERTY_TYPES as $type): ?><option value="<?php echo e($type); ?>" <?php echo $old['property_type'] === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option><?php endforeach; ?>
            </select>
            <small class="single-help">Select the kind of structure you want HIG to design and build.</small>
        </div>
        <div class="single-form-section">
            <h2>Step 4: Additional Details</h2>
            <label class="form-label" for="description">Tell us more about what you want</label>
            <small class="single-help">Share any extra details that will help HIG understand your request.</small>
            <textarea class="form-control" id="description" name="description" rows="6" placeholder="Describe your desired rooms, timeline, style, and must-have requirements."><?php echo e((string) $old['description']); ?></textarea>
        </div>
        <?php render_single_buyer_payment_preference((string) ($old['payment_plan'] ?? 'staged')); ?>
        <div class="single-form-actions">
            <span class="single-muted">Step 5: Submit Request</span>
            <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Submit Request</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
