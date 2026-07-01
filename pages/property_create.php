<?php
$page_title = 'Add Property';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/property_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_property_schema($pdo);
$errors = [];
$formData = [
    'title' => '',
    'property_type' => 'Land',
    'estate_name' => '',
    'location' => '',
    'address' => '',
    'description' => '',
    'price' => '',
    'installment_available' => 0,
    'installment_details' => '',
    'status' => 'Available',
    'show_in_portfolio' => 0,
    'reservation_enabled' => 1,
    'reservation_duration_value' => 48,
    'reservation_duration_unit' => 'hours',
    'size' => '',
    'bedrooms' => '',
    'bathrooms' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$formData, $errors] = validate_property_input($_POST);
    $featuredIndex = max(0, (int) ($_POST['featured_image_index'] ?? 1) - 1);

    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'INSERT INTO properties
                    (property_code, title, property_type, estate_name, location, address, description, price, installment_available, installment_details, status, show_in_portfolio, reservation_enabled, reservation_duration_value, reservation_duration_unit, size, bedrooms, bathrooms, created_by)
                 VALUES
                    (:property_code, :title, :property_type, :estate_name, :location, :address, :description, :price, :installment_available, :installment_details, :status, :show_in_portfolio, :reservation_enabled, :reservation_duration_value, :reservation_duration_unit, :size, :bedrooms, :bathrooms, :created_by)'
            );
            $statement->execute([
                'property_code' => generate_property_code($pdo),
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
                'created_by' => (int) $_SESSION['user_id'],
            ]);

            $propertyId = (int) $pdo->lastInsertId();
            $uploadErrors = upload_property_images($pdo, $propertyId, $_FILES['property_images'] ?? [], (int) $_SESSION['user_id'], $featuredIndex);

            if ($uploadErrors !== []) {
                $errors = array_merge($errors, $uploadErrors);
                $pdo->rollBack();
            } else {
                $pdo->commit();
                header('Location: ' . app_url('pages/property_view.php?id=' . $propertyId));
                exit;
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Property could not be saved. Please try again.';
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
                <h1>Add Property</h1>
                <p>Create a property record with pricing, availability, and gallery images.</p>
            </div>
            <div class="topbar-actions">
                <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/properties.php')); ?>"><i class="bi bi-arrow-left"></i> Properties</a>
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

            <form class="row g-3" method="post" enctype="multipart/form-data" action="<?php echo e(app_url('pages/property_create.php')); ?>">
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
                    <input class="form-control" id="size" name="size" value="<?php echo e($formData['size']); ?>" placeholder="500 sqm, 3 acres, 2,000 sqft">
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
                    <small class="text-muted">Available land or plot records with this enabled appear in the Single Buyer Portfolio Investment page.</small>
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
                <div class="col-md-8">
                    <label class="form-label" for="property_images">Property Images</label>
                    <input class="form-control" type="file" id="property_images" name="property_images[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple data-property-image-input >
                    <small class="text-muted">JPG, PNG, or WebP only. Maximum 5MB per image.</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="featured_image_index">Featured Image Number</label>
                    <input class="form-control" type="number" min="1" id="featured_image_index" name="featured_image_index" value="1">
                </div>
                <div class="col-12">
                    <div class="alert alert-warning d-none mb-3"
                        id="propertyImageAlert">
                    </div>

                    <div
                        id="imagePreviewContainer"
                        style="
                            display:flex;
                            flex-wrap:wrap;
                            gap:15px;
                            margin-top:15px;
                        ">
                    </div>
                </div>
                <div class="col-12 d-flex justify-content-end gap-2">
                    <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/properties.php')); ?>">Cancel</a>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle"></i> Save Property</button>
                </div>
            </form>
        </section>
    </main>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const input = document.getElementById("property_images");
    const preview = document.getElementById("imagePreviewContainer");
    const alertBox = document.getElementById("propertyImageAlert");

    if (!input || !preview) return;

    input.addEventListener("change", function () {
        preview.innerHTML = "";
        alertBox.classList.add("d-none");
        alertBox.innerHTML = "";

        const files = Array.from(this.files);
        const maxSize = 5 * 1024 * 1024;
        const allowed = ["image/jpeg", "image/png", "image/webp"];

        files.forEach(file => {
            if (!allowed.includes(file.type)) {
                alertBox.classList.remove("d-none");
                alertBox.innerHTML += `<div>${file.name} is not a valid image type.</div>`;
                return;
            }

            if (file.size > maxSize) {
                alertBox.classList.remove("d-none");
                alertBox.innerHTML += `<div>${file.name} is larger than 5MB.</div>`;
                return;
            }

            const reader = new FileReader();

reader.onload = function (e) {
    const card = document.createElement("div");

    card.style.width = "180px";
    card.style.maxWidth = "180px";
    card.style.border = "1px solid #e6eaf0";
    card.style.borderRadius = "14px";
    card.style.background = "#ffffff";
    card.style.overflow = "hidden";
    card.style.boxShadow = "0 10px 24px rgba(16,24,40,0.08)";

    const imageBox = document.createElement("div");
    imageBox.style.width = "180px";
    imageBox.style.height = "140px";
    imageBox.style.overflow = "hidden";
    imageBox.style.background = "#f1f5f9";

    const img = document.createElement("img");
    img.src = e.target.result;
    img.alt = "Preview";
    img.style.width = "100%";
    img.style.height = "100%";
    img.style.maxWidth = "100%";
    img.style.objectFit = "cover";
    img.style.display = "block";

    const info = document.createElement("div");
    info.style.padding = "10px";
    info.style.width = "180px";

    info.innerHTML = `
        <strong style="display:block;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
            ${file.name}
        </strong>
        <small style="color:#667085;font-size:12px;">
            ${(file.size / 1024 / 1024).toFixed(2)} MB
        </small>
    `;

    imageBox.appendChild(img);
    card.appendChild(imageBox);
    card.appendChild(info);
    preview.appendChild(card);
};

            reader.readAsDataURL(file);
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
