<?php

require_once __DIR__ . '/property_helpers.php';
require_once __DIR__ . '/group_purchase_helpers.php';

const SINGLE_BUYER_REQUEST_TYPES = [
    'portfolio_investment',
    'turnkey_custom_location',
    'turnkey_own_land',
    'turnkey_existing_land',
    'interior_finishing',
];

const SINGLE_BUYER_PROPERTY_TYPES = [
    'Duplex',
    'Bungalow',
    'Terrace Duplex',
    'Block of Flats',
    'Apartment Building',
    'Commercial Building',
    'Hotel / Shortlet',
    'Warehouse',
    'Other',
];

function ensure_single_buyer_schema(PDO $pdo): void
{
    ensure_property_schema($pdo);
    ensure_group_purchase_schema($pdo);
    ensure_group_purchase_column($pdo, 'group_users', 'single_buyer_enabled', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER onboarding_completed');
    ensure_group_purchase_index($pdo, 'group_users', 'group_users_single_buyer_enabled_index', 'single_buyer_enabled');

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS single_buyer_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            buyer_id INT UNSIGNED NOT NULL,
            request_type VARCHAR(80) NOT NULL,
            title VARCHAR(190) NOT NULL,
            preferred_location VARCHAR(190) NULL,
            budget DECIMAL(15,2) NULL,
            land_size VARCHAR(120) NULL,
            property_type VARCHAR(80) NULL,
            selected_property_id INT UNSIGNED NULL,
            selected_design_id INT UNSIGNED NULL,
            description TEXT NULL,
            consultation_fee_amount DECIMAL(15,2) NULL,
            consultation_fee_status VARCHAR(40) NOT NULL DEFAULT 'pending',
            status VARCHAR(60) NOT NULL DEFAULT 'submitted',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY single_buyer_requests_buyer_id_index (buyer_id),
            KEY single_buyer_requests_request_type_index (request_type),
            KEY single_buyer_requests_status_index (status),
            KEY single_buyer_requests_selected_property_id_index (selected_property_id),
            KEY single_buyer_requests_selected_design_id_index (selected_design_id),
            CONSTRAINT single_buyer_requests_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS turnkey_project_stages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id INT UNSIGNED NOT NULL,
            stage_name VARCHAR(160) NOT NULL,
            stage_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(40) NOT NULL DEFAULT 'pending',
            progress_percentage TINYINT UNSIGNED NOT NULL DEFAULT 0,
            admin_note TEXT NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY turnkey_project_stages_request_id_index (request_id),
            KEY turnkey_project_stages_status_index (status),
            CONSTRAINT turnkey_project_stages_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS buyer_project_documents (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id INT UNSIGNED NOT NULL,
            buyer_id INT UNSIGNED NOT NULL,
            document_type VARCHAR(120) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            uploaded_by VARCHAR(40) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY buyer_project_documents_request_id_index (request_id),
            KEY buyer_project_documents_buyer_id_index (buyer_id),
            CONSTRAINT buyer_project_documents_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
            CONSTRAINT buyer_project_documents_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS turnkey_designs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(190) NOT NULL,
            property_type VARCHAR(80) NOT NULL,
            bedrooms TINYINT UNSIGNED NULL,
            description TEXT NULL,
            estimated_build_cost DECIMAL(15,2) NULL,
            image_path VARCHAR(255) NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY turnkey_designs_property_type_index (property_type),
            KEY turnkey_designs_status_index (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function single_buyer_money(?string $value): ?string
{
    $cleanValue = preg_replace('/[^\d.]/', '', (string) $value);

    if ($cleanValue === '') {
        return null;
    }

    return number_format((float) $cleanValue, 2, '.', '');
}

function single_buyer_format_money($value): string
{
    if ($value === null || $value === '') {
        return 'Not set';
    }

    return '₦' . number_format((float) $value, 2);
}

function single_buyer_request_type_label(string $type): string
{
    return match ($type) {
        'portfolio_investment' => 'Portfolio Investment',
        'turnkey_custom_location' => 'Find Land and Build',
        'turnkey_own_land' => 'Build on My Land',
        'turnkey_existing_land' => 'Use HIG Available Land',
        'interior_finishing' => 'Interior Finishing',
        default => ucwords(str_replace('_', ' ', $type)),
    };
}

function single_buyer_status_label(string $status): string
{
    return match ($status) {
        'submitted' => 'Submitted',
        'pending' => 'Pending',
        'active', 'in_progress' => 'In Progress',
        'completed' => 'Completed',
        'consultation_pending' => 'Consultation Pending',
        'consultation_paid' => 'Consultation Paid',
        'approved' => 'Approved',
        'cancelled' => 'Cancelled',
        'rejected' => 'Rejected',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function single_buyer_request_icon(string $type): string
{
    return match ($type) {
        'portfolio_investment' => 'bi-graph-up-arrow',
        'turnkey_custom_location' => 'bi-geo-alt',
        'turnkey_own_land' => 'bi-map',
        'turnkey_existing_land' => 'bi-buildings',
        'interior_finishing' => 'bi-brush',
        default => 'bi-house-heart',
    };
}

function single_buyer_request_location(array $request): string
{
    $location = trim((string) ($request['preferred_location'] ?? ''));

    if ($location !== '') {
        return $location;
    }

    $selectedProperty = trim((string) ($request['selected_property_title'] ?? ''));

    return $selectedProperty !== '' ? $selectedProperty : 'Location to be confirmed';
}

function single_buyer_request_next_step(array $stages): string
{
    foreach ($stages as $stage) {
        if (($stage['status'] ?? '') === 'active' && !empty($stage['admin_note'])) {
            return (string) $stage['admin_note'];
        }
    }

    foreach ($stages as $stage) {
        if (($stage['status'] ?? '') === 'pending') {
            return (string) $stage['stage_name'];
        }
    }

    return 'HIG will review your request and contact you.';
}

function single_buyer_default_title(string $type): string
{
    return match ($type) {
        'portfolio_investment' => 'Portfolio Investment',
        'turnkey_custom_location' => 'Find Land and Build',
        'turnkey_own_land' => 'Build on My Land',
        'turnkey_existing_land' => 'Use HIG Available Land',
        'interior_finishing' => 'Interior Finishing',
        default => 'Single Buyer Request',
    };
}

function single_buyer_default_stages(string $type): array
{
    return match ($type) {
        'turnkey_custom_location' => ['Submitted', 'Consultation Fee', 'Location Search', 'Land Acquisition', 'Design Stage', 'Approval Stage', 'Construction', 'Interior Setup', 'Handover'],
        'turnkey_own_land' => ['Submitted', 'Site Inspection', 'Design Stage', 'Approval Stage', 'Construction', 'Interior Setup', 'Handover'],
        'turnkey_existing_land' => ['Submitted', 'Land Selected', 'Design Selected', 'Quotation Issued', 'Payment Started', 'Construction', 'Interior Setup', 'Handover'],
        'interior_finishing' => ['Submitted', 'Inspection Scheduled', 'Quotation Issued', 'Project Approved', 'Execution', 'Completed'],
        default => ['Submitted', 'Consultation Fee', 'Portfolio Review', 'Recommendation', 'Allocation', 'Completed'],
    };
}

function single_buyer_validate_request(array $input, string $requestType): array
{
    $data = [
        'request_type' => $requestType,
        'title' => trim((string) ($input['title'] ?? single_buyer_default_title($requestType))),
        'preferred_location' => trim((string) ($input['preferred_location'] ?? '')),
        'budget' => single_buyer_money($input['budget'] ?? null),
        'land_size' => trim((string) ($input['land_size'] ?? '')),
        'property_type' => trim((string) ($input['property_type'] ?? '')),
        'selected_property_id' => (int) ($input['selected_property_id'] ?? 0),
        'selected_design_id' => (int) ($input['selected_design_id'] ?? 0),
        'description' => trim((string) ($input['description'] ?? '')),
    ];
    $errors = [];

    if (!in_array($requestType, SINGLE_BUYER_REQUEST_TYPES, true)) {
        $errors[] = 'Select a valid service request type.';
    }

    if ($data['title'] === '') {
        $data['title'] = single_buyer_default_title($requestType);
    }

    if ($data['property_type'] !== '' && !in_array($data['property_type'], SINGLE_BUYER_PROPERTY_TYPES, true)) {
        $errors[] = 'Select a valid property type.';
    }

    if ((float) ($data['budget'] ?? 0) < 0) {
        $errors[] = 'Budget cannot be negative.';
    }

    if ($requestType === 'turnkey_custom_location' && $data['preferred_location'] === '') {
        $errors[] = 'Tell us where you want this project.';
    }

    if ($requestType === 'turnkey_existing_land' && $data['selected_property_id'] <= 0) {
        $errors[] = 'Select one of HIG\'s available lands.';
    }

    if ($requestType === 'interior_finishing' && $data['preferred_location'] === '') {
        $errors[] = 'Enter the property address.';
    }

    $data['selected_property_id'] = $data['selected_property_id'] > 0 ? $data['selected_property_id'] : null;
    $data['selected_design_id'] = $data['selected_design_id'] > 0 ? $data['selected_design_id'] : null;
    $data['preferred_location'] = $data['preferred_location'] !== '' ? $data['preferred_location'] : null;
    $data['land_size'] = $data['land_size'] !== '' ? $data['land_size'] : null;
    $data['property_type'] = $data['property_type'] !== '' ? $data['property_type'] : null;
    $data['description'] = $data['description'] !== '' ? $data['description'] : null;

    return [$data, $errors];
}

function single_buyer_create_request(PDO $pdo, int $buyerId, array $data): int
{
    $statement = $pdo->prepare(
        'INSERT INTO single_buyer_requests (
            buyer_id, request_type, title, preferred_location, budget, land_size, property_type,
            selected_property_id, selected_design_id, description
        ) VALUES (
            :buyer_id, :request_type, :title, :preferred_location, :budget, :land_size, :property_type,
            :selected_property_id, :selected_design_id, :description
        )'
    );
    $statement->execute([
        'buyer_id' => $buyerId,
        'request_type' => $data['request_type'],
        'title' => $data['title'],
        'preferred_location' => $data['preferred_location'],
        'budget' => $data['budget'],
        'land_size' => $data['land_size'],
        'property_type' => $data['property_type'],
        'selected_property_id' => $data['selected_property_id'],
        'selected_design_id' => $data['selected_design_id'],
        'description' => $data['description'],
    ]);

    $requestId = (int) $pdo->lastInsertId();
    single_buyer_seed_request_stages($pdo, $requestId, (string) $data['request_type']);

    return $requestId;
}

function single_buyer_get_requests(PDO $pdo, int $buyerId): array
{
    $statement = $pdo->prepare(
        'SELECT single_buyer_requests.*, properties.title AS selected_property_title, turnkey_designs.title AS selected_design_title
         FROM single_buyer_requests
         LEFT JOIN properties ON properties.id = single_buyer_requests.selected_property_id
         LEFT JOIN turnkey_designs ON turnkey_designs.id = single_buyer_requests.selected_design_id
         WHERE single_buyer_requests.buyer_id = :buyer_id
         ORDER BY single_buyer_requests.created_at DESC'
    );
    $statement->execute(['buyer_id' => $buyerId]);

    return $statement->fetchAll();
}

function single_buyer_get_request_stages(PDO $pdo, int $requestId): array
{
    $statement = $pdo->prepare(
        'SELECT * FROM turnkey_project_stages WHERE request_id = :request_id ORDER BY stage_order ASC, id ASC'
    );
    $statement->execute(['request_id' => $requestId]);

    return $statement->fetchAll();
}

function single_buyer_seed_request_stages(PDO $pdo, int $requestId, string $requestType): void
{
    $existing = $pdo->prepare('SELECT COUNT(*) FROM turnkey_project_stages WHERE request_id = :request_id');
    $existing->execute(['request_id' => $requestId]);

    if ((int) $existing->fetchColumn() > 0) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO turnkey_project_stages (request_id, stage_name, stage_order, status, progress_percentage)
         VALUES (:request_id, :stage_name, :stage_order, :status, :progress_percentage)'
    );

    foreach (single_buyer_default_stages($requestType) as $index => $stageName) {
        $statement->execute([
            'request_id' => $requestId,
            'stage_name' => $stageName,
            'stage_order' => $index + 1,
            'status' => $index === 0 ? 'active' : 'pending',
            'progress_percentage' => $index === 0 ? 10 : 0,
        ]);
    }
}

function single_buyer_stage_progress(array $stages, string $requestType): int
{
    if ($stages === []) {
        return single_buyer_default_stage_preview($requestType) === [] ? 0 : 10;
    }

    $total = count($stages);
    $completed = count(array_filter($stages, fn($stage) => ($stage['status'] ?? '') === 'completed'));

    if ($completed > 0) {
        return (int) round(($completed / max(1, $total)) * 100);
    }

    $active = count(array_filter($stages, fn($stage) => ($stage['status'] ?? '') === 'active'));
    return $active > 0 ? 12 : 0;
}

function single_buyer_default_stage_preview(string $requestType): array
{
    return array_map(
        static fn(string $stage, int $index): array => [
            'stage_name' => $stage,
            'stage_order' => $index + 1,
            'status' => $index === 0 ? 'active' : 'pending',
            'progress_percentage' => $index === 0 ? 10 : 0,
            'admin_note' => null,
        ],
        single_buyer_default_stages($requestType),
        array_keys(single_buyer_default_stages($requestType))
    );
}

function single_buyer_status_badge_class(string $status): string
{
    return match ($status) {
        'completed' => 'text-bg-success',
        'active', 'in_progress', 'approved', 'consultation_paid' => 'text-bg-primary',
        'cancelled', 'rejected' => 'text-bg-danger',
        'consultation_pending', 'submitted', 'pending' => 'text-bg-warning',
        default => 'text-bg-warning',
    };
}

function single_buyer_stage_badge_class(string $status): string
{
    return match ($status) {
        'completed' => 'is-completed',
        'active' => 'is-active',
        default => 'is-pending',
    };
}

function single_buyer_available_lands(PDO $pdo): array
{
    $statement = $pdo->query(
        "SELECT id, title, property_code, location, price, size
         FROM properties
         WHERE status = 'Available' AND property_type IN ('Land', 'Plot')
         ORDER BY created_at DESC"
    );

    return $statement->fetchAll();
}

function single_buyer_active_designs(PDO $pdo): array
{
    $statement = $pdo->query(
        "SELECT id, title, property_type, bedrooms, estimated_build_cost
         FROM turnkey_designs
         WHERE status = 'active'
         ORDER BY created_at DESC"
    );

    return $statement->fetchAll();
}
