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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405, ['success'=>false,'message'=>'Method not allowed.']);
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) respond(403, ['success'=>false,'message'=>'Your session expired. Refresh the page and try again.']);
$input = json_decode(file_get_contents('php://input'), true);
$id = filter_var($input['patient_id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) respond(422, ['success'=>false,'message'=>'Invalid patient ID.']);
try {
    $check = $pdo->prepare('SELECT patient_id, patient_status FROM patients WHERE patient_id = ? LIMIT 1');
    $check->execute([$id]);
    $patient = $check->fetch(PDO::FETCH_ASSOC);
    if (!$patient) respond(404, ['success'=>false,'message'=>'Patient record not found.']);
    if ($patient['patient_status'] === 'Archived') respond(409, ['success'=>false,'message'=>'This patient is already archived.']);
    $stmt = $pdo->prepare("UPDATE patients SET patient_status = 'Archived', updated_at = CURRENT_TIMESTAMP WHERE patient_id = ?");
    $stmt->execute([$id]);
    $log = $pdo->prepare('INSERT INTO activity_logs (staff_id, activity_type, description) VALUES (?, ?, ?)');
    $log->execute([(int)$_SESSION['staff_id'], 'Patient Archived', 'Archived patient record ID ' . $id]);
    respond(200, ['success'=>true,'message'=>'Patient archived.']);
} catch (PDOException $e) {
    error_log('MediQR patient archive failed: ' . $e->getMessage());
    respond(500, ['success'=>false,'message'=>'Unable to archive this patient. Please try again.']);
}
