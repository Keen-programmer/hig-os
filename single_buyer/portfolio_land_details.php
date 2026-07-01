<?php
$page_title = 'Land Details';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);
cleanupInvalidReservationsForBuyer($pdo, (int) $buyer['id']);

$propertyId = (int) ($_GET['id'] ?? $_POST['property_id'] ?? 0);
$land = $propertyId > 0 ? single_buyer_get_portfolio_land($pdo, $propertyId, false) : null;
$errors = [];
$flashMessages = get_flash_messages();
$formKey = 'single_buyer_start_portfolio_' . $propertyId;
$waitlistFormKey = 'single_buyer_start_portfolio_waitlist_' . $propertyId;
$inquiryFormKey = 'single_buyer_portfolio_inquiry_' . $propertyId;

if (!$land) {
    http_response_code(404);
    require_once __DIR__ . '/includes/header.php';
    ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-exclamation-circle"></i>
            <h2>Land not found</h2>
            <p class="single-muted">This land is not available for portfolio investment.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/portfolio_investment.php')); ?>">Back to Portfolio Investment</a>
        </div>
    </section>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'start_investment');

    if ($action === 'send_inquiry') {
        if (!validateFormToken($inquiryFormKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (single_buyer_create_portfolio_inquiry($pdo, (int) $buyer['id'], null, $propertyId, (string) ($_POST['subject'] ?? ''), (string) ($_POST['message'] ?? ''), $errors)) {
            invalidateFormToken($inquiryFormKey);
            set_flash_message('success', 'Your message has been sent to HIG.');
            header('Location: ' . app_url('single_buyer/portfolio_land_details.php?id=' . $propertyId));
            exit;
        }
    } elseif ($action === 'join_waitlist') {
        if (!validateFormToken($waitlistFormKey, $_POST['form_token'] ?? null)) {
            $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        } elseif (single_buyer_join_property_waitlist($pdo, $propertyId, (int) $buyer['id'])) {
            invalidateFormToken($waitlistFormKey);
            set_flash_message('success', 'You have joined the waitlist for this property.');
            header('Location: ' . app_url('single_buyer/portfolio_land_details.php?id=' . $propertyId));
            exit;
        } else {
            $errors[] = 'We could not add you to the waitlist. Please try again.';
        }
    } elseif (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } else {
        $requestId = single_buyer_start_portfolio_investment($pdo, (int) $buyer['id'], $propertyId, $errors);

        if ($requestId > 0) {
            invalidateFormToken($formKey);
            set_flash_message('success', 'Portfolio investment started. Upload payment proof when ready.');
            header('Location: ' . app_url('single_buyer/portfolio_payment.php?id=' . $requestId));
            exit;
        }
    }
}

$images = get_property_images($pdo, $propertyId);
$heroImage = (string) (($land['featured_image'] ?? '') ?: ($images[0]['image_path'] ?? ''));
$status = (string) ($land['status'] ?? 'Available');
$propertyAction = single_buyer_portfolio_property_action($pdo, $land, (int) $buyer['id']);

require_once __DIR__ . '/includes/header.php';
?>

<?php foreach ($flashMessages as $flash): ?><div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div><?php endforeach; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Portfolio Land</span>
        <h1><?php echo e((string) $land['title']); ?></h1>
        <p><?php echo e((string) $land['location']); ?><?php echo !empty($land['estate_name']) ? ' - ' . e((string) $land['estate_name']) : ''; ?></p>
    </div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/portfolio_investment.php')); ?>"><i class="bi bi-arrow-left"></i> Available Lands</a>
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

    <aside class="single-panel single-land-summary" id="start-investment">
        <span class="badge <?php echo e((string) $propertyAction['badge_class']); ?>"><?php echo e((string) $propertyAction['badge_label']); ?></span>
        <strong class="single-land-detail-price"><?php echo e(single_buyer_format_money($land['price'] ?? null)); ?></strong>
        <dl class="single-land-specs">
            <div><dt>Location</dt><dd><?php echo e((string) $land['location']); ?></dd></div>
            <div><dt>Estate / Area</dt><dd><?php echo e((string) (($land['estate_name'] ?? '') ?: 'Not specified')); ?></dd></div>
            <div><dt>Land Size</dt><dd><?php echo e((string) (($land['size'] ?? '') ?: 'Size on request')); ?></dd></div>
            <div><dt>Property Code</dt><dd><?php echo e((string) $land['property_code']); ?></dd></div>
        </dl>
        <?php if ($propertyAction['button_type'] === 'start'): ?>
            <form method="post" action="<?php echo e(app_url('single_buyer/portfolio_land_details.php?id=' . $propertyId)); ?>" data-prevent-double-submit>
                <input type="hidden" name="property_id" value="<?php echo $propertyId; ?>">
                <input type="hidden" name="action" value="start_investment">
                <?php echo form_token_input($formKey); ?>
                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-graph-up-arrow"></i> <?php echo e((string) $propertyAction['button_label']); ?></button>
            </form>
        <?php elseif ($propertyAction['button_type'] === 'link'): ?>
            <p class="single-muted mb-2"><?php echo e((string) $propertyAction['badge_label']); ?></p>
            <a class="btn btn-primary w-100" href="<?php echo e((string) $propertyAction['button_url']); ?>"><?php echo e((string) $propertyAction['button_label']); ?></a>
        <?php elseif ($propertyAction['button_type'] === 'waitlist'): ?>
            <p class="single-muted mb-2"><?php echo e((string) $propertyAction['badge_label']); ?></p>
            <form method="post" action="<?php echo e(app_url('single_buyer/portfolio_land_details.php?id=' . $propertyId)); ?>" data-prevent-double-submit>
                <input type="hidden" name="property_id" value="<?php echo $propertyId; ?>">
                <input type="hidden" name="action" value="join_waitlist">
                <?php echo form_token_input($waitlistFormKey); ?>
                <button class="btn btn-outline-primary w-100" type="submit"><?php echo e((string) $propertyAction['button_label']); ?></button>
            </form>
        <?php else: ?>
            <button class="btn btn-outline-secondary w-100" type="button" disabled><?php echo e((string) $propertyAction['button_label']); ?></button>
        <?php endif; ?>
        <button class="btn btn-outline-primary w-100" type="button" data-bs-toggle="modal" data-bs-target="#portfolioInquiryModal">
            <i class="bi bi-chat-dots"></i> Contact HIG About This Land
        </button>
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

<section class="single-panel">
    <div class="single-section-head">
        <div>
            <span class="single-kicker">Documents</span>
            <h2>Available documents</h2>
        </div>
    </div>
    <p class="single-muted mb-0">Documents for this land will be shared by HIG during documentation and allocation.</p>
</section>

<div class="modal fade" id="portfolioInquiryModal" tabindex="-1" aria-labelledby="portfolioInquiryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content single-contact-modal">
            <form method="post" action="<?php echo e(app_url('single_buyer/portfolio_land_details.php?id=' . $propertyId)); ?>" data-prevent-double-submit>
                <div class="modal-header">
                    <div>
                        <span class="single-kicker">Land Inquiry</span>
                        <h2 class="modal-title" id="portfolioInquiryModalLabel">Contact HIG About This Land</h2>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="single-muted">Need more information or want to discuss this land? Send HIG a message.</p>
                    <input type="hidden" name="action" value="send_inquiry">
                    <?php echo form_token_input($inquiryFormKey); ?>
                    <label class="form-label" for="subject">Subject</label>
                    <input class="form-control mb-3" id="subject" name="subject" maxlength="190" value="Inquiry about <?php echo e((string) $land['title']); ?>" required>
                    <label class="form-label" for="message">Message</label>
                    <textarea class="form-control" id="message" name="message" rows="5" required></textarea>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" type="submit">Send Message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
