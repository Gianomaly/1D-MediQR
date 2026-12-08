<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

function finish(string $result): void {
    header('Location: staff_management.php?result=' . rawurlencode($result));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403);
    exit('Your session expired. Refresh the page and try again.');
}

$staffId = filter_var($_POST['staff_id'] ?? null, FILTER_VALIDATE_INT);
$action = $_POST['action'] ?? '';
if (!$staffId || $staffId < 1 || !in_array($action, ['approve', 'reject'], true)) {
    finish('error');
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("
        SELECT sa.staff_id, sa.account_status, sa.employee_id, sa.username,
               sd.first_name, sd.last_name
        FROM staff_accounts sa
        LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
        WHERE sa.staff_id = ?
        FOR UPDATE
    ");
    $stmt->execute([$staffId]);
    $account = $stmt->fetch();

    if (!$account || $account['account_status'] !== 'Pending') {
        $pdo->rollBack();
        finish('error');
    }

    if ($action === 'approve') {
        $roleId = filter_var($_POST['role_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$roleId || $roleId < 1) {
            $pdo->rollBack();
            finish('error');
        }
        $roleCheck = $pdo->prepare('SELECT role_id, role_name FROM staff_roles WHERE role_id = ? LIMIT 1');
        $roleCheck->execute([$roleId]);
        $role = $roleCheck->fetch();
        if (!$role) {
            $pdo->rollBack();
            finish('error');
        }

        $update = $pdo->prepare("UPDATE staff_accounts SET role_id = ?, account_status = 'Active', updated_at = CURRENT_TIMESTAMP WHERE staff_id = ?");
        $update->execute([$roleId, $staffId]);
        $description = 'Approved staff account ID ' . $staffId . ' and assigned role ' . $role['role_name'] . '.';
        $activityType = 'Staff Account Approved';
        $result = 'approved';
    } else {
        $update = $pdo->prepare("UPDATE staff_accounts SET account_status = 'Inactive', updated_at = CURRENT_TIMESTAMP WHERE staff_id = ?");
        $update->execute([$staffId]);
        $description = 'Rejected registration request for staff account ID ' . $staffId . '.';
        $activityType = 'Staff Registration Rejected';
        $result = 'rejected';
    }

    $staffName = trim(($account['first_name'] ?? '') . ' ' . ($account['last_name'] ?? ''));
    if ($staffName === '') $staffName = $account['username'];

    if ($action === 'approve') {
        // Notify the newly approved staff member so they know they can now sign in.
        $staffNotice = $pdo->prepare("
            INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
            VALUES (?, NULL, 'MediQR account approved', ?, 'Account', 'Medium')
        ");
        $staffNotice->execute([
            $staffId,
            "Hello " . $staffName . ", your MediQR staff account has been approved.\\n\\nAssigned role: " . $role['role_name'] . "\\nEmployee ID: " . $account['employee_id'] . "\\n\\nYou may now sign in using your registered credentials."
        ]);
    } else {
        // Keep other active administrators informed when a registration is rejected.
        $adminNotice = $pdo->prepare("
            INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
            SELECT sa.staff_id, NULL, 'Staff registration request rejected', ?, 'Account', 'Low'
            FROM staff_accounts sa
            INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
            WHERE sa.account_status = 'Active'
              AND sr.role_name = 'Administrator'
              AND sa.staff_id <> ?
        ");
        $adminNotice->execute([
            "A staff registration request was rejected.\\n\\nName: " . $staffName . "\\nEmployee ID: " . $account['employee_id'] . "\\nUsername: " . $account['username'] . "\\n\\nProcessed by: " . ($_SESSION['staff_name'] ?? $_SESSION['username'] ?? 'Administrator'),
            (int)$_SESSION['staff_id']
        ]);
    }

    $log = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
    $log->execute([(int)$_SESSION['staff_id'], $activityType, $description]);
    $pdo->commit();
    finish($result);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('MediQR staff action failed: ' . $e->getMessage());
    finish('error');
}
