<?php

const PIPELINE_DEFAULT_STAGES = [
    ['name' => 'New Lead', 'status' => 'New', 'position' => 1],
    ['name' => 'Contacted', 'status' => 'Contacted', 'position' => 2],
    ['name' => 'Qualified', 'status' => 'Qualified', 'position' => 3],
    ['name' => 'Inspection Scheduled', 'status' => 'Inspection Scheduled', 'position' => 4],
    ['name' => 'Negotiation', 'status' => 'Negotiation', 'position' => 5],
    ['name' => 'Payment Pending', 'status' => 'Payment Pending', 'position' => 6],
    ['name' => 'Closed Won', 'status' => 'Closed Won', 'position' => 7],
    ['name' => 'Closed Lost', 'status' => 'Closed Lost', 'position' => 8],
];

function ensure_pipeline_schema(PDO $pdo): void
{
    static $schemaReady = false;

    if ($schemaReady) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS pipeline_stages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(80) NOT NULL,
            status_value VARCHAR(80) NOT NULL,
            position TINYINT UNSIGNED NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY pipeline_stages_name_unique (name),
            UNIQUE KEY pipeline_stages_status_unique (status_value),
            KEY pipeline_stages_position_index (position)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS pipeline_history (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            lead_id INT UNSIGNED NOT NULL,
            old_stage VARCHAR(80) NOT NULL,
            new_stage VARCHAR(80) NOT NULL,
            changed_by INT UNSIGNED NULL,
            changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY pipeline_history_lead_id_index (lead_id),
            KEY pipeline_history_changed_by_index (changed_by),
            KEY pipeline_history_changed_at_index (changed_at),
            CONSTRAINT pipeline_history_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE,
            CONSTRAINT pipeline_history_changed_by_foreign FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    foreach (PIPELINE_DEFAULT_STAGES as $stage) {
        $statement = $pdo->prepare(
            'INSERT INTO pipeline_stages (name, status_value, position, is_active)
             VALUES (:name, :status_value, :position, 1)
             ON DUPLICATE KEY UPDATE
                status_value = VALUES(status_value),
                position = VALUES(position),
                is_active = 1'
        );
        $statement->execute([
            'name' => $stage['name'],
            'status_value' => $stage['status'],
            'position' => $stage['position'],
        ]);
    }

    if (!pipeline_column_exists($pdo, 'leads', 'pipeline_stage_id')) {
        $pdo->exec('ALTER TABLE leads ADD COLUMN pipeline_stage_id INT UNSIGNED NULL AFTER status');
    }

    if (!pipeline_index_exists($pdo, 'leads', 'leads_pipeline_stage_id_index')) {
        $pdo->exec('ALTER TABLE leads ADD KEY leads_pipeline_stage_id_index (pipeline_stage_id)');
    }

    seed_lead_pipeline_stages($pdo);
    $schemaReady = true;
}

function pipeline_column_exists(PDO $pdo, string $table, string $column): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
           AND COLUMN_NAME = :column_name'
    );
    $statement->execute([
        'table_name' => $table,
        'column_name' => $column,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function pipeline_index_exists(PDO $pdo, string $table, string $index): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
           AND INDEX_NAME = :index_name'
    );
    $statement->execute([
        'table_name' => $table,
        'index_name' => $index,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function seed_lead_pipeline_stages(PDO $pdo): void
{
    $statement = $pdo->prepare(
        'UPDATE leads
         JOIN pipeline_stages ON pipeline_stages.status_value = leads.status
         SET leads.pipeline_stage_id = pipeline_stages.id
         WHERE leads.pipeline_stage_id IS NULL'
    );
    $statement->execute();
}

function get_pipeline_stages(PDO $pdo): array
{
    $statement = $pdo->query(
        'SELECT id, name, status_value, position
         FROM pipeline_stages
         WHERE is_active = 1
         ORDER BY position ASC'
    );

    return $statement->fetchAll();
}

function get_pipeline_stage_by_status(PDO $pdo, string $status): ?array
{
    $statement = $pdo->prepare(
        'SELECT id, name, status_value
         FROM pipeline_stages
         WHERE status_value = :status
         LIMIT 1'
    );
    $statement->execute(['status' => $status]);
    $stage = $statement->fetch();

    return $stage ?: null;
}

function get_pipeline_stage_counts(PDO $pdo): array
{
    $statement = $pdo->query(
        'SELECT pipeline_stages.name, COUNT(leads.id) AS lead_count
         FROM pipeline_stages
         LEFT JOIN leads ON leads.pipeline_stage_id = pipeline_stages.id
         WHERE pipeline_stages.is_active = 1
         GROUP BY pipeline_stages.id, pipeline_stages.name, pipeline_stages.position
         ORDER BY pipeline_stages.position ASC'
    );

    return $statement->fetchAll();
}
