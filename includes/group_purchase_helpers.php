<?php

require_once __DIR__ . '/property_helpers.php';
require_once __DIR__ . '/email_helpers.php';
require_once __DIR__ . '/notification_helpers.php';

const GROUP_PURCHASE_STATUSES = [
    'Draft',
    'Submitted',
    'Pending Review',
    'More Documents Required',
    'Approved',
    'Rejected',
    'Cancelled',
    'Funding Started',
    'Funding Complete',
    'Documentation Stage',
    'Completed',
    'Suspended',
];

const GROUP_ACTIVE_RESERVATION_STATUSES = [
    'Submitted',
    'Pending Review',
    'More Documents Required',
    'Approved',
    'Funding Started',
    'Suspended',
    'Funding Complete',
    'Documentation Stage',
];

const GROUP_RELEASE_RESERVATION_STATUSES = [
    'Rejected',
    'Cancelled',
];

const GROUP_SOLD_STATUSES = [
    'Funding Complete',
    'Completed',
];

const GROUP_PROTECTED_FUNDING_STATUSES = [
    'Approved',
    'Funding Started',
    'Funding Complete',
    'Documentation Stage',
    'Completed',
    'Suspended',
];

const GROUP_DOCUMENT_TYPES = [
    'Allocation Letter',
    'Joint Ownership Certificate',
    'Payment Confirmation',
    'Agreement Document',
    'Other',
];

const GROUP_CATEGORIES = [
    'Family',
    'Friends',
    'Co-Investors',
    'Couples',
    'Children / Dependents',
    'Cooperative',
    'Business Partners',
    'Other',
];

const GROUP_PAYMENT_PLANS = [
    'Outright Payment',
    '3 Months',
    '6 Months',
    '12 Months',
    'Custom Plan',
];

const GROUP_PAYMENT_METHODS = [
    'Bank Transfer',
    'Cash',
    'POS',
    'Manual Confirmation',
];

const GROUP_LEADER_KYC_STATUSES = [
    'Pending Verification',
    'Verified',
    'Rejected',
];

const GROUP_CONTRIBUTOR_KYC_STATUSES = [
    'Pending',
    'Submitted',
    'Verified',
    'Rejected',
];

const GROUP_BUYER_TYPES = [
    'Family',
    'Friends',
    'Couple',
    'Cooperative',
    'Investment Group',
    'Business Partners',
    'Other',
];

const GROUP_UPLOAD_DIR = APP_ROOT . '/uploads/group_purchases';
const GROUP_UPLOAD_PATH = 'uploads/group_purchases';
const GROUP_MAX_UPLOAD_BYTES = 5242880;
const GROUP_ALLOWED_MIME_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'application/pdf' => 'pdf',
];
const GROUP_ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

