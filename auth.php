<?php
// Shared authentication helpers for MediQR.
if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function require_login(): void {
    global $pdo;

    if (empty($_SESSION['staff_id'])) {
        header('Location: /index/index.html');
        exit;
    }

    // End inactive sessions after 30 minutes and record the automatic sign-out.
    $idleLimit = 30 * 60;
    $lastActivity = (int)($_SESSION['last_activity'] ?? time());

    if ((time() - $lastActivity) > $idleLimit) {
        $expiredStaffId = (int)$_SESSION['staff_id'];

        if (isset($pdo) && $pdo instanceof PDO) {
            try {
                $audit = $pdo->prepare(
                    "INSERT INTO activity_logs (staff_id, activity_type, description, created_at)
                     VALUES (?, 'User Session Expired', ?, NOW())"
                );
                $audit->execute([$expiredStaffId, 'Session automatically ended after 30 minutes of inactivity.']);
            } catch (Throwable $error) {
                error_log('MediQR session-expiry audit error: ' . $error->getMessage());
            }
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
        }
        session_destroy();
        header('Location: /index/index.html?timeout=1');
        exit;
    }

    $_SESSION['last_activity'] = time();
}

function require_role(string $requiredRole): void {
    require_login();
    if (strtolower(trim((string)($_SESSION['role'] ?? ''))) !== strtolower(trim($requiredRole))) {
        http_response_code(403);
        exit('You are not authorized to access this page.');
    }
}
