<?php
$page_title = 'Property Details';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/property_helpers.php';
require_once __DIR__ . '/../includes/group_purchase_helpers.php';
require_once __DIR__ . '/../includes/single_buyer_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);
ensure_single_buyer_schema($pdo);
$propertyId = (int) ($_GET['id'] ?? 0);
if ($propertyId > 0) {
    sync_property_status_from_group_purchase($pdo, $propertyId, (int) $_SESSION['user_id']);
}
$property = $propertyId > 0 ? get_property($pdo, $propertyId) : null;

if (!$property) {
    http_response_code(404);
    exit('Property not found.');
}

$errors = [];
$success = '';

if (isset($_GET['updated']) && $_GET['updated'] === '1') {
    $success = 'Property updated successfully.';
}

if (isset($_GET['reservation_released']) && $_GET['reservation_released'] === '1') {
    $success = 'Reservation released successfully.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'upload_images') {
        $featuredIndex = max(0, (int) ($_POST['featured_image_index'] ?? 1) - 1);
        $errors = upload_property_images($pdo, $propertyId, $_FILES['property_images'] ?? [], (int) $_SESSION['user_id'], $featuredIndex);

        if ($errors === []) {
            header('Location: ' . app_url('pages/property_view.php?id=' . $propertyId));
            exit;
        }
    }

    if ($action === 'delete_property') {
        if (delete_property_with_images($pdo, $propertyId)) {
            header('Location: ' . app_url('pages/properties.php?deleted=1'));
            exit;
        }

        $errors[] = 'Property could not be deleted.';
    }

    if ($action === 'release_reservation') {
        if (single_buyer_release_property_reservation($pdo, $propertyId)) {
            header('Location: ' . app_url('pages/property_view.php?id=' . $propertyId . '&reservation_released=1'));
            exit;
        }

        $errors[] = 'Reservation could not be released.';
    }

    if ($action === 'set_featured') {
        $imageId = (int) ($_POST['image_id'] ?? 0);
        $statement = $pdo->prepare('SELECT image_path FROM property_images WHERE id = :id AND property_id = :property_id LIMIT 1');
        $statement->execute([
            'id' => $imageId,
            'property_id' => $propertyId,
        ]);
        $image = $statement->fetch();

        if ($image) {
            clear_property_featured_images($pdo, $propertyId);
            $featureStatement = $pdo->prepare('UPDATE property_images SET is_featured = 1 WHERE id = :id');
            $featureStatement->execute(['id' => $imageId]);
            update_property_featured_image($pdo, $propertyId, $image['image_path']);
        }

        header('Location: ' . app_url('pages/property_view.php?id=' . $propertyId));
        exit;
    }

    if ($action === 'delete_image') {
        $imageId = (int) ($_POST['image_id'] ?? 0);
        $statement = $pdo->prepare('SELECT image_path, is_featured FROM property_images WHERE id = :id AND property_id = :property_id LIMIT 1');
        $statement->execute([
            'id' => $imageId,
            'property_id' => $propertyId,
        ]);
        $image = $statement->fetch();

        if ($image) {
            $deleteStatement = $pdo->prepare('DELETE FROM property_images WHERE id = :id');
            $deleteStatement->execute(['id' => $imageId]);

            delete_property_image_file($image['image_path']);

            if ((int) $image['is_featured'] === 1) {
                update_property_featured_image($pdo, $propertyId, null);
                ensure_property_has_featured_image($pdo, $propertyId);
            }
        }

        header('Location: ' . app_url('pages/property_view.php?id=' . $propertyId));
        exit;
    }
}

