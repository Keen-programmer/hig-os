<?php
$page_title = 'Edit Lead';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/lead_helpers.php';
require_once __DIR__ . '/../includes/pipeline_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_pipeline_schema($pdo);
$leadId = (int) ($_GET['id'] ?? 0);
$lead = $leadId > 0 ? get_lead($pdo, $leadId) : null;

if (!$lead) {
    http_response_code(404);
    exit('Lead not found.');
}

$users = get_users_for_assignment($pdo);
$errors = [];
$formData = $lead;
$formData['notes'] = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$formData, $errors] = validate_lead_input($_POST);

    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            $statement = $pdo->prepare(
                'UPDATE leads
                 SET full_name = :full_name,
                     phone = :phone,
                     email = :email,
                     source = :source,
                     budget = :budget,
                     preferred_location = :preferred_location,
                     property_type = :property_type,
                     status = :status,
                     pipeline_stage_id = :pipeline_stage_id,
                     assigned_to = :assigned_to,
                     lead_score = :lead_score
                 WHERE id = :id'
            );
            $pipelineStage = get_pipeline_stage_by_status($pdo, $formData['status']);
            $statement->execute([
                'full_name' => $formData['full_name'],
                'phone' => $formData['phone'],
                'email' => $formData['email'] !== '' ? $formData['email'] : null,
                'source' => $formData['source'],
                'budget' => $formData['budget'],
                'preferred_location' => $formData['preferred_location'] !== '' ? $formData['preferred_location'] : null,
                'property_type' => $formData['property_type'] !== '' ? $formData['property_type'] : null,
                'status' => $formData['status'],
                'pipeline_stage_id' => $pipelineStage ? (int) $pipelineStage['id'] : null,
                'assigned_to' => $formData['assigned_to'],
                'lead_score' => $formData['lead_score'],
                'id' => $leadId,
            ]);

            log_lead_activity($pdo, $leadId, (int) $_SESSION['user_id'], 'updated', 'Lead information updated.');

            if ($lead['status'] !== $formData['status']) {
                $oldPipelineStage = get_pipeline_stage_by_status($pdo, $lead['status']);
                log_lead_activity(
                    $pdo,
                    $leadId,
                    (int) $_SESSION['user_id'],
                    'status_changed',
                    'Status changed from ' . $lead['status'] . ' to ' . $formData['status'] . '.'
                );

                if ($oldPipelineStage && $pipelineStage) {
                    $historyStatement = $pdo->prepare(
                        'INSERT INTO pipeline_history (lead_id, old_stage, new_stage, changed_by)
                         VALUES (:lead_id, :old_stage, :new_stage, :changed_by)'
                    );
                    $historyStatement->execute([
                        'lead_id' => $leadId,
                        'old_stage' => $oldPipelineStage['name'],
                        'new_stage' => $pipelineStage['name'],
                        'changed_by' => (int) $_SESSION['user_id'],
                    ]);
                }
            }

            $pdo->commit();
            header('Location: ' . app_url('pages/lead_view.php?id=' . $leadId));
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Lead could not be updated. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">CRM</span>
                <h1>Edit Lead</h1>
                <p>Update lead details, status, assignment, and scoring.</p>
            </div>
            <div class="topbar-actions">
                <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/lead_view.php?id=' . $leadId)); ?>"><i class="bi bi-arrow-left"></i> Back</a>
            </div>
        </header>

        <?php if ($errors !== []): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $error): ?>
                    <div><?php echo e($error); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <section class="dashboard-panel module-panel">
            <form class="row g-3" method="post" action="<?php echo e(app_url('pages/lead_edit.php?id=' . $leadId)); ?>">
                <div class="col-md-6">
                    <label class="form-label" for="full_name">Name</label>
                    <input class="form-control" id="full_name" name="full_name" value="<?php echo e($formData['full_name']); ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="phone">Phone</label>
                    <input class="form-control" id="phone" name="phone" value="<?php echo e($formData['phone']); ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" type="email" id="email" name="email" value="<?php echo e((string) $formData['email']); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="source">Source</label>
                    <select class="form-select" id="source" name="source" required>
                        <?php foreach (LEAD_SOURCES as $source): ?>
                            <option value="<?php echo e($source); ?>" <?php echo $formData['source'] === $source ? 'selected' : ''; ?>><?php echo e($source); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="budget">Budget</label>
                    <input class="form-control" id="budget" name="budget" inputmode="decimal" value="<?php echo e((string) $formData['budget']); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="preferred_location">Preferred Location</label>
                    <input class="form-control" id="preferred_location" name="preferred_location" value="<?php echo e((string) $formData['preferred_location']); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="property_type">Property Type</label>
                    <input class="form-control" id="property_type" name="property_type" value="<?php echo e((string) $formData['property_type']); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status" required>
                        <?php foreach (LEAD_STATUSES as $status): ?>
                            <option value="<?php echo e($status); ?>" <?php echo $formData['status'] === $status ? 'selected' : ''; ?>><?php echo e($status); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="assigned_to">Assigned Agent</label>
                    <select class="form-select" id="assigned_to" name="assigned_to">
                        <option value="">Unassigned</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo (int) $user['id']; ?>" <?php echo (int) $formData['assigned_to'] === (int) $user['id'] ? 'selected' : ''; ?>><?php echo e($user['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="lead_score">Lead Score</label>
                    <input class="form-control" type="number" min="0" max="100" id="lead_score" name="lead_score" value="<?php echo (int) $formData['lead_score']; ?>">
                </div>
                <div class="col-12 d-flex justify-content-end gap-2">
                    <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/lead_view.php?id=' . $leadId)); ?>">Cancel</a>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle"></i> Update Lead</button>
                </div>
            </form>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
