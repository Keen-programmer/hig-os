<?php
$page_title = 'HIG Crowdfunding Onboarding';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_once __DIR__ . '/../includes/group_purchase_helpers.php';
require_once __DIR__ . '/../includes/settings_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);

$errors = [];
$success = '';
$localOtp = null;
$companyName = get_company_name($pdo ?? null);
$companyShortName = get_company_short_name($pdo ?? null);
$groupUser = !empty($_SESSION['group_user_id']) ? get_group_user($pdo, (int) $_SESSION['group_user_id']) : null;

if ($groupUser && group_user_onboarding_completed($groupUser) && ($_GET['completed'] ?? '') !== '1') {
    header('Location: ' . app_url('pages/group_dashboard.php'));
    exit;
}

$stage = $groupUser ? group_onboarding_stage($groupUser) : 'welcome';
$fullName = trim((string) ($_POST['full_name'] ?? ($groupUser['full_name'] ?? '')));
$email = strtolower(trim((string) ($_POST['email'] ?? ($groupUser['email'] ?? ''))));
$phone = trim((string) ($_POST['phone'] ?? ($groupUser['phone'] ?? '')));
$buyerType = (string) ($_POST['buyer_type'] ?? ($groupUser['buyer_type'] ?? ''));

if (($_GET['completed'] ?? '') === '1' && $groupUser && group_user_onboarding_completed($groupUser)) {
    $stage = 'success';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_account' && !$groupUser) {
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        $phone = normalize_group_phone($phone);
        $stage = 'account';

        if ($fullName === '') {
            $errors[] = 'Enter your full name.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }

        if ($phone === '' || strlen(preg_replace('/\D/', '', $phone) ?? '') < 7) {
            $errors[] = 'Enter a valid phone number.';
        }

        if (strlen($password) < 8) {
            $errors[] = 'Use at least 8 characters for your password.';
        }

        if ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
        }

        if ($errors === []) {
            $duplicate = $pdo->prepare('SELECT id FROM group_users WHERE email = :email LIMIT 1');
            $duplicate->execute(['email' => $email]);

            if ($duplicate->fetch()) {
                $errors[] = 'An account already exists with this email address.';
            }
        }

        if ($errors === []) {
            $statement = $pdo->prepare(
                'INSERT INTO group_users (
                    full_name, email, phone, password, phone_verified, buyer_type, onboarding_completed, account_status
                 )
                 VALUES (
                    :full_name, :email, :phone, :password, 0, NULL, 0, :account_status
                 )'
            );
            $statement->execute([
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'account_status' => 'Active',
            ]);

            session_regenerate_id(true);
            unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['role']);
            $_SESSION['group_user_id'] = (int) $pdo->lastInsertId();
            $_SESSION['group_user_name'] = $fullName;
            $_SESSION['group_user_email'] = $email;

            [$sent, $message, $localOtp] = group_generate_phone_otp($pdo, (int) $_SESSION['group_user_id'], $phone);
            $success = $message;
            $stage = 'verify';
            $groupUser = get_group_user($pdo, (int) $_SESSION['group_user_id']);
        }
    }

    if ($action === 'complete_onboarding' && $groupUser) {
        $stage = 'intent';
        [$completed, $message] = complete_group_user_onboarding($pdo, (int) $groupUser['id'], $buyerType);

        if (!$completed) {
            $errors[] = $message;
        } else {
            $groupUser = get_group_user($pdo, (int) $groupUser['id']);
            $_SESSION['group_user_name'] = (string) ($groupUser['full_name'] ?? $_SESSION['group_user_name']);
            $_SESSION['group_user_email'] = (string) ($groupUser['email'] ?? $_SESSION['group_user_email']);

            $settings = get_all_settings($pdo);
            if ((string) ($settings['email_sending_enabled'] ?? '0') === '1') {
                try {
                    send_template_email($pdo, 'buyer_welcome', (string) $groupUser['email'], [
                        'recipient_name' => (string) $groupUser['full_name'],
                        'leader_name' => (string) $groupUser['full_name'],
                        'company_name' => $companyName,
                    ]);
                } catch (Throwable $exception) {
                    // Onboarding must not fail if email delivery is unavailable.
                }
            }

            header('Location: ' . app_url('pages/group_register.php?completed=1'));
            exit;
        }
    }
}