sync_property_status_from_group_purchase($pdo, $propertyId, (int) $_SESSION['user_id']);
$property = get_property($pdo, $propertyId);
$images = get_property_images($pdo, $propertyId);
$activeGroupPurchase = get_active_group_purchase_for_property($pdo, $propertyId);
$reservationSummary = single_buyer_property_reservation_summary($pdo, $propertyId);
single_buyer_mark_portfolio_inquiries_reviewed($pdo, null, $propertyId);
$portfolioInquiries = single_buyer_get_portfolio_inquiries($pdo, null, $propertyId);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Property Profile</span>
                <h1><?php echo e($property['title']); ?></h1>
                <p><?php echo e($property['property_code']); ?> - <?php echo e($property['location']); ?></p>
            </div>
            <div class="topbar-actions d-flex gap-2">
                <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/properties.php')); ?>"><i class="bi bi-arrow-left"></i> Properties</a>
                <a class="btn btn-primary" href="<?php echo e(app_url('pages/property_edit.php?id=' . $propertyId)); ?>"><i class="bi bi-pencil-square"></i> Edit</a>
                <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#deletePropertyModal"><i class="bi bi-trash"></i> Delete</button>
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

        <?php if (($property['status'] ?? '') === 'Reserved' && $activeGroupPurchase !== null): ?>
            <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <strong>Reserved by group purchase:</strong>
                    <?php echo e($activeGroupPurchase['group_name']); ?>
                    <span class="text-muted">(<?php echo e($activeGroupPurchase['group_code']); ?> - <?php echo e($activeGroupPurchase['status']); ?>)</span>
                </div>
                <a class="btn btn-sm btn-outline-primary" href="<?php echo e(app_url('pages/group_purchase_view.php?id=' . (int) $activeGroupPurchase['id'])); ?>">View Group Purchase</a>
            </div>
        <?php endif; ?>

        <section class="property-profile-hero">
            <div class="property-profile-media">
                <?php if (!empty($property['featured_image'])): ?>
                    <img class="property-featured-img" src="<?php echo e(app_url($property['featured_image'])); ?>" alt="<?php echo e($property['title']); ?>">
                <?php else: ?>
                    <span><i class="bi bi-buildings"></i></span>
                <?php endif; ?>
            </div>
            <div class="dashboard-panel module-panel property-profile-summary">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Status</span>
                        <h2><?php echo e($property['property_type']); ?></h2>
                    </div>
                    <span class="badge <?php echo e(property_status_badge_class($property['status'])); ?>"><?php echo e($property['status']); ?></span>
                </div>
                <strong class="property-profile-price"><?php echo e(format_property_money($property['price'])); ?></strong>
                <dl class="detail-list mt-4">
                    <div>
                        <dt>Estate</dt>
                        <dd><?php echo e($property['estate_name'] ?? '-'); ?></dd>
                    </div>
                    <div>
                        <dt>Size</dt>
                        <dd><?php echo e($property['size'] ?? '-'); ?></dd>
                    </div>
                    <div>
                        <dt>Bedrooms</dt>
                        <dd><?php echo $property['bedrooms'] !== null ? (int) $property['bedrooms'] : '-'; ?></dd>
                    </div>
                    <div>
                        <dt>Bathrooms</dt>
                        <dd><?php echo $property['bathrooms'] !== null ? (int) $property['bathrooms'] : '-'; ?></dd>
                    </div>
                    <div>
                        <dt>Created By</dt>
                        <dd><?php echo e($property['created_by_name'] ?? '-'); ?></dd>
                    </div>
                    <div>
                        <dt>Creation Date</dt>
                        <dd><?php echo e(date('M j, Y g:i A', strtotime($property['created_at']))); ?></dd>
                    </div>
                </dl>
            </div>
        </section>

        <section class="lead-detail-grid">
            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Information</span>
                        <h2>Property Information</h2>
                    </div>
                </div>
                <dl class="detail-list">
                    <div>
                        <dt>Property Code</dt>
                        <dd><?php echo e($property['property_code']); ?></dd>
                    </div>
                    <div>
                        <dt>Location</dt>
                        <dd><?php echo e($property['location']); ?></dd>
                    </div>
                    <div>
                        <dt>Address</dt>
                        <dd><?php echo e($property['address'] ?? '-'); ?></dd>
                    </div>
                    <div>
                        <dt>Installments</dt>
                        <dd><?php echo (int) $property['installment_available'] === 1 ? 'Available' : 'Not available'; ?></dd>
                    </div>
                    <div>
                        <dt>Portfolio Visibility</dt>
                        <dd><?php echo (int) ($property['show_in_portfolio'] ?? 0) === 1 ? 'Visible to buyers' : 'Hidden from portfolio'; ?></dd>
                    </div>
                    <div>
                        <dt>Reservation Timer</dt>
                        <dd>
                            <?php echo (int) ($reservationSummary['reservation_enabled'] ?? 1) === 1 ? 'Enabled' : 'Disabled'; ?>
                            <?php if ((int) ($reservationSummary['reservation_enabled'] ?? 1) === 1): ?>
                                (<?php echo (int) ($reservationSummary['reservation_duration_value'] ?? 48); ?> <?php echo e((string) ($reservationSummary['reservation_duration_unit'] ?? 'hours')); ?>)
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div>
                        <dt>Reserved Buyer</dt>
                        <dd><?php echo !empty($reservationSummary['reserved_buyer_name']) ? e((string) $reservationSummary['reserved_buyer_name']) : '-'; ?></dd>
                    </div>
                    <div>
                        <dt>Reservation Expiry</dt>
                        <dd><?php echo !empty($reservationSummary['reservation_expires_at']) ? e(date('M j, Y g:i A', strtotime((string) $reservationSummary['reservation_expires_at']))) : '-'; ?></dd>
                    </div>
                    <div>
                        <dt>Linked Request</dt>
                        <dd>
                            <?php if (!empty($reservationSummary['reserved_request_id'])): ?>
                                <a href="<?php echo e(app_url('pages/single_buyer_request_view.php?id=' . (int) $reservationSummary['reserved_request_id'])); ?>">#<?php echo (int) $reservationSummary['reserved_request_id']; ?></a>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div>
                        <dt>Waitlist Count</dt>
                        <dd><?php echo number_format((int) ($reservationSummary['waitlist_count'] ?? 0)); ?></dd>
                    </div>
                    <div>
                        <dt>Last Updated</dt>
                        <dd><?php echo e(date('M j, Y g:i A', strtotime($property['updated_at']))); ?></dd>
                    </div>
                </dl>
                <?php if (($property['status'] ?? '') === 'Reserved'): ?>
                    <button class="btn btn-outline-warning mt-3" type="button" data-bs-toggle="modal" data-bs-target="#releaseReservationModal">
                        <i class="bi bi-unlock"></i> Release Reservation
                    </button>
                <?php endif; ?>
                <?php if (!empty($property['description'])): ?>
                    <div class="property-copy-block">
                        <h3>Description</h3>
                        <p><?php echo nl2br(e($property['description'])); ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Pricing</span>
                        <h2>Installment Information</h2>
                    </div>
                </div>
                <?php if ((int) $property['installment_available'] === 1 && !empty($property['installment_details'])): ?>
                    <p><?php echo nl2br(e($property['installment_details'])); ?></p>
                <?php else: ?>
                    <p class="text-muted">No installment information recorded.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Land Inquiries</span>
                    <h2>Buyer Land Inquiries</h2>
                </div>
                <span class="status-pill"><?php echo number_format(count($portfolioInquiries)); ?> messages</span>
            </div>

            <?php if ($portfolioInquiries === []): ?>
                <p class="text-muted mb-0">No inquiry has been sent for this land yet.</p>
            <?php else: ?>
                <div class="single-admin-inquiry-list">
                    <?php foreach ($portfolioInquiries as $inquiry): ?>
                        <article class="border rounded-3 p-3 mb-2">
                            <div class="d-flex justify-content-between gap-3 flex-wrap">
                                <div>
                                    <strong><?php echo e((string) ($inquiry['buyer_name'] ?: 'Buyer')); ?></strong>
                                    <small class="d-block text-muted">
                                        <?php echo e((string) ($inquiry['buyer_email'] ?: 'Email not available')); ?>
                                        <?php echo !empty($inquiry['buyer_phone']) ? ' - ' . e((string) $inquiry['buyer_phone']) : ''; ?>
                                    </small>
                                </div>
                                <div class="text-end">
                                    <span class="badge <?php echo e(single_buyer_inquiry_status_badge_class((string) $inquiry['status'])); ?>"><?php echo e(ucwords(str_replace('_', ' ', (string) $inquiry['status']))); ?></span>
                                    <small class="d-block text-muted"><?php echo e(date('M j, Y g:ia', strtotime((string) $inquiry['created_at']))); ?></small>
                                </div>
                            </div>
                            <h3 class="fs-6 mt-3 mb-2"><?php echo e((string) $inquiry['subject']); ?></h3>
                            <p class="mb-0"><?php echo nl2br(e((string) $inquiry['message'])); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Gallery</span>
                    <h2>Property Images</h2>
                </div>
                <span class="status-pill"><?php echo number_format(count($images)); ?> images</span>
            </div>

            <form class="row g-3 align-items-end mb-4" method="post" enctype="multipart/form-data" action="<?php echo e(app_url('pages/property_view.php?id=' . $propertyId)); ?>">
                <input type="hidden" name="action" value="upload_images">
                <div class="col-md-8">
                    <label class="form-label" for="property_images">Upload Images</label>
                    <input class="form-control" type="file" id="property_images" name="property_images[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple data-property-image-input data-preview-target="#propertyImagePreview" data-alert-target="#propertyImageAlert">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="featured_image_index">Feature #</label>
                    <input class="form-control" type="number" min="1" id="featured_image_index" name="featured_image_index" value="1">
                </div>
                <div class="col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-cloud-arrow-up"></i> Upload</button>
                </div>
                <div class="col-12">
                <div class="alert alert-warning d-none mb-3" id="propertyImageAlert" role="alert"></div>

                    <div 
                        id="propertyImagePreview" 
                        style="display:flex;flex-wrap:wrap;gap:16px;margin-top:16px;">
                    </div>
                </div>
            </form>

            <div class="property-gallery-grid">
                <?php if ($images === []): ?>
                    <p class="text-muted mb-0">No images uploaded yet.</p>
                <?php endif; ?>

                <?php foreach ($images as $image): ?>
                    <article class="property-gallery-item">
                        <div class="property-gallery-preview">
                            <img class="property-gallery-img" src="<?php echo e(app_url($image['image_path'])); ?>" alt="<?php echo e($image['original_name'] ?? $property['title']); ?>">
                        </div>
                        <div class="property-gallery-actions">
                            <?php if ((int) $image['is_featured'] === 1): ?>
                                <span class="badge text-bg-primary">Featured</span>
                            <?php else: ?>
                                <form method="post" action="<?php echo e(app_url('pages/property_view.php?id=' . $propertyId)); ?>">
                                    <input type="hidden" name="action" value="set_featured">
                                    <input type="hidden" name="image_id" value="<?php echo (int) $image['id']; ?>">
                                    <button class="btn btn-sm btn-outline-primary" type="submit">Set Featured</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?php echo e(app_url('pages/property_view.php?id=' . $propertyId)); ?>">
                                <input type="hidden" name="action" value="delete_image">
                                <input type="hidden" name="image_id" value="<?php echo (int) $image['id']; ?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="modal fade" id="deletePropertyModal" tabindex="-1" aria-labelledby="deletePropertyModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="deletePropertyModalLabel">Delete property?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        This will permanently delete <?php echo e($property['title']); ?> and all uploaded images for this property.
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <form method="post" action="<?php echo e(app_url('pages/property_view.php?id=' . $propertyId)); ?>">
                            <input type="hidden" name="action" value="delete_property">
                            <button type="submit" class="btn btn-danger">Delete Property</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="releaseReservationModal" tabindex="-1" aria-labelledby="releaseReservationModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="releaseReservationModalLabel">Release reservation?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        Are you sure you want to release this reservation?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <form method="post" action="<?php echo e(app_url('pages/property_view.php?id=' . $propertyId)); ?>">
                            <input type="hidden" name="action" value="release_reservation">
                            <button type="submit" class="btn btn-warning">Release Reservation</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const input = document.getElementById("property_images");
    const preview = document.getElementById("propertyImagePreview");
    const alertBox = document.getElementById("propertyImageAlert");

    if (!input || !preview) return;

    input.addEventListener("change", function () {
        preview.innerHTML = "";

        if (alertBox) {
            alertBox.classList.add("d-none");
            alertBox.innerHTML = "";
        }

        const files = Array.from(this.files);
        const maxSize = 5 * 1024 * 1024;
        const allowedTypes = ["image/jpeg", "image/png", "image/webp"];

        files.forEach(function (file) {
            if (!allowedTypes.includes(file.type)) {
                if (alertBox) {
                    alertBox.classList.remove("d-none");
                    alertBox.innerHTML += `<div>${file.name} is not a valid image type.</div>`;
                }
                return;
            }

            if (file.size > maxSize) {
                if (alertBox) {
                    alertBox.classList.remove("d-none");
                    alertBox.innerHTML += `<div>${file.name} is larger than 5MB.</div>`;
                }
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
