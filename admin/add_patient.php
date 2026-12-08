<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405, ['success' => false, 'message' => 'Method not allowed.']);
$providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $providedToken)) {
    respond(403, ['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) respond(400, ['success' => false, 'message' => 'Invalid form data.']);

$hospitalId = trim($input['hospital_id'] ?? '');
$firstName = trim($input['first_name'] ?? '');
$middleName = trim($input['middle_name'] ?? '');
$lastName = trim($input['last_name'] ?? '');
$dateOfBirth = trim($input['date_of_birth'] ?? '');
$sex = $input['sex'] ?? 'Unknown';
$bloodType = $input['blood_type'] ?? 'Unknown';
$contact = trim($input['contact_number'] ?? '');
$address = trim($input['address'] ?? '');
$emergencyContact = trim($input['emergency_contact'] ?? '');
$emergencyNumber = trim($input['emergency_number'] ?? '');
$ward = trim($input['ward'] ?? '');
$status = $input['patient_status'] ?? 'Outpatient';

if ($hospitalId === '' || !preg_match('/^[A-Za-z0-9-]{1,50}$/', $hospitalId)) respond(422, ['success' => false, 'message' => 'Enter a valid Hospital ID using letters, numbers, or dashes.']);
if ($firstName === '' || mb_strlen($firstName) > 100) respond(422, ['success' => false, 'message' => 'A valid first name is required.']);
if ($lastName === '' || mb_strlen($lastName) > 100) respond(422, ['success' => false, 'message' => 'A valid last name is required.']);
if (!in_array($sex, ['Male','Female','Other','Unknown'], true)) respond(422, ['success' => false, 'message' => 'Invalid sex value.']);
if (!in_array($bloodType, ['A+','A-','B+','B-','AB+','AB-','O+','O-','Unknown'], true)) respond(422, ['success' => false, 'message' => 'Invalid blood type.']);
if (!in_array($status, ['Admitted','Discharged','Emergency','Outpatient','Archived'], true)) respond(422, ['success' => false, 'message' => 'Invalid patient status.']);
if ($dateOfBirth !== '') {
    $date = DateTime::createFromFormat('Y-m-d', $dateOfBirth);
    if (!$date || $date->format('Y-m-d') !== $dateOfBirth || $date > new DateTime('today')) respond(422, ['success' => false, 'message' => 'Enter a valid date of birth that is not in the future.']);
}
foreach ([$contact, $emergencyNumber] as $phone) {
    if ($phone !== '' && !preg_match('/^[0-9+()\\-\\s]{7,25}$/', $phone)) respond(422, ['success' => false, 'message' => 'Enter a valid contact number.']);
}

try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare('INSERT INTO patients (hospital_id, first_name, middle_name, last_name, date_of_birth, sex, blood_type, contact_number, address, emergency_contact, emergency_number, ward, patient_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $hospitalId, $firstName, $middleName !== '' ? $middleName : null, $lastName,
        $dateOfBirth !== '' ? $dateOfBirth : null, $sex, $bloodType,
        $contact !== '' ? $contact : null, $address !== '' ? $address : null,
        $emergencyContact !== '' ? $emergencyContact : null,
        $emergencyNumber !== '' ? $emergencyNumber : null,
        $ward !== '' ? $ward : null, $status
    ]);

    $patientId = (int)$pdo->lastInsertId();

    // Clinical records arrive as structured objects from the form.
    $rows = static function ($value): array {
        if (!is_array($value)) return [];
        return array_values(array_filter($value, static fn($row) => is_array($row)));
    };
    $validDate = static function ($value): ?string {
        $value = trim((string)$value);
        if ($value === '') return null;
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        return ($date && $date->format('Y-m-d') === $value) ? $value : null;
    };

    foreach ($rows($input['clinical_allergies'] ?? []) as $row) {
        $name = trim($row['allergen'] ?? '');
        if ($name === '') continue;
        $reaction = trim($row['reaction'] ?? '');
        $severity = $row['severity'] ?? 'Unknown';
        if (!in_array($severity, ['Mild','Moderate','Severe','Unknown'], true)) $severity = 'Unknown';
        $q = $pdo->prepare('INSERT INTO patient_allergies (patient_id, allergy_name, reaction, severity) VALUES (?, ?, ?, ?)');
        $q->execute([$patientId, mb_substr($name, 0, 150), $reaction ?: null, $severity]);
    }

    foreach ($rows($input['clinical_medications'] ?? []) as $row) {
        $name = trim($row['name'] ?? '');
        if ($name === '') continue;
        $q = $pdo->prepare('INSERT INTO patient_medications (patient_id, medication_name, dosage, frequency, medication_status) VALUES (?, ?, ?, ?, "Active")');
        $q->execute([$patientId, mb_substr($name, 0, 150), trim($row['dosage'] ?? '') ?: null, trim($row['frequency'] ?? '') ?: null]);
    }

    foreach ($rows($input['clinical_history'] ?? []) as $row) {
        $condition = trim($row['condition'] ?? '');
        if ($condition === '') continue;
        $dateText = trim($row['date'] ?? '');
        $date = $validDate($dateText);
        if ($dateText !== '' && !$date) throw new InvalidArgumentException('A medical history date is invalid. Please select a valid date.');
        $q = $pdo->prepare('INSERT INTO medical_history (patient_id, condition_name, description, diagnosis_date, recorded_by) VALUES (?, ?, ?, ?, ?)');
        $q->execute([$patientId, mb_substr($condition, 0, 200), trim($row['description'] ?? '') ?: null, $date, (int)$_SESSION['staff_id']]);
    }

    foreach ($rows($input['clinical_diagnoses'] ?? []) as $row) {
        $diagnosis = trim($row['diagnosis'] ?? '');
        if ($diagnosis === '') continue;
        $dateText = trim($row['date'] ?? '');
        $date = $validDate($dateText);
        if ($dateText !== '' && !$date) throw new InvalidArgumentException('A diagnosis date is invalid. Please select a valid date.');
        $q = $pdo->prepare('INSERT INTO patient_diagnoses (patient_id, diagnosis, prognosis, diagnosed_by, diagnosis_date, status) VALUES (?, ?, ?, ?, ?, "Active")');
        $q->execute([$patientId, mb_substr($diagnosis, 0, 255), trim($row['notes'] ?? '') ?: null, (int)$_SESSION['staff_id'], $date ? $date . ' 00:00:00' : date('Y-m-d H:i:s')]);
    }

    foreach ($rows($input['clinical_labs'] ?? []) as $row) {
        $test = trim($row['test'] ?? '');
        if ($test === '') continue;
        $dateText = trim($row['date'] ?? '');
        $date = $validDate($dateText);
        if ($dateText !== '' && !$date) throw new InvalidArgumentException('A laboratory date is invalid. Please select a valid date.');
        $q = $pdo->prepare('INSERT INTO laboratory_results (patient_id, test_name, result, reference_range, remarks, performed_by, test_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $q->execute([$patientId, mb_substr($test, 0, 150), trim($row['result'] ?? '') ?: null, trim($row['reference_range'] ?? '') ?: null, trim($row['remarks'] ?? '') ?: null, (int)$_SESSION['staff_id'], $date ? $date . ' 00:00:00' : null]);
    }

    // Send patient-registration notifications to all active clinical staff and administrators, including the administrator who created the record.
    $patientFullName = trim($firstName . ' ' . $lastName);
    $notificationTitle = 'New patient registered: ' . $patientFullName;
    $notificationMessage = 'Hospital ID: ' . $hospitalId . '. A new patient record is available in the MediQR directory.';
    $notify = $pdo->prepare("
        INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
        SELECT sa.staff_id, ?, ?, ?, 'Patient', 'Low'
        FROM staff_accounts sa
        INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
        WHERE sa.account_status = 'Active'
          AND sr.role_name IN (
              'Administrator', 'Doctor', 'Nurse', 'Medical Technologist', 'Midwife', 'Dentist',
              'Radiologic Technologist', 'Pharmacist', 'Physical Therapist',
              'Respiratory Therapist', 'Nursing Assistant', 'Medical Records Officer'
          )

    ");
    $notify->execute([$patientId, $notificationTitle, $notificationMessage]);

    // Keep the audit trail descriptive without copying clinical details into the activity log.
    $clinicalCounts = [];
    foreach ([
        'Allergies' => 'clinical_allergies',
        'Medications' => 'clinical_medications',
        'Medical history' => 'clinical_history',
        'Diagnoses' => 'clinical_diagnoses',
        'Laboratory results' => 'clinical_labs'
    ] as $label => $key) {
        $count = count(array_filter($rows($input[$key] ?? []), static function ($row) {
            return is_array($row) && count(array_filter($row, static fn($value) => trim((string)$value) !== '')) > 0;
        }));
        if ($count > 0) $clinicalCounts[] = $label . ': ' . $count;
    }
    $auditDescription = 'Created patient record. Patient: ' . trim($firstName . ' ' . $lastName)
        . '; Hospital ID: ' . $hospitalId . '; initial status: ' . $status;
    if ($clinicalCounts) $auditDescription .= '; clinical sections recorded: ' . implode(', ', $clinicalCounts);
    $log = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
    $log->execute([(int)$_SESSION['staff_id'], 'Patient Created', $auditDescription]);
    $pdo->commit();
    respond(201, ['success' => true, 'message' => 'Patient and clinical information saved.', 'patient_id' => $patientId]);
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    respond(422, ['success' => false, 'message' => $e->getMessage()]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e->getCode() === '23000') respond(409, ['success' => false, 'message' => 'That Hospital ID is already registered.']);
    error_log('MediQR patient insert failed: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'Unable to save the patient. Please try again.']);
}
