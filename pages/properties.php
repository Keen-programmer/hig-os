<?php
$page_title = 'Properties';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';
require_once __DIR__ . '/../includes/single_buyer_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);
ensure_single_buyer_schema($pdo);
single_buyer_release_expired_reservations($pdo);
sync_all_group_purchase_property_statuses($pdo, (int) $_SESSION['user_id']);
$errors = [];
$success = '';

if (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
    $success = 'Property deleted successfully.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_property') {
    $propertyId = (int) ($_POST['property_id'] ?? 0);

    if ($propertyId <= 0) {
        $errors[] = 'Invalid property selected for deletion.';
    } elseif (delete_property_with_images($pdo, $propertyId)) {
        header('Location: ' . app_url('pages/properties.php?deleted=1'));
        exit;
    } else {
        $errors[] = 'This property cannot be deleted because it is linked to an active or completed group purchase record. You may archive it instead.';
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$typeFilter = trim((string) ($_GET['property_type'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$locationFilter = trim((string) ($_GET['location'] ?? ''));
$minPrice = normalize_property_money($_GET['min_price'] ?? null);
$maxPrice = normalize_property_money($_GET['max_price'] ?? null);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(title LIKE :search_title OR property_code LIKE :search_code OR estate_name LIKE :search_estate OR location LIKE :search_location)';
    $searchTerm = '%' . $search . '%';
    $params['search_title'] = $searchTerm;
    $params['search_code'] = $searchTerm;
    $params['search_estate'] = $searchTerm;
    $params['search_location'] = $searchTerm;
}

if (in_array($typeFilter, PROPERTY_TYPES, true)) {
    $where[] = 'property_type = :property_type';
    $params['property_type'] = $typeFilter;
}

if (in_array($statusFilter, PROPERTY_STATUSES, true)) {
    $where[] = 'status = :status';
    $params['status'] = $statusFilter;
}

if ($locationFilter !== '') {
    $where[] = 'location LIKE :location_filter';
    $params['location_filter'] = '%' . $locationFilter . '%';
}

if ($minPrice !== null) {
    $where[] = 'price >= :min_price';
    $params['min_price'] = $minPrice;
}

if ($maxPrice !== null) {
    $where[] = 'price <= :max_price';
    $params['max_price'] = $maxPrice;
}

$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$countStatement = $pdo->prepare("SELECT COUNT(*) FROM properties {$whereSql}");
$countStatement->execute($params);
$totalProperties = (int) $countStatement->fetchColumn();
$totalPages = max(1, (int) ceil($totalProperties / $perPage));

$propertyStatement = $pdo->prepare(
    "SELECT properties.*, users.name AS created_by_name,
            group_users.full_name AS reserved_buyer_name,
            single_buyer_requests.title AS reserved_request_title,
            single_buyer_requests.status AS reserved_request_status
     FROM properties
     LEFT JOIN users ON users.id = properties.created_by
     LEFT JOIN group_users ON group_users.id = properties.reserved_by_buyer_id
     LEFT JOIN single_buyer_requests ON single_buyer_requests.id = properties.reserved_request_id
     {$whereSql}
     ORDER BY properties.created_at DESC
     LIMIT :limit OFFSET :offset"
);

foreach ($params as $key => $value) {
    $propertyStatement->bindValue(':' . $key, $value, PDO::PARAM_STR);
}

$propertyStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$propertyStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
$propertyStatement->execute();
$properties = $propertyStatement->fetchAll();
$waitlistCounts = single_buyer_property_waitlist_counts($pdo, array_map(static fn(array $property): int => (int) $property['id'], $properties));

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Property Management</span>
                <h1>Properties</h1>
                <p>Manage land, plots, apartments, duplexes, homes, and commercial inventory.</p>
            </div>
            <div class="topbar-actions">
                <a class="btn btn-primary" href="<?php echo e(app_url('pages/property_create.php')); ?>"><i class="bi bi-plus-lg"></i> Add Property</a>
            </div>
        </header>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $error): ?>
                    <div><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="alert alert-success">
                <?php echo e($success); ?>
            </div>
        <?php endif; ?>

        <section class="dashboard-panel module-panel">
            <form class="row g-3 align-items-end" method="get" action="<?php echo e(app_url('pages/properties.php')); ?>">
                <div class="col-lg-3">
                    <label class="form-label" for="search">Search</label>
                    <input class="form-control" type="search" id="search" name="search" value="<?php echo e($search); ?>" placeholder="Title, code, estate, location">
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label" for="property_type">Type</label>
                    <select class="form-select" id="property_type" name="property_type">
                        <option value="">All types</option>
                        <?php foreach (PROPERTY_TYPES as $type): ?>
                            <option value="<?php echo e($type); ?>" <?php echo $typeFilter === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach (PROPERTY_STATUSES as $status): ?>
                            <option value="<?php echo e($status); ?>" <?php echo $statusFilter === $status ? 'selected' : ''; ?>><?php echo e($status); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label" for="location">Location</label>
                    <input class="form-control" id="location" name="location" value="<?php echo e($locationFilter); ?>">
                </div>
                <div class="col-md-3 col-lg-1">
                    <label class="form-label" for="min_price">Min</label>
                    <input class="form-control" id="min_price" name="min_price" inputmode="decimal" value="<?php echo e((string) ($_GET['min_price'] ?? '')); ?>">
                </div>
                <div class="col-md-3 col-lg-1">
                    <label class="form-label" for="max_price">Max</label>
                    <input class="form-control" id="max_price" name="max_price" inputmode="decimal" value="<?php echo e((string) ($_GET['max_price'] ?? '')); ?>">
                </div>
                <div class="col-lg-1 d-grid">
                    <button class="btn btn-primary" type="submit" aria-label="Filter properties"><i class="bi bi-search"></i></button>
                </div>
            </form>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Inventory</span>
                    <h2>Property Listings</h2>
                </div>
                <span class="status-pill"><?php echo number_format($totalProperties); ?> records</span>
            </div>

            <ul class="nav nav-pills property-view-tabs mb-4" id="propertyViewTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="cards-tab" data-bs-toggle="pill" data-bs-target="#cards-view" type="button" role="tab" aria-controls="cards-view" aria-selected="true"><i class="bi bi-grid-3x3-gap"></i> Cards</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="table-tab" data-bs-toggle="pill" data-bs-target="#table-view" type="button" role="tab" aria-controls="table-view" aria-selected="false"><i class="bi bi-table"></i> Table</button>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="cards-view" role="tabpanel" aria-labelledby="cards-tab" tabindex="0">
                    <div class="property-card-grid">
                        <?php if ($properties === []): ?>
                            <p class="text-muted mb-0">No properties found.</p>
                        <?php endif; ?>

                        <?php foreach ($properties as $property): ?>
                            <article class="property-card">
                                <a class="property-card-image" href="<?php echo e(app_url('pages/property_view.php?id=' . (int) $property['id'])); ?>">
                                    <?php if (!empty($property['featured_image'])): ?>
                                        <img class="property-card-img" src="<?php echo e(app_url($property['featured_image'])); ?>" alt="<?php echo e($property['title']); ?>">
                                    <?php else: ?>
                                        <span><i class="bi bi-image"></i></span>
                                    <?php endif; ?>
                                </a>
                                <div class="property-card-body">
                                    <div class="property-card-topline">
                                        <span><?php echo e($property['property_code']); ?></span>
                                        <span class="badge <?php echo e(property_status_badge_class($property['status'])); ?>"><?php echo e($property['status']); ?></span>
                                    </div>
                                    <h3><a href="<?php echo e(app_url('pages/property_view.php?id=' . (int) $property['id'])); ?>"><?php echo e($property['title']); ?></a></h3>
                                    <p><i class="bi bi-geo-alt"></i> <?php echo e($property['location']); ?></p>
                                    <div class="property-meta">
                                        <span><?php echo e($property['property_type']); ?></span>
                                        <?php if (!empty($property['size'])): ?><span><?php echo e($property['size']); ?></span><?php endif; ?>
                                    </div>
                                    <div class="property-meta">
                                        <span>Timer: <?php echo (int) ($property['reservation_enabled'] ?? 1) === 1 ? e((string) (($property['reservation_duration_value'] ?? 48) . ' ' . ($property['reservation_duration_unit'] ?? 'hours'))) : 'Disabled'; ?></span>
                                        <span>Waitlist: <?php echo number_format((int) ($waitlistCounts[(int) $property['id']] ?? 0)); ?></span>
                                    </div>
                                    <?php if (($property['status'] ?? '') === 'Reserved'): ?>
                                        <small class="text-muted d-block">
                                            Reserved buyer: <?php echo !empty($property['reserved_buyer_name']) ? e((string) $property['reserved_buyer_name']) : '-'; ?>
                                            <?php echo !empty($property['reservation_expires_at']) ? ' - Expires ' . e(date('M j, Y g:i A', strtotime((string) $property['reservation_expires_at']))) : ''; ?>
                                        </small>
                                    <?php endif; ?>
                                    <div class="property-card-footer">
                                        <strong><?php echo e(format_property_money($property['price'])); ?></strong>
                                        <div class="btn-group btn-group-sm">
                                            <a class="btn btn-outline-primary" href="<?php echo e(app_url('pages/property_view.php?id=' . (int) $property['id'])); ?>">View</a>
                                            <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/property_edit.php?id=' . (int) $property['id'])); ?>">Edit</a>
                                            <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#deletePropertyModal<?php echo (int) $property['id']; ?>">Delete</button>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="tab-pane fade" id="table-view" role="tabpanel" aria-labelledby="table-tab" tabindex="0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle crm-table">
                            <thead>
                                <tr>
                                    <th>Property</th>
                                    <th>Type</th>
                                    <th>Location</th>
                                    <th>Price</th>
                                    <th>Status</th>
                                    <th>Reservation</th>
                                    <th>Waitlist</th>
                                    <th>Created</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($properties === []): ?>
                                    <tr>
                                        <td colspan="9" class="text-center text-muted py-4">No properties found.</td>
                                    </tr>
                                <?php endif; ?>

                                <?php foreach ($properties as $property): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo e($property['title']); ?></strong>
                                            <small class="d-block text-muted"><?php echo e($property['property_code']); ?></small>
                                        </td>
                                        <td><?php echo e($property['property_type']); ?></td>
                                        <td><?php echo e($property['location']); ?></td>
                                        <td><?php echo e(format_property_money($property['price'])); ?></td>
                                        <td><span class="badge <?php echo e(property_status_badge_class($property['status'])); ?>"><?php echo e($property['status']); ?></span></td>
                                        <td>
                                            <span><?php echo (int) ($property['reservation_enabled'] ?? 1) === 1 ? e((string) (($property['reservation_duration_value'] ?? 48) . ' ' . ($property['reservation_duration_unit'] ?? 'hours'))) : 'Disabled'; ?></span>
                                            <?php if (($property['status'] ?? '') === 'Reserved'): ?>
                                                <small class="d-block text-muted">
                                                    <?php echo !empty($property['reserved_buyer_name']) ? e((string) $property['reserved_buyer_name']) : 'Buyer not linked'; ?>
                                                    <?php echo !empty($property['reservation_expires_at']) ? ' - ' . e(date('M j, Y g:i A', strtotime((string) $property['reservation_expires_at']))) : ''; ?>
                                                </small>
                                                <?php if (!empty($property['reserved_request_id'])): ?>
                                                    <a class="small" href="<?php echo e(app_url('pages/single_buyer_request_view.php?id=' . (int) $property['reserved_request_id'])); ?>">Request #<?php echo (int) $property['reserved_request_id']; ?></a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo number_format((int) ($waitlistCounts[(int) $property['id']] ?? 0)); ?></td>
                                        <td><?php echo e(date('M j, Y', strtotime($property['created_at']))); ?></td>
                                        <td class="text-end">
                                            <div class="btn-group btn-group-sm">
                                                <a class="btn btn-outline-primary" href="<?php echo e(app_url('pages/property_view.php?id=' . (int) $property['id'])); ?>">View</a>
                                                <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/property_edit.php?id=' . (int) $property['id'])); ?>">Edit</a>
                                                <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#deletePropertyModal<?php echo (int) $property['id']; ?>">Delete</button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav aria-label="Property pagination" class="mt-4">
                    <ul class="pagination justify-content-end mb-0">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php
                            $query = http_build_query([
                                'search' => $search,
                                'property_type' => $typeFilter,
                                'status' => $statusFilter,
                                'location' => $locationFilter,
                                'min_price' => $_GET['min_price'] ?? '',
                                'max_price' => $_GET['max_price'] ?? '',
                                'page' => $i,
                            ]);
                            ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo e(app_url('pages/properties.php?' . $query)); ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            <?php endif; ?>
        </section>

        <?php foreach ($properties as $property): ?>
            <div class="modal fade" id="deletePropertyModal<?php echo (int) $property['id']; ?>" tabindex="-1" aria-labelledby="deletePropertyModalLabel<?php echo (int) $property['id']; ?>" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title fs-5" id="deletePropertyModalLabel<?php echo (int) $property['id']; ?>">Delete property?</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            This will permanently delete <?php echo e($property['title']); ?> and all uploaded images for this property.
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <form method="post" action="<?php echo e(app_url('pages/properties.php')); ?>">
                                <input type="hidden" name="action" value="delete_property">
                                <input type="hidden" name="property_id" value="<?php echo (int) $property['id']; ?>">
                                <button type="submit" class="btn btn-danger">Delete Property</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
