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
        respond(404, ['success' => false, 'message' => 'No active patient record was found for this QR code. The code may be invalid, revoked, or archived.']);
    }

    $log = $pdo->prepare(
        "INSERT INTO access_logs (staff_id, patient_id, action, access_status, ip_address)
         VALUES (?, ?, 'QR Patient Lookup', 'Success', ?)"
    );
    $log->execute([$staffId, $patientId, $ip]);

    $patient['full_name'] = trim(
        $patient['first_name'] . ' ' .
        ($patient['middle_name'] ? $patient['middle_name'] . ' ' : '') .
        $patient['last_name']
    );

    respond(200, ['success' => true, 'patient' => $patient]);
} catch (PDOException $e) {
    error_log('MediQR QR lookup failed: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'The patient record could not be retrieved. Please try again.']);
}
