<?php
$page_title = 'HIG Crowdfunding Login';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_once __DIR__ . '/../includes/group_purchase_helpers.php';
require_once __DIR__ . '/../includes/settings_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);
redirect_group_if_authenticated();

$error = '';
$email = strtolower(trim((string) ($_POST['email'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $statement = $pdo->prepare('SELECT * FROM group_users WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $groupUser = $statement->fetch();

        if ($groupUser && $groupUser['account_status'] === 'Active' && password_verify($password, $groupUser['password'])) {
            if (password_needs_rehash($groupUser['password'], PASSWORD_DEFAULT)) {
                $rehashStatement = $pdo->prepare('UPDATE group_users SET password = :password WHERE id = :id');
                $rehashStatement->execute([
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'id' => (int) $groupUser['id'],
                ]);
            }

            session_regenerate_id(true);
            unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['role']);
            $_SESSION['group_user_id'] = (int) $groupUser['id'];
            $_SESSION['group_user_name'] = $groupUser['full_name'];
            $_SESSION['group_user_email'] = $groupUser['email'];

            header('Location: ' . app_url('pages/group_dashboard.php'));
            exit;
        }

        $error = 'Invalid email/password or suspended account.';
    }
}

require_once __DIR__ . '/../includes/header.php';
$companyName = get_company_name($pdo ?? null);
?>

<main class="buyer-auth-screen">
    <section class="buyer-auth-card">
        <a class="buyer-auth-brand" href="<?php echo e(app_url('pages/group_purchase_landing.php')); ?>">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-login'); ?>
        </a>

        <div class="login-copy">
            <h1>Welcome back</h1>
            <p>Login to continue your HIG Crowdfunding application and track funding progress.</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?php echo e($error); ?></div>
        <?php endif; ?>

        <form method="post" action="<?php echo e(app_url('pages/group_login.php')); ?>">
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control form-control-lg" type="email" id="email" name="email" value="<?php echo e($email); ?>" placeholder="e.g. name@example.com" required>
            </div>
            <div class="mb-4">
                <label class="form-label" for="password">Password</label>
                <input class="form-control form-control-lg" type="password" id="password" name="password" placeholder="Enter your password" required>
            </div>
            <div class="mb-3 text-end">
                <a class="fw-bold" href="<?php echo e(app_url('pages/group_forgot_password.php')); ?>">Forgot password?</a>
            </div>
            <button class="btn btn-primary btn-lg w-100" type="submit">Login</button>
        </form>

        <p class="buyer-auth-switch">New to HIG Crowdfunding? <a href="<?php echo e(app_url('pages/group_register.php')); ?>">Create account</a></p>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