function ensure_group_purchase_schema(PDO $pdo): void
{
    ensure_property_schema($pdo);

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS group_users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            full_name VARCHAR(160) NOT NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(40) NOT NULL,
            password VARCHAR(255) NOT NULL,
            phone_verified TINYINT(1) NOT NULL DEFAULT 0,
            phone_verified_at DATETIME NULL,
            buyer_type VARCHAR(80) NULL,
            onboarding_completed TINYINT(1) NOT NULL DEFAULT 0,
            account_status ENUM('Active', 'Suspended') NOT NULL DEFAULT 'Active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY group_users_email_unique (email),
            KEY group_users_phone_verified_index (phone_verified),
            KEY group_users_buyer_type_index (buyer_type),
            KEY group_users_onboarding_completed_index (onboarding_completed),
            KEY group_users_account_status_index (account_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS group_purchases (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_code VARCHAR(40) NOT NULL,
            property_id INT UNSIGNED NOT NULL,
            group_user_id INT UNSIGNED NULL,
            group_name VARCHAR(190) NOT NULL,
            group_category ENUM('Family', 'Friends', 'Co-Investors', 'Couples', 'Children / Dependents', 'Cooperative', 'Business Partners', 'Other') NOT NULL,
            group_purchase_reason TEXT NOT NULL,
            number_of_contributors TINYINT UNSIGNED NOT NULL DEFAULT 1,
            purpose VARCHAR(255) NULL,
            preferred_payment_plan VARCHAR(80) NULL,
            is_registered_cooperative TINYINT(1) NOT NULL DEFAULT 0,
            cooperative_name VARCHAR(190) NULL,
            cooperative_registration_number VARCHAR(120) NULL,
            cooperative_certificate VARCHAR(255) NULL,
            total_property_cost DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            total_expected_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            total_paid_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            status ENUM('Draft', 'Submitted', 'Pending Review', 'More Documents Required', 'Approved', 'Rejected', 'Cancelled', 'Funding Started', 'Funding Complete', 'Documentation Stage', 'Completed', 'Suspended') NOT NULL DEFAULT 'Submitted',
            admin_review_note TEXT NULL,
            suspended_reason TEXT NULL,
            suspended_at DATETIME NULL,
            suspended_by INT UNSIGNED NULL,
            created_by INT UNSIGNED NULL,
            approved_by INT UNSIGNED NULL,
            approved_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY group_purchases_code_unique (group_code),
            KEY group_purchases_property_id_index (property_id),
            KEY group_purchases_status_index (status),
            KEY group_purchases_group_name_index (group_name),
            KEY group_purchases_group_user_id_index (group_user_id),
            KEY group_purchases_created_by_index (created_by),
            KEY group_purchases_approved_by_index (approved_by),
            CONSTRAINT group_purchases_property_id_foreign FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE RESTRICT,
            CONSTRAINT group_purchases_group_user_id_foreign FOREIGN KEY (group_user_id) REFERENCES group_users(id) ON DELETE SET NULL,
            CONSTRAINT group_purchases_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT group_purchases_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    ensure_group_purchase_column($pdo, 'group_purchases', 'group_user_id', 'INT UNSIGNED NULL AFTER property_id');
    ensure_group_purchase_column($pdo, 'group_purchases', 'suspended_reason', 'TEXT NULL AFTER admin_review_note');
    ensure_group_purchase_column($pdo, 'group_purchases', 'suspended_at', 'DATETIME NULL AFTER suspended_reason');
    ensure_group_purchase_column($pdo, 'group_purchases', 'suspended_by', 'INT UNSIGNED NULL AFTER suspended_at');
    ensure_group_purchase_index($pdo, 'group_purchases', 'group_purchases_group_user_id_index', 'group_user_id');
    ensure_group_purchase_index($pdo, 'group_purchases', 'group_purchases_suspended_by_index', 'suspended_by');
    ensure_group_purchase_enum_value($pdo, 'group_purchases', 'status', 'Suspended');
    ensure_group_purchase_enum_value($pdo, 'group_purchases', 'status', 'Cancelled');
    ensure_group_purchase_column($pdo, 'group_users', 'reset_token', 'VARCHAR(120) NULL AFTER password');
    ensure_group_purchase_column($pdo, 'group_users', 'reset_token_expires_at', 'DATETIME NULL AFTER reset_token');
    ensure_group_purchase_column($pdo, 'group_users', 'phone_verified', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER reset_token_expires_at');
    ensure_group_purchase_column($pdo, 'group_users', 'phone_verified_at', 'DATETIME NULL AFTER phone_verified');
    ensure_group_purchase_column($pdo, 'group_users', 'buyer_type', 'VARCHAR(80) NULL AFTER phone_verified_at');
    ensure_group_purchase_column($pdo, 'group_users', 'onboarding_completed', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER buyer_type');
    ensure_group_purchase_index($pdo, 'group_users', 'group_users_reset_token_index', 'reset_token');
    ensure_group_purchase_index($pdo, 'group_users', 'group_users_phone_verified_index', 'phone_verified');
    ensure_group_purchase_index($pdo, 'group_users', 'group_users_buyer_type_index', 'buyer_type');
    ensure_group_purchase_index($pdo, 'group_users', 'group_users_onboarding_completed_index', 'onboarding_completed');

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS group_user_otps (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_user_id INT UNSIGNED NOT NULL,
            phone VARCHAR(40) NOT NULL,
            otp_code VARCHAR(255) NOT NULL,
            purpose VARCHAR(60) NOT NULL DEFAULT 'phone_verification',
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY group_user_otps_group_user_id_index (group_user_id),
            KEY group_user_otps_phone_purpose_index (phone, purpose),
            KEY group_user_otps_expires_at_index (expires_at),
            CONSTRAINT group_user_otps_group_user_id_foreign FOREIGN KEY (group_user_id) REFERENCES group_users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS group_leaders (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_purchase_id INT UNSIGNED NOT NULL,
            full_name VARCHAR(160) NOT NULL,
            phone VARCHAR(40) NOT NULL,
            email VARCHAR(190) NOT NULL,
            nationality VARCHAR(120) NOT NULL,
            nin VARCHAR(80) NOT NULL,
            passport_photo VARCHAR(255) NULL,
            address TEXT NOT NULL,
            signature_upload VARCHAR(255) NULL,
            kyc_status ENUM('Pending Verification', 'Verified', 'Rejected') NOT NULL DEFAULT 'Pending Verification',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY group_leaders_group_purchase_id_index (group_purchase_id),
            CONSTRAINT group_leaders_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS group_contributors (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_purchase_id INT UNSIGNED NOT NULL,
            full_name VARCHAR(160) NOT NULL,
            phone VARCHAR(40) NOT NULL,
            email VARCHAR(190) NULL,
            nationality VARCHAR(120) NOT NULL,
            relationship_to_leader VARCHAR(120) NULL,
            ownership_percentage DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            expected_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            paid_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            invite_token VARCHAR(80) NOT NULL,
            invite_status ENUM('Invited', 'Joined', 'KYC Pending', 'Verified', 'Rejected') NOT NULL DEFAULT 'Invited',
            kyc_status ENUM('Pending', 'Submitted', 'Verified', 'Rejected') NOT NULL DEFAULT 'Pending',
            kyc_document VARCHAR(255) NULL,
            is_leader TINYINT(1) NOT NULL DEFAULT 0,
            agreement_accepted TINYINT(1) NOT NULL DEFAULT 0,
            agreement_accepted_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY group_contributors_invite_token_unique (invite_token),
            KEY group_contributors_group_purchase_id_index (group_purchase_id),
            CONSTRAINT group_contributors_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    ensure_group_purchase_column($pdo, 'group_contributors', 'is_leader', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER kyc_document');
    ensure_group_purchase_index($pdo, 'group_contributors', 'group_contributors_is_leader_index', 'is_leader');

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS group_payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_purchase_id INT UNSIGNED NOT NULL,
            contributor_id INT UNSIGNED NOT NULL,
            amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
            payment_method ENUM('Bank Transfer', 'Cash', 'POS', 'Manual Confirmation') NOT NULL,
            payment_reference VARCHAR(120) NULL,
            payment_note TEXT NULL,
            recorded_by INT UNSIGNED NULL,
            payment_date DATE NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY group_payments_group_purchase_id_index (group_purchase_id),
            KEY group_payments_contributor_id_index (contributor_id),
            KEY group_payments_recorded_by_index (recorded_by),
            CONSTRAINT group_payments_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE,
            CONSTRAINT group_payments_contributor_id_foreign FOREIGN KEY (contributor_id) REFERENCES group_contributors(id) ON DELETE CASCADE,
            CONSTRAINT group_payments_recorded_by_foreign FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS group_purchase_logs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_purchase_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            action VARCHAR(80) NOT NULL,
            description TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY group_purchase_logs_group_purchase_id_index (group_purchase_id),
            KEY group_purchase_logs_user_id_index (user_id),
            CONSTRAINT group_purchase_logs_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE,
            CONSTRAINT group_purchase_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS group_documents (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_purchase_id INT UNSIGNED NOT NULL,
            document_type ENUM('Allocation Letter', 'Joint Ownership Certificate', 'Payment Confirmation', 'Agreement Document', 'Other') NOT NULL,
            document_title VARCHAR(190) NOT NULL,
            document_path VARCHAR(255) NOT NULL,
            uploaded_by INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY group_documents_group_purchase_id_index (group_purchase_id),
            KEY group_documents_uploaded_by_index (uploaded_by),
            CONSTRAINT group_documents_group_purchase_id_foreign FOREIGN KEY (group_purchase_id) REFERENCES group_purchases(id) ON DELETE CASCADE,
            CONSTRAINT group_documents_uploaded_by_foreign FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    ensure_email_schema($pdo);
    ensure_notifications_schema($pdo);
    ensure_admin_reset_columns($pdo);
}

function ensure_group_purchase_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $tableName = group_purchase_table_identifier($table);
    $columnName = group_purchase_identifier($column);
    $definition = group_purchase_quote_definition_identifiers($definition);

    $statement = $pdo->prepare(
        'SELECT COLUMN_NAME
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?
         LIMIT 1'
    );
    $statement->execute([$table, $column]);

    if (!$statement->fetch()) {
        $pdo->exec("ALTER TABLE {$tableName} ADD COLUMN {$columnName} {$definition}");
    }
}

function ensure_group_purchase_index(PDO $pdo, string $table, string $indexName, string $column): void
{
    $tableName = group_purchase_table_identifier($table);
    $indexIdentifier = group_purchase_identifier($indexName);
    $columnName = group_purchase_identifier($column);

    $statement = $pdo->prepare(
        'SELECT INDEX_NAME
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND INDEX_NAME = ?
         LIMIT 1'
    );
    $statement->execute([$table, $indexName]);

    if (!$statement->fetch()) {
        $pdo->exec("ALTER TABLE {$tableName} ADD INDEX {$indexIdentifier} ({$columnName})");
    }
}

function ensure_group_purchase_enum_value(PDO $pdo, string $table, string $column, string $value): void
{
    $tableName = group_purchase_table_identifier($table);
    $columnName = group_purchase_identifier($column);

    $statement = $pdo->prepare(
        'SELECT COLUMN_TYPE AS Type
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?
         LIMIT 1'
    );
    $statement->execute([$table, $column]);
    $definition = $statement->fetch();
    $type = (string) ($definition['Type'] ?? '');

    if ($type === '' || str_contains($type, "'" . str_replace("'", "\\'", $value) . "'")) {
        return;
    }

    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $type, $matches);
    $values = array_map(fn($item) => str_replace("\\'", "'", $item), $matches[1] ?? []);
    $values[] = $value;
    $enum = implode(',', array_map(fn($item) => $pdo->quote($item), array_values(array_unique($values))));
    $pdo->exec("ALTER TABLE {$tableName} MODIFY {$columnName} ENUM({$enum}) NOT NULL DEFAULT 'Submitted'");
}

function group_purchase_table_identifier(string $table): string
{
    $allowedTables = [
        'group_contributors',
        'group_purchases',
        'group_users',
        'project_stage_updates',
        'single_buyer_requests',
        'turnkey_project_stages',
        'users',
    ];

    if (!in_array($table, $allowedTables, true)) {
        throw new InvalidArgumentException('Invalid table name');
    }

    return group_purchase_identifier($table);
}

function group_purchase_identifier(string $identifier): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
        throw new InvalidArgumentException('Invalid SQL identifier');
    }

    return "`{$identifier}`";
}

function group_purchase_quote_definition_identifiers(string $definition): string
{
    return preg_replace_callback('/\bAFTER\s+([A-Za-z0-9_]+)/i', function (array $matches): string {
        return 'AFTER ' . group_purchase_identifier($matches[1]);
    }, $definition) ?? $definition;
}

function ensure_admin_reset_columns(PDO $pdo): void
{
    ensure_group_purchase_column($pdo, 'users', 'reset_token', 'VARCHAR(120) NULL AFTER password');
    ensure_group_purchase_column($pdo, 'users', 'reset_token_expires_at', 'DATETIME NULL AFTER reset_token');
    ensure_group_purchase_index($pdo, 'users', 'users_reset_token_index', 'reset_token');
}

function get_group_user(PDO $pdo, int $groupUserId): ?array
{
    $statement = $pdo->prepare('SELECT * FROM group_users WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $groupUserId]);
    $groupUser = $statement->fetch();

    return $groupUser ?: null;
}

function group_user_onboarding_completed(array $groupUser): bool
{
    return (int) ($groupUser['phone_verified'] ?? 0) === 1
        && (int) ($groupUser['onboarding_completed'] ?? 0) === 1
        && trim((string) ($groupUser['buyer_type'] ?? '')) !== '';
}

function group_onboarding_stage(array $groupUser): string
{
    if ((int) ($groupUser['phone_verified'] ?? 0) !== 1) {
        return 'verify';
    }

    if ((int) ($groupUser['onboarding_completed'] ?? 0) !== 1 || trim((string) ($groupUser['buyer_type'] ?? '')) === '') {
        return 'intent';
    }

    return 'success';
}

function normalize_group_phone(string $phone): string
{
    return preg_replace('/[^\d+]/', '', trim($phone)) ?? '';
}

function group_otp_local_enabled(): bool
{
    return strtolower((string) APP_ENV) === 'local';
}

function group_generate_phone_otp(PDO $pdo, int $groupUserId, string $phone): array
{
    ensure_group_purchase_schema($pdo);

    $phone = normalize_group_phone($phone);
    $recentStatement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM group_user_otps
         WHERE group_user_id = :group_user_id
           AND purpose = :purpose
           AND created_at >= (NOW() - INTERVAL 60 SECOND)"
    );
    $recentStatement->execute([
        'group_user_id' => $groupUserId,
        'purpose' => 'phone_verification',
    ]);

    if ((int) $recentStatement->fetchColumn() >= 1) {
        return [false, 'Please wait a moment before requesting another code.', null];
    }

    $hourlyStatement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM group_user_otps
         WHERE group_user_id = :group_user_id
           AND purpose = :purpose
           AND created_at >= (NOW() - INTERVAL 1 HOUR)"
    );
    $hourlyStatement->execute([
        'group_user_id' => $groupUserId,
        'purpose' => 'phone_verification',
    ]);

    if ((int) $hourlyStatement->fetchColumn() >= 5) {
        return [false, 'Too many OTP requests. Please try again later.', null];
    }

    $otp = (string) random_int(100000, 999999);
    $statement = $pdo->prepare(
        "INSERT INTO group_user_otps (group_user_id, phone, otp_code, purpose, expires_at)
         VALUES (:group_user_id, :phone, :otp_code, :purpose, DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
    );
    $statement->execute([
        'group_user_id' => $groupUserId,
        'phone' => $phone,
        'otp_code' => password_hash($otp, PASSWORD_DEFAULT),
        'purpose' => 'phone_verification',
    ]);

    group_send_otp_sms($phone, $otp);

    return [true, 'Verification code sent.', group_otp_local_enabled() ? $otp : null];
}

function group_send_otp_sms(string $phone, string $otp): bool
{
    // Provider hook for Termii, Twilio, or Africa's Talking.
    // The OTP is persisted before this no-op so a gateway can be added without changing onboarding.
    return true;
}

function group_verify_phone_otp(PDO $pdo, int $groupUserId, string $otp): array
{
    ensure_group_purchase_schema($pdo);

    $otp = preg_replace('/\D/', '', trim($otp)) ?? '';

    if (!preg_match('/^\d{6}$/', $otp)) {
        return [false, 'Enter the 6-digit verification code.'];
    }

    $statement = $pdo->prepare(
        "SELECT *
         FROM group_user_otps
         WHERE group_user_id = :group_user_id
           AND purpose = :purpose
           AND used_at IS NULL
         ORDER BY created_at DESC, id DESC
         LIMIT 1"
    );
    $statement->execute([
        'group_user_id' => $groupUserId,
        'purpose' => 'phone_verification',
    ]);
    $otpRecord = $statement->fetch();

    if (!$otpRecord) {
        return [false, 'Request a new verification code.'];
    }

    if (strtotime((string) $otpRecord['expires_at']) < time()) {
        return [false, 'This code has expired. Request a new one.'];
    }

    if ((int) ($otpRecord['attempts'] ?? 0) >= 5) {
        return [false, 'Too many incorrect attempts. Request a new code.'];
    }

    if (!password_verify($otp, (string) $otpRecord['otp_code'])) {
        $updateAttempts = $pdo->prepare('UPDATE group_user_otps SET attempts = attempts + 1 WHERE id = :id');
        $updateAttempts->execute(['id' => (int) $otpRecord['id']]);
        return [false, 'Incorrect verification code.'];
    }

    $pdo->beginTransaction();

    $markUsed = $pdo->prepare('UPDATE group_user_otps SET used_at = NOW() WHERE id = :id');
    $markUsed->execute(['id' => (int) $otpRecord['id']]);

    $verifyUser = $pdo->prepare('UPDATE group_users SET phone_verified = 1, phone_verified_at = NOW() WHERE id = :id');
    $verifyUser->execute(['id' => $groupUserId]);

    $pdo->commit();

    return [true, 'Phone number verified.'];
}

function complete_group_user_onboarding(PDO $pdo, int $groupUserId, string $buyerType): array
{
    if (!in_array($buyerType, GROUP_BUYER_TYPES, true)) {
        return [false, 'Select who you are buying with.'];
    }

    $groupUser = get_group_user($pdo, $groupUserId);

    if (!$groupUser) {
        return [false, 'Create your account before continuing.'];
    }

    if ((int) ($groupUser['phone_verified'] ?? 0) !== 1) {
        return [false, 'Verify your phone number before continuing.'];
    }

    $statement = $pdo->prepare(
        'UPDATE group_users
         SET buyer_type = :buyer_type,
             onboarding_completed = 1
         WHERE id = :id'
    );
    $statement->execute([
        'buyer_type' => $buyerType,
        'id' => $groupUserId,
    ]);

    create_notification(
        $pdo,
        'buyer',
        $groupUserId,
        'Welcome to HIG Crowdfunding',
        'Your account is ready. You can now explore available properties and start your first crowdfunding application.',
        'success',
        'group_user',
        $groupUserId
    );

    return [true, 'Welcome to HIG Crowdfunding.'];
}

function generate_group_code(PDO $pdo): string
{
    do {
        $code = 'HIG-GRP-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $statement = $pdo->prepare('SELECT id FROM group_purchases WHERE group_code = :group_code LIMIT 1');
        $statement->execute(['group_code' => $code]);
    } while ($statement->fetch());

    return $code;
}

function normalize_group_money(?string $value): ?string
{
    $cleanValue = preg_replace('/[^\d.]/', '', (string) $value);

    if ($cleanValue === '') {
        return null;
    }

    return number_format((float) $cleanValue, 2, '.', '');
}

function format_group_money($amount): string
{
    if ($amount === null || $amount === '') {
        return 'NGN 0.00';
    }

    return 'NGN ' . number_format((float) $amount, 2);
}

function group_status_badge_class(string $status): string
{
    return match ($status) {
        'Approved', 'Funding Started', 'Funding Complete', 'Documentation Stage', 'Completed' => 'text-bg-success',
        'Rejected', 'Cancelled' => 'text-bg-danger',
        'Suspended' => 'text-bg-dark',
        'More Documents Required' => 'text-bg-warning',
        'Submitted', 'Pending Review' => 'text-bg-primary',
        default => 'text-bg-secondary',
    };
}

function group_is_funding_complete(array $groupPurchase): bool
{
    return ($groupPurchase['status'] ?? '') === 'Funding Complete'
        || group_progress_percent((float) ($groupPurchase['total_paid_amount'] ?? 0), (float) ($groupPurchase['total_property_cost'] ?? 0)) >= 100;
}

function group_email_context(PDO $pdo, array $groupPurchase, ?array $leader = null, string $adminNote = ''): array
{
    $leader = $leader ?: get_group_leader($pdo, (int) $groupPurchase['id']);

    return [
        'company_name' => get_company_name($pdo),
        'leader_name' => (string) ($leader['full_name'] ?? $groupPurchase['group_user_name'] ?? ''),
        'group_name' => (string) ($groupPurchase['group_name'] ?? ''),
        'property_title' => (string) ($groupPurchase['property_title'] ?? ''),
        'status' => (string) ($groupPurchase['status'] ?? ''),
        'admin_note' => $adminNote,
        'next_steps' => group_email_next_steps((string) ($groupPurchase['status'] ?? '')),
        'terms_and_conditions' => email_default_terms_and_conditions(),
    ];
}

function group_email_next_steps(string $status): string
{
    return match ($status) {
        'Approved' => "Review the approved application details.\nKeep payment references ready for admin confirmation.\nEnsure contributor ownership details remain accurate.",
        'Rejected' => "Review the admin note for the reason provided.\nContact HIG support if you need clarification before submitting another application.",
        'More Documents Required' => "Review the admin note and prepare the requested documents.\nSubmit clear and valid documents for verification.",
        'Suspended' => "Pause further funding activity until HIG confirms the next step.\nKeep all payment references and submitted documents safe.",
        'Funding Started' => "Continue funding according to the approved payment plan.\nKeep every payment reference safe for reconciliation.",
        'Funding Complete' => "Wait for HIG admin payment confirmation.\nPrepare for documentation review and final verification.",
        'Documentation Stage' => "Respond promptly to documentation requests.\nEnsure all ownership and identity records are accurate.",
        default => "Monitor your buyer dashboard for updates.\nKeep application, KYC, and payment records available for review.",
    };
}

function notify_group_leader(PDO $pdo, int $groupPurchaseId, string $templateKey, array $placeholders = []): void
{
    $groupPurchase = get_group_purchase($pdo, $groupPurchaseId);

    if (!$groupPurchase) {
        return;
    }

    $leader = get_group_leader($pdo, $groupPurchaseId);

    $eventKey = match ($templateKey) {
        'application_submitted' => 'application_submitted',
        'leader_kyc_verified' => 'leader_kyc_verified',
        'leader_kyc_rejected' => 'leader_kyc_rejected',
        default => null,
    };

    if ($eventKey !== null) {
        create_group_purchase_notifications($pdo, $groupPurchaseId, $eventKey, $placeholders);
    }

    if (empty($leader['email'])) {
        return;
    }

    $context = array_merge(group_email_context($pdo, $groupPurchase, $leader), $placeholders);
    $context['recipient_name'] = (string) ($leader['full_name'] ?? $context['leader_name']);

    send_template_email($pdo, $templateKey, (string) $leader['email'], $context);
}

function notify_group_participants(PDO $pdo, int $groupPurchaseId, string $templateKey, array $placeholders = []): void
{
    $groupPurchase = get_group_purchase($pdo, $groupPurchaseId);

    if (!$groupPurchase) {
        return;
    }

    $eventKey = match ($templateKey) {
        'application_approved' => 'application_approved',
        'application_rejected' => 'application_rejected',
        'more_documents_requested' => 'more_documents_requested',
        'application_suspended' => 'application_suspended',
        'application_resumed' => 'application_resumed',
        'funding_complete' => 'funding_complete',
        'documentation_started' => 'document_uploaded',
        default => null,
    };

    if ($eventKey !== null) {
        create_group_purchase_notifications($pdo, $groupPurchaseId, $eventKey, $placeholders);
    }

    $leader = get_group_leader($pdo, $groupPurchaseId);
    $context = array_merge(group_email_context($pdo, $groupPurchase, $leader), $placeholders);
    $sentEmails = [];

    $recipients = [];

    if (!empty($leader['email'])) {
        $recipients[] = [
            'email' => (string) $leader['email'],
            'name' => (string) ($leader['full_name'] ?? $context['leader_name']),
        ];
    }

    foreach (get_group_contributors($pdo, $groupPurchaseId) as $contributor) {
        if (empty($contributor['email'])) {
            continue;
        }

        $recipients[] = [
            'email' => (string) $contributor['email'],
            'name' => (string) ($contributor['full_name'] ?? ''),
        ];
    }

    foreach ($recipients as $recipient) {
        $emailKey = strtolower(trim($recipient['email']));

        if ($emailKey === '' || isset($sentEmails[$emailKey])) {
            continue;
        }

        $sentEmails[$emailKey] = true;
        send_template_email($pdo, $templateKey, $recipient['email'], array_merge($context, [
            'recipient_name' => $recipient['name'] !== '' ? $recipient['name'] : $context['leader_name'],
        ]));
    }
}

function group_progress_percent(float $paid, float $target): float
{
    if ($target <= 0) {
        return 0.0;
    }

    return min(100.0, round(($paid / $target) * 100, 2));
}

function upload_group_file(array $file, string $prefix): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }

    $originalName = basename((string) ($file['name'] ?? ''));
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    $size = (int) ($file['size'] ?? 0);
    $tmpName = (string) ($file['tmp_name'] ?? '');

    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $size > GROUP_MAX_UPLOAD_BYTES) {
        return [null, $originalName . ' exceeds the 5MB upload limit.'];
    }

    if ($error !== UPLOAD_ERR_OK) {
        return [null, $originalName . ' could not be uploaded.'];
    }

    if (!in_array($extension, GROUP_ALLOWED_EXTENSIONS, true)) {
        return [null, $originalName . ' must be a JPG, PNG, WebP, or PDF file.'];
    }

    $mimeType = is_file($tmpName) ? @mime_content_type($tmpName) : false;

    if (!is_string($mimeType) || !isset(GROUP_ALLOWED_MIME_TYPES[$mimeType])) {
        return [null, $originalName . ' must be a JPG, PNG, WebP, or PDF file.'];
    }

    if (!is_dir(GROUP_UPLOAD_DIR)) {
        mkdir(GROUP_UPLOAD_DIR, 0755, true);
    }

    $fileName = $prefix . '-' . bin2hex(random_bytes(8)) . '.' . GROUP_ALLOWED_MIME_TYPES[$mimeType];
    $destination = GROUP_UPLOAD_DIR . '/' . $fileName;

    if (!move_uploaded_file($tmpName, $destination)) {
        return [null, $originalName . ' could not be saved.'];
    }

    return [GROUP_UPLOAD_PATH . '/' . $fileName, null];
}

function upload_group_file_from_collection(array $files, int $index, string $prefix): array
{
    $file = [
        'name' => $files['name'][$index] ?? '',
        'type' => $files['type'][$index] ?? '',
        'tmp_name' => $files['tmp_name'][$index] ?? '',
        'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
        'size' => $files['size'][$index] ?? 0,
    ];

    return upload_group_file($file, $prefix);
}

function upload_group_document_file(array $file, string $prefix = 'group-document'): array
{
    return upload_group_file($file, $prefix);
}

function delete_group_upload_file(?string $filePath): void
{
    if ($filePath === null || $filePath === '') {
        return;
    }

    $uploadRoot = realpath(GROUP_UPLOAD_DIR);
    $targetPath = realpath(APP_ROOT . '/' . ltrim($filePath, '/\\'));

    if (!$uploadRoot || !$targetPath) {
        return;
    }

    if (str_starts_with($targetPath, $uploadRoot . DIRECTORY_SEPARATOR) && is_file($targetPath)) {
        @unlink($targetPath);
    }
}

function log_group_purchase(PDO $pdo, int $groupPurchaseId, ?int $userId, string $action, string $description): void
{
    $statement = $pdo->prepare(
        'INSERT INTO group_purchase_logs (group_purchase_id, user_id, action, description)
         VALUES (:group_purchase_id, :user_id, :action, :description)'
    );
    $statement->execute([
        'group_purchase_id' => $groupPurchaseId,
        'user_id' => $userId,
        'action' => $action,
        'description' => $description,
    ]);
}

function sync_property_status_from_group_purchase(PDO $pdo, int $propertyId, ?int $userId = null): string
{
    $propertyStatement = $pdo->prepare('SELECT status, reserved_request_id FROM properties WHERE id = :id LIMIT 1');
    $propertyStatement->execute(['id' => $propertyId]);
    $property = $propertyStatement->fetch();
    $currentStatus = (string) ($property['status'] ?? '');

    if ($currentStatus === '') {
        return '';
    }

    $allGroupsStatement = $pdo->prepare(
        'SELECT id, status, total_paid_amount, total_property_cost, created_at, updated_at
         FROM group_purchases
         WHERE property_id = :property_id
         ORDER BY updated_at DESC, created_at DESC, id DESC'
    );
    $allGroupsStatement->execute(['property_id' => $propertyId]);
    $groupPurchases = $allGroupsStatement->fetchAll();

    if ($groupPurchases === []) {
        return $currentStatus;
    }

    $fullyFundedIds = [];
    foreach ($groupPurchases as $groupPurchase) {
        $target = (float) ($groupPurchase['total_property_cost'] ?? 0);
        $paid = (float) ($groupPurchase['total_paid_amount'] ?? 0);

        if ($target > 0 && $paid >= $target && !in_array((string) $groupPurchase['status'], ['Funding Complete', 'Documentation Stage', 'Completed'], true)) {
            $fullyFundedIds[] = (int) $groupPurchase['id'];
        }
    }

    if ($fullyFundedIds !== []) {
        $placeholders = implode(',', array_fill(0, count($fullyFundedIds), '?'));
        $updateFundingStatement = $pdo->prepare(
            "UPDATE group_purchases
             SET status = 'Funding Complete'
             WHERE id IN ({$placeholders})"
        );
        $updateFundingStatement->execute($fullyFundedIds);

        foreach ($fullyFundedIds as $fullyFundedId) {
            log_group_purchase($pdo, $fullyFundedId, $userId, 'status_changed', 'Status changed to Funding Complete.');
            create_group_purchase_notifications($pdo, $fullyFundedId, 'funding_complete');
        }

        $allGroupsStatement->execute(['property_id' => $propertyId]);
        $groupPurchases = $allGroupsStatement->fetchAll();
    }

    $targetStatus = 'Available';
    $logGroupPurchaseId = null;

    foreach ($groupPurchases as $groupPurchase) {
        $status = (string) $groupPurchase['status'];
        $target = (float) ($groupPurchase['total_property_cost'] ?? 0);
        $paid = (float) ($groupPurchase['total_paid_amount'] ?? 0);

        if (in_array($status, GROUP_SOLD_STATUSES, true) || ($target > 0 && $paid >= $target)) {
            $targetStatus = 'Sold';
            $logGroupPurchaseId = (int) $groupPurchase['id'];
            break;
        }
    }

    if ($targetStatus !== 'Sold') {
        foreach ($groupPurchases as $groupPurchase) {
            if (in_array((string) $groupPurchase['status'], GROUP_ACTIVE_RESERVATION_STATUSES, true)) {
                $targetStatus = 'Reserved';
                $logGroupPurchaseId = (int) $groupPurchase['id'];
                break;
            }
        }
    }

    if ($targetStatus === 'Available') {
        foreach ($groupPurchases as $groupPurchase) {
            if (in_array((string) $groupPurchase['status'], GROUP_RELEASE_RESERVATION_STATUSES, true)) {
                $logGroupPurchaseId = (int) $groupPurchase['id'];
                break;
            }
        }

        if ($currentStatus === 'Reserved' && !empty($property['reserved_request_id'])) {
            return $currentStatus;
        }
    }

    if ($currentStatus !== $targetStatus) {
        $updatePropertyStatement = $pdo->prepare('UPDATE properties SET status = :status WHERE id = :id');
        $updatePropertyStatement->execute([
            'status' => $targetStatus,
            'id' => $propertyId,
        ]);

        if ($logGroupPurchaseId !== null) {
            $description = match ($targetStatus) {
                'Reserved' => 'Property changed to Reserved after group application submitted.',
                'Sold' => 'Property changed to Sold after funding completed.',
                'Available' => 'Property released back to Available after application rejected/cancelled.',
                default => 'Property status synchronized from group purchase.',
            };
            $action = match ($targetStatus) {
                'Reserved' => 'property_reserved',
                'Sold' => 'property_sold',
                'Available' => 'property_released',
                default => 'property_status_synced',
            };

            log_group_purchase($pdo, $logGroupPurchaseId, $userId, $action, $description);
            if ($targetStatus === 'Reserved') {
                create_group_purchase_notifications($pdo, $logGroupPurchaseId, 'property_reserved');
            } elseif ($targetStatus === 'Sold') {
                create_group_purchase_notifications($pdo, $logGroupPurchaseId, 'property_sold');
                create_group_purchase_notifications($pdo, $logGroupPurchaseId, 'property_completed');
            }
        }
    }

    return $targetStatus;
}

function sync_all_group_purchase_property_statuses(PDO $pdo, ?int $userId = null): void
{
    $statement = $pdo->query('SELECT DISTINCT property_id FROM group_purchases');

    foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $propertyId) {
        sync_property_status_from_group_purchase($pdo, (int) $propertyId, $userId);
    }
}

function reserve_property_for_group_purchase(PDO $pdo, int $propertyId): bool
{
    $statement = $pdo->prepare(
        'UPDATE properties
         SET status = :reserved
         WHERE id = :id AND status = :available'
    );
    $statement->execute([
        'reserved' => 'Reserved',
        'available' => 'Available',
        'id' => $propertyId,
    ]);

    return $statement->rowCount() > 0;
}

function property_has_active_group_purchase(PDO $pdo, int $propertyId, ?int $excludeGroupPurchaseId = null): bool
{
    $params = ['property_id' => $propertyId];
    $placeholders = [];

    foreach (GROUP_ACTIVE_RESERVATION_STATUSES as $index => $status) {
        $key = 'status_' . $index;
        $placeholders[] = ':' . $key;
        $params[$key] = $status;
    }

    $excludeSql = '';
    if ($excludeGroupPurchaseId !== null) {
        $excludeSql = ' AND id <> :exclude_id';
        $params['exclude_id'] = $excludeGroupPurchaseId;
    }

    $statement = $pdo->prepare(
        'SELECT id
         FROM group_purchases
         WHERE property_id = :property_id
           AND status IN (' . implode(',', $placeholders) . ')' . $excludeSql . '
         LIMIT 1'
    );
    $statement->execute($params);

    return (bool) $statement->fetchColumn();
}

function release_property_if_no_active_group_purchase(PDO $pdo, int $propertyId, ?int $excludeGroupPurchaseId = null): bool
{
    if (property_has_active_group_purchase($pdo, $propertyId, $excludeGroupPurchaseId)) {
        return false;
    }

    $statement = $pdo->prepare(
        'UPDATE properties
         SET status = :available
         WHERE id = :id AND status = :reserved'
    );
    $statement->execute([
        'available' => 'Available',
        'reserved' => 'Reserved',
        'id' => $propertyId,
    ]);

    return $statement->rowCount() > 0;
}

function mark_property_sold_after_group_completion(PDO $pdo, int $propertyId): bool
{
    $statement = $pdo->prepare(
        'UPDATE properties
         SET status = :sold
         WHERE id = :id'
    );
    $statement->execute([
        'sold' => 'Sold',
        'id' => $propertyId,
    ]);

    return $statement->rowCount() > 0;
}

function get_active_group_purchase_for_property(PDO $pdo, int $propertyId): ?array
{
    $params = ['property_id' => $propertyId];
    $placeholders = [];

    foreach (GROUP_ACTIVE_RESERVATION_STATUSES as $index => $status) {
        $key = 'status_' . $index;
        $placeholders[] = ':' . $key;
        $params[$key] = $status;
    }

    $statement = $pdo->prepare(
        'SELECT id, group_code, group_name, status
         FROM group_purchases
         WHERE property_id = :property_id
           AND status IN (' . implode(',', $placeholders) . ')
         ORDER BY created_at DESC
         LIMIT 1'
    );
    $statement->execute($params);
    $groupPurchase = $statement->fetch();

    return $groupPurchase ?: null;
}

function get_group_purchase(PDO $pdo, int $groupPurchaseId): ?array
{
    $statement = $pdo->prepare(
        'SELECT group_purchases.*, properties.title AS property_title, properties.property_code, properties.location, properties.status AS property_status,
                properties.featured_image, users.name AS created_by_name, approver.name AS approved_by_name,
                group_users.full_name AS group_user_name, group_users.email AS group_user_email
         FROM group_purchases
         INNER JOIN properties ON properties.id = group_purchases.property_id
         LEFT JOIN users ON users.id = group_purchases.created_by
         LEFT JOIN users AS approver ON approver.id = group_purchases.approved_by
         LEFT JOIN group_users ON group_users.id = group_purchases.group_user_id
         WHERE group_purchases.id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => $groupPurchaseId]);
    $groupPurchase = $statement->fetch();

    return $groupPurchase ?: null;
}

