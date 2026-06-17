<?php
$page_title = 'Lead Details';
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

$noteError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $note = trim((string) ($_POST['note'] ?? ''));

    if ($note === '') {
        $noteError = 'Enter a note before saving.';
    } else {
        $statement = $pdo->prepare(
            'INSERT INTO lead_notes (lead_id, user_id, note)
             VALUES (:lead_id, :user_id, :note)'
        );
        $statement->execute([
            'lead_id' => $leadId,
            'user_id' => (int) $_SESSION['user_id'],
            'note' => $note,
        ]);

        log_lead_activity($pdo, $leadId, (int) $_SESSION['user_id'], 'note_added', 'Note added.');
        header('Location: ' . app_url('pages/lead_view.php?id=' . $leadId));
        exit;
    }
}

$notesStatement = $pdo->prepare(
    'SELECT lead_notes.*, users.name AS user_name
     FROM lead_notes
     LEFT JOIN users ON users.id = lead_notes.user_id
     WHERE lead_notes.lead_id = :lead_id
     ORDER BY lead_notes.created_at DESC'
);
$notesStatement->execute(['lead_id' => $leadId]);
$notes = $notesStatement->fetchAll();

$activitiesStatement = $pdo->prepare(
    'SELECT lead_activities.*, users.name AS user_name
     FROM lead_activities
     LEFT JOIN users ON users.id = lead_activities.user_id
     WHERE lead_activities.lead_id = :lead_id
     ORDER BY lead_activities.created_at DESC'
);
$activitiesStatement->execute(['lead_id' => $leadId]);
$activities = $activitiesStatement->fetchAll();

$pipelineHistoryStatement = $pdo->prepare(
    'SELECT pipeline_history.*, users.name AS user_name
     FROM pipeline_history
     LEFT JOIN users ON users.id = pipeline_history.changed_by
     WHERE pipeline_history.lead_id = :lead_id
     ORDER BY pipeline_history.changed_at DESC'
);
$pipelineHistoryStatement->execute(['lead_id' => $leadId]);
$pipelineHistory = $pipelineHistoryStatement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Lead Profile</span>
                <h1><?php echo e($lead['full_name']); ?></h1>
                <p><?php echo e($lead['phone']); ?><?php echo !empty($lead['email']) ? ' - ' . e($lead['email']) : ''; ?></p>
            </div>
            <div class="topbar-actions d-flex gap-2">
                <a class="btn btn-outline-secondary" href="<?php echo e(app_url('pages/leads.php')); ?>"><i class="bi bi-arrow-left"></i> Leads</a>
                <a class="btn btn-primary" href="<?php echo e(app_url('pages/lead_edit.php?id=' . $leadId)); ?>"><i class="bi bi-pencil-square"></i> Edit</a>
            </div>
        </header>

        <section class="lead-detail-grid">
            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Information</span>
                        <h2>Lead Information</h2>
                    </div>
                    <span class="badge <?php echo e(status_badge_class($lead['status'])); ?>"><?php echo e($lead['status']); ?></span>
                </div>

                <dl class="detail-list">
                    <div>
                        <dt>Assigned Agent</dt>
                        <dd><?php echo e($lead['assigned_name'] ?? 'Unassigned'); ?></dd>
                    </div>
                    <div>
                        <dt>Source</dt>
                        <dd><?php echo e($lead['source']); ?></dd>
                    </div>
                    <div>
                        <dt>Budget</dt>
                        <dd><?php echo e(format_money($lead['budget'])); ?></dd>
                    </div>
                    <div>
                        <dt>Preferred Location</dt>
                        <dd><?php echo e($lead['preferred_location'] ?? '-'); ?></dd>
                    </div>
                    <div>
                        <dt>Property Type</dt>
                        <dd><?php echo e($lead['property_type'] ?? '-'); ?></dd>
                    </div>
                    <div>
                        <dt>Lead Score</dt>
                        <dd><?php echo (int) $lead['lead_score']; ?>/100</dd>
                    </div>
                    <div>
                        <dt>Created By</dt>
                        <dd><?php echo e($lead['created_by_name'] ?? '-'); ?></dd>
                    </div>
                    <div>
                        <dt>Creation Date</dt>
                        <dd><?php echo e(date('M j, Y g:i A', strtotime($lead['created_at']))); ?></dd>
                    </div>
                    <div>
                        <dt>Recent Updates</dt>
                        <dd><?php echo e(date('M j, Y g:i A', strtotime($lead['updated_at']))); ?></dd>
                    </div>
                </dl>
            </div>

            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Notes</span>
                        <h2>Add Note</h2>
                    </div>
                </div>

                <?php if ($noteError !== ''): ?>
                    <div class="alert alert-danger"><?php echo e($noteError); ?></div>
                <?php endif; ?>

                <form method="post" action="<?php echo e(app_url('pages/lead_view.php?id=' . $leadId)); ?>">
                    <label class="form-label" for="note">Note</label>
                    <textarea class="form-control" id="note" name="note" rows="5" required></textarea>
                    <div class="d-flex justify-content-end mt-3">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-chat-left-text"></i> Add Note</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="lead-detail-grid">
            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">History</span>
                        <h2>Lead Notes</h2>
                    </div>
                </div>

                <div class="stack-list">
                    <?php if ($notes === []): ?>
                        <p class="text-muted mb-0">No notes added yet.</p>
                    <?php endif; ?>

                    <?php foreach ($notes as $note): ?>
                        <article class="stack-item">
                            <p><?php echo nl2br(e($note['note'])); ?></p>
                            <small><?php echo e($note['user_name'] ?? 'Unknown user'); ?> - <?php echo e(date('M j, Y g:i A', strtotime($note['created_at']))); ?></small>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="dashboard-panel module-panel">
                <div class="section-heading">
                    <div>
                        <span class="page-kicker">Timeline</span>
                        <h2>Activity Timeline</h2>
                    </div>
                </div>

                <div class="timeline">
                    <?php if ($activities === []): ?>
                        <p class="text-muted mb-0">No activity yet.</p>
                    <?php endif; ?>

                    <?php foreach ($activities as $activity): ?>
                        <article class="timeline-item">
                            <span class="timeline-dot"></span>
                            <div>
                                <strong><?php echo e($activity['description']); ?></strong>
                                <small><?php echo e($activity['user_name'] ?? 'Unknown user'); ?> - <?php echo e(date('M j, Y g:i A', strtotime($activity['created_at']))); ?></small>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="dashboard-panel module-panel">
            <div class="section-heading">
                <div>
                    <span class="page-kicker">Pipeline</span>
                    <h2>Pipeline History</h2>
                </div>
            </div>

            <div class="timeline">
                <?php if ($pipelineHistory === []): ?>
                    <p class="text-muted mb-0">No pipeline movement yet.</p>
                <?php endif; ?>

                <?php foreach ($pipelineHistory as $movement): ?>
                    <article class="timeline-item">
                        <span class="timeline-dot"></span>
                        <div>
                            <strong><?php echo e($movement['old_stage']); ?> to <?php echo e($movement['new_stage']); ?></strong>
                            <small><?php echo e($movement['user_name'] ?? 'Unknown user'); ?> - <?php echo e(date('M j, Y g:i A', strtotime($movement['changed_at']))); ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
