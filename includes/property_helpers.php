<?php

const PROPERTY_TYPES = [
    'Land',
    'Plot',
    'Apartment',
    'Duplex',
    'Detached House',
    'Commercial Property',
    'Office Space',
];

const PROPERTY_STATUSES = [
    'Available',
    'Reserved',
    'Sold',
    'Under Construction',
];

const PROPERTY_UPLOAD_DIR = APP_ROOT . '/uploads/properties';
const PROPERTY_UPLOAD_PATH = 'uploads/properties';
const PROPERTY_MAX_UPLOAD_BYTES = 5242880;
const PROPERTY_ALLOWED_MIME_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];
const PROPERTY_ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

function ensure_property_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS properties (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            property_code VARCHAR(40) NOT NULL,
            title VARCHAR(190) NOT NULL,
            property_type ENUM('Land', 'Plot', 'Apartment', 'Duplex', 'Detached House', 'Commercial Property', 'Office Space') NOT NULL,
            estate_name VARCHAR(190) NULL,
            location VARCHAR(190) NOT NULL,
            address VARCHAR(255) NULL,
            description TEXT NULL,
            price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            installment_available TINYINT(1) NOT NULL DEFAULT 0,
            installment_details TEXT NULL,
            status ENUM('Available', 'Reserved', 'Sold', 'Under Construction') NOT NULL DEFAULT 'Available',
            size VARCHAR(120) NULL,
            bedrooms TINYINT UNSIGNED NULL,
            bathrooms TINYINT UNSIGNED NULL,
            featured_image VARCHAR(255) NULL,
            reservation_enabled TINYINT(1) NOT NULL DEFAULT 1,
            reservation_duration_value INT NOT NULL DEFAULT 48,
            reservation_duration_unit VARCHAR(20) NOT NULL DEFAULT 'hours',
            reservation_expires_at DATETIME NULL,
            reserved_by_buyer_id INT UNSIGNED NULL,
            reserved_request_id INT UNSIGNED NULL,
            created_by INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY properties_property_code_unique (property_code),
            KEY properties_type_index (property_type),
            KEY properties_status_index (status),
            KEY properties_location_index (location),
            KEY properties_created_by_index (created_by),
            CONSTRAINT properties_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS property_images (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            property_id INT UNSIGNED NOT NULL,
            image_path VARCHAR(255) NOT NULL,
            original_name VARCHAR(190) NULL,
            is_featured TINYINT(1) NOT NULL DEFAULT 0,
            uploaded_by INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY property_images_property_id_index (property_id),
            KEY property_images_uploaded_by_index (uploaded_by),
            CONSTRAINT property_images_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
            CONSTRAINT property_images_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS property_leads (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            property_id INT UNSIGNED NOT NULL,
            lead_id INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY property_leads_unique (property_id, lead_id),
            KEY property_leads_property_id_index (property_id),
            KEY property_leads_lead_id_index (lead_id),
            CONSTRAINT property_leads_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
            CONSTRAINT property_leads_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    ensure_property_column($pdo, 'properties', 'show_in_portfolio', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER featured_image');
    ensure_property_column($pdo, 'properties', 'reservation_enabled', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER show_in_portfolio');
    ensure_property_column($pdo, 'properties', 'reservation_duration_value', 'INT NOT NULL DEFAULT 48 AFTER reservation_enabled');
    ensure_property_column($pdo, 'properties', 'reservation_duration_unit', "VARCHAR(20) NOT NULL DEFAULT 'hours' AFTER reservation_duration_value");
    ensure_property_column($pdo, 'properties', 'reservation_expires_at', 'DATETIME NULL AFTER reservation_duration_unit');
    ensure_property_column($pdo, 'properties', 'reserved_by_buyer_id', 'INT UNSIGNED NULL AFTER reservation_expires_at');
    ensure_property_column($pdo, 'properties', 'reserved_request_id', 'INT UNSIGNED NULL AFTER reserved_by_buyer_id');
    ensure_property_index($pdo, 'properties', 'properties_show_in_portfolio_index', 'show_in_portfolio');
    ensure_property_index($pdo, 'properties', 'properties_reserved_by_buyer_id_index', 'reserved_by_buyer_id');
    ensure_property_index($pdo, 'properties', 'properties_reserved_request_id_index', 'reserved_request_id');
    ensure_property_index($pdo, 'properties', 'properties_reservation_expires_at_index', 'reservation_expires_at');
}

function ensure_property_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $tableName = property_table_identifier($table);
    $columnName = property_identifier($column);
    $definition = property_quote_definition_identifiers($definition);

    $statement = $pdo->prepare(
        'SELECT COLUMN_NAME
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
           AND COLUMN_NAME = :column_name
         LIMIT 1'
    );
    $statement->execute([
        'table_name' => $table,
        'column_name' => $column,
    ]);

    if ($statement->fetch()) {
        return;
    }

    $pdo->exec("ALTER TABLE {$tableName} ADD COLUMN {$columnName} {$definition}");
}

function ensure_property_index(PDO $pdo, string $table, string $indexName, string $columns): void
{
    $tableName = property_table_identifier($table);
    $indexIdentifier = property_identifier($indexName);
    $columnList = property_identifier_list($columns);

    $statement = $pdo->prepare(
        'SELECT INDEX_NAME
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
           AND INDEX_NAME = :index_name
         LIMIT 1'
    );
    $statement->execute([
        'table_name' => $table,
        'index_name' => $indexName,
    ]);

    if ($statement->fetch()) {
        return;
    }

    $pdo->exec("ALTER TABLE {$tableName} ADD INDEX {$indexIdentifier} ({$columnList})");
}

function property_table_identifier(string $table): string
{
    $allowedTables = ['properties', 'property_images', 'property_leads'];

    if (!in_array($table, $allowedTables, true)) {
        throw new InvalidArgumentException('Invalid table name');
    }

    return property_identifier($table);
}

function property_identifier(string $identifier): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
        throw new InvalidArgumentException('Invalid SQL identifier');
    }

    return "`{$identifier}`";
}

function property_identifier_list(string $columns): string
{
    $quotedColumns = [];

    foreach (explode(',', $columns) as $column) {
        $quotedColumns[] = property_identifier(trim($column));
    }

    return implode(', ', $quotedColumns);
}

function property_quote_definition_identifiers(string $definition): string
{
    return preg_replace_callback('/\bAFTER\s+([A-Za-z0-9_]+)/i', function (array $matches): string {
        return 'AFTER ' . property_identifier($matches[1]);
    }, $definition) ?? $definition;
}

function generate_property_code(PDO $pdo): string
{
    do {
        $code = 'HIG-PROP-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $statement = $pdo->prepare('SELECT id FROM properties WHERE property_code = :property_code LIMIT 1');
        $statement->execute(['property_code' => $code]);
    } while ($statement->fetch());

    return $code;
}

function validate_property_input(array $input): array
{
    $data = [
        'title' => trim((string) ($input['title'] ?? '')),
        'property_type' => trim((string) ($input['property_type'] ?? '')),
        'estate_name' => trim((string) ($input['estate_name'] ?? '')),
        'location' => trim((string) ($input['location'] ?? '')),
        'address' => trim((string) ($input['address'] ?? '')),
        'description' => trim((string) ($input['description'] ?? '')),
        'price' => normalize_property_money($input['price'] ?? null) ?? '0.00',
        'installment_available' => !empty($input['installment_available']) ? 1 : 0,
        'installment_details' => trim((string) ($input['installment_details'] ?? '')),
        'status' => trim((string) ($input['status'] ?? 'Available')),
        'size' => trim((string) ($input['size'] ?? '')),
        'bedrooms' => (int) ($input['bedrooms'] ?? 0),
        'bathrooms' => (int) ($input['bathrooms'] ?? 0),
        'show_in_portfolio' => !empty($input['show_in_portfolio']) ? 1 : 0,
        'reservation_enabled' => !empty($input['reservation_enabled']) ? 1 : 0,
        'reservation_duration_value' => (int) ($input['reservation_duration_value'] ?? 48),
        'reservation_duration_unit' => strtolower(trim((string) ($input['reservation_duration_unit'] ?? 'hours'))),
    ];

    $errors = [];

    if ($data['title'] === '') {
        $errors[] = 'Property title is required.';
    }

    if (!in_array($data['property_type'], PROPERTY_TYPES, true)) {
        $errors[] = 'Select a valid property type.';
    }

    if ($data['location'] === '') {
        $errors[] = 'Location is required.';
    }

    if (!in_array($data['status'], PROPERTY_STATUSES, true)) {
        $errors[] = 'Select a valid property status.';
    }

    if ((float) $data['price'] < 0) {
        $errors[] = 'Price cannot be negative.';
    }

    if ($data['reservation_duration_value'] <= 0) {
        $errors[] = 'Reservation duration must be at least 1.';
    }

    if (!in_array($data['reservation_duration_unit'], ['hours', 'days'], true)) {
        $errors[] = 'Select a valid reservation duration unit.';
    }

    $data['bedrooms'] = $data['bedrooms'] > 0 ? $data['bedrooms'] : null;
    $data['bathrooms'] = $data['bathrooms'] > 0 ? $data['bathrooms'] : null;
    $data['reservation_duration_value'] = max(1, $data['reservation_duration_value']);

    return [$data, $errors];
}

function normalize_property_money(?string $value): ?string
{
    $cleanValue = preg_replace('/[^\d.]/', '', (string) $value);

    if ($cleanValue === '') {
        return null;
    }

    return number_format((float) $cleanValue, 2, '.', '');
}

function upload_property_images(PDO $pdo, int $propertyId, array $files, int $userId, int $featuredIndex = 0): array
{
    if (!is_dir(PROPERTY_UPLOAD_DIR)) {
        mkdir(PROPERTY_UPLOAD_DIR, 0755, true);
    }

    $uploads = normalize_property_uploads($files);
    $errors = validate_property_uploads($uploads);

    if ($errors !== []) {
        return $errors;
    }

    $savedImagePaths = [];
    $savedImageIds = [];

    foreach ($uploads as $index => $upload) {
        $extension = PROPERTY_ALLOWED_MIME_TYPES[$upload['mime_type']];
        $fileName = 'property-' . $propertyId . '-' . bin2hex(random_bytes(8)) . '.' . $extension;
        $destination = PROPERTY_UPLOAD_DIR . '/' . $fileName;

        if (!save_property_upload($upload['tmp_name'], $destination, $upload['mime_type'])) {
            $errors[] = $upload['name'] . ' could not be saved.';
            continue;
        }

        $imagePath = PROPERTY_UPLOAD_PATH . '/' . $fileName;
        $savedImagePaths[] = $imagePath;
        $isFeatured = $index === $featuredIndex ? 1 : 0;

        if ($isFeatured === 1) {
            clear_property_featured_images($pdo, $propertyId);
        }

        $statement = $pdo->prepare(
            'INSERT INTO property_images (property_id, image_path, original_name, is_featured, uploaded_by)
             VALUES (:property_id, :image_path, :original_name, :is_featured, :uploaded_by)'
        );
        $statement->execute([
            'property_id' => $propertyId,
            'image_path' => $imagePath,
            'original_name' => $upload['name'],
            'is_featured' => $isFeatured,
            'uploaded_by' => $userId,
        ]);
        $savedImageIds[] = (int) $pdo->lastInsertId();

        if ($isFeatured === 1) {
            update_property_featured_image($pdo, $propertyId, $imagePath);
        }
    }

    if ($errors !== []) {
        if ($savedImageIds !== []) {
            $placeholders = implode(',', array_fill(0, count($savedImageIds), '?'));
            $deleteStatement = $pdo->prepare("DELETE FROM property_images WHERE id IN ({$placeholders})");
            $deleteStatement->execute($savedImageIds);
        }

        foreach ($savedImagePaths as $savedImagePath) {
            delete_property_image_file($savedImagePath);
        }

        return $errors;
    }

    ensure_property_has_featured_image($pdo, $propertyId);

    return $errors;
}

function normalize_property_uploads(array $files): array
{
    $uploads = [];
    $names = $files['name'] ?? [];
    $temporaryNames = $files['tmp_name'] ?? [];
    $errors = $files['error'] ?? [];
    $sizes = $files['size'] ?? [];

    foreach ($names as $index => $name) {
        if (($errors[$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $uploads[] = [
            'name' => basename((string) $name),
            'tmp_name' => (string) ($temporaryNames[$index] ?? ''),
            'error' => (int) ($errors[$index] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int) ($sizes[$index] ?? 0),
            'extension' => strtolower(pathinfo((string) $name, PATHINFO_EXTENSION)),
        ];
    }

    return $uploads;
}

function validate_property_uploads(array &$uploads): array
{
    $errors = [];

    foreach ($uploads as $index => $upload) {
        if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $errors[] = $upload['name'] . ' exceeds the 5MB image limit.';
            continue;
        }

        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $errors[] = $upload['name'] . ' could not be uploaded. Please choose the image again.';
            continue;
        }

        if ($upload['size'] > PROPERTY_MAX_UPLOAD_BYTES) {
            $errors[] = $upload['name'] . ' exceeds the 5MB image limit.';
            continue;
        }

        if (!in_array($upload['extension'], PROPERTY_ALLOWED_EXTENSIONS, true)) {
            $errors[] = $upload['name'] . ' must be a JPG, PNG, or WebP image.';
            continue;
        }

        $mimeType = is_file($upload['tmp_name']) ? @mime_content_type($upload['tmp_name']) : false;

        if (!is_string($mimeType) || !isset(PROPERTY_ALLOWED_MIME_TYPES[$mimeType])) {
            $errors[] = $upload['name'] . ' must be a JPG, PNG, or WebP image.';
            continue;
        }

        $uploads[$index]['mime_type'] = $mimeType;
    }

    return $errors;
}

function save_property_upload(string $tmpName, string $destination, string $mimeType): bool
{
    if (!extension_loaded('gd')) {
        return move_uploaded_file($tmpName, $destination);
    }

    $sourceImage = match ($mimeType) {
        'image/jpeg' => @imagecreatefromjpeg($tmpName),
        'image/png' => @imagecreatefrompng($tmpName),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpName) : false,
        default => false,
    };

    if (!$sourceImage) {
        return move_uploaded_file($tmpName, $destination);
    }

    $sourceWidth = imagesx($sourceImage);
    $sourceHeight = imagesy($sourceImage);
    $maxWidth = 1200;
    $maxHeight = 900;
    $scale = min(1, $maxWidth / $sourceWidth, $maxHeight / $sourceHeight);
    $targetWidth = max(1, (int) round($sourceWidth * $scale));
    $targetHeight = max(1, (int) round($sourceHeight * $scale));
    $targetImage = imagecreatetruecolor($targetWidth, $targetHeight);

    if (in_array($mimeType, ['image/png', 'image/webp'], true)) {
        imagealphablending($targetImage, false);
        imagesavealpha($targetImage, true);
    }

    imagecopyresampled($targetImage, $sourceImage, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);

    $saved = match ($mimeType) {
        'image/jpeg' => imagejpeg($targetImage, $destination, 82),
        'image/png' => imagepng($targetImage, $destination, 7),
        'image/webp' => function_exists('imagewebp') ? imagewebp($targetImage, $destination, 82) : false,
        default => false,
    };

    imagedestroy($sourceImage);
    imagedestroy($targetImage);

    if (!$saved) {
        return move_uploaded_file($tmpName, $destination);
    }

    return true;
}

function clear_property_featured_images(PDO $pdo, int $propertyId): void
{
    $statement = $pdo->prepare('UPDATE property_images SET is_featured = 0 WHERE property_id = :property_id');
    $statement->execute(['property_id' => $propertyId]);
}

function update_property_featured_image(PDO $pdo, int $propertyId, ?string $imagePath): void
{
    $statement = $pdo->prepare('UPDATE properties SET featured_image = :featured_image WHERE id = :id');
    $statement->execute([
        'featured_image' => $imagePath,
        'id' => $propertyId,
    ]);
}

function ensure_property_has_featured_image(PDO $pdo, int $propertyId): void
{
    $property = get_property($pdo, $propertyId);

    if (!$property || !empty($property['featured_image'])) {
        return;
    }

    $statement = $pdo->prepare('SELECT id, image_path FROM property_images WHERE property_id = :property_id ORDER BY id ASC LIMIT 1');
    $statement->execute(['property_id' => $propertyId]);
    $image = $statement->fetch();

    if (!$image) {
        return;
    }

    clear_property_featured_images($pdo, $propertyId);
    $featureStatement = $pdo->prepare('UPDATE property_images SET is_featured = 1 WHERE id = :id');
    $featureStatement->execute(['id' => (int) $image['id']]);
    update_property_featured_image($pdo, $propertyId, $image['image_path']);
}

function get_property(PDO $pdo, int $propertyId): ?array
{
    $statement = $pdo->prepare(
        'SELECT properties.*, users.name AS created_by_name
         FROM properties
         LEFT JOIN users ON users.id = properties.created_by
         WHERE properties.id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => $propertyId]);
    $property = $statement->fetch();

    return $property ?: null;
}

