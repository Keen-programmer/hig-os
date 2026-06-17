<?php
$page_title = 'Email Templates';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/email_helpers.php';

if (!$pdo instanceof PDO) {
    exit('Database connection failed. Please check your configuration.');
}

ensure_email_schema($pdo);

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $templateKey = trim((string) ($_POST['template_key'] ?? ''));
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $body = trim((string) ($_POST['body'] ?? ''));
    $isActive = !empty($_POST['is_active']) ? 1 : 0;

    if (!array_key_exists($templateKey, EMAIL_TEMPLATE_DEFAULTS)) {
        $errors[] = 'Select a valid template.';
    }

    if ($subject === '') {
        $errors[] = 'Subject is required.';
    }

    if ($body === '') {
        $errors[] = 'Body is required.';
    }

    if ($errors === []) {
        $statement = $pdo->prepare(
            'UPDATE email_templates
             SET subject = :subject, body = :body, is_active = :is_active
             WHERE template_key = :template_key'
        );
        $statement->execute([
            'subject' => $subject,
            'body' => $body,
            'is_active' => $isActive,
            'template_key' => $templateKey,
        ]);
        $success = 'Email template saved.';
    }
}

$statement = $pdo->query('SELECT * FROM email_templates ORDER BY template_key ASC');
$templates = $statement->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar">
            <div>
                <span class="page-kicker">Settings</span>
                <h1>Email Templates</h1>
                <p>Edit notification subjects and message bodies used by buyer and group purchase workflows.</p>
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

        <section class="dashboard-panel module-panel">
            <div class="alert alert-info">
                Placeholders: {{company_name}}, {{leader_name}}, {{group_name}}, {{property_title}}, {{status}}, {{admin_note}}, {{reset_link}}
            </div>
            <div class="accordion" id="emailTemplateAccordion">
                <?php foreach ($templates as $index => $template): ?>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button <?php echo $index === 0 ? '' : 'collapsed'; ?>" type="button" data-bs-toggle="collapse" data-bs-target="#template-<?php echo (int) $template['id']; ?>">
                                <?php echo e($template['template_key']); ?>
                            </button>
                        </h2>
                        <div id="template-<?php echo (int) $template['id']; ?>" class="accordion-collapse collapse <?php echo $index === 0 ? 'show' : ''; ?>" data-bs-parent="#emailTemplateAccordion">
                            <div class="accordion-body">
                                <form class="row g-3" method="post" action="<?php echo e(app_url('pages/email_templates.php')); ?>">
                                    <input type="hidden" name="template_key" value="<?php echo e($template['template_key']); ?>">
                                    <div class="col-12">
                                        <label class="form-label">Subject</label>
                                        <input class="form-control" name="subject" value="<?php echo e($template['subject']); ?>" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Body</label>
                                        <textarea class="form-control" name="body" rows="8" required><?php echo e($template['body']); ?></textarea>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="active-<?php echo (int) $template['id']; ?>" name="is_active" value="1" <?php echo (int) $template['is_active'] === 1 ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="active-<?php echo (int) $template['id']; ?>">Active</label>
                                        </div>
                                    </div>
                                    <div class="col-12 d-flex justify-content-end">
                                        <button class="btn btn-primary" type="submit"><i class="bi bi-save"></i> Save Template</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
