<?php
$page_title = 'Turnkey Land Details';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);
cleanupInvalidReservationsForBuyer($pdo, (int) $buyer['id']);

$propertyId = (int) ($_GET['id'] ?? $_POST['property_id'] ?? 0);
$land = $propertyId > 0 ? single_buyer_get_turnkey_land($pdo, $propertyId) : null;
$errors = [];
$flashMessages = get_flash_messages();
$formKey = 'single_buyer_turnkey_land_select_' . $propertyId;
$waitlistFormKey = 'single_buyer_turnkey_land_waitlist_' . $propertyId;

if (!$land) {
    http_response_code(404);
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-exclamation-circle"></i>
            <h2>Land not found</h2>
            <p class="single-muted">This land is not available for turnkey setup.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/turnkey_available_lands.php')); ?>">Back to Available Lands</a>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'select_land');

    if ($action === 'join_waitlist') {
        if (!validateFormToken($waitlistFormKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (single_buyer_join_property_waitlist($pdo, $propertyId, (int) $buyer['id'])) {
            invalidateFormToken($waitlistFormKey);
            set_flash_message('success', 'You have joined the waitlist for this land.');
            header('Location: ' . app_url('single_buyer/turnkey_land_details.php?id=' . $propertyId));
            exit;
        } else {
            $errors[] = 'We could not add you to the waitlist. Please try again.';
        }
    } elseif (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } else {
        $requestId = single_buyer_start_turnkey_existing_land($pdo, (int) $buyer['id'], $propertyId, $errors);

        if ($requestId > 0) {
            invalidateFormToken($formKey);
            set_flash_message('success', 'Land selected and reserved. Choose your payment preference to continue setup.');
            header('Location: ' . app_url('single_buyer/turnkey_select_design.php?id=' . $requestId));
            exit;
        }
    }
}

$images = get_property_images($pdo, $propertyId);
$heroImage = (string) (($land['featured_image'] ?? '') ?: ($images[0]['image_path'] ?? ''));
$propertyAction = single_buyer_turnkey_property_action($pdo, $land, (int) $buyer['id']);
$reservation = single_buyer_property_reservation_summary($pdo, $propertyId);
$reservedForCurrentBuyer = (int) ($reservation['reserved_by_buyer_id'] ?? 0) === (int) $buyer['id'];

require_once __DIR__ . '/includes/header.php';
?>

<?php foreach ($flashMessages as $flash): ?><div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div><?php endforeach; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Turnkey Available Land</span>
        <h1><?php echo e((string) $land['title']); ?></h1>
        <p><?php echo e((string) $land['location']); ?><?php echo !empty($land['estate_name']) ? ' - ' . e((string) $land['estate_name']) : ''; ?></p>
    </div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/turnkey_available_lands.php')); ?>"><i class="bi bi-arrow-left"></i> Available Lands</a>
</header>

<section class="single-land-detail-layout">
    <div class="single-land-gallery">
        <div class="single-land-hero-image">
            <?php if ($heroImage !== ''): ?>
                <img src="<?php echo e(app_url($heroImage)); ?>" alt="<?php echo e((string) $land['title']); ?>">
            <?php else: ?>
                <span><i class="bi bi-image"></i></span>
            <?php endif; ?>
        </div>
        <?php if ($images !== []): ?>
            <div class="single-land-thumb-grid">
                <?php foreach ($images as $image): ?>
                    <a href="<?php echo e(app_url((string) $image['image_path'])); ?>" target="_blank" rel="noopener">
                        <img src="<?php echo e(app_url((string) $image['image_path'])); ?>" alt="<?php echo e((string) (($image['original_name'] ?? '') ?: $land['title'])); ?>">
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <aside class="single-panel single-land-summary">
        <span class="badge <?php echo e((string) $propertyAction['badge_class']); ?>"><?php echo e((string) $propertyAction['badge_label']); ?></span>
        <strong class="single-land-detail-price"><?php echo e(single_buyer_format_money($land['price'] ?? null)); ?></strong>
        <dl class="single-land-specs">
            <div><dt>Location</dt><dd><?php echo e((string) $land['location']); ?></dd></div>
            <div><dt>Estate / Area</dt><dd><?php echo e((string) (($land['estate_name'] ?? '') ?: 'Not specified')); ?></dd></div>
            <div><dt>Land Size</dt><dd><?php echo e((string) (($land['size'] ?? '') ?: 'Size on request')); ?></dd></div>
            <div><dt>Property Code</dt><dd><?php echo e((string) $land['property_code']); ?></dd></div>
        </dl>

        <?php if (!empty($reservation['reserved_request_title']) || !empty($reservation['reservation_expires_at']) || (int) ($reservation['waitlist_count'] ?? 0) > 0): ?>
            <div class="single-inline-action-card">
                <strong>Reservation info</strong>
                <?php if ($reservedForCurrentBuyer): ?>
                    <p>This land is reserved for you<?php echo !empty($reservation['reservation_expires_at']) ? ' until ' . e(date('M j, Y g:i A', strtotime((string) $reservation['reservation_expires_at']))) : '.'; ?></p>
                <?php elseif (strtolower((string) ($land['status'] ?? '')) === 'reserved'): ?>
                    <p>This land is currently reserved by another buyer.</p>
                <?php else: ?>
                    <p><?php echo (int) ($reservation['waitlist_count'] ?? 0); ?> buyer(s) have joined the waitlist.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($propertyAction['button_type'] === 'start'): ?>
            <form method="post" action="<?php echo e(app_url('single_buyer/turnkey_land_details.php?id=' . $propertyId)); ?>" data-prevent-double-submit>
                <input type="hidden" name="property_id" value="<?php echo $propertyId; ?>">
                <input type="hidden" name="action" value="select_land">
                <?php echo form_token_input($formKey); ?>
                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-check2-circle"></i> <?php echo e((string) $propertyAction['button_label']); ?></button>
            </form>
        <?php elseif ($propertyAction['button_type'] === 'link'): ?>
            <a class="btn btn-primary w-100" href="<?php echo e((string) $propertyAction['button_url']); ?>"><?php echo e((string) $propertyAction['button_label']); ?></a>
        <?php elseif ($propertyAction['button_type'] === 'waitlist'): ?>
            <form method="post" action="<?php echo e(app_url('single_buyer/turnkey_land_details.php?id=' . $propertyId)); ?>" data-prevent-double-submit>
                <input type="hidden" name="property_id" value="<?php echo $propertyId; ?>">
                <input type="hidden" name="action" value="join_waitlist">
                <?php echo form_token_input($waitlistFormKey); ?>
                <button class="btn btn-outline-primary w-100" type="submit"><?php echo e((string) $propertyAction['button_label']); ?></button>
            </form>
        <?php else: ?>
            <button class="btn btn-outline-secondary w-100" type="button" disabled><?php echo e((string) $propertyAction['button_label']); ?></button>
        <?php endif; ?>
    </aside>
</section>

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Land Description</span>
            <h2>Details</h2>
        </div>
    </div>
    <p class="mb-0"><?php echo nl2br(e((string) (($land['description'] ?? '') ?: 'No description has been added for this land yet.'))); ?></p>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
