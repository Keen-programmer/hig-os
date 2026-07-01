<?php

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/property_helpers.php';
require_once __DIR__ . '/group_purchase_helpers.php';
require_once __DIR__ . '/notification_helpers.php';
require_once __DIR__ . '/settings_helpers.php';

const SINGLE_BUYER_REQUEST_TYPES = [
    'portfolio_investment',
    'turnkey_custom_location',
    'turnkey_own_land',
    'turnkey_existing_land',
    'interior_finishing',
];

const SINGLE_BUYER_PROPERTY_TYPES = [
    '4 Bedroom Duplex',
    '5 Bedroom Duplex',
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

const SINGLE_BUYER_UPLOAD_DIR = APP_ROOT . '/uploads/single_buyer_documents';
const SINGLE_BUYER_UPLOAD_PATH = 'uploads/single_buyer_documents';
const SINGLE_BUYER_MAX_UPLOAD_BYTES = 5242880;
const SINGLE_BUYER_ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
const SINGLE_BUYER_ALLOWED_MIME_TYPES = [
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];

const SINGLE_BUYER_REQUEST_STATUSES = [
    'pending_design_selection',
    'submitted',
    'under_review',
    'consultation_assigned',
    'consultation_payment_submitted',
    'consultation_paid',
    'payment_pending',
    'payment_started',
    'payment_submitted',
    'payment_confirmed',
    'documentation',
    'allocation',
    'approved',
    'in_progress',
    'awaiting_government_approval',
    'completed',
    'rejected',
];

const PROJECT_APPROVAL_GATE_UPLOAD_DIR = APP_ROOT . '/uploads/project_approval_gates';
const PROJECT_APPROVAL_GATE_UPLOAD_PATH = 'uploads/project_approval_gates';

const SINGLE_BUYER_CONSULTATION_FEE_STATUSES = [
    'not_required',
    'pending',
    'assigned',
    'payment_submitted',
    'paid',
];

const PROJECT_STAGE_UPDATE_UPLOAD_DIR = APP_ROOT . '/uploads/project_stage_updates';
const PROJECT_STAGE_UPDATE_UPLOAD_PATH = 'uploads/project_stage_updates';
const PROJECT_STAGE_UPDATE_MAX_UPLOAD_BYTES = 5242880;
const PROJECT_STAGE_UPDATE_ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
const PROJECT_STAGE_UPDATE_ALLOWED_MIME_TYPES = [
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];

const TURNKEY_AGREEMENT_UPLOAD_DIR = APP_ROOT . '/uploads/turnkey_agreements';
const TURNKEY_AGREEMENT_UPLOAD_PATH = 'uploads/turnkey_agreements';
const TURNKEY_AGREEMENT_MAX_UPLOAD_BYTES = 10485760;
const TURNKEY_AGREEMENT_ADMIN_EXTENSIONS = ['pdf', 'doc', 'docx'];
const TURNKEY_AGREEMENT_BUYER_EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
const TURNKEY_AGREEMENT_ALLOWED_MIME_TYPES = [
    'application/pdf' => 'pdf',
    'application/msword' => 'doc',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    'application/zip' => 'docx',
    'application/octet-stream' => 'docx',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
];

function ensure_app_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $allowedTables = [
        'payment_settings',
        'single_buyer_requests',
        'turnkey_project_stages',
        'buyer_project_documents',
        'project_stage_updates',
        'project_stage_update_files',
        'turnkey_agreements',
        'project_approval_gates',
    ];

    if (!in_array($table, $allowedTables, true)) {
        throw new InvalidArgumentException('Invalid table name');
    }

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
        throw new InvalidArgumentException('Invalid column name');
    }

    $stmt = $pdo->prepare(
        'SELECT COLUMN_NAME
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
           AND COLUMN_NAME = :column_name
         LIMIT 1'
    );
    $stmt->execute([
        ':table_name' => $table,
        ':column_name' => $column,
    ]);

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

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
            consultation_fee_note TEXT NULL,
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
    ensure_app_column($pdo, 'single_buyer_requests', 'consultation_fee_note', 'TEXT NULL AFTER consultation_fee_amount');
    ensure_app_column($pdo, 'single_buyer_requests', 'payment_status', "VARCHAR(40) NOT NULL DEFAULT 'pending' AFTER status");
    ensure_app_column($pdo, 'single_buyer_requests', 'payment_plan', "VARCHAR(20) NOT NULL DEFAULT 'staged' AFTER payment_status");
    ensure_app_column($pdo, 'single_buyer_requests', 'full_payment_status', "VARCHAR(40) NOT NULL DEFAULT 'pending' AFTER payment_plan");
    ensure_app_column($pdo, 'single_buyer_requests', 'full_payment_amount', 'DECIMAL(15,2) NULL AFTER full_payment_status');
    ensure_app_column($pdo, 'single_buyer_requests', 'full_payment_note', 'TEXT NULL AFTER full_payment_amount');
    $pdo->exec("ALTER TABLE `single_buyer_requests` MODIFY `full_payment_status` VARCHAR(40) NOT NULL DEFAULT 'pending'");

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS payment_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bank_name VARCHAR(150) NOT NULL,
            account_name VARCHAR(150) NOT NULL,
            account_number VARCHAR(50) NOT NULL,
            payment_instruction TEXT NULL,
            currency VARCHAR(10) DEFAULT 'NGN',
            status VARCHAR(20) DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY payment_settings_status_index (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    ensure_app_column($pdo, 'payment_settings', 'payment_type', "VARCHAR(80) NOT NULL DEFAULT 'Bank Transfer' AFTER payment_instruction");
    ensure_app_column($pdo, 'payment_settings', 'currency', "VARCHAR(10) NOT NULL DEFAULT 'NGN' AFTER payment_type");
    ensure_app_column($pdo, 'payment_settings', 'status', "VARCHAR(20) NOT NULL DEFAULT 'active' AFTER currency");
    ensure_app_column($pdo, 'payment_settings', 'updated_at', 'DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at');

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS turnkey_project_stages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id INT UNSIGNED NOT NULL,
            stage_name VARCHAR(160) NOT NULL,
            stage_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(40) NOT NULL DEFAULT 'pending',
            progress_percentage TINYINT UNSIGNED NOT NULL DEFAULT 0,
            admin_note TEXT NULL,
            payment_required TINYINT(1) NOT NULL DEFAULT 1,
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
    ensure_app_column($pdo, 'turnkey_project_stages', 'admin_note', 'TEXT NULL AFTER progress_percentage');
    ensure_app_column($pdo, 'turnkey_project_stages', 'stage_amount', 'DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER progress_percentage');
    ensure_app_column($pdo, 'turnkey_project_stages', 'stage_payment_description', 'TEXT NULL AFTER stage_amount');
    ensure_app_column($pdo, 'turnkey_project_stages', 'payment_note', 'TEXT NULL AFTER stage_payment_description');
    ensure_app_column($pdo, 'turnkey_project_stages', 'payment_required', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER stage_payment_description');
    ensure_app_column($pdo, 'turnkey_project_stages', 'stage_payment_status', "VARCHAR(40) NOT NULL DEFAULT 'not_configured' AFTER payment_required");
    ensure_app_column($pdo, 'turnkey_project_stages', 'buyer_review_status', "ENUM('waiting','approved','clarification_requested') NOT NULL DEFAULT 'waiting' AFTER stage_payment_status");
    ensure_app_column($pdo, 'turnkey_project_stages', 'buyer_review_note', 'TEXT NULL AFTER buyer_review_status');
    ensure_app_column($pdo, 'turnkey_project_stages', 'buyer_reviewed_at', 'DATETIME NULL AFTER buyer_review_note');
    ensure_app_column($pdo, 'turnkey_project_stages', 'admin_sent_for_review_at', 'DATETIME NULL AFTER buyer_reviewed_at');
    ensure_app_column($pdo, 'turnkey_project_stages', 'completed_at', 'DATETIME NULL AFTER started_at');
    ensure_app_column($pdo, 'turnkey_project_stages', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at');
    $pdo->exec("ALTER TABLE `turnkey_project_stages` MODIFY `stage_payment_status` VARCHAR(40) NOT NULL DEFAULT 'not_configured'");

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS project_approval_gates (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id INT UNSIGNED NOT NULL,
            stage_id INT UNSIGNED NULL,
            gate_type VARCHAR(80) NOT NULL DEFAULT 'government_approval',
            title VARCHAR(150) NOT NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'pending',
            approval_reference VARCHAR(150) NULL,
            approval_note TEXT NULL,
            approval_file_path VARCHAR(255) NULL,
            approved_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY project_approval_gates_request_type_unique (request_id, gate_type),
            KEY project_approval_gates_request_id_index (request_id),
            KEY project_approval_gates_stage_id_index (stage_id),
            KEY project_approval_gates_status_index (status),
            CONSTRAINT project_approval_gates_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
            CONSTRAINT project_approval_gates_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES turnkey_project_stages(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    ensure_app_column($pdo, 'project_approval_gates', 'stage_id', 'INT UNSIGNED NULL AFTER request_id');
    ensure_app_column($pdo, 'project_approval_gates', 'gate_type', "VARCHAR(80) NOT NULL DEFAULT 'government_approval' AFTER stage_id");
    ensure_app_column($pdo, 'project_approval_gates', 'title', "VARCHAR(150) NOT NULL DEFAULT 'Government Approval Required' AFTER gate_type");
    ensure_app_column($pdo, 'project_approval_gates', 'status', "VARCHAR(50) NOT NULL DEFAULT 'pending' AFTER title");
    ensure_app_column($pdo, 'project_approval_gates', 'approval_reference', 'VARCHAR(150) NULL AFTER status');
    ensure_app_column($pdo, 'project_approval_gates', 'approval_note', 'TEXT NULL AFTER approval_reference');
    ensure_app_column($pdo, 'project_approval_gates', 'approval_file_path', 'VARCHAR(255) NULL AFTER approval_note');
    ensure_app_column($pdo, 'project_approval_gates', 'approved_at', 'DATETIME NULL AFTER approval_file_path');
    ensure_app_column($pdo, 'project_approval_gates', 'updated_at', 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at');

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
        "CREATE TABLE IF NOT EXISTS turnkey_agreements (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id INT UNSIGNED NOT NULL,
            buyer_id INT UNSIGNED NOT NULL,
            admin_id INT UNSIGNED NULL,
            agreement_title VARCHAR(190) NOT NULL,
            agreement_note TEXT NULL,
            scope_summary TEXT NULL,
            project_duration VARCHAR(100) NULL,
            admin_file_path VARCHAR(255) NOT NULL,
            signed_file_path VARCHAR(255) NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'pending_admin_upload',
            rejection_reason TEXT NULL,
            uploaded_at DATETIME NULL,
            signed_uploaded_at DATETIME NULL,
            confirmed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY turnkey_agreements_request_id_unique (request_id),
            KEY turnkey_agreements_buyer_id_index (buyer_id),
            KEY turnkey_agreements_admin_id_index (admin_id),
            KEY turnkey_agreements_status_index (status),
            CONSTRAINT turnkey_agreements_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
            CONSTRAINT turnkey_agreements_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE,
            CONSTRAINT turnkey_agreements_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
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

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS single_buyer_request_notes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id INT UNSIGNED NOT NULL,
            admin_id INT UNSIGNED NULL,
            note TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY single_buyer_request_notes_request_id_index (request_id),
            KEY single_buyer_request_notes_admin_id_index (admin_id),
            CONSTRAINT single_buyer_request_notes_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
            CONSTRAINT single_buyer_request_notes_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS single_buyer_activities (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            buyer_id INT UNSIGNED NOT NULL,
            request_id INT UNSIGNED NULL,
            activity_type VARCHAR(80) NOT NULL,
            message TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY single_buyer_activities_buyer_id_index (buyer_id),
            KEY single_buyer_activities_request_id_index (request_id),
            CONSTRAINT single_buyer_activities_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE,
            CONSTRAINT single_buyer_activities_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS portfolio_inquiries (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            buyer_id INT UNSIGNED NOT NULL,
            request_id INT UNSIGNED NULL,
            property_id INT UNSIGNED NOT NULL,
            subject VARCHAR(190) NOT NULL,
            message TEXT NOT NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'open',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY portfolio_inquiries_buyer_id_index (buyer_id),
            KEY portfolio_inquiries_request_id_index (request_id),
            KEY portfolio_inquiries_property_id_index (property_id),
            CONSTRAINT portfolio_inquiries_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE,
            CONSTRAINT portfolio_inquiries_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE SET NULL,
            CONSTRAINT portfolio_inquiries_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS property_waitlist (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            property_id INT UNSIGNED NOT NULL,
            buyer_id INT UNSIGNED NOT NULL,
            request_id INT UNSIGNED NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY property_waitlist_property_buyer_unique (property_id, buyer_id),
            KEY property_waitlist_property_id_index (property_id),
            KEY property_waitlist_buyer_id_index (buyer_id),
            KEY property_waitlist_request_id_index (request_id),
            KEY property_waitlist_status_index (status),
            CONSTRAINT property_waitlist_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
            CONSTRAINT property_waitlist_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES group_users(id) ON DELETE CASCADE,
            CONSTRAINT property_waitlist_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS project_stage_updates (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id INT UNSIGNED NOT NULL,
            stage_id INT UNSIGNED NOT NULL,
            admin_id INT UNSIGNED NULL,
            update_title VARCHAR(190) NOT NULL,
            update_note TEXT NULL,
            file_path VARCHAR(255) NULL,
            file_type VARCHAR(40) NULL,
            submission_hash VARCHAR(64) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY project_stage_updates_request_id_index (request_id),
            KEY project_stage_updates_stage_id_index (stage_id),
            KEY project_stage_updates_admin_id_index (admin_id),
            KEY project_stage_updates_submission_hash_index (submission_hash),
            CONSTRAINT project_stage_updates_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
            CONSTRAINT project_stage_updates_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES turnkey_project_stages(id) ON DELETE CASCADE,
            CONSTRAINT project_stage_updates_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    ensure_app_column($pdo, 'project_stage_updates', 'submission_hash', 'VARCHAR(64) NULL AFTER file_type');
    ensure_group_purchase_index($pdo, 'project_stage_updates', 'project_stage_updates_submission_hash_index', 'submission_hash');

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS project_stage_update_files (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            update_id INT UNSIGNED NOT NULL,
            request_id INT UNSIGNED NOT NULL,
            stage_id INT UNSIGNED NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            file_type VARCHAR(40) NOT NULL,
            original_name VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY project_stage_update_files_update_id_index (update_id),
            KEY project_stage_update_files_request_id_index (request_id),
            KEY project_stage_update_files_stage_id_index (stage_id),
            CONSTRAINT project_stage_update_files_update_id_foreign FOREIGN KEY (update_id) REFERENCES project_stage_updates(id) ON DELETE CASCADE,
            CONSTRAINT project_stage_update_files_request_id_foreign FOREIGN KEY (request_id) REFERENCES single_buyer_requests(id) ON DELETE CASCADE,
            CONSTRAINT project_stage_update_files_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES turnkey_project_stages(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    if (!is_dir(SINGLE_BUYER_UPLOAD_DIR)) {
        @mkdir(SINGLE_BUYER_UPLOAD_DIR, 0755, true);
    }

    if (!is_dir(PROJECT_STAGE_UPDATE_UPLOAD_DIR)) {
        @mkdir(PROJECT_STAGE_UPDATE_UPLOAD_DIR, 0755, true);
    }

    if (!is_dir(PROJECT_APPROVAL_GATE_UPLOAD_DIR)) {
        @mkdir(PROJECT_APPROVAL_GATE_UPLOAD_DIR, 0755, true);
    }

    if (!is_dir(TURNKEY_AGREEMENT_UPLOAD_DIR)) {
        @mkdir(TURNKEY_AGREEMENT_UPLOAD_DIR, 0755, true);
    }
}

function releaseExpiredReservations(PDO $pdo): int
{
    return single_buyer_release_expired_reservations($pdo);
}

function single_buyer_release_expired_reservations(PDO $pdo): int
{
    ensure_property_schema($pdo);

    $statement = $pdo->prepare(
        "UPDATE properties
         LEFT JOIN single_buyer_requests ON single_buyer_requests.id = properties.reserved_request_id
         SET properties.status = 'Available',
             properties.reservation_expires_at = NULL,
             properties.reserved_by_buyer_id = NULL,
             properties.reserved_request_id = NULL
         WHERE properties.status = 'Reserved'
           AND properties.reservation_enabled = 1
           AND properties.reservation_expires_at IS NOT NULL
           AND properties.reservation_expires_at < NOW()
           AND (
                single_buyer_requests.id IS NULL
                OR (
                    COALESCE(single_buyer_requests.payment_status, 'pending') NOT IN ('submitted', 'confirmed')
                    AND single_buyer_requests.status NOT IN ('payment_submitted', 'payment_confirmed', 'documentation', 'allocation', 'completed')
                )
           )"
    );
    $statement->execute();

    return $statement->rowCount();
}

function single_buyer_reservation_expiry_expression(array $property): ?string
{
    if ((int) ($property['reservation_enabled'] ?? 1) !== 1) {
        return null;
    }

    $value = max(1, (int) ($property['reservation_duration_value'] ?? 48));
    $unit = strtolower((string) ($property['reservation_duration_unit'] ?? 'hours')) === 'days' ? 'DAY' : 'HOUR';

    return "DATE_ADD(NOW(), INTERVAL {$value} {$unit})";
}

function single_buyer_get_property_for_reservation(PDO $pdo, int $propertyId): ?array
{
    $statement = $pdo->prepare('SELECT * FROM properties WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $propertyId]);
    $property = $statement->fetch();

    return $property ?: null;
}

function single_buyer_prepare_property_for_reservation(PDO $pdo, int $propertyId, int $buyerId, array &$errors): ?array
{
    single_buyer_release_expired_reservations($pdo);
    single_buyer_cleanup_invalid_reservations_for_buyer($pdo, $buyerId);
    $property = single_buyer_get_property_for_reservation($pdo, $propertyId);

    if (!$property) {
        $errors[] = 'This property could not be found.';
        return null;
    }

    $status = (string) ($property['status'] ?? '');
    $statusKey = strtolower($status);
    if ($statusKey === 'sold') {
        $errors[] = 'This property has already been sold.';
        return null;
    }

    if ($statusKey === 'reserved') {
        if ((int) ($property['reserved_by_buyer_id'] ?? 0) === $buyerId) {
            $errors[] = 'You already have a reservation for this property.';
        } else {
            $errors[] = 'This property is currently reserved. You can join the waitlist/register interest.';
        }
        return null;
    }

    if ($statusKey !== 'available') {
        $errors[] = 'This property is not available for purchase right now.';
        return null;
    }

    return $property;
}

function single_buyer_reserve_property_for_request(PDO $pdo, array $property, int $buyerId, int $requestId): bool
{
    $expiryExpression = single_buyer_reservation_expiry_expression($property);
    $expiresSql = $expiryExpression ?? 'NULL';

    $statement = $pdo->prepare(
        "UPDATE properties
         SET status = 'Reserved',
             reserved_by_buyer_id = :buyer_id,
             reserved_request_id = :request_id,
             reservation_expires_at = {$expiresSql}
         WHERE id = :property_id AND status = 'Available'"
    );
    $statement->execute([
        'buyer_id' => $buyerId,
        'request_id' => $requestId,
        'property_id' => (int) $property['id'],
    ]);

    return $statement->rowCount() > 0;
}

function single_buyer_release_property_reservation(PDO $pdo, int $propertyId): bool
{
    $statement = $pdo->prepare(
        "UPDATE properties
         SET status = 'Available',
             reservation_expires_at = NULL,
             reserved_by_buyer_id = NULL,
             reserved_request_id = NULL
         WHERE id = :id AND status = 'Reserved'"
    );
    $statement->execute(['id' => $propertyId]);

    return $statement->rowCount() > 0;
}

function single_buyer_rejected_reservation_statuses(): array
{
    return ['rejected', 'cancelled', 'payment_rejected', 'reservation_expired'];
}

function single_buyer_request_reservation_is_closed(array $request): bool
{
    return in_array((string) ($request['status'] ?? ''), single_buyer_rejected_reservation_statuses(), true)
        || (string) ($request['payment_status'] ?? '') === 'rejected'
        || (string) ($request['full_payment_status'] ?? '') === 'rejected';
}

function single_buyer_request_is_inactive(array $request): bool
{
    return single_buyer_request_reservation_is_closed($request);
}

function single_buyer_release_rejected_request_reservation(PDO $pdo, int $requestId): bool
{
    $request = single_buyer_get_request($pdo, $requestId);
    if (!$request || (int) ($request['selected_property_id'] ?? 0) <= 0) {
        return false;
    }

    $propertyId = (int) $request['selected_property_id'];
    $buyerId = (int) ($request['buyer_id'] ?? 0);

    $statement = $pdo->prepare(
        "UPDATE properties
         SET status = 'Available',
             reservation_expires_at = NULL,
             reserved_by_buyer_id = NULL,
             reserved_request_id = NULL
         WHERE id = :property_id
           AND LOWER(status) <> 'sold'
           AND (
                reserved_request_id = :request_id
                OR reserved_by_buyer_id = :buyer_id
           )"
    );
    $statement->execute([
        'property_id' => $propertyId,
        'request_id' => $requestId,
        'buyer_id' => $buyerId,
    ]);

    return $statement->rowCount() > 0;
}

function releaseRejectedRequestReservation(PDO $pdo, int $request_id): bool
{
    return single_buyer_release_rejected_request_reservation($pdo, $request_id);
}

function single_buyer_cleanup_invalid_reservations_for_buyer(PDO $pdo, int $buyerId): int
{
    ensure_property_schema($pdo);
    ensure_single_buyer_schema($pdo);

    if ($buyerId <= 0) {
        return 0;
    }

    $statuses = single_buyer_rejected_reservation_statuses();
    $placeholders = implode(',', array_fill(0, count($statuses), '?'));
    $statement = $pdo->prepare(
        "SELECT properties.id, properties.reserved_request_id
         FROM properties
         LEFT JOIN single_buyer_requests ON single_buyer_requests.id = properties.reserved_request_id
         WHERE properties.reserved_by_buyer_id = ?
           AND LOWER(properties.status) <> 'sold'
           AND (
                single_buyer_requests.id IS NULL
                OR single_buyer_requests.status IN ({$placeholders})
                OR single_buyer_requests.payment_status = 'rejected'
                OR single_buyer_requests.full_payment_status = 'rejected'
                OR EXISTS (
                    SELECT 1
                    FROM single_buyer_requests closed_requests
                    WHERE closed_requests.buyer_id = properties.reserved_by_buyer_id
                      AND closed_requests.selected_property_id = properties.id
                      AND (
                            closed_requests.status IN ({$placeholders})
                            OR closed_requests.payment_status = 'rejected'
                            OR closed_requests.full_payment_status = 'rejected'
                      )
                )
           )"
    );
    $statement->execute(array_merge([$buyerId], $statuses, $statuses));
    $reservations = $statement->fetchAll();
    $released = 0;

    foreach ($reservations as $reservation) {
        $requestId = (int) ($reservation['reserved_request_id'] ?? 0);
        if ($requestId > 0 && single_buyer_release_rejected_request_reservation($pdo, $requestId)) {
            $released++;
            continue;
        }

        $releaseStatement = $pdo->prepare(
            "UPDATE properties
             SET status = 'Available',
                 reservation_expires_at = NULL,
                 reserved_by_buyer_id = NULL,
                 reserved_request_id = NULL
             WHERE id = :property_id
               AND reserved_by_buyer_id = :buyer_id
               AND LOWER(status) <> 'sold'"
        );
        $releaseStatement->execute([
            'property_id' => (int) $reservation['id'],
            'buyer_id' => $buyerId,
        ]);
        if ($releaseStatement->rowCount() > 0) {
            $released++;
        }
    }

    return $released;
}

function cleanupInvalidReservationsForBuyer(PDO $pdo, int $buyer_id): int
{
    return single_buyer_cleanup_invalid_reservations_for_buyer($pdo, $buyer_id);
}

function single_buyer_join_property_waitlist(PDO $pdo, int $propertyId, int $buyerId, ?int $requestId = null): bool
{
    $statement = $pdo->prepare(
        "INSERT INTO property_waitlist (property_id, buyer_id, request_id, status)
         VALUES (:property_id, :buyer_id, :request_id, 'active')
         ON DUPLICATE KEY UPDATE
             request_id = COALESCE(VALUES(request_id), request_id),
             status = 'active'"
    );
    $statement->execute([
        'property_id' => $propertyId,
        'buyer_id' => $buyerId,
        'request_id' => $requestId,
    ]);

    return $statement->rowCount() > 0;
}

function single_buyer_property_waitlist_count(PDO $pdo, int $propertyId): int
{
    $statement = $pdo->prepare("SELECT COUNT(*) FROM property_waitlist WHERE property_id = :property_id AND status = 'active'");
    $statement->execute(['property_id' => $propertyId]);

    return (int) $statement->fetchColumn();
}

function single_buyer_property_waitlist_counts(PDO $pdo, array $propertyIds): array
{
    $propertyIds = array_values(array_unique(array_filter(array_map('intval', $propertyIds))));
    if ($propertyIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($propertyIds), '?'));
    $statement = $pdo->prepare(
        "SELECT property_id, COUNT(*) AS waitlist_count
         FROM property_waitlist
         WHERE property_id IN ({$placeholders}) AND status = 'active'
         GROUP BY property_id"
    );
    $statement->execute($propertyIds);
    $counts = [];

    foreach ($statement->fetchAll() as $row) {
        $counts[(int) $row['property_id']] = (int) $row['waitlist_count'];
    }

    return $counts;
}

function single_buyer_property_reservation_summary(PDO $pdo, int $propertyId): array
{
    $statement = $pdo->prepare(
        'SELECT properties.reservation_enabled, properties.reservation_duration_value, properties.reservation_duration_unit,
                properties.reservation_expires_at, properties.reserved_by_buyer_id, properties.reserved_request_id,
                group_users.full_name AS reserved_buyer_name, group_users.email AS reserved_buyer_email,
                single_buyer_requests.title AS reserved_request_title, single_buyer_requests.status AS reserved_request_status
         FROM properties
         LEFT JOIN group_users ON group_users.id = properties.reserved_by_buyer_id
         LEFT JOIN single_buyer_requests ON single_buyer_requests.id = properties.reserved_request_id
         WHERE properties.id = :property_id
         LIMIT 1'
    );
    $statement->execute(['property_id' => $propertyId]);
    $summary = $statement->fetch() ?: [];
    $summary['waitlist_count'] = single_buyer_property_waitlist_count($pdo, $propertyId);

    return $summary;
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
    return format_money_full($value);
}

function format_money_full($amount): string
{
    if ($amount === null || $amount === '') {
        return 'Not set';
    }

    return '₦' . number_format((float) $amount, 2);
}

function format_money_short($amount): string
{
    if ($amount === null || $amount === '') {
        return 'Not set';
    }

    $value = (float) $amount;
    $absoluteValue = abs($value);
    $suffix = '';
    $divisor = 1;

    if ($absoluteValue >= 1000000000) {
        $suffix = 'B';
        $divisor = 1000000000;
    } elseif ($absoluteValue >= 1000000) {
        $suffix = 'M';
        $divisor = 1000000;
    } elseif ($absoluteValue >= 1000) {
        $suffix = 'K';
        $divisor = 1000;
    }

    if ($suffix === '') {
        return format_money_full($value);
    }

    $shortValue = $value / $divisor;
    $decimalPlaces = 2;

    if (abs($shortValue - round($shortValue)) < 0.005) {
        $decimalPlaces = 0;
    } elseif (abs($shortValue - round($shortValue, 1)) < 0.005) {
        $decimalPlaces = 1;
    }

    $formatted = number_format($shortValue, $decimalPlaces);
    if (strpos($formatted, '.') !== false) {
        $formatted = rtrim(rtrim($formatted, '0'), '.');
    }

    return '₦' . $formatted . $suffix;
}

function single_buyer_payment_status(array $request): string
{
    $paymentStatus = (string) ($request['payment_status'] ?? '');
    if ($paymentStatus !== '') {
        return $paymentStatus;
    }

    return match ((string) ($request['status'] ?? 'submitted')) {
        'payment_submitted' => 'submitted',
        'payment_confirmed', 'documentation', 'allocation', 'completed' => 'confirmed',
        'payment_started', 'payment_pending', 'submitted', 'under_review' => 'pending',
        'rejected' => 'rejected',
        default => 'pending',
    };
}

function single_buyer_payment_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Payment Pending',
        'submitted' => 'Payment Submitted',
        'confirmed' => 'Payment Confirmed',
        'rejected' => 'Payment Needs Attention',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function single_buyer_payment_status_badge_class(string $status): string
{
    return match ($status) {
        'submitted' => 'text-bg-info',
        'confirmed' => 'text-bg-success',
        'rejected' => 'text-bg-danger',
        default => 'text-bg-warning',
    };
}

function single_buyer_payment_plan_label(string $plan): string
{
    return $plan === 'full' ? 'Pay in Full' : 'Pay in Stages';
}

function single_buyer_payment_type_label(array $request): string
{
    if ((string) ($request['request_type'] ?? '') === 'portfolio_investment') {
        return 'Full Property Payment';
    }

    return single_buyer_payment_plan_label((string) ($request['payment_plan'] ?? 'staged'));
}

function single_buyer_full_payment_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Full Payment Quote Pending',
        'quote_sent' => 'Full Payment Quote Ready',
        'payment_submitted' => 'Payment Submitted',
        'payment_confirmed' => 'Payment Confirmed',
        'rejected' => 'Payment Rejected',
        'not_required' => 'Not Required',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function single_buyer_full_payment_status_label_for_request(array $request): string
{
    $status = (string) ($request['full_payment_status'] ?? 'pending');

    if ((string) ($request['request_type'] ?? '') === 'portfolio_investment' && $status === 'pending') {
        return 'Payment Pending';
    }

    return single_buyer_full_payment_status_label($status);
}

function single_buyer_full_payment_status_badge_class(string $status): string
{
    return match ($status) {
        'quote_sent' => 'text-bg-primary',
        'payment_submitted' => 'text-bg-info',
        'payment_confirmed', 'not_required' => 'text-bg-success',
        'rejected' => 'text-bg-danger',
        default => 'text-bg-warning',
    };
}

function single_buyer_normalize_payment_plan($value): string
{
    return (string) $value === 'full' ? 'full' : 'staged';
}

function single_buyer_portfolio_payment_action(array $request, ?array $paymentProof = null): string
{
    if (single_buyer_request_uses_full_payment($request)) {
        return match ((string) ($request['full_payment_status'] ?? 'pending')) {
            'payment_submitted' => 'submitted',
            'payment_confirmed' => 'confirmed',
            'rejected' => 'rejected',
            default => 'pending',
        };
    }

    if (in_array((string) ($request['status'] ?? ''), ['payment_confirmed', 'documentation', 'allocation', 'completed'], true)) {
        return 'confirmed';
    }

    $paymentStatus = single_buyer_payment_status($request);

    if ($paymentStatus === 'rejected') {
        return 'rejected';
    }

    if ($paymentStatus === 'submitted' || $paymentProof) {
        return 'submitted';
    }

    if ($paymentStatus === 'confirmed') {
        return 'confirmed';
    }

    return 'pending';
}

function single_buyer_portfolio_request_can_continue_payment(array $request): bool
{
    if ((string) ($request['request_type'] ?? '') !== 'portfolio_investment') {
        return false;
    }

    if ((int) ($request['selected_property_id'] ?? 0) <= 0) {
        return false;
    }

    if (in_array((string) ($request['status'] ?? ''), ['completed', 'rejected'], true)) {
        return false;
    }

    if (single_buyer_request_reservation_is_closed($request)) {
        return false;
    }

    if (strtolower((string) ($request['selected_property_status'] ?? '')) === 'sold') {
        return false;
    }

    return single_buyer_payment_status($request) !== 'confirmed';
}

function single_buyer_payment_instruction_settings(PDO $pdo): array
{
    ensure_single_buyer_schema($pdo);
    $statement = $pdo->query(
        "SELECT *
         FROM payment_settings
         WHERE status = 'active'
         ORDER BY id DESC"
    );

    return $statement ? $statement->fetchAll() : [];
}

function render_single_buyer_payment_details(PDO $pdo): void
{
    $paymentDetails = single_buyer_payment_instruction_settings($pdo);
    ?>
    <div class="single-payment-details-box">
        <h2>Payment Details</h2>
        <?php if ($paymentDetails === []): ?>
            <div class="single-payment-placeholder">
                <i class="bi bi-bank"></i>
                <span>Payment details are currently being prepared by HIG. Please contact support.</span>
            </div>
        <?php else: ?>
            <div class="single-payment-account-grid">
                <?php foreach ($paymentDetails as $account): ?>
                    <article class="single-payment-account-card payment-detail-card">
                        <div class="single-payment-account-head">
                            <span><?php echo e((string) (($account['payment_type'] ?? '') ?: 'Bank Transfer')); ?></span>
                            <strong>Account Details</strong>
                        </div>
                        <dl class="payment-detail-list">
                            <div class="payment-detail-row">
                                <dt class="payment-detail-label">Bank Name</dt>
                                <dd class="payment-detail-value"><?php echo e((string) $account['bank_name']); ?></dd>
                            </div>
                            <div class="payment-detail-row">
                                <dt class="payment-detail-label">Account Name</dt>
                                <dd class="payment-detail-value"><?php echo e((string) $account['account_name']); ?></dd>
                            </div>
                            <div class="payment-detail-row">
                                <dt class="payment-detail-label">Account Number</dt>
                                <dd class="payment-detail-value"><?php echo e((string) $account['account_number']); ?></dd>
                            </div>
                            <div class="payment-detail-row">
                                <dt class="payment-detail-label">Currency</dt>
                                <dd class="payment-detail-value"><?php echo e((string) (($account['currency'] ?? '') ?: 'NGN')); ?></dd>
                            </div>
                        </dl>
                        <?php if (trim((string) ($account['payment_instruction'] ?? '')) !== ''): ?>
                            <div class="single-payment-instruction-text">
                                <strong>Payment Instructions</strong>
                                <p><?php echo nl2br(e((string) $account['payment_instruction'])); ?></p>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

function render_single_buyer_payment_preference(string $selected = 'staged'): void
{
    $selected = in_array($selected, ['full', 'staged'], true) ? $selected : '';
    ?>
    <div class="single-form-section single-form-wide single-payment-preference-section">
        <span class="single-kicker">Payment Preference</span>
        <h2>Payment Preference</h2>
        <p class="single-muted">How would you like to make payment?</p>
        <div class="single-payment-choice-grid">
            <label class="single-payment-choice-card">
                <input type="radio" name="payment_plan" value="full" required <?php echo $selected === 'full' ? 'checked' : ''; ?>>
                <span><i class="bi bi-credit-card-2-front"></i></span>
                <strong>Pay in Full</strong>
                <small>I want to make full payment for this property/project.</small>
            </label>
            <label class="single-payment-choice-card">
                <input type="radio" name="payment_plan" value="staged" required <?php echo $selected === 'staged' ? 'checked' : ''; ?>>
                <span><i class="bi bi-layers"></i></span>
                <strong>Pay in Stages</strong>
                <small>I want to make payments based on approved project stages.</small>
            </label>
        </div>
    </div>
    <?php
}

function single_buyer_create_portfolio_inquiry(PDO $pdo, int $buyerId, ?int $requestId, int $propertyId, string $subject, string $message, array &$errors): bool
{
    $subject = trim($subject);
    $message = trim($message);

    if ($propertyId <= 0) {
        $errors[] = 'Select a valid land record.';
    }
    if ($subject === '') {
        $errors[] = 'Enter a subject for your message.';
    }
    if ($message === '') {
        $errors[] = 'Enter your message to HIG.';
    }

    if ($requestId !== null) {
        $request = single_buyer_get_request($pdo, $requestId, $buyerId);
        if (!$request || (string) ($request['request_type'] ?? '') !== 'portfolio_investment') {
            $errors[] = 'This portfolio request could not be verified.';
        } elseif ((int) ($request['selected_property_id'] ?? 0) !== $propertyId) {
            $errors[] = 'This land does not match your portfolio request.';
        }
    } elseif (!single_buyer_get_portfolio_land($pdo, $propertyId, true)) {
        $errors[] = 'This land is not available for portfolio investment.';
    }

    if ($errors !== []) {
        return false;
    }

    $statement = $pdo->prepare(
        'INSERT INTO portfolio_inquiries (buyer_id, request_id, property_id, subject, message)
         VALUES (:buyer_id, :request_id, :property_id, :subject, :message)'
    );
    $statement->execute([
        'buyer_id' => $buyerId,
        'request_id' => $requestId,
        'property_id' => $propertyId,
        'subject' => substr($subject, 0, 190),
        'message' => $message,
    ]);

    $inquiryId = (int) $pdo->lastInsertId();
    notify_all_admins($pdo, 'Portfolio land inquiry', 'A buyer sent a message about a portfolio investment land.', 'info', $requestId ? 'single_buyer_request' : 'property', $requestId ?: $propertyId);
    single_buyer_log_activity($pdo, $buyerId, $requestId, 'portfolio_land_inquiry', 'You sent HIG a message about this land.');

    return $inquiryId > 0;
}

function single_buyer_get_portfolio_inquiries(PDO $pdo, ?int $requestId = null, ?int $propertyId = null): array
{
    $where = [];
    $params = [];

    if ($requestId !== null) {
        $where[] = 'portfolio_inquiries.request_id = :request_id';
        $params['request_id'] = $requestId;
    }
    if ($propertyId !== null) {
        $where[] = 'portfolio_inquiries.property_id = :property_id';
        $params['property_id'] = $propertyId;
    }

    if ($where === []) {
        return [];
    }

    $statement = $pdo->prepare(
        'SELECT portfolio_inquiries.*, group_users.full_name AS buyer_name, group_users.email AS buyer_email, group_users.phone AS buyer_phone
         FROM portfolio_inquiries
         LEFT JOIN group_users ON group_users.id = portfolio_inquiries.buyer_id
         WHERE (' . implode(' OR ', $where) . ')
         ORDER BY portfolio_inquiries.created_at DESC'
    );
    $statement->execute($params);

    return $statement->fetchAll();
}

function single_buyer_mark_portfolio_inquiries_reviewed(PDO $pdo, ?int $requestId = null, ?int $propertyId = null): void
{
    $where = [];
    $params = [];

    if ($requestId !== null) {
        $where[] = 'request_id = :request_id';
        $params['request_id'] = $requestId;
    }
    if ($propertyId !== null) {
        $where[] = 'property_id = :property_id';
        $params['property_id'] = $propertyId;
    }

    if ($where === []) {
        return;
    }

    $statement = $pdo->prepare(
        "UPDATE portfolio_inquiries
         SET status = 'read'
         WHERE (" . implode(' OR ', $where) . ")
           AND status IN ('open', 'new', 'unread')"
    );
    $statement->execute($params);
}

function single_buyer_inquiry_status_badge_class(string $status): string
{
    return match ($status) {
        'read', 'reviewed' => 'text-bg-success',
        'closed', 'resolved' => 'text-bg-secondary',
        'open', 'new', 'unread' => 'text-bg-warning',
        default => 'text-bg-info',
    };
}

function single_buyer_format_money_legacy($value): string
{
    if ($value === null || $value === '') {
        return 'Not set';
    }

    return 'NGN ' . number_format((float) $value, 2);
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
        'pending_design_selection' => 'Pending Design Selection',
        'submitted' => 'Submitted',
        'pending' => 'Pending',
        'under_review' => 'Under Review',
        'consultation_assigned' => 'Consultation Assigned',
        'consultation_payment_submitted' => 'Payment Submitted',
        'payment_started' => 'Payment Started',
        'payment_pending' => 'Payment Pending',
        'payment_submitted' => 'Payment Submitted',
        'payment_confirmed' => 'Payment Confirmed',
        'documentation' => 'Documentation',
        'allocation' => 'Allocation',
        'active', 'in_progress' => 'In Progress',
        'pending_payment' => 'Payment Setup / Payment Pending',
        'awaiting_buyer_review' => 'Ready for Buyer Review',
        'awaiting_government_approval' => 'Government Approval Required',
        'completed' => 'Completed',
        'consultation_pending' => 'Consultation Pending',
        'consultation_paid' => 'Consultation Paid',
        'approved' => 'Approved',
        'cancelled' => 'Cancelled',
        'rejected' => 'Rejected',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function single_buyer_consultation_fee_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Being Reviewed',
        'not_required' => 'Not Required',
        'assigned' => 'Ready for Payment',
        'payment_submitted' => 'Payment Submitted',
        'paid' => 'Paid',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function single_buyer_requires_consultation_fee(array $request): bool
{
    return in_array((string) ($request['request_type'] ?? ''), [
        'turnkey_custom_location',
        'turnkey_own_land',
        'interior_finishing',
    ], true);
}

function single_buyer_requires_agreement(array $request): bool
{
    return in_array((string) ($request['request_type'] ?? ''), [
        'turnkey_custom_location',
        'turnkey_own_land',
        'turnkey_existing_land',
        'interior_finishing',
    ], true);
}

function single_buyer_agreement_status_label(string $status): string
{
    return match ($status) {
        'pending_admin_upload', '' => 'Contract Agreement Pending',
        'awaiting_buyer_signature' => 'Contract Agreement Ready',
        'signed_submitted' => 'Signed Copy Submitted',
        'confirmed' => 'Confirmed',
        'rejected' => 'Correction Required',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function single_buyer_agreement_status_badge_class(string $status): string
{
    return match ($status) {
        'confirmed' => 'text-bg-success',
        'signed_submitted' => 'text-bg-info',
        'rejected' => 'text-bg-danger',
        'awaiting_buyer_signature' => 'text-bg-warning',
        default => 'text-bg-secondary',
    };
}

function single_buyer_consultation_fee_action(array $request): string
{
    if (!single_buyer_requires_consultation_fee($request)) {
        return 'none';
    }

    return match ((string) ($request['consultation_fee_status'] ?? 'pending')) {
        'assigned' => 'required',
        'payment_submitted' => 'submitted',
        'paid' => 'paid',
        default => 'none',
    };
}

function single_buyer_consultation_fee_blocks_project(array $request): bool
{
    if (!single_buyer_requires_consultation_fee($request)) {
        return false;
    }

    return !in_array((string) ($request['consultation_fee_status'] ?? 'pending'), ['paid', 'not_required'], true);
}

function single_buyer_payment_blocks_project(array $request): bool
{
    if (single_buyer_consultation_fee_blocks_project($request)) {
        return true;
    }

    if (single_buyer_agreement_blocks_project($request)) {
        return true;
    }

    return single_buyer_request_uses_full_payment($request)
        && (string) ($request['full_payment_status'] ?? 'pending') !== 'payment_confirmed';
}

function single_buyer_consultation_ready_for_agreement(array $request): bool
{
    return !single_buyer_consultation_fee_blocks_project($request);
}

function single_buyer_payment_confirmed_for_agreement(array $request): bool
{
    if ((string) ($request['request_type'] ?? '') === 'portfolio_investment') {
        return false;
    }

    if (single_buyer_request_uses_full_payment($request)) {
        return (string) ($request['full_payment_status'] ?? '') === 'payment_confirmed'
            || in_array((string) ($request['payment_status'] ?? ''), ['confirmed', 'payment_confirmed'], true)
            || in_array((string) ($request['status'] ?? ''), ['payment_confirmed', 'documentation', 'allocation', 'completed'], true);
    }

    if (single_buyer_requires_consultation_fee($request)) {
        return (string) ($request['consultation_fee_status'] ?? '') === 'paid';
    }

    return in_array((string) ($request['payment_status'] ?? ''), ['confirmed', 'payment_confirmed'], true)
        || in_array((string) ($request['status'] ?? ''), ['payment_confirmed', 'documentation', 'allocation', 'completed'], true);
}

function single_buyer_agreement_blocks_project(array $request): bool
{
    if (!single_buyer_requires_agreement($request)) {
        return false;
    }

    if (!single_buyer_consultation_ready_for_agreement($request)) {
        return false;
    }

    if (!single_buyer_payment_confirmed_for_agreement($request)) {
        return false;
    }

    return (string) ($request['agreement_status'] ?? '') !== 'confirmed';
}

function single_buyer_agreement_status_for_request(array $request, ?array $agreement = null): string
{
    return (string) ($agreement['status'] ?? $request['agreement_status'] ?? 'pending_admin_upload');
}

function single_buyer_agreement_gate_copy(string $status): array
{
    return match ($status) {
        'awaiting_buyer_signature', 'rejected' => [
            'title' => 'Contract Agreement Ready',
            'message' => 'Your contract agreement is ready. Please review, sign, and upload the signed copy so HIG can proceed with your project.',
            'kicker' => 'Action Required',
        ],
        'signed_submitted' => [
            'title' => 'Signed Agreement Submitted',
            'message' => 'Your signed agreement has been received. HIG is reviewing it and will notify you once it is confirmed.',
            'kicker' => 'Waiting for HIG Review',
        ],
        default => [
            'title' => 'Contract Agreement Pending',
            'message' => 'Your payment has been confirmed. HIG is preparing your contract agreement. You will be notified once it is ready for your review and signature.',
            'kicker' => 'Status Update',
        ],
    };
}

function single_buyer_stage_payment_status_label(string $status): string
{
    return match ($status) {
        'not_configured' => 'Payment Setup Required',
        'pending' => 'Payment Required',
        'payment_submitted' => 'Payment Submitted',
        'payment_confirmed' => 'Payment Confirmed',
        'not_required' => 'No Payment Required',
        'rejected' => 'Payment Rejected',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function single_buyer_stage_review_status_label(string $status): string
{
    return match ($status) {
        'waiting' => 'Waiting',
        'approved' => 'Approved',
        'clarification_requested' => 'Clarification Requested',
        default => ucwords(str_replace('_', ' ', $status)),
    };
}

function single_buyer_normalized_stage_name(array $stage): string
{
    return strtolower(trim((string) ($stage['stage_name'] ?? '')));
}

function single_buyer_stage_is_payment_exempt(array $stage): bool
{
    $stageName = single_buyer_normalized_stage_name($stage);

    return in_array($stageName, ['request submitted', 'submitted', 'consultation', 'consultation fee paid'], true);
}

function single_buyer_stage_can_have_payment(array $stage): bool
{
    return !single_buyer_stage_is_payment_exempt($stage);
}

function single_buyer_stage_payment_required(array $stage): bool
{
    return (int) ($stage['payment_required'] ?? 1) === 1;
}

function single_buyer_request_uses_full_payment(array $request): bool
{
    if ((string) ($request['request_type'] ?? '') === 'portfolio_investment') {
        return true;
    }

    return single_buyer_normalize_payment_plan($request['payment_plan'] ?? 'staged') === 'full';
}

function single_buyer_full_payment_confirmed(array $request): bool
{
    return single_buyer_request_uses_full_payment($request)
        && (string) ($request['full_payment_status'] ?? 'pending') === 'payment_confirmed';
}

function single_buyer_stage_payment_setup_configured(array $stage): bool
{
    if (!single_buyer_stage_can_have_payment($stage)) {
        return true;
    }

    if (!single_buyer_stage_payment_required($stage)) {
        return true;
    }

    return (float) ($stage['stage_amount'] ?? 0) > 0
        && (string) ($stage['stage_payment_status'] ?? 'not_configured') !== 'not_configured';
}

function single_buyer_stage_workflow_label(array $stage): string
{
    $status = (string) ($stage['status'] ?? 'pending');
    $paymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_required');
    $reviewStatus = (string) ($stage['buyer_review_status'] ?? 'waiting');

    if ($reviewStatus === 'clarification_requested') {
        return 'Clarification Requested';
    }

    if ($status === 'completed') {
        return 'Completed';
    }

    if ($status === 'pending_payment' && in_array($paymentStatus, ['not_configured', 'pending'], true)) {
        return (float) ($stage['stage_amount'] ?? 0) > 0 ? 'Payment Required' : 'Payment Setup';
    }

    if ($status === 'awaiting_buyer_review') {
        return 'Ready for Buyer Review';
    }

    if ($paymentStatus !== 'not_required' && $paymentStatus !== 'payment_confirmed') {
        return single_buyer_stage_payment_status_label($paymentStatus);
    }

    if ($status === 'active') {
        return 'In Progress';
    }

    return single_buyer_status_label($status);
}

function single_buyer_stage_workflow_badge_class(array $stage): string
{
    $label = single_buyer_stage_workflow_label($stage);

    return match ($label) {
        'Completed', 'Payment Confirmed' => 'text-bg-success',
        'In Progress' => 'text-bg-primary',
        'Ready for Buyer Review', 'Payment Submitted', 'Payment Setup' => 'text-bg-info',
        'Clarification Requested' => 'text-bg-danger',
        'Payment Required' => 'text-bg-warning',
        default => 'text-bg-secondary',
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
        'portfolio_investment' => ['Request Submitted', 'Payment', 'Documentation', 'Allocation & Completion'],
        'turnkey_custom_location' => ['Request Submitted', 'Consultation', 'Land Search', 'Land Acquisition', 'Design & Planning', 'Construction', 'Interior & Finishing', 'Handover'],
        'turnkey_own_land' => ['Request Submitted', 'Consultation', 'Site Inspection', 'Design & Planning', 'Construction', 'Interior & Finishing', 'Handover'],
        'turnkey_existing_land' => ['Request Submitted', 'Land Payment', 'Design & Planning', 'Construction', 'Interior & Finishing', 'Handover'],
        'interior_finishing' => ['Request Submitted', 'Consultation', 'Site Assessment', 'Interior Execution', 'Quality Inspection', 'Handover'],
        default => ['Request Submitted', 'Consultation', 'Review', 'Handover'],
    };
}

function getDefaultStagesForRequestType(string $request_type): array
{
    return single_buyer_default_stages($request_type);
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
        'payment_plan' => single_buyer_normalize_payment_plan($input['payment_plan'] ?? 'staged'),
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

    if (in_array($requestType, ['turnkey_custom_location', 'turnkey_own_land', 'turnkey_existing_land', 'interior_finishing'], true)
        && !in_array((string) ($input['payment_plan'] ?? ''), ['full', 'staged'], true)) {
        $errors[] = 'Please choose a payment option.';
    }

    if ($requestType === 'turnkey_custom_location' && $data['preferred_location'] === '') {
        $errors[] = 'Please enter your preferred location.';
    }

    if ($requestType === 'turnkey_own_land' && $data['preferred_location'] === '') {
        $errors[] = 'Please enter your preferred location.';
    }

    if ($requestType === 'turnkey_existing_land' && $data['selected_property_id'] <= 0) {
        $errors[] = 'Select one of HIG\'s available lands.';
    }

    if ($requestType === 'interior_finishing' && $data['preferred_location'] === '') {
        $errors[] = 'Please enter your preferred location.';
    }

    if (in_array($requestType, ['turnkey_custom_location', 'turnkey_own_land', 'turnkey_existing_land', 'interior_finishing'], true)
        && (string) ($data['property_type'] ?? '') === '') {
        $errors[] = 'Please select what you want to build.';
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
    if ((string) ($data['request_type'] ?? '') === 'portfolio_investment') {
        $data['payment_plan'] = 'full';
        $data['full_payment_status'] = (string) ($data['full_payment_status'] ?? 'pending') === 'payment_confirmed'
            ? 'payment_confirmed'
            : 'pending';
        $data['full_payment_amount'] = $data['full_payment_amount'] ?? $data['budget'] ?? null;
        $data['consultation_fee_status'] = 'not_required';
    }

    if (single_buyer_recent_request_exists($pdo, $buyerId, $data)) {
        return 0;
    }

    $paymentPlan = single_buyer_normalize_payment_plan($data['payment_plan'] ?? 'staged');
    $consultationFeeStatus = (string) ($data['consultation_fee_status'] ?? 'pending');
    if ($paymentPlan === 'full') {
        $consultationFeeStatus = 'not_required';
    }
    if (!in_array($consultationFeeStatus, SINGLE_BUYER_CONSULTATION_FEE_STATUSES, true)) {
        $consultationFeeStatus = 'pending';
    }
    $status = (string) ($data['status'] ?? 'submitted');
    if (!in_array($status, SINGLE_BUYER_REQUEST_STATUSES, true)) {
        $status = 'submitted';
    }

    $paymentStatus = (string) ($data['payment_status'] ?? 'pending');
    if (!in_array($paymentStatus, ['pending', 'submitted', 'confirmed', 'rejected'], true)) {
        $paymentStatus = 'pending';
    }
    $fullPaymentStatus = (string) ($data['full_payment_status'] ?? 'pending');
    if (!in_array($fullPaymentStatus, ['pending', 'quote_sent', 'payment_submitted', 'payment_confirmed', 'rejected', 'not_required'], true)) {
        $fullPaymentStatus = 'pending';
    }
    if ($paymentPlan === 'staged') {
        $fullPaymentStatus = 'not_required';
    }

    $statement = $pdo->prepare(
        'INSERT INTO single_buyer_requests (
            buyer_id, request_type, title, preferred_location, budget, land_size, property_type,
            selected_property_id, selected_design_id, description, consultation_fee_status, status, payment_status,
            payment_plan, full_payment_status, full_payment_amount, full_payment_note
        ) VALUES (
            :buyer_id, :request_type, :title, :preferred_location, :budget, :land_size, :property_type,
            :selected_property_id, :selected_design_id, :description, :consultation_fee_status, :status, :payment_status,
            :payment_plan, :full_payment_status, :full_payment_amount, :full_payment_note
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
        'consultation_fee_status' => $consultationFeeStatus,
        'status' => $status,
        'payment_status' => $paymentStatus,
        'payment_plan' => $paymentPlan,
        'full_payment_status' => $fullPaymentStatus,
        'full_payment_amount' => $data['full_payment_amount'] ?? null,
        'full_payment_note' => $data['full_payment_note'] ?? null,
    ]);

    $requestId = (int) $pdo->lastInsertId();
    single_buyer_update_project_stages($pdo, $requestId, (string) $data['request_type'], 'request_submitted');
    single_buyer_log_activity($pdo, $buyerId, $requestId, 'request_submitted', 'Your request has been submitted for HIG review.');
    if ((string) $data['request_type'] === 'portfolio_investment') {
        notify_all_admins($pdo, 'Portfolio investment started', 'A buyer started a portfolio investment request.', 'info', 'single_buyer_request', $requestId);
    } elseif ($paymentPlan === 'full') {
        notify_all_admins($pdo, 'Full payment quotation requested', 'A buyer requested a full payment quotation for ' . (string) $data['title'] . '.', 'warning', 'single_buyer_request', $requestId);
    }

    return $requestId;
}

function single_buyer_recent_request_exists(PDO $pdo, int $buyerId, array $data): bool
{
    $statement = $pdo->prepare(
        'SELECT id FROM single_buyer_requests
         WHERE buyer_id = :buyer_id
           AND request_type = :request_type
           AND COALESCE(preferred_location, \'\') = COALESCE(:preferred_location, \'\')
           AND COALESCE(property_type, \'\') = COALESCE(:property_type, \'\')
           AND COALESCE(selected_property_id, 0) = COALESCE(:selected_property_id, 0)
           AND COALESCE(description, \'\') = COALESCE(:description, \'\')
           AND COALESCE(payment_plan, \'staged\') = :payment_plan
           AND created_at >= (NOW() - INTERVAL 2 MINUTE)
         LIMIT 1'
    );
    $statement->execute([
        'buyer_id' => $buyerId,
        'request_type' => $data['request_type'],
        'preferred_location' => $data['preferred_location'],
        'property_type' => $data['property_type'],
        'selected_property_id' => $data['selected_property_id'],
        'description' => $data['description'],
        'payment_plan' => single_buyer_normalize_payment_plan($data['payment_plan'] ?? 'staged'),
    ]);

    return (bool) $statement->fetchColumn();
}

function single_buyer_get_request(PDO $pdo, int $requestId, ?int $buyerId = null): ?array
{
    $where = 'single_buyer_requests.id = :request_id';
    $params = ['request_id' => $requestId];

    if ($buyerId !== null) {
        $where .= ' AND single_buyer_requests.buyer_id = :buyer_id';
        $params['buyer_id'] = $buyerId;
    }

    $statement = $pdo->prepare(
        "SELECT single_buyer_requests.*, properties.title AS selected_property_title, properties.location AS selected_property_location,
                properties.estate_name AS selected_property_estate, properties.price AS selected_property_price,
                properties.size AS selected_property_size, properties.status AS selected_property_status,
                properties.featured_image AS selected_property_image,
                properties.reservation_enabled AS selected_property_reservation_enabled,
                properties.reservation_duration_value AS selected_property_reservation_duration_value,
                properties.reservation_duration_unit AS selected_property_reservation_duration_unit,
                properties.reservation_expires_at AS selected_property_reservation_expires_at,
                properties.reserved_by_buyer_id AS selected_property_reserved_by_buyer_id,
                properties.reserved_request_id AS selected_property_reserved_request_id,
                turnkey_designs.title AS selected_design_title,
                group_users.full_name AS buyer_name, group_users.email AS buyer_email, group_users.phone AS buyer_phone,
                turnkey_agreements.id AS agreement_id,
                turnkey_agreements.agreement_title,
                turnkey_agreements.agreement_note,
                turnkey_agreements.scope_summary,
                turnkey_agreements.project_duration,
                turnkey_agreements.admin_file_path AS agreement_admin_file_path,
                turnkey_agreements.signed_file_path AS agreement_signed_file_path,
                turnkey_agreements.status AS agreement_status,
                turnkey_agreements.rejection_reason AS agreement_rejection_reason,
                turnkey_agreements.uploaded_at AS agreement_uploaded_at,
                turnkey_agreements.signed_uploaded_at AS agreement_signed_uploaded_at,
                turnkey_agreements.confirmed_at AS agreement_confirmed_at
         FROM single_buyer_requests
         LEFT JOIN properties ON properties.id = single_buyer_requests.selected_property_id
         LEFT JOIN turnkey_designs ON turnkey_designs.id = single_buyer_requests.selected_design_id
         LEFT JOIN group_users ON group_users.id = single_buyer_requests.buyer_id
         LEFT JOIN turnkey_agreements ON turnkey_agreements.request_id = single_buyer_requests.id
         WHERE {$where}
         LIMIT 1"
    );
    $statement->execute($params);
    $request = $statement->fetch();

    return $request ?: null;
}

function single_buyer_get_requests(PDO $pdo, int $buyerId): array
{
    $statement = $pdo->prepare(
        'SELECT single_buyer_requests.*, properties.title AS selected_property_title, properties.location AS selected_property_location,
                properties.estate_name AS selected_property_estate, properties.price AS selected_property_price,
                properties.size AS selected_property_size, properties.status AS selected_property_status,
                properties.featured_image AS selected_property_image,
                properties.reservation_enabled AS selected_property_reservation_enabled,
                properties.reservation_duration_value AS selected_property_reservation_duration_value,
                properties.reservation_duration_unit AS selected_property_reservation_duration_unit,
                properties.reservation_expires_at AS selected_property_reservation_expires_at,
                properties.reserved_by_buyer_id AS selected_property_reserved_by_buyer_id,
                properties.reserved_request_id AS selected_property_reserved_request_id,
                turnkey_designs.title AS selected_design_title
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
        "SELECT * FROM turnkey_project_stages
         WHERE request_id = :request_id AND status <> 'archived'
         ORDER BY stage_order ASC, id ASC"
    );
    $statement->execute(['request_id' => $requestId]);

    return $statement->fetchAll();
}

function single_buyer_get_stage(PDO $pdo, int $requestId, int $stageId): ?array
{
    $statement = $pdo->prepare('SELECT * FROM turnkey_project_stages WHERE id = :id AND request_id = :request_id LIMIT 1');
    $statement->execute([
        'id' => $stageId,
        'request_id' => $requestId,
    ]);
    $stage = $statement->fetch();

    return $stage ?: null;
}

function single_buyer_get_stage_by_name(PDO $pdo, int $requestId, string $stageName): ?array
{
    $statement = $pdo->prepare(
        "SELECT * FROM turnkey_project_stages
         WHERE request_id = :request_id AND stage_name = :stage_name AND status <> 'archived'
         LIMIT 1"
    );
    $statement->execute([
        'request_id' => $requestId,
        'stage_name' => $stageName,
    ]);
    $stage = $statement->fetch();

    return $stage ?: null;
}

function single_buyer_requires_government_approval_gate(array $request): bool
{
    return in_array((string) ($request['request_type'] ?? ''), [
        'turnkey_custom_location',
        'turnkey_own_land',
        'turnkey_existing_land',
    ], true);
}

function single_buyer_stage_is_design_planning(array $stage): bool
{
    return single_buyer_normalized_stage_name($stage) === 'design & planning';
}

function single_buyer_stage_is_construction(array $stage): bool
{
    return single_buyer_normalized_stage_name($stage) === 'construction';
}

function single_buyer_get_approval_gate(PDO $pdo, int $requestId, string $gateType = 'government_approval'): ?array
{
    $statement = $pdo->prepare(
        'SELECT * FROM project_approval_gates
         WHERE request_id = :request_id AND gate_type = :gate_type
         LIMIT 1'
    );
    $statement->execute([
        'request_id' => $requestId,
        'gate_type' => $gateType,
    ]);
    $gate = $statement->fetch();

    return $gate ?: null;
}

function single_buyer_get_government_approval_gate(PDO $pdo, int $requestId): ?array
{
    return single_buyer_get_approval_gate($pdo, $requestId, 'government_approval');
}

function single_buyer_ensure_government_approval_gate(PDO $pdo, array $request, array $stage): ?array
{
    if (!single_buyer_requires_government_approval_gate($request) || !single_buyer_stage_is_design_planning($stage)) {
        return null;
    }

    $requestId = (int) $request['id'];
    $existingGate = single_buyer_get_government_approval_gate($pdo, $requestId);

    if ($existingGate) {
        $statement = $pdo->prepare(
            "UPDATE project_approval_gates
             SET stage_id = :stage_id,
                 title = 'Government Approval Required',
                 status = CASE WHEN status = 'approved' THEN status ELSE 'pending' END
             WHERE id = :id AND request_id = :request_id"
        );
        $statement->execute([
            'stage_id' => (int) $stage['id'],
            'id' => (int) $existingGate['id'],
            'request_id' => $requestId,
        ]);
    } else {
        $statement = $pdo->prepare(
            "INSERT INTO project_approval_gates (request_id, stage_id, gate_type, title, status)
             VALUES (:request_id, :stage_id, 'government_approval', 'Government Approval Required', 'pending')"
        );
        $statement->execute([
            'request_id' => $requestId,
            'stage_id' => (int) $stage['id'],
        ]);
    }

    $updateRequest = $pdo->prepare(
        "UPDATE single_buyer_requests
         SET status = 'awaiting_government_approval'
         WHERE id = :id"
    );
    $updateRequest->execute(['id' => $requestId]);

    return single_buyer_get_government_approval_gate($pdo, $requestId);
}

function single_buyer_government_approval_blocks_construction(PDO $pdo, array $request, array $stage): bool
{
    if (!single_buyer_requires_government_approval_gate($request) || !single_buyer_stage_is_design_planning($stage)) {
        return false;
    }

    $gate = single_buyer_get_government_approval_gate($pdo, (int) $request['id']);
    return !$gate || (string) ($gate['status'] ?? 'pending') !== 'approved';
}

function single_buyer_government_approval_received(PDO $pdo, int $requestId): bool
{
    $gate = single_buyer_get_government_approval_gate($pdo, $requestId);
    return $gate && (string) ($gate['status'] ?? '') === 'approved';
}

function single_buyer_seed_request_stages(PDO $pdo, int $requestId, string $requestType): void
{
    syncRequestStages($pdo, $requestId);
}

function single_buyer_stage_insert_defaults(string $stageName, int $order): array
{
    $paymentExempt = in_array(strtolower($stageName), ['request submitted', 'consultation'], true);

    return [
        'status' => $order === 1 ? 'completed' : 'pending',
        'progress_percentage' => $order === 1 ? 100 : 0,
        'payment_required' => $paymentExempt ? 0 : 1,
        'stage_payment_status' => $paymentExempt ? 'not_required' : 'not_configured',
    ];
}

function single_buyer_stage_name_map(string $requestType): array
{
    $common = [
        'submitted' => 'Request Submitted',
        'request submitted' => 'Request Submitted',
        'consultation fee paid' => 'Consultation',
        'consultation payment submitted' => 'Consultation',
        'consultation payment confirmed' => 'Consultation',
        'payment submitted' => 'Payment',
        'payment confirmed' => 'Payment',
        'payment started' => 'Payment',
        'quotation issued' => 'Design & Planning',
        'project approved' => 'Design & Planning',
        'design stage' => 'Design & Planning',
        'design selected' => 'Design & Planning',
        'approval stage' => 'Design & Planning',
        'construction' => 'Construction',
        'interior setup' => 'Interior & Finishing',
        'completed' => 'Handover',
    ];

    return array_merge($common, match ($requestType) {
        'portfolio_investment' => [
            'land selected' => 'Request Submitted',
            'documentation' => 'Documentation',
            'allocation' => 'Allocation & Completion',
            'completed' => 'Allocation & Completion',
        ],
        'turnkey_custom_location' => [
            'location search' => 'Land Search',
            'land search' => 'Land Search',
            'land acquisition' => 'Land Acquisition',
            'handover' => 'Handover',
        ],
        'turnkey_own_land' => [
            'site inspection' => 'Site Inspection',
            'handover' => 'Handover',
        ],
        'turnkey_existing_land' => [
            'consultation' => 'Land Payment',
            'consultation fee paid' => 'Land Payment',
            'consultation payment submitted' => 'Land Payment',
            'consultation payment confirmed' => 'Land Payment',
            'land selected' => 'Land Payment',
            'land selection confirmation' => 'Land Payment',
            'land acquisition' => 'Land Payment',
            'payment submitted' => 'Land Payment',
            'payment confirmed' => 'Land Payment',
            'payment started' => 'Land Payment',
            'handover' => 'Handover',
        ],
        'interior_finishing' => [
            'inspection scheduled' => 'Site Assessment',
            'site assessment' => 'Site Assessment',
            'execution' => 'Interior Execution',
            'interior execution' => 'Interior Execution',
            'quality inspection' => 'Quality Inspection',
            'completed' => 'Handover',
        ],
        default => [],
    });
}

function syncRequestStages(PDO $pdo, int $request_id): void
{
    $executeExact = static function (PDOStatement $statement, string $sql, array $params): bool {
        if (str_contains($sql, '?')) {
            throw new LogicException('syncRequestStages() must use named placeholders only.');
        }

        preg_match_all('/(?<!:):[a-zA-Z_][a-zA-Z0-9_]*/', $sql, $matches);
        $placeholders = $matches[0];

        if (count($placeholders) !== count(array_unique($placeholders))) {
            throw new LogicException('syncRequestStages() SQL reuses a named placeholder.');
        }

        $sqlKeys = array_values(array_unique($placeholders));
        $paramKeys = array_map(
            static fn($key): string => str_starts_with((string) $key, ':') ? (string) $key : ':' . (string) $key,
            array_keys($params)
        );

        sort($sqlKeys);
        sort($paramKeys);

        if ($sqlKeys !== $paramKeys) {
            throw new LogicException('syncRequestStages() execute parameters do not match SQL placeholders.');
        }

        return $statement->execute($params);
    };

    $request = single_buyer_get_request($pdo, $request_id);
    if (!$request) {
        return;
    }

    $requestType = (string) $request['request_type'];
    $finalStages = getDefaultStagesForRequestType($requestType);
    $nameMap = single_buyer_stage_name_map($requestType);
    $finalByKey = [];

    foreach ($finalStages as $index => $stageName) {
        $finalByKey[strtolower($stageName)] = [
            'name' => $stageName,
            'order' => $index + 1,
        ];
    }

    $selectAllSql = 'SELECT * FROM turnkey_project_stages WHERE request_id = :request_id ORDER BY stage_order ASC, id ASC';
    $selectAll = $pdo->prepare($selectAllSql);
    $executeExact($selectAll, $selectAllSql, [
        ':request_id' => $request_id,
    ]);
    $existingStages = $selectAll->fetchAll();

    $archiveSql = "UPDATE turnkey_project_stages SET status = 'archived', stage_order = 900 + stage_order WHERE id = :id AND request_id = :request_id";
    $archive = $pdo->prepare($archiveSql);

    $renameSql = 'UPDATE turnkey_project_stages SET stage_name = :stage_name WHERE id = :id AND request_id = :request_id';
    $rename = $pdo->prepare($renameSql);

    $moveUpdatesSql = 'UPDATE project_stage_updates SET stage_id = :target_id WHERE stage_id = :source_id AND request_id = :request_id';
    $moveUpdates = $pdo->prepare($moveUpdatesSql);

    $moveFilesSql = 'UPDATE project_stage_update_files SET stage_id = :target_id WHERE stage_id = :source_id AND request_id = :request_id';
    $moveFiles = $pdo->prepare($moveFilesSql);

    $movePaymentDocumentsSql = 'UPDATE buyer_project_documents SET document_type = :target_type WHERE request_id = :request_id AND document_type = :source_type';
    $movePaymentDocuments = $pdo->prepare($movePaymentDocumentsSql);

    $mergeStageSql = 'UPDATE turnkey_project_stages
         SET stage_amount = :stage_amount,
             stage_payment_description = :stage_payment_description,
             payment_note = :payment_note,
             payment_required = :payment_required,
             stage_payment_status = :stage_payment_status,
             admin_note = :admin_note
         WHERE id = :id AND request_id = :request_id';
    $mergeStage = $pdo->prepare($mergeStageSql);

    $canonicalStages = [];

    foreach ($existingStages as $stage) {
        if (($stage['status'] ?? '') === 'archived') {
            continue;
        }

        $currentName = trim((string) ($stage['stage_name'] ?? ''));
        $currentKey = strtolower($currentName);
        $targetName = $finalByKey[$currentKey]['name'] ?? ($nameMap[$currentKey] ?? null);
        $targetKey = $targetName !== null ? strtolower($targetName) : '';

        if ($targetName === null || !isset($finalByKey[$targetKey])) {
            $executeExact($archive, $archiveSql, [
                ':id' => (int) $stage['id'],
                ':request_id' => $request_id,
            ]);
            continue;
        }

        if (!isset($canonicalStages[$targetKey])) {
            if ($currentName !== $targetName) {
                $executeExact($rename, $renameSql, [
                    ':stage_name' => $targetName,
                    ':id' => (int) $stage['id'],
                    ':request_id' => $request_id,
                ]);
                $stage['stage_name'] = $targetName;
            }

            $canonicalStages[$targetKey] = $stage;
            continue;
        }

        $targetStage = $canonicalStages[$targetKey];
        $targetId = (int) $targetStage['id'];
        $sourceId = (int) $stage['id'];

        $executeExact($moveUpdates, $moveUpdatesSql, [
            ':target_id' => $targetId,
            ':source_id' => $sourceId,
            ':request_id' => $request_id,
        ]);

        $executeExact($moveFiles, $moveFilesSql, [
            ':target_id' => $targetId,
            ':source_id' => $sourceId,
            ':request_id' => $request_id,
        ]);

        $executeExact($movePaymentDocuments, $movePaymentDocumentsSql, [
            ':target_type' => single_buyer_stage_payment_document_type($targetId),
            ':request_id' => $request_id,
            ':source_type' => single_buyer_stage_payment_document_type($sourceId),
        ]);

        $sourceAmount = (float) ($stage['stage_amount'] ?? 0);
        $targetAmount = (float) ($targetStage['stage_amount'] ?? 0);
        $mergedStage = [
            'stage_amount' => $targetAmount <= 0 && $sourceAmount > 0 ? $sourceAmount : $targetAmount,
            'stage_payment_description' => $targetStage['stage_payment_description'] ?? ($stage['stage_payment_description'] ?? null),
            'payment_note' => $targetStage['payment_note'] ?? ($stage['payment_note'] ?? null),
            'payment_required' => ((int) ($targetStage['payment_required'] ?? 0) === 1 || (int) ($stage['payment_required'] ?? 0) === 1) ? 1 : 0,
            'stage_payment_status' => (string) ($targetStage['stage_payment_status'] ?? 'not_configured'),
            'admin_note' => (string) ($targetStage['admin_note'] ?? ''),
        ];

        $sourcePaymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_configured');
        if (in_array($sourcePaymentStatus, ['payment_confirmed', 'payment_submitted', 'rejected', 'pending'], true)) {
            $mergedStage['stage_payment_status'] = $sourcePaymentStatus;
        }

        $sourceAdminNote = trim((string) ($stage['admin_note'] ?? ''));
        if ($sourceAdminNote !== '') {
            $mergedStage['admin_note'] = trim((string) $mergedStage['admin_note']) === ''
                ? $sourceAdminNote
                : trim((string) $mergedStage['admin_note']) . "\n\n" . $sourceAdminNote;
        }

        $executeExact($mergeStage, $mergeStageSql, [
            ':stage_amount' => number_format((float) $mergedStage['stage_amount'], 2, '.', ''),
            ':stage_payment_description' => $mergedStage['stage_payment_description'],
            ':payment_note' => $mergedStage['payment_note'],
            ':payment_required' => (int) $mergedStage['payment_required'],
            ':stage_payment_status' => $mergedStage['stage_payment_status'],
            ':admin_note' => $mergedStage['admin_note'],
            ':id' => $targetId,
            ':request_id' => $request_id,
        ]);

        $canonicalStages[$targetKey] = array_merge($targetStage, $mergedStage);
        $executeExact($archive, $archiveSql, [
            ':id' => $sourceId,
            ':request_id' => $request_id,
        ]);
    }

    $selectByNameSql = "SELECT * FROM turnkey_project_stages
         WHERE request_id = :request_id AND stage_name = :stage_name AND status <> 'archived'
         ORDER BY stage_order ASC, id ASC
         LIMIT 1";
    $selectByName = $pdo->prepare($selectByNameSql);

    $insertSql = 'INSERT INTO turnkey_project_stages (
            request_id, stage_name, stage_order, status, progress_percentage,
            payment_required, stage_payment_status
        ) VALUES (
            :request_id, :stage_name, :stage_order, :status, :progress_percentage,
            :payment_required, :stage_payment_status
        )';
    $insert = $pdo->prepare($insertSql);

    $updateStageSql = "UPDATE turnkey_project_stages
         SET stage_order = :stage_order,
             payment_required = :payment_required,
             stage_payment_status = :stage_payment_status
         WHERE id = :id AND request_id = :request_id";
    $updateStage = $pdo->prepare($updateStageSql);

    foreach ($finalStages as $index => $stageName) {
        $order = $index + 1;
        $defaults = single_buyer_stage_insert_defaults($stageName, $order);

        $executeExact($selectByName, $selectByNameSql, [
            ':request_id' => $request_id,
            ':stage_name' => $stageName,
        ]);
        $stage = $selectByName->fetch();

        if (!$stage) {
            $executeExact($insert, $insertSql, [
                ':request_id' => $request_id,
                ':stage_name' => $stageName,
                ':stage_order' => $order,
                ':status' => $defaults['status'],
                ':progress_percentage' => $defaults['progress_percentage'],
                ':payment_required' => $defaults['payment_required'],
                ':stage_payment_status' => $defaults['stage_payment_status'],
            ]);
            continue;
        }

        $paymentRequired = (int) ($stage['payment_required'] ?? $defaults['payment_required']);
        $stagePaymentStatus = (string) ($stage['stage_payment_status'] ?? $defaults['stage_payment_status']);

        if ((int) $defaults['payment_required'] === 0) {
            $paymentRequired = 0;
            $stagePaymentStatus = 'not_required';
        }

        $executeExact($updateStage, $updateStageSql, [
            ':stage_order' => $order,
            ':payment_required' => $paymentRequired,
            ':stage_payment_status' => $stagePaymentStatus,
            ':id' => (int) $stage['id'],
            ':request_id' => $request_id,
        ]);
    }
}

function single_buyer_apply_stage_state(PDO $pdo, int $requestId, array $completedOrders, ?int $activeOrder): void
{
    $stages = single_buyer_get_request_stages($pdo, $requestId);

    if ($stages === []) {
        return;
    }

    $completedOrders = array_map('intval', $completedOrders);
    $validOrders = array_map(static fn(array $stage): int => (int) $stage['stage_order'], $stages);
    $maxOrder = max($validOrders);

    if ($activeOrder !== null && ($activeOrder < 1 || $activeOrder > $maxOrder)) {
        $activeOrder = null;
    }

    $statement = $pdo->prepare(
        'UPDATE turnkey_project_stages
         SET status = :status, progress_percentage = :progress_percentage
         WHERE id = :id AND request_id = :request_id'
    );

    foreach ($stages as $stage) {
        $order = (int) $stage['stage_order'];
        $status = 'pending';
        $progressPercentage = 0;

        $isPaymentExempt = !single_buyer_stage_can_have_payment($stage);

        if (in_array($order, $completedOrders, true)) {
            $status = 'completed';
            $progressPercentage = 100;
        } elseif ($activeOrder !== null && $order === $activeOrder) {
            $status = $isPaymentExempt ? 'active' : 'pending_payment';
        }

        $statement->execute([
            'status' => $status,
            'progress_percentage' => $progressPercentage,
            'id' => (int) $stage['id'],
            'request_id' => $requestId,
        ]);
    }
}

function single_buyer_apply_consultation_paid_stage_state(PDO $pdo, int $requestId): void
{
    $stages = single_buyer_get_request_stages($pdo, $requestId);

    if ($stages === []) {
        return;
    }

    $statement = $pdo->prepare(
        "UPDATE turnkey_project_stages
         SET status = :status,
             progress_percentage = :progress_percentage,
             stage_payment_status = :stage_payment_status,
             started_at = :started_at,
             completed_at = :completed_at
         WHERE id = :id AND request_id = :request_id"
    );

    foreach ($stages as $stage) {
        $order = (int) $stage['stage_order'];
        $status = 'pending';
        $progressPercentage = 0;
        $stagePaymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_required');
        $startedAt = $stage['started_at'] ?? null;
        $completedAt = $stage['completed_at'] ?? null;

        if ($order <= 2) {
            $status = 'completed';
            $progressPercentage = 100;
            $stagePaymentStatus = 'not_required';
            $completedAt = $completedAt ?: date('Y-m-d H:i:s');
        } elseif ($order === 3) {
            if (single_buyer_stage_can_have_payment($stage) && single_buyer_stage_payment_required($stage)) {
                $status = 'pending_payment';
                $stagePaymentStatus = single_buyer_stage_payment_setup_configured($stage) ? 'pending' : 'not_configured';
                $startedAt = null;
                $completedAt = null;
            } else {
                $status = 'active';
                $stagePaymentStatus = 'not_required';
                $startedAt = $startedAt ?: date('Y-m-d H:i:s');
                $completedAt = null;
            }
        }

        $statement->execute([
            'status' => $status,
            'progress_percentage' => $progressPercentage,
            'stage_payment_status' => $stagePaymentStatus,
            'started_at' => $startedAt,
            'completed_at' => $completedAt,
            'id' => (int) $stage['id'],
            'request_id' => $requestId,
        ]);
    }
}

function single_buyer_has_consultation_stage(string $requestType): bool
{
    return !in_array($requestType, ['portfolio_investment', 'turnkey_existing_land'], true);
}

function single_buyer_existing_land_price(array $request): float
{
    $price = (float) ($request['selected_property_price'] ?? 0);
    if ($price > 0) {
        return $price;
    }

    return max(0, (float) ($request['budget'] ?? 0));
}

function single_buyer_apply_existing_land_stage_state(PDO $pdo, int $requestId, array $request): void
{
    $stages = single_buyer_get_request_stages($pdo, $requestId);

    if ($stages === []) {
        return;
    }

    $updateRequest = $pdo->prepare(
        "UPDATE single_buyer_requests
         SET consultation_fee_status = 'not_required'
         WHERE id = :id AND request_type = 'turnkey_existing_land' AND consultation_fee_status <> 'not_required'"
    );
    $updateRequest->execute(['id' => $requestId]);

    $landPrice = single_buyer_existing_land_price($request);
    $statement = $pdo->prepare(
        "UPDATE turnkey_project_stages
         SET status = :status,
             progress_percentage = :progress_percentage,
             payment_required = :payment_required,
             stage_amount = CASE WHEN stage_name = 'Land Payment' AND stage_amount <= 0 THEN :land_price ELSE stage_amount END,
             stage_payment_status = :stage_payment_status,
             started_at = :started_at,
             completed_at = :completed_at
         WHERE id = :id AND request_id = :request_id"
    );

    foreach ($stages as $stage) {
        $stageName = (string) ($stage['stage_name'] ?? '');
        $status = (string) ($stage['status'] ?? 'pending');
        $progressPercentage = (int) ($stage['progress_percentage'] ?? 0);
        $paymentRequired = single_buyer_stage_can_have_payment($stage) ? (int) ($stage['payment_required'] ?? 1) : 0;
        $stagePaymentStatus = (string) ($stage['stage_payment_status'] ?? 'not_configured');
        $startedAt = $stage['started_at'] ?? null;
        $completedAt = $stage['completed_at'] ?? null;

        if ($stageName === 'Request Submitted') {
            $status = 'completed';
            $progressPercentage = 100;
            $paymentRequired = 0;
            $stagePaymentStatus = 'not_required';
            $completedAt = $completedAt ?: date('Y-m-d H:i:s');
        } elseif ($stageName === 'Land Payment') {
            if ($stagePaymentStatus === 'payment_confirmed' || ($stage['status'] ?? '') === 'completed') {
                $status = 'completed';
                $progressPercentage = 100;
                $stagePaymentStatus = 'payment_confirmed';
                $completedAt = $completedAt ?: date('Y-m-d H:i:s');
            } else {
                $status = 'pending_payment';
                $paymentRequired = 1;
                $stagePaymentStatus = in_array($stagePaymentStatus, ['payment_submitted', 'rejected'], true) ? $stagePaymentStatus : 'pending';
                $startedAt = null;
                $completedAt = null;
            }
        }

        $statement->execute([
            'status' => $status,
            'progress_percentage' => $progressPercentage,
            'payment_required' => $paymentRequired,
            'land_price' => number_format($landPrice, 2, '.', ''),
            'stage_payment_status' => $stagePaymentStatus,
            'started_at' => $startedAt,
            'completed_at' => $completedAt,
            'id' => (int) $stage['id'],
            'request_id' => $requestId,
        ]);
    }
}

function single_buyer_activate_next_stage_after_payment(PDO $pdo, int $requestId, array $stage): void
{
    $nextStage = single_buyer_get_next_stage($pdo, $requestId, (int) $stage['stage_order']);

    if (!$nextStage) {
        return;
    }

    $canHavePayment = single_buyer_stage_can_have_payment($nextStage);
    $requiresPayment = $canHavePayment && single_buyer_stage_payment_required($nextStage);
    $stagePaymentStatus = (string) ($nextStage['stage_payment_status'] ?? 'not_configured');
    $nextStatus = 'active';
    $nextPaymentStatus = $canHavePayment ? $stagePaymentStatus : 'not_required';
    $startedAtSql = 'COALESCE(started_at, NOW())';

    if ($requiresPayment) {
        $nextStatus = 'pending_payment';
        $nextPaymentStatus = single_buyer_stage_payment_setup_configured($nextStage) ? 'pending' : 'not_configured';
        $startedAtSql = 'NULL';
    } elseif ($canHavePayment) {
        $nextPaymentStatus = 'not_required';
    }

    $activate = $pdo->prepare(
        "UPDATE turnkey_project_stages
         SET status = :status,
             stage_payment_status = :stage_payment_status,
             started_at = {$startedAtSql},
             completed_at = NULL
         WHERE id = :id AND request_id = :request_id"
    );
    $activate->execute([
        'status' => $nextStatus,
        'stage_payment_status' => $nextPaymentStatus,
        'id' => (int) $nextStage['id'],
        'request_id' => $requestId,
    ]);
}

function single_buyer_update_project_stages(PDO $pdo, int $requestId, string $requestType, string $event): void
{
    single_buyer_seed_request_stages($pdo, $requestId, $requestType);
    $request = single_buyer_get_request($pdo, $requestId);
    $hasConsultationStage = single_buyer_has_consultation_stage($requestType);
    $feeStatus = (string) ($request['consultation_fee_status'] ?? 'pending');
    $requestStatus = (string) ($request['status'] ?? 'submitted');

    $completedOrders = [1];
    $activeOrder = 2;

    if (!$hasConsultationStage) {
        if ($requestType === 'turnkey_existing_land') {
            single_buyer_apply_existing_land_stage_state($pdo, $requestId, $request ?: []);
            if ($request && single_buyer_request_uses_full_payment($request)) {
                single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
            }
            return;
        }

        single_buyer_apply_portfolio_stage_state($pdo, $requestId, $request ?: [], $event);
        if ($request && single_buyer_request_uses_full_payment($request)) {
            single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
        }
        return;
    }

    if ($event === 'consultation_paid') {
        single_buyer_apply_consultation_paid_stage_state($pdo, $requestId);
        if ($request && single_buyer_request_uses_full_payment($request)) {
            single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
        }
        return;
    } elseif ($event === 'request_approved') {
        if ($feeStatus === 'paid' || in_array($requestStatus, ['consultation_paid', 'in_progress', 'completed'], true)) {
            single_buyer_apply_consultation_paid_stage_state($pdo, $requestId);
            return;
        }
    } elseif ($event === 'stage_advanced') {
        $stages = single_buyer_get_request_stages($pdo, $requestId);
        $activeStage = null;

        foreach ($stages as $stage) {
            if (($stage['status'] ?? '') === 'active') {
                $activeStage = $stage;
                break;
            }
        }

        if ($activeStage) {
            $activeOrder = (int) $activeStage['stage_order'] + 1;
            $completedOrders = [];

            foreach ($stages as $stage) {
                if ((int) $stage['stage_order'] < $activeOrder) {
                    $completedOrders[] = (int) $stage['stage_order'];
                }
            }
        }
    }

    single_buyer_apply_stage_state($pdo, $requestId, $completedOrders, $activeOrder);
    if ($request && single_buyer_request_uses_full_payment($request)) {
        single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
    }
}

function single_buyer_apply_portfolio_stage_state(PDO $pdo, int $requestId, array $request, string $event = ''): void
{
    $status = (string) ($request['status'] ?? 'submitted');
    $paymentStatus = single_buyer_payment_status($request);
    $completedOrders = [1];
    $activeOrder = 2;

    if ($event === 'portfolio_payment_submitted' || $status === 'payment_submitted') {
        $completedOrders = [1];
        $activeOrder = 2;
    } elseif ($event === 'portfolio_payment_confirmed' || $status === 'payment_confirmed') {
        $completedOrders = [1, 2];
        $activeOrder = 3;
    } elseif ($status === 'documentation') {
        $completedOrders = [1, 2];
        $activeOrder = 3;
    } elseif ($status === 'allocation') {
        $completedOrders = [1, 2, 3];
        $activeOrder = 4;
    } elseif ($status === 'completed') {
        single_buyer_apply_stage_state($pdo, $requestId, [1, 2, 3, 4], null);
        return;
    }

    single_buyer_apply_stage_state($pdo, $requestId, $completedOrders, $activeOrder);

    $paymentStage = single_buyer_get_stage_by_name($pdo, $requestId, 'Payment');
    if ($paymentStage) {
        $stagePaymentStatus = match ($paymentStatus) {
            'submitted' => 'payment_submitted',
            'confirmed' => 'payment_confirmed',
            'rejected' => 'rejected',
            default => 'pending',
        };
        $stageStatus = $paymentStatus === 'confirmed' ? 'completed' : 'pending_payment';
        $statement = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET status = :status,
                 progress_percentage = :progress_percentage,
                 payment_required = 1,
                 stage_amount = CASE WHEN stage_amount > 0 THEN stage_amount ELSE COALESCE(:amount, 0) END,
                 stage_payment_status = :stage_payment_status
             WHERE id = :id AND request_id = :request_id"
        );
        $statement->execute([
            'status' => $stageStatus,
            'progress_percentage' => $stageStatus === 'completed' ? 100 : 0,
            'amount' => $request['budget'] ?? 0,
            'stage_payment_status' => $stagePaymentStatus,
            'id' => (int) $paymentStage['id'],
            'request_id' => $requestId,
        ]);
    }
}

function updateProjectStages(PDO $pdo, int $request_id, string $request_type, string $event): void
{
    single_buyer_update_project_stages($pdo, $request_id, $request_type, $event);
}

function single_buyer_sync_project_stages(PDO $pdo, array $request): void
{
    $requestId = (int) $request['id'];
    $countStatement = $pdo->prepare("SELECT COUNT(*) FROM turnkey_project_stages WHERE request_id = :request_id AND status <> 'archived'");
    $countStatement->execute(['request_id' => $requestId]);
    $hadStages = (int) $countStatement->fetchColumn() > 0;

    syncRequestStages($pdo, $requestId);
    $existingStages = single_buyer_get_request_stages($pdo, $requestId);

    if ($existingStages !== []) {
        if (single_buyer_request_uses_full_payment($request)) {
            single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
            $existingStages = single_buyer_get_request_stages($pdo, $requestId);
        }
        single_buyer_repair_stage_payment_gate($pdo, $requestId, $existingStages);
        if ((string) ($request['request_type'] ?? '') === 'portfolio_investment') {
            single_buyer_apply_portfolio_stage_state($pdo, $requestId, $request);
            if (single_buyer_request_uses_full_payment($request)) {
                single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
            }
        } elseif ((string) ($request['request_type'] ?? '') === 'turnkey_existing_land') {
            single_buyer_apply_existing_land_stage_state($pdo, $requestId, $request);
            if (single_buyer_request_uses_full_payment($request)) {
                single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
            }
        } elseif (!$hadStages && (
            (string) ($request['consultation_fee_status'] ?? '') === 'paid'
            || in_array((string) ($request['status'] ?? ''), ['consultation_paid', 'approved', 'in_progress', 'completed'], true)
        )) {
            single_buyer_apply_consultation_paid_stage_state($pdo, $requestId);
        }
        return;
    }

    $requestType = (string) $request['request_type'];
    $feeStatus = (string) ($request['consultation_fee_status'] ?? 'pending');
    $status = (string) ($request['status'] ?? 'submitted');
    $event = 'request_submitted';

    if ($requestType === 'portfolio_investment') {
        $event = match ($status) {
            'payment_submitted' => 'portfolio_payment_submitted',
            'payment_confirmed', 'documentation', 'allocation', 'completed' => 'portfolio_payment_confirmed',
            default => 'request_submitted',
        };
    } elseif ($feeStatus === 'paid' || in_array($status, ['consultation_paid', 'approved', 'in_progress', 'completed'], true)) {
        $event = $status === 'approved' ? 'request_approved' : 'consultation_paid';
    } elseif ($feeStatus === 'payment_submitted' || $status === 'consultation_payment_submitted') {
        $event = 'consultation_payment_submitted';
    } elseif ($feeStatus === 'assigned' || $status === 'consultation_assigned') {
        $event = 'consultation_assigned';
    }

    single_buyer_update_project_stages($pdo, $requestId, $requestType, $event);
}

function single_buyer_repair_stage_payment_gate(PDO $pdo, int $requestId, array $stages): void
{
    $request = single_buyer_get_request($pdo, $requestId);
    if ($request && single_buyer_request_uses_full_payment($request)) {
        single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
        return;
    }

    foreach ($stages as $stage) {
        if (
            ($stage['status'] ?? '') !== 'active'
            || !single_buyer_stage_can_have_payment($stage)
            || !in_array((string) ($stage['stage_payment_status'] ?? ''), ['pending', 'not_required'], true)
            || !single_buyer_stage_payment_required($stage)
            || (float) ($stage['stage_amount'] ?? 0) > 0
            || !single_buyer_previous_stages_completed($pdo, $requestId, (int) $stage['stage_order'])
        ) {
            continue;
        }

        $statement = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET status = 'pending_payment',
                 stage_payment_status = 'pending',
                 started_at = NULL,
                 completed_at = NULL
             WHERE id = :id
               AND request_id = :request_id
               AND status = 'active'
               AND stage_payment_status IN ('pending', 'not_required')
               AND payment_required = 1
               AND stage_amount <= 0"
        );
        $statement->execute([
            'id' => (int) $stage['id'],
            'request_id' => $requestId,
        ]);
    }
}

function single_buyer_recalculate_stage_progress(PDO $pdo, int $requestId): int
{
    $stages = single_buyer_get_request_stages($pdo, $requestId);
    $progress = single_buyer_stage_progress($stages, '');
    $allCompleted = $stages !== [] && count(array_filter($stages, fn($stage) => ($stage['status'] ?? '') !== 'completed')) === 0;

    if ($allCompleted) {
        $statement = $pdo->prepare("UPDATE single_buyer_requests SET status = 'completed' WHERE id = :id");
        $statement->execute(['id' => $requestId]);
    } elseif (count(array_filter($stages, fn($stage) => ($stage['status'] ?? '') === 'active')) > 0) {
        $statement = $pdo->prepare("UPDATE single_buyer_requests SET status = 'in_progress' WHERE id = :id AND status NOT IN ('completed', 'rejected')");
        $statement->execute(['id' => $requestId]);
    }

    return $progress;
}

function single_buyer_set_stage_active(PDO $pdo, int $requestId, int $stageId): bool
{
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);
    $request = single_buyer_get_request($pdo, $requestId);

    if (!$stage || !$request || single_buyer_payment_blocks_project($request) || ($stage['status'] ?? '') === 'completed') {
        return false;
    }

    if (
        single_buyer_stage_can_have_payment($stage)
        && (string) ($stage['stage_payment_status'] ?? 'not_required') !== 'payment_confirmed'
        && (single_buyer_stage_payment_required($stage) || (string) ($stage['stage_payment_status'] ?? 'not_required') !== 'not_required')
    ) {
        return false;
    }

    if (!single_buyer_previous_stages_completed($pdo, $requestId, (int) $stage['stage_order'])) {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $clear = $pdo->prepare("UPDATE turnkey_project_stages SET status = 'pending' WHERE request_id = :request_id AND status = 'active'");
        $clear->execute(['request_id' => $requestId]);

        $set = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET status = 'active', started_at = COALESCE(started_at, NOW()), completed_at = NULL
             WHERE id = :id AND request_id = :request_id"
        );
        $set->execute([
            'id' => $stageId,
            'request_id' => $requestId,
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    single_buyer_recalculate_stage_progress($pdo, $requestId);

    return true;
}

function single_buyer_previous_stages_completed(PDO $pdo, int $requestId, int $stageOrder): bool
{
    $statement = $pdo->prepare(
        "SELECT COUNT(*) FROM turnkey_project_stages
         WHERE request_id = :request_id
           AND stage_order < :stage_order
           AND status <> 'completed'"
    );
    $statement->execute([
        'request_id' => $requestId,
        'stage_order' => $stageOrder,
    ]);

    return (int) $statement->fetchColumn() === 0;
}

function single_buyer_get_next_stage(PDO $pdo, int $requestId, int $stageOrder): ?array
{
    $statement = $pdo->prepare(
        'SELECT * FROM turnkey_project_stages
         WHERE request_id = :request_id AND stage_order > :stage_order
         ORDER BY stage_order ASC, id ASC
         LIMIT 1'
    );
    $statement->execute([
        'request_id' => $requestId,
        'stage_order' => $stageOrder,
    ]);
    $stage = $statement->fetch();

    return $stage ?: null;
}

function single_buyer_stage_payment_document_type(int $stageId): string
{
    return 'stage_payment_proof_' . $stageId;
}

function single_buyer_get_stage_payment_proof(PDO $pdo, int $requestId, int $stageId, ?int $buyerId = null): ?array
{
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);
    $request = single_buyer_get_request($pdo, $requestId);
    if (
        $stage
        && $request
        && (string) ($request['request_type'] ?? '') === 'portfolio_investment'
        && (string) ($stage['stage_name'] ?? '') === 'Payment'
    ) {
        $where = "request_id = :request_id AND document_type = 'portfolio_payment_proof'";
        $params = ['request_id' => $requestId];
        if ($buyerId !== null) {
            $where .= ' AND buyer_id = :buyer_id';
            $params['buyer_id'] = $buyerId;
        }
        $statement = $pdo->prepare("SELECT * FROM buyer_project_documents WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT 1");
        $statement->execute($params);
        $proof = $statement->fetch();
        if ($proof) {
            return $proof;
        }
    }

    $where = 'request_id = :request_id AND document_type = :document_type';
    $params = [
        'request_id' => $requestId,
        'document_type' => single_buyer_stage_payment_document_type($stageId),
    ];

    if ($buyerId !== null) {
        $where .= ' AND buyer_id = :buyer_id';
        $params['buyer_id'] = $buyerId;
    }

    $statement = $pdo->prepare("SELECT * FROM buyer_project_documents WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT 1");
    $statement->execute($params);
    $proof = $statement->fetch();

    return $proof ?: null;
}

function single_buyer_create_stage_notification(PDO $pdo, array $request, array $stage, string $eventKey, array $context = []): void
{
    $buyerId = (int) ($request['buyer_id'] ?? 0);
    $requestId = (int) ($request['id'] ?? 0);
    $stageName = (string) ($stage['stage_name'] ?? 'project stage');
    $amount = single_buyer_format_money($context['amount'] ?? ($stage['stage_amount'] ?? null));

    $buyerEvents = [
        'stage_fee_assigned' => ['Stage payment required', 'Payment is now required for ' . $stageName . '.', 'warning'],
        'stage_payment_approved' => ['Payment approved', 'Your payment for ' . $stageName . ' has been approved.', 'success'],
        'stage_ready_for_review' => ['Stage ready for review', $stageName . ' is ready for your review.', 'info'],
    ];

    $adminEvents = [
        'stage_payment_submitted' => ['Stage payment submitted', 'Payment proof was uploaded for ' . $stageName . '.', 'info'],
        'stage_buyer_approved' => ['Stage approved by buyer', $stageName . ' has been approved by the buyer.', 'success'],
        'stage_clarification_requested' => ['Clarification requested', 'The buyer requested clarification on ' . $stageName . '.', 'warning'],
    ];

    if (isset($buyerEvents[$eventKey]) && $buyerId > 0) {
        [$title, $message, $type] = $buyerEvents[$eventKey];
        if ($eventKey === 'stage_fee_assigned' && $amount !== 'Not set') {
            $message .= ' Amount: ' . $amount . '.';
        }
        create_notification($pdo, 'buyer', $buyerId, $title, $message, $type, 'single_buyer_request', $requestId);
    }

    if (isset($adminEvents[$eventKey])) {
        [$title, $message, $type] = $adminEvents[$eventKey];
        notify_all_admins($pdo, $title, $message, $type, 'single_buyer_request', $requestId);
    }
}

function single_buyer_assign_stage_fee(PDO $pdo, array $request, int $stageId, float $amount, string $description): bool
{
    $requestId = (int) $request['id'];
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);

    $consultationConfirmed = !single_buyer_has_consultation_stage((string) ($request['request_type'] ?? ''))
        || (string) ($request['consultation_fee_status'] ?? '') === 'paid'
        || in_array((string) ($request['status'] ?? ''), ['consultation_paid', 'in_progress', 'completed'], true);

    if (
        !$stage
        || !single_buyer_stage_can_have_payment($stage)
        || single_buyer_request_uses_full_payment($request)
        || !$consultationConfirmed
        || ($stage['status'] ?? '') === 'completed'
        || $amount <= 0
    ) {
        return false;
    }

    $statement = $pdo->prepare(
        "UPDATE turnkey_project_stages
             SET stage_amount = :stage_amount,
                 stage_payment_description = :description,
                 payment_note = :description,
                 payment_required = 1,
                 stage_payment_status = 'pending',
             buyer_review_status = 'waiting',
             buyer_review_note = NULL,
             buyer_reviewed_at = NULL,
             admin_sent_for_review_at = NULL,
             started_at = CASE WHEN status = 'pending' THEN started_at ELSE NULL END,
             status = CASE
                 WHEN status = 'completed' THEN status
                 WHEN status = 'pending' THEN 'pending'
                 ELSE 'pending_payment'
             END,
             completed_at = NULL
         WHERE id = :id AND request_id = :request_id"
    );
    $statement->execute([
        'stage_amount' => number_format($amount, 2, '.', ''),
        'description' => $description !== '' ? $description : null,
        'id' => $stageId,
        'request_id' => $requestId,
    ]);

    if (($stage['status'] ?? '') !== 'pending') {
        single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_fee_assigned', 'Payment is required for ' . (string) $stage['stage_name'] . '.');
        single_buyer_create_stage_notification($pdo, $request, $stage, 'stage_fee_assigned', ['amount' => $amount]);
    }

    return true;
}

function single_buyer_save_stage_payment_setup(PDO $pdo, array $request, int $stageId, bool $requiresPayment, float $amount = 0, string $note = ''): bool
{
    $requestId = (int) $request['id'];
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);

    if (!$stage || !single_buyer_stage_can_have_payment($stage) || single_buyer_request_uses_full_payment($request) || ($stage['status'] ?? '') === 'completed') {
        return false;
    }

    if ($requiresPayment && $amount <= 0) {
        return false;
    }

    $status = (string) ($stage['status'] ?? 'pending');
    $stagePaymentStatus = $requiresPayment ? 'pending' : 'not_required';
    $nextStatus = $status;

    if ($status === 'active' && $requiresPayment && (string) ($stage['stage_payment_status'] ?? '') !== 'payment_confirmed') {
        $nextStatus = 'pending_payment';
    }

    $statement = $pdo->prepare(
        "UPDATE turnkey_project_stages
         SET stage_amount = :stage_amount,
             stage_payment_description = :payment_note,
             payment_note = :payment_note,
             payment_required = :payment_required,
             stage_payment_status = :stage_payment_status,
             status = :status,
             started_at = CASE WHEN :status = 'pending_payment' THEN NULL ELSE started_at END,
             completed_at = NULL
         WHERE id = :id AND request_id = :request_id"
    );
    $statement->execute([
        'stage_amount' => $requiresPayment ? number_format($amount, 2, '.', '') : '0.00',
        'payment_note' => trim($note) !== '' ? trim($note) : null,
        'payment_required' => $requiresPayment ? 1 : 0,
        'stage_payment_status' => $stagePaymentStatus,
        'status' => $nextStatus,
        'id' => $stageId,
        'request_id' => $requestId,
    ]);

    if ($requiresPayment && $status === 'pending_payment') {
        single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_fee_assigned', 'Payment is required for ' . (string) $stage['stage_name'] . '.');
        single_buyer_create_stage_notification($pdo, $request, $stage, 'stage_fee_assigned', ['amount' => $amount]);
    }

    return true;
}

function single_buyer_mark_stage_payment_not_required(PDO $pdo, array $request, int $stageId): bool
{
    $requestId = (int) $request['id'];
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);

    if (
        !$stage
        || !single_buyer_stage_can_have_payment($stage)
        || single_buyer_request_uses_full_payment($request)
        || single_buyer_payment_blocks_project($request)
        || !in_array((string) ($stage['status'] ?? ''), ['pending', 'pending_payment', 'active'], true)
    ) {
        return false;
    }

    $shouldStartNow = ($stage['status'] ?? '') === 'pending_payment'
        && single_buyer_previous_stages_completed($pdo, $requestId, (int) $stage['stage_order']);

    $pdo->beginTransaction();
    try {
        if ($shouldStartNow) {
            $clear = $pdo->prepare("UPDATE turnkey_project_stages SET status = 'pending' WHERE request_id = :request_id AND status = 'active'");
            $clear->execute(['request_id' => $requestId]);
        }

        $statement = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET stage_amount = 0,
                 stage_payment_description = NULL,
                 payment_note = NULL,
                 payment_required = 0,
                 stage_payment_status = 'not_required',
                 status = :status,
                 started_at = :started_at,
                 completed_at = NULL
             WHERE id = :id AND request_id = :request_id"
        );
        $statement->execute([
            'status' => $shouldStartNow ? 'active' : (string) ($stage['status'] ?? 'pending'),
            'started_at' => $shouldStartNow ? date('Y-m-d H:i:s') : ($stage['started_at'] ?? null),
            'id' => $stageId,
            'request_id' => $requestId,
        ]);

        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    if ($shouldStartNow) {
        single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_payment_not_required', 'No payment is required for ' . (string) $stage['stage_name'] . '.');
    }
    single_buyer_recalculate_stage_progress($pdo, $requestId);

    return true;
}

function single_buyer_submit_stage_payment(PDO $pdo, array $request, int $stageId, array $file, array &$errors): bool
{
    $requestId = (int) $request['id'];
    $buyerId = (int) $request['buyer_id'];
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);

    if (
        !$stage
        || !single_buyer_stage_can_have_payment($stage)
        || single_buyer_request_uses_full_payment($request)
        || single_buyer_payment_blocks_project($request)
        || ($stage['status'] ?? '') !== 'pending_payment'
        || !in_array((string) ($stage['stage_payment_status'] ?? 'not_required'), ['pending', 'rejected'], true)
        || (float) ($stage['stage_amount'] ?? 0) <= 0
    ) {
        $errors[] = 'This stage is not ready for payment upload.';
        return false;
    }

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Please upload your payment proof.';
        return false;
    }

    $documentId = single_buyer_upload_document($pdo, $buyerId, $requestId, single_buyer_stage_payment_document_type($stageId), $file, $errors);

    if ($documentId === null || $errors !== []) {
        return false;
    }

    $statement = $pdo->prepare(
        "UPDATE turnkey_project_stages
         SET stage_payment_status = 'payment_submitted'
         WHERE id = :id AND request_id = :request_id AND stage_payment_status IN ('pending', 'rejected')"
    );
    $statement->execute([
        'id' => $stageId,
        'request_id' => $requestId,
    ]);

    single_buyer_log_activity($pdo, $buyerId, $requestId, 'stage_payment_submitted', 'You uploaded payment proof for ' . (string) $stage['stage_name'] . '.');
    single_buyer_create_stage_notification($pdo, $request, $stage, 'stage_payment_submitted');

    return true;
}

function single_buyer_approve_stage_payment(PDO $pdo, array $request, int $stageId): bool
{
    $requestId = (int) $request['id'];
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);

    if (!$stage || !single_buyer_stage_can_have_payment($stage) || single_buyer_request_uses_full_payment($request) || single_buyer_payment_blocks_project($request) || ($stage['stage_payment_status'] ?? '') !== 'payment_submitted') {
        return false;
    }

    if (!single_buyer_previous_stages_completed($pdo, $requestId, (int) $stage['stage_order'])) {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $clear = $pdo->prepare("UPDATE turnkey_project_stages SET status = 'pending' WHERE request_id = :request_id AND status = 'active'");
        $clear->execute(['request_id' => $requestId]);

        if ((string) ($request['request_type'] ?? '') === 'turnkey_existing_land' && (string) ($stage['stage_name'] ?? '') === 'Land Payment') {
            $statement = $pdo->prepare(
                "UPDATE turnkey_project_stages
                 SET stage_payment_status = 'payment_confirmed',
                     status = 'completed',
                     progress_percentage = 100,
                     started_at = COALESCE(started_at, NOW()),
                     completed_at = COALESCE(completed_at, NOW())
                 WHERE id = :id AND request_id = :request_id"
            );
            $statement->execute([
                'id' => $stageId,
                'request_id' => $requestId,
            ]);

            single_buyer_activate_next_stage_after_payment($pdo, $requestId, $stage);
            $pdo->commit();

            single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_payment_approved', 'Payment for ' . (string) $stage['stage_name'] . ' has been approved.');
            single_buyer_create_stage_notification($pdo, $request, $stage, 'stage_payment_approved');
            single_buyer_recalculate_stage_progress($pdo, $requestId);

            return true;
        }

        $statement = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET stage_payment_status = 'payment_confirmed',
                 status = 'active',
                 started_at = COALESCE(started_at, NOW()),
                 completed_at = NULL
             WHERE id = :id AND request_id = :request_id"
        );
        $statement->execute([
            'id' => $stageId,
            'request_id' => $requestId,
        ]);

        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_payment_approved', 'Payment for ' . (string) $stage['stage_name'] . ' has been approved.');
    single_buyer_create_stage_notification($pdo, $request, $stage, 'stage_payment_approved');
    single_buyer_recalculate_stage_progress($pdo, $requestId);

    return true;
}

function single_buyer_reject_stage_payment(PDO $pdo, array $request, int $stageId, string $reason = ''): bool
{
    $requestId = (int) $request['id'];
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);
    $reason = trim($reason);

    if (!$stage || !single_buyer_stage_can_have_payment($stage) || single_buyer_request_uses_full_payment($request) || ($stage['stage_payment_status'] ?? '') !== 'payment_submitted') {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET stage_payment_status = 'rejected'
             WHERE id = :id AND request_id = :request_id"
        );
        $statement->execute([
            'id' => $stageId,
            'request_id' => $requestId,
        ]);

        $requestStatement = $pdo->prepare(
            "UPDATE single_buyer_requests
             SET status = 'rejected',
                 payment_status = 'rejected',
                 full_payment_status = CASE WHEN full_payment_status = 'not_required' THEN full_payment_status ELSE 'rejected' END
             WHERE id = :id"
        );
        $requestStatement->execute(['id' => $requestId]);

        if ($reason !== '') {
            single_buyer_add_note($pdo, $requestId, null, 'Stage payment rejection reason: ' . $reason);
        }
        single_buyer_release_rejected_request_reservation($pdo, $requestId);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $message = 'HIG could not approve the payment proof for ' . (string) $stage['stage_name'] . '. This request could not continue.';
    if ($reason !== '') {
        $message .= ' Reason: ' . $reason;
    }

    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_payment_rejected', $message);
    create_notification($pdo, 'buyer', (int) $request['buyer_id'], 'Request not approved', $message, 'danger', 'single_buyer_request', $requestId);

    return true;
}

function single_buyer_send_stage_for_review(PDO $pdo, array $request, int $stageId): bool
{
    $requestId = (int) $request['id'];
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);

    if (!$stage || single_buyer_payment_blocks_project($request) || ($stage['status'] ?? '') !== 'active') {
        return false;
    }

    if (
        single_buyer_stage_can_have_payment($stage)
        && (string) ($stage['stage_payment_status'] ?? 'not_required') !== 'payment_confirmed'
        && (single_buyer_stage_payment_required($stage) || (string) ($stage['stage_payment_status'] ?? 'not_required') !== 'not_required')
    ) {
        return false;
    }

    $updates = single_buyer_get_stage_updates($pdo, $requestId, $stageId);
    if ($updates === []) {
        return false;
    }

    $statement = $pdo->prepare(
        "UPDATE turnkey_project_stages
         SET status = 'awaiting_buyer_review',
             buyer_review_status = 'waiting',
             buyer_review_note = NULL,
             admin_sent_for_review_at = NOW()
         WHERE id = :id AND request_id = :request_id AND status = 'active'"
    );
    $statement->execute([
        'id' => $stageId,
        'request_id' => $requestId,
    ]);

    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_ready_for_review', (string) $stage['stage_name'] . ' is ready for your review.');
    single_buyer_create_stage_notification($pdo, $request, $stage, 'stage_ready_for_review');

    return $statement->rowCount() > 0;
}

function single_buyer_activate_next_stage_after_approval(PDO $pdo, int $requestId, array $completedStage): void
{
    $nextStage = single_buyer_get_next_stage($pdo, $requestId, (int) $completedStage['stage_order']);

    if (!$nextStage) {
        return;
    }

    if (single_buyer_stage_can_have_payment($nextStage)) {
        $paymentRequired = single_buyer_stage_payment_required($nextStage);
        $setupConfigured = single_buyer_stage_payment_setup_configured($nextStage);
        $nextStatus = (!$paymentRequired && $setupConfigured) ? 'active' : 'pending_payment';
        $nextPaymentStatus = (!$paymentRequired && $setupConfigured)
            ? 'not_required'
            : ($setupConfigured ? 'pending' : 'not_configured');

        $statement = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET status = :status,
                 stage_payment_status = :stage_payment_status,
                 started_at = :started_at,
                 completed_at = NULL
             WHERE id = :id AND request_id = :request_id"
        );
        $statement->execute([
            'status' => $nextStatus,
            'stage_payment_status' => $nextPaymentStatus,
            'started_at' => $nextStatus === 'active' ? date('Y-m-d H:i:s') : null,
            'id' => (int) $nextStage['id'],
            'request_id' => $requestId,
        ]);
        return;
    }

    $statement = $pdo->prepare(
        "UPDATE turnkey_project_stages
         SET status = 'active',
             stage_payment_status = CASE WHEN stage_amount <= 0 THEN 'not_required' ELSE stage_payment_status END,
             started_at = COALESCE(started_at, NOW()),
             completed_at = NULL
         WHERE id = :id AND request_id = :request_id AND status = 'pending'"
    );
    $statement->execute([
        'id' => (int) $nextStage['id'],
        'request_id' => $requestId,
    ]);
}

function single_buyer_approve_stage_by_buyer(PDO $pdo, array $request, int $stageId): bool
{
    $requestId = (int) $request['id'];
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);

    if (!$stage || single_buyer_payment_blocks_project($request) || ($stage['status'] ?? '') !== 'awaiting_buyer_review' || ($stage['buyer_review_status'] ?? 'waiting') !== 'waiting') {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $complete = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET status = 'completed',
                 progress_percentage = 100,
                 buyer_review_status = 'approved',
                 buyer_reviewed_at = NOW(),
                 completed_at = COALESCE(completed_at, NOW())
             WHERE id = :id AND request_id = :request_id AND status = 'awaiting_buyer_review'"
        );
        $complete->execute([
            'id' => $stageId,
            'request_id' => $requestId,
        ]);

        if (single_buyer_government_approval_blocks_construction($pdo, $request, $stage)) {
            single_buyer_ensure_government_approval_gate($pdo, $request, $stage);
        } else {
            single_buyer_activate_next_stage_after_approval($pdo, $requestId, $stage);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_buyer_approved', 'You approved ' . (string) $stage['stage_name'] . '.');
    single_buyer_create_stage_notification($pdo, $request, $stage, 'stage_buyer_approved');
    single_buyer_recalculate_stage_progress($pdo, $requestId);

    return true;
}

function single_buyer_request_stage_clarification(PDO $pdo, array $request, int $stageId, string $note): bool
{
    $requestId = (int) $request['id'];
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);
    $note = trim($note);

    if (!$stage || ($stage['status'] ?? '') !== 'awaiting_buyer_review' || $note === '') {
        return false;
    }

    $statement = $pdo->prepare(
        "UPDATE turnkey_project_stages
         SET buyer_review_status = 'clarification_requested',
             buyer_review_note = :note,
             buyer_reviewed_at = NOW()
         WHERE id = :id AND request_id = :request_id AND status = 'awaiting_buyer_review'"
    );
    $statement->execute([
        'note' => $note,
        'id' => $stageId,
        'request_id' => $requestId,
    ]);

    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'stage_clarification_requested', 'You requested clarification on ' . (string) $stage['stage_name'] . '.');
    single_buyer_create_stage_notification($pdo, $request, $stage, 'stage_clarification_requested');

    return $statement->rowCount() > 0;
}

function single_buyer_mark_stage_completed(PDO $pdo, int $requestId, int $stageId): bool
{
    $stage = single_buyer_get_stage($pdo, $requestId, $stageId);

    if (!$stage) {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $complete = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET status = 'completed', progress_percentage = 100, completed_at = COALESCE(completed_at, NOW())
             WHERE id = :id AND request_id = :request_id"
        );
        $complete->execute([
            'id' => $stageId,
            'request_id' => $requestId,
        ]);

        $next = $pdo->prepare(
            "SELECT id FROM turnkey_project_stages
             WHERE request_id = :request_id AND status = 'pending' AND stage_order > :stage_order
             ORDER BY stage_order ASC, id ASC
             LIMIT 1"
        );
        $next->execute([
            'request_id' => $requestId,
            'stage_order' => (int) $stage['stage_order'],
        ]);
        $nextStageId = (int) ($next->fetchColumn() ?: 0);

        if ($nextStageId > 0) {
            $clear = $pdo->prepare("UPDATE turnkey_project_stages SET status = 'pending' WHERE request_id = :request_id AND status = 'active'");
            $clear->execute(['request_id' => $requestId]);

            $activate = $pdo->prepare(
                "UPDATE turnkey_project_stages
                 SET status = 'active', started_at = COALESCE(started_at, NOW()), completed_at = NULL
                 WHERE id = :id AND request_id = :request_id"
            );
            $activate->execute([
                'id' => $nextStageId,
                'request_id' => $requestId,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    single_buyer_recalculate_stage_progress($pdo, $requestId);

    return true;
}

function single_buyer_stage_progress(array $stages, string $requestType): int
{
    if ($stages === []) {
        return 0;
    }

    $total = count($stages);
    $completed = count(array_filter($stages, fn($stage) => ($stage['status'] ?? '') === 'completed'));

    return (int) round(($completed / max(1, $total)) * 100);
}

function single_buyer_default_stage_preview(string $requestType): array
{
    return array_map(
        static fn(string $stage, int $index): array => [
            'stage_name' => $stage,
            'stage_order' => $index + 1,
            'status' => $index === 0 ? 'completed' : ($index === 1 ? 'active' : 'pending'),
            'progress_percentage' => $index === 0 ? 100 : 0,
            'admin_note' => null,
        ],
        single_buyer_default_stages($requestType),
        array_keys(single_buyer_default_stages($requestType))
    );
}

function single_buyer_status_badge_class(string $status): string
{
    return match ($status) {
        'completed', 'payment_confirmed' => 'text-bg-success',
        'active', 'in_progress', 'approved', 'consultation_paid', 'consultation_assigned', 'payment_started', 'documentation', 'allocation' => 'text-bg-primary',
        'cancelled', 'rejected' => 'text-bg-danger',
        'consultation_payment_submitted', 'payment_submitted', 'awaiting_buyer_review' => 'text-bg-info',
        'consultation_pending', 'pending_design_selection', 'submitted', 'payment_pending', 'pending', 'under_review' => 'text-bg-warning',
        default => 'text-bg-warning',
    };
}

function single_buyer_stage_badge_class(string $status): string
{
    return match ($status) {
        'completed' => 'is-completed',
        'active', 'awaiting_buyer_review' => 'is-active',
        default => 'is-pending',
    };
}

function single_buyer_stage_action_items(PDO $pdo, int $buyerId, int $limit = 6): array
{
    $statement = $pdo->prepare(
        "SELECT turnkey_project_stages.*, single_buyer_requests.title AS request_title, single_buyer_requests.id AS request_id
         FROM turnkey_project_stages
         INNER JOIN single_buyer_requests ON single_buyer_requests.id = turnkey_project_stages.request_id
         LEFT JOIN turnkey_agreements ON turnkey_agreements.request_id = single_buyer_requests.id
         WHERE single_buyer_requests.buyer_id = :buyer_id
           AND COALESCE(single_buyer_requests.payment_plan, 'staged') <> 'full'
           AND (
                single_buyer_requests.request_type = 'portfolio_investment'
                OR single_buyer_requests.consultation_fee_status IN ('paid', 'not_required')
           )
           AND (
                single_buyer_requests.request_type = 'portfolio_investment'
                OR turnkey_agreements.status = 'confirmed'
           )
           AND (
                (turnkey_project_stages.status = 'pending_payment' AND turnkey_project_stages.stage_payment_status IN ('not_configured', 'pending', 'rejected'))
                OR turnkey_project_stages.status = 'awaiting_buyer_review'
                OR turnkey_project_stages.buyer_review_status = 'clarification_requested'
           )
         ORDER BY turnkey_project_stages.updated_at DESC
         LIMIT :limit"
    );
    $statement->bindValue(':buyer_id', $buyerId, PDO::PARAM_INT);
    $statement->bindValue(':limit', max(1, min(20, $limit)), PDO::PARAM_INT);
    $statement->execute();

    return array_values(array_filter(
        $statement->fetchAll(),
        static fn(array $stage): bool => !in_array((string) ($stage['stage_payment_status'] ?? ''), ['not_configured', 'pending', 'rejected'], true) || (($stage['status'] ?? '') === 'pending_payment' && single_buyer_stage_can_have_payment($stage))
    ));
}

function single_buyer_action_item_label(array $stage): string
{
    if (($stage['buyer_review_status'] ?? '') === 'clarification_requested') {
        return 'Clarification Response Available';
    }

    if (($stage['stage_payment_status'] ?? '') === 'not_configured') {
        return 'Payment Setup in Progress';
    }

    if (($stage['stage_payment_status'] ?? '') === 'rejected') {
        return 'Payment Proof Needs Attention';
    }

    if (($stage['stage_payment_status'] ?? '') === 'pending') {
        return (float) ($stage['stage_amount'] ?? 0) > 0 ? 'Stage Payment Required' : 'Payment Setup in Progress';
    }

    if (($stage['status'] ?? '') === 'awaiting_buyer_review') {
        return 'Review ' . (string) $stage['stage_name'] . ' Stage';
    }

    return single_buyer_stage_workflow_label($stage);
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

function single_buyer_turnkey_lands(PDO $pdo, array $filters = [], int $page = 1, int $perPage = 12): array
{
    single_buyer_release_expired_reservations($pdo);

    $page = max(1, $page);
    $perPage = max(1, min(48, $perPage));
    $where = [
        "LOWER(properties.status) IN ('available', 'reserved', 'sold')",
        "properties.property_type = 'Land'",
        'properties.show_in_portfolio = 1',
    ];
    $params = [];

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(properties.title LIKE :search OR properties.location LIKE :search OR properties.estate_name LIKE :search)';
        $params['search'] = '%' . $search . '%';
    }

    $location = trim((string) ($filters['location'] ?? ''));
    if ($location !== '') {
        $where[] = 'properties.location = :location';
        $params['location'] = $location;
    }

    $minPrice = single_buyer_money($filters['min_price'] ?? null);
    if ($minPrice !== null) {
        $where[] = 'properties.price >= :min_price';
        $params['min_price'] = $minPrice;
    }

    $maxPrice = single_buyer_money($filters['max_price'] ?? null);
    if ($maxPrice !== null) {
        $where[] = 'properties.price <= :max_price';
        $params['max_price'] = $maxPrice;
    }

    $size = trim((string) ($filters['size'] ?? ''));
    if ($size !== '') {
        $where[] = 'properties.size LIKE :size';
        $params['size'] = '%' . $size . '%';
    }

    $sort = (string) ($filters['sort'] ?? 'newest');
    $orderBy = match ($sort) {
        'price_asc' => 'properties.price ASC, properties.created_at DESC',
        'price_desc' => 'properties.price DESC, properties.created_at DESC',
        default => 'properties.created_at DESC, properties.id DESC',
    };

    $whereSql = implode(' AND ', $where);
    $countStatement = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE {$whereSql}");
    $countStatement->execute($params);
    $total = (int) $countStatement->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $statement = $pdo->prepare(
        "SELECT properties.*
         FROM properties
         WHERE {$whereSql}
         ORDER BY {$orderBy}
         LIMIT {$perPage} OFFSET {$offset}"
    );
    $statement->execute($params);

    return [
        'lands' => $statement->fetchAll(),
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'pages' => $pages,
    ];
}

function single_buyer_turnkey_locations(PDO $pdo): array
{
    single_buyer_release_expired_reservations($pdo);

    $statement = $pdo->query(
        "SELECT DISTINCT location
         FROM properties
         WHERE status IN ('Available', 'Reserved')
           AND property_type = 'Land'
           AND show_in_portfolio = 1
           AND location <> ''
         ORDER BY location ASC"
    );

    return array_map(static fn(array $row): string => (string) $row['location'], $statement->fetchAll());
}

function single_buyer_get_turnkey_land(PDO $pdo, int $propertyId): ?array
{
    single_buyer_release_expired_reservations($pdo);

    $statement = $pdo->prepare(
        "SELECT properties.*
         FROM properties
         WHERE properties.id = :id
           AND properties.property_type = 'Land'
           AND properties.show_in_portfolio = 1
         LIMIT 1"
    );
    $statement->execute(['id' => $propertyId]);
    $property = $statement->fetch();

    return $property ?: null;
}

function single_buyer_turnkey_request_can_continue_design(array $request): bool
{
    if ((string) ($request['request_type'] ?? '') !== 'turnkey_existing_land') {
        return false;
    }

    if ((int) ($request['selected_property_id'] ?? 0) <= 0) {
        return false;
    }

    if (in_array((string) ($request['status'] ?? ''), array_merge(['completed'], single_buyer_rejected_reservation_statuses()), true)) {
        return false;
    }

    if (single_buyer_request_reservation_is_closed($request)) {
        return false;
    }

    return true;
}

function single_buyer_latest_active_turnkey_request_for_property(PDO $pdo, int $buyerId, int $propertyId): ?array
{
    $statement = $pdo->prepare(
        "SELECT single_buyer_requests.*, properties.title AS selected_property_title, properties.location AS selected_property_location,
                properties.estate_name AS selected_property_estate, properties.price AS selected_property_price,
                properties.size AS selected_property_size, properties.status AS selected_property_status,
                properties.featured_image AS selected_property_image,
                properties.reservation_enabled AS selected_property_reservation_enabled,
                properties.reservation_duration_value AS selected_property_reservation_duration_value,
                properties.reservation_duration_unit AS selected_property_reservation_duration_unit,
                properties.reservation_expires_at AS selected_property_reservation_expires_at,
                properties.reserved_by_buyer_id AS selected_property_reserved_by_buyer_id,
                properties.reserved_request_id AS selected_property_reserved_request_id,
                turnkey_designs.title AS selected_design_title
         FROM single_buyer_requests
         LEFT JOIN properties ON properties.id = single_buyer_requests.selected_property_id
         LEFT JOIN turnkey_designs ON turnkey_designs.id = single_buyer_requests.selected_design_id
         WHERE single_buyer_requests.buyer_id = :buyer_id
           AND single_buyer_requests.request_type = 'turnkey_existing_land'
           AND single_buyer_requests.selected_property_id = :property_id
           AND single_buyer_requests.status NOT IN ('completed', 'rejected', 'cancelled', 'payment_rejected', 'reservation_expired')
           AND COALESCE(single_buyer_requests.payment_status, 'pending') <> 'rejected'
           AND COALESCE(single_buyer_requests.full_payment_status, 'pending') <> 'rejected'
         ORDER BY single_buyer_requests.created_at DESC, single_buyer_requests.id DESC
         LIMIT 1"
    );
    $statement->execute([
        'buyer_id' => $buyerId,
        'property_id' => $propertyId,
    ]);
    $request = $statement->fetch();

    return $request ?: null;
}

function single_buyer_reservation_turnkey_request(PDO $pdo, array $property, int $buyerId): ?array
{
    $propertyId = (int) ($property['id'] ?? 0);
    if ($propertyId <= 0 || (int) ($property['reserved_by_buyer_id'] ?? 0) !== $buyerId) {
        return null;
    }

    $reservedRequestId = (int) ($property['reserved_request_id'] ?? 0);
    if ($reservedRequestId > 0) {
        $request = single_buyer_get_request($pdo, $reservedRequestId, $buyerId);
        if ($request
            && (int) ($request['selected_property_id'] ?? 0) === $propertyId
            && single_buyer_turnkey_request_can_continue_design($request)
        ) {
            return $request;
        }
    }

    $request = single_buyer_latest_active_turnkey_request_for_property($pdo, $buyerId, $propertyId);
    if ($request && single_buyer_turnkey_request_can_continue_design($request)) {
        return $request;
    }

    return null;
}

function single_buyer_turnkey_property_action(PDO $pdo, array $property, int $buyerId): array
{
    single_buyer_cleanup_invalid_reservations_for_buyer($pdo, $buyerId);
    if (strtolower((string) ($property['status'] ?? '')) === 'reserved'
        && (int) ($property['reserved_by_buyer_id'] ?? 0) === $buyerId
    ) {
        $freshProperty = single_buyer_get_property_for_reservation($pdo, (int) ($property['id'] ?? 0));
        if ($freshProperty) {
            $property = $freshProperty;
        }
    }

    $status = (string) ($property['status'] ?? 'Available');
    $statusKey = strtolower($status);
    $displayStatus = match ($statusKey) {
        'reserved' => 'Reserved',
        'sold' => 'Sold',
        'available' => 'Available',
        default => $status,
    };

    if ($statusKey === 'reserved') {
        $request = single_buyer_reservation_turnkey_request($pdo, $property, $buyerId);
        if ($request) {
            return [
                'badge_label' => 'Reserved for You',
                'badge_class' => 'text-bg-info',
                'button_label' => 'Continue Turnkey Setup',
                'button_type' => 'link',
                'button_url' => app_url('single_buyer/turnkey_select_design.php?id=' . (int) $request['id']),
                'request_id' => (int) $request['id'],
            ];
        }

        return [
            'badge_label' => 'Reserved',
            'badge_class' => property_status_badge_class('Reserved'),
            'button_label' => 'Join Waitlist',
            'button_type' => 'waitlist',
            'button_url' => null,
            'request_id' => null,
        ];
    }

    if ($statusKey === 'sold') {
        return [
            'badge_label' => 'Sold',
            'badge_class' => property_status_badge_class('Sold'),
            'button_label' => 'Sold',
            'button_type' => 'disabled',
            'button_url' => null,
            'request_id' => null,
        ];
    }

    if ($statusKey === 'available') {
        return [
            'badge_label' => 'Available',
            'badge_class' => property_status_badge_class('Available'),
            'button_label' => 'Select This Land',
            'button_type' => 'start',
            'button_url' => null,
            'request_id' => null,
        ];
    }

    return [
        'badge_label' => $displayStatus,
        'badge_class' => property_status_badge_class($displayStatus),
        'button_label' => 'Unavailable',
        'button_type' => 'disabled',
        'button_url' => null,
        'request_id' => null,
    ];
}

function single_buyer_start_turnkey_existing_land(PDO $pdo, int $buyerId, int $propertyId, array &$errors, string $paymentPlan = 'staged'): int
{
    single_buyer_cleanup_invalid_reservations_for_buyer($pdo, $buyerId);
    $property = single_buyer_get_turnkey_land($pdo, $propertyId);

    if (!$property) {
        $errors[] = 'This land could not be found.';
        return 0;
    }

    if ((string) ($property['property_type'] ?? '') !== 'Land') {
        $errors[] = 'This property is not listed as land.';
        return 0;
    }

    $statusKey = strtolower((string) ($property['status'] ?? ''));
    if ($statusKey === 'sold') {
        $errors[] = 'This land has already been sold.';
        return 0;
    }

    if ($statusKey === 'reserved') {
        $request = single_buyer_reservation_turnkey_request($pdo, $property, $buyerId);
        if ($request) {
            return (int) $request['id'];
        }

        if ((int) ($property['reserved_by_buyer_id'] ?? 0) === $buyerId) {
            $errors[] = 'This land is already reserved on your account. Contact HIG if you want to convert the reservation to a turnkey project.';
        } else {
            $errors[] = 'This land is currently reserved. You can join the waitlist/register interest.';
        }
        return 0;
    }

    if ($statusKey !== 'available') {
        $errors[] = 'This land is not available for turnkey setup right now.';
        return 0;
    }

    $data = [
        'request_type' => 'turnkey_existing_land',
        'title' => 'Turnkey Project - ' . (string) $property['title'],
        'preferred_location' => (string) $property['location'],
        'budget' => number_format((float) $property['price'], 2, '.', ''),
        'land_size' => !empty($property['size']) ? (string) $property['size'] : null,
        'property_type' => null,
        'selected_property_id' => (int) $property['id'],
        'selected_design_id' => null,
        'description' => !empty($property['description']) ? (string) $property['description'] : null,
        'consultation_fee_status' => 'not_required',
        'status' => 'payment_pending',
        'payment_status' => 'pending',
        'payment_plan' => single_buyer_normalize_payment_plan($paymentPlan),
        'full_payment_status' => single_buyer_normalize_payment_plan($paymentPlan) === 'full' ? 'pending' : 'not_required',
    ];

    $pdo->beginTransaction();
    try {
        $requestId = single_buyer_create_request($pdo, $buyerId, $data);
        if ($requestId <= 0) {
            $pdo->rollBack();
            $existingRequest = single_buyer_latest_active_turnkey_request_for_property($pdo, $buyerId, $propertyId);
            return $existingRequest ? (int) $existingRequest['id'] : 0;
        }

        if (!single_buyer_reserve_property_for_request($pdo, $property, $buyerId, $requestId)) {
            $pdo->rollBack();
            $errors[] = 'This land was just reserved by another buyer. You can join the waitlist/register interest.';
            return 0;
        }

        notify_all_admins($pdo, 'Turnkey land selected', 'A buyer selected HIG available land for a turnkey project.', 'info', 'single_buyer_request', $requestId);
        single_buyer_log_activity($pdo, $buyerId, $requestId, 'turnkey_land_reserved', 'You selected and reserved land for your turnkey project.');
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return $requestId;
}

function single_buyer_portfolio_lands(PDO $pdo, array $filters = []): array
{
    single_buyer_release_expired_reservations($pdo);

    $where = [
        "LOWER(properties.status) IN ('available', 'reserved', 'sold')",
        "properties.property_type IN ('Land', 'Plot')",
        'properties.show_in_portfolio = 1',
    ];
    $params = [];

    $search = trim((string) ($filters['search'] ?? ''));
    if ($search !== '') {
        $where[] = '(properties.title LIKE :search OR properties.location LIKE :search OR properties.estate_name LIKE :search)';
        $params['search'] = '%' . $search . '%';
    }

    $location = trim((string) ($filters['location'] ?? ''));
    if ($location !== '') {
        $where[] = 'properties.location = :location';
        $params['location'] = $location;
    }

    $minPrice = single_buyer_money($filters['min_price'] ?? null);
    if ($minPrice !== null) {
        $where[] = 'properties.price >= :min_price';
        $params['min_price'] = $minPrice;
    }

    $maxPrice = single_buyer_money($filters['max_price'] ?? null);
    if ($maxPrice !== null) {
        $where[] = 'properties.price <= :max_price';
        $params['max_price'] = $maxPrice;
    }

    $size = trim((string) ($filters['size'] ?? ''));
    if ($size !== '') {
        $where[] = 'properties.size LIKE :size';
        $params['size'] = '%' . $size . '%';
    }

    $statement = $pdo->prepare(
        'SELECT properties.*
         FROM properties
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY properties.created_at DESC'
    );
    $statement->execute($params);

    return $statement->fetchAll();
}

function single_buyer_latest_active_portfolio_request_for_property(PDO $pdo, int $buyerId, int $propertyId): ?array
{
    $statement = $pdo->prepare(
        "SELECT single_buyer_requests.*, properties.title AS selected_property_title, properties.location AS selected_property_location,
                properties.estate_name AS selected_property_estate, properties.price AS selected_property_price,
                properties.size AS selected_property_size, properties.status AS selected_property_status,
                properties.featured_image AS selected_property_image,
                properties.reservation_enabled AS selected_property_reservation_enabled,
                properties.reservation_duration_value AS selected_property_reservation_duration_value,
                properties.reservation_duration_unit AS selected_property_reservation_duration_unit,
                properties.reservation_expires_at AS selected_property_reservation_expires_at,
                properties.reserved_by_buyer_id AS selected_property_reserved_by_buyer_id,
                properties.reserved_request_id AS selected_property_reserved_request_id
         FROM single_buyer_requests
         LEFT JOIN properties ON properties.id = single_buyer_requests.selected_property_id
         WHERE single_buyer_requests.buyer_id = :buyer_id
           AND single_buyer_requests.request_type = 'portfolio_investment'
           AND single_buyer_requests.selected_property_id = :property_id
           AND single_buyer_requests.status NOT IN ('completed', 'rejected', 'cancelled', 'payment_rejected', 'reservation_expired')
           AND COALESCE(single_buyer_requests.payment_status, 'pending') <> 'confirmed'
           AND COALESCE(single_buyer_requests.payment_status, 'pending') <> 'rejected'
           AND COALESCE(single_buyer_requests.full_payment_status, 'pending') <> 'rejected'
         ORDER BY single_buyer_requests.created_at DESC, single_buyer_requests.id DESC
         LIMIT 1"
    );
    $statement->execute([
        'buyer_id' => $buyerId,
        'property_id' => $propertyId,
    ]);
    $request = $statement->fetch();

    return $request ?: null;
}

function single_buyer_reservation_payment_request(PDO $pdo, array $property, int $buyerId): ?array
{
    $propertyId = (int) ($property['id'] ?? 0);
    if ($propertyId <= 0 || (int) ($property['reserved_by_buyer_id'] ?? 0) !== $buyerId) {
        return null;
    }

    $reservedRequestId = (int) ($property['reserved_request_id'] ?? 0);
    if ($reservedRequestId > 0) {
        $request = single_buyer_get_request($pdo, $reservedRequestId, $buyerId);
        if ($request
            && (int) ($request['selected_property_id'] ?? 0) === $propertyId
            && single_buyer_portfolio_request_can_continue_payment($request)
        ) {
            return $request;
        }
    }

    $request = single_buyer_latest_active_portfolio_request_for_property($pdo, $buyerId, $propertyId);
    if ($request && single_buyer_portfolio_request_can_continue_payment($request)) {
        return $request;
    }

    return null;
}

function single_buyer_portfolio_property_action(PDO $pdo, array $property, int $buyerId): array
{
    single_buyer_cleanup_invalid_reservations_for_buyer($pdo, $buyerId);
    if (strtolower((string) ($property['status'] ?? '')) === 'reserved'
        && (int) ($property['reserved_by_buyer_id'] ?? 0) === $buyerId
    ) {
        $freshProperty = single_buyer_get_property_for_reservation($pdo, (int) ($property['id'] ?? 0));
        if ($freshProperty) {
            $property = $freshProperty;
        }
    }

    $status = (string) ($property['status'] ?? 'Available');
    $statusKey = strtolower($status);
    $displayStatus = match ($statusKey) {
        'reserved' => 'Reserved',
        'sold' => 'Sold',
        'available' => 'Available',
        default => $status,
    };

    if ($statusKey === 'reserved') {
        $request = single_buyer_reservation_payment_request($pdo, $property, $buyerId);
        if ($request) {
            return [
                'badge_label' => 'Reserved for You',
                'badge_class' => 'text-bg-info',
                'button_label' => 'Continue Payment',
                'button_type' => 'link',
                'button_url' => app_url('single_buyer/portfolio_payment.php?id=' . (int) $request['id']),
                'request_id' => (int) $request['id'],
            ];
        }

        return [
            'badge_label' => 'Reserved',
            'badge_class' => property_status_badge_class('Reserved'),
            'button_label' => 'Join Waitlist',
            'button_type' => 'waitlist',
            'button_url' => null,
            'request_id' => null,
        ];
    }

    if ($statusKey === 'sold') {
        return [
            'badge_label' => 'Sold',
            'badge_class' => property_status_badge_class('Sold'),
            'button_label' => 'Sold',
            'button_type' => 'disabled',
            'button_url' => null,
            'request_id' => null,
        ];
    }

    if ($statusKey === 'available') {
        return [
            'badge_label' => 'Available',
            'badge_class' => property_status_badge_class('Available'),
            'button_label' => 'Start Investment',
            'button_type' => 'start',
            'button_url' => null,
            'request_id' => null,
        ];
    }

    return [
        'badge_label' => $displayStatus,
        'badge_class' => property_status_badge_class($displayStatus),
        'button_label' => 'Sold',
        'button_type' => 'disabled',
        'button_url' => null,
        'request_id' => null,
    ];
}

function single_buyer_portfolio_locations(PDO $pdo): array
{
    single_buyer_release_expired_reservations($pdo);

    $statement = $pdo->query(
        "SELECT DISTINCT location
         FROM properties
         WHERE status IN ('Available', 'Reserved')
           AND property_type IN ('Land', 'Plot')
           AND show_in_portfolio = 1
           AND location <> ''
         ORDER BY location ASC"
    );

    return array_map(static fn(array $row): string => (string) $row['location'], $statement->fetchAll());
}

function single_buyer_get_portfolio_land(PDO $pdo, int $propertyId, bool $availableOnly = true): ?array
{
    single_buyer_release_expired_reservations($pdo);

    $where = [
        'properties.id = :id',
        "properties.property_type IN ('Land', 'Plot')",
        'properties.show_in_portfolio = 1',
    ];

    if ($availableOnly) {
        $where[] = "properties.status = 'Available'";
    }

    $statement = $pdo->prepare(
        'SELECT properties.*
         FROM properties
         WHERE ' . implode(' AND ', $where) . '
         LIMIT 1'
    );
    $statement->execute(['id' => $propertyId]);
    $property = $statement->fetch();

    return $property ?: null;
}

function single_buyer_start_portfolio_investment(PDO $pdo, int $buyerId, int $propertyId, array &$errors, string $paymentPlan = 'full'): int
{
    $property = single_buyer_get_portfolio_land($pdo, $propertyId, false);

    if (!$property) {
        $errors[] = 'This land is no longer available for portfolio investment.';
        return 0;
    }

    $property = single_buyer_prepare_property_for_reservation($pdo, $propertyId, $buyerId, $errors);
    if (!$property) {
        return 0;
    }

    $data = [
        'request_type' => 'portfolio_investment',
        'title' => 'Portfolio Investment - ' . (string) $property['title'],
        'preferred_location' => (string) $property['location'],
        'budget' => number_format((float) $property['price'], 2, '.', ''),
        'land_size' => !empty($property['size']) ? (string) $property['size'] : null,
        'property_type' => (string) ($property['property_type'] ?? 'Land'),
        'selected_property_id' => (int) $property['id'],
        'selected_design_id' => null,
        'description' => !empty($property['description']) ? (string) $property['description'] : null,
        'consultation_fee_status' => 'not_required',
        'status' => 'payment_pending',
        'payment_status' => 'pending',
        'payment_plan' => 'full',
        'full_payment_status' => 'pending',
        'full_payment_amount' => number_format((float) $property['price'], 2, '.', ''),
    ];

    $pdo->beginTransaction();
    try {
        $requestId = single_buyer_create_request($pdo, $buyerId, $data);
        if ($requestId <= 0) {
            $pdo->rollBack();
            return 0;
        }

        if (!single_buyer_reserve_property_for_request($pdo, $property, $buyerId, $requestId)) {
            $pdo->rollBack();
            $errors[] = 'This property was just reserved by another buyer. You can join the waitlist/register interest.';
            return 0;
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return $requestId;
}

function single_buyer_submit_portfolio_payment(PDO $pdo, array $request, array $file, array &$errors, string $paymentNote = ''): bool
{
    if ((string) ($request['request_type'] ?? '') !== 'portfolio_investment') {
        $errors[] = 'This request is not a portfolio investment.';
        return false;
    }

    return single_buyer_submit_full_payment($pdo, $request, $file, $errors, $paymentNote);

    $requestId = (int) $request['id'];
    $buyerId = (int) $request['buyer_id'];
    $paymentStatus = single_buyer_payment_status($request);

    if (single_buyer_request_is_inactive($request)) {
        $errors[] = 'This request is no longer active.';
        return false;
    }

    if ($paymentStatus !== 'rejected' && (in_array($paymentStatus, ['submitted', 'confirmed'], true)
        || in_array((string) ($request['status'] ?? ''), ['payment_submitted', 'payment_confirmed', 'documentation', 'allocation', 'completed'], true)
    )) {
        $errors[] = $paymentStatus === 'submitted' ? 'Your payment proof has already been submitted.' : 'This payment has already been confirmed.';
        return false;
    }

    if (!empty($request['selected_property_id'])
        && (
            strtolower((string) ($request['selected_property_status'] ?? '')) === 'sold'
            || (
                (int) ($request['selected_property_reserved_request_id'] ?? 0) > 0
                    ? (int) ($request['selected_property_reserved_request_id'] ?? 0) !== $requestId
                    : strtolower((string) ($request['selected_property_status'] ?? '')) !== 'reserved'
            )
            || (
                (int) ($request['selected_property_reserved_by_buyer_id'] ?? 0) > 0
                && (int) ($request['selected_property_reserved_by_buyer_id'] ?? 0) !== $buyerId
            )
        )
    ) {
        $errors[] = 'Your reservation has expired.';
        return false;
    }

    if (!empty($request['selected_property_id'])
        && (int) ($request['selected_property_reservation_enabled'] ?? 1) === 1
        && !empty($request['selected_property_reservation_expires_at'])
        && strtotime((string) $request['selected_property_reservation_expires_at']) < time()
        && (int) ($request['selected_property_reserved_by_buyer_id'] ?? 0) === $buyerId
        && (int) ($request['selected_property_reserved_request_id'] ?? 0) === $requestId
    ) {
        $errors[] = 'Your reservation has expired.';
        return false;
    }

    if (single_buyer_recent_document_exists($pdo, $buyerId, $requestId, 'portfolio_payment_proof')) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        return false;
    }

    $documentId = single_buyer_upload_document($pdo, $buyerId, $requestId, 'portfolio_payment_proof', $file, $errors);

    if ($documentId === null || $errors !== []) {
        return false;
    }

    $statement = $pdo->prepare(
        "UPDATE single_buyer_requests
         SET status = 'payment_submitted',
             payment_status = 'submitted'
         WHERE id = :id AND buyer_id = :buyer_id AND request_type = 'portfolio_investment'"
    );
    $statement->execute([
        'id' => $requestId,
        'buyer_id' => $buyerId,
    ]);

    single_buyer_update_project_stages($pdo, $requestId, 'portfolio_investment', 'portfolio_payment_submitted');
    single_buyer_log_activity($pdo, $buyerId, $requestId, 'portfolio_payment_submitted', 'You uploaded payment proof for your portfolio investment.');
    $paymentNote = trim($paymentNote);
    if ($paymentNote !== '') {
        single_buyer_add_note($pdo, $requestId, null, 'Buyer payment note/reference: ' . $paymentNote);
    }
    notify_all_admins($pdo, 'Portfolio payment submitted', 'A buyer uploaded payment proof for ' . (string) $request['title'] . '.', 'info', 'single_buyer_request', $requestId);

    return true;
}

function single_buyer_latest_full_payment_proof(array $documents): ?array
{
    foreach ($documents as $document) {
        if (($document['document_type'] ?? '') === 'full_payment_proof') {
            return $document;
        }
    }

    return null;
}

function single_buyer_submit_full_payment(PDO $pdo, array $request, array $file, array &$errors, string $paymentNote = ''): bool
{
    if (!single_buyer_request_uses_full_payment($request)) {
        $errors[] = 'This request is set to Pay in Stages.';
        return false;
    }

    $requestId = (int) $request['id'];
    $buyerId = (int) $request['buyer_id'];
    $status = (string) ($request['full_payment_status'] ?? 'pending');
    $amount = (float) ($request['full_payment_amount'] ?? 0);

    if (single_buyer_request_is_inactive($request)) {
        $errors[] = 'This request is no longer active.';
        return false;
    }

    if ($amount <= 0 && (string) ($request['request_type'] ?? '') !== 'portfolio_investment') {
        $errors[] = 'HIG has not set the full payment amount yet.';
        return false;
    }

    if ($status === 'payment_confirmed') {
        $errors[] = 'This payment has already been confirmed.';
        return false;
    }

    if ((string) ($request['request_type'] ?? '') !== 'portfolio_investment' && !in_array($status, ['quote_sent', 'rejected'], true)) {
        $errors[] = 'HIG has not sent the full payment quote yet.';
        return false;
    }

    if ($status === 'payment_submitted' || single_buyer_recent_document_exists($pdo, $buyerId, $requestId, 'full_payment_proof')) {
        $errors[] = 'Your full payment proof has already been submitted.';
        return false;
    }

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Please upload your payment proof.';
        return false;
    }

    $documentId = single_buyer_upload_document($pdo, $buyerId, $requestId, 'full_payment_proof', $file, $errors);
    if ($documentId === null || $errors !== []) {
        return false;
    }

    $statement = $pdo->prepare(
        "UPDATE single_buyer_requests
         SET full_payment_status = 'payment_submitted',
             status = CASE WHEN request_type = 'portfolio_investment' THEN 'payment_submitted' ELSE status END,
             payment_status = CASE WHEN request_type = 'portfolio_investment' THEN 'submitted' ELSE payment_status END
         WHERE id = :id
           AND buyer_id = :buyer_id
           AND (payment_plan = 'full' OR request_type = 'portfolio_investment')"
    );
    $statement->execute([
        'id' => $requestId,
        'buyer_id' => $buyerId,
    ]);

    $paymentNote = trim($paymentNote);
    if ($paymentNote !== '') {
        single_buyer_add_note($pdo, $requestId, null, 'Buyer full payment note/reference: ' . $paymentNote);
    }
    single_buyer_log_activity($pdo, $buyerId, $requestId, 'full_payment_submitted', 'You uploaded full payment proof for your request.');
    notify_all_admins($pdo, 'Full payment submitted', 'A buyer uploaded full payment proof for ' . (string) $request['title'] . '.', 'info', 'single_buyer_request', $requestId);

    return true;
}

function single_buyer_disable_stage_payments_for_full_payment(PDO $pdo, int $requestId): void
{
    $statement = $pdo->prepare(
        "UPDATE turnkey_project_stages
         SET payment_required = 0,
             stage_amount = 0,
             stage_payment_description = NULL,
             payment_note = NULL,
             stage_payment_status = 'not_required'
         WHERE request_id = :request_id
           AND status <> 'archived'"
    );
    $statement->execute(['request_id' => $requestId]);
}

function single_buyer_confirm_full_payment(PDO $pdo, array $request): bool
{
    if (!single_buyer_request_uses_full_payment($request) || (string) ($request['full_payment_status'] ?? '') !== 'payment_submitted') {
        return false;
    }

    $requestId = (int) $request['id'];
    $status = (string) ($request['request_type'] ?? '') === 'portfolio_investment' ? 'documentation' : 'in_progress';

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            "UPDATE single_buyer_requests
             SET full_payment_status = 'payment_confirmed',
                 status = :status,
                 payment_status = CASE WHEN request_type = 'portfolio_investment' THEN 'confirmed' ELSE payment_status END
             WHERE id = :id
               AND (payment_plan = 'full' OR request_type = 'portfolio_investment')"
        );
        $statement->execute([
            'status' => $status,
            'id' => $requestId,
        ]);

        if ((string) ($request['request_type'] ?? '') === 'portfolio_investment' && !empty($request['selected_property_id'])) {
            $property = single_buyer_get_property_for_reservation($pdo, (int) $request['selected_property_id']);
            if ($property && (string) ($property['status'] ?? '') === 'Available') {
                single_buyer_reserve_property_for_request($pdo, $property, (int) $request['buyer_id'], $requestId);
            }
        }

        single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'full_payment_confirmed', 'HIG has confirmed your full payment.');
    create_notification($pdo, 'buyer', (int) $request['buyer_id'], 'Full payment confirmed', 'HIG has confirmed your full payment. Your project can continue without stage payment requests.', 'success', 'single_buyer_request', $requestId);

    return true;
}

function single_buyer_reject_full_payment(PDO $pdo, array $request, string $reason): bool
{
    if (!single_buyer_request_uses_full_payment($request) || (string) ($request['full_payment_status'] ?? '') !== 'payment_submitted') {
        return false;
    }

    $reason = trim($reason);
    $requestId = (int) $request['id'];

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            "UPDATE single_buyer_requests
             SET status = 'rejected',
                 payment_status = 'rejected',
                 full_payment_status = 'rejected'
             WHERE id = :id
               AND (payment_plan = 'full' OR request_type = 'portfolio_investment')"
        );
        $statement->execute(['id' => $requestId]);

        $stageStatement = $pdo->prepare(
            "UPDATE turnkey_project_stages
             SET stage_payment_status = 'rejected'
             WHERE request_id = :request_id
               AND stage_payment_status IN ('pending', 'payment_submitted')"
        );
        $stageStatement->execute(['request_id' => $requestId]);

        if ($reason !== '') {
            single_buyer_add_note($pdo, $requestId, null, 'Full payment rejection reason: ' . $reason);
        }
        single_buyer_release_rejected_request_reservation($pdo, $requestId);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $message = 'HIG could not approve your full payment proof. This request could not continue.';
    if ($reason !== '') {
        $message .= ' Reason: ' . $reason;
    }
    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'full_payment_rejected', $message);
    create_notification($pdo, 'buyer', (int) $request['buyer_id'], 'Request not approved', $message, 'danger', 'single_buyer_request', $requestId);

    return true;
}

function single_buyer_latest_portfolio_payment_proof(array $documents): ?array
{
    foreach ($documents as $document) {
        if (($document['document_type'] ?? '') === 'portfolio_payment_proof') {
            return $document;
        }
    }

    return null;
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

function single_buyer_get_documents(PDO $pdo, int $requestId, ?int $buyerId = null): array
{
    $where = 'request_id = :request_id';
    $params = ['request_id' => $requestId];

    if ($buyerId !== null) {
        $where .= ' AND buyer_id = :buyer_id';
        $params['buyer_id'] = $buyerId;
    }

    $statement = $pdo->prepare("SELECT * FROM buyer_project_documents WHERE {$where} ORDER BY created_at DESC");
    $statement->execute($params);

    return $statement->fetchAll();
}

function single_buyer_get_agreement(PDO $pdo, int $requestId, ?int $buyerId = null): ?array
{
    $where = 'request_id = :request_id';
    $params = ['request_id' => $requestId];

    if ($buyerId !== null) {
        $where .= ' AND buyer_id = :buyer_id';
        $params['buyer_id'] = $buyerId;
    }

    $statement = $pdo->prepare("SELECT * FROM turnkey_agreements WHERE {$where} LIMIT 1");
    $statement->execute($params);
    $agreement = $statement->fetch();

    return $agreement ?: null;
}

function single_buyer_agreement_upload(array $file, array $allowedExtensions, string $prefix, array &$errors): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Please upload the agreement document.';
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $errors[] = 'The agreement file could not be uploaded. Please try again.';
        return null;
    }

    if ((int) ($file['size'] ?? 0) > TURNKEY_AGREEMENT_MAX_UPLOAD_BYTES) {
        $errors[] = 'Agreement files must be 10MB or less.';
        return null;
    }

    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true)) {
        $errors[] = 'This agreement file type is not allowed.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file((string) $file['tmp_name']) ?: '';
    $detectedExtension = TURNKEY_AGREEMENT_ALLOWED_MIME_TYPES[$mimeType] ?? null;

    if ($detectedExtension === null) {
        $errors[] = 'This agreement file type is not allowed.';
        return null;
    }

    if ($extension === 'jpeg') {
        $extension = 'jpg';
    }

    if ($detectedExtension !== $extension && !($extension === 'docx' && in_array($detectedExtension, ['docx'], true))) {
        $errors[] = 'The agreement file extension does not match the file content.';
        return null;
    }

    if (!is_dir(TURNKEY_AGREEMENT_UPLOAD_DIR) && !mkdir(TURNKEY_AGREEMENT_UPLOAD_DIR, 0755, true) && !is_dir(TURNKEY_AGREEMENT_UPLOAD_DIR)) {
        $errors[] = 'Agreement upload folder is not available.';
        return null;
    }

    $safePrefix = preg_replace('/[^a-z0-9_]+/i', '_', $prefix) ?: 'agreement';
    $fileName = strtolower($safePrefix) . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = TURNKEY_AGREEMENT_UPLOAD_DIR . '/' . $fileName;

    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        $errors[] = 'The agreement file could not be saved. Please try again.';
        return null;
    }

    return TURNKEY_AGREEMENT_UPLOAD_PATH . '/' . $fileName;
}

function single_buyer_save_admin_agreement(PDO $pdo, array $request, int $adminId, string $title, string $scopeSummary, string $duration, string $note, array $file, array &$errors): bool
{
    if (!single_buyer_requires_agreement($request)) {
        $errors[] = 'This request does not require a contract agreement.';
        return false;
    }

    if (!single_buyer_consultation_ready_for_agreement($request)) {
        $errors[] = 'Confirm the consultation payment before uploading the agreement.';
        return false;
    }

    $title = trim($title);
    $scopeSummary = trim($scopeSummary);
    $duration = trim($duration);
    $note = trim($note);

    if ($title === '') {
        $errors[] = 'Enter the agreement title.';
    }

    if ($errors !== []) {
        return false;
    }

    $filePath = single_buyer_agreement_upload($file, TURNKEY_AGREEMENT_ADMIN_EXTENSIONS, 'admin_agreement_' . (int) $request['id'], $errors);
    if ($errors !== [] || $filePath === null) {
        return false;
    }

    $statement = $pdo->prepare(
        "INSERT INTO turnkey_agreements (
            request_id, buyer_id, admin_id, agreement_title, agreement_note, scope_summary, project_duration,
            admin_file_path, signed_file_path, status, rejection_reason, uploaded_at, signed_uploaded_at, confirmed_at
         )
         VALUES (
            :request_id, :buyer_id, :admin_id, :agreement_title, :agreement_note, :scope_summary, :project_duration,
            :admin_file_path, NULL, 'awaiting_buyer_signature', NULL, NOW(), NULL, NULL
         )
         ON DUPLICATE KEY UPDATE
            admin_id = VALUES(admin_id),
            agreement_title = VALUES(agreement_title),
            agreement_note = VALUES(agreement_note),
            scope_summary = VALUES(scope_summary),
            project_duration = VALUES(project_duration),
            admin_file_path = VALUES(admin_file_path),
            signed_file_path = NULL,
            status = 'awaiting_buyer_signature',
            rejection_reason = NULL,
            uploaded_at = NOW(),
            signed_uploaded_at = NULL,
            confirmed_at = NULL"
    );
    $statement->execute([
        'request_id' => (int) $request['id'],
        'buyer_id' => (int) $request['buyer_id'],
        'admin_id' => $adminId > 0 ? $adminId : null,
        'agreement_title' => substr($title, 0, 190),
        'agreement_note' => $note !== '' ? $note : null,
        'scope_summary' => $scopeSummary !== '' ? $scopeSummary : null,
        'project_duration' => $duration !== '' ? substr($duration, 0, 100) : null,
        'admin_file_path' => $filePath,
    ]);

    single_buyer_log_activity($pdo, (int) $request['buyer_id'], (int) $request['id'], 'agreement_uploaded', 'HIG uploaded your contract agreement.');
    create_notification($pdo, 'buyer', (int) $request['buyer_id'], 'Contract agreement ready', 'Your contract agreement is ready. Download, sign, and upload the signed copy.', 'warning', 'single_buyer_request', (int) $request['id']);

    return true;
}

function single_buyer_submit_signed_agreement(PDO $pdo, array $request, array $file, array &$errors): bool
{
    $requestId = (int) $request['id'];
    $buyerId = (int) $request['buyer_id'];
    $agreement = single_buyer_get_agreement($pdo, $requestId, $buyerId);
    $status = (string) ($agreement['status'] ?? '');

    if (!single_buyer_requires_agreement($request)) {
        $errors[] = 'This request does not require a contract agreement.';
        return false;
    }

    if (!$agreement || !in_array($status, ['awaiting_buyer_signature', 'rejected'], true)) {
        $errors[] = 'The agreement is not ready for signed copy upload.';
        return false;
    }

    $filePath = single_buyer_agreement_upload($file, TURNKEY_AGREEMENT_BUYER_EXTENSIONS, 'signed_agreement_' . $requestId, $errors);
    if ($errors !== [] || $filePath === null) {
        return false;
    }

    $statement = $pdo->prepare(
        "UPDATE turnkey_agreements
         SET signed_file_path = :signed_file_path,
             status = 'signed_submitted',
             rejection_reason = NULL,
             signed_uploaded_at = NOW(),
             confirmed_at = NULL
         WHERE request_id = :request_id
           AND buyer_id = :buyer_id
           AND status IN ('awaiting_buyer_signature', 'rejected')"
    );
    $statement->execute([
        'signed_file_path' => $filePath,
        'request_id' => $requestId,
        'buyer_id' => $buyerId,
    ]);

    single_buyer_log_activity($pdo, $buyerId, $requestId, 'agreement_signed_submitted', 'You uploaded your signed agreement.');
    notify_all_admins($pdo, 'Signed agreement submitted', 'A buyer uploaded a signed agreement for ' . (string) $request['title'] . '.', 'info', 'single_buyer_request', $requestId);

    return $statement->rowCount() > 0;
}

function single_buyer_confirm_agreement(PDO $pdo, array $request, int $adminId): bool
{
    $requestId = (int) $request['id'];

    $statement = $pdo->prepare(
        "UPDATE turnkey_agreements
         SET admin_id = :admin_id,
             status = 'confirmed',
             rejection_reason = NULL,
             confirmed_at = NOW()
         WHERE request_id = :request_id
           AND status = 'signed_submitted'
           AND signed_file_path IS NOT NULL"
    );
    $statement->execute([
        'admin_id' => $adminId > 0 ? $adminId : null,
        'request_id' => $requestId,
    ]);

    if ($statement->rowCount() <= 0) {
        return false;
    }

    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'agreement_confirmed', 'HIG confirmed your signed agreement.');
    create_notification($pdo, 'buyer', (int) $request['buyer_id'], 'Agreement confirmed', 'HIG has confirmed your signed agreement. Your project can continue.', 'success', 'single_buyer_request', $requestId);
    single_buyer_update_project_stages($pdo, $requestId, (string) $request['request_type'], 'consultation_paid');

    return true;
}

function single_buyer_reject_agreement(PDO $pdo, array $request, int $adminId, string $reason, array &$errors): bool
{
    $reason = trim($reason);
    if ($reason === '') {
        $errors[] = 'Enter a rejection reason.';
        return false;
    }

    $requestId = (int) $request['id'];
    $statement = $pdo->prepare(
        "UPDATE turnkey_agreements
         SET admin_id = :admin_id,
             status = 'rejected',
             rejection_reason = :rejection_reason,
             confirmed_at = NULL
         WHERE request_id = :request_id
           AND status = 'signed_submitted'"
    );
    $statement->execute([
        'admin_id' => $adminId > 0 ? $adminId : null,
        'rejection_reason' => $reason,
        'request_id' => $requestId,
    ]);

    if ($statement->rowCount() <= 0) {
        $errors[] = 'The signed agreement is not ready for rejection.';
        return false;
    }

    $message = 'HIG needs a corrected signed agreement. Reason: ' . $reason;
    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'agreement_rejected', $message);
    create_notification($pdo, 'buyer', (int) $request['buyer_id'], 'Agreement needs correction', $message, 'danger', 'single_buyer_request', $requestId);

    return true;
}

function single_buyer_upload_government_approval_file(array $file, array &$errors): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $errors[] = 'The approval document could not be uploaded.';
        return null;
    }

    if ((int) ($file['size'] ?? 0) > SINGLE_BUYER_MAX_UPLOAD_BYTES) {
        $errors[] = 'The approval document must be 5MB or less.';
        return null;
    }

    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, SINGLE_BUYER_ALLOWED_EXTENSIONS, true)) {
        $errors[] = 'Only PDF, JPG, JPEG, PNG, and WEBP approval documents are allowed.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file((string) $file['tmp_name']) ?: '';
    if (!isset(SINGLE_BUYER_ALLOWED_MIME_TYPES[$mimeType])) {
        $errors[] = 'The approval document type is not allowed. Please upload a PDF or image.';
        return null;
    }

    if (!is_dir(PROJECT_APPROVAL_GATE_UPLOAD_DIR) && !mkdir(PROJECT_APPROVAL_GATE_UPLOAD_DIR, 0755, true) && !is_dir(PROJECT_APPROVAL_GATE_UPLOAD_DIR)) {
        $errors[] = 'Approval upload folder is not available.';
        return null;
    }

    $fileName = 'approval_' . bin2hex(random_bytes(12)) . '.' . SINGLE_BUYER_ALLOWED_MIME_TYPES[$mimeType];
    $destination = PROJECT_APPROVAL_GATE_UPLOAD_DIR . '/' . $fileName;

    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        $errors[] = 'The approval document could not be saved.';
        return null;
    }

    return PROJECT_APPROVAL_GATE_UPLOAD_PATH . '/' . $fileName;
}

