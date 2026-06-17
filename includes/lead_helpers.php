<?php

const LEAD_SOURCES = [
    'Facebook Ads',
    'Instagram Ads',
    'Website',
    'WhatsApp',
    'Referral',
    'Manual Entry',
];

const LEAD_STATUSES = [
    'New',
    'Contacted',
    'Qualified',
    'Inspection Scheduled',
    'Negotiation',
    'Payment Pending',
    'Closed Won',
    'Closed Lost',
];

function get_users_for_assignment(PDO $pdo): array
{
    $statement = $pdo->query('SELECT id, name, role FROM users ORDER BY name ASC');

    return $statement->fetchAll();
}

function get_lead(PDO $pdo, int $leadId): ?array
{
    $statement = $pdo->prepare(
        'SELECT leads.*, assigned_user.name AS assigned_name, creator.name AS created_by_name
         FROM leads
         LEFT JOIN users AS assigned_user ON assigned_user.id = leads.assigned_to
         LEFT JOIN users AS creator ON creator.id = leads.created_by
         WHERE leads.id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => $leadId]);
    $lead = $statement->fetch();

    return $lead ?: null;
}

function normalize_money(?string $value): ?string
{
    $cleanValue = preg_replace('/[^\d.]/', '', (string) $value);

    if ($cleanValue === '') {
        return null;
    }

    return number_format((float) $cleanValue, 2, '.', '');
}

function validate_lead_input(array $input): array
{
    $data = [
        'full_name' => trim((string) ($input['full_name'] ?? '')),
        'phone' => trim((string) ($input['phone'] ?? '')),
        'email' => strtolower(trim((string) ($input['email'] ?? ''))),
        'source' => trim((string) ($input['source'] ?? '')),
        'budget' => normalize_money($input['budget'] ?? null),
        'preferred_location' => trim((string) ($input['preferred_location'] ?? '')),
        'property_type' => trim((string) ($input['property_type'] ?? '')),
        'status' => trim((string) ($input['status'] ?? 'New')),
        'assigned_to' => (int) ($input['assigned_to'] ?? 0),
        'lead_score' => (int) ($input['lead_score'] ?? 0),
        'notes' => trim((string) ($input['notes'] ?? '')),
    ];

    $errors = [];

    if ($data['full_name'] === '') {
        $errors[] = 'Lead name is required.';
    }

    if ($data['phone'] === '') {
        $errors[] = 'Phone number is required.';
    }

    if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    if (!in_array($data['source'], LEAD_SOURCES, true)) {
        $errors[] = 'Select a valid lead source.';
    }

    if (!in_array($data['status'], LEAD_STATUSES, true)) {
        $errors[] = 'Select a valid lead status.';
    }

    if ($data['assigned_to'] <= 0) {
        $data['assigned_to'] = null;
    }

    $data['lead_score'] = max(0, min(100, $data['lead_score']));

    return [$data, $errors];
}

function log_lead_activity(PDO $pdo, int $leadId, int $userId, string $activityType, string $description): void
{
    $statement = $pdo->prepare(
        'INSERT INTO lead_activities (lead_id, user_id, activity_type, description)
         VALUES (:lead_id, :user_id, :activity_type, :description)'
    );
    $statement->execute([
        'lead_id' => $leadId,
        'user_id' => $userId,
        'activity_type' => $activityType,
        'description' => $description,
    ]);
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'New' => 'text-bg-primary',
        'Contacted' => 'text-bg-info',
        'Qualified' => 'text-bg-success',
        'Inspection Scheduled' => 'text-bg-warning',
        'Negotiation' => 'text-bg-secondary',
        'Payment Pending' => 'text-bg-dark',
        'Closed Won' => 'text-bg-success',
        'Closed Lost' => 'text-bg-danger',
        default => 'text-bg-light',
    };
}

function format_money(?string $amount): string
{
    if ($amount === null || $amount === '') {
        return '-';
    }

    return '₦' . number_format((float) $amount, 2);
}
