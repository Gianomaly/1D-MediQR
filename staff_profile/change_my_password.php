<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_login();

function password_redirect(string $notice): void {
    header('Location: staff_profile.php?notice=' . rawurlencode($notice));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') password_redirect('invalid');
$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403); exit('Invalid request token. Refresh the page and try again.');
}
$current = (string)($_POST['current_password'] ?? '');
$new = (string)($_POST['new_password'] ?? '');
$confirm = (string)($_POST['confirm_password'] ?? '');
if ($new !== $confirm) password_redirect('password_mismatch');
if (strlen($new) < 8) password_redirect('password_short');
if ($current === '' || $new === '' || $current === $new) password_redirect('invalid');

$staffId = (int)$_SESSION['staff_id'];
try {
    $lookup = $pdo->prepare('SELECT password FROM staff_accounts WHERE staff_id = ? LIMIT 1');
    $lookup->execute([$staffId]);
    $hash = $lookup->fetchColumn();
    if (!$hash || !password_verify($current, $hash)) password_redirect('wrong_password');

    $update = $pdo->prepare('UPDATE staff_accounts SET password = ?, updated_at = CURRENT_TIMESTAMP WHERE staff_id = ?');
    $update->execute([password_hash($new, PASSWORD_DEFAULT), $staffId]);

    $audit = $pdo->prepare("INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, 'Staff Password Changed', ?)");
    $audit->execute([$staffId, 'Staff member changed their account password.']);
    password_redirect('password_saved');
} catch (Throwable $error) {
    error_log('MediQR staff password change failed: ' . $error->getMessage());
    password_redirect('error');
}
