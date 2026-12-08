<?php
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /sign-up/sign-up.html');
    exit;
}

$firstName = trim($_POST['first_name'] ?? '');
$lastName = trim($_POST['last_name'] ?? '');
$employeeId = trim($_POST['employee_id'] ?? '');
$username = trim($_POST['username'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$roleName = trim($_POST['role'] ?? '');
$password = $_POST['password'] ?? '';

$allowedRoles = [
    'Administrator',
    'Doctor',
    'Nurse',
    'Medical Technologist',
    'Midwife',
    'Dentist',
    'Radiologic Technologist',
    'Pharmacist',
    'Physical Therapist',
    'Respiratory Therapist',
    'Nursing Assistant',
    'Medical Records Officer'
];

if ($firstName === '' || $lastName === '' || $employeeId === '' || $username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($roleName, $allowedRoles, true) || strlen($password) < 8) {
    header('Location: /sign-up/sign-up.html?error=invalid');
    exit;
}

try {
    $check = $pdo->prepare('SELECT staff_id FROM staff_accounts WHERE employee_id = :employee_id OR username = :username OR email = :email LIMIT 1');
    $check->execute(['employee_id' => $employeeId, 'username' => $username, 'email' => $email]);
    if ($check->fetch()) {
        header('Location: /sign-up/sign-up.html?error=exists');
        exit;
    }

    $roleQuery = $pdo->prepare('SELECT role_id FROM staff_roles WHERE role_name = ? LIMIT 1');
    $roleQuery->execute([$roleName]);
    $role = $roleQuery->fetch();
    if (!$role) {
        header('Location: /sign-up/sign-up.html?error=role');
        exit;
    }

    $pdo->beginTransaction();
    $insertAccount = $pdo->prepare("INSERT INTO staff_accounts (employee_id, username, email, password, role_id, account_status) VALUES (:employee_id, :username, :email, :password, :role_id, 'Pending')");
    $insertAccount->execute([
        'employee_id' => $employeeId,
        'username' => $username,
        'email' => $email,
        'password' => password_hash($password, PASSWORD_DEFAULT),
        'role_id' => $role['role_id']
    ]);

    $staffId = (int)$pdo->lastInsertId();
    $insertDetails = $pdo->prepare('INSERT INTO staff_details (staff_id, first_name, last_name) VALUES (?, ?, ?)');
    $insertDetails->execute([$staffId, $firstName, $lastName]);

    // Notify active administrators that a new staff registration needs review.
    $requestedName = trim($firstName . ' ' . $lastName);
    $adminNotice = $pdo->prepare("
        INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
        SELECT sa.staff_id, NULL, ?, ?, 'Account', 'Medium'
        FROM staff_accounts sa
        INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
        WHERE sa.account_status = 'Active'
          AND sr.role_name = 'Administrator'
    ");
    $adminNotice->execute([
        'New staff registration request',
        "A new staff member has submitted a registration request.\\n\\nName: " . $requestedName .
        "\\nEmployee ID: " . $employeeId .
        "\\nUsername: " . $username .
        "\\nRequested role: " . $roleName .
        "\\n\\nPlease review this request in Staff Management."
    ]);

    $log = $pdo->prepare("INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (NULL, 'Staff Registration', ?)");
    $log->execute(['A new staff account registration was submitted for review.']);

    $pdo->commit();
    header('Location: /sign-up/sign-up.html?success=pending');
    exit;
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('MediQR registration error: ' . $e->getMessage());
    header('Location: /sign-up/sign-up.html?error=server');
    exit;
}
