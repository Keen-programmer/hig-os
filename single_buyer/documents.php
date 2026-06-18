<?php
$page_title = 'Documents';
require_once __DIR__ . '/auth.php';
$buyer = require_single_buyer_user($pdo);

$statement = $pdo->prepare(
    'SELECT buyer_project_documents.*, single_buyer_requests.title AS request_title, single_buyer_requests.request_type
     FROM buyer_project_documents
     INNER JOIN single_buyer_requests ON single_buyer_requests.id = buyer_project_documents.request_id
     WHERE buyer_project_documents.buyer_id = :buyer_id
     ORDER BY buyer_project_documents.created_at DESC'
);
$statement->execute(['buyer_id' => (int) $buyer['id']]);
$documents = $statement->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<header class="single-page-head">
    <div><span class="single-kicker">Documents</span><h1>Your project documents</h1><p>Documents uploaded for your single buyer requests will appear here.</p></div>
</header>

<section class="single-panel">
    <?php if ($documents === []): ?>
        <div class="single-empty-state">
            <i class="bi bi-folder2-open"></i>
            <h2>No documents yet</h2>
            <p class="single-muted">Admin documents, uploaded files, and project records will be listed here when available.</p>
        </div>
    <?php else: ?>
        <div class="single-doc-grid">
            <?php foreach ($documents as $document): ?>
                <article class="single-form-section">
                    <h2><?php echo e((string) $document['document_type']); ?></h2>
                    <p class="single-muted"><?php echo e(single_buyer_request_type_label((string) $document['request_type'])); ?></p>
                    <a class="btn btn-outline-primary btn-sm" href="<?php echo e(app_url((string) $document['file_path'])); ?>" target="_blank" rel="noopener">Open Document</a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
