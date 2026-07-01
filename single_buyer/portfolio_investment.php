<?php
$page_title = 'Portfolio Investment';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);
cleanupInvalidReservationsForBuyer($pdo, (int) $buyer['id']);

$errors = [];
$flashMessages = get_flash_messages();
$formKeyPrefix = 'single_buyer_start_portfolio_';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $propertyId = (int) ($_POST['property_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? 'start_investment');
    $formKey = $formKeyPrefix . ($action === 'join_waitlist' ? 'waitlist_' : '') . $propertyId;

    if ($propertyId <= 0) {
        $errors[] = 'Select a valid land record.';
    } elseif (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    } elseif ($action === 'join_waitlist') {
        if (single_buyer_join_property_waitlist($pdo, $propertyId, (int) $buyer['id'])) {
            invalidateFormToken($formKey);
            set_flash_message('success', 'You have joined the waitlist for this property.');
            header('Location: ' . app_url('single_buyer/portfolio_investment.php'));
            exit;
        }
        $errors[] = 'We could not add you to the waitlist. Please try again.';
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

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'location' => trim((string) ($_GET['location'] ?? '')),
    'min_price' => trim((string) ($_GET['min_price'] ?? '')),
    'max_price' => trim((string) ($_GET['max_price'] ?? '')),
    'size' => trim((string) ($_GET['size'] ?? '')),
];
$lands = single_buyer_portfolio_lands($pdo, $filters);
$locations = single_buyer_portfolio_locations($pdo);

require_once __DIR__ . '/includes/header.php';
?>

<?php foreach ($flashMessages as $flash): ?><div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div><?php endforeach; ?>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>

<header class="single-page-head single-portfolio-head">
    <div>
        <span class="single-kicker">Portfolio Investment</span>
        <h1>Portfolio Investment</h1>
        <p>Select available land and start building your real estate portfolio.</p>
    </div>
    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>"><i class="bi bi-arrow-left"></i> Overview</a>
</header>

<section class="single-panel single-portfolio-filter-panel">
    <form class="single-portfolio-filters" method="get" action="<?php echo e(app_url('single_buyer/portfolio_investment.php')); ?>">
        <div class="single-filter-search">
            <label class="form-label" for="search">Search</label>
            <div class="single-input-icon">
                <i class="bi bi-search"></i>
                <input class="form-control" type="search" id="search" name="search" value="<?php echo e($filters['search']); ?>" placeholder="Search by land name or location">
            </div>
        </div>
        <div>
            <label class="form-label" for="location">Location</label>
            <select class="form-select" id="location" name="location">
                <option value="">All locations</option>
                <?php foreach ($locations as $location): ?>
                    <option value="<?php echo e($location); ?>" <?php echo $filters['location'] === $location ? 'selected' : ''; ?>><?php echo e($location); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="min_price">Min price</label>
            <input class="form-control" id="min_price" name="min_price" inputmode="decimal" value="<?php echo e($filters['min_price']); ?>">
        </div>
        <div>
            <label class="form-label" for="max_price">Max price</label>
            <input class="form-control" id="max_price" name="max_price" inputmode="decimal" value="<?php echo e($filters['max_price']); ?>">
        </div>
        <div>
            <label class="form-label" for="size">Land size</label>
            <input class="form-control" id="size" name="size" value="<?php echo e($filters['size']); ?>" placeholder="500sqm, plot">
        </div>
        <div class="single-filter-actions">
            <button class="btn btn-primary" type="submit"><i class="bi bi-funnel"></i> Apply</button>
            <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/portfolio_investment.php')); ?>">Reset</a>
        </div>
    </form>
</section>

<section class="single-portfolio-grid">
    <?php if ($lands === []): ?>
        <div class="single-panel">
            <div class="single-empty-state single-empty-premium">
                <i class="bi bi-map"></i>
                <h2>No available land found</h2>
                <p class="single-muted">Try another location, price range, or land size.</p>
            </div>
        </div>
    <?php endif; ?>

    <?php foreach ($lands as $land): ?>
        <?php
        $propertyId = (int) $land['id'];
        $waitlistFormKey = $formKeyPrefix . 'waitlist_' . $propertyId;
        $image = (string) ($land['featured_image'] ?? '');
        $status = (string) ($land['status'] ?? 'Available');
        $propertyAction = single_buyer_portfolio_property_action($pdo, $land, (int) $buyer['id']);
        ?>
        <article class="single-land-card">
            <a class="single-land-image" href="<?php echo e(app_url('single_buyer/portfolio_land_details.php?id=' . $propertyId)); ?>">
                <?php if ($image !== ''): ?>
                    <img src="<?php echo e(app_url($image)); ?>" alt="<?php echo e((string) $land['title']); ?>">
                <?php else: ?>
                    <span><i class="bi bi-image"></i></span>
                <?php endif; ?>
                <em><?php echo e((string) $propertyAction['badge_label']); ?></em>
            </a>
            <div class="single-land-body">
                <div>
                    <span class="single-kicker"><?php echo e((string) (($land['estate_name'] ?? '') ?: $land['location'])); ?></span>
                    <h2><?php echo e((string) $land['title']); ?></h2>
                    <p><i class="bi bi-geo-alt"></i> <?php echo e((string) $land['location']); ?></p>
                </div>
                <div class="single-land-meta">
                    <span><i class="bi bi-rulers"></i><?php echo e((string) (($land['size'] ?? '') ?: 'Size on request')); ?></span>
                    <strong><?php echo e(format_money_short($land['price'] ?? null)); ?></strong>
                </div>
                <div class="single-land-actions">
                    <a class="btn btn-outline-primary" href="<?php echo e(app_url('single_buyer/portfolio_land_details.php?id=' . $propertyId)); ?>">View Details</a>
                    <?php if ($propertyAction['button_type'] === 'start'): ?>
                        <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/portfolio_land_details.php?id=' . $propertyId . '#start-investment')); ?>"><?php echo e((string) $propertyAction['button_label']); ?></a>
                    <?php elseif ($propertyAction['button_type'] === 'link'): ?>
                        <a class="btn btn-primary" href="<?php echo e((string) $propertyAction['button_url']); ?>"><?php echo e((string) $propertyAction['button_label']); ?></a>
                    <?php elseif ($propertyAction['button_type'] === 'waitlist'): ?>
                        <form method="post" action="<?php echo e(app_url('single_buyer/portfolio_investment.php')); ?>" data-prevent-double-submit>
                            <input type="hidden" name="property_id" value="<?php echo $propertyId; ?>">
                            <input type="hidden" name="action" value="join_waitlist">
                            <?php echo form_token_input($waitlistFormKey); ?>
                            <button class="btn btn-outline-primary" type="submit"><?php echo e((string) $propertyAction['button_label']); ?></button>
                        </form>
                    <?php else: ?>
                        <button class="btn btn-outline-secondary" type="button" disabled><?php echo e((string) $propertyAction['button_label']); ?></button>
                    <?php endif; ?>
                </div>
                <?php if (strtolower($status) === 'reserved'): ?>
                    <p class="single-muted mb-0 mt-2"><?php echo e((string) $propertyAction['badge_label']); ?></p>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
