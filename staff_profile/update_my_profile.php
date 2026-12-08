<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_login();

function profile_redirect(string $notice): void {
    header('Location: staff_profile.php?notice=' . rawurlencode($notice));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') profile_redirect('invalid');
$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403); exit('Invalid request token. Refresh the page and try again.');
}

$first = trim((string)($_POST['first_name'] ?? ''));
$middle = trim((string)($_POST['middle_name'] ?? ''));
$last = trim((string)($_POST['last_name'] ?? ''));
$contact = trim((string)($_POST['contact_number'] ?? ''));
$email = strtolower(trim((string)($_POST['email'] ?? '')));
if ($first === '' || mb_strlen($first) > 100 || mb_strlen($middle) > 100 ||
    $last === '' || mb_strlen($last) > 100 || mb_strlen($contact) > 25 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
    profile_redirect('invalid');
}
$staffId = (int)$_SESSION['staff_id'];
try {
    $check = $pdo->prepare('SELECT staff_id FROM staff_accounts WHERE email = ? AND staff_id <> ? LIMIT 1');
    $check->execute([$email, $staffId]);
    if ($check->fetchColumn()) profile_redirect('email_exists');

    $pdo->beginTransaction();
    $account = $pdo->prepare('UPDATE staff_accounts SET email = ?, updated_at = CURRENT_TIMESTAMP WHERE staff_id = ?');
    $account->execute([$email, $staffId]);

    $details = $pdo->prepare("
        INSERT INTO staff_details (staff_id, first_name, middle_name, last_name, contact_number)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE first_name = VALUES(first_name),
            middle_name = VALUES(middle_name), last_name = VALUES(last_name),
            contact_number = VALUES(contact_number), updated_at = CURRENT_TIMESTAMP
    ");
    $details->execute([$staffId, $first, $middle !== '' ? $middle : null, $last, $contact !== '' ? $contact : null]);

    $description = 'Staff member updated their own personal profile information (name, contact number, and/or email address).';
    $audit = $pdo->prepare("INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, 'Staff Profile Updated', ?)");
    $audit->execute([$staffId, $description]);
    $pdo->commit();

    $_SESSION['staff_name'] = trim($first . ' ' . $last);
    profile_redirect('profile_saved');
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('MediQR staff profile update failed: ' . $error->getMessage());
    profile_redirect('error');
}
