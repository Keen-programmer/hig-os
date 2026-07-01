<?php
$page_title = 'Profile';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$errors = [];
$success = '';
$flashMessages = get_flash_messages();
$formKey = 'single_buyer_profile_' . (int) $buyer['id'];
$old = [
    'full_name' => (string) $buyer['full_name'],
    'email' => (string) $buyer['email'],
    'phone' => (string) $buyer['phone'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = [
        'full_name' => trim((string) ($_POST['full_name'] ?? '')),
        'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
        'phone' => trim((string) ($_POST['phone'] ?? '')),
    ];

    if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    }

    if ($old['full_name'] === '') {
        $errors[] = 'Full name is required.';
    }

    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    if ($old['phone'] === '' || strlen(preg_replace('/\D/', '', $old['phone'])) < 7) {
        $errors[] = 'Enter a valid phone number.';
    }

    if ($errors === []) {
        $duplicate = $pdo->prepare('SELECT id FROM group_users WHERE email = :email AND id <> :id LIMIT 1');
        $duplicate->execute(['email' => $old['email'], 'id' => (int) $buyer['id']]);

        if ($duplicate->fetch()) {
            $errors[] = 'Another account already uses that email address.';
        }
    }

    if ($errors === []) {
        $update = $pdo->prepare('UPDATE group_users SET full_name = :full_name, email = :email, phone = :phone WHERE id = :id');
        $update->execute([
            'full_name' => $old['full_name'],
            'email' => $old['email'],
            'phone' => $old['phone'],
            'id' => (int) $buyer['id'],
        ]);
        $_SESSION['single_buyer_name'] = $old['full_name'];
        $_SESSION['single_buyer_email'] = $old['email'];
        invalidateFormToken($formKey);
        set_flash_message('success', 'Profile updated successfully.');
        header('Location: ' . app_url('single_buyer/profile.php'));
        exit;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div><span class="single-kicker">Profile</span><h1>My Profile</h1><p>Keep your contact details up to date so HIG can reach you easily.</p></div>
</header>

<section class="single-panel">
    <?php foreach ($flashMessages as $flash): ?><div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div><?php endforeach; ?>
    <?php if ($success !== ''): ?><div class="alert alert-success"><?php echo e($success); ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>
    <form method="post" action="<?php echo e(app_url('single_buyer/profile.php')); ?>" class="single-form-grid" data-prevent-double-submit>
        <?php echo form_token_input($formKey); ?>
        <div class="single-form-section">
            <h2>Account Details</h2>
            <label class="form-label" for="full_name">Full Name</label>
            <input class="form-control mb-3" id="full_name" name="full_name" value="<?php echo e($old['full_name']); ?>" required>
            <label class="form-label" for="email">Email</label>
            <input class="form-control mb-3" type="email" id="email" name="email" value="<?php echo e($old['email']); ?>" required>
            <label class="form-label" for="phone">Phone</label>
            <input class="form-control" id="phone" name="phone" value="<?php echo e($old['phone']); ?>" required>
        </div>
        <div class="single-form-section">
            <h2>Account Access</h2>
            <p class="single-muted">You can log out when you are done. Your profile details will stay saved.</p>
            <a class="btn btn-outline-danger" href="<?php echo e(app_url('single_buyer/logout.php')); ?>" data-confirm-logout>Logout</a>
        </div>
        <div class="single-form-actions">
            <span></span>
            <button class="btn btn-primary" type="submit">Save Profile</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
