<?php
$page_title = 'Payment Settings';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}
require_once __DIR__ . '/../includes/single_buyer_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_single_buyer_schema($pdo);

$errors = [];
$flashMessages = get_flash_messages();
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;

if ($editId > 0) {
    $statement = $pdo->prepare('SELECT * FROM payment_settings WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $editId]);
    $editing = $statement->fetch() ?: null;
}

$old = [
    'bank_name' => (string) ($editing['bank_name'] ?? ''),
    'account_name' => (string) ($editing['account_name'] ?? ''),
    'account_number' => (string) ($editing['account_number'] ?? ''),
    'payment_instruction' => (string) ($editing['payment_instruction'] ?? ''),
    'payment_type' => (string) (($editing['payment_type'] ?? '') ?: 'Bank Transfer'),
    'currency' => (string) (($editing['currency'] ?? '') ?: 'NGN'),
    'status' => (string) (($editing['status'] ?? '') ?: 'active'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'save_payment_setting');
    $postId = (int) ($_POST['id'] ?? 0);
    $formKey = 'admin_payment_settings_' . ($postId > 0 ? $postId : 'new');

    if (!validateFormToken($formKey, $_POST['form_token'] ?? null)) {
        $errors[] = 'This form has already been submitted or expired. Please refresh and try again.';
    }

    $old = [
        'bank_name' => trim((string) ($_POST['bank_name'] ?? '')),
        'account_name' => trim((string) ($_POST['account_name'] ?? '')),
        'account_number' => trim((string) ($_POST['account_number'] ?? '')),
        'payment_instruction' => trim((string) ($_POST['payment_instruction'] ?? '')),
        'payment_type' => trim((string) ($_POST['payment_type'] ?? 'Bank Transfer')),
        'currency' => strtoupper(trim((string) ($_POST['currency'] ?? 'NGN'))),
        'status' => (string) ($_POST['status'] ?? 'active'),
    ];

    if ($errors === []) {
        if ($old['bank_name'] === '') {
            $errors[] = 'Enter the bank name.';
        }
        if ($old['account_name'] === '') {
            $errors[] = 'Enter the account name.';
        }
        if ($old['account_number'] === '') {
            $errors[] = 'Enter the account number.';
        }
        if (!in_array($old['status'], ['active', 'inactive'], true)) {
            $errors[] = 'Select a valid status.';
        }
        if ($old['currency'] === '') {
            $old['currency'] = 'NGN';
        }
        if ($old['payment_type'] === '') {
            $old['payment_type'] = 'Bank Transfer';
        }
    }

    if ($errors === [] && $action === 'save_payment_setting') {
        if ($postId > 0) {
            $statement = $pdo->prepare(
                "UPDATE payment_settings
                 SET bank_name = :bank_name,
                     account_name = :account_name,
                     account_number = :account_number,
                     payment_instruction = :payment_instruction,
                     payment_type = :payment_type,
                     currency = :currency,
                     status = :status
                 WHERE id = :id"
            );
            $statement->execute($old + ['id' => $postId]);
            $message = 'Payment account updated.';
        } else {
            $statement = $pdo->prepare(
                "INSERT INTO payment_settings (bank_name, account_name, account_number, payment_instruction, payment_type, currency, status)
                 VALUES (:bank_name, :account_name, :account_number, :payment_instruction, :payment_type, :currency, :status)"
            );
            $statement->execute($old);
            $message = 'Payment account added.';
        }

        invalidateFormToken($formKey);
        set_flash_message('success', $message);
        header('Location: ' . app_url('admin/payment_settings.php'));
        exit;
    }
}

$accounts = $pdo->query('SELECT * FROM payment_settings ORDER BY status ASC, id DESC')->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Single Buyer Portal</span>
                <h1>Payment Settings</h1>
                <p>Add the payment accounts and instructions buyers should use.</p>
            </div>
        </header>

        <?php foreach ($flashMessages as $flash): ?><div class="alert alert-<?php echo e((string) ($flash['type'] ?? 'info')); ?>"><?php echo e((string) ($flash['message'] ?? '')); ?></div><?php endforeach; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endforeach; ?>

        <div class="row g-4">
            <div class="col-lg-5">
                <section class="dashboard-panel module-panel">
                    <div class="section-heading">
                        <div><span class="page-kicker"><?php echo $editing ? 'Edit Account' : 'New Account'; ?></span><h2><?php echo $editing ? 'Update Payment Details' : 'Add Payment Details'; ?></h2></div>
                    </div>
                    <form method="post" action="<?php echo e(app_url('admin/payment_settings.php' . ($editing ? '?edit=' . (int) $editing['id'] : ''))); ?>" data-prevent-double-submit>
                        <input type="hidden" name="action" value="save_payment_setting">
                        <input type="hidden" name="id" value="<?php echo (int) ($editing['id'] ?? 0); ?>">
                        <?php echo form_token_input('admin_payment_settings_' . ((int) ($editing['id'] ?? 0) > 0 ? (int) $editing['id'] : 'new')); ?>

                        <label class="form-label" for="bank_name">Bank Name</label>
                        <input class="form-control mb-3" id="bank_name" name="bank_name" value="<?php echo e($old['bank_name']); ?>" required>

                        <label class="form-label" for="account_name">Account Name</label>
                        <input class="form-control mb-3" id="account_name" name="account_name" value="<?php echo e($old['account_name']); ?>" required>

                        <label class="form-label" for="account_number">Account Number</label>
                        <input class="form-control mb-3" id="account_number" name="account_number" value="<?php echo e($old['account_number']); ?>" required>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="payment_type">Payment Type</label>
                                <select class="form-select mb-3" id="payment_type" name="payment_type">
                                    <?php foreach (['Bank Transfer', 'Other'] as $type): ?>
                                        <option value="<?php echo e($type); ?>" <?php echo $old['payment_type'] === $type ? 'selected' : ''; ?>><?php echo e($type); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="currency">Currency</label>
                                <input class="form-control mb-3" id="currency" name="currency" value="<?php echo e($old['currency']); ?>" maxlength="10">
                            </div>
                        </div>

                        <label class="form-label" for="payment_instruction">Payment Instruction</label>
                        <textarea class="form-control mb-3" id="payment_instruction" name="payment_instruction" rows="5"><?php echo e($old['payment_instruction']); ?></textarea>

                        <label class="form-label" for="status">Status</label>
                        <select class="form-select mb-4" id="status" name="status">
                            <option value="active" <?php echo $old['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $old['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>

                        <button class="btn btn-primary w-100" type="submit"><?php echo $editing ? 'Save Changes' : 'Add Payment Account'; ?></button>
                        <?php if ($editing): ?><a class="btn btn-outline-primary w-100 mt-2" href="<?php echo e(app_url('admin/payment_settings.php')); ?>">Cancel Edit</a><?php endif; ?>
                    </form>
                </section>
            </div>

            <div class="col-lg-7">
                <section class="dashboard-panel module-panel">
                    <div class="section-heading"><div><span class="page-kicker">Accounts</span><h2>Buyer Payment Accounts</h2></div></div>
                    <?php if ($accounts === []): ?>
                        <p class="text-muted mb-0">No payment account has been added yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle crm-table">
                                <thead><tr><th>Account</th><th>Bank</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                                <tbody>
                                    <?php foreach ($accounts as $account): ?>
                                        <tr>
                                            <td><strong><?php echo e((string) $account['account_name']); ?></strong><small class="d-block text-muted"><?php echo e((string) $account['account_number']); ?> · <?php echo e((string) $account['currency']); ?></small></td>
                                            <td><?php echo e((string) $account['bank_name']); ?></td>
                                            <td><span class="badge <?php echo (string) $account['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary'; ?>"><?php echo e(ucfirst((string) $account['status'])); ?></span></td>
                                            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo e(app_url('admin/payment_settings.php?edit=' . (int) $account['id'])); ?>">Edit</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
