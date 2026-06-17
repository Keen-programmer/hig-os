<?php
$page_title = 'Pipeline';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/lead_helpers.php';
require_once __DIR__ . '/../includes/pipeline_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_pipeline_schema($pdo);

$users = get_users_for_assignment($pdo);
$stages = get_pipeline_stages($pdo);
$search = trim((string) ($_GET['search'] ?? ''));
$assignedFilter = (int) ($_GET['assigned_to'] ?? 0);
$stageFilter = (int) ($_GET['stage_id'] ?? 0);
$sourceFilter = trim((string) ($_GET['source'] ?? ''));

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

if ($assignedFilter > 0) {
    $where[] = 'leads.assigned_to = :assigned_to';
    $params['assigned_to'] = $assignedFilter;
}

if ($stageFilter > 0) {
    $where[] = 'leads.pipeline_stage_id = :stage_id';
    $params['stage_id'] = $stageFilter;
}

if (in_array($sourceFilter, LEAD_SOURCES, true)) {
    $where[] = 'leads.source = :source';
    $params['source'] = $sourceFilter;
}

$whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

$statement = $pdo->prepare(
    "SELECT leads.*, users.name AS assigned_name, pipeline_stages.name AS stage_name, pipeline_stages.position AS stage_position
     FROM leads
     LEFT JOIN users ON users.id = leads.assigned_to
     LEFT JOIN pipeline_stages ON pipeline_stages.id = leads.pipeline_stage_id
     {$whereSql}
     ORDER BY pipeline_stages.position ASC, leads.updated_at DESC"
);
$statement->execute($params);
$leads = $statement->fetchAll();

$leadsByStage = [];
foreach ($stages as $stage) {
    $leadsByStage[(int) $stage['id']] = [];
}

foreach ($leads as $lead) {
    $stageId = (int) ($lead['pipeline_stage_id'] ?? 0);
    if (!isset($leadsByStage[$stageId])) {
        $leadsByStage[$stageId] = [];
    }
    $leadsByStage[$stageId][] = $lead;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Sales Pipeline</span>
                <h1>Pipeline Board</h1>
                <p>Move leads through the sales process without reloading the page.</p>
            </div>
            <div class="topbar-actions">
                <a class="btn btn-primary" href="<?php echo e(app_url('pages/lead_create.php')); ?>"><i class="bi bi-plus-lg"></i> Add Lead</a>
            </div>
        </header>

        <section class="dashboard-panel module-panel">
            <form class="row g-3 align-items-end" method="get" action="<?php echo e(app_url('pages/pipeline.php')); ?>">
                <div class="col-lg-4">
                    <label class="form-label" for="search">Search Leads</label>
                    <input class="form-control" type="search" id="search" name="search" value="<?php echo e($search); ?>" placeholder="Name, phone, email, location">
                </div>
                <div class="col-md-4 col-lg-2">
                    <label class="form-label" for="assigned_to">Assigned Agent</label>
                    <select class="form-select" id="assigned_to" name="assigned_to">
                        <option value="">All agents</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo (int) $user['id']; ?>" <?php echo $assignedFilter === (int) $user['id'] ? 'selected' : ''; ?>><?php echo e($user['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 col-lg-2">
                    <label class="form-label" for="stage_id">Stage</label>
                    <select class="form-select" id="stage_id" name="stage_id">
                        <option value="">All stages</option>
                        <?php foreach ($stages as $stage): ?>
                            <option value="<?php echo (int) $stage['id']; ?>" <?php echo $stageFilter === (int) $stage['id'] ? 'selected' : ''; ?>><?php echo e($stage['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 col-lg-2">
                    <label class="form-label" for="source">Lead Source</label>
                    <select class="form-select" id="source" name="source">
                        <option value="">All sources</option>
                        <?php foreach (LEAD_SOURCES as $source): ?>
                            <option value="<?php echo e($source); ?>" <?php echo $sourceFilter === $source ? 'selected' : ''; ?>><?php echo e($source); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i> Filter</button>
                </div>
            </form>
        </section>

        <div class="pipeline-toast" data-pipeline-toast role="status" aria-live="polite"></div>

        <section class="pipeline-board" data-update-url="<?php echo e(app_url('pages/pipeline_update.php')); ?>">
            <?php foreach ($stages as $stage): ?>
                <?php $stageLeads = $leadsByStage[(int) $stage['id']] ?? []; ?>
                <div class="pipeline-column" data-stage-id="<?php echo (int) $stage['id']; ?>">
                    <div class="pipeline-column-header">
                        <div>
                            <span class="page-kicker">Stage</span>
                            <h2><?php echo e($stage['name']); ?></h2>
                        </div>
                        <span class="pipeline-count"><?php echo count($stageLeads); ?></span>
                    </div>

                    <div class="pipeline-card-list" data-stage-id="<?php echo (int) $stage['id']; ?>">
                        <?php if ($stageLeads === []): ?>
                            <div class="pipeline-empty">Drop leads here</div>
                        <?php endif; ?>

                        <?php foreach ($stageLeads as $lead): ?>
                            <article class="pipeline-card" draggable="true" data-lead-id="<?php echo (int) $lead['id']; ?>" data-stage-id="<?php echo (int) $stage['id']; ?>">
                                <div class="pipeline-card-top">
                                    <h3><?php echo e($lead['full_name']); ?></h3>
                                    <span><?php echo (int) $lead['lead_score']; ?></span>
                                </div>
                                <p><i class="bi bi-telephone"></i> <?php echo e($lead['phone']); ?></p>
                                <p><i class="bi bi-cash-stack"></i> <?php echo e(format_money($lead['budget'])); ?></p>
                                <p><i class="bi bi-person-check"></i> <?php echo e($lead['assigned_name'] ?? 'Unassigned'); ?></p>
                                <a href="<?php echo e(app_url('pages/lead_view.php?id=' . (int) $lead['id'])); ?>">View lead</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
    </main>
</div>

<script src="<?php echo e(asset_url('js/pipeline.js')); ?>?v=2"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
