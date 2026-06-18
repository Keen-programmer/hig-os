<?php
$page_title = 'Single Buyer Registration';
$single_buyer_layout = 'auth';
require_once __DIR__ . '/auth.php';

redirect_single_buyer_if_authenticated();

$errors = [];
$old = [
    'full_name' => trim((string) ($_POST['full_name'] ?? '')),
    'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
    'phone' => trim((string) ($_POST['phone'] ?? '')),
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

    if ($errors === []) {
        $check = $pdo->prepare('SELECT id FROM group_users WHERE email = :email LIMIT 1');
        $check->execute(['email' => $old['email']]);

        if ($check->fetch()) {
            $errors[] = 'An account already exists with this email. Please login or use another email.';
        }
    }

    if ($errors === []) {
        $statement = $pdo->prepare(
            'INSERT INTO group_users (
                full_name, email, phone, password, single_buyer_enabled, onboarding_completed, account_status
            ) VALUES (
                :full_name, :email, :phone, :password, 1, 1, :account_status
            )'
        );
        $statement->execute([
            'full_name' => $old['full_name'],
            'email' => $old['email'],
            'phone' => $old['phone'],
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'account_status' => 'Active',
        ]);

        session_regenerate_id(true);
        unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['role'], $_SESSION['group_user_id'], $_SESSION['group_user_name'], $_SESSION['group_user_email']);
        $_SESSION['single_buyer_id'] = (int) $pdo->lastInsertId();
        $_SESSION['single_buyer_name'] = $old['full_name'];
        $_SESSION['single_buyer_email'] = $old['email'];
        $_SESSION['single_buyer_logged_in'] = true;

        header('Location: ' . app_url('single_buyer/dashboard.php'));
        exit;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<main class="single-auth-page">
    <section class="single-auth-card">
        <a class="single-auth-brand logo-only-brand" href="<?php echo e(app_url('single_buyer/login.php')); ?>">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-login single-auth-logo'); ?>
        </a>
        <h1>Create Your Buyer Account</h1>
        <p>Start your property journey with HIG in a few simple steps.</p>

        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>

        <form method="post" action="<?php echo e(app_url('single_buyer/register.php')); ?>">
            <div class="mb-3">
                <label class="form-label" for="full_name">Full Name</label>
                <input class="form-control form-control-lg" id="full_name" name="full_name" value="<?php echo e($old['full_name']); ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control form-control-lg" type="email" id="email" name="email" value="<?php echo e($old['email']); ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="phone">Phone</label>
                <input class="form-control form-control-lg" id="phone" name="phone" value="<?php echo e($old['phone']); ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input class="form-control form-control-lg" type="password" id="password" name="password" minlength="8" required>
            </div>
            <div class="mb-4">
                <label class="form-label" for="confirm_password">Confirm Password</label>
                <input class="form-control form-control-lg" type="password" id="confirm_password" name="confirm_password" minlength="8" required>
            </div>
            <button class="btn btn-primary btn-lg w-100" type="submit">Create Account</button>
        </form>

        <p class="single-auth-switch">Already have an account? <a href="<?php echo e(app_url('single_buyer/login.php')); ?>">Sign In</a></p>
    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
