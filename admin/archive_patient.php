<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

function h($value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = filter_input(INPUT_GET, 'patient_id', FILTER_VALIDATE_INT);
    if (!$id || $id < 1) { http_response_code(400); exit('Invalid patient ID.'); }
    $stmt = $pdo->prepare('SELECT patient_id, hospital_id, first_name, middle_name, last_name, patient_status FROM patients WHERE patient_id = ? LIMIT 1');
    $stmt->execute([$id]);
    $patient = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$patient) { http_response_code(404); exit('Patient record not found.'); }
    $name = trim($patient['first_name'] . ' ' . ($patient['middle_name'] ? $patient['middle_name'] . ' ' : '') . $patient['last_name']);
    if ($patient['patient_status'] === 'Archived') { exit('This patient is already archived. <a href="patient_profile.php?id=' . (int)$id . '">Return to profile</a>'); }
    ?>
    <!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Archive Patient | MediQR</title><link rel="stylesheet" href="admin.css">
    <style>body{height:auto!important;min-height:100vh;overflow:auto!important}.confirm-wrap{max-width:600px;margin:10vh auto;padding:24px}.confirm-card{background:#fff;border:1px solid #e5eaf0;border-radius:14px;padding:28px}.confirm-card h1{color:#a52828}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:24px}.btn{padding:11px 16px;border:0;border-radius:8px;text-decoration:none;font-weight:600;cursor:pointer}.danger{background:#b42318;color:#fff}.cancel{background:#edf2f7;color:#34495e}</style></head><body><main class="confirm-wrap"><section class="confirm-card">
    <h1>Archive Patient?</h1><p>You are about to archive <strong><?= h($name) ?></strong> (Hospital ID: <strong><?= h($patient['hospital_id']) ?></strong>).</p>
    <p>The patient record will <strong>not be permanently deleted</strong>. It will remain in the database with the status <strong>Archived</strong>.</p>
    <form method="POST" action="archive_patient.php"><input type="hidden" name="patient_id" value="<?= (int)$id ?>"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
    <div class="actions"><button class="btn danger" type="submit">Yes, Archive Patient</button><a class="btn cancel" href="patient_profile.php?id=<?= (int)$id ?>">Cancel</a></div></form>
    </section></main></body></html>
    <?php
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed.'); }
$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) { http_response_code(403); exit('Your session expired. Please go back and try again.'); }
$id = filter_var($_POST['patient_id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) { http_response_code(422); exit('Invalid patient ID.'); }

try {
    $check = $pdo->prepare('SELECT patient_id, patient_status FROM patients WHERE patient_id = ? LIMIT 1');
    $check->execute([$id]);
    $patient = $check->fetch(PDO::FETCH_ASSOC);
    if (!$patient) { http_response_code(404); exit('Patient record not found.'); }
    if ($patient['patient_status'] !== 'Archived') {
        $pdo->beginTransaction();

        $details = $pdo->prepare('SELECT hospital_id, first_name, middle_name, last_name FROM patients WHERE patient_id = ? LIMIT 1');
        $details->execute([$id]);
        $patientDetails = $details->fetch(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("UPDATE patients SET patient_status = 'Archived', updated_at = CURRENT_TIMESTAMP WHERE patient_id = ?");
        $stmt->execute([$id]);

        $fullName = trim(
            (string)$patientDetails['first_name'] . ' ' .
            ((string)($patientDetails['middle_name'] ?? '') !== '' ? $patientDetails['middle_name'] . ' ' : '') .
            (string)$patientDetails['last_name']
        );
        $notificationTitle = 'Patient record archived: ' . $fullName;
        $notificationMessage = 'Hospital ID: ' . $patientDetails['hospital_id'] . "\n\nStatus: " . $patient['patient_status'] . ' → Archived';

        // Notify all active clinical staff and administrators, including the administrator who archived the record.
        $notify = $pdo->prepare("
            INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
            SELECT sa.staff_id, ?, ?, ?, 'Patient', 'Medium'
            FROM staff_accounts sa
            INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
            WHERE sa.account_status = 'Active'
              AND sr.role_name IN (
                  'Administrator', 'Doctor', 'Nurse', 'Medical Technologist', 'Midwife', 'Dentist',
                  'Radiologic Technologist', 'Pharmacist', 'Physical Therapist',
                  'Respiratory Therapist', 'Nursing Assistant', 'Medical Records Officer'
              )

        ");
        $notify->execute([$id, $notificationTitle, $notificationMessage]);

        $log = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
        $auditDescription = 'Archived patient record. Patient: ' . $fullName
            . '; Hospital ID: ' . $patientDetails['hospital_id']
            . '; status: ' . $patient['patient_status'] . ' → Archived';
        $log->execute([(int)$_SESSION['staff_id'], 'Patient Archived', $auditDescription]);

        $pdo->commit();
    }
    header('Location: admin.php#patients');
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('MediQR patient archive failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to archive this patient. Please try again.');
}
