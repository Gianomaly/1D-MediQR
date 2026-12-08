<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

function staff_update_finish(string $result): void {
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
$action = (string)($_POST['action'] ?? '');
$currentAdminId = (int)$_SESSION['staff_id'];

if (!$staffId || $staffId < 1 || $staffId === $currentAdminId ||
    !in_array($action, ['update_role', 'update_status'], true)) {
    staff_update_finish('error');
}

try {
    $pdo->beginTransaction();

    $lookup = $pdo->prepare("
        SELECT sa.staff_id, sa.employee_id, sa.username, sa.account_status, sa.role_id,
               sr.role_name, sd.first_name, sd.last_name
        FROM staff_accounts sa
        INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
        LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
        WHERE sa.staff_id = ?
        FOR UPDATE
    ");
    $lookup->execute([$staffId]);
    $target = $lookup->fetch(PDO::FETCH_ASSOC);

    if (!$target || $target['account_status'] === 'Pending') {
        $pdo->rollBack();
        staff_update_finish('error');
    }

    $targetName = trim(($target['first_name'] ?? '') . ' ' . ($target['last_name'] ?? ''));
    if ($targetName === '') $targetName = $target['username'];
    $adminName = $_SESSION['staff_name'] ?? $_SESSION['username'] ?? 'Administrator';

    if ($action === 'update_role') {
        $newRoleId = filter_var($_POST['role_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$newRoleId || $newRoleId < 1) {
            $pdo->rollBack();
            staff_update_finish('error');
        }

        $roleQuery = $pdo->prepare('SELECT role_id, role_name FROM staff_roles WHERE role_id = ? LIMIT 1');
        $roleQuery->execute([$newRoleId]);
        $newRole = $roleQuery->fetch(PDO::FETCH_ASSOC);
        if (!$newRole || (int)$newRoleId === (int)$target['role_id']) {
            $pdo->rollBack();
            staff_update_finish('unchanged');
        }

        // Do not remove the final active administrator.
        if ($target['account_status'] === 'Active' &&
            $target['role_name'] === 'Administrator' &&
            $newRole['role_name'] !== 'Administrator') {
            $adminCount = (int)$pdo->query("
                SELECT COUNT(*)
                FROM staff_accounts sa
                INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
                WHERE sa.account_status = 'Active' AND sr.role_name = 'Administrator'
            ")->fetchColumn();
            if ($adminCount <= 1) {
                $pdo->rollBack();
                staff_update_finish('last_admin');
            }
        }

        $update = $pdo->prepare('UPDATE staff_accounts SET role_id = ?, updated_at = CURRENT_TIMESTAMP WHERE staff_id = ?');
        $update->execute([$newRoleId, $staffId]);

        $activityType = 'Staff Role Changed';
        $description = 'Administrator ' . $adminName . ' changed a staff role. '
            . 'Staff member: ' . $targetName . '. Employee ID: ' . $target['employee_id']
            . '. Username: ' . $target['username'] . '. Staff account ID: ' . $staffId
            . '. Previous role: ' . $target['role_name'] . '. New role: ' . $newRole['role_name'] . '.';

        if ($target['account_status'] === 'Active') {
            $notice = $pdo->prepare("
                INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
                VALUES (?, NULL, 'MediQR role updated', ?, 'Account', 'Medium')
            ");
            $notice->execute([$staffId, 'Your MediQR staff role has been changed from ' . $target['role_name'] . ' to ' . $newRole['role_name'] . '. Please contact an administrator if you believe this is incorrect.']);
        }

        // Notify every active Administrator, including the administrator who made the change.
        $adminRecipients = [$currentAdminId];
        $activeAdminIds = $pdo->query("
            SELECT sa.staff_id
            FROM staff_accounts sa
            INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
            WHERE sa.account_status = 'Active' AND sr.role_name = 'Administrator'
        ")->fetchAll(PDO::FETCH_COLUMN);
        $adminRecipients = array_values(array_unique(array_merge(
            $adminRecipients,
            array_map('intval', $activeAdminIds)
        )));
        $adminNotice = $pdo->prepare("
            INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
            VALUES (?, NULL, ?, ?, 'Account', ?)
        ");
        $adminSeverity = $newRole['role_name'] === 'Administrator' ? 'High' : 'Medium';
        $adminMessage = $adminName . ' changed the role for ' . $targetName
            . ' (Employee ID: ' . $target['employee_id'] . ', Username: ' . $target['username']
            . ') from ' . $target['role_name'] . ' to ' . $newRole['role_name'] . '.';
        foreach ($adminRecipients as $recipientId) {
            $adminNotice->execute([(int)$recipientId, 'Staff role changed', $adminMessage, $adminSeverity]);
        }
        $result = 'role_updated';
    } else {
        $newStatus = (string)($_POST['account_status'] ?? '');
        $allowedStatuses = ['Active', 'Inactive', 'Suspended'];
        if (!in_array($newStatus, $allowedStatuses, true)) {
            $pdo->rollBack();
            staff_update_finish('error');
        }
        if ($newStatus === $target['account_status']) {
            $pdo->rollBack();
            staff_update_finish('unchanged');
        }

        // Prevent accidentally locking the system out of its final active administrator.
        if ($target['account_status'] === 'Active' && $newStatus !== 'Active' &&
            $target['role_name'] === 'Administrator') {
            $adminCount = (int)$pdo->query("
                SELECT COUNT(*)
                FROM staff_accounts sa
                INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
                WHERE sa.account_status = 'Active' AND sr.role_name = 'Administrator'
            ")->fetchColumn();
            if ($adminCount <= 1) {
                $pdo->rollBack();
                staff_update_finish('last_admin');
            }
        }

        $update = $pdo->prepare('UPDATE staff_accounts SET account_status = ?, updated_at = CURRENT_TIMESTAMP WHERE staff_id = ?');
        $update->execute([$newStatus, $staffId]);

        $activityType = 'Staff Account Status Changed';
        $description = 'Administrator ' . $adminName . ' changed a staff account status. '
            . 'Staff member: ' . $targetName . '. Employee ID: ' . $target['employee_id']
            . '. Username: ' . $target['username'] . '. Staff account ID: ' . $staffId
            . '. Previous status: ' . $target['account_status'] . '. New status: ' . $newStatus . '.';

        if ($newStatus === 'Active') {
            $notice = $pdo->prepare("
                INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
                VALUES (?, NULL, 'MediQR account reactivated', ?, 'Account', 'Medium')
            ");
            $notice->execute([$staffId, 'Your MediQR account has been reactivated. You may now sign in using your registered credentials.']);
        }

        // Notify every active Administrator about account access changes.
        $adminRecipients = [$currentAdminId];
        $activeAdminIds = $pdo->query("
            SELECT sa.staff_id
            FROM staff_accounts sa
            INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
            WHERE sa.account_status = 'Active' AND sr.role_name = 'Administrator'
        ")->fetchAll(PDO::FETCH_COLUMN);
        $adminRecipients = array_values(array_unique(array_merge(
            $adminRecipients,
            array_map('intval', $activeAdminIds)
        )));
        $adminNotice = $pdo->prepare("
            INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
            VALUES (?, NULL, ?, ?, 'Account', ?)
        ");
        $adminSeverity = $newStatus === 'Active' ? 'Medium' : 'High';
        $adminMessage = $adminName . ' changed the account status for ' . $targetName
            . ' (Employee ID: ' . $target['employee_id'] . ', Username: ' . $target['username']
            . ') from ' . $target['account_status'] . ' to ' . $newStatus . '.';
        foreach ($adminRecipients as $recipientId) {
            $adminNotice->execute([(int)$recipientId, 'Staff account status changed', $adminMessage, $adminSeverity]);
        }
        $result = 'status_updated';
    }

    $log = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
    $log->execute([$currentAdminId, $activityType, $description]);

    $pdo->commit();
    staff_update_finish($result);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('MediQR staff account update failed: ' . $error->getMessage());
    staff_update_finish('error');
}
