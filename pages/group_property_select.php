<?php
$page_title = 'Select Property';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_group_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);
sync_all_group_purchase_property_statuses($pdo);

$filters = [
    'keyword' => trim((string) ($_GET['keyword'] ?? ($_GET['search'] ?? ''))),
    'location' => trim((string) ($_GET['location'] ?? '')),
    'property_type' => trim((string) ($_GET['property_type'] ?? '')),
];

$propertyTypes = ['Land', 'Plot', 'Apartment', 'Duplex', 'Detached House', 'Commercial Property', 'Office Space'];
$conditions = [];
$params = [];
$properties = [];
$loadError = false;

if ($filters['keyword'] !== '') {
    $keywordLike = '%' . $filters['keyword'] . '%';
    $conditions[] = '(title LIKE :title_search OR property_code LIKE :code_search OR estate_name LIKE :estate_search OR location LIKE :keyword_location_search)';
    $params[':title_search'] = $keywordLike;
    $params[':code_search'] = $keywordLike;
    $params[':estate_search'] = $keywordLike;
    $params[':keyword_location_search'] = $keywordLike;
}

if ($filters['location'] !== '') {
    $conditions[] = 'location LIKE :location';
    $params[':location'] = '%' . $filters['location'] . '%';
}

if (in_array($filters['property_type'], $propertyTypes, true)) {
    $conditions[] = 'property_type = :property_type';
    $params[':property_type'] = $filters['property_type'];
}

$whereSql = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
try {
    $statement = $pdo->prepare("SELECT * FROM properties {$whereSql} ORDER BY created_at DESC");
    $statement->execute($params);
    $properties = $statement->fetchAll();
} catch (Throwable $exception) {
    $loadError = true;
    error_log('Property filter load failed: ' . $exception->getMessage());
}
$availableCount = 0;

foreach ($properties as $index => $property) {
    $displayStatus = (string) ($property['status'] ?? '');
    $properties[$index]['group_purchase_available'] = $displayStatus === 'Available';
    $properties[$index]['display_status'] = $displayStatus;

    if ($properties[$index]['group_purchase_available']) {
        $availableCount++;
    }
}

require_once __DIR__ . '/../includes/group_header.php';
?>

<header class="group-page-heading">
    <div>
        <span class="page-kicker">Choose Property</span>
        <h1>Select a property for group purchase</h1>
        <p>Start by choosing the property your group wants to jointly purchase.</p>
    </div>
</header>

<section class="dashboard-panel module-panel">
    <form class="group-filter-panel" method="get" action="<?php echo e(app_url('pages/group_property_select.php')); ?>">
        <div>
            <label class="form-label" for="keyword">Search</label>
            <input class="form-control" id="keyword" name="keyword" value="<?php echo e($filters['keyword']); ?>" placeholder="Search by property name, estate, or keyword">
        </div>
        <div>
            <label class="form-label" for="location">Location</label>
            <input class="form-control" id="location" name="location" value="<?php echo e($filters['location']); ?>" placeholder="Enter location e.g. Lugbe, Guzape, Katampe">
        </div>
        <div>
            <label class="form-label" for="property_type">Property Type</label>
            <select class="form-select" id="property_type" name="property_type">
                <option value="">Any type</option>
                <?php foreach ($propertyTypes as $type): ?>
                    <option value="<?php echo e($type); ?>" <?php echo $filters['property_type'] === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="group-filter-actions">
            <button class="btn btn-primary" type="submit"><i class="bi bi-funnel"></i> Apply</button>
            <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/group_property_select.php')); ?>">Reset</a>
        </div>
    </form>

    <?php if ($loadError): ?>
        <div class="alert alert-danger">Properties could not be loaded. Please try again.</div>
    <?php endif; ?>

    <div class="section-heading">
        <div>
            <span class="page-kicker">Property Inventory</span>
            <h2>Properties</h2>
        </div>
        <span class="status-pill"><?php echo number_format($availableCount); ?> available</span>
    </div>

    <div class="property-card-grid">
        <?php if ($properties === []): ?>
            <p class="text-muted mb-0">No properties found.</p>
        <?php endif; ?>

        <?php foreach ($properties as $property): ?>
            <article class="property-card">
                <div class="property-card-image">
                    <?php if (!empty($property['featured_image'])): ?>
                        <img class="property-card-img" src="<?php echo e(app_url($property['featured_image'])); ?>" alt="<?php echo e($property['title']); ?>">
                    <?php else: ?>
                        <span><i class="bi bi-image"></i></span>
                    <?php endif; ?>
                </div>
                <div class="property-card-body">
                    <div class="property-card-topline">
                        <span><?php echo e($property['property_code']); ?></span>
                        <span class="badge <?php echo e(property_status_badge_class($property['display_status'])); ?>"><?php echo e($property['display_status']); ?></span>
                    </div>
                    <h3><?php echo e($property['title']); ?></h3>
                    <p><i class="bi bi-geo-alt"></i> <?php echo e($property['location']); ?></p>
                    <div class="property-card-footer">
                        <strong><?php echo e(format_property_money($property['price'])); ?></strong>
                        <?php if (!empty($property['group_purchase_available'])): ?>
                            <a class="btn btn-sm btn-primary" href="<?php echo e(app_url('pages/group_application_create.php?property_id=' . (int) $property['id'])); ?>">Start Group Purchase</a>
                        <?php else: ?>
                            <span class="badge <?php echo e(property_status_badge_class($property['display_status'])); ?>"><?php echo e($property['display_status']); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/group_footer.php'; ?>
