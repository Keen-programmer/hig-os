<?php
$page_title = 'Single Buyer Requests';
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

$requestType = trim((string) ($_GET['request_type'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$feeStatus = trim((string) ($_GET['consultation_fee_status'] ?? ''));
$where = [];
$params = [];

if (in_array($requestType, SINGLE_BUYER_REQUEST_TYPES, true)) {
    $where[] = 'single_buyer_requests.request_type = :request_type';
    $params['request_type'] = $requestType;
}

if (in_array($status, SINGLE_BUYER_REQUEST_STATUSES, true)) {
    $where[] = 'single_buyer_requests.status = :status';
    $params['status'] = $status;
}

if (in_array($feeStatus, SINGLE_BUYER_CONSULTATION_FEE_STATUSES, true)) {
    $where[] = 'single_buyer_requests.consultation_fee_status = :fee_status';
    $params['fee_status'] = $feeStatus;
}

$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
$statement = $pdo->prepare(
    "SELECT single_buyer_requests.*, group_users.full_name AS buyer_name, group_users.email AS buyer_email
     FROM single_buyer_requests
     INNER JOIN group_users ON group_users.id = single_buyer_requests.buyer_id
     {$whereSql}
     ORDER BY single_buyer_requests.created_at DESC"
);
$statement->execute($params);
$requests = $statement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Single Buyer Portal</span>
                <h1>Single Buyer Requests</h1>
                <p>Review submitted turnkey, finishing, and portfolio requests.</p>
            </div>
        </header>

        <section class="dashboard-panel module-panel">
            <form class="row g-3 align-items-end" method="get" action="<?php echo e(app_url('pages/single_buyer_requests.php')); ?>">
                <div class="col-md-4">
                    <label class="form-label" for="request_type">Request Type</label>
                    <select class="form-select" id="request_type" name="request_type">
                        <option value="">All types</option>
                        <?php foreach (SINGLE_BUYER_REQUEST_TYPES as $type): ?>
                            <option value="<?php echo e($type); ?>" <?php echo $requestType === $type ? 'selected' : ''; ?>><?php echo e(single_buyer_request_type_label($type)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach (SINGLE_BUYER_REQUEST_STATUSES as $item): ?>
                            <option value="<?php echo e($item); ?>" <?php echo $status === $item ? 'selected' : ''; ?>><?php echo e(single_buyer_status_label($item)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="consultation_fee_status">Fee Status</label>
                    <select class="form-select" id="consultation_fee_status" name="consultation_fee_status">
                        <option value="">All fee statuses</option>
                        <?php foreach (SINGLE_BUYER_CONSULTATION_FEE_STATUSES as $item): ?>
                            <option value="<?php echo e($item); ?>" <?php echo $feeStatus === $item ? 'selected' : ''; ?>><?php echo e(single_buyer_consultation_fee_status_label($item)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Filter</button>
                </div>
            </form>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Requests</span>
                    <h2>Submitted Requests</h2>
                </div>
                <span class="status-pill"><?php echo number_format(count($requests)); ?> records</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle crm-table">
                    <thead>
                        <tr>
                            <th>Buyer</th>
                            <th>Request Type</th>
                            <th>Location</th>
                            <th>Budget</th>
                            <th>Status</th>
                            <th>Fee Status</th>
                            <th>Submitted</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($requests === []): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No single buyer requests found.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($requests as $request): ?>
                            <tr>
                                <td><strong><?php echo e((string) $request['buyer_name']); ?></strong><small class="d-block text-muted"><?php echo e((string) $request['buyer_email']); ?></small></td>
                                <td><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></td>
                                <td><?php echo e(single_buyer_request_location($request)); ?></td>
                                <td><?php echo e(single_buyer_format_money($request['budget'] ?? null)); ?></td>
                                <td><span class="badge <?php echo e(single_buyer_status_badge_class((string) $request['status'])); ?>"><?php echo e(single_buyer_status_label((string) $request['status'])); ?></span></td>
                                <td><?php echo e(single_buyer_consultation_fee_status_label((string) $request['consultation_fee_status'])); ?></td>
                                <td><?php echo e(date('M j, Y', strtotime((string) $request['created_at']))); ?></td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?php echo e(app_url('pages/single_buyer_request_view.php?id=' . (int) $request['id'])); ?>">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
