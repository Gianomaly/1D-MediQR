<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_login();

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$staffId = (int)$_SESSION['staff_id'];
$staffStmt = $pdo->prepare(
    "SELECT sa.username, sa.account_status
     FROM staff_accounts sa
     WHERE sa.staff_id = ?
     LIMIT 1"
);
$staffStmt->execute([$staffId]);
$staff = $staffStmt->fetch(PDO::FETCH_ASSOC);

if (!$staff || $staff['account_status'] !== 'Active') {
    $_SESSION = [];
    session_destroy();
    header('Location: /index/index.html?error=1');
    exit;
}

$counts = [
    'All' => 0,
    'Admitted' => 0,
    'Emergency' => 0,
    'Outpatient' => 0,
    'Discharged' => 0
];
$countStmt = $pdo->query(
    "SELECT patient_status, COUNT(*) AS total
     FROM patients
     WHERE patient_status <> 'Archived'
     GROUP BY patient_status"
);
foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $status = $row['patient_status'];
    if (array_key_exists($status, $counts)) {
        $counts[$status] = (int)$row['total'];
        $counts['All'] += (int)$row['total'];
    }
}

$patientsStmt = $pdo->query(
    "SELECT patient_id, hospital_id, first_name, middle_name, last_name,
            date_of_birth, sex, ward, patient_status, created_at
     FROM patients
     WHERE patient_status <> 'Archived'
     ORDER BY
       CASE patient_status
         WHEN 'Emergency' THEN 1
         WHEN 'Admitted' THEN 2
         WHEN 'Outpatient' THEN 3
         WHEN 'Discharged' THEN 4
         ELSE 5
       END,
       created_at DESC,
       patient_id DESC"
);
$patients = $patientsStmt->fetchAll(PDO::FETCH_ASSOC);

function patient_age(?string $dob): ?int {
    if (!$dob || $dob === '0000-00-00') return null;
    try {
        return (new DateTime($dob))->diff(new DateTime('today'))->y;
    } catch (Exception $e) {
        return null;
    }
}

function status_class(string $status): string {
    return match ($status) {
        'Emergency' => 'red',
        'Admitted' => 'orange',
        'Outpatient' => 'green',
        'Discharged' => 'gray',
        default => 'gray'
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MediQR - Patients Directory</title>
    <link rel="stylesheet" href="patients.css?v=63104f9">
    <script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
    <script src="patients.js" defer></script>
</head>
<body>
<div class="phone-container">
    <div class="screen">
        <main class="patients-main">
            <header class="app-header">
                <div class="greeting-group">
                    <p class="subtext">MEDIQR DIRECTORY</p>
                    <h1 class="username">Patients</h1>
                    <p class="prompt">Browse patient records in the hospital database.</p>
                </div>
                <div class="actions-group">
                    <span class="icon-btn" aria-hidden="true"><i class="fa-solid fa-hospital-user"></i></span>
                </div>
            </header>

            <div class="search-container">
                <i class="fa-solid fa-magnifying-glass search-icon"></i>
                <input id="patientSearch" type="search" placeholder="Search by name, ID, or ward..." class="search-input" autocomplete="off">
            </div>

            <div class="filter-container">
                <label for="statusFilter" class="filter-label">
                    <i class="fa-solid fa-filter"></i>
                    Filter by status
                </label>
                <select id="statusFilter" class="status-filter" aria-label="Filter patients by status">
                    <option value="All">All Patients (<?= $counts['All'] ?>)</option>
                    <option value="Admitted">Admitted (<?= $counts['Admitted'] ?>)</option>
                    <option value="Emergency">Emergency (<?= $counts['Emergency'] ?>)</option>
                    <option value="Outpatient">Outpatient (<?= $counts['Outpatient'] ?>)</option>
                    <option value="Discharged">Discharged (<?= $counts['Discharged'] ?>)</option>
                </select>
            </div>

            <div class="patients-list" id="patientsList">
                <?php if (!$patients): ?>
                    <div class="empty-patients">
                        <i class="fa-regular fa-folder-open"></i>
                        <p>No patient records have been added yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($patients as $index => $patient):
                        $name = trim(implode(' ', array_filter([
                            $patient['first_name'], $patient['middle_name'], $patient['last_name']
                        ], fn($part) => $part !== null && $part !== '')));
                        $age = patient_age($patient['date_of_birth']);
                        $status = $patient['patient_status'];
                        $statusClass = status_class($status);
                        $avatarColors = ['blue', 'green', 'purple', 'red'];
                        $avatarColor = $avatarColors[$index % count($avatarColors)];
                        $searchText = strtolower($name . ' ' . $patient['hospital_id'] . ' ' . ($patient['ward'] ?? '') . ' ' . $status);
                    ?>
                    <a
                        href="../patient_profile/patient_profile.php?id=<?= (int)$patient['patient_id'] ?>"
                        class="patient-card"
                        data-status="<?= h($status) ?>"
                        data-search="<?= h($searchText) ?>"
                    >
                        <div class="patient-avatar-box <?= h($avatarColor) ?>">
                            <i class="fa-solid fa-user"></i>
                        </div>
                        <div class="patient-info">
                            <div class="patient-name-row">
                                <h3><?= h($name) ?></h3>
                                <span class="status-badge <?= h($statusClass) ?>"><?= h($status) ?></span>
                            </div>
                            <span class="patient-meta-id">ID: <strong><?= h($patient['hospital_id']) ?></strong></span>
                            <div class="patient-tags-row">
                                <?php if ($age !== null): ?><span>Age <?= (int)$age ?></span> • <?php endif; ?>
                                <span><?= h($patient['sex']) ?></span> •
                                <span><?= h($patient['ward'] ?: 'Ward not assigned') ?></span>
                            </div>
                        </div>
                        <i class="fa-solid fa-chevron-right arrow-icon"></i>
                    </a>
                    <?php endforeach; ?>
                    <div id="noSearchResults" class="empty-patients" hidden>
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <p>No matching patient records found.</p>
                    </div>
                <?php endif; ?>
            </div>
        </main>

        <nav class="bottom-nav" aria-label="Bottom Navigation">
            <a href="../dashboard/dashboard.php" class="nav-item">
                <i class="fa-solid fa-house nav-icon"></i><span class="nav-text">Home</span>
            </a>
            <a href="patients.php" class="nav-item active">
                <i class="fa-solid fa-users nav-icon"></i><span class="nav-text">Patients</span>
            </a>
            <a href="../qr_scanner/qr_scanner.html" class="nav-item scan-tab">
                <div class="scan-btn-wrapper"><i class="fa-solid fa-expand scan-icon"></i></div><span class="nav-text">Scan</span>
            </a>
            <a href="../alerts/alerts.html" class="nav-item badge-item">
                <i class="fa-solid fa-bell nav-icon"></i><span class="nav-text">Alerts</span>
            </a>
            <a href="../staff_profile/staff_profile.html" class="nav-item">
                <i class="fa-solid fa-user nav-icon"></i><span class="nav-text">Profile</span>
            </a>
        </nav>
    </div>
</div>
</body>
</html>
