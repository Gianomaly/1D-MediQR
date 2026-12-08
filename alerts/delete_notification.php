<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: alerts.php');
    exit;
}

$staffId = (int) ($_SESSION['staff_id'] ?? 0);
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';

if (!$staffId || !$sessionToken || !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)) {
    http_response_code(403);
    exit('Invalid or expired request. Please refresh the Alerts page and try again.');
}

$notificationId = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
if (!$notificationId || $notificationId < 1) {
    header('Location: alerts.php');
    exit;
}

try {
    // A staff member can only delete notifications addressed to their own account.
    $delete = $pdo->prepare("
        DELETE FROM notifications
        WHERE notification_id = :notification_id
          AND staff_id = :staff_id
        LIMIT 1
    ");
    $delete->execute([
        'notification_id' => $notificationId,
        'staff_id' => $staffId
    ]);

    header('Location: alerts.php?deleted=1');
    exit;
} catch (Throwable $error) {
    error_log('MediQR notification deletion failed: ' . $error->getMessage());
    http_response_code(500);
    exit('Unable to delete this notification right now. Please try again.');
}
