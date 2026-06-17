<?php
require_once __DIR__ . '/../includes/config.php';

unset($_SESSION['group_user_id'], $_SESSION['group_user_name'], $_SESSION['group_user_email']);

header('Location: ' . app_url('pages/group_login.php'));
exit;
