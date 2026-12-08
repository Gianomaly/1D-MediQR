<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: notifications.php'); exit; }
$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403); exit('Invalid request token. Refresh and try again.');
}
$staffId = (int)$_SESSION['staff_id'];
$check = $pdo->prepare("SELECT account_status FROM staff_accounts WHERE staff_id=? LIMIT 1");
$check->execute([$staffId]);
if ($check->fetchColumn() !== 'Active') { http_response_code(403); exit('Account is not active.'); }
try {
    $pdo->beginTransaction();
    $update = $pdo->prepare('UPDATE notifications SET is_read=1 WHERE staff_id=? AND is_read=0');
    $update->execute([$staffId]);
    $markedCount = $update->rowCount();
    if ($markedCount > 0) {
        $log = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
        $log->execute([$staffId, 'Notifications Marked Read', 'Marked ' . $markedCount . ' notification(s) as read.']);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('MediQR mark notifications read failed: ' . $e->getMessage());
}
header('Location: notifications.php'); exit;
?>