$stageOrder = ['welcome', 'account', 'verify', 'intent', 'success'];
$stageIndex = array_search($stage, $stageOrder, true);
$stageIndex = $stageIndex === false ? 0 : $stageIndex;
$progressPercent = (int) round((($stageIndex + 1) / count($stageOrder)) * 100);

$group_layout = 'public';
require_once __DIR__ . '/../includes/group_header.php';
?>

<main class="crowdfunding-onboarding" data-onboarding-root data-initial-step="<?php echo e($stage); ?>">
    <section class="onboarding-hero-panel">
        <a class="onboarding-brand" href="<?php echo e(app_url('pages/group_purchase_landing.php')); ?>">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-login'); ?>
            <span>
                <strong><?php echo e($companyShortName); ?> Crowdfunding</strong>
                <small>Shared ownership, made structured</small>
            </span>
        </a>

        <div class="onboarding-hero-copy">
            <span>HIG Crowdfunding</span>
            <h1>Own property together with confidence.</h1>
            <p>HIG Crowdfunding helps families, couples, cooperatives, friends and investment groups jointly acquire real estate with transparent ownership, contribution tracking and admin-reviewed documentation.</p>
        </div>

        <div class="onboarding-illustration" aria-hidden="true">
            <div class="onboarding-building">
                <span></span><span></span><span></span><span></span><span></span><span></span>
            </div>
            <div class="onboarding-card-stack">
                <article><i class="bi bi-shield-check"></i><strong>Verified flow</strong><small>Phone-secured account setup</small></article>
                <article><i class="bi bi-people"></i><strong>Shared ownership</strong><small>For trusted buying circles</small></article>
            </div>
        </div>

        <div class="onboarding-trust-strip">
            <span><i class="bi bi-lock"></i> Secure onboarding</span>
            <span><i class="bi bi-phone"></i> Phone verification</span>
            <span><i class="bi bi-bank"></i> Property crowdfunding</span>
        </div>
    </section>

    <section class="onboarding-flow-card">
        <div class="onboarding-progress">
            <div>
                <span>Step <?php echo e((string) min($stageIndex + 1, 5)); ?> of 5</span>
                <strong><?php echo e((string) $progressPercent); ?>%</strong>
            </div>
            <div class="onboarding-progress-track"><span style="width: <?php echo e((string) $progressPercent); ?>%"></span></div>
        </div>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger onboarding-alert">
                <?php foreach ($errors as $error): ?>
                    <div><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="alert alert-success onboarding-alert"><?php echo e($success); ?></div>
        <?php endif; ?>

        <section class="onboarding-step" data-onboarding-step="welcome">
            <div class="onboarding-step-head">
                <span>Welcome</span>
                <h2>Welcome to HIG Crowdfunding.</h2>
                <p>Create a secure profile, verify your phone, and tell us how you plan to buy together.</p>
            </div>
            <div class="onboarding-feature-list">
                <article><i class="bi bi-check2-circle"></i><span>Transparent contribution tracking</span></article>
                <article><i class="bi bi-check2-circle"></i><span>Admin-reviewed documentation</span></article>
                <article><i class="bi bi-check2-circle"></i><span>Mobile-first buyer dashboard</span></article>
            </div>
            <div class="onboarding-actions">
                <button class="btn btn-primary btn-lg" type="button" data-onboarding-next="account">Get Started</button>
                <a class="btn btn-outline-secondary btn-lg" href="<?php echo e(app_url('pages/group_login.php')); ?>">Already have an account? Login</a>
            </div>
        </section>

        <section class="onboarding-step" data-onboarding-step="account">
            <button class="onboarding-back" type="button" data-onboarding-next="welcome"><i class="bi bi-arrow-left"></i> Back</button>
            <div class="onboarding-step-head">
                <span>Account setup</span>
                <h2>Create your buyer profile.</h2>
                <p>Use details you can access. Identity documents and KYC will be requested later during the property crowdfunding application.</p>
            </div>
            <form method="post" action="<?php echo e(app_url('pages/group_register.php')); ?>" class="onboarding-form" data-account-form>
                <input type="hidden" name="action" value="create_account">
                <div class="onboarding-input-grid">
                    <label>Full Name<input name="full_name" value="<?php echo e($fullName); ?>" placeholder="e.g. Amina Johnson" required></label>
                    <label>Email Address<input type="email" name="email" value="<?php echo e($email); ?>" placeholder="name@example.com" required></label>
                    <label>Phone Number<input name="phone" value="<?php echo e($phone); ?>" placeholder="08012345678" inputmode="tel" required></label>
                    <label>Password<input type="password" name="password" placeholder="Create a strong password" minlength="8" required data-password-input></label>
                    <label>Confirm Password<input type="password" name="confirm_password" placeholder="Repeat your password" minlength="8" required></label>
                </div>
                <div class="password-strength-hint" data-password-hint>Use 8+ characters with letters and numbers.</div>
                <button class="btn btn-primary btn-lg w-100" type="submit">Create Account</button>
            </form>
        </section>

        <section class="onboarding-step" data-onboarding-step="verify">
            <div class="onboarding-step-head">
                <span>Phone verification</span>
                <h2>Enter your 6-digit code.</h2>
                <p>We sent a verification code to <strong><?php echo e((string) ($groupUser['phone'] ?? $phone)); ?></strong>.</p>
            </div>

            <div class="otp-panel" data-otp-panel>
                <div class="otp-inputs" aria-label="OTP code">
                    <?php for ($i = 0; $i < 6; $i++): ?>
                        <input inputmode="numeric" maxlength="1" pattern="[0-9]*" data-otp-box>
                    <?php endfor; ?>
                </div>
                <input type="hidden" data-otp-value>
                <div class="otp-message" data-otp-message>
                    <?php if ($localOtp !== null): ?>
                        Development OTP: <strong><?php echo e($localOtp); ?></strong>
                    <?php else: ?>
                        Code expires in <strong data-otp-countdown>10:00</strong>.
                    <?php endif; ?>
                </div>
                <div class="onboarding-actions split">
                    <button class="btn btn-primary btn-lg" type="button" data-verify-otp>Verify Phone</button>
                    <button class="btn btn-outline-secondary btn-lg" type="button" data-resend-otp disabled>Resend Code</button>
                </div>
            </div>
        </section>

        <section class="onboarding-step" data-onboarding-step="intent">
            <div class="onboarding-step-head">
                <span>Buyer intent</span>
                <h2>Who are you buying with?</h2>
                <p>This helps us tailor your HIG Crowdfunding experience before your first application.</p>
            </div>
            <form method="post" action="<?php echo e(app_url('pages/group_register.php')); ?>" class="buyer-type-form">
                <input type="hidden" name="action" value="complete_onboarding">
                <div class="buyer-type-grid">
                    <?php foreach (GROUP_BUYER_TYPES as $type): ?>
                        <label class="buyer-type-option">
                            <input type="radio" name="buyer_type" value="<?php echo e($type); ?>" <?php echo $buyerType === $type ? 'checked' : ''; ?> required>
                            <span><i class="bi bi-<?php echo e(match ($type) {
                                'Family' => 'house-heart',
                                'Friends' => 'people',
                                'Couple' => 'heart',
                                'Cooperative' => 'diagram-3',
                                'Investment Group' => 'graph-up-arrow',
                                'Business Partners' => 'briefcase',
                                default => 'stars',
                            }); ?>"></i><?php echo e($type); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-primary btn-lg w-100" type="submit">Complete Onboarding</button>
            </form>
        </section>

        <section class="onboarding-step" data-onboarding-step="success">
            <div class="onboarding-success-icon"><i class="bi bi-check2"></i></div>
            <div class="onboarding-step-head center">
                <span>Account ready</span>
                <h2>Welcome to HIG Crowdfunding.</h2>
                <p>Your account is ready. You can now explore available properties and start your first crowdfunding application.</p>
            </div>
            <div class="onboarding-actions">
                <a class="btn btn-primary btn-lg" href="<?php echo e(app_url('pages/group_property_select.php')); ?>">Explore Properties</a>
                <a class="btn btn-outline-secondary btn-lg" href="<?php echo e(app_url('pages/group_dashboard.php')); ?>">Go to Dashboard</a>
            </div>
        </section>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/group_footer.php'; ?>
