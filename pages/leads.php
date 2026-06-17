<?php
$page_title = 'Leads';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/lead_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

$users = get_users_for_assignment($pdo);
$errors = [];
$success = '';

if (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
    $success = 'Lead deleted successfully.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_lead') {
    $leadId = (int) ($_POST['lead_id'] ?? 0);

    if ($leadId <= 0) {
        $errors[] = 'Invalid lead selected for deletion.';
    } else {
        $statement = $pdo->prepare('SELECT id FROM leads WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $leadId]);

        if (!$statement->fetch()) {
            $errors[] = 'Lead not found.';
        } else {
            $deleteStatement = $pdo->prepare('DELETE FROM leads WHERE id = :id');
            $deleteStatement->execute(['id' => $leadId]);

            header('Location: ' . app_url('pages/leads.php?deleted=1'));
            exit;
        }
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$sourceFilter = trim((string) ($_GET['source'] ?? ''));
$assignedFilter = (int) ($_GET['assigned_to'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$where = [];
$params = [];

if ($search !== '') {
    $where[] = '(leads.full_name LIKE :search_name OR leads.phone LIKE :search_phone OR leads.email LIKE :search_email OR leads.preferred_location LIKE :search_location)';
    $searchTerm = '%' . $search . '%';
    $params['search_name'] = $searchTerm;
    $params['search_phone'] = $searchTerm;
    $params['search_email'] = $searchTerm;
    $params['search_location'] = $searchTerm;
}

if (in_array($statusFilter, LEAD_STATUSES, true)) {
    $where[] = 'leads.status = :status';
    $params['status'] = $statusFilter;
}

if (in_array($sourceFilter, LEAD_SOURCES, true)) {
    $where[] = 'leads.source = :source';
    $params['source'] = $sourceFilter;
}

if ($assignedFilter > 0) {
    $where[] = 'leads.assigned_to = :assigned_to';
    $params['assigned_to'] = $assignedFilter;
}

$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$countStatement = $pdo->prepare("SELECT COUNT(*) FROM leads {$whereSql}");
$countStatement->execute($params);
$totalLeads = (int) $countStatement->fetchColumn();
$totalPages = max(1, (int) ceil($totalLeads / $perPage));

$leadStatement = $pdo->prepare(
    "SELECT leads.*, users.name AS assigned_name
     FROM leads
     LEFT JOIN users ON users.id = leads.assigned_to
     {$whereSql}
     ORDER BY leads.created_at DESC
     LIMIT :limit OFFSET :offset"
);

foreach ($params as $key => $value) {
    $leadStatement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}

$leadStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$leadStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
$leadStatement->execute();
$leads = $leadStatement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">CRM</span>
                <h1>Leads</h1>
                <p>Search, filter, assign, and track every lead from first contact to close.</p>
            </div>
            <div class="topbar-actions">
                <a class="btn btn-primary" href="<?php echo e(app_url('pages/lead_create.php')); ?>"><i class="bi bi-plus-lg"></i> Add Lead</a>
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
            <div class="alert alert-success">
                <?php echo e($success); ?>
            </div>
        <?php endif; ?>

        <section class="dashboard-panel module-panel">
            <form class="row g-3 align-items-end" method="get" action="<?php echo e(app_url('pages/leads.php')); ?>">
                <div class="col-lg-4">
                    <label class="form-label" for="search">Search</label>
                    <input class="form-control" type="search" id="search" name="search" value="<?php echo e($search); ?>" placeholder="Name, phone, email, location">
                </div>
                <div class="col-md-4 col-lg-2">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach (LEAD_STATUSES as $status): ?>
                            <option value="<?php echo e($status); ?>" <?php echo $statusFilter === $status ? 'selected' : ''; ?>><?php echo e($status); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 col-lg-2">
                    <label class="form-label" for="source">Source</label>
                    <select class="form-select" id="source" name="source">
                        <option value="">All sources</option>
                        <?php foreach (LEAD_SOURCES as $source): ?>
                            <option value="<?php echo e($source); ?>" <?php echo $sourceFilter === $source ? 'selected' : ''; ?>><?php echo e($source); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 col-lg-2">
                    <label class="form-label" for="assigned_to_filter">Assigned</label>
                    <select class="form-select" id="assigned_to_filter" name="assigned_to">
                        <option value="">All agents</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo (int) $user['id']; ?>" <?php echo $assignedFilter === (int) $user['id'] ? 'selected' : ''; ?>><?php echo e($user['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Filter</button>
                </div>
            </form>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Lead Pipeline</span>
                    <h2>Lead List</h2>
                </div>
                <span class="status-pill"><?php echo number_format($totalLeads); ?> records</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle crm-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>Source</th>
                            <th>Budget</th>
                            <th>Status</th>
                            <th>Assigned Agent</th>
                            <th>Date Created</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($leads === []): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No leads found.</td>
                            </tr>
                        <?php endif; ?>

                        <?php foreach ($leads as $lead): ?>
                            <tr>
                                <td>
                                    <strong><?php echo e($lead['full_name']); ?></strong>
                                    <?php if (!empty($lead['email'])): ?>
                                        <small class="d-block text-muted"><?php echo e($lead['email']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e($lead['phone']); ?></td>
                                <td><?php echo e($lead['source']); ?></td>
                                <td><?php echo e(format_money($lead['budget'])); ?></td>
                                <td><span class="badge <?php echo e(status_badge_class($lead['status'])); ?>"><?php echo e($lead['status']); ?></span></td>
                                <td><?php echo e($lead['assigned_name'] ?? 'Unassigned'); ?></td>
                                <td><?php echo e(date('M j, Y', strtotime($lead['created_at']))); ?></td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a class="btn btn-outline-primary" href="<?php echo e(app_url('pages/lead_view.php?id=' . (int) $lead['id'])); ?>">View</a>
                                        <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/lead_edit.php?id=' . (int) $lead['id'])); ?>">Edit</a>
                                        <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#deleteLeadModal<?php echo (int) $lead['id']; ?>">Delete</button>
                                    </div>

                                    <div class="modal fade text-start" id="deleteLeadModal<?php echo (int) $lead['id']; ?>" tabindex="-1" aria-labelledby="deleteLeadModalLabel<?php echo (int) $lead['id']; ?>" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h2 class="modal-title fs-5" id="deleteLeadModalLabel<?php echo (int) $lead['id']; ?>">Delete lead?</h2>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    This will permanently delete <?php echo e($lead['full_name']); ?> and all related notes and activity history.
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                                    <form method="post" action="<?php echo e(app_url('pages/leads.php')); ?>">
                                                        <input type="hidden" name="action" value="delete_lead">
                                                        <input type="hidden" name="lead_id" value="<?php echo (int) $lead['id']; ?>">
                                                        <button type="submit" class="btn btn-danger">Delete Lead</button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav aria-label="Lead pagination">
                    <ul class="pagination justify-content-end mb-0">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php
                            $query = http_build_query([
                                'search' => $search,
                                'status' => $statusFilter,
                                'source' => $sourceFilter,
                                'assigned_to' => $assignedFilter ?: '',
                                'page' => $i,
                            ]);
                            ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo e(app_url('pages/leads.php?' . $query)); ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            <?php endif; ?>
        </section>

    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
