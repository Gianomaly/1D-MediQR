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
    if (empty($_SESSION['staff_id'])) {
        header('Location: /index/index.html');
        exit;
    }
}

function require_role(string $requiredRole): void {
    require_login();
    if (($_SESSION['role'] ?? '') !== $requiredRole) {
        http_response_code(403);
        exit('You are not authorized to access this page.');
    }
}
