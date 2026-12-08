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

if ($staff['role_name'] === 'Administrator') {
    header('Location: /admin/admin.php');
} else {
    // Staff dashboards will be connected after the administrator workflow.
    header('Location: /dashboard/dashboard.html');
}
exit;
