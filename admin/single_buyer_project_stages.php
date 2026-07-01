<?php
$query = $_SERVER['QUERY_STRING'] ?? '';
header('Location: ../pages/single_buyer_project_stages.php' . ($query !== '' ? '?' . $query : ''));
exit;
