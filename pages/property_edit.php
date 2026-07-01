<?php
$page_title = 'Edit Property';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/property_helpers.php';
require_once __DIR__ . '/../includes/notification_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_property_schema($pdo);
$propertyId = (int) ($_GET['id'] ?? 0);
$property = $propertyId > 0 ? get_property($pdo, $propertyId) : null;

if (!$property) {
    http_response_code(404);
    exit('Property not found.');
}

$errors = [];
$images = get_property_images($pdo, $propertyId);
$formData = [
    'title' => $property['title'],
    'property_type' => $property['property_type'],
    'estate_name' => $property['estate_name'] ?? '',
    'location' => $property['location'],
    'address' => $property['address'] ?? '',
    'description' => $property['description'] ?? '',
    'price' => $property['price'],
    'installment_available' => (int) $property['installment_available'],
    'installment_details' => $property['installment_details'] ?? '',
    'status' => $property['status'],
    'show_in_portfolio' => (int) ($property['show_in_portfolio'] ?? 0),
    'reservation_enabled' => (int) ($property['reservation_enabled'] ?? 1),
    'reservation_duration_value' => (int) ($property['reservation_duration_value'] ?? 48),
    'reservation_duration_unit' => (string) ($property['reservation_duration_unit'] ?? 'hours'),
    'size' => $property['size'] ?? '',
    'bedrooms' => $property['bedrooms'] ?? '',
    'bathrooms' => $property['bathrooms'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $oldStatus = (string) ($property['status'] ?? '');
    [$formData, $errors] = validate_property_input($_POST);
    $featuredExistingImageId = (int) ($_POST['featured_existing_image_id'] ?? 0);
    $featuredUploadIndex = max(0, (int) ($_POST['featured_image_index'] ?? 1) - 1);

    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'UPDATE properties
                 SET title = :title,
                     property_type = :property_type,
                     estate_name = :estate_name,
                     location = :location,
                     address = :address,
                     description = :description,
                     price = :price,
                     installment_available = :installment_available,
                     installment_details = :installment_details,
                     status = :status,
                     show_in_portfolio = :show_in_portfolio,
                     reservation_enabled = :reservation_enabled,
                     reservation_duration_value = :reservation_duration_value,
                     reservation_duration_unit = :reservation_duration_unit,
                     size = :size,
                     bedrooms = :bedrooms,
                     bathrooms = :bathrooms
                 WHERE id = :id'
            );
            $statement->execute([
                'title' => $formData['title'],
                'property_type' => $formData['property_type'],
                'estate_name' => $formData['estate_name'] !== '' ? $formData['estate_name'] : null,
                'location' => $formData['location'],
                'address' => $formData['address'] !== '' ? $formData['address'] : null,
                'description' => $formData['description'] !== '' ? $formData['description'] : null,
                'price' => $formData['price'],
                'installment_available' => $formData['installment_available'],
                'installment_details' => $formData['installment_details'] !== '' ? $formData['installment_details'] : null,
                'status' => $formData['status'],
                'show_in_portfolio' => $formData['show_in_portfolio'],
                'reservation_enabled' => $formData['reservation_enabled'],
                'reservation_duration_value' => $formData['reservation_duration_value'],
                'reservation_duration_unit' => $formData['reservation_duration_unit'],
                'size' => $formData['size'] !== '' ? $formData['size'] : null,
                'bedrooms' => $formData['bedrooms'],
                'bathrooms' => $formData['bathrooms'],
                'id' => $propertyId,
            ]);

            if ($formData['status'] !== 'Reserved') {
                $clearReservationStatement = $pdo->prepare(
                    'UPDATE properties
                     SET reservation_expires_at = NULL,
                         reserved_by_buyer_id = NULL,
                         reserved_request_id = NULL
                     WHERE id = :id'
                );
                $clearReservationStatement->execute(['id' => $propertyId]);
            }

            if ($oldStatus !== $formData['status'] && in_array($formData['status'], ['Reserved', 'Sold'], true)) {
                notify_all_admins(
                    $pdo,
                    'Property marked ' . $formData['status'],
                    $formData['title'] . ' is now ' . strtolower($formData['status']) . '.',
                    $formData['status'] === 'Sold' ? 'success' : 'warning',
                    'property',
                    $propertyId
                );
            }

            if ($featuredExistingImageId > 0) {
                $imageStatement = $pdo->prepare('SELECT image_path FROM property_images WHERE id = :id AND property_id = :property_id LIMIT 1');
                $imageStatement->execute([
                    'id' => $featuredExistingImageId,
                    'property_id' => $propertyId,
                ]);
                $featuredImage = $imageStatement->fetch();

                if ($featuredImage) {
                    clear_property_featured_images($pdo, $propertyId);
                    $featureStatement = $pdo->prepare('UPDATE property_images SET is_featured = 1 WHERE id = :id');
                    $featureStatement->execute(['id' => $featuredExistingImageId]);
                    update_property_featured_image($pdo, $propertyId, $featuredImage['image_path']);
                }
            }

            $uploadErrors = upload_property_images($pdo, $propertyId, $_FILES['property_images'] ?? [], (int) $_SESSION['user_id'], $featuredUploadIndex);

            if ($uploadErrors !== []) {
                $errors = array_merge($errors, $uploadErrors);
                $pdo->rollBack();
            } else {
                $pdo->commit();
                header('Location: ' . app_url('pages/property_view.php?id=' . $propertyId . '&updated=1'));
                exit;
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Property could not be updated. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Property Management</span>
                <h1>Edit Property</h1>
                <p><?php echo e($property['property_code']); ?> - update inventory details and featured image.</p>
            </div>
            <div class="topbar-actions d-flex gap-2">
                <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/property_view.php?id=' . $propertyId)); ?>"><i class="bi bi-arrow-left"></i> Details</a>
                <a class="btn btn-outline-primary" href="<?php echo e(app_url('pages/properties.php')); ?>"><i class="bi bi-buildings"></i> Properties</a>
            </div>
        </header>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $error): ?>
                    <div><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Inventory</span>
                    <h2>Property Details</h2>
                </div>
            </div>

            <form class="row g-3" method="post" enctype="multipart/form-data" action="<?php echo e(app_url('pages/property_edit.php?id=' . $propertyId)); ?>">
                <div class="col-md-8">
                    <label class="form-label" for="title">Title</label>
                    <input class="form-control" id="title" name="title" value="<?php echo e($formData['title']); ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="property_type">Property Type</label>
                    <select class="form-select" id="property_type" name="property_type" required>
                        <?php foreach (PROPERTY_TYPES as $type): ?>
                            <option value="<?php echo e($type); ?>" <?php echo $formData['property_type'] === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="estate_name">Estate Name</label>
                    <input class="form-control" id="estate_name" name="estate_name" value="<?php echo e($formData['estate_name']); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="location">Location</label>
                    <input class="form-control" id="location" name="location" value="<?php echo e($formData['location']); ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status" required>
                        <?php foreach (PROPERTY_STATUSES as $status): ?>
                            <option value="<?php echo e($status); ?>" <?php echo $formData['status'] === $status ? 'selected' : ''; ?>><?php echo e($status); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="address">Address</label>
                    <input class="form-control" id="address" name="address" value="<?php echo e($formData['address']); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="price">Price</label>
                    <input class="form-control" id="price" name="price" inputmode="decimal" value="<?php echo e((string) $formData['price']); ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="size">Size</label>
                    <input class="form-control" id="size" name="size" value="<?php echo e($formData['size']); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="bedrooms">Bedrooms</label>
                    <input class="form-control" type="number" min="0" id="bedrooms" name="bedrooms" value="<?php echo e((string) $formData['bedrooms']); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="bathrooms">Bathrooms</label>
                    <input class="form-control" type="number" min="0" id="bathrooms" name="bathrooms" value="<?php echo e((string) $formData['bathrooms']); ?>">
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="installment_available" name="installment_available" value="1" <?php echo (int) $formData['installment_available'] === 1 ? 'checked' : ''; ?>>
                        <label class="form-check-label fw-bold" for="installment_available">Installment available</label>
                    </div>
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="show_in_portfolio" name="show_in_portfolio" value="1" <?php echo (int) $formData['show_in_portfolio'] === 1 ? 'checked' : ''; ?>>
                        <label class="form-check-label fw-bold" for="show_in_portfolio">Show in Portfolio Investment</label>
                    </div>
                    <small class="text-muted">Only available land or plot records with this enabled appear to Single Buyer portfolio investors.</small>
                </div>
                <div class="col-12">
                    <hr>
                    <h3 class="fs-5 mb-3">Reservation Settings</h3>
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="reservation_enabled" name="reservation_enabled" value="1" <?php echo (int) $formData['reservation_enabled'] === 1 ? 'checked' : ''; ?>>
                        <label class="form-check-label fw-bold" for="reservation_enabled">Enable Reservation Timer</label>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="reservation_duration_value">Reservation Duration</label>
                    <input class="form-control" type="number" min="1" id="reservation_duration_value" name="reservation_duration_value" value="<?php echo e((string) $formData['reservation_duration_value']); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="reservation_duration_unit">Duration Unit</label>
                    <select class="form-select" id="reservation_duration_unit" name="reservation_duration_unit">
                        <option value="hours" <?php echo $formData['reservation_duration_unit'] === 'hours' ? 'selected' : ''; ?>>Hours</option>
                        <option value="days" <?php echo $formData['reservation_duration_unit'] === 'days' ? 'selected' : ''; ?>>Days</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="installment_details">Installment Details</label>
                    <textarea class="form-control" id="installment_details" name="installment_details" rows="3"><?php echo e($formData['installment_details']); ?></textarea>
                </div>
                <div class="col-12">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control" id="description" name="description" rows="5"><?php echo e($formData['description']); ?></textarea>
                </div>

                <?php if ($images !== []): ?>
                    <div class="col-12">
                        <label class="form-label">Featured Image</label>
                        <div class="property-featured-choice-grid">
                            <?php foreach ($images as $image): ?>
                                <label class="property-featured-choice">
                                    <input type="radio" name="featured_existing_image_id" value="<?php echo (int) $image['id']; ?>" <?php echo (int) $image['is_featured'] === 1 ? 'checked' : ''; ?>>
                                    <img class="property-existing-preview-img" src="<?php echo e(app_url($image['image_path'])); ?>" alt="<?php echo e($image['original_name'] ?? $property['title']); ?>">
                                    <span><?php echo (int) $image['is_featured'] === 1 ? 'Current featured' : 'Set featured'; ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="col-md-8">
                    <label class="form-label" for="property_images">Add Images</label>
                    <input class="form-control" type="file" id="property_images" name="property_images[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple data-property-image-input data-preview-target="#propertyImagePreview" data-alert-target="#propertyImageAlert">
                    <small class="text-muted">JPG, PNG, or WebP only. Maximum 5MB per image.</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="featured_image_index">Feature New Image #</label>
                    <input class="form-control" type="number" min="1" id="featured_image_index" name="featured_image_index" value="1">
                </div>
                <div class="col-12">
                    <div class="alert alert-warning d-none mb-3" id="propertyImageAlert" role="alert"></div>
                    <div class="property-upload-preview-grid" id="propertyImagePreview"></div>
                </div>
                <div class="col-12 d-flex justify-content-end gap-2">
                    <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/property_view.php?id=' . $propertyId)); ?>">Cancel</a>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle"></i> Update Property</button>
                </div>
            </form>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
