<?php

require_once __DIR__ . '/config.php';

const SETTINGS_UPLOAD_DIR = APP_ROOT . '/uploads/settings';
const SETTINGS_UPLOAD_PATH = 'uploads/settings';
const SETTINGS_LOGO_MAX_BYTES = 2097152;
const SETTINGS_LOGO_ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
const SETTINGS_LOGO_ALLOWED_MIME_TYPES = [
    'image/png' => 'png',
    'image/jpeg' => 'jpg',
    'image/webp' => 'webp',
    'image/svg+xml' => 'svg',
];

function ensure_settings_schema(PDO $pdo): void
{
    static $schemaEnsured = false;

    if ($schemaEnsured) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS system_settings (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            setting_key VARCHAR(120) NOT NULL,
            setting_value TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY system_settings_key_unique (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $defaults = get_default_settings();

    $statement = $pdo->prepare(
        'INSERT INTO system_settings (setting_key, setting_value)
         VALUES (:setting_key, :setting_value)
         ON DUPLICATE KEY UPDATE setting_key = setting_key'
    );

    foreach ($defaults as $key => $value) {
        $statement->execute([
            'setting_key' => $key,
            'setting_value' => $value,
        ]);
    }

    $schemaEnsured = true;
}

function get_default_settings(): array
{
    return [
        'company_name' => 'HIG',
        'company_short_name' => 'HIG',
        'company_logo' => '',
        'company_email' => '',
        'company_phone' => '',
        'company_address' => '',
        'default_currency' => 'NGN',
        'timezone' => 'Africa/Lagos',
        'date_format' => 'M j, Y',
        'records_per_page' => '25',
        'admin_notification_email' => '',
        'enable_email_notifications' => '0',
        'enable_dashboard_notifications' => '1',
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_username' => '',
        'smtp_password' => '',
        'smtp_encryption' => 'tls',
        'smtp_from_email' => '',
        'smtp_from_name' => 'HIG OS',
        'smtp_debug_enabled' => '0',
        'email_sending_enabled' => '0',
    ];
}

function get_all_settings(?PDO $pdo): array
{
    if (!$pdo instanceof PDO) {
        return get_default_settings();
    }

    if (isset($GLOBALS['hig_settings_cache']) && is_array($GLOBALS['hig_settings_cache'])) {
        return $GLOBALS['hig_settings_cache'];
    }

    ensure_settings_schema($pdo);

    $settings = get_default_settings();
    $statement = $pdo->query('SELECT setting_key, setting_value FROM system_settings');

    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $settings[(string) $row['setting_key']] = $row['setting_value'];
    }

    $GLOBALS['hig_settings_cache'] = $settings;

    return $GLOBALS['hig_settings_cache'];
}

function get_setting(?PDO $pdo, string $key, $default = null)
{
    if (!$pdo instanceof PDO) {
        return $default;
    }

    $statement = $pdo->prepare('SELECT setting_value FROM system_settings WHERE setting_key = :setting_key LIMIT 1');
    $statement->execute(['setting_key' => $key]);
    $value = $statement->fetchColumn();

    return $value !== false ? $value : $default;
}

function update_setting(PDO $pdo, string $key, $value): void
{
    ensure_settings_schema($pdo);

    $checkStatement = $pdo->prepare('SELECT id FROM system_settings WHERE setting_key = :setting_key LIMIT 1');
    $checkStatement->execute(['setting_key' => $key]);

    if ($checkStatement->fetchColumn() !== false) {
        $statement = $pdo->prepare(
            'UPDATE system_settings
             SET setting_value = :setting_value, updated_at = CURRENT_TIMESTAMP
             WHERE setting_key = :setting_key'
        );
    } else {
        $statement = $pdo->prepare(
            'INSERT INTO system_settings (setting_key, setting_value)
             VALUES (:setting_key, :setting_value)'
        );
    }

    $statement->execute([
        'setting_key' => $key,
        'setting_value' => $value,
    ]);

    unset($GLOBALS['hig_settings_cache']);
}

function get_company_name(?PDO $pdo): string
{
    $settings = get_all_settings($pdo);

    return trim((string) ($settings['company_name'] ?? 'HIG')) ?: 'HIG';
}

function get_company_short_name(?PDO $pdo): string
{
    $settings = get_all_settings($pdo);

    return trim((string) ($settings['company_short_name'] ?? 'HIG')) ?: 'HIG';
}

function get_company_logo(?PDO $pdo): ?string
{
    $settings = get_all_settings($pdo);
    $logo = trim((string) ($settings['company_logo'] ?? ''));

    return $logo !== '' ? $logo : null;
}

function render_company_mark(?PDO $pdo, string $class = 'brand-logo'): string
{
    $logo = get_company_logo($pdo);
    $shortName = get_company_short_name($pdo);

    if ($logo !== null) {
        return '<img class="' . e($class) . '" src="' . e(app_url($logo)) . '" alt="' . e($shortName) . ' logo">';
    }

    $initial = strtoupper(substr($shortName, 0, 1)) ?: 'H';

    return '<span class="brand-mark">' . e($initial) . '</span>';
}

function validate_and_upload_company_logo(array $file, ?string $oldLogoPath = null): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }

    $originalName = basename((string) ($file['name'] ?? ''));
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    $size = (int) ($file['size'] ?? 0);
    $tmpName = (string) ($file['tmp_name'] ?? '');

    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $size > SETTINGS_LOGO_MAX_BYTES) {
        return [null, 'Company logo must not exceed 2MB.'];
    }

    if ($error !== UPLOAD_ERR_OK) {
        return [null, 'Company logo could not be uploaded. Please choose the file again.'];
    }

    if (!in_array($extension, SETTINGS_LOGO_ALLOWED_EXTENSIONS, true)) {
        return [null, 'Company logo must be a PNG, JPG, JPEG, WebP, or SVG file.'];
    }

    $mimeType = is_file($tmpName) ? @mime_content_type($tmpName) : false;

    if ($extension === 'svg') {
        $contents = is_file($tmpName) ? (string) @file_get_contents($tmpName, false, null, 0, 512) : '';
        if (!str_contains(strtolower($contents), '<svg')) {
            return [null, 'SVG logo file is not valid.'];
        }
    } elseif (!is_string($mimeType) || !isset(SETTINGS_LOGO_ALLOWED_MIME_TYPES[$mimeType])) {
        return [null, 'Company logo must be a PNG, JPG, JPEG, WebP, or SVG file.'];
    }

    if (!is_dir(SETTINGS_UPLOAD_DIR)) {
        mkdir(SETTINGS_UPLOAD_DIR, 0755, true);
    }

    $safeExtension = $extension === 'jpeg' ? 'jpg' : $extension;
    $fileName = 'company-logo-' . bin2hex(random_bytes(8)) . '.' . $safeExtension;
    $destination = SETTINGS_UPLOAD_DIR . '/' . $fileName;

    if (!move_uploaded_file($tmpName, $destination)) {
        return [null, 'Company logo could not be saved. Please try again.'];
    }

    $newLogoPath = SETTINGS_UPLOAD_PATH . '/' . $fileName;

    if ($oldLogoPath !== null && $oldLogoPath !== '' && $oldLogoPath !== $newLogoPath) {
        delete_settings_upload_file($oldLogoPath);
    }

    return [$newLogoPath, null];
}

function delete_settings_upload_file(?string $filePath): void
{
    if ($filePath === null || $filePath === '') {
        return;
    }

    $uploadRoot = realpath(SETTINGS_UPLOAD_DIR);
    $targetPath = realpath(APP_ROOT . '/' . ltrim($filePath, '/\\'));

    if (!$uploadRoot || !$targetPath) {
        return;
    }

    if (str_starts_with($targetPath, $uploadRoot . DIRECTORY_SEPARATOR) && is_file($targetPath)) {
        @unlink($targetPath);
    }
}

function user_has_column(PDO $pdo, string $column): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $column)) {
        return false;
    }

    $statement = $pdo->query("SHOW COLUMNS FROM users LIKE " . $pdo->quote($column));

    return (bool) $statement->fetch();
}
