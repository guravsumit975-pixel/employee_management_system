<?php
require_once __DIR__ . '/includes/functions.php';
$was = is_employee() ? 'employee' : 'admin';
if (is_logged_in()) log_activity('Logout', ucfirst($was) . ' logged out');
$_SESSION = [];
session_destroy();
header('Location: index.php?as=' . $was);
exit;
