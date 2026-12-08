<?php
require_once __DIR__ . '/db.php';

$config = require __DIR__ . '/config.php';
$existing = (int)$pdo->query(
    "SELECT COUNT(*) FROM staff_accounts sa
     INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
     WHERE sr.role_name = 'Administrator'"
)->fetchColumn();

if ($existing > 0) {
    http_response_code(403);
    exit('An administrator account already exists. Delete this setup file from your server.');
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $setupKey = $_POST['setup_key'] ?? '';
    $employeeId = trim($_POST['employee_id'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($config['setup_key']) || !hash_equals($config['setup_key'], $setupKey)) {
        $message = 'The setup key is incorrect.';
    } elseif ($employeeId === '' || $username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || $firstName === '' || $lastName === '' || strlen($password) < 12) {
        $message = 'Complete all required fields. Use a password with at least 12 characters.';
    } else {
        try {
            $role = $pdo->prepare("SELECT role_id FROM staff_roles WHERE role_name = 'Administrator' LIMIT 1");
            $role->execute();
            $roleId = $role->fetchColumn();
            if (!$roleId) {
                throw new RuntimeException('Administrator role is missing. Re-import the schema reference data.');
            }

            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                "INSERT INTO staff_accounts (employee_id, username, email, password, role_id, account_status)
                 VALUES (?, ?, ?, ?, ?, 'Active')"
            );
            $insert->execute([$employeeId, $username, $email, password_hash($password, PASSWORD_DEFAULT), $roleId]);
            $staffId = (int)$pdo->lastInsertId();

            $details = $pdo->prepare(
                'INSERT INTO staff_details (staff_id, first_name, last_name, position) VALUES (?, ?, ?, ?)'
            );
            $details->execute([$staffId, $firstName, $lastName, 'System Administrator']);
            $pdo->commit();
            $message = 'Administrator created successfully. Delete setup_admin.php from htdocs now, then sign in.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('MediQR admin setup failed: ' . $e->getMessage());
            $message = 'Could not create the account. Check that the employee ID, username, and email are unique.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>MediQR Initial Admin Setup</title>
<style>
body{font-family:Arial,sans-serif;background:#f3f6fb;margin:0;padding:30px}.box{max-width:520px;margin:30px auto;background:white;padding:28px;border-radius:14px;box-shadow:0 8px 30px #0001}
label{display:block;margin:14px 0 6px;font-weight:600}input{box-sizing:border-box;width:100%;padding:11px;border:1px solid #ccd3df;border-radius:7px}
button{margin-top:20px;padding:12px 18px;background:#1769d2;color:white;border:0;border-radius:7px;cursor:pointer}.message{padding:12px;background:#eef5ff;border-radius:7px}
</style></head>
<body><div class="box"><h2>MediQR Initial Administrator Setup</h2><p>Create the first administrator account. This page becomes unavailable once an administrator exists.</p>
<?php if ($message !== ''): ?><p class="message"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<form method="post" autocomplete="off">
<label>One-time setup key</label><input type="password" name="setup_key" required>
<label>Employee ID</label><input name="employee_id" maxlength="50" required>
<label>Username</label><input name="username" maxlength="100" required>
<label>Email</label><input type="email" name="email" maxlength="150" required>
<label>First name</label><input name="first_name" maxlength="100" required>
<label>Last name</label><input name="last_name" maxlength="100" required>
<label>Password (at least 12 characters)</label><input type="password" name="password" minlength="12" required>
<button type="submit">Create administrator</button>
</form></div></body></html>
