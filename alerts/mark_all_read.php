<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

$staffId = (int) $_SESSION['staff_id'];
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';
if (!$sessionToken || !hash_equals($sessionToken, $submittedToken)) {
    http_response_code(403);
    exit('Invalid request token. Please refresh the page and try again.');
}

$activeCheck = $pdo->prepare("SELECT account_status FROM staff_accounts WHERE staff_id = ? LIMIT 1");
$activeCheck->execute([$staffId]);
if ($activeCheck->fetchColumn() !== 'Active') {
    http_response_code(403);
    exit('Your account is not active.');
}

// Only mark notifications assigned to this staff member.
// System-wide notifications (staff_id IS NULL) retain their shared read state.
$update = $pdo->prepare("
    UPDATE notifications
    SET is_read = 1
    WHERE staff_id = ? AND is_read = 0
");
$update->execute([$staffId]);

header('Location: alerts.php');
exit;
