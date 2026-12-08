<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$patientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$patientId || $patientId < 1) {
    http_response_code(400);
    exit('Invalid patient ID.');
}

try {
    $stmt = $pdo->prepare('SELECT patient_id, hospital_id, first_name, middle_name, last_name, date_of_birth, sex, blood_type, contact_number, address, emergency_contact, emergency_number, ward, patient_status, created_at, updated_at FROM patients WHERE patient_id = ? LIMIT 1');
    $stmt->execute([$patientId]);
    $patient = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('MediQR patient profile failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load this patient record.');
}

if (!$patient) {
    http_response_code(404);
    exit('Patient record not found.');
}

$fullName = trim(implode(' ', array_filter([
    $patient['first_name'],
    $patient['middle_name'],
    $patient['last_name']
], fn($part) => $part !== null && $part !== '')));
$dob = $patient['date_of_birth'] ? date('F j, Y', strtotime($patient['date_of_birth'])) : 'Not provided';
$created = $patient['created_at'] ? date('F j, Y g:i A', strtotime($patient['created_at'])) : 'Not available';
$updated = $patient['updated_at'] ? date('F j, Y g:i A', strtotime($patient['updated_at'])) : 'Not available';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Profile | MediQR Admin</title>
    <link rel="stylesheet" href="admin.css">
    <script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
    <style>
        .profile-workspace{max-width:1100px;margin:0 auto;padding:36px 28px}
        .profile-top{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:24px;flex-wrap:wrap}
        .profile-top h1{margin:0 0 6px;font-size:28px;color:#172b4d}
        .profile-top p{margin:0;color:#718096}
        .profile-actions{display:flex;gap:10px;flex-wrap:wrap}
        .profile-hero{background:#fff;border:1px solid #e8edf3;border-radius:14px;padding:24px;display:flex;align-items:center;gap:18px;margin-bottom:20px;box-shadow:0 4px 16px rgba(20,40,70,.04)}
        .profile-avatar{width:66px;height:66px;border-radius:50%;display:grid;place-items:center;background:#e8f3ff;color:#2463a6;font-size:22px;font-weight:700;flex-shrink:0}
        .profile-hero h2{margin:0 0 6px;color:#172b4d}
        .profile-hero p{margin:0;color:#718096}
        .profile-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
        .profile-card{background:#fff;border:1px solid #e8edf3;border-radius:14px;padding:22px;box-shadow:0 4px 16px rgba(20,40,70,.04)}
        .profile-card h3{margin:0 0 18px;color:#243b53;font-size:16px}
        .profile-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
        .profile-field label{display:block;color:#8291a5;font-size:12px;margin-bottom:6px}
        .profile-field p{margin:0;color:#243b53;font-weight:600;overflow-wrap:anywhere}
        .profile-status{display:inline-block;padding:6px 11px;border-radius:20px;background:#e8f5ee;color:#258052;font-size:12px;font-weight:700}
        .profile-meta{margin-top:18px;color:#8794a6;font-size:12px;line-height:1.8}
        .profile-btn{display:inline-flex;align-items:center;gap:8px;text-decoration:none;border-radius:8px;padding:10px 14px;font-weight:600;font-size:13px}
        .profile-btn.primary{background:#1769aa;color:#fff}.profile-btn.secondary{background:#edf2f7;color:#34495e}
        @media(max-width:700px){.profile-workspace{padding:22px 14px}.profile-grid,.profile-fields{grid-template-columns:1fr}.profile-hero{align-items:flex-start}}
    </style>
</head>
<body class="patient-profile-page">
<div class="profile-workspace">
    <div class="profile-top">
        <div>
            <h1>Patient Profile</h1>
            <p>Review registered patient information</p>
        </div>
        <div class="profile-actions">
            <a class="profile-btn primary" href="edit_patient.php?id=<?= (int)$patient['patient_id'] ?>"><i class="fa-solid fa-pen"></i> Edit Patient</a>
            <?php if ($patient['patient_status'] !== 'Archived'): ?>
            <a class="profile-btn primary" href="patient_qr.php?id=<?= (int)$patient['patient_id'] ?>"><i class="fa-solid fa-qrcode"></i> Generate / Print QR</a>
            <?php endif; ?>
            <a class="profile-btn secondary" href="archive_patient.php?patient_id=<?= (int)$patient['patient_id'] ?>">Archive Patient</a>
            <a class="profile-btn secondary" href="admin.php#patients"><i class="fa-solid fa-arrow-left"></i> Back to patients</a>
            <button class="profile-btn primary" type="button" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
        </div>
    </div>

    <section class="profile-hero">
        <div class="profile-avatar"><?= h(strtoupper(substr($patient['first_name'], 0, 1) . substr($patient['last_name'], 0, 1))) ?></div>
        <div>
            <h2><?= h($fullName) ?></h2>
            <p>Hospital ID: <?= h($patient['hospital_id']) ?></p>
            <p style="margin-top:9px"><span class="profile-status"><?= h($patient['patient_status']) ?></span></p>
        </div>
    </section>

    <div class="profile-grid">
        <section class="profile-card">
            <h3><i class="fa-solid fa-id-card"></i> Identification</h3>
            <div class="profile-fields">
                <div class="profile-field"><label>Hospital ID</label><p><?= h($patient['hospital_id']) ?></p></div>
                <div class="profile-field"><label>Patient Database ID</label><p><?= h($patient['patient_id']) ?></p></div>
                <div class="profile-field"><label>First Name</label><p><?= h($patient['first_name']) ?></p></div>
                <div class="profile-field"><label>Middle Name</label><p><?= h($patient['middle_name'] ?: 'Not provided') ?></p></div>
                <div class="profile-field"><label>Last Name</label><p><?= h($patient['last_name']) ?></p></div>
            </div>
        </section>

        <section class="profile-card">
            <h3><i class="fa-solid fa-user"></i> Personal Details</h3>
            <div class="profile-fields">
                <div class="profile-field"><label>Date of Birth</label><p><?= h($dob) ?></p></div>
                <div class="profile-field"><label>Sex</label><p><?= h($patient['sex']) ?></p></div>
                <div class="profile-field"><label>Blood Type</label><p><?= h($patient['blood_type']) ?></p></div>
                <div class="profile-field"><label>Contact Number</label><p><?= h($patient['contact_number'] ?: 'Not provided') ?></p></div>
                <div class="profile-field" style="grid-column:1/-1"><label>Address</label><p><?= h($patient['address'] ?: 'Not provided') ?></p></div>
            </div>
        </section>

        <section class="profile-card">
            <h3><i class="fa-solid fa-phone"></i> Emergency Contact</h3>
            <div class="profile-fields">
                <div class="profile-field"><label>Contact Name</label><p><?= h($patient['emergency_contact'] ?: 'Not provided') ?></p></div>
                <div class="profile-field"><label>Contact Number</label><p><?= h($patient['emergency_number'] ?: 'Not provided') ?></p></div>
            </div>
        </section>

        <section class="profile-card">
            <h3><i class="fa-solid fa-hospital"></i> Admission Details</h3>
            <div class="profile-fields">
                <div class="profile-field"><label>Ward</label><p><?= h($patient['ward'] ?: 'Not assigned') ?></p></div>
                <div class="profile-field"><label>Patient Status</label><p><?= h($patient['patient_status']) ?></p></div>
            </div>
            <div class="profile-meta">Record created: <?= h($created) ?><br>Last updated: <?= h($updated) ?></div>
        </section>
    </div>
</div>
</body>
</html>