function single_buyer_record_government_approval(PDO $pdo, array $request, string $approvalReference, string $approvalDate, string $approvalNote, array $file, array &$errors): bool
{
    if (!single_buyer_requires_government_approval_gate($request)) {
        $errors[] = 'Government approval is not required for this request.';
        return false;
    }

    $requestId = (int) $request['id'];
    $gate = single_buyer_get_government_approval_gate($pdo, $requestId);
    if (!$gate || (string) ($gate['status'] ?? '') === 'approved') {
        $errors[] = $gate ? 'Government approval has already been recorded.' : 'No government approval gate is pending for this request.';
        return false;
    }

    $designStage = single_buyer_get_stage($pdo, $requestId, (int) ($gate['stage_id'] ?? 0));
    if (!$designStage) {
        $designStage = single_buyer_get_stage_by_name($pdo, $requestId, 'Design & Planning');
    }
    if (!$designStage || (string) ($designStage['status'] ?? '') !== 'completed') {
        $errors[] = 'Design & Planning must be completed before recording government approval.';
        return false;
    }

    $approvalTimestamp = trim($approvalDate) !== '' ? strtotime($approvalDate) : time();
    if (!$approvalTimestamp) {
        $errors[] = 'Enter a valid approval date.';
        return false;
    }
    $approvedAt = date('Y-m-d H:i:s', $approvalTimestamp);

    $filePath = single_buyer_upload_government_approval_file($file, $errors);
    if ($errors !== []) {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            "UPDATE project_approval_gates
             SET status = 'approved',
                 approval_reference = :approval_reference,
                 approval_note = :approval_note,
                 approval_file_path = COALESCE(:approval_file_path, approval_file_path),
                 approved_at = :approved_at
             WHERE id = :id AND request_id = :request_id AND status = 'pending'"
        );
        $statement->execute([
            'approval_reference' => $approvalReference !== '' ? $approvalReference : null,
            'approval_note' => $approvalNote !== '' ? $approvalNote : null,
            'approval_file_path' => $filePath,
            'approved_at' => $approvedAt,
            'id' => (int) $gate['id'],
            'request_id' => $requestId,
        ]);

        if ($statement->rowCount() <= 0) {
            $pdo->rollBack();
            $errors[] = 'Government approval could not be recorded.';
            return false;
        }

        if (single_buyer_request_uses_full_payment($request)) {
            single_buyer_disable_stage_payments_for_full_payment($pdo, $requestId);
        }
        single_buyer_activate_next_stage_after_approval($pdo, $requestId, $designStage);

        $construction = single_buyer_get_stage_by_name($pdo, $requestId, 'Construction');
        $nextStatus = $construction && in_array((string) ($construction['status'] ?? ''), ['active', 'pending_payment'], true)
            ? 'in_progress'
            : 'approved';
        $requestStatement = $pdo->prepare(
            "UPDATE single_buyer_requests
             SET status = :status
             WHERE id = :id AND status = 'awaiting_government_approval'"
        );
        $requestStatement->execute([
            'status' => $nextStatus,
            'id' => $requestId,
        ]);

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $message = 'Great news! Your design has received government approval. HIG can now proceed to the construction phase.';
    single_buyer_log_activity($pdo, (int) $request['buyer_id'], $requestId, 'government_approval_received', $message);
    create_notification($pdo, 'buyer', (int) $request['buyer_id'], 'Government approval received', $message, 'success', 'single_buyer_request', $requestId);
    single_buyer_recalculate_stage_progress($pdo, $requestId);

    return true;
}

