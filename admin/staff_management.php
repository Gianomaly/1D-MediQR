<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$notificationCountQuery = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE staff_id = ? AND is_read = 0');
$notificationCountQuery->execute([(int) $_SESSION['staff_id']]);
$adminUnreadCount = (int) $notificationCountQuery->fetchColumn();
$roles = $pdo->query('SELECT role_id, role_name FROM staff_roles ORDER BY role_name')->fetchAll();
$staffQuery = $pdo->query("
    SELECT a.staff_id, a.employee_id, a.username, a.email, a.account_status,
           a.created_at, a.last_login, r.role_name,
           d.first_name, d.last_name
    FROM staff_accounts a
    INNER JOIN staff_roles r ON r.role_id = a.role_id
    LEFT JOIN staff_details d ON d.staff_id = a.staff_id
    ORDER BY CASE a.account_status WHEN 'Pending' THEN 0 WHEN 'Active' THEN 1 ELSE 2 END,
             a.created_at DESC
");
$staff = $staffQuery->fetchAll();
$pending = array_filter($staff, fn($row) => $row['account_status'] === 'Pending');
$others = array_filter($staff, fn($row) => $row['account_status'] !== 'Pending');
function h($value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }
function staffName(array $row): string {
    return trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: $row['username'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= h($_SESSION['csrf_token']) ?>">
<title>MediQR | Staff Management</title>
<link rel="stylesheet" href="admin.css">
<script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
<style>
.staff-page { max-width: 1200px !important; }
.staff-page .intro { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; }
.staff-page .intro h1 { font-size:24px; margin-bottom:5px; }
.staff-page .intro p { color:#6b7280; font-size:13.5px; }
.staff-summary { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; }
.staff-stat { background:#fff; border:1px solid #e5e7eb; border-radius:14px; padding:18px 20px; }
.staff-stat span { display:block; color:#6b7280; font-size:12px; margin-bottom:8px; }
.staff-stat strong { font-size:25px; color:#111827; }
.staff-section { background:#fff; border:1px solid #e5e7eb; border-radius:16px; overflow:hidden; }
.staff-section-head { padding:18px 22px; border-bottom:1px solid #eef0f3; display:flex; justify-content:space-between; align-items:center; gap:12px; }
.staff-section-head h2 { font-size:16px; }
.staff-section-head p { color:#6b7280; font-size:12px; margin-top:4px; }
.staff-table-wrap { overflow-x:auto; }
.staff-table { width:100%; border-collapse:collapse; min-width:850px; font-size:13px; }
.staff-table th { background:#f9fafb; color:#6b7280; text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:.04em; padding:12px 16px; }
.staff-table td { padding:14px 16px; border-top:1px solid #f0f2f5; vertical-align:middle; color:#374151; }
.staff-table td strong { display:block; color:#111827; margin-bottom:3px; }
.staff-sub { color:#8a94a3; font-size:11px; }
.staff-pill { display:inline-block; border-radius:30px; padding:5px 10px; font-size:11px; font-weight:700; background:#f3f4f6; color:#4b5563; }
.staff-pill.pending { background:#fff4d6; color:#9a6700; }
.staff-pill.active { background:#dcfce7; color:#166534; }
.staff-pill.inactive { background:#fee2e2; color:#991b1b; }
.staff-pill.suspended { background:#e0e7ff; color:#3730a3; }
.staff-actions { display:flex; align-items:center; gap:7px; flex-wrap:wrap; min-width:230px; }
.staff-actions select { min-width:155px; border:1px solid #d9dee7; border-radius:8px; padding:8px 9px; background:#fff; color:#374151; font-size:12px; }
.staff-action-btn { border:0; border-radius:8px; padding:8px 11px; font-size:12px; font-weight:700; cursor:pointer; }
.staff-approve { background:#e1f5e9; color:#167343; }
.staff-reject { background:#fee8e7; color:#b42318; }
.account-manage{display:flex;flex-direction:column;gap:7px;min-width:220px}
.account-manage form{display:flex;gap:6px;align-items:center}
.account-manage select{min-width:0;flex:1;border:1px solid #d9dee7;border-radius:7px;padding:7px 8px;background:#fff;font-size:11px;color:#374151}
.account-manage button{border:0;border-radius:7px;padding:8px 10px;font-size:11px;font-weight:800;cursor:pointer;background:#e0f2fe;color:#075985;white-space:nowrap}
.account-manage .status-save{background:#fef3c7;color:#92400e}
.account-manage button:hover{filter:brightness(.97)}
.staff-empty { padding:28px; text-align:center; color:#6b7280; font-size:13px; }
.staff-note { padding:12px 16px; background:#f8fafc; border-top:1px solid #eef0f3; color:#64748b; font-size:11.5px; line-height:1.5; }
.staff-alert { padding:12px 15px; border-radius:10px; font-size:13px; background:#eff6ff; color:#1d4ed8; }
.staff-alert.error { background:#fee2e2; color:#991b1b; }
.admin-notifications-link{position:relative}.admin-notification-badge{margin-left:auto;min-width:21px;height:21px;padding:0 6px;border-radius:20px;background:#dc2626;color:#fff;font-size:11px;font-weight:800;display:inline-flex;align-items:center;justify-content:center}
@media(max-width:700px) { .staff-summary{grid-template-columns:1fr;} .staff-page .intro{flex-direction:column;} .workspace{padding:18px;} }
</style>
</head>
<body>
<div class="admin-app-container">
<aside class="sidebar">
    <div class="sidebar-brand">
        <img src="../logo/logo.png" alt="MediQR Logo" class="brand-logo-img">
        <div class="brand-title"><h2>MediQR</h2><span>Admin Portal</span></div>
    </div>
    <nav class="sidebar-menu">
        <a href="admin.php#patients" class="menu-item"><i class="fa-solid fa-users"></i><span>Patients</span></a>
        <a href="admin.php#add" class="menu-item"><i class="fa-solid fa-user-plus"></i><span>Add Patient</span></a>
        <a href="notifications.php" class="menu-item admin-notifications-link"><i class="fa-solid fa-bell"></i><span>Notifications</span><?php if ($adminUnreadCount > 0): ?><span class="admin-notification-badge"><?= $adminUnreadCount > 99 ? '99+' : $adminUnreadCount ?></span><?php endif; ?></a>
        <a href="staff_management.php" class="menu-item active"><i class="fa-solid fa-user-shield"></i><span>Staff Management</span></a>
        <a href="activity_logs.php" class="menu-item"><i class="fa-solid fa-clock-rotate-left"></i><span>Activity Logs</span></a>
    </nav>
    <div class="sidebar-footer">
        <div class="admin-user-profile">
            <div class="admin-avatar"><i class="fa-solid fa-user"></i></div>
            <div class="admin-info"><strong><?= h($_SESSION['staff_name'] ?: $_SESSION['username']) ?></strong><span>Administrator</span></div>
        </div>
        <a href="../logout.php" class="logout-btn" title="Log out" aria-label="Log out"><i class="fa-solid fa-right-from-bracket"></i></a>
    </div>
</aside>
<main class="main-content">
<div class="workspace">
<section class="staff-page">
    <div class="intro">
        <div><h1>Staff Management</h1><p>Review registration requests and manage healthcare staff access.</p></div>
        <a href="admin.php#patients" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to patients</a>
    </div>
    <?php if (isset($_GET['result'])): ?>
        <div class="staff-alert <?= $_GET['result'] === 'error' ? 'error' : '' ?>"><?= $_GET['result'] === 'approved' ? 'Staff account approved and activated.' : ($_GET['result'] === 'rejected' ? 'Registration request rejected.' : ($_GET['result'] === 'role_updated' ? 'Staff role updated successfully. The change was recorded in Activity Logs.' : ($_GET['result'] === 'status_updated' ? 'Staff account status updated successfully. The change was recorded in Activity Logs.' : ($_GET['result'] === 'unchanged' ? 'No changes were made. The selected value is already assigned.' : ($_GET['result'] === 'last_admin' ? 'This action was blocked because at least one active Administrator must remain in the system.' : 'The action could not be completed. Please refresh and try again.'))))) ?></div>
    <?php endif; ?>
    <div class="staff-summary">
        <div class="staff-stat"><span>Total staff accounts</span><strong><?= count($staff) ?></strong></div>
        <div class="staff-stat"><span>Awaiting approval</span><strong><?= count($pending) ?></strong></div>
        <div class="staff-stat"><span>Active accounts</span><strong><?= count(array_filter($staff, fn($r) => $r['account_status'] === 'Active')) ?></strong></div>
    </div>

    <div class="staff-section">
        <div class="staff-section-head"><div><h2>Pending registration requests</h2><p>Review the details and choose the final role before activating an account.</p></div><span class="staff-pill pending"><?= count($pending) ?> pending</span></div>
        <?php if (!$pending): ?>
            <div class="staff-empty"><i class="fa-regular fa-circle-check"></i><br><br>There are no pending registration requests.</div>
        <?php else: ?>
        <div class="staff-table-wrap"><table class="staff-table">
            <thead><tr><th>Staff member</th><th>Employee ID</th><th>Requested role</th><th>Submitted</th><th>Approval</th></tr></thead>
            <tbody>
            <?php foreach ($pending as $row): ?>
            <tr>
                <td><strong><?= h(staffName($row)) ?></strong><span class="staff-sub"><?= h($row['email']) ?> · @<?= h($row['username']) ?></span></td>
                <td><?= h($row['employee_id']) ?></td>
                <td><?= h($row['role_name']) ?></td>
                <td><?= h(date('M j, Y', strtotime($row['created_at']))) ?></td>
                <td>
                    <form class="staff-actions" method="post" action="staff_action.php" onsubmit="return confirm('Are you sure you want to process this registration request?');">
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="staff_id" value="<?= (int)$row['staff_id'] ?>">
                        <select name="role_id" aria-label="Assign final role to <?= h(staffName($row)) ?>" required>
                            <?php foreach ($roles as $role): ?>
                            <option value="<?= (int)$role['role_id'] ?>" <?= $role['role_name'] === $row['role_name'] ? 'selected' : '' ?>><?= h($role['role_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="staff-action-btn staff-approve" type="submit" name="action" value="approve">Approve</button>
                        <button class="staff-action-btn staff-reject" type="submit" name="action" value="reject">Reject</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <div class="staff-note">The requested role is not automatically trusted. The administrator must review the request and explicitly choose the final role. Only approved accounts can sign in.</div>
    </div>

    <div class="staff-section">
        <div class="staff-section-head"><div><h2>All other staff accounts</h2><p>Accounts that have already been processed.</p></div><span class="staff-pill"><?= count($others) ?> accounts</span></div>
        <?php if (!$others): ?><div class="staff-empty">No processed staff accounts yet.</div>
        <?php else: ?>
        <div class="staff-table-wrap"><table class="staff-table">
            <thead><tr><th>Staff member</th><th>Employee ID</th><th>Assigned role</th><th>Status</th><th>Last login</th><th>Manage account</th></tr></thead>
            <tbody><?php foreach ($others as $row): ?>
            <tr>
                <td><strong><?= h(staffName($row)) ?></strong><span class="staff-sub"><?= h($row['email']) ?> · @<?= h($row['username']) ?></span></td>
                <td><?= h($row['employee_id']) ?></td>
                <td><?= h($row['role_name']) ?></td>
                <td><span class="staff-pill <?= strtolower(h($row['account_status'])) ?>"><?= h($row['account_status']) ?></span></td>
                <td><?= $row['last_login'] ? h(date('M j, Y g:i A', strtotime($row['last_login']))) : 'Never' ?></td>
                <td>
                    <?php if ((int)$row['staff_id'] === (int)$_SESSION['staff_id']): ?>
                        <span class="staff-sub">Your own account cannot be modified here.</span>
                    <?php else: ?>
                    <div class="account-manage">
                        <form method="post" action="staff_update.php" onsubmit="return confirm('Apply this role change? The action will be recorded in Activity Logs.');">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="staff_id" value="<?= (int)$row['staff_id'] ?>">
                            <input type="hidden" name="action" value="update_role">
                            <select name="role_id" aria-label="New role for <?= h(staffName($row)) ?>" required>
                                <?php foreach ($roles as $role): ?>
                                <option value="<?= (int)$role['role_id'] ?>" <?= $role['role_name'] === $row['role_name'] ? 'selected' : '' ?>><?= h($role['role_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit">Save role</button>
                        </form>
                        <form method="post" action="staff_update.php" onsubmit="return confirm('Change this account status? The action will be recorded in Activity Logs.');">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="staff_id" value="<?= (int)$row['staff_id'] ?>">
                            <input type="hidden" name="action" value="update_status">
                            <select name="account_status" aria-label="New status for <?= h(staffName($row)) ?>" required>
                                <?php foreach (['Active','Inactive','Suspended'] as $statusOption): ?>
                                <option value="<?= h($statusOption) ?>" <?= $statusOption === $row['account_status'] ? 'selected' : '' ?>><?= h($statusOption) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="status-save" type="submit">Save status</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </div>
</section>
</div>
</main>
</div>
</body>
</html>
