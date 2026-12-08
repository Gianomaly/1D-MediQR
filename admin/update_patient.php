<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function reply(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

// Return JSON for authentication errors because this endpoint is called with fetch().
if (empty($_SESSION['staff_id'])) {
    reply(401, ['success' => false, 'message' => 'Your session has expired. Please log in again.']);
}
if (($_SESSION['role'] ?? '') !== 'Administrator') {
    reply(403, ['success' => false, 'message' => 'Only administrators can update patient records.']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $providedToken)) {
    reply(403, ['success' => false, 'message' => 'Your session token has expired. Refresh the page and try again.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) reply(400, ['success' => false, 'message' => 'Invalid form data.']);

$id = filter_var($input['patient_id'] ?? null, FILTER_VALIDATE_INT);
$hospitalId = trim((string)($input['hospital_id'] ?? ''));
$firstName = trim((string)($input['first_name'] ?? ''));
$middleName = trim((string)($input['middle_name'] ?? ''));
$lastName = trim((string)($input['last_name'] ?? ''));
$dateOfBirth = trim((string)($input['date_of_birth'] ?? ''));
$sex = $input['sex'] ?? 'Unknown';
$bloodType = $input['blood_type'] ?? 'Unknown';
$contact = trim((string)($input['contact_number'] ?? ''));
$address = trim((string)($input['address'] ?? ''));
$emergencyContact = trim((string)($input['emergency_contact'] ?? ''));
$emergencyNumber = trim((string)($input['emergency_number'] ?? ''));
$ward = trim((string)($input['ward'] ?? ''));
$status = $input['patient_status'] ?? 'Outpatient';
$staffId = (int)$_SESSION['staff_id'];

if (!$id || $id < 1) reply(422, ['success'=>false, 'message'=>'Invalid patient ID.']);
if ($hospitalId === '' || !preg_match('/^[A-Za-z0-9-]{1,50}$/', $hospitalId)) reply(422, ['success'=>false, 'message'=>'Enter a valid Hospital ID.']);
if ($firstName === '' || $lastName === '' || mb_strlen($firstName)>100 || mb_strlen($middleName)>100 || mb_strlen($lastName)>100 || mb_strlen($emergencyContact)>150 || mb_strlen($ward)>100) {
    reply(422, ['success'=>false, 'message'=>'Check required names and field lengths.']);
}
if (!in_array($sex, ['Male','Female','Other','Unknown'], true) ||
    !in_array($bloodType, ['A+','A-','B+','B-','AB+','AB-','O+','O-','Unknown'], true) ||
    !in_array($status, ['Admitted','Discharged','Emergency','Outpatient','Archived'], true)) {
    reply(422, ['success'=>false, 'message'=>'One of the selected options is invalid.']);
}
if ($dateOfBirth !== '') {
    $dob = DateTime::createFromFormat('!Y-m-d', $dateOfBirth);
    if (!$dob || $dob->format('Y-m-d') !== $dateOfBirth || $dob > new DateTime('today')) {
        reply(422, ['success'=>false, 'message'=>'Enter a valid date of birth.']);
    }
}
foreach ([$contact, $emergencyNumber] as $phone) {
    if ($phone !== '' && !preg_match('/^[0-9+()\\-\\s]{7,25}$/', $phone)) {
        reply(422, ['success'=>false, 'message'=>'Enter a valid contact number.']);
    }
}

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

// Validate clinical dates before starting a database transaction.
foreach (['clinical_history'=>'medical history', 'clinical_diagnoses'=>'diagnosis', 'clinical_labs'=>'laboratory result'] as $key=>$label) {
    foreach ($rows($input[$key] ?? []) as $row) {
        $dateText = trim((string)($row['date'] ?? ''));
        if ($dateText !== '' && !$validDate($dateText)) {
            reply(422, ['success'=>false, 'message'=>'The '.$label.' date is invalid. Please select a date from the calendar.']);
        }
    }
}

try {
    $duplicate = $pdo->prepare('SELECT patient_id FROM patients WHERE hospital_id=? AND patient_id<>? LIMIT 1');
    $duplicate->execute([$hospitalId, $id]);
    if ($duplicate->fetch()) reply(409, ['success'=>false, 'message'=>'That Hospital ID belongs to another patient.']);

    $existing = $pdo->prepare('SELECT patient_id FROM patients WHERE patient_id=? LIMIT 1');
    $existing->execute([$id]);
    if (!$existing->fetch()) reply(404, ['success'=>false, 'message'=>'Patient not found.']);

    $pdo->beginTransaction();

    $update = $pdo->prepare('UPDATE patients SET hospital_id=?, first_name=?, middle_name=?, last_name=?, date_of_birth=?, sex=?, blood_type=?, contact_number=?, address=?, emergency_contact=?, emergency_number=?, ward=?, patient_status=?, updated_at=CURRENT_TIMESTAMP WHERE patient_id=?');
    $update->execute([
        $hospitalId, $firstName, $middleName !== '' ? $middleName : null, $lastName,
        $dateOfBirth !== '' ? $dateOfBirth : null, $sex, $bloodType,
        $contact !== '' ? $contact : null, $address !== '' ? $address : null,
        $emergencyContact !== '' ? $emergencyContact : null,
        $emergencyNumber !== '' ? $emergencyNumber : null,
        $ward !== '' ? $ward : null, $status, $id
    ]);

    // Replace clinical entries with the structured records submitted by the form.
    foreach (['patient_allergies','patient_medications','medical_history','patient_diagnoses','laboratory_results'] as $table) {
        $delete = $pdo->prepare("DELETE FROM {$table} WHERE patient_id=?");
        $delete->execute([$id]);
    }

    foreach ($rows($input['clinical_allergies'] ?? []) as $row) {
        $name = trim((string)($row['allergen'] ?? ''));
        if ($name === '') continue;
        $severity = $row['severity'] ?? 'Unknown';
        if (!in_array($severity, ['Mild','Moderate','Severe','Unknown'], true)) $severity = 'Unknown';
        $stmt = $pdo->prepare('INSERT INTO patient_allergies (patient_id, allergy_name, reaction, severity) VALUES (?, ?, ?, ?)');
        $stmt->execute([$id, mb_substr($name,0,150), trim((string)($row['reaction'] ?? '')) ?: null, $severity]);
    }

    foreach ($rows($input['clinical_medications'] ?? []) as $row) {
        $name = trim((string)($row['name'] ?? ''));
        if ($name === '') continue;
        $stmt = $pdo->prepare('INSERT INTO patient_medications (patient_id, medication_name, dosage, frequency, medication_status) VALUES (?, ?, ?, ?, "Active")');
        $stmt->execute([$id, mb_substr($name,0,150), trim((string)($row['dosage'] ?? '')) ?: null, trim((string)($row['frequency'] ?? '')) ?: null]);
    }

    foreach ($rows($input['clinical_history'] ?? []) as $row) {
        $condition = trim((string)($row['condition'] ?? ''));
        if ($condition === '') continue;
        $stmt = $pdo->prepare('INSERT INTO medical_history (patient_id, condition_name, description, diagnosis_date, recorded_by) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$id, mb_substr($condition,0,200), trim((string)($row['description'] ?? '')) ?: null, $validDate($row['date'] ?? ''), $staffId]);
    }

    foreach ($rows($input['clinical_diagnoses'] ?? []) as $row) {
        $diagnosis = trim((string)($row['diagnosis'] ?? ''));
        if ($diagnosis === '') continue;
        $date = $validDate($row['date'] ?? '');
        $stmt = $pdo->prepare('INSERT INTO patient_diagnoses (patient_id, diagnosis, prognosis, diagnosed_by, diagnosis_date, status) VALUES (?, ?, ?, ?, ?, "Active")');
        $stmt->execute([$id, mb_substr($diagnosis,0,255), trim((string)($row['notes'] ?? '')) ?: null, $staffId, $date ? $date.' 00:00:00' : date('Y-m-d H:i:s')]);
    }

    foreach ($rows($input['clinical_labs'] ?? []) as $row) {
        $test = trim((string)($row['test'] ?? ''));
        if ($test === '') continue;
        $date = $validDate($row['date'] ?? '');
        $stmt = $pdo->prepare('INSERT INTO laboratory_results (patient_id, test_name, result, reference_range, remarks, performed_by, test_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $id, mb_substr($test,0,150), trim((string)($row['result'] ?? '')) ?: null,
            trim((string)($row['reference_range'] ?? '')) ?: null,
            trim((string)($row['remarks'] ?? '')) ?: null, $staffId,
            $date ? $date.' 00:00:00' : null
        ]);
    }

    $patientFullName = trim($firstName . ' ' . $lastName);
    $notificationTitle = 'Patient record updated: ' . $patientFullName;
    $notificationMessage = 'Hospital ID: ' . $hospitalId . '. The patient profile and/or clinical information has been updated. Open the patient record to review the latest information.';
    $notify = $pdo->prepare("
        INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
        SELECT sa.staff_id, ?, ?, ?, 'Patient', 'Medium'
        FROM staff_accounts sa
        INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
        WHERE sa.account_status = 'Active'
          AND sr.role_name IN (
              'Doctor', 'Nurse', 'Medical Technologist', 'Midwife', 'Dentist',
              'Radiologic Technologist', 'Pharmacist', 'Physical Therapist',
              'Respiratory Therapist', 'Nursing Assistant', 'Medical Records Officer'
          )
          AND sa.staff_id <> ?
    ");
    $notify->execute([$id, $notificationTitle, $notificationMessage, $staffId]);

    $log = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
    $log->execute([$staffId, 'Patient Updated', 'Updated patient record ID ' . $id]);

    $pdo->commit();
    reply(200, ['success'=>true, 'message'=>'Patient updated successfully.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('MediQR patient update failed: ' . $e->getMessage());
    reply(500, ['success'=>false, 'message'=>'Unable to update the patient. Temporary diagnostic: ' . $e->getMessage()]);
}
