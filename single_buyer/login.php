<?php
$page_title = 'Single Buyer Login';
$single_buyer_layout = 'auth';
require_once __DIR__ . '/auth.php';

redirect_single_buyer_if_authenticated();

$error = '';
$email = strtolower(trim((string) ($_POST['email'] ?? '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $statement = $pdo->prepare(
            'SELECT * FROM group_users
             WHERE email = :email AND single_buyer_enabled = 1
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $buyer = $statement->fetch();

        if ($buyer && $buyer['account_status'] === 'Active' && password_verify($password, $buyer['password'])) {
            if (password_needs_rehash($buyer['password'], PASSWORD_DEFAULT)) {
                $update = $pdo->prepare('UPDATE group_users SET password = :password WHERE id = :id');
                $update->execute([
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'id' => (int) $buyer['id'],
                ]);
            }

            session_regenerate_id(true);
            unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['role'], $_SESSION['group_user_id'], $_SESSION['group_user_name'], $_SESSION['group_user_email']);
            $_SESSION['single_buyer_id'] = (int) $buyer['id'];
            $_SESSION['single_buyer_name'] = $buyer['full_name'];
            $_SESSION['single_buyer_email'] = $buyer['email'];
            $_SESSION['single_buyer_logged_in'] = true;

            header('Location: ' . app_url('single_buyer/dashboard.php'));
            exit;
        }

        $error = 'Invalid email/password or inactive single buyer account.';
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<main class="single-auth-page">
    <section class="single-auth-card">
        <a class="single-auth-brand logo-only-brand" href="<?php echo e(app_url('single_buyer/login.php')); ?>">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-login single-auth-logo'); ?>
        </a>
        <h1>Welcome Back</h1>
        <p>Log in to continue managing your property journey.</p>

        <?php if ($error !== ''): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endif; ?>

        <form method="post" action="<?php echo e(app_url('single_buyer/login.php')); ?>">
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control form-control-lg" type="email" id="email" name="email" value="<?php echo e($email); ?>" required>
            </div>
            <div class="mb-4">
                <label class="form-label" for="password">Password</label>
                <input class="form-control form-control-lg" type="password" id="password" name="password" required>
            </div>
            <button class="btn btn-primary btn-lg w-100" type="submit">Sign In</button>
        </form>

        <p class="single-auth-switch">New to HIG? <a href="<?php echo e(app_url('single_buyer/register.php')); ?>">Create Account</a></p>
    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
