<?php
$page_title = 'Group Purchase Creation Disabled';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

header('Location: ' . app_url('pages/group_purchases.php?manual_disabled=1'));
exit;
