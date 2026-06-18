<?php
$page_title = 'Turnkey HIG Land';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$lands = single_buyer_available_lands($pdo);
$designs = single_buyer_active_designs($pdo);
$errors = [];
$success = '';
$old = ['selected_property_id' => '', 'selected_design_id' => '', 'property_type' => '', 'description' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = array_merge($old, $_POST);
    [$data, $errors] = single_buyer_validate_request($_POST, 'turnkey_existing_land');

    if ($errors === []) {
        single_buyer_create_request($pdo, (int) $buyer['id'], $data);
        $success = 'HIG-land turnkey request submitted successfully.';
        $old = array_fill_keys(array_keys($old), '');
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div><span class="single-kicker">Turnkey Development</span><h1>Use HIG Available Land</h1><p>Select available land, choose a design direction, and submit for estimate review.</p></div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/turnkey_start.php')); ?>"><i class="bi bi-arrow-left"></i> Options</a>
</header>

<section class="single-panel">
    <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
    <form method="post" action="<?php echo e(app_url('single_buyer/turnkey_existing_land.php')); ?>" class="single-form-grid">
        <div class="single-form-section">
            <h2>Step 1: Select Available Land</h2>
            <label class="form-label" for="selected_property_id">Available HIG Land</label>
            <select class="form-select" id="selected_property_id" name="selected_property_id" required>
                <option value="">Select land</option>
                <?php foreach ($lands as $land): ?>
                    <option value="<?php echo (int) $land['id']; ?>" <?php echo (int) $old['selected_property_id'] === (int) $land['id'] ? 'selected' : ''; ?>>
                        <?php echo e($land['title'] . ' - ' . $land['location'] . ' (' . single_buyer_format_money($land['price']) . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($lands === []): ?><small class="single-help">No available HIG land is listed yet.</small><?php endif; ?>
        </div>
        <div class="single-form-section">
            <h2>Step 2: Select Building Design</h2>
            <label class="form-label" for="selected_design_id">Selected Design</label>
            <select class="form-select mb-3" id="selected_design_id" name="selected_design_id">
                <option value="">Design to be advised</option>
                <?php foreach ($designs as $design): ?>
                    <option value="<?php echo (int) $design['id']; ?>" <?php echo (int) $old['selected_design_id'] === (int) $design['id'] ? 'selected' : ''; ?>>
                        <?php echo e($design['title'] . ' - ' . $design['property_type']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label class="form-label" for="property_type">What do you want to build?</label>
            <select class="form-select" id="property_type" name="property_type">
                <option value="">Select building type</option>
                <?php foreach (SINGLE_BUYER_PROPERTY_TYPES as $type): ?><option value="<?php echo e($type); ?>" <?php echo $old['property_type'] === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option><?php endforeach; ?>
            </select>
            <small class="single-help">Select the kind of structure you want HIG to design and build.</small>
        </div>
        <div class="single-form-section">
            <h2>Step 3: Review Estimated Project Cost</h2>
            <div class="single-upload-placeholder"><i class="bi bi-calculator"></i><span>HIG will combine land price, selected design, approvals, construction, finishing, and handover estimates.</span></div>
        </div>
        <div class="single-form-section">
            <h2>Step 4: Submit Request</h2>
            <label class="form-label" for="description">Tell us more about what you want</label>
            <small class="single-help">Share any extra details that will help HIG understand your request.</small>
            <textarea class="form-control" id="description" name="description" rows="6" placeholder="Share preferred design changes, room needs, budget expectations, and timeline."><?php echo e((string) $old['description']); ?></textarea>
        </div>
        <div class="single-form-actions">
            <span class="single-muted">HIG will review your selections before issuing a project estimate.</span>
            <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Submit Request</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
