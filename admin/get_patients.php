<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $stmt = $pdo->query('SELECT patient_id, hospital_id, first_name, middle_name, last_name, date_of_birth, sex, blood_type, ward, patient_status FROM patients ORDER BY created_at DESC, patient_id DESC');
    echo json_encode(['success' => true, 'patients' => $stmt->fetchAll()]);
} catch (PDOException $e) {
    error_log('MediQR patient list failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to load patient records.']);
}
