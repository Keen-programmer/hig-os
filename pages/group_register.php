<?php
$page_title = 'HIG Crowdfunding Registration';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_once __DIR__ . '/../includes/settings_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed.');
}

if (!empty($_SESSION['group_user_id'])) {
    header('Location: ' . app_url('pages/group_dashboard.php'));
    exit;
}

const HIG_BUYER_TYPES = [
    'Family',
    'Friends',
    'Couple',
    'Cooperative',
    'Investment Group',
    'Business Partners',
    'Other',
];

function hig_group_table_has_column(PDO $pdo, string $table, string $column): bool
{
    try {
        $statement = $pdo->prepare("SHOW COLUMNS FROM `{$table}` LIKE :column");
        $statement->execute(['column' => $column]);
        return (bool) $statement->fetch();
    } catch (Throwable $exception) {
        return false;
    }
}

function hig_group_add_column_if_missing(PDO $pdo, string $table, string $column, string $definition): void
{
    if (hig_group_table_has_column($pdo, $table, $column)) {
        return;
    }

    try {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    } catch (Throwable $exception) {
        // Registration can continue with older schemas by inserting only existing columns.
    }
}

hig_group_add_column_if_missing($pdo, 'group_users', 'buyer_type', 'VARCHAR(80) NULL');
hig_group_add_column_if_missing($pdo, 'group_users', 'onboarding_completed', 'TINYINT(1) NOT NULL DEFAULT 0');

