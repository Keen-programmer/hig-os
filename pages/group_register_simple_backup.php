<?php
$page_title = 'Create Account';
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

$errors = [];

function table_has_column(PDO $pdo, string $table, string $column): bool {
    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $stmt->execute([$column]);
        return (bool) $stmt->fetch();
    } catch (Throwable $e) {
        return false;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($fullName === '') $errors[] = 'Full name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if ($phone === '') $errors[] = 'Phone number is required.';
    if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($password !== $confirmPassword) $errors[] = 'Passwords do not match.';

    if (!$errors) {
        $check = $pdo->prepare("SELECT id FROM group_users WHERE email = ? LIMIT 1");
        $check->execute([$email]);

        if ($check->fetch()) {
            $errors[] = 'An account already exists with this email.';
        }
    }

    if (!$errors) {
        $columns = [
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ];

        if (table_has_column($pdo, 'group_users', 'account_status')) {
            $columns['account_status'] = 'Active';
        }

        if (table_has_column($pdo, 'group_users', 'phone_verified')) {
            $columns['phone_verified'] = 0;
        }

        if (table_has_column($pdo, 'group_users', 'onboarding_completed')) {
            $columns['onboarding_completed'] = 1;
        }

        $fieldNames = array_keys($columns);
        $placeholders = array_map(fn($col) => ':' . $col, $fieldNames);

        $sql = "INSERT INTO group_users (" . implode(',', $fieldNames) . ")
                VALUES (" . implode(',', $placeholders) . ")";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($columns);

        session_regenerate_id(true);
        $_SESSION['group_user_id'] = (int) $pdo->lastInsertId();
        $_SESSION['group_user_name'] = $fullName;
        $_SESSION['group_user_email'] = $email;

        header('Location: ' . app_url('pages/group_dashboard.php'));
        exit;
    }
}

$companyName = function_exists('get_company_name') ? get_company_name($pdo) : 'HIG';
$group_layout = 'public';
require_once __DIR__ . '/../includes/group_header.php';
?>

<style>
.register-page {
    min-height: 100vh;
    display: grid;
    place-items: center;
    padding: 32px 16px;
    background: #f6f8fb;
}

.register-card {
    width: 100%;
    max-width: 460px;
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 24px;
    padding: 32px;
    box-shadow: 0 14px 40px rgba(15, 23, 42, 0.08);
}

.register-logo {
    text-align: center;
    margin-bottom: 24px;
}

.register-logo img {
    max-height: 60px;
    max-width: 180px;
    object-fit: contain;
}

.register-card h1 {
    font-size: 1.75rem;
    font-weight: 800;
    text-align: center;
    margin-bottom: 8px;
    color: #111827;
}

.register-card p {
    text-align: center;
    color: #6b7280;
    margin-bottom: 24px;
}

.register-card .form-control {
    border-radius: 14px;
    padding: 12px 14px;
}

.register-card .btn {
    border-radius: 14px;
    padding: 12px 16px;
    font-weight: 700;
}

.login-link {
    text-align: center;
    margin-top: 18px;
    color: #6b7280;
}

.login-link a {
    font-weight: 700;
}
</style>

<main class="register-page">
    <section class="register-card">
        <div class="register-logo">
            <?php
            if (function_exists('render_company_mark')) {
                echo render_company_mark($pdo, 'brand-logo brand-logo-login');
            } else {
                echo '<strong>' . htmlspecialchars($companyName) . '</strong>';
            }
            ?>
        </div>

        <h1>Create your account</h1>
        <p>Register to access your HIG Crowdfunding dashboard.</p>

        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $error): ?>
                    <div><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <div class="mb-3">
                <label class="form-label">Full Name</label>
                <input class="form-control" name="full_name" placeholder="Enter your full name" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Email Address</label>
                <input class="form-control" type="email" name="email" placeholder="name@example.com" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Phone Number</label>
                <input class="form-control" name="phone" placeholder="08012345678" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Password</label>
                <input class="form-control" type="password" name="password" placeholder="Create password" required>
            </div>

            <div class="mb-4">
                <label class="form-label">Confirm Password</label>
                <input class="form-control" type="password" name="confirm_password" placeholder="Confirm password" required>
            </div>

            <button class="btn btn-primary w-100" type="submit">
                Create Account
            </button>
        </form>

        <div class="login-link">
            Already have an account?
            <a href="<?php echo e(app_url('pages/group_login.php')); ?>">Login</a>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../includes/group_footer.php'; ?>