function single_buyer_upload_document(PDO $pdo, int $buyerId, int $requestId, string $documentType, array $file, array &$errors): ?int
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($documentType === 'consultation_payment_proof' && single_buyer_recent_document_exists($pdo, $buyerId, $requestId, $documentType)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $errors[] = 'One upload could not be saved. Please try again.';
        return null;
    }

    if ((int) ($file['size'] ?? 0) > SINGLE_BUYER_MAX_UPLOAD_BYTES) {
        $errors[] = 'Each file must be 5MB or less.';
        return null;
    }

    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

    if (!in_array($extension, SINGLE_BUYER_ALLOWED_EXTENSIONS, true)) {
        $errors[] = 'Only PDF, JPG, JPEG, PNG, and WEBP files are allowed.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file((string) $file['tmp_name']) ?: '';

    if (!isset(SINGLE_BUYER_ALLOWED_MIME_TYPES[$mimeType])) {
        $errors[] = 'One file type is not allowed. Please upload a PDF or image.';
        return null;
    }

    if (!is_dir(SINGLE_BUYER_UPLOAD_DIR) && !mkdir(SINGLE_BUYER_UPLOAD_DIR, 0755, true) && !is_dir(SINGLE_BUYER_UPLOAD_DIR)) {
        $errors[] = 'Upload folder is not available.';
        return null;
    }

    $fileName = 'sb_' . $buyerId . '_' . $requestId . '_' . bin2hex(random_bytes(12)) . '.' . SINGLE_BUYER_ALLOWED_MIME_TYPES[$mimeType];
    $destination = SINGLE_BUYER_UPLOAD_DIR . '/' . $fileName;

    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        $errors[] = 'One upload could not be saved. Please try again.';
        return null;
    }

    $statement = $pdo->prepare(
        'INSERT INTO buyer_project_documents (request_id, buyer_id, document_type, file_path, uploaded_by)
         VALUES (:request_id, :buyer_id, :document_type, :file_path, :uploaded_by)'
    );
    $statement->execute([
        'request_id' => $requestId,
        'buyer_id' => $buyerId,
        'document_type' => $documentType,
        'file_path' => SINGLE_BUYER_UPLOAD_PATH . '/' . $fileName,
        'uploaded_by' => 'buyer',
    ]);

    return (int) $pdo->lastInsertId();
}

