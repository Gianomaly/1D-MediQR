<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function respond(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function recordQrAudit(PDO $pdo, int $staffId, string $description): void {
    try {
        $audit = $pdo->prepare(
            "INSERT INTO activity_logs (staff_id, activity_type, description)
             VALUES (?, 'QR Scan Denied', ?)"
        );
        $audit->execute([$staffId, $description]);
    } catch (Throwable $error) {
        error_log('MediQR denied QR activity log error: ' . $error->getMessage());
    }
}

function notifyAdministrators(PDO $pdo, ?int $patientId, string $message): void {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
            SELECT a.staff_id, ?, 'Security alert: denied QR scan', ?, 'System', 'High'
            FROM staff_accounts a
            INNER JOIN staff_roles r ON r.role_id = a.role_id
            WHERE a.account_status = 'Active' AND r.role_name = 'Administrator'
        ");
        $stmt->execute([$patientId, $message]);
    } catch (PDOException $e) {
        error_log('MediQR QR security notification failed: ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$staffId = isset($_SESSION['staff_id']) ? (int)$_SESSION['staff_id'] : 0;
$role = $_SESSION['role'] ?? '';

if ($staffId < 1) {
    respond(401, ['success' => false, 'message' => 'Please log in to scan patient QR codes.']);
}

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

if (!in_array($role, $allowedRoles, true)) {
    respond(403, ['success' => false, 'message' => 'Your account is not authorized to access patient records.']);
}

$input = json_decode(file_get_contents('php://input'), true);
$payload = trim((string)($input['qr_data'] ?? ''));

if (!preg_match('/^MEDIQR:([a-f0-9]{64})$/i', $payload, $matches)) {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    try {
        $log = $pdo->prepare(
            "INSERT INTO access_logs (staff_id, patient_id, action, access_status, ip_address)
             VALUES (?, NULL, 'QR Patient Lookup', 'Denied', ?)"
        );
        $log->execute([$staffId, $ip]);
    } catch (PDOException $e) {
        error_log('MediQR invalid QR access log failed: ' . $e->getMessage());
    }
    recordQrAudit($pdo, $staffId, 'A QR scan was denied because the submitted code was not in the valid MediQR format.');
    $staffLabel = trim((string)($_SESSION['staff_name'] ?? $_SESSION['username'] ?? 'Unknown staff'));
    notifyAdministrators($pdo, null, 'Staff member: ' . $staffLabel . ' (' . $role . '). Reason: submitted QR data was not in the valid MediQR format.');
    respond(422, ['success' => false, 'message' => 'This is not a valid MediQR patient code.']);
}

$token = strtolower($matches[1]);
$patientId = null;

try {
    $lookup = $pdo->prepare(
        "SELECT p.patient_id, p.hospital_id, p.first_name, p.middle_name, p.last_name,
                p.date_of_birth, p.sex, p.blood_type, p.contact_number, p.address,
                p.emergency_contact, p.emergency_number, p.ward, p.patient_status
         FROM patient_qr_codes q
         INNER JOIN patients p ON p.patient_id = q.patient_id
         WHERE q.qr_token = ? AND q.qr_status = 'Active'
         LIMIT 1"
    );
    $lookup->execute([$token]);
    $patient = $lookup->fetch(PDO::FETCH_ASSOC);

    if ($patient) {
        $patientId = (int)$patient['patient_id'];
    }

    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

    if (!$patient || $patient['patient_status'] === 'Archived') {
        $log = $pdo->prepare(
            "INSERT INTO access_logs (staff_id, patient_id, action, access_status, ip_address)
             VALUES (?, ?, 'QR Patient Lookup', 'Denied', ?)"
        );
        $log->execute([$staffId, $patientId, $ip]);
        $staffLabel = trim((string)($_SESSION['staff_name'] ?? $_SESSION['username'] ?? 'Unknown staff'));
        $reason = !$patient
            ? 'QR token was not found or is no longer active.'
            : 'QR code belongs to an archived patient record.';
        $patientLabel = $patient ? ' Hospital ID: ' . (string)$patient['hospital_id'] . '.' : '';
        recordQrAudit(
            $pdo,
            $staffId,
            'A QR scan was denied because the token was not found, revoked, or belonged to an archived patient.'
        );
        notifyAdministrators(
            $pdo,
            $patientId,
            'Staff member: ' . $staffLabel . ' (' . $role . '). ' . $reason . $patientLabel
        );
        respond(404, ['success' => false, 'message' => 'No active patient record was found for this QR code. The code may be invalid, revoked, or archived.']);
    }

    $log = $pdo->prepare(
        "INSERT INTO access_logs (staff_id, patient_id, action, access_status, ip_address)
         VALUES (?, ?, 'QR Patient Lookup', 'Success', ?)"
    );
    $log->execute([$staffId, $patientId, $ip]);

    // Add a separate audit-trail entry for successful patient-record access.
    // Keep the description limited to the record identifier; do not copy clinical details.
    try {
        $audit = $pdo->prepare(
            "INSERT INTO activity_logs (staff_id, activity_type, description)
             VALUES (?, ?, ?)"
        );
        $audit->execute([
            $staffId,
            'Patient Record Access',
            'Accessed patient record through the QR scanner. Hospital ID: ' . (string)$patient['hospital_id'] . '.'
        ]);
    } catch (Throwable $error) {
        error_log('MediQR QR activity log error: ' . $error->getMessage());
    }

    $patient['full_name'] = trim(
        $patient['first_name'] . ' ' .
        ($patient['middle_name'] ? $patient['middle_name'] . ' ' : '') .
        $patient['last_name']
    );


    // Retrieve the patient's clinical information only after staff authorization succeeds.
    $clinical = [
        'allergies' => [],
        'medications' => [],
        'history' => [],
        'diagnoses' => [],
        'labs' => []
    ];
    $clinicalSql = [
        'allergies' => 'SELECT allergy_name, reaction, severity FROM patient_allergies WHERE patient_id = ? ORDER BY allergy_id DESC',
        'medications' => 'SELECT medication_name, dosage, frequency, medication_status FROM patient_medications WHERE patient_id = ? ORDER BY medication_id DESC',
        'history' => 'SELECT condition_name, description, diagnosis_date FROM medical_history WHERE patient_id = ? ORDER BY history_id DESC',
        'diagnoses' => 'SELECT diagnosis, prognosis, diagnosis_date, status FROM patient_diagnoses WHERE patient_id = ? ORDER BY diagnosis_id DESC',
        'labs' => 'SELECT test_name, result, reference_range, remarks, test_date FROM laboratory_results WHERE patient_id = ? ORDER BY result_id DESC'
    ];
    foreach ($clinicalSql as $key => $sql) {
        $clinicalStmt = $pdo->prepare($sql);
        $clinicalStmt->execute([$patientId]);
        $clinical[$key] = $clinicalStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $patient['clinical'] = $clinical;

    foreach (['date_of_birth'] as $dateField) {
        if (!empty($patient[$dateField])) {
            $timestamp = strtotime($patient[$dateField]);
            if ($timestamp) $patient[$dateField] = date('F j, Y', $timestamp);
        }
    }
    foreach (['history' => 'diagnosis_date', 'diagnoses' => 'diagnosis_date', 'labs' => 'test_date'] as $key => $field) {
        foreach ($patient['clinical'][$key] as &$clinicalRow) {
            if (!empty($clinicalRow[$field])) {
                $timestamp = strtotime($clinicalRow[$field]);
                if ($timestamp) $clinicalRow[$field] = date('F j, Y', $timestamp);
            }
        }
        unset($clinicalRow);
    }

    respond(200, ['success' => true, 'patient' => $patient]);
} catch (PDOException $e) {
    error_log('MediQR QR lookup failed: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'The patient record could not be retrieved. Please try again.']);
}
