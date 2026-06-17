<?php
$page_title = 'Buyer Profile';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/group_auth.php';
require_group_auth();
require_once __DIR__ . '/../includes/group_purchase_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_group_purchase_schema($pdo);

$errors = [];
$success = '';

$statement = $pdo->prepare('SELECT * FROM group_users WHERE id = :id LIMIT 1');
$statement->execute(['id' => (int) $_SESSION['group_user_id']]);
$groupUser = $statement->fetch();

if (!$groupUser) {
    header('Location: ' . app_url('pages/group_login.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = trim((string) ($_POST['phone'] ?? ''));

        if ($fullName === '') {
            $errors[] = 'Full name is required.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }

        if ($phone === '') {
            $errors[] = 'Phone number is required.';
        }

        if ($errors === []) {
            $duplicate = $pdo->prepare('SELECT id FROM group_users WHERE email = :email AND id <> :id LIMIT 1');
            $duplicate->execute(['email' => $email, 'id' => (int) $groupUser['id']]);

            if ($duplicate->fetch()) {
                $errors[] = 'Another buyer account already uses that email address.';
            }
        }

        if ($errors === []) {
            $update = $pdo->prepare('UPDATE group_users SET full_name = :full_name, email = :email, phone = :phone WHERE id = :id');
            $update->execute([
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone,
                'id' => (int) $groupUser['id'],
            ]);

            $_SESSION['group_user_name'] = $fullName;
            $_SESSION['group_user_email'] = $email;
            $success = 'Profile updated successfully.';
        }
    }

    if ($action === 'password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if (!password_verify($currentPassword, (string) $groupUser['password'])) {
            $errors[] = 'Current password is incorrect.';
        }

        if (strlen($newPassword) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        }

        if ($newPassword !== $confirmPassword) {
            $errors[] = 'New password and confirmation do not match.';
        }

        if ($errors === []) {
            $update = $pdo->prepare('UPDATE group_users SET password = :password WHERE id = :id');
            $update->execute([
                'password' => password_hash($newPassword, PASSWORD_DEFAULT),
                'id' => (int) $groupUser['id'],
            ]);
            $success = 'Password changed successfully.';
        }
    }

    $statement->execute(['id' => (int) $_SESSION['group_user_id']]);
    $groupUser = $statement->fetch();
}

require_once __DIR__ . '/../includes/group_header.php';
?>

<header class="group-page-heading">
    <div>
        <span class="page-kicker">Account</span>
        <h1>Profile</h1>
        <p>Keep your buyer details and password up to date.</p>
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

<section class="lead-detail-grid">
    <div class="dashboard-panel module-panel">
        <div class="section-heading"><div><span class="page-kicker">Profile</span><h2>Personal Details</h2></div></div>
        <form class="row g-3" method="post" action="<?php echo e(app_url('pages/group_profile.php')); ?>">
            <input type="hidden" name="action" value="profile">
            <div class="col-md-6">
                <label class="form-label" for="full_name">Full Name</label>
                <input class="form-control" id="full_name" name="full_name" value="<?php echo e($groupUser['full_name']); ?>" placeholder="Enter your full name" required>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" type="email" id="email" name="email" value="<?php echo e($groupUser['email']); ?>" placeholder="e.g. name@example.com" required>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="phone">Phone</label>
                <input class="form-control" id="phone" name="phone" value="<?php echo e($groupUser['phone']); ?>" placeholder="e.g. 08012345678" required>
            </div>
            <div class="col-12 d-flex justify-content-end">
                <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle"></i> Save Profile</button>
            </div>
        </form>
    </div>

    <div class="dashboard-panel module-panel">
        <div class="section-heading"><div><span class="page-kicker">Security</span><h2>Change Password</h2></div></div>
        <form class="row g-3" method="post" action="<?php echo e(app_url('pages/group_profile.php')); ?>">
            <input type="hidden" name="action" value="password">
            <div class="col-12">
                <label class="form-label" for="current_password">Current Password</label>
                <input class="form-control" type="password" id="current_password" name="current_password" placeholder="Enter your password" required>
            </div>
            <div class="col-12">
                <label class="form-label" for="new_password">New Password</label>
                <input class="form-control" type="password" id="new_password" name="new_password" placeholder="Enter your password" minlength="8" required>
            </div>
            <div class="col-12">
                <label class="form-label" for="confirm_password">Confirm New Password</label>
                <input class="form-control" type="password" id="confirm_password" name="confirm_password" placeholder="Confirm your password" minlength="8" required>
            </div>
            <div class="col-12 d-flex justify-content-end">
                <button class="btn btn-primary" type="submit"><i class="bi bi-shield-lock"></i> Change Password</button>
            </div>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/group_footer.php'; ?>