function single_buyer_recent_document_exists(PDO $pdo, int $buyerId, int $requestId, string $documentType, int $minutes = 5): bool
{
    $statement = $pdo->prepare(
        "SELECT id FROM buyer_project_documents
         WHERE buyer_id = :buyer_id
           AND request_id = :request_id
           AND document_type = :document_type
           AND created_at >= (NOW() - INTERVAL {$minutes} MINUTE)
         LIMIT 1"
    );
    $statement->execute([
        'buyer_id' => $buyerId,
        'request_id' => $requestId,
        'document_type' => $documentType,
    ]);

    return (bool) $statement->fetchColumn();
}

function single_buyer_upload_documents(PDO $pdo, int $buyerId, int $requestId, array $documentFields, array &$errors): void
{
    foreach ($documentFields as $field => $documentType) {
        $input = $_FILES[$field] ?? null;

        if (!$input) {
            continue;
        }

        if (is_array($input['name'] ?? null)) {
            foreach ($input['name'] as $index => $name) {
                single_buyer_upload_document($pdo, $buyerId, $requestId, $documentType, [
                    'name' => $name,
                    'type' => $input['type'][$index] ?? '',
                    'tmp_name' => $input['tmp_name'][$index] ?? '',
                    'error' => $input['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $input['size'][$index] ?? 0,
                ], $errors);
            }
            continue;
        }

        single_buyer_upload_document($pdo, $buyerId, $requestId, $documentType, $input, $errors);
    }
}

function single_buyer_stage_update_upload(array $file, array &$errors): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null, null];
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $errors[] = 'The progress file could not be uploaded. Please try again.';
        return [null, null, null];
    }

    if ((int) ($file['size'] ?? 0) > PROJECT_STAGE_UPDATE_MAX_UPLOAD_BYTES) {
        $errors[] = 'Progress files must be 5MB or less.';
        return [null, null, null];
    }

    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

    if (!in_array($extension, PROJECT_STAGE_UPDATE_ALLOWED_EXTENSIONS, true)) {
        $errors[] = 'Only PDF, JPG, JPEG, PNG, and WEBP progress files are allowed.';
        return [null, null, null];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file((string) $file['tmp_name']) ?: '';

    if (!isset(PROJECT_STAGE_UPDATE_ALLOWED_MIME_TYPES[$mimeType])) {
        $errors[] = 'The progress file type is not allowed.';
        return [null, null, null];
    }

    if (!is_dir(PROJECT_STAGE_UPDATE_UPLOAD_DIR) && !mkdir(PROJECT_STAGE_UPDATE_UPLOAD_DIR, 0755, true) && !is_dir(PROJECT_STAGE_UPDATE_UPLOAD_DIR)) {
        $errors[] = 'Progress upload folder is not available.';
        return [null, null, null];
    }

    $fileType = $mimeType === 'application/pdf' ? 'pdf' : 'image';
    $fileName = 'stage_update_' . bin2hex(random_bytes(16)) . '.' . PROJECT_STAGE_UPDATE_ALLOWED_MIME_TYPES[$mimeType];
    $destination = PROJECT_STAGE_UPDATE_UPLOAD_DIR . '/' . $fileName;

    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        $errors[] = 'The progress file could not be saved. Please try again.';
        return [null, null, null];
    }

    return [PROJECT_STAGE_UPDATE_UPLOAD_PATH . '/' . $fileName, $fileType, substr(basename((string) ($file['name'] ?? 'Uploaded file')), 0, 240)];
}

