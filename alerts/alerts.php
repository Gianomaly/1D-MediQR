<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';

require_login();

$staffId = (int) $_SESSION['staff_id'];
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];
$staffQuery = $pdo->prepare("
    SELECT sa.account_status, sd.first_name, sd.last_name
    FROM staff_accounts sa
    LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
    WHERE sa.staff_id = ?
    LIMIT 1
");
$staffQuery->execute([$staffId]);
$staff = $staffQuery->fetch();

if (!$staff || $staff['account_status'] !== 'Active') {
    $_SESSION = [];
    session_destroy();
    header('Location: /index/index.html');
    exit;
}

$firstName = $staff['first_name'] ?: ($_SESSION['username'] ?? 'Staff');
$initial = strtoupper(substr($firstName, 0, 1));

$notificationQuery = $pdo->prepare("
    SELECT n.notification_id, n.title, n.message, n.category, n.severity,
           n.is_read, n.created_at, n.patient_id,
           p.hospital_id, p.first_name AS patient_first_name,
           p.last_name AS patient_last_name
    FROM notifications n
    LEFT JOIN patients p ON p.patient_id = n.patient_id
    WHERE n.staff_id = :staff_id
    ORDER BY n.created_at DESC, n.notification_id DESC
    LIMIT 100
");
$notificationQuery->execute(['staff_id' => $staffId]);
$notifications = $notificationQuery->fetchAll();

$unreadCount = 0;
foreach ($notifications as $notification) {
    if (!(int) $notification['is_read']) {
        $unreadCount++;
    }
}

function e($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function timeAgo(string $date): string {
    try {
        $created = new DateTime($date);
        $now = new DateTime();
        $diff = $now->diff($created);
        if ($diff->y > 0) return $diff->y . ' year' . ($diff->y === 1 ? '' : 's') . ' ago';
        if ($diff->m > 0) return $diff->m . ' month' . ($diff->m === 1 ? '' : 's') . ' ago';
        if ($diff->d > 0) return $diff->d . ' day' . ($diff->d === 1 ? '' : 's') . ' ago';
        if ($diff->h > 0) return $diff->h . ' hour' . ($diff->h === 1 ? '' : 's') . ' ago';
        if ($diff->i > 0) return $diff->i . ' minute' . ($diff->i === 1 ? '' : 's') . ' ago';
        return 'Just now';
    } catch (Throwable $e) {
        return 'Recently';
    }
}

$categoryIcons = [
    'System' => 'fa-gear',
    'Patient' => 'fa-user-injured',
    'Account' => 'fa-user-shield',
    'Other' => 'fa-bell'
];
$severityClasses = [
    'Critical' => 'red',
    'High' => 'orange',
    'Medium' => 'blue',
    'Low' => 'purple'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MediQR - Alerts</title>
    <link rel="stylesheet" href="alerts.css?v=6">
    <script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
</head>
<body>
<div class="phone-container">
    <div class="screen">
        <header class="header-section">
            <div class="header-titles">
                <h1>Alerts</h1>
                <p>Important updates and system alerts</p>
            </div>
            <div class="header-actions">
                <?php if ($unreadCount > 0): ?>
                    <form action="mark_all_read.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <button type="submit" class="mark-read-link">Mark all read</button>
                    </form>
                <?php endif; ?>
                <?php if ($notifications): ?>
                    <form action="clear_all_notifications.php" method="POST"
                          onsubmit="return confirm('Clear all your notifications? This will permanently delete them and cannot be undone.');">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <button type="submit" class="clear-all-btn">
                            <i class="fa-regular fa-trash-can" aria-hidden="true"></i>
                            <span>Clear all</span>
                        </button>
                    </form>
                <?php endif; ?>
                <div class="profile-avatar"><?= e($initial) ?></div>
            </div>
        </header>

        <div class="tabs-container" role="tablist" aria-label="Filter alerts">
            <button class="tab-btn active" type="button" data-filter="All">All</button>
            <button class="tab-btn" type="button" data-filter="Unread">Unread (<?= $unreadCount ?>)</button>
            <button class="tab-btn" type="button" data-filter="System">System</button>
            <button class="tab-btn" type="button" data-filter="Patient">Patients</button>
        </div>

        <main class="alerts-list" id="alertsList">
            <?php if (!$notifications): ?>
                <div class="empty-alerts">
                    <div class="empty-alerts-icon"><i class="fa-regular fa-bell-slash"></i></div>
                    <h3>You're all caught up!</h3>
                    <p>New system and patient updates will appear here.</p>
                </div>
            <?php else: ?>
                <?php foreach ($notifications as $notification):
                    $category = $notification['category'] ?: 'Other';
                    $severity = $notification['severity'] ?: 'Low';
                    $color = $severityClasses[$severity] ?? 'blue';
                    $icon = $categoryIcons[$category] ?? 'fa-bell';
                    $isUnread = !(int) $notification['is_read'];
                    $patientName = trim(($notification['patient_first_name'] ?? '') . ' ' . ($notification['patient_last_name'] ?? ''));
                    $displayMessage = str_replace('\\n', "\n", (string) $notification['message']);
                    $displayMessage = preg_replace('/; (?=[A-Z])/', "\n• ", $displayMessage);
                ?>
                    <article class="alert-card <?= $isUnread ? 'unread' : '' ?> <?= $severity === 'Critical' ? 'critical' : '' ?>"
                             data-category="<?= e($category) ?>"
                             data-unread="<?= $isUnread ? '1' : '0' ?>">
                        <div class="alert-icon-box <?= e($color) ?>">
                            <i class="fa-solid <?= e($icon) ?>"></i>
                        </div>
                        <div class="alert-content">
                            <div class="alert-heading">
                                <div class="alert-title-row">
                                    <h3><?= e($notification['title']) ?></h3>
                                    <?php if ($isUnread): ?><span class="unread-indicator"><span class="unread-dot"></span> NEW</span><?php endif; ?>
                                </div>
                                <div class="alert-labels">
                                    <span class="category-badge category-<?= e(strtolower($category)) ?>"><?= e($category) ?></span>
                                    <span class="severity-badge severity-<?= e(strtolower($severity)) ?>" aria-label="Urgency: <?= e($severity) ?>"><?= e(strtoupper($severity)) ?></span>
                                </div>
                            </div>
                            <p class="alert-desc"><?= nl2br(e($displayMessage)) ?></p>
                            <?php if ($patientName !== ''): ?>
                                <div class="alert-patient-details">
                                    <span class="alert-patient"><i class="fa-solid fa-user"></i> <?= e($patientName) ?></span>
                                    <?php if (!empty($notification['hospital_id'])): ?>
                                        <span class="alert-hospital-id"><i class="fa-solid fa-id-card"></i> Hospital ID: <?= e($notification['hospital_id']) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <div class="alert-footer">
                                <span class="alert-time"><?= e(timeAgo($notification['created_at'])) ?></span>
                                <form class="delete-alert-form" action="delete_notification.php" method="POST" onsubmit="return confirm('Delete this notification? This action cannot be undone.');">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="notification_id" value="<?= (int) $notification['notification_id'] ?>">
                                    <button type="submit" class="delete-alert-btn" aria-label="Delete notification" title="Delete notification">
                                        <i class="fa-regular fa-trash-can"></i><span>Delete</span>
                                    </button>
                                </form>
                            </div>
                            <?php if (!empty($notification['patient_id']) && $patientName !== ''): ?>
                                <a class="alert-patient-link" href="../patient_profile/patient_profile.php?id=<?= (int) $notification['patient_id'] ?>">View patient record</a>
                            <?php endif; ?>
                        </div>
                        <i class="fa-solid fa-chevron-right arrow-icon"></i>
                    </article>
                <?php endforeach; ?>
                <div class="empty-filter" hidden>No alerts match this filter.</div>
            <?php endif; ?>
        </main>

        <nav class="bottom-nav" aria-label="Bottom Navigation">
            <a href="../dashboard/dashboard.php" class="nav-item"><i class="fa-solid fa-house nav-icon"></i><span class="nav-text">Home</span></a>
            <a href="../patients/patients.php" class="nav-item"><i class="fa-solid fa-users nav-icon"></i><span class="nav-text">Patients</span></a>
            <a href="../qr_scanner/qr_scanner.html" class="nav-item scan-tab"><div class="scan-btn-wrapper"><i class="fa-solid fa-expand scan-icon"></i></div><span class="nav-text">Scan</span></a>
            <a href="../alerts/alerts.php" class="nav-item badge-item active"><i class="fa-solid fa-bell nav-icon"></i><span class="nav-text">Alerts</span></a>
            <a href="../staff_profile/staff_profile.php" class="nav-item"><i class="fa-solid fa-user nav-icon"></i><span class="nav-text">Profile</span></a>
        </nav>
    </div>
</div>
<script src="alerts.js?v=3"></script>
</body>
</html>
