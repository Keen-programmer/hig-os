<?php
$query = $_SERVER['QUERY_STRING'] ?? '';
header('Location: ../pages/single_buyer_requests.php' . ($query !== '' ? '?' . $query : ''));
exit;