function single_buyer_stage_update_uploads_from_input(array $input, array &$errors): array
{
    $files = [];

    if (!is_array($input['name'] ?? null)) {
        [$filePath, $fileType, $originalName] = single_buyer_stage_update_upload($input, $errors);
        if ($filePath !== null && $fileType !== null) {
            $files[] = [
                'file_path' => $filePath,
                'file_type' => $fileType,
                'original_name' => $originalName,
            ];
        }
        return $files;
    }

    foreach ($input['name'] as $index => $name) {
        [$filePath, $fileType, $originalName] = single_buyer_stage_update_upload([
            'name' => $name,
            'type' => $input['type'][$index] ?? '',
            'tmp_name' => $input['tmp_name'][$index] ?? '',
            'error' => $input['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size' => $input['size'][$index] ?? 0,
        ], $errors);

        if ($filePath !== null && $fileType !== null) {
            $files[] = [
                'file_path' => $filePath,
                'file_type' => $fileType,
                'original_name' => $originalName,
            ];
        }
    }

    return $files;
}

function single_buyer_stage_update_input_has_files(?array $input): bool
{
    if (!$input) {
        return false;
    }

    if (is_array($input['error'] ?? null)) {
        foreach ($input['error'] as $error) {
            if ((int) $error !== UPLOAD_ERR_NO_FILE) {
                return true;
            }
        }
        return false;
    }

    return (int) ($input['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

function single_buyer_stage_update_hash(int $requestId, int $stageId, ?int $adminId, string $title, string $note): string
{
    return hash('sha256', implode('|', [
        $requestId,
        $stageId,
        $adminId ?? 0,
        strtolower(trim($title)),
        strtolower(trim($note)),
    ]));
}

function single_buyer_stage_update_recent_duplicate_exists(PDO $pdo, int $requestId, int $stageId, ?int $adminId, string $title, string $note, string $submissionHash): bool
{
    $statement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM project_stage_updates
         WHERE request_id = :request_id
           AND stage_id = :stage_id
           AND COALESCE(admin_id, 0) = :admin_id
           AND update_title = :update_title
           AND COALESCE(update_note, '') = :update_note
           AND (submission_hash = :submission_hash OR submission_hash IS NULL)
           AND created_at >= (NOW() - INTERVAL 2 MINUTE)"
    );
    $statement->execute([
        'request_id' => $requestId,
        'stage_id' => $stageId,
        'admin_id' => $adminId ?? 0,
        'update_title' => $title,
        'update_note' => $note,
        'submission_hash' => $submissionHash,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function single_buyer_delete_relative_upload(?string $relativePath): void
{
    if ($relativePath === null || $relativePath === '') {
        return;
    }

    $normalized = str_replace('\\', '/', $relativePath);
    $allowedPrefix = PROJECT_STAGE_UPDATE_UPLOAD_PATH . '/';

    if (!str_starts_with($normalized, $allowedPrefix)) {
        return;
    }

    $fullPath = APP_ROOT . '/' . $normalized;
    $realBase = realpath(PROJECT_STAGE_UPDATE_UPLOAD_DIR);
    $realFile = realpath($fullPath);

    if ($realBase && $realFile && str_starts_with($realFile, $realBase) && is_file($realFile)) {
        @unlink($realFile);
    }
}

function single_buyer_delete_stage_update_files(array $files): void
{
    foreach ($files as $file) {
        single_buyer_delete_relative_upload($file['file_path'] ?? null);
    }
}

function single_buyer_add_stage_update_files(PDO $pdo, int $updateId, int $requestId, int $stageId, array $files): void
{
    if ($files === []) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO project_stage_update_files (update_id, request_id, stage_id, file_path, file_type, original_name)
         VALUES (:update_id, :request_id, :stage_id, :file_path, :file_type, :original_name)'
    );

    foreach ($files as $file) {
        $statement->execute([
            'update_id' => $updateId,
            'request_id' => $requestId,
            'stage_id' => $stageId,
            'file_path' => (string) $file['file_path'],
            'file_type' => (string) $file['file_type'],
            'original_name' => (string) ($file['original_name'] ?? 'Uploaded file'),
        ]);
    }
}

function single_buyer_add_stage_update(PDO $pdo, int $requestId, int $stageId, ?int $adminId, string $title, string $note, ?string $filePath, ?string $fileType, ?string $submissionHash = null, array $files = []): int
{
    $submissionHash = $submissionHash ?: single_buyer_stage_update_hash($requestId, $stageId, $adminId, $title, $note);

    if (single_buyer_stage_update_recent_duplicate_exists($pdo, $requestId, $stageId, $adminId, $title, $note, $submissionHash)) {
        single_buyer_delete_relative_upload($filePath);
        single_buyer_delete_stage_update_files($files);
        return 0;
    }

    $statement = $pdo->prepare(
        'INSERT INTO project_stage_updates (request_id, stage_id, admin_id, update_title, update_note, file_path, file_type, submission_hash)
         VALUES (:request_id, :stage_id, :admin_id, :update_title, :update_note, :file_path, :file_type, :submission_hash)'
    );
    $statement->execute([
        'request_id' => $requestId,
        'stage_id' => $stageId,
        'admin_id' => $adminId,
        'update_title' => $title,
        'update_note' => $note !== '' ? $note : null,
        'file_path' => $filePath,
        'file_type' => $fileType,
        'submission_hash' => $submissionHash,
    ]);

    $updateId = (int) $pdo->lastInsertId();
    single_buyer_add_stage_update_files($pdo, $updateId, $requestId, $stageId, $files);

    return $updateId;
}

function single_buyer_hydrate_stage_update_files(PDO $pdo, array $updates): array
{
    if ($updates === []) {
        return [];
    }

    $updatesById = [];
    foreach ($updates as $update) {
        $update['files'] = [];
        $updatesById[(int) $update['id']] = $update;
    }

    $ids = array_keys($updatesById);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $statement = $pdo->prepare(
        "SELECT *
         FROM project_stage_update_files
         WHERE update_id IN ({$placeholders})
         ORDER BY created_at ASC, id ASC"
    );
    $statement->execute($ids);

    foreach ($statement->fetchAll() as $file) {
        $updateId = (int) $file['update_id'];
        if (isset($updatesById[$updateId])) {
            $updatesById[$updateId]['files'][] = $file;
        }
    }

    foreach ($updatesById as $updateId => $update) {
        if (($update['files'] ?? []) !== [] || empty($update['file_path'])) {
            continue;
        }

        $updatesById[$updateId]['files'][] = [
            'id' => null,
            'update_id' => (int) $update['id'],
            'request_id' => (int) $update['request_id'],
            'stage_id' => (int) $update['stage_id'],
            'file_path' => (string) $update['file_path'],
            'file_type' => (string) ($update['file_type'] ?: 'file'),
            'original_name' => basename((string) $update['file_path']),
            'created_at' => (string) $update['created_at'],
        ];
    }

    return array_values($updatesById);
}

function single_buyer_get_stage_updates(PDO $pdo, int $requestId, ?int $stageId = null): array
{
    $where = 'project_stage_updates.request_id = :request_id';
    $params = ['request_id' => $requestId];

    if ($stageId !== null) {
        $where .= ' AND project_stage_updates.stage_id = :stage_id';
        $params['stage_id'] = $stageId;
    }

    $statement = $pdo->prepare(
        "SELECT project_stage_updates.*, turnkey_project_stages.stage_name, single_buyer_requests.title AS request_title
         FROM project_stage_updates
         INNER JOIN turnkey_project_stages ON turnkey_project_stages.id = project_stage_updates.stage_id
         INNER JOIN single_buyer_requests ON single_buyer_requests.id = project_stage_updates.request_id
         WHERE {$where}
         ORDER BY project_stage_updates.created_at DESC"
    );
    $statement->execute($params);

    return single_buyer_hydrate_stage_update_files($pdo, $statement->fetchAll());
}

function single_buyer_get_recent_stage_updates(PDO $pdo, int $buyerId, int $limit = 3): array
{
    $statement = $pdo->prepare(
        'SELECT project_stage_updates.*, turnkey_project_stages.stage_name, single_buyer_requests.title AS request_title
         FROM project_stage_updates
         INNER JOIN turnkey_project_stages ON turnkey_project_stages.id = project_stage_updates.stage_id
         INNER JOIN single_buyer_requests ON single_buyer_requests.id = project_stage_updates.request_id
         WHERE single_buyer_requests.buyer_id = :buyer_id
         ORDER BY project_stage_updates.created_at DESC
         LIMIT :limit'
    );
    $statement->bindValue(':buyer_id', $buyerId, PDO::PARAM_INT);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();

    return single_buyer_hydrate_stage_update_files($pdo, $statement->fetchAll());
}

function single_buyer_add_note(PDO $pdo, int $requestId, ?int $adminId, string $note): void
{
    $note = trim($note);

    if ($note === '') {
        return;
    }

    if (single_buyer_recent_note_exists($pdo, $requestId, $note)) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO single_buyer_request_notes (request_id, admin_id, note) VALUES (:request_id, :admin_id, :note)'
    );
    $statement->execute([
        'request_id' => $requestId,
        'admin_id' => $adminId,
        'note' => $note,
    ]);
}

function single_buyer_recent_note_exists(PDO $pdo, int $requestId, string $note): bool
{
    $statement = $pdo->prepare(
        'SELECT id FROM single_buyer_request_notes
         WHERE request_id = :request_id
           AND note = :note
           AND created_at >= (NOW() - INTERVAL 2 MINUTE)
         LIMIT 1'
    );
    $statement->execute([
        'request_id' => $requestId,
        'note' => $note,
    ]);

    return (bool) $statement->fetchColumn();
}

function single_buyer_get_notes(PDO $pdo, int $requestId): array
{
    $statement = $pdo->prepare(
        'SELECT single_buyer_request_notes.*, users.name AS admin_name
         FROM single_buyer_request_notes
         LEFT JOIN users ON users.id = single_buyer_request_notes.admin_id
         WHERE single_buyer_request_notes.request_id = :request_id
         ORDER BY single_buyer_request_notes.created_at DESC'
    );
    $statement->execute(['request_id' => $requestId]);

    return $statement->fetchAll();
}

function single_buyer_log_activity(PDO $pdo, int $buyerId, ?int $requestId, string $activityType, string $message): void
{
    try {
        $statement = $pdo->prepare(
            'INSERT INTO single_buyer_activities (buyer_id, request_id, activity_type, message)
             VALUES (:buyer_id, :request_id, :activity_type, :message)'
        );
        $statement->execute([
            'buyer_id' => $buyerId,
            'request_id' => $requestId,
            'activity_type' => $activityType,
            'message' => $message,
        ]);
    } catch (Throwable) {
    }
}

function single_buyer_get_activities(PDO $pdo, int $buyerId, int $limit = 8): array
{
    $statement = $pdo->prepare(
        'SELECT * FROM single_buyer_activities WHERE buyer_id = :buyer_id ORDER BY created_at DESC LIMIT :limit'
    );
    $statement->bindValue(':buyer_id', $buyerId, PDO::PARAM_INT);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();

    return $statement->fetchAll();
}
