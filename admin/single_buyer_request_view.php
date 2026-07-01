<?php
$query = $_SERVER['QUERY_STRING'] ?? '';
header('Location: ../pages/single_buyer_request_view.php' . ($query !== '' ? '?' . $query : ''));
exit;
