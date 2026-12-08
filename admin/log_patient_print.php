<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$token = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !is_string($token) ||
    !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid request token.']);
    exit;
}

$patientId = filter_var($_POST['patient_id'] ?? null, FILTER_VALIDATE_INT);
if (!$patientId || $patientId < 1) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid patient ID.']);
    exit;
}

try {
    $patientQuery = $pdo->prepare("
        SELECT hospital_id, first_name, middle_name, last_name
        FROM patients
        WHERE patient_id = ?
        LIMIT 1
    ");
    $patientQuery->execute([$patientId]);
    $patient = $patientQuery->fetch(PDO::FETCH_ASSOC);

    if (!$patient) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Patient not found.']);
        exit;
    }

    $name = trim(implode(' ', array_filter([
        $patient['first_name'],
        $patient['middle_name'],
        $patient['last_name']
    ], static fn($part) => $part !== null && $part !== '')));

    $description = 'Printed patient profile for ' . $name
        . ' (Hospital ID: ' . $patient['hospital_id'] . ').';

    $audit = $pdo->prepare("
        INSERT INTO activity_logs (staff_id, activity_type, description, created_at)
        VALUES (?, 'Patient Profile Printed', ?, NOW())
    ");
    $audit->execute([(int)$_SESSION['staff_id'], $description]);

    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    error_log('MediQR patient profile print audit error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to record print activity.']);
}
