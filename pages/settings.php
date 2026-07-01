<?php
$page_title = 'Settings';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/settings_helpers.php';
require_once __DIR__ . '/../includes/email_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_settings_schema($pdo);
ensure_email_schema($pdo);

$errors = [];
$success = '';
$testEmailDebug = null;
$activeTab = trim((string) ($_POST['active_tab'] ?? ($_GET['tab'] ?? 'general')));
$currentUserId = (int) $_SESSION['user_id'];
$hasUserPhone = user_has_column($pdo, 'phone');

$userStatement = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
$userStatement->execute(['id' => $currentUserId]);
$currentUser = $userStatement->fetch();

if (!$currentUser) {
    exit('Admin account not found.');
}

$settings = get_all_settings($pdo);
$settingsFormToken = generateFormToken('admin_settings');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $submittedTab = trim((string) ($_POST['active_tab'] ?? 'general')) ?: 'general';
    $settingsFormKey = 'admin_settings';

    if (!validateFormToken($settingsFormKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
        $action = '';
    }

    if ($action === 'save_system_settings') {
        $activeTab = trim((string) ($_POST['active_tab'] ?? 'general')) ?: 'general';
        $companyName = trim((string) ($_POST['company_name'] ?? $settings['company_name']));
        $companyShortName = trim((string) ($_POST['company_short_name'] ?? $settings['company_short_name']));
        $companyEmail = trim((string) ($_POST['company_email'] ?? $settings['company_email']));
        $companyPhone = trim((string) ($_POST['company_phone'] ?? $settings['company_phone']));
        $companyAddress = trim((string) ($_POST['company_address'] ?? $settings['company_address']));
        $defaultCurrency = strtoupper(trim((string) ($_POST['default_currency'] ?? $settings['default_currency'])));
        $timezone = trim((string) ($_POST['timezone'] ?? $settings['timezone']));
        $dateFormat = trim((string) ($_POST['date_format'] ?? $settings['date_format']));
        $recordsPerPage = (int) ($_POST['records_per_page'] ?? $settings['records_per_page']);
        $adminNotificationEmail = trim((string) ($_POST['admin_notification_email'] ?? $settings['admin_notification_email']));
        $enableEmailNotifications = array_key_exists('enable_email_notifications', $_POST) ? '1' : (string) $settings['enable_email_notifications'];
        $enableDashboardNotifications = array_key_exists('enable_dashboard_notifications', $_POST) ? '1' : (string) $settings['enable_dashboard_notifications'];

        if ($activeTab === 'notifications') {
            $enableEmailNotifications = !empty($_POST['enable_email_notifications']) ? '1' : '0';
            $enableDashboardNotifications = !empty($_POST['enable_dashboard_notifications']) ? '1' : '0';
        }

        if ($companyName === '') {
            $errors[] = 'Company name is required.';
        }

        if ($companyShortName === '') {
            $errors[] = 'Short name is required.';
        }

        if ($companyEmail !== '' && !filter_var($companyEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid company email address.';
        }

        if ($adminNotificationEmail !== '' && !filter_var($adminNotificationEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid admin notification email address.';
        }

        if ($defaultCurrency === '' || strlen($defaultCurrency) > 12) {
            $errors[] = 'Enter a valid default currency.';
        }

        if ($recordsPerPage < 5 || $recordsPerPage > 200) {
            $errors[] = 'Records per page must be between 5 and 200.';
        }

        $logoPath = $settings['company_logo'];
        [$uploadedLogo, $uploadError] = validate_and_upload_company_logo($_FILES['company_logo'] ?? [], $logoPath ?: null);
        if ($uploadError !== null) {
            $errors[] = $uploadError;
        } elseif ($uploadedLogo !== null) {
            $logoPath = $uploadedLogo;
        }

        if ($errors === []) {
            update_setting($pdo, 'company_name', $companyName);
            update_setting($pdo, 'company_short_name', $companyShortName);
            update_setting($pdo, 'company_logo', $logoPath);
            update_setting($pdo, 'company_email', $companyEmail);
            update_setting($pdo, 'company_phone', $companyPhone);
            update_setting($pdo, 'company_address', $companyAddress);
            update_setting($pdo, 'default_currency', $defaultCurrency);
            update_setting($pdo, 'timezone', $timezone);
            update_setting($pdo, 'date_format', $dateFormat);
            update_setting($pdo, 'records_per_page', (string) $recordsPerPage);
            update_setting($pdo, 'admin_notification_email', $adminNotificationEmail);
            update_setting($pdo, 'enable_email_notifications', $enableEmailNotifications);
            update_setting($pdo, 'enable_dashboard_notifications', $enableDashboardNotifications);

            invalidateFormToken('admin_settings');
            header('Location: ' . app_url('pages/settings.php?saved=1&tab=' . urlencode($activeTab)));
            exit;
        }
    }

    if ($action === 'save_profile') {
        $activeTab = 'profile';
        $fullName = trim((string) ($_POST['admin_full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['admin_email'] ?? '')));
        $phone = trim((string) ($_POST['admin_phone'] ?? ''));

        if ($fullName === '') {
            $errors[] = 'Full name is required.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid admin email address.';
        }

        if ($errors === []) {
            $emailStatement = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1');
            $emailStatement->execute([
                'email' => $email,
                'id' => $currentUserId,
            ]);

            if ($emailStatement->fetch()) {
                $errors[] = 'Another admin account already uses this email address.';
            }
        }

        if ($errors === []) {
            if ($hasUserPhone) {
                $statement = $pdo->prepare('UPDATE users SET name = :name, email = :email, phone = :phone WHERE id = :id');
                $statement->execute([
                    'name' => $fullName,
                    'email' => $email,
                    'phone' => $phone,
                    'id' => $currentUserId,
                ]);
            } else {
                $statement = $pdo->prepare('UPDATE users SET name = :name, email = :email WHERE id = :id');
                $statement->execute([
                    'name' => $fullName,
                    'email' => $email,
                    'id' => $currentUserId,
                ]);
            }

            $_SESSION['name'] = $fullName;
            invalidateFormToken('admin_settings');
            header('Location: ' . app_url('pages/settings.php?profile_saved=1&tab=profile'));
            exit;
        }
    }

    if ($action === 'change_password') {
        $activeTab = 'security';
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $errors[] = 'Complete all password fields.';
        } elseif (!password_verify($currentPassword, $currentUser['password'])) {
            $errors[] = 'Current password is incorrect.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'New password and confirmation do not match.';
        } elseif (strlen($newPassword) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        } elseif (!preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/\d/', $newPassword)) {
            $errors[] = 'New password must include at least one letter and one number.';
        }

        if ($errors === []) {
            $statement = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
            $statement->execute([
                'password' => password_hash($newPassword, PASSWORD_DEFAULT),
                'id' => $currentUserId,
            ]);

            invalidateFormToken('admin_settings');
            header('Location: ' . app_url('pages/settings.php?password_saved=1&tab=security'));
            exit;
        }
    }

    if (in_array($action, ['save_email_settings', 'send_test_email'], true)) {
        $activeTab = 'notifications';
        $smtpHost = trim((string) ($_POST['smtp_host'] ?? ''));
        $smtpPort = (int) ($_POST['smtp_port'] ?? 587);
        $smtpUsername = trim((string) ($_POST['smtp_username'] ?? ''));
        $smtpPassword = (string) ($_POST['smtp_password'] ?? '');
        $smtpEncryption = strtolower(trim((string) ($_POST['smtp_encryption'] ?? 'tls')));
        $smtpFromEmail = trim((string) ($_POST['smtp_from_email'] ?? ''));
        $smtpFromName = trim((string) ($_POST['smtp_from_name'] ?? ($settings['company_name'] ?? 'HIG')));
        $emailSendingEnabled = !empty($_POST['email_sending_enabled']) ? '1' : '0';
        $enableDashboardNotifications = !empty($_POST['enable_dashboard_notifications']) ? '1' : '0';
        $smtpDebugEnabled = !empty($_POST['smtp_debug_enabled']) ? '1' : '0';
        $adminNotificationEmail = trim((string) ($_POST['admin_notification_email'] ?? ''));
        $testEmail = $action === 'send_test_email' ? trim((string) ($_POST['test_email'] ?? '')) : '';

        if ($smtpPort < 1 || $smtpPort > 65535) {
            $errors[] = 'SMTP port must be between 1 and 65535.';
        }

        if (!in_array($smtpEncryption, ['', 'tls', 'ssl'], true)) {
            $errors[] = 'Select a valid SMTP encryption option.';
        }

        if ($adminNotificationEmail !== '' && !filter_var($adminNotificationEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid admin notification email address.';
        }

        if ($emailSendingEnabled === '1') {
            if ($smtpHost === '') {
                $errors[] = 'SMTP host is required when email sending is enabled.';
            }

            if (!filter_var($smtpFromEmail, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'A valid SMTP from email is required.';
            }
        }

        if ($action === 'send_test_email') {
            if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Enter a valid test email address.';
            }

            if ($emailSendingEnabled !== '1') {
                $errors[] = 'Email sending must be enabled before sending a test email.';
            }

            if ($smtpHost === '' || $smtpPort < 1 || $smtpUsername === '' || $smtpPassword === '' || !filter_var($smtpFromEmail, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Email could not be sent. Please check SMTP settings.';
            }

            $phpmailerError = get_phpmailer_load_error();
            if ($phpmailerError !== null) {
                $errors[] = $phpmailerError;
            }

            if ($errors !== [] && filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
                log_email_attempt($pdo, $testEmail, 'HIG OS test email', 'failed', implode(' ', $errors));
                $testEmailDebug = [
                    'SMTP host' => $smtpHost,
                    'SMTP port' => (string) $smtpPort,
                    'SMTP encryption' => $smtpEncryption !== '' ? $smtpEncryption : 'none',
                    'From email' => $smtpFromEmail,
                    'Recipient email' => $testEmail,
                    'PHPMailer ErrorInfo' => implode(' ', $errors),
                ];
            }
        }

        if ($errors === []) {
            update_setting($pdo, 'admin_notification_email', $adminNotificationEmail);
            update_setting($pdo, 'enable_email_notifications', $emailSendingEnabled);
            update_setting($pdo, 'enable_dashboard_notifications', $enableDashboardNotifications);
            update_setting($pdo, 'email_sending_enabled', $emailSendingEnabled);
            update_setting($pdo, 'smtp_host', $smtpHost);
            update_setting($pdo, 'smtp_port', (string) $smtpPort);
            update_setting($pdo, 'smtp_username', $smtpUsername);
            update_setting($pdo, 'smtp_password', $smtpPassword);
            update_setting($pdo, 'smtp_encryption', $smtpEncryption);
            update_setting($pdo, 'smtp_from_email', $smtpFromEmail);
            update_setting($pdo, 'smtp_from_name', $smtpFromName);
            update_setting($pdo, 'smtp_debug_enabled', $smtpDebugEnabled);

            if ($action === 'send_test_email') {
                $testEmailResult = send_system_email_with_result($testEmail, 'HIG OS test email', "Hello,\n\nYour HIG OS SMTP settings are working.", true);

                if ($testEmailResult['sent']) {
                    invalidateFormToken('admin_settings');
                    header('Location: ' . app_url('pages/settings.php?test_email_sent=1&tab=notifications'));
                    exit;
                } else {
                    $errors[] = (string) $testEmailResult['message'];
                    $testEmailDebug = $testEmailResult['debug'];
                    if ((string) $smtpDebugEnabled === '1' && (string) $testEmailResult['smtp_debug_output'] !== '') {
                        $testEmailDebug['SMTP debug output'] = (string) $testEmailResult['smtp_debug_output'];
                    }
                }
            } else {
                invalidateFormToken('admin_settings');
                header('Location: ' . app_url('pages/settings.php?saved=1&tab=notifications'));
                exit;
            }
        }
    }
}

if (isset($_GET['saved']) && $_GET['saved'] === '1') {
    $success = 'System settings updated successfully.';
}

if (isset($_GET['profile_saved']) && $_GET['profile_saved'] === '1') {
    $success = 'Admin profile updated successfully.';
}

if (isset($_GET['password_saved']) && $_GET['password_saved'] === '1') {
    $success = 'Password updated successfully.';
}

if (isset($_GET['test_email_sent']) && $_GET['test_email_sent'] === '1') {
    $success = 'Test email sent successfully.';
}

$settings = get_all_settings($pdo);

$userStatement->execute(['id' => $currentUserId]);
$currentUser = $userStatement->fetch();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Admin Settings</span>
                <h1>Settings Center</h1>
                <p>Manage company branding, system preferences, notifications, admin profile, and password security.</p>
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
            <div class="alert alert-success"><?php echo e($success); ?></div>
        <?php endif; ?>

        <?php if (is_array($testEmailDebug) && $testEmailDebug !== []): ?>
            <div class="alert alert-secondary">
                <strong>Admin test email diagnostics</strong>
                <dl class="row mb-0 mt-2">
                    <?php foreach ($testEmailDebug as $label => $value): ?>
                        <?php if ($label === 'SMTP debug output'): ?>
                            <dt class="col-sm-3"><?php echo e((string) $label); ?></dt>
                            <dd class="col-sm-9"><pre class="mb-0 small"><?php echo e((string) $value); ?></pre></dd>
                        <?php else: ?>
                            <dt class="col-sm-3"><?php echo e((string) $label); ?></dt>
                            <dd class="col-sm-9"><?php echo e((string) $value); ?></dd>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </dl>
            </div>
        <?php endif; ?>

        <section class="settings-shell">
            <aside class="settings-preview-card">
                <div class="settings-logo-preview">
                    <?php echo render_company_mark($pdo, 'brand-logo brand-logo-login'); ?>
                </div>
                <h2><?php echo e((string) ($settings['company_name'] ?? 'HIG')); ?></h2>
                <p><?php echo e($settings['company_email'] ?: 'Company email not set'); ?></p>
                <small><?php echo e($settings['company_phone'] ?: 'Phone not set'); ?></small>
            </aside>

            <div class="dashboard-panel module-panel settings-panel">
                <ul class="nav nav-pills settings-tabs" id="settingsTabs" role="tablist">
                    <?php
                    $tabs = [
                        'general' => ['General Settings', 'bi-sliders'],
                        'branding' => ['Branding', 'bi-palette'],
                        'company' => ['Company Info', 'bi-building'],
                        'profile' => ['Admin Profile', 'bi-person-badge'],
                        'security' => ['Security / Password', 'bi-shield-lock'],
                        'preferences' => ['Preferences', 'bi-gear'],
                        'notifications' => ['Email & SMTP Settings', 'bi-envelope-gear'],
                    ];
                    ?>
                    <?php foreach ($tabs as $key => $tab): ?>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?php echo $activeTab === $key ? 'active' : ''; ?>" id="<?php echo e($key); ?>-tab" data-bs-toggle="pill" data-bs-target="#<?php echo e($key); ?>-pane" type="button" role="tab">
                                <i class="bi <?php echo e($tab[1]); ?>"></i> <?php echo e($tab[0]); ?>
                            </button>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div class="tab-content settings-tab-content">
                    <div class="tab-pane fade <?php echo $activeTab === 'general' ? 'show active' : ''; ?>" id="general-pane" role="tabpanel">
                        <form method="post" enctype="multipart/form-data" action="<?php echo e(app_url('pages/settings.php')); ?>" class="settings-form" data-prevent-double-submit>
                            <input type="hidden" name="form_token" value="<?php echo e($settingsFormToken); ?>">
                            <input type="hidden" name="action" value="save_system_settings">
                            <input type="hidden" name="active_tab" value="general">
                            <div class="settings-section-heading">
                                <span class="page-kicker">General</span>
                                <h2>Core System Identity</h2>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="company_name">Company Name</label>
                                    <input class="form-control" id="company_name" name="company_name" value="<?php echo e((string) $settings['company_name']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="company_short_name">Short Name / Display Name</label>
                                    <input class="form-control" id="company_short_name" name="company_short_name" value="<?php echo e((string) $settings['company_short_name']); ?>" required>
                                </div>
                            </div>
                            <div class="settings-save-row">
                                <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle"></i> Save Settings</button>
                            </div>
                    </div>

                    <div class="tab-pane fade <?php echo $activeTab === 'branding' ? 'show active' : ''; ?>" id="branding-pane" role="tabpanel">
                            <input type="hidden" name="active_tab" value="branding">
                            <div class="settings-section-heading">
                                <span class="page-kicker">Branding</span>
                                <h2>Company Logo</h2>
                            </div>
                            <div class="settings-logo-grid">
                                <div class="settings-logo-current">
                                    <span>Current Logo</span>
                                    <div class="settings-logo-box">
                                        <?php echo render_company_mark($pdo, 'brand-logo brand-logo-login'); ?>
                                    </div>
                                </div>
                                <div>
                                    <label class="form-label" for="company_logo">Upload Logo</label>
                                    <input class="form-control" type="file" id="company_logo" name="company_logo" accept=".png,.jpg,.jpeg,.webp,.svg,image/png,image/jpeg,image/webp,image/svg+xml" data-logo-preview-input data-preview-target="#newLogoPreview">
                                    <small class="text-muted d-block mt-2">PNG, JPG, JPEG, WebP, or SVG. Maximum size 2MB.</small>
                                    <div class="settings-logo-box settings-logo-new mt-3" id="newLogoPreview">
                                        <span class="text-muted">New logo preview</span>
                                    </div>
                                </div>
                            </div>
                            <div class="settings-save-row">
                                <button class="btn btn-primary" type="submit"><i class="bi bi-cloud-arrow-up"></i> Save Branding</button>
                            </div>
                    </div>

                    <div class="tab-pane fade <?php echo $activeTab === 'company' ? 'show active' : ''; ?>" id="company-pane" role="tabpanel">
                            <input type="hidden" name="active_tab" value="company">
                            <div class="settings-section-heading">
                                <span class="page-kicker">Company Info</span>
                                <h2>Contact Details</h2>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="company_email">Company Email</label>
                                    <input class="form-control" type="email" id="company_email" name="company_email" value="<?php echo e((string) $settings['company_email']); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="company_phone">Company Phone</label>
                                    <input class="form-control" id="company_phone" name="company_phone" value="<?php echo e((string) $settings['company_phone']); ?>">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="company_address">Company Address</label>
                                    <textarea class="form-control" id="company_address" name="company_address" rows="4"><?php echo e((string) $settings['company_address']); ?></textarea>
                                </div>
                            </div>
                            <div class="settings-save-row">
                                <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle"></i> Save Company Info</button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane fade <?php echo $activeTab === 'profile' ? 'show active' : ''; ?>" id="profile-pane" role="tabpanel">
                        <form method="post" action="<?php echo e(app_url('pages/settings.php')); ?>" class="settings-form" data-prevent-double-submit>
                            <input type="hidden" name="form_token" value="<?php echo e($settingsFormToken); ?>">
                            <input type="hidden" name="action" value="save_profile">
                            <input type="hidden" name="active_tab" value="profile">
                            <div class="settings-section-heading">
                                <span class="page-kicker">Admin Profile</span>
                                <h2>Your Account</h2>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="admin_full_name">Full Name</label>
                                    <input class="form-control" id="admin_full_name" name="admin_full_name" value="<?php echo e($currentUser['name']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="admin_email">Email</label>
                                    <input class="form-control" type="email" id="admin_email" name="admin_email" value="<?php echo e($currentUser['email']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="admin_phone">Phone Number</label>
                                    <input class="form-control" id="admin_phone" name="admin_phone" value="<?php echo e($hasUserPhone ? (string) ($currentUser['phone'] ?? '') : 'Phone field is not configured for admin accounts'); ?>" <?php echo $hasUserPhone ? '' : 'disabled'; ?>>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Role</label>
                                    <input class="form-control" value="<?php echo e(ucfirst((string) $currentUser['role'])); ?>" disabled>
                                </div>
                            </div>
                            <div class="settings-save-row">
                                <button class="btn btn-primary" type="submit"><i class="bi bi-person-check"></i> Save Profile</button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane fade <?php echo $activeTab === 'security' ? 'show active' : ''; ?>" id="security-pane" role="tabpanel">
                        <form method="post" action="<?php echo e(app_url('pages/settings.php')); ?>" class="settings-form" data-prevent-double-submit>
                            <input type="hidden" name="form_token" value="<?php echo e($settingsFormToken); ?>">
                            <input type="hidden" name="action" value="change_password">
                            <input type="hidden" name="active_tab" value="security">
                            <div class="settings-section-heading">
                                <span class="page-kicker">Security</span>
                                <h2>Change Password</h2>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label" for="current_password">Current Password</label>
                                    <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="new_password">New Password</label>
                                    <input class="form-control" type="password" id="new_password" name="new_password" autocomplete="new-password">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="confirm_password">Confirm New Password</label>
                                    <input class="form-control" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password">
                                </div>
                            </div>
                            <small class="text-muted d-block mt-3">Use at least 8 characters with at least one letter and one number.</small>
                            <div class="settings-save-row">
                                <button class="btn btn-primary" type="submit"><i class="bi bi-shield-check"></i> Update Password</button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane fade <?php echo $activeTab === 'preferences' ? 'show active' : ''; ?>" id="preferences-pane" role="tabpanel">
                        <form method="post" enctype="multipart/form-data" action="<?php echo e(app_url('pages/settings.php')); ?>" class="settings-form" data-prevent-double-submit>
                            <input type="hidden" name="form_token" value="<?php echo e($settingsFormToken); ?>">
                            <input type="hidden" name="action" value="save_system_settings">
                            <input type="hidden" name="active_tab" value="preferences">
                            <input type="hidden" name="company_name" value="<?php echo e((string) $settings['company_name']); ?>">
                            <input type="hidden" name="company_short_name" value="<?php echo e((string) $settings['company_short_name']); ?>">
                            <input type="hidden" name="company_email" value="<?php echo e((string) $settings['company_email']); ?>">
                            <input type="hidden" name="company_phone" value="<?php echo e((string) $settings['company_phone']); ?>">
                            <input type="hidden" name="company_address" value="<?php echo e((string) $settings['company_address']); ?>">
                            <div class="settings-section-heading">
                                <span class="page-kicker">System Preferences</span>
                                <h2>Future-Ready Defaults</h2>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label" for="default_currency">Default Currency</label>
                                    <input class="form-control" id="default_currency" name="default_currency" value="<?php echo e((string) $settings['default_currency']); ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="timezone">Timezone</label>
                                    <input class="form-control" id="timezone" name="timezone" value="<?php echo e((string) $settings['timezone']); ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="date_format">Date Format</label>
                                    <input class="form-control" id="date_format" name="date_format" value="<?php echo e((string) $settings['date_format']); ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="records_per_page">Records Per Page</label>
                                    <input class="form-control" type="number" min="5" max="200" id="records_per_page" name="records_per_page" value="<?php echo e((string) $settings['records_per_page']); ?>">
                                </div>
                            </div>
                            <div class="settings-save-row">
                                <button class="btn btn-primary" type="submit"><i class="bi bi-gear"></i> Save Preferences</button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane fade <?php echo $activeTab === 'notifications' ? 'show active' : ''; ?>" id="notifications-pane" role="tabpanel">
                        <form method="post" action="<?php echo e(app_url('pages/settings.php')); ?>" class="settings-form" data-prevent-double-submit>
                            <input type="hidden" name="form_token" value="<?php echo e($settingsFormToken); ?>">
                            <input type="hidden" name="active_tab" value="notifications">
                            <div class="settings-section-heading">
                                <span class="page-kicker">Email Configuration</span>
                                <h2>Email &amp; SMTP Settings</h2>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="admin_notification_email">Admin Notification Email</label>
                                    <input class="form-control" type="email" id="admin_notification_email" name="admin_notification_email" value="<?php echo e((string) $settings['admin_notification_email']); ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="smtp_host">SMTP Host</label>
                                    <input class="form-control" id="smtp_host" name="smtp_host" value="<?php echo e((string) $settings['smtp_host']); ?>" placeholder="smtp.example.com">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="smtp_port">SMTP Port</label>
                                    <input class="form-control" type="number" min="1" max="65535" id="smtp_port" name="smtp_port" value="<?php echo e((string) $settings['smtp_port']); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="smtp_username">SMTP Username</label>
                                    <input class="form-control" id="smtp_username" name="smtp_username" value="<?php echo e((string) $settings['smtp_username']); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="smtp_password">SMTP Password</label>
                                    <input class="form-control" type="password" id="smtp_password" name="smtp_password" value="<?php echo e((string) $settings['smtp_password']); ?>" autocomplete="new-password">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="smtp_encryption">Encryption</label>
                                    <select class="form-select" id="smtp_encryption" name="smtp_encryption">
                                        <?php foreach (['tls' => 'TLS', 'ssl' => 'SSL', '' => 'None'] as $value => $label): ?>
                                            <option value="<?php echo e($value); ?>" <?php echo (string) $settings['smtp_encryption'] === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="smtp_from_email">From Email</label>
                                    <input class="form-control" type="email" id="smtp_from_email" name="smtp_from_email" value="<?php echo e((string) $settings['smtp_from_email']); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="smtp_from_name">From Name</label>
                                    <input class="form-control" id="smtp_from_name" name="smtp_from_name" value="<?php echo e((string) $settings['smtp_from_name']); ?>">
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="email_sending_enabled" name="email_sending_enabled" value="1" <?php echo (string) $settings['email_sending_enabled'] === '1' ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-bold" for="email_sending_enabled">Email Sending Enabled</label>
                                    </div>
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="enable_dashboard_notifications" name="enable_dashboard_notifications" value="1" <?php echo (string) $settings['enable_dashboard_notifications'] === '1' ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-bold" for="enable_dashboard_notifications">Dashboard Notifications</label>
                                    </div>
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="smtp_debug_enabled" name="smtp_debug_enabled" value="1" <?php echo (string) $settings['smtp_debug_enabled'] === '1' ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-bold" for="smtp_debug_enabled">SMTP Debug Mode</label>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="test_email">Test Email</label>
                                    <input class="form-control" type="email" id="test_email" name="test_email" placeholder="you@example.com">
                                </div>
                            </div>
                            <?php $phpmailerLoadError = get_phpmailer_load_error(); ?>
                            <?php if ($phpmailerLoadError !== null): ?>
                                <div class="alert alert-warning mt-3 mb-0">
                                    <?php echo e($phpmailerLoadError); ?>
                                </div>
                            <?php endif; ?>
                            <div class="settings-save-row">
                                <button class="btn btn-outline-primary" type="submit" name="action" value="send_test_email"><i class="bi bi-envelope-check"></i> Send Test Email</button>
                                <button class="btn btn-primary" type="submit" name="action" value="save_email_settings"><i class="bi bi-bell"></i> Save Email Settings</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.querySelector('[data-logo-preview-input]');
    const target = document.querySelector(input ? input.getAttribute('data-preview-target') : '');

    document.querySelectorAll('.settings-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            form.querySelectorAll('input[name="active_tab"]').forEach(function (tabInput) {
                const pane = tabInput.closest('.tab-pane');
                tabInput.disabled = !!pane && !pane.classList.contains('active');
            });
        });
    });

    if (!input || !target) {
        return;
    }

    input.addEventListener('change', function () {
        target.innerHTML = '<span class="text-muted">New logo preview</span>';
        const file = this.files && this.files[0];

        if (!file) {
            return;
        }

        const allowed = ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'];
        if (!allowed.includes(file.type) && !file.name.toLowerCase().endsWith('.svg')) {
            target.innerHTML = '<span class="text-danger">Unsupported logo file</span>';
            return;
        }

        const reader = new FileReader();
        reader.onload = function (event) {
            const image = document.createElement('img');
            image.className = 'brand-logo brand-logo-login';
            image.alt = 'New logo preview';
            image.src = event.target.result;
            target.innerHTML = '';
            target.appendChild(image);
        };
        reader.readAsDataURL(file);
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
