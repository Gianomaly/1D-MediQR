<?php
declare(strict_types=1);
session_start();

require_once __DIR__ . '/../db.php';

function finishRequest(): never {
    // Keep the response identical whether the account exists or not.
    header('Location: password-reset.php?sent=1');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: password-reset.php');
    exit;
}

$csrf = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['password_reset_csrf']) || !hash_equals($_SESSION['password_reset_csrf'], $csrf)) {
    finishRequest();
}

$employeeId = trim((string)($_POST['employee_id'] ?? ''));
$email = strtolower(trim((string)($_POST['email'] ?? '')));

if ($employeeId === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    finishRequest();
}

// Session-level cooldown helps prevent repeated submissions from one browser.
$lastRequest = (int)($_SESSION['password_reset_last_request'] ?? 0);
if (time() - $lastRequest < 60) {
    finishRequest();
}
$_SESSION['password_reset_last_request'] = time();

try {
    $stmt = $pdo->prepare(
        "SELECT sa.staff_id, sa.email, sa.account_status,
                CONCAT_WS(' ', sd.first_name, sd.last_name) AS staff_name
         FROM staff_accounts sa
         LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
         WHERE sa.employee_id = :employee_id
           AND LOWER(sa.email) = :email
           AND sa.account_status = 'Active'
         LIMIT 1"
    );
    $stmt->execute(['employee_id' => $employeeId, 'email' => $email]);
    $staff = $stmt->fetch();

    if (!$staff) {
        finishRequest();
    }

    // Per-account cooldown, independent of the browser session.
    $recent = $pdo->prepare(
        "SELECT reset_id FROM password_reset_tokens
         WHERE staff_id = :staff_id
           AND created_at >= (NOW() - INTERVAL 60 SECOND)
         LIMIT 1"
    );
    $recent->execute(['staff_id' => $staff['staff_id']]);
    if ($recent->fetch()) {
        finishRequest();
    }

    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);

    $pdo->beginTransaction();
    $invalidate = $pdo->prepare(
        "UPDATE password_reset_tokens SET is_used = 1
         WHERE staff_id = :staff_id AND is_used = 0"
    );
    $invalidate->execute(['staff_id' => $staff['staff_id']]);

    $insert = $pdo->prepare(
        "INSERT INTO password_reset_tokens (staff_id, token_hash, expires_at, is_used)
         VALUES (:staff_id, :token_hash, DATE_ADD(NOW(), INTERVAL 30 MINUTE), 0)"
    );
    $insert->execute([
        'staff_id' => $staff['staff_id'],
        'token_hash' => $tokenHash
    ]);
    $pdo->commit();

    $config = require __DIR__ . '/../config.php';
    $apiKey = trim((string)($config['brevo_api_key'] ?? ''));
    $senderEmail = trim((string)($config['brevo_sender_email'] ?? 'mediqrhosp@gmail.com'));

    if ($apiKey === '' || !function_exists('curl_init')) {
        throw new RuntimeException('Email service is not configured or cURL is unavailable.');
    }

    $resetUrl = 'https://mediqr.great-site.net/password-reset/reset_password.php?token=' . urlencode($rawToken);
    $safeName = htmlspecialchars((string)($staff['staff_name'] ?: 'MediQR user'), ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');

    $payload = [
        'sender' => ['name' => 'MediQR', 'email' => $senderEmail],
        'to' => [['email' => $staff['email'], 'name' => (string)($staff['staff_name'] ?: 'MediQR user')]],
        'subject' => 'Reset your MediQR password',
        'htmlContent' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#0b1a30;line-height:1.6"><h2>MediQR Password Reset</h2><p>Hello ' . $safeName . ',</p><p>We received a request to reset your MediQR account password.</p><p><a href="' . $safeUrl . '" style="display:inline-block;background:#1e62d0;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none">Reset Password</a></p><p>This link expires in 30 minutes and can only be used once.</p><p>If you did not request this change, you can ignore this email. Your password will remain unchanged.</p><p>MediQR Security Team</p></body></html>',
        'textContent' => "Hello " . ($staff['staff_name'] ?: 'MediQR user') . ",\n\nUse this link to reset your MediQR password (expires in 30 minutes):\n" . $resetUrl . "\n\nIf you did not request this, ignore this email."
    ];

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'accept: application/json',
            'api-key: ' . $apiKey,
            'content-type: application/json'
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
    ]);
    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        throw new RuntimeException('Brevo email request failed. HTTP ' . $httpCode . ' ' . $curlError);
    }

    $log = $pdo->prepare(
        "INSERT INTO activity_logs (staff_id, activity_type, description)
         VALUES (:staff_id, 'Password Reset Requested', 'A password reset email was sent.')"
    );
    $log->execute(['staff_id' => $staff['staff_id']]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('MediQR password reset request error: ' . $e->getMessage());
    if (isset($staff['staff_id'])) {
        try {
            $disable = $pdo->prepare(
                "UPDATE password_reset_tokens SET is_used = 1
                 WHERE staff_id = :staff_id AND is_used = 0"
            );
            $disable->execute(['staff_id' => $staff['staff_id']]);
        } catch (Throwable $ignored) {
            error_log('MediQR reset token cleanup failed.');
        }
    }
}

finishRequest();
