<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /index/index.html');
    exit;
}

$identifier = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($identifier === '' || $password === '') {
    // Record incomplete sign-in attempts without storing the submitted password.
    try {
        $auditIp = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'Unknown IP'), 0, 45);
        $auditIdentifier = substr($identifier, 0, 100);
        $audit = $pdo->prepare(
            'INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (NULL, ?, ?)'
        );
        $audit->execute([
            'Failed Login',
            'Denied sign-in attempt. Reason: Missing username/Employee ID or password. Attempted identifier: "' . $auditIdentifier . '". IP address: ' . $auditIp
        ]);
    } catch (Throwable $error) {
        error_log('MediQR failed-login activity log error: ' . $error->getMessage());
    }
    header('Location: /index/index.html?error=1');
    exit;
}

$stmt = $pdo->prepare(
    "SELECT sa.staff_id, sa.username, sa.password, sa.account_status,
            sr.role_name, sd.first_name, sd.last_name
     FROM staff_accounts sa
     INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
     LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
     WHERE sa.username = :username OR sa.employee_id = :employee_id
     LIMIT 1"
);
$stmt->execute(['username' => $identifier, 'employee_id' => $identifier]);
$staff = $stmt->fetch();

if (!$staff || $staff['account_status'] !== 'Active' || !password_verify($password, $staff['password'])) {
    // Notify active administrators about failed sign-in attempts without exposing passwords.
    try {
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'Unknown IP'), 0, 45);
        $attemptedIdentifier = mb_substr($identifier, 0, 100);
        $reason = !$staff
            ? 'No matching staff account was found.'
            : ($staff['account_status'] !== 'Active'
                ? 'The account is not active (status: ' . $staff['account_status'] . ').'
                : 'The password did not match the account.');
        $message = "A sign-in attempt was denied.\nAttempted username/Employee ID: "
            . $attemptedIdentifier . "\nReason: " . $reason . "\nIP address: " . $ip;
        // Avoid flooding the administrator inbox when the same identifier and IP
        // repeatedly fail within a short period. A fresh alert is sent after 10 minutes.
        $notify = $pdo->prepare("
            INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
            SELECT sa.staff_id, NULL, 'Security alert: failed sign-in attempt', ?, 'System', 'High'
            FROM staff_accounts sa
            INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
            WHERE sa.account_status = 'Active'
              AND sr.role_name = 'Administrator'
              AND NOT EXISTS (
                  SELECT 1
                  FROM notifications recent
                  WHERE recent.staff_id = sa.staff_id
                    AND recent.title = 'Security alert: failed sign-in attempt'
                    AND recent.category = 'System'
                    AND recent.created_at >= (NOW() - INTERVAL 10 MINUTE)
                    AND recent.message LIKE CONCAT(
                        '%Attempted username/Employee ID: ',
                        REPLACE(REPLACE(?, '%', '\\%'), '_', '\\_'),
                        '%'
                    )
                    AND recent.message LIKE CONCAT(
                        '%IP address: ',
                        REPLACE(REPLACE(?, '%', '\\%'), '_', '\\_'),
                        '%'
                    )
              )
        ");
        $notify->execute([$message, $attemptedIdentifier, $ip]);
    } catch (Throwable $error) {
        error_log('MediQR failed-login notification error: ' . $error->getMessage());
    }

    // Also record the denied attempt in the administrator audit trail.
    try {
        $audit = $pdo->prepare(
            'INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)'
        );
        $audit->execute([
            $staff ? (int)$staff['staff_id'] : null,
            'Failed Login',
            'Denied sign-in attempt for identifier "' . $attemptedIdentifier . '". Reason: ' . $reason . ' IP address: ' . $ip
        ]);
    } catch (Throwable $error) {
        error_log('MediQR failed-login activity log error: ' . $error->getMessage());
    }

    header('Location: /index/index.html?error=1');
    exit;
}

session_regenerate_id(true);
$_SESSION['staff_id'] = (int)$staff['staff_id'];
$_SESSION['username'] = $staff['username'];
$_SESSION['role'] = $staff['role_name'];
$_SESSION['staff_name'] = trim(($staff['first_name'] ?? '') . ' ' . ($staff['last_name'] ?? ''));

$update = $pdo->prepare('UPDATE staff_accounts SET last_login = NOW() WHERE staff_id = ?');
$update->execute([$staff['staff_id']]);

// Record successful authentication without interrupting sign-in if audit logging fails.
try {
    $audit = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
    $audit->execute([(int)$staff['staff_id'], 'User Login', 'Signed in successfully.']);
} catch (Throwable $error) {
    error_log('MediQR login activity log error: ' . $error->getMessage());
}

// Normalize the role label before routing. This remains database-schema neutral.
$normalizedRole = strtolower(trim((string)$staff['role_name']));
$isAdministrator = in_array($normalizedRole, ['administrator', 'admin'], true);
$_SESSION['role'] = $isAdministrator ? 'Administrator' : $staff['role_name'];

if ($isAdministrator) {
    header('Location: /admin/admin.php');
} else {
    // Staff dashboards will be connected after the administrator workflow.
    header('Location: /dashboard/dashboard.php');
}
exit;
