<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/lead_helpers.php';
require_once __DIR__ . '/../includes/pipeline_helpers.php';

header('Content-Type: application/json');

if (!$pdo instanceof PDO) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
    exit;
}

ensure_pipeline_schema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$leadId = (int) ($_POST['lead_id'] ?? 0);
$stageId = (int) ($_POST['stage_id'] ?? 0);

if ($leadId <= 0 || $stageId <= 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid lead or stage.']);
    exit;
}

$leadStatement = $pdo->prepare(
    'SELECT leads.id, leads.status, leads.pipeline_stage_id, pipeline_stages.name AS old_stage
     FROM leads
     LEFT JOIN pipeline_stages ON pipeline_stages.id = leads.pipeline_stage_id
     WHERE leads.id = :lead_id
     LIMIT 1'
);
$leadStatement->execute(['lead_id' => $leadId]);
$lead = $leadStatement->fetch();

$stageStatement = $pdo->prepare(
    'SELECT id, name, status_value
     FROM pipeline_stages
     WHERE id = :stage_id
       AND is_active = 1
     LIMIT 1'
);
$stageStatement->execute(['stage_id' => $stageId]);
$newStage = $stageStatement->fetch();

if (!$lead || !$newStage) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Lead or stage was not found.']);
    exit;
}

if ((int) $lead['pipeline_stage_id'] === (int) $newStage['id']) {
    echo json_encode(['success' => true, 'message' => 'Lead is already in this stage.']);
    exit;
}

$oldStageName = $lead['old_stage'] ?: $lead['status'];
$newStageName = $newStage['name'];
$description = 'Lead moved from ' . $oldStageName . ' to ' . $newStageName . '.';

try {
    $pdo->beginTransaction();

    $updateStatement = $pdo->prepare(
        'UPDATE leads
         SET pipeline_stage_id = :pipeline_stage_id,
             status = :status
         WHERE id = :lead_id'
    );
    $updateStatement->execute([
        'pipeline_stage_id' => (int) $newStage['id'],
        'status' => $newStage['status_value'],
        'lead_id' => $leadId,
    ]);

    $historyStatement = $pdo->prepare(
        'INSERT INTO pipeline_history (lead_id, old_stage, new_stage, changed_by)
         VALUES (:lead_id, :old_stage, :new_stage, :changed_by)'
    );
    $historyStatement->execute([
        'lead_id' => $leadId,
        'old_stage' => $oldStageName,
        'new_stage' => $newStageName,
        'changed_by' => (int) $_SESSION['user_id'],
    ]);

    log_lead_activity($pdo, $leadId, (int) $_SESSION['user_id'], 'pipeline_stage_changed', $description);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => $description,
        'stage' => [
            'id' => (int) $newStage['id'],
            'name' => $newStageName,
            'status' => $newStage['status_value'],
        ],
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Pipeline stage could not be updated.']);
}