function get_group_leader(PDO $pdo, int $groupPurchaseId): ?array
{
    $statement = $pdo->prepare('SELECT * FROM group_leaders WHERE group_purchase_id = :group_purchase_id LIMIT 1');
    $statement->execute(['group_purchase_id' => $groupPurchaseId]);
    $leader = $statement->fetch();

    return $leader ?: null;
}

function get_group_contributors(PDO $pdo, int $groupPurchaseId): array
{
    $statement = $pdo->prepare('SELECT * FROM group_contributors WHERE group_purchase_id = :group_purchase_id ORDER BY id ASC');
    $statement->execute(['group_purchase_id' => $groupPurchaseId]);

    return $statement->fetchAll();
}

function buyer_owns_group_purchase(PDO $pdo, int $groupPurchaseId, int $groupUserId): bool
{
    $statement = $pdo->prepare(
        'SELECT id
         FROM group_purchases
         WHERE id = :group_purchase_id
           AND group_user_id = :group_user_id
         LIMIT 1'
    );
    $statement->execute([
        'group_purchase_id' => $groupPurchaseId,
        'group_user_id' => $groupUserId,
    ]);

    return (bool) $statement->fetchColumn();
}

function get_buyer_group_purchase_ids(PDO $pdo, int $groupUserId): array
{
    $statement = $pdo->prepare(
        'SELECT group_purchases.id
         FROM group_purchases
         INNER JOIN properties ON properties.id = group_purchases.property_id
         WHERE group_purchases.group_user_id = :group_user_id
         ORDER BY group_purchases.created_at DESC'
    );
    $statement->execute([
        'group_user_id' => $groupUserId,
    ]);

    return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

function get_buyer_group_purchase(PDO $pdo, int $groupPurchaseId, int $groupUserId): ?array
{
    $statement = $pdo->prepare(
        'SELECT group_purchases.*, properties.title AS property_title, properties.property_code, properties.location, properties.status AS property_status,
                properties.featured_image, users.name AS created_by_name, approver.name AS approved_by_name,
                group_users.full_name AS group_user_name, group_users.email AS group_user_email
         FROM group_purchases
         INNER JOIN properties ON properties.id = group_purchases.property_id
         LEFT JOIN users ON users.id = group_purchases.created_by
         LEFT JOIN users AS approver ON approver.id = group_purchases.approved_by
         LEFT JOIN group_users ON group_users.id = group_purchases.group_user_id
         WHERE group_purchases.id = :group_purchase_id
           AND group_purchases.group_user_id = :group_user_id
         LIMIT 1'
    );
    $statement->execute([
        'group_purchase_id' => $groupPurchaseId,
        'group_user_id' => $groupUserId,
    ]);
    $groupPurchase = $statement->fetch();

    return $groupPurchase ?: null;
}

function buyer_can_access_group_purchase(PDO $pdo, int $groupPurchaseId, int $groupUserId, string $groupUserEmail = ''): bool
{
    return buyer_owns_group_purchase($pdo, $groupPurchaseId, $groupUserId);
}

function get_group_purchase_buyer_recipient_ids(PDO $pdo, int $groupPurchaseId): array
{
    $groupPurchase = get_group_purchase($pdo, $groupPurchaseId);

    if (!$groupPurchase) {
        return [];
    }

    $recipientIds = [];
    $leaderBuyerId = (int) ($groupPurchase['group_user_id'] ?? 0);

    if ($leaderBuyerId > 0) {
        $recipientIds[$leaderBuyerId] = true;
    }

    return array_keys($recipientIds);
}

function get_group_documents(PDO $pdo, int $groupPurchaseId): array
{
    $statement = $pdo->prepare(
        'SELECT group_documents.*, users.name AS uploaded_by_name
         FROM group_documents
         LEFT JOIN users ON users.id = group_documents.uploaded_by
         WHERE group_documents.group_purchase_id = :group_purchase_id
         ORDER BY group_documents.created_at DESC'
    );
    $statement->execute(['group_purchase_id' => $groupPurchaseId]);

    return $statement->fetchAll();
}

function get_group_logs(PDO $pdo, int $groupPurchaseId): array
{
    $statement = $pdo->prepare(
        'SELECT group_purchase_logs.*, users.name AS user_name
         FROM group_purchase_logs
         LEFT JOIN users ON users.id = group_purchase_logs.user_id
         WHERE group_purchase_logs.group_purchase_id = :group_purchase_id
         ORDER BY group_purchase_logs.created_at DESC'
    );
    $statement->execute(['group_purchase_id' => $groupPurchaseId]);

    return $statement->fetchAll();
}

function recalculate_group_totals(PDO $pdo, int $groupPurchaseId, ?int $userId = null): void
{
    $summaryStatement = $pdo->prepare(
        'SELECT COALESCE(SUM(expected_amount), 0) AS expected_total, COALESCE(SUM(paid_amount), 0) AS paid_total
         FROM group_contributors
         WHERE group_purchase_id = :group_purchase_id'
    );
    $summaryStatement->execute(['group_purchase_id' => $groupPurchaseId]);
    $summary = $summaryStatement->fetch() ?: ['expected_total' => 0, 'paid_total' => 0];

    $groupPurchase = get_group_purchase($pdo, $groupPurchaseId);
    $status = $groupPurchase['status'] ?? 'Submitted';
    $target = (float) ($groupPurchase['total_property_cost'] ?? 0);
    $paidTotal = (float) $summary['paid_total'];

    if ($status === 'Suspended') {
        // Keep suspended applications suspended until an admin resumes funding.
    } elseif ($target > 0 && $paidTotal >= $target && !in_array($status, ['Documentation Stage', 'Completed'], true)) {
        $status = 'Funding Complete';
    } elseif ($paidTotal > 0 && in_array($status, ['Approved', 'Submitted', 'Pending Review'], true)) {
        $status = 'Funding Started';
    }

    $updateStatement = $pdo->prepare(
        'UPDATE group_purchases
         SET total_expected_amount = :total_expected_amount,
             total_paid_amount = :total_paid_amount,
             status = :status
         WHERE id = :id'
    );
    $updateStatement->execute([
        'total_expected_amount' => number_format((float) $summary['expected_total'], 2, '.', ''),
        'total_paid_amount' => number_format($paidTotal, 2, '.', ''),
        'status' => $status,
        'id' => $groupPurchaseId,
    ]);

    if ($groupPurchase) {
        sync_property_status_from_group_purchase($pdo, (int) $groupPurchase['property_id'], $userId);
    }
}
