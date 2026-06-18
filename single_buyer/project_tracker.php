<?php
$page_title = 'Project Tracker';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$requests = single_buyer_get_requests($pdo, (int) $buyer['id']);
$requestStages = [];

foreach ($requests as $request) {
    $stages = single_buyer_get_request_stages($pdo, (int) $request['id']);
    $requestStages[(int) $request['id']] = $stages !== [] ? $stages : single_buyer_default_stage_preview((string) $request['request_type']);
}

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div>
        <span class="single-kicker">Project Tracker</span>
        <h1>Track your single buyer projects</h1>
        <p>Follow each request from submission through consultation, execution, documentation, and handover.</p>
    </div>
    <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/turnkey_start.php')); ?>"><i class="bi bi-plus-lg"></i> New Request</a>
</header>

<?php if ($requests === []): ?>
    <section class="single-panel">
        <div class="single-empty-state">
            <i class="bi bi-kanban"></i>
            <h2>No projects to track yet</h2>
            <p class="single-muted">Submit a portfolio, turnkey, or finishing request to activate your tracker.</p>
            <a class="btn btn-primary" href="<?php echo e(app_url('single_buyer/dashboard.php')); ?>">Open Overview</a>
        </div>
    </section>
<?php else: ?>
    <section class="single-tracker-stack">
        <?php foreach ($requests as $request): ?>
            <?php
            $stages = $requestStages[(int) $request['id']] ?? [];
            $progress = single_buyer_stage_progress($stages, (string) $request['request_type']);
            $activeStage = $stages[0] ?? null;
            foreach ($stages as $stage) {
                if (($stage['status'] ?? '') === 'active') {
                    $activeStage = $stage;
                    break;
                }
            }
            $nextStep = 'HIG admin will update the next step after review.';
            foreach ($stages as $stage) {
                if (($stage['status'] ?? '') === 'pending') {
                    $nextStep = (string) $stage['stage_name'];
                    break;
                }
            }
            ?>
            <article class="single-tracker-card">
                <div class="single-tracker-head">
                    <div>
                        <span class="single-kicker"><?php echo e(single_buyer_request_type_label($request['request_type'])); ?></span>
                        <h2><?php echo e(single_buyer_request_type_label((string) $request['request_type'])); ?></h2>
                        <p class="single-muted mb-0">
                            <?php echo e(single_buyer_request_location($request)); ?>
                            <?php if (!empty($request['selected_design_title'])): ?> - <?php echo e($request['selected_design_title']); ?><?php endif; ?>
                        </p>
                    </div>
                    <div class="text-end">
                        <span class="badge <?php echo e(single_buyer_status_badge_class((string) $request['status'])); ?>"><?php echo e(single_buyer_status_label((string) $request['status'])); ?></span>
                        <small class="d-block mt-2 single-muted">Submitted <?php echo e(date('M j, Y', strtotime($request['created_at']))); ?></small>
                    </div>
                </div>

                <div class="single-progress-row">
                    <strong><?php echo (int) $progress; ?>%</strong>
                    <div class="single-progress-track"><div style="width: <?php echo (int) $progress; ?>%"></div></div>
                    <span class="single-muted"><?php echo e(single_buyer_status_label((string) ($request['consultation_fee_status'] ?? 'pending'))); ?> fee</span>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4"><div class="single-form-section h-100"><h2>Current Stage</h2><p class="mb-0"><?php echo e((string) ($activeStage['stage_name'] ?? 'Submitted')); ?></p></div></div>
                    <div class="col-md-4"><div class="single-form-section h-100"><h2>Admin Notes</h2><p class="mb-0 single-muted"><?php echo e((string) (($activeStage['admin_note'] ?? '') ?: 'Admin notes will appear here after review.')); ?></p></div></div>
                    <div class="col-md-4"><div class="single-form-section h-100"><h2>Next Step</h2><p class="mb-0"><?php echo e($nextStep); ?></p></div></div>
                </div>

                <div class="single-timeline">
                    <?php foreach ($stages as $stage): ?>
                        <?php $stageStatus = (string) ($stage['status'] ?? 'pending'); ?>
                        <div class="single-timeline-item <?php echo e(single_buyer_stage_badge_class($stageStatus)); ?>">
                            <span class="single-timeline-dot"><i class="bi bi-check-lg"></i></span>
                            <div>
                                <strong><?php echo e((string) $stage['stage_name']); ?></strong>
                                <small class="d-block single-muted"><?php echo e(single_buyer_status_label($stageStatus)); ?><?php echo !empty($stage['progress_percentage']) ? ' - ' . (int) $stage['progress_percentage'] . '%' : ''; ?></small>
                                <?php if (!empty($stage['admin_note'])): ?><p><?php echo e((string) $stage['admin_note']); ?></p><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
