<?php
$page_title = 'Login';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/settings_helpers.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . app_url('pages/dashboard.php'));
    exit;
}

$error = '';
$login = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = strtolower(trim((string) ($_POST['login'] ?? $_POST['email'] ?? '')));
    $password = $_POST['password'] ?? '';

    if ($login === '' || $password === '') {
        $error = 'Please enter your username or email and password.';
    } elseif (!$pdo instanceof PDO) {
        $error = 'Database connection failed. Please check your configuration.';
    } else {
        $statement = $pdo->prepare(
            'SELECT id, name, username, email, password, role
             FROM users
             WHERE email = :email OR username = :username
             LIMIT 1'
        );
        $statement->execute([
            'email' => $login,
            'username' => $login,
        ]);
        $user = $statement->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $rehashStatement = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                $rehashStatement->execute([
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'id' => (int) $user['id'],
                ]);
            }

            session_regenerate_id(true);

            unset($_SESSION['group_user_id'], $_SESSION['group_user_name'], $_SESSION['group_user_email']);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['role'] = $user['role'];

            header('Location: ' . app_url('pages/dashboard.php'));
            exit;
        }

        $error = 'Invalid username/email or password.';
    }
}

require_once __DIR__ . '/../includes/header.php';
$companyName = get_company_name($pdo ?? null);
?>

<main class="login-screen">
    <section class="login-card">
        <div class="login-brand">
            <?php echo render_company_mark($pdo ?? null, 'brand-logo brand-logo-login'); ?>
        </div>

        <div class="login-copy">
            <h1>Welcome back</h1>
            <p>Sign in to manage your real estate operations dashboard.</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert">
                <?php echo e($error); ?>
            </div>
        <?php endif; ?>

        <form action="<?php echo e(app_url('pages/login.php')); ?>" method="post" novalidate>
            <div class="mb-3">
                <label for="login" class="form-label">Username or email</label>
                <input type="text" class="form-control form-control-lg" id="login" name="login" placeholder="admin or admin@hig.com" value="<?php echo e($login); ?>" autocomplete="username" required>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">Password</label>
                <input type="password" class="form-control form-control-lg" id="password" name="password" placeholder="Enter password" autocomplete="current-password" required>
            </div>

            <div class="mb-3 text-end">
                <a class="fw-bold" href="<?php echo e(app_url('pages/forgot_password.php')); ?>">Forgot password?</a>
            </div>
            <button class="btn btn-primary btn-lg w-100" type="submit">Login</button>
        </form>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
