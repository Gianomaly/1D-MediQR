<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_login();

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$staffId = (int)$_SESSION['staff_id'];
$staffStmt = $pdo->prepare(
    "SELECT sa.username, sa.employee_id, sa.account_status, sa.last_login,
            sr.role_name, sd.first_name, sd.middle_name, sd.last_name,
            sd.position, sd.department_id
     FROM staff_accounts sa
     INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
     LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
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

$staffName = trim(implode(' ', array_filter([
    $staff['first_name'] ?? '',
    $staff['middle_name'] ?? '',
    $staff['last_name'] ?? ''
])));
if ($staffName === '') $staffName = $staff['username'];
$firstName = trim((string)($staff['first_name'] ?? ''));
if ($firstName === '') $firstName = $staff['username'];
$initials = strtoupper(substr((string)($staff['first_name'] ?: $staff['username']), 0, 1) . substr((string)($staff['last_name'] ?? ''), 0, 1));
$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning,' : ($hour < 18 ? 'Good afternoon,' : 'Good evening,');

$patientsStmt = $pdo->query(
    "SELECT patient_id, hospital_id, first_name, middle_name, last_name,
            ward, patient_status, created_at
     FROM patients
     WHERE patient_status <> 'Archived'
     ORDER BY created_at DESC, patient_id DESC
     LIMIT 3"
);
$recentPatients = $patientsStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MediQR - Home</title>
    <link rel="stylesheet" href="dashboard.css?v=responsive2">
    <script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
</head>
<body>
<div class="phone-container">
    <div class="screen">
        <main class="dashboard-main">
            <header class="app-header">
                <div class="greeting-group">
                    <p class="subtext"><?= h($greeting) ?></p>
                    <h1 class="username"><?= h($firstName) ?> 👋</h1>
                    <p class="prompt"><?= h($staff['role_name']) ?> dashboard</p>
                </div>
                <div class="actions-group">
                    <a href="../staff_profile/staff_profile.php" class="profile-link" aria-label="Open profile">
                        <span class="profile-btn"><?= h($initials ?: 'U') ?></span>
                    </a>
                </div>
            </header>

            <div class="promo-card">
                <div class="card-content">
                    <span class="badge">PATIENT ACCESS</span>
                    <h2 class="card-title">Scan Patient QR</h2>
                    <p class="card-description">Quickly access an authorized patient's medical information.</p>
                    <a class="scan-link" href="../qr_scanner/qr_scanner.html">
                        <span class="scan-button">
                            <img src="qr scanner.png" alt="" class="btn-icon">
                            <span class="scan-button-text">Scan QR Code</span>
                        </span>
                    </a>
                </div>
                <div class="card-image-wrapper">
                    <img src="dashboard qr logo.png" alt="QR scan illustration" class="qr-graphic">
                </div>
            </div>

            <section class="quick-actions-section">
                <h2 class="section-title">QUICK ACTIONS</h2>
                <div class="cards-grid">
                    <a href="../patients/patients.php" class="action-card card-blue">
                        <span id="search-icon" class="card-icon"><i class="fa fa-search" aria-hidden="true"></i></span>
                        <h3 class="card-heading">Patients</h3>
                        <p class="card-subtext">Browse patient records</p>
                    </a>
                    <a href="../qr_scanner/qr_scanner.html" class="action-card card-green">
                        <span id="recent-icon" class="card-icon"><i class="fa fa-qrcode" aria-hidden="true"></i></span>
                        <h3 class="card-heading">QR Scanner</h3>
                        <p class="card-subtext">Scan patient bracelet</p>
                    </a>
                    <a href="../staff_profile/staff_profile.php" class="action-card card-purple">
                        <span id="alerts-icon" class="card-icon"><i class="fa fa-user" aria-hidden="true"></i></span>
                        <h3 class="card-heading">My Profile</h3>
                        <p class="card-subtext">View staff account</p>
                    </a>
                </div>
            </section>

            <section class="recent-patients-section">
                <div class="section-header">
                    <h2 class="section-title">RECENTLY ADDED PATIENTS</h2>
                    <a href="../patients/patients.php" class="view-all-link">View all</a>
                </div>
                <div class="patient-list">
                    <?php if (!$recentPatients): ?>
                        <div class="empty-patients">
                            <i class="fa-regular fa-folder-open"></i>
                            <p>No patient records have been added yet.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentPatients as $index => $patient):
                            $name = trim(implode(' ', array_filter([
                                $patient['first_name'], $patient['middle_name'], $patient['last_name']
                            ], fn($part) => $part !== null && $part !== '')));
                            $patientInitials = strtoupper(substr($patient['first_name'], 0, 1) . substr($patient['last_name'], 0, 1));
                            $avatarClass = ['avatar-blue', 'avatar-green', 'avatar-purple'][$index % 3];
                            $added = $patient['created_at'] ? date('M j', strtotime($patient['created_at'])) : '';
                        ?>
                        <a href="../patient_profile/patient_profile.php?id=<?= (int)$patient['patient_id'] ?>" class="patient-card">
                            <div class="avatar <?= h($avatarClass) ?>"><?= h($patientInitials) ?></div>
                            <div class="patient-info">
                                <h3 class="patient-name"><?= h($name) ?></h3>
                                <p class="patient-details">ID: <?= h($patient['hospital_id']) ?> <span class="dot">•</span> <?= h($patient['ward'] ?: 'Ward not assigned') ?></p>
                            </div>
                            <div class="patient-meta">
                                <span class="time-stamp"><?= h($patient['patient_status']) ?></span>
                                <span class="arrow-icon">›</span>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
        </main>

        <nav class="bottom-nav" aria-label="Bottom Navigation">
            <a href="dashboard.php" class="nav-item active"><i class="fa-solid fa-house nav-icon"></i><span class="nav-text">Home</span></a>
            <a href="../patients/patients.php" class="nav-item"><i class="fa-solid fa-users nav-icon"></i><span class="nav-text">Patients</span></a>
            <a href="../qr_scanner/qr_scanner.html" class="nav-item scan-tab"><div class="scan-btn-wrapper"><i class="fa-solid fa-expand scan-icon"></i></div><span class="nav-text">Scan</span></a>
            <a href="../alerts/alerts.html" class="nav-item"><i class="fa-solid fa-bell nav-icon"></i><span class="nav-text">Alerts</span></a>
            <a href="../staff_profile/staff_profile.php" class="nav-item"><i class="fa-solid fa-user nav-icon"></i><span class="nav-text">Profile</span></a>
        </nav>
    </div>
</div>
</body>
</html>
