<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_authenticated() || !$pdo instanceof PDO) {
    http_response_code(401);
    echo json_encode(['success' => false, 'ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$query = trim((string) ($_GET['q'] ?? ''));

if (strlen($query) < 2) {
    echo json_encode(['success' => true, 'ok' => true, 'query' => $query, 'results' => [], 'groups' => []]);
    exit;
}

function search_result_item(int $id, string $title, string $subtitle, string $url): array
{
    return [
        'id' => $id,
        'title' => $title,
        'subtitle' => $subtitle,
        'url' => app_url($url),
    ];
}

try {
    $term = '%' . $query . '%';
    $groups = [];
    $fiveTermParams = [$term, $term, $term, $term, $term];
    $fourTermParams = [$term, $term, $term, $term];
    $threeTermParams = [$term, $term, $term];

    $statement = $pdo->prepare(
        'SELECT id, full_name, phone, email, preferred_location
         FROM leads
         WHERE full_name LIKE ? OR phone LIKE ? OR email LIKE ? OR preferred_location LIKE ?
         ORDER BY updated_at DESC, id DESC
         LIMIT 5'
    );
    $statement->execute($fourTermParams);
    $items = [];
    foreach ($statement->fetchAll() as $lead) {
        $subtitle = trim((string) ($lead['phone'] ?: $lead['email'] ?: $lead['preferred_location']));
        if (!empty($lead['preferred_location']) && $subtitle !== (string) $lead['preferred_location']) {
            $subtitle .= ' - ' . $lead['preferred_location'];
        }
        $items[] = search_result_item((int) $lead['id'], (string) $lead['full_name'], $subtitle, 'pages/lead_view.php?id=' . (int) $lead['id']);
    }
    if ($items !== []) {
        $groups[] = ['label' => 'Leads', 'items' => $items];
    }

    $statement = $pdo->prepare(
        'SELECT id, title, property_code, location, estate_name, property_type, status
         FROM properties
         WHERE title LIKE ? OR property_code LIKE ? OR location LIKE ? OR estate_name LIKE ? OR property_type LIKE ?
         ORDER BY updated_at DESC, id DESC
         LIMIT 5'
    );
    $statement->execute($fiveTermParams);
    $items = [];
    foreach ($statement->fetchAll() as $property) {
        $subtitleParts = array_filter([(string) ($property['property_code'] ?? ''), (string) ($property['location'] ?? ''), (string) ($property['status'] ?? '')]);
        $items[] = search_result_item((int) $property['id'], (string) $property['title'], implode(' - ', $subtitleParts), 'pages/property_view.php?id=' . (int) $property['id']);
    }
    if ($items !== []) {
        $groups[] = ['label' => 'Properties', 'items' => $items];
    }

    $statement = $pdo->prepare(
        'SELECT id, group_name, group_code, purpose, status
         FROM group_purchases
         WHERE group_name LIKE ? OR group_code LIKE ? OR purpose LIKE ? OR status LIKE ?
         ORDER BY updated_at DESC, id DESC
         LIMIT 5'
    );
    $statement->execute($fourTermParams);
    $items = [];
    foreach ($statement->fetchAll() as $groupPurchase) {
        $subtitle = trim(implode(' - ', array_filter([(string) $groupPurchase['group_code'], (string) $groupPurchase['status']])));
        $items[] = search_result_item((int) $groupPurchase['id'], (string) $groupPurchase['group_name'], $subtitle, 'pages/group_purchase_view.php?id=' . (int) $groupPurchase['id']);
    }
    if ($items !== []) {
        $groups[] = ['label' => 'Group Purchases', 'items' => $items];
    }

    $statement = $pdo->prepare(
        'SELECT id, full_name, email, phone, account_status
         FROM group_users
         WHERE full_name LIKE ? OR email LIKE ? OR phone LIKE ?
         ORDER BY created_at DESC, id DESC
         LIMIT 5'
    );
    $statement->execute($threeTermParams);
    $items = [];
    foreach ($statement->fetchAll() as $buyer) {
        $items[] = search_result_item((int) $buyer['id'], (string) $buyer['full_name'], trim((string) ($buyer['email'] ?: $buyer['phone'])), 'pages/group_user_view.php?id=' . (int) $buyer['id']);
    }
    if ($items !== []) {
        $groups[] = ['label' => 'Buyers', 'items' => $items];
    }

    $statement = $pdo->prepare(
        'SELECT group_contributors.id, group_contributors.group_purchase_id, group_contributors.full_name, group_contributors.phone, group_contributors.email, group_purchases.group_name
         FROM group_contributors
         INNER JOIN group_purchases ON group_purchases.id = group_contributors.group_purchase_id
         WHERE group_contributors.full_name LIKE ? OR group_contributors.phone LIKE ? OR group_contributors.email LIKE ?
         ORDER BY group_contributors.created_at DESC, group_contributors.id DESC
         LIMIT 5'
    );
    $statement->execute($threeTermParams);
    $items = [];
    foreach ($statement->fetchAll() as $contributor) {
        $subtitle = trim(implode(' - ', array_filter([(string) ($contributor['phone'] ?? ''), (string) ($contributor['group_name'] ?? '')])));
        $items[] = search_result_item((int) $contributor['id'], (string) $contributor['full_name'], $subtitle, 'pages/group_purchase_view.php?id=' . (int) $contributor['group_purchase_id']);
    }
    if ($items !== []) {
        $groups[] = ['label' => 'Contributors', 'items' => $items];
    }

    echo json_encode(['success' => true, 'ok' => true, 'query' => $query, 'results' => $groups, 'groups' => $groups], JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode(['success' => false, 'ok' => false, 'message' => 'Search failed']);
}
