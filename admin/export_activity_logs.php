<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

$activityFilter = trim((string)($_GET['activity'] ?? ''));
$staffFilter = filter_var($_GET['staff'] ?? '', FILTER_VALIDATE_INT);
$dateFrom = trim((string)($_GET['from'] ?? ''));
$dateTo = trim((string)($_GET['to'] ?? ''));

$isValidDate = static function (string $value): bool {
    if ($value === '') return true;
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};

if (!$isValidDate($dateFrom)) $dateFrom = '';
if (!$isValidDate($dateTo)) $dateTo = '';
if ($staffFilter === false || $staffFilter < 1) $staffFilter = null;

$where = [];
$params = [];

if ($activityFilter !== '') {
    $where[] = 'al.activity_type = ?';
    $params[] = $activityFilter;
}
if ($staffFilter !== null) {
    $where[] = 'al.staff_id = ?';
    $params[] = $staffFilter;
}
if ($dateFrom !== '') {
    $where[] = 'al.created_at >= ?';
    $params[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'al.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $dateTo . ' 00:00:00';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/*
 * Record the export action before generating the CSV.
 * The description stores filter criteria only, never exported log contents.
 */
try {
    $filterSummary = [];
    if ($activityFilter !== '') $filterSummary[] = 'Activity type: ' . mb_substr($activityFilter, 0, 80);
    if ($staffFilter !== null) $filterSummary[] = 'Staff account ID: ' . $staffFilter;
    if ($dateFrom !== '') $filterSummary[] = 'From: ' . $dateFrom;
    if ($dateTo !== '') $filterSummary[] = 'To: ' . $dateTo;

    $description = 'Exported activity logs as CSV.';
    if ($filterSummary) {
        $description .= ' Filters: ' . implode('; ', $filterSummary) . '.';
    } else {
        $description .= ' No filters applied.';
    }

    $audit = $pdo->prepare("
        INSERT INTO activity_logs (staff_id, activity_type, description, created_at)
        VALUES (?, 'Activity Logs Exported', ?, NOW())
    ");
    $audit->execute([
        (int)($_SESSION['staff_id'] ?? 0),
        $description
    ]);
} catch (Throwable $e) {
    error_log('MediQR activity export audit error: ' . $e->getMessage());
}

try {
    $query = $pdo->prepare("
        SELECT al.activity_id, al.staff_id, al.activity_type, al.description, al.created_at,
               sa.username, sa.employee_id,
               sd.first_name, sd.middle_name, sd.last_name
        FROM activity_logs al
        LEFT JOIN staff_accounts sa ON sa.staff_id = al.staff_id
        LEFT JOIN staff_details sd ON sd.staff_id = al.staff_id
        {$whereSql}
        ORDER BY al.created_at DESC, al.activity_id DESC
    ");
    $query->execute($params);
} catch (PDOException $e) {
    error_log('MediQR activity log export error: ' . $e->getMessage());
    http_response_code(500);
    exit('The activity log export could not be generated.');
}

$filename = 'mediqr-activity-logs-' . date('Y-m-d-His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$output = fopen('php://output', 'w');
if ($output === false) {
    http_response_code(500);
    exit('Unable to create CSV output.');
}

// UTF-8 BOM helps spreadsheet applications display Filipino and other Unicode text correctly.
fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, [
    'Activity ID',
    'Staff Account ID',
    'Staff Name',
    'Employee ID',
    'Username',
    'Activity Type',
    'Description',
    'Date and Time'
]);

$safeCsvValue = static function ($value): string {
    $value = (string)($value ?? '');
    // Prevent spreadsheet formula execution when opening exported text in Excel.
    if ($value !== '' && preg_match('/^[\\s]*[=+@\\-]/u', $value)) {
        return "'" . $value;
    }
    return $value;
};

while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
    $fullName = trim(implode(' ', array_filter([
        $row['first_name'] ?? '',
        $row['middle_name'] ?? '',
        $row['last_name'] ?? ''
    ], static fn($part) => trim((string)$part) !== '')));

    fputcsv($output, [
        $safeCsvValue($row['activity_id']),
        $safeCsvValue($row['staff_id']),
        $safeCsvValue($fullName !== '' ? $fullName : ($row['username'] ?? 'System')),
        $safeCsvValue($row['employee_id']),
        $safeCsvValue($row['username']),
        $safeCsvValue($row['activity_type']),
        $safeCsvValue($row['description']),
        $safeCsvValue($row['created_at'] !== null ? date('M j, Y, g:i A', strtotime($row['created_at'])) : '')
    ]);
}

fclose($output);
exit;
