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
    $stmt = $pdo->prepare("SELECT staff_id, account_status FROM staff_accounts WHERE staff_id = ? FOR UPDATE");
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
