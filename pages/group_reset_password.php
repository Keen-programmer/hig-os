<?php
$page_title = 'Buyer Reset Password';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$errors = [];
$success = '';
$user = null;

if ($token !== '') {
    $statement = $pdo->prepare('SELECT * FROM group_users WHERE reset_token = :token AND reset_token_expires_at > NOW() LIMIT 1');
    $statement->execute(['token' => $token]);
    $user = $statement->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!$user) {
        $errors[] = 'This reset link is invalid or has expired.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if ($errors === []) {
        $update = $pdo->prepare('UPDATE group_users SET password = :password, reset_token = NULL, reset_token_expires_at = NULL WHERE id = :id');
        $update->execute([
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'id' => (int) $user['id'],
        ]);
        $success = 'Password reset successfully. You can now login.';
        $user = null;
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="buyer-auth-screen">
    <section class="buyer-auth-card">
        <a class="buyer-auth-brand logo-only-brand" href="<?php echo e(app_url('pages/group_login.php')); ?>">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-login'); ?>
        </a>
        <div class="login-copy"><h1>Create new password</h1><p>Choose a secure new password for your buyer account.</p></div>
        <?php if ($errors !== []): ?><div class="alert alert-danger"><?php foreach ($errors as $error): ?><div><?php echo e($error); ?></div><?php endforeach; ?></div><?php endif; ?>
        <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
        <?php if ($user): ?>
            <form method="post" action="<?php echo e(app_url('pages/group_reset_password.php')); ?>">
                <input type="hidden" name="token" value="<?php echo e($token); ?>">
                <div class="mb-3">
                    <label class="form-label" for="password">New Password</label>
                    <input class="form-control form-control-lg" type="password" id="password" name="password" placeholder="Enter your password" minlength="8" required>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="confirm_password">Confirm New Password</label>
                    <input class="form-control form-control-lg" type="password" id="confirm_password" name="confirm_password" placeholder="Confirm your password" minlength="8" required>
                </div>
                <button class="btn btn-primary btn-lg w-100" type="submit">Reset Password</button>
            </form>
        <?php elseif ($success === ''): ?>
            <div class="alert alert-danger">This reset link is invalid or has expired.</div>
        <?php endif; ?>
        <p class="buyer-auth-switch"><a href="<?php echo e(app_url('pages/group_login.php')); ?>">Back to login</a></p>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
