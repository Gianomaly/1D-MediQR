<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

// Record the sign-out before clearing the authenticated session.
if (!empty($_SESSION['staff_id'])) {
    try {
        $audit = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
        $audit->execute([(int)$_SESSION['staff_id'], 'User Logout', 'Signed out successfully.']);
    } catch (Throwable $error) {
        error_log('MediQR logout activity log error: ' . $error->getMessage());
    }
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
}
session_destroy();
header('Location: /index/index.html');
exit;