$errors = [];
$old = [
    'full_name' => trim((string) ($_POST['full_name'] ?? '')),
    'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
    'phone' => trim((string) ($_POST['phone'] ?? '')),
    'buyer_type' => (string) ($_POST['buyer_type'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($old['full_name'] === '') {
        $errors[] = 'Full name is required.';
    }

    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    if ($old['phone'] === '' || strlen(preg_replace('/\D/', '', $old['phone'])) < 7) {
        $errors[] = 'Enter a valid phone number.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (!in_array($old['buyer_type'], HIG_BUYER_TYPES, true)) {
        $errors[] = 'Select who you are buying with.';
    }

    if ($errors === []) {
        $check = $pdo->prepare('SELECT id FROM group_users WHERE email = :email LIMIT 1');
        $check->execute(['email' => $old['email']]);

        if ($check->fetch()) {
            $errors[] = 'An account already exists with this email.';
        }
    }

    if ($errors === []) {
        $columns = [
            'full_name' => $old['full_name'],
            'email' => $old['email'],
            'phone' => $old['phone'],
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ];

        if (hig_group_table_has_column($pdo, 'group_users', 'buyer_type')) {
            $columns['buyer_type'] = $old['buyer_type'];
        }

        if (hig_group_table_has_column($pdo, 'group_users', 'onboarding_completed')) {
            $columns['onboarding_completed'] = 1;
        }

        if (hig_group_table_has_column($pdo, 'group_users', 'account_status')) {
            $columns['account_status'] = 'Active';
        }

        $fieldNames = array_keys($columns);
        $placeholders = array_map(static fn(string $column): string => ':' . $column, $fieldNames);
        $statement = $pdo->prepare(
            'INSERT INTO group_users (' . implode(', ', $fieldNames) . ')
             VALUES (' . implode(', ', $placeholders) . ')'
        );
        $statement->execute($columns);

        session_regenerate_id(true);
        unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['role']);
        $_SESSION['group_user_id'] = (int) $pdo->lastInsertId();
        $_SESSION['group_user_name'] = $old['full_name'];
        $_SESSION['group_user_email'] = $old['email'];

        header('Location: ' . app_url('pages/group_dashboard.php'));
        exit;
    }
}

$companyName = function_exists('get_company_name') ? get_company_name($pdo) : 'HIG';
$companyShortName = function_exists('get_company_short_name') ? get_company_short_name($pdo) : 'HIG';
$group_layout = 'public';
require_once __DIR__ . '/../includes/group_header.php';
?>

<link href="<?php echo e(app_url('assets/css/group_onboarding.css')); ?>" rel="stylesheet">

<main class="hig-onboarding" data-hig-onboarding>
    <section class="hig-onboarding-card">
        <div class="hig-progress" aria-label="Registration progress">
            <div class="hig-progress-top">
                <span data-hig-step-label>Step 1 of 4</span>
                <strong data-hig-progress-text>25%</strong>
            </div>
            <div class="hig-progress-track"><span data-hig-progress-bar></span></div>
        </div>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger hig-onboarding-alert" data-server-errors>
                <?php foreach ($errors as $error): ?>
                    <div><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo e(app_url('pages/group_register.php')); ?>" data-hig-onboarding-form novalidate>
            <section class="hig-onboarding-step is-active" data-hig-step="welcome">
                <div class="hig-step-head">
                    <span>Welcome</span>
                    <h2>Welcome to HIG Crowdfunding.</h2>
                    <p>Create your buyer profile in a few focused steps. Identity documents and KYC will be requested later during a property crowdfunding application.</p>
                </div>
                <div class="hig-welcome-visual" aria-hidden="true">
                    <div class="hig-visual-property">
                        <div class="hig-visual-roof"></div>
                        <div class="hig-visual-building">
                            <span></span>
                            <span></span>
                            <span></span>
                            <span></span>
                        </div>
                    </div>
                    <div class="hig-visual-orbit">
                        <span class="hig-visual-buyer buyer-one"><i class="bi bi-person"></i></span>
                        <span class="hig-visual-buyer buyer-two"><i class="bi bi-person"></i></span>
                        <span class="hig-visual-buyer buyer-three"><i class="bi bi-person"></i></span>
                    </div>
                    <div class="hig-visual-funding">
                        <span></span>
                        <span></span>
                        <span></span>
                    </div>
                    <div class="hig-visual-badge">
                        <i class="bi bi-graph-up-arrow"></i>
                        <span>Shared funding</span>
                    </div>
                </div>
                <div class="hig-feature-list">
                    <article><i class="bi bi-wallet2"></i><span>Track contributions from your dashboard</span></article>
                    <article><i class="bi bi-building-check"></i><span>Apply for crowdfunded property purchases</span></article>
                    <article><i class="bi bi-person-check"></i><span>Set up your buyer profile quickly</span></article>
                </div>
                <div class="hig-step-actions">
                    <button class="btn btn-primary btn-lg" type="button" data-hig-next>Get Started</button>
                    <a class="btn btn-outline-secondary btn-lg" href="<?php echo e(app_url('pages/group_login.php')); ?>">Already have an account? Login</a>
                </div>
            </section>

            <section class="hig-onboarding-step" data-hig-step="account">
                <button class="hig-back-button" type="button" data-hig-back><i class="bi bi-arrow-left"></i> Back</button>
                <div class="hig-step-head">
                    <span>Account setup</span>
                    <h2>Create your buyer profile.</h2>
                    <p>Use an email and phone number you can access. You will use these details to login.</p>
                </div>
                <div class="hig-form-grid">
                    <label>
                        <span>Full Name</span>
                        <input name="full_name" value="<?php echo e($old['full_name']); ?>" placeholder="e.g. Amina Johnson" autocomplete="name" required>
                    </label>
                    <label>
                        <span>Email Address</span>
                        <input type="email" name="email" value="<?php echo e($old['email']); ?>" placeholder="name@example.com" autocomplete="email" required>
                    </label>
                    <label>
                        <span>Phone Number</span>
                        <input name="phone" value="<?php echo e($old['phone']); ?>" placeholder="08012345678" inputmode="tel" autocomplete="tel" required minlength="7">
                    </label>
                    <label>
                        <span>Password</span>
                        <input type="password" name="password" placeholder="Create password" autocomplete="new-password" minlength="8" required data-hig-password>
                    </label>
                    <label>
                        <span>Confirm Password</span>
                        <input type="password" name="confirm_password" placeholder="Repeat password" autocomplete="new-password" minlength="8" required data-hig-confirm-password>
                    </label>
                </div>
                <div class="hig-password-hint" data-hig-password-hint>Use at least 8 characters.</div>
                <div class="hig-step-actions">
                    <button class="btn btn-outline-secondary btn-lg" type="button" data-hig-back>Back</button>
                    <button class="btn btn-primary btn-lg" type="button" data-hig-next>Next</button>
                </div>
            </section>

            <section class="hig-onboarding-step" data-hig-step="intent">
                <button class="hig-back-button" type="button" data-hig-back><i class="bi bi-arrow-left"></i> Back</button>
                <div class="hig-step-head">
                    <span>Buyer intent</span>
                    <h2>Who are you buying with?</h2>
                    <p>This helps tailor your HIG Crowdfunding experience before your first property application.</p>
                </div>
                <div class="hig-buyer-grid">
                    <?php foreach (HIG_BUYER_TYPES as $type): ?>
                        <label class="hig-buyer-option">
                            <input type="radio" name="buyer_type" value="<?php echo e($type); ?>" <?php echo $old['buyer_type'] === $type ? 'checked' : ''; ?> required>
                            <span>
                                <i class="bi bi-<?php echo e(match ($type) {
                                    'Family' => 'house-heart',
                                    'Friends' => 'people',
                                    'Couple' => 'heart',
                                    'Cooperative' => 'diagram-3',
                                    'Investment Group' => 'graph-up-arrow',
                                    'Business Partners' => 'briefcase',
                                    default => 'stars',
                                }); ?>"></i>
                                <?php echo e($type); ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="hig-step-actions">
                    <button class="btn btn-outline-secondary btn-lg" type="button" data-hig-back>Back</button>
                    <button class="btn btn-primary btn-lg" type="button" data-hig-next>Review</button>
                </div>
            </section>

            <section class="hig-onboarding-step" data-hig-step="success">
                <div class="hig-success-icon"><i class="bi bi-check2"></i></div>
                <div class="hig-step-head center">
                    <span>Ready</span>
                    <h2>Your buyer account is ready.</h2>
                    <p>Submit your registration to enter the dashboard and continue with HIG Crowdfunding.</p>
                </div>
                <div class="hig-step-actions">
                    <button class="btn btn-outline-secondary btn-lg" type="button" data-hig-back>Back</button>
                    <button class="btn btn-primary btn-lg" type="submit" data-hig-submit>Create Account</button>
                </div>
            </section>
        </form>
    </section>
</main>

<script src="<?php echo e(app_url('assets/js/group_onboarding.js')); ?>"></script>

<?php require_once __DIR__ . '/../includes/group_footer.php'; ?>
