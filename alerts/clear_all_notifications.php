<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

$staffId = (int) ($_SESSION['staff_id'] ?? 0);
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';

if (!$staffId || !$sessionToken || !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)) {
    http_response_code(403);
    exit('Invalid or expired request. Please refresh the Alerts page and try again.');
}

$activeCheck = $pdo->prepare("SELECT account_status FROM staff_accounts WHERE staff_id = ? LIMIT 1");
$activeCheck->execute([$staffId]);
if ($activeCheck->fetchColumn() !== 'Active') {
    http_response_code(403);
    exit('Your account is not active.');
}

try {
    // Delete only notifications belonging to the currently signed-in staff member.
    $delete = $pdo->prepare("DELETE FROM notifications WHERE staff_id = ?");
    $delete->execute([$staffId]);

    header('Location: alerts.php?cleared=1');
    exit;
} catch (Throwable $error) {
    error_log('MediQR clear all notifications failed: ' . $error->getMessage());
    http_response_code(500);
    exit('Unable to clear notifications right now. Please try again.');
}
