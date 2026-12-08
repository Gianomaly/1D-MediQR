<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: notifications.php'); exit; }
$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403); exit('Invalid request token. Refresh and try again.');
}
$id = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) { header('Location: notifications.php'); exit; }
$staffId = (int)$_SESSION['staff_id'];
try {
    $pdo->beginTransaction();
    $find = $pdo->prepare('SELECT title, category, severity FROM notifications WHERE notification_id=? AND staff_id=? LIMIT 1 FOR UPDATE');
    $find->execute([$id, $staffId]);
    $notification = $find->fetch(PDO::FETCH_ASSOC);
    if ($notification) {
        $delete = $pdo->prepare('DELETE FROM notifications WHERE notification_id=? AND staff_id=? LIMIT 1');
        $delete->execute([$id, $staffId]);
        if ($delete->rowCount() > 0) {
            $description = 'Deleted notification ID ' . $id
                . '; category: ' . ($notification['category'] ?: 'Other')
                . '; severity: ' . ($notification['severity'] ?: 'Low')
                . '; title: ' . mb_substr((string)$notification['title'], 0, 180);
            $log = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
            $log->execute([$staffId, 'Notification Deleted', $description]);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('MediQR notification deletion failed: ' . $e->getMessage());
}
header('Location: notifications.php'); exit;
?>