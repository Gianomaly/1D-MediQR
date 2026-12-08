<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_login();

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
function patient_age(?string $dob): ?int {
    if (!$dob || $dob === '0000-00-00') return null;
    try { return (new DateTime($dob))->diff(new DateTime('today'))->y; }
    catch (Exception $e) { return null; }
}

$staffId = (int)$_SESSION['staff_id'];
$staffStmt = $pdo->prepare("SELECT account_status FROM staff_accounts WHERE staff_id = ? LIMIT 1");
$staffStmt->execute([$staffId]);
$staff = $staffStmt->fetch();

if (!$staff || $staff['account_status'] !== 'Active') {
    $_SESSION = [];
    session_destroy();
    header('Location: /index/index.html?error=1');
    exit;
}

$patientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$patientId || $patientId < 1) {
    http_response_code(400);
    exit('Invalid patient record.');
}

$patientStmt = $pdo->prepare("SELECT * FROM patients WHERE patient_id = ? AND patient_status <> 'Archived' LIMIT 1");
$patientStmt->execute([$patientId]);
$patient = $patientStmt->fetch();

if (!$patient) {
    http_response_code(404);
    exit('Patient record not found or no longer available.');
}

// Record every successful staff access to this patient profile.
$logStmt = $pdo->prepare("INSERT INTO access_logs (staff_id, patient_id, action, access_status, access_time, ip_address) VALUES (?, ?, 'Viewed patient profile', 'Success', NOW(), ?)");
$logStmt->execute([$staffId, $patientId, substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45)]);

$clinical = [];
$queries = [
    'allergies' => "SELECT allergy_name AS item, reaction, severity, recorded_at AS item_date FROM patient_allergies WHERE patient_id = ? ORDER BY recorded_at DESC, allergy_id DESC",
    'medications' => "SELECT medication_name AS item, dosage, frequency, medication_status AS status, start_date AS item_date FROM patient_medications WHERE patient_id = ? ORDER BY start_date DESC, medication_id DESC",
    'history' => "SELECT condition_name AS item, description, diagnosis_date AS item_date FROM medical_history WHERE patient_id = ? ORDER BY diagnosis_date DESC, history_id DESC",
    'diagnoses' => "SELECT diagnosis AS item, prognosis AS notes, diagnosis_date AS item_date, status FROM patient_diagnoses WHERE patient_id = ? ORDER BY diagnosis_date DESC, diagnosis_id DESC",
    'labs' => "SELECT test_name AS item, result, reference_range, remarks, test_date AS item_date FROM laboratory_results WHERE patient_id = ? ORDER BY test_date DESC, result_id DESC"
];
foreach ($queries as $key => $sql) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$patientId]);
    $clinical[$key] = $stmt->fetchAll();
}

$fullName = trim(implode(' ', array_filter([$patient['first_name'], $patient['middle_name'], $patient['last_name']], fn($v) => $v !== null && $v !== '')));
$age = patient_age($patient['date_of_birth']);
$statusClass = match ($patient['patient_status']) {
    'Emergency' => 'emergency',
    'Admitted' => 'admitted',
    'Outpatient' => 'outpatient',
    'Discharged' => 'discharged',
    default => 'neutral'
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>MediQR - <?= h($fullName) ?></title>
<link rel="stylesheet" href="patient_profile.css?v=1">
<script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
</head>
<body>
<div class="phone-container">
<div class="screen">
<main class="profile-main">
<header class="topbar">
<a class="back-button" href="../patients/patients.php" aria-label="Back to patients"><i class="fa-solid fa-arrow-left"></i></a>
<div><p class="eyebrow">PATIENT RECORD</p><h1>Patient Profile</h1></div>
<span class="top-icon"><i class="fa-solid fa-hospital-user"></i></span>
</header>

<section class="identity-card">
<div class="identity-avatar"><i class="fa-solid fa-user"></i></div>
<div class="identity-copy">
<h2><?= h($fullName) ?></h2>
<p><?= h($patient['hospital_id']) ?></p>
<span class="status <?= h($statusClass) ?>"><?= h($patient['patient_status']) ?></span>
</div>
</section>

<section class="section-card">
<h3><i class="fa-regular fa-id-card"></i> Identification & Personal Details</h3>
<div class="details-grid">
<div><span>Age</span><strong><?= $age !== null ? (int)$age . ' years old' : 'Not provided' ?></strong></div>
<div><span>Date of Birth</span><strong><?= $patient['date_of_birth'] ? h(date('M j, Y', strtotime($patient['date_of_birth']))) : 'Not provided' ?></strong></div>
<div><span>Sex</span><strong><?= h($patient['sex']) ?></strong></div>
<div><span>Blood Type</span><strong><?= h($patient['blood_type']) ?></strong></div>
<div><span>Contact Number</span><strong><?= h($patient['contact_number'] ?: 'Not provided') ?></strong></div>
<div class="wide"><span>Address</span><strong><?= h($patient['address'] ?: 'Not provided') ?></strong></div>
</div>
</section>

<section class="section-card">
<h3><i class="fa-solid fa-phone"></i> Emergency Contact</h3>
<div class="details-grid">
<div><span>Contact Person</span><strong><?= h($patient['emergency_contact'] ?: 'Not provided') ?></strong></div>
<div><span>Contact Number</span><strong><?= h($patient['emergency_number'] ?: 'Not provided') ?></strong></div>
</div>
</section>

<section class="section-card">
<h3><i class="fa-solid fa-bed-pulse"></i> Admission Details</h3>
<div class="details-grid">
<div><span>Patient Status</span><strong><?= h($patient['patient_status']) ?></strong></div>
<div><span>Ward</span><strong><?= h($patient['ward'] ?: 'Not assigned') ?></strong></div>
<div><span>Record Created</span><strong><?= h(date('M j, Y', strtotime($patient['created_at']))) ?></strong></div>
<div><span>Last Updated</span><strong><?= h(date('M j, Y', strtotime($patient['updated_at']))) ?></strong></div>
</div>
</section>

<?php
$sections = [
'allergies' => ['Allergies', 'fa-triangle-exclamation'],
'medications' => ['Current Medications', 'fa-pills'],
'history' => ['Medical History', 'fa-notes-medical'],
'diagnoses' => ['Diagnoses', 'fa-stethoscope'],
'labs' => ['Laboratory Results', 'fa-flask']
];
foreach ($sections as $key => [$title, $icon]):
?>
<section class="section-card clinical-card">
<h3><i class="fa-solid <?= h($icon) ?>"></i> <?= h($title) ?><span class="count"><?= count($clinical[$key]) ?></span></h3>
<?php if (!$clinical[$key]): ?>
<p class="empty-note">No <?= strtolower(h($title)) ?> recorded.</p>
<?php else: ?>
<div class="clinical-list">
<?php foreach ($clinical[$key] as $row): ?>
<article class="clinical-item">
<strong><?= h($row['item'] ?? 'Record') ?></strong>
<?php foreach ($row as $field => $value):
if ($field === 'item' || $value === null || $value === '') continue;
$label = ucwords(str_replace('_', ' ', $field));
if (str_ends_with($field, '_date') && $value) $value = date('M j, Y', strtotime($value));
?>
<p><span><?= h($label) ?>:</span> <?= h($value) ?></p>
<?php endforeach; ?>
</article>
<?php endforeach; ?>
</div>
<?php endif; ?>
</section>
<?php endforeach; ?>

<p class="privacy-note"><i class="fa-solid fa-shield-halved"></i> Access to this record is logged.</p>
</main>
<nav class="bottom-nav" aria-label="Bottom Navigation">
<a href="../dashboard/dashboard.php" class="nav-item"><i class="fa-solid fa-house nav-icon"></i><span class="nav-text">Home</span></a>
<a href="../patients/patients.php" class="nav-item active"><i class="fa-solid fa-users nav-icon"></i><span class="nav-text">Patients</span></a>
<a href="../qr_scanner/qr_scanner.html" class="nav-item scan-tab"><div class="scan-btn-wrapper"><i class="fa-solid fa-expand scan-icon"></i></div><span class="nav-text">Scan</span></a>
<a href="../alerts/alerts.html" class="nav-item"><i class="fa-solid fa-bell nav-icon"></i><span class="nav-text">Alerts</span></a>
<a href="../staff_profile/staff_profile.html" class="nav-item"><i class="fa-solid fa-user nav-icon"></i><span class="nav-text">Profile</span></a>
</nav>
</div>
</div>
</body>
</html>