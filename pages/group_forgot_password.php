<?php
$page_title = 'Buyer Forgot Password';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);
$success = '';
$email = strtolower(trim((string) ($_POST['email'] ?? '')));

function hig_reset_url(string $path): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . app_url($path);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $statement = $pdo->prepare('SELECT * FROM group_users WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $update = $pdo->prepare('UPDATE group_users SET reset_token = :token, reset_token_expires_at = :expires WHERE id = :id');
            $update->execute([
                'token' => $token,
                'expires' => date('Y-m-d H:i:s', time() + 3600),
                'id' => (int) $user['id'],
            ]);
            send_template_email($pdo, 'password_reset', $user['email'], [
                'recipient_name' => $user['full_name'],
                'leader_name' => $user['full_name'],
                'reset_link' => hig_reset_url('pages/group_reset_password.php?token=' . urlencode($token)),
            ]);
        }
    }

    $success = 'If the email exists, a reset link has been sent.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="buyer-auth-screen">
    <section class="buyer-auth-card">
        <a class="buyer-auth-brand logo-only-brand" href="<?php echo e(app_url('pages/group_login.php')); ?>">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-login'); ?>
        </a>
        <div class="login-copy"><h1>Reset password</h1><p>Enter your buyer email to receive a secure reset link.</p></div>
        <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
        <form method="post" action="<?php echo e(app_url('pages/group_forgot_password.php')); ?>">
            <div class="mb-4">
                <label class="form-label" for="email">Email</label>
                <input class="form-control form-control-lg" type="email" id="email" name="email" value="<?php echo e($email); ?>" placeholder="e.g. name@example.com" required>
            </div>
            <button class="btn btn-primary btn-lg w-100" type="submit">Send Reset Link</button>
        </form>
        <p class="buyer-auth-switch"><a href="<?php echo e(app_url('pages/group_login.php')); ?>">Back to login</a></p>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
