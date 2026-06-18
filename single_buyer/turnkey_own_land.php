<?php
$page_title = 'Turnkey Own Land';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$errors = [];
$success = '';
$old = ['preferred_location' => '', 'land_size' => '', 'property_type' => '', 'description' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = array_merge($old, $_POST);
    [$data, $errors] = single_buyer_validate_request($_POST, 'turnkey_own_land');

    if ($errors === []) {
        single_buyer_create_request($pdo, (int) $buyer['id'], $data);
        $success = 'Own-land turnkey request submitted. HIG will review your site information and documents.';
        $old = array_fill_keys(array_keys($old), '');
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
    <form method="post" action="<?php echo e(app_url('single_buyer/turnkey_own_land.php')); ?>" class="single-form-grid">
        <div class="single-form-section">
            <h2>Step 1: Land Information</h2>
            <label class="form-label" for="preferred_location">Where do you want this project?</label>
            <input class="form-control mb-3" id="preferred_location" name="preferred_location" value="<?php echo e((string) $old['preferred_location']); ?>" placeholder="Full site address or area">
            <small class="single-help">Enter the city, estate, district, or area you prefer.</small>
            <label class="form-label" for="land_size">Land Size</label>
            <input class="form-control" id="land_size" name="land_size" value="<?php echo e((string) $old['land_size']); ?>" placeholder="e.g. 600sqm, 1 hectare">
        </div>
        <div class="single-form-section">
            <h2>Step 2: What do you want to build?</h2>
            <label class="form-label" for="property_type">What do you want to build?</label>
            <select class="form-select" id="property_type" name="property_type">
                <option value="">Select building type</option>
                <?php foreach (SINGLE_BUYER_PROPERTY_TYPES as $type): ?><option value="<?php echo e($type); ?>" <?php echo $old['property_type'] === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option><?php endforeach; ?>
            </select>
            <small class="single-help">Select the kind of structure you want HIG to design and build.</small>
        </div>
        <div class="single-form-section">
            <h2>Step 3: Upload Land Documents</h2>
            <div class="single-upload-placeholder"><i class="bi bi-file-earmark-arrow-up"></i><span>Upload placeholder for survey, deed, C of O, or allocation papers.</span></div>
        </div>
        <div class="single-form-section">
            <h2>Step 4: Project Details</h2>
            <label class="form-label" for="description">Tell us more about what you want</label>
            <small class="single-help">Share any extra details that will help HIG understand your request.</small>
            <textarea class="form-control" id="description" name="description" rows="6" placeholder="Describe access roads, land status, preferred structure, and timeline."><?php echo e((string) $old['description']); ?></textarea>
        </div>
        <div class="single-form-actions">
            <span class="single-muted">Step 5: Submit Request</span>
            <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Submit Request</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