function get_property_images(PDO $pdo, int $propertyId): array
{
    $statement = $pdo->prepare('SELECT * FROM property_images WHERE property_id = :property_id ORDER BY is_featured DESC, id ASC');
    $statement->execute(['property_id' => $propertyId]);

    return $statement->fetchAll();
}

function delete_property_image_file(string $imagePath): void
{
    $uploadRoot = realpath(PROPERTY_UPLOAD_DIR);
    $filePath = realpath(APP_ROOT . '/' . ltrim($imagePath, '/\\'));

    if (!$uploadRoot || !$filePath) {
        return;
    }

    if (str_starts_with($filePath, $uploadRoot . DIRECTORY_SEPARATOR) && is_file($filePath)) {
        @unlink($filePath);
    }
}

function delete_property_with_images(PDO $pdo, int $propertyId): bool
{
    $property = get_property($pdo, $propertyId);

    if (!$property) {
        return false;
    }

    $check = $pdo->prepare("
    SELECT COUNT(*) 
    FROM group_purchases 
    WHERE property_id = ?
");
$check->execute([$propertyId]);

if ($check->fetchColumn() > 0) {
    return false;
    $errors[] = 'This property cannot be deleted because it is linked to a group purchase record.';
}

    $images = get_property_images($pdo, $propertyId);

    foreach ($images as $image) {
        delete_property_image_file($image['image_path']);
    }

    $statement = $pdo->prepare('DELETE FROM properties WHERE id = :id');
    $statement->execute(['id' => $propertyId]);

    return $statement->rowCount() > 0;
}

function property_status_badge_class(string $status): string
{
    return match ($status) {
        'Available' => 'text-bg-success',
        'Reserved' => 'text-bg-warning',
        'Sold' => 'text-bg-danger',
        'Under Construction' => 'text-bg-secondary',
        default => 'text-bg-light',
    };
}

function format_property_money(?string $amount): string
{
    if ($amount === null || $amount === '') {
        return '-';
    }

    return 'NGN ' . number_format((float) $amount, 2);
}
