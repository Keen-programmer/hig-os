<?php
$page_title = 'Portfolio Investment';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$errors = [];
$success = '';
$old = ['preferred_location' => '', 'budget' => '', 'land_size' => '', 'description' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = array_merge($old, $_POST);
    $input = $_POST;
    $input['property_type'] = 'Other';
    [$data, $errors] = single_buyer_validate_request($input, 'portfolio_investment');

    if ($errors === []) {
        single_buyer_create_request($pdo, (int) $buyer['id'], $data);
        $success = 'Portfolio investment request submitted. HIG will review your land banking goals.';
        $old = array_fill_keys(array_keys($old), '');
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div><span class="single-kicker">Portfolio Investment</span><h1>Start your land banking request</h1><p>Share your preferred location, budget, land size, and portfolio objective.</p></div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>"><i class="bi bi-arrow-left"></i> Overview</a>
</header>

<section class="single-panel">
    <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
    <form method="post" action="<?php echo e(app_url('single_buyer/portfolio_investment.php')); ?>" class="single-form-grid">
        <div class="single-form-section">
            <h2>Step 1: Investment Location</h2>
            <label class="form-label" for="preferred_location">Where do you want this project?</label>
            <input class="form-control" id="preferred_location" name="preferred_location" value="<?php echo e((string) $old['preferred_location']); ?>" placeholder="e.g. Ibeju-Lekki, Lugbe, Guzape">
            <small class="single-help">Enter the city, estate, district, or area you prefer.</small>
        </div>
        <div class="single-form-section">
            <h2>Step 2: Budget and Land Size</h2>
            <label class="form-label" for="budget">Investment Budget</label>
            <input class="form-control mb-3" id="budget" name="budget" value="<?php echo e((string) $old['budget']); ?>" placeholder="e.g. 15000000">
            <label class="form-label" for="land_size">Preferred Land Size</label>
            <input class="form-control" id="land_size" name="land_size" value="<?php echo e((string) $old['land_size']); ?>" placeholder="e.g. 500sqm, 2 plots">
        </div>
        <div class="single-form-section single-form-wide">
            <h2>Step 3: Portfolio Goal</h2>
            <label class="form-label" for="description">Tell us more about what you want</label>
            <small class="single-help">Share any extra details that will help HIG understand your request.</small>
            <textarea class="form-control" id="description" name="description" rows="5" placeholder="Tell us whether this is for resale, long-term hold, rental development, or family portfolio planning."><?php echo e((string) $old['description']); ?></textarea>
        </div>
        <div class="single-form-actions">
            <span class="single-muted">Step 4: Submit Request</span>
            <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Submit Request</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
