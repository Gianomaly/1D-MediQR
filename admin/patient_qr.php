<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid patient ID.');
}

$stmt = $pdo->prepare('SELECT patient_id, hospital_id, first_name, middle_name, last_name, patient_status FROM patients WHERE patient_id = ? LIMIT 1');
$stmt->execute([$id]);
$patient = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$patient) {
    http_response_code(404);
    exit('Patient record not found.');
}
if ($patient['patient_status'] === 'Archived') {
    http_response_code(409);
    exit('Archived patient records cannot receive an active QR code.');
}

try {
    $find = $pdo->prepare("SELECT qr_token FROM patient_qr_codes WHERE patient_id = ? AND qr_status = 'Active' ORDER BY qr_id DESC LIMIT 1");
    $find->execute([$id]);
    $token = $find->fetchColumn();

    if (!$token) {
        $token = bin2hex(random_bytes(32));
        $insert = $pdo->prepare("INSERT INTO patient_qr_codes (patient_id, qr_token, qr_status) VALUES (?, ?, 'Active')");
        $insert->execute([$id, $token]);
        $log = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
        $log->execute([(int)$_SESSION['staff_id'], 'Patient QR Generated', 'Generated QR code for patient record ID ' . $id]);
    }
} catch (PDOException $e) {
    error_log('MediQR QR generation failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to generate the patient QR code.');
}

$name = trim($patient['first_name'] . ' ' . ($patient['middle_name'] ? $patient['middle_name'] . ' ' : '') . $patient['last_name']);

// Record each administrator visit to a patient's QR-code page.
// Audit failure must not prevent the QR code from being displayed.
try {
    $audit = $pdo->prepare("
        INSERT INTO activity_logs (staff_id, activity_type, description, created_at)
        VALUES (?, 'Patient QR Code Viewed', ?, NOW())
    ");
    $audit->execute([
        (int)$_SESSION['staff_id'],
        'Viewed QR code for patient ' . $name . ' (Hospital ID: ' . $patient['hospital_id'] . ').'
    ]);
} catch (Throwable $e) {
    error_log('MediQR patient QR view audit error: ' . $e->getMessage());
}

$payload = 'MEDIQR:' . $token;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient QR Code | MediQR</title>
    <link rel="stylesheet" href="admin.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        body{height:auto!important;min-height:100vh;overflow:auto!important;background:#f4f7fb}
        .qr-page{max-width:760px;margin:45px auto;padding:20px}
        .qr-card{background:#fff;border:1px solid #e5eaf0;border-radius:16px;padding:32px;text-align:center;box-shadow:0 8px 24px rgba(20,40,70,.06)}
        .qr-card h1{color:#172b4d;margin:0 0 8px;font-size:25px}
        .qr-card p{color:#64748b;line-height:1.6;margin:8px 0}
        .qr-holder{display:flex;justify-content:center;margin:24px auto;padding:16px;width:250px;min-height:250px;border:1px solid #e5eaf0;border-radius:14px}
        .qr-holder img,.qr-holder canvas{max-width:100%;height:auto}
        .qr-actions{display:flex;justify-content:center;gap:10px;flex-wrap:wrap;margin-top:24px}
        .qr-btn{border:0;border-radius:8px;padding:11px 16px;font-weight:600;text-decoration:none;cursor:pointer;background:#1769aa;color:#fff}
        .qr-btn.secondary{background:#edf2f7;color:#34495e}
        .note{font-size:12px;color:#8492a6!important}
        @media print{body{background:#fff!important}.qr-page{margin:0 auto}.qr-card{border:0;box-shadow:none}.qr-actions{display:none}}
    </style>
</head>
<body>
<main class="qr-page">
    <section class="qr-card">
        <h1>Patient QR Code</h1>
        <p><strong><?= h($name) ?></strong></p>
        <p>Hospital ID: <strong><?= h($patient['hospital_id']) ?></strong></p>
        <div class="qr-holder"><div id="qrcode"></div></div>
        <p>Scan this code using the MediQR scanner. The code contains a secure random identifier only, not patient details.</p>
        <p class="note">Keep this QR code with the correct patient's identification materials. Do not share it publicly.</p>
        <div class="qr-actions">
            <button class="qr-btn" type="button" onclick="window.print()">Print QR Code</button>
            <a class="qr-btn secondary" href="patient_profile.php?id=<?= (int)$id ?>">Back to Patient Profile</a>
        </div>
    </section>
</main>
<script>
if (typeof QRCode !== 'undefined') {
    new QRCode(document.getElementById('qrcode'), {
        text: <?= json_encode($payload) ?>,
        width: 220,
        height: 220,
        colorDark: '#111827',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.H
    });
} else {
    document.getElementById('qrcode').textContent = 'QR library could not load. Check your internet connection.';
}
</script>
</body>
</html>