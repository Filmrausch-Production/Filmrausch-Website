<?php
// admin/logout.php
require_once __DIR__ . '/includes/security.php';

startSecureAdminSession();

// Schutz vor erzwungenem Cross-Site-Logout (verpflichtende CSRF-Prüfung per POST oder GET-Token)
$token = (string)($_POST['csrf_token'] ?? $_GET['csrf'] ?? '');
if (!empty($_SESSION['csrf_token']) && !verifyAdminCsrfToken($token)) {
    header('Location: dashboard.php');
    exit;
}

destroyAdminSession();
header('Location: login.php?reason=logged_out');
exit;
