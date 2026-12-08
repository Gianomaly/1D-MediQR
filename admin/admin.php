<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

$notificationCountQuery = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE staff_id = ? AND is_read = 0');
$notificationCountQuery->execute([(int) $_SESSION['staff_id']]);
$adminUnreadCount = (int) $notificationCountQuery->fetchColumn();

$activitySummary = ['total' => 0, 'today' => 0, 'recent' => []];
try {
    $activitySummary['total'] = (int)$pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();
    $todayQuery = $pdo->prepare('SELECT COUNT(*) FROM activity_logs WHERE created_at >= CURDATE() AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)');
    $todayQuery->execute();
    $activitySummary['today'] = (int)$todayQuery->fetchColumn();
    $recentQuery = $pdo->query("
        SELECT al.activity_type, al.description, al.created_at,
               sa.username, sd.first_name, sd.middle_name, sd.last_name
        FROM activity_logs al
        LEFT JOIN staff_accounts sa ON sa.staff_id = al.staff_id
        LEFT JOIN staff_details sd ON sd.staff_id = al.staff_id
        ORDER BY al.created_at DESC, al.activity_id DESC
        LIMIT 5
    ");
    $activitySummary['recent'] = $recentQuery->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('MediQR admin activity summary error: ' . $e->getMessage());
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
    <title>MediQR - Admin</title>
    <link rel="stylesheet" href="admin.css?v=clinical1">
    <style>
.admin-overview{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:24px}
.admin-overview-card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:17px 19px;display:flex;align-items:center;gap:14px;min-width:0}
.admin-overview-icon{width:42px;height:42px;border-radius:12px;background:#eff6ff;color:#2563eb;display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0}
.admin-overview-card span{display:block;color:#6b7280;font-size:11px;font-weight:600;margin-bottom:4px}
.admin-overview-card strong{display:block;color:#172b4d;font-size:23px;line-height:1.1}
.admin-recent-activity{background:#fff;border:1px solid #e5e7eb;border-radius:14px;margin-bottom:26px;overflow:hidden}
.admin-recent-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 19px;border-bottom:1px solid #eef0f3}
.admin-recent-head h2{font-size:14px;color:#172b4d}
.admin-recent-head a{font-size:12px;font-weight:700;color:#2563eb;text-decoration:none}
.admin-recent-list{display:flex;flex-direction:column}
.admin-recent-item{display:flex;align-items:flex-start;gap:12px;padding:13px 19px;border-bottom:1px solid #f1f3f5}
.admin-recent-item:last-child{border-bottom:0}
.admin-recent-dot{width:8px;height:8px;border-radius:50%;background:#3b82f6;margin-top:5px;flex-shrink:0}
.admin-recent-copy{min-width:0;flex:1}
.admin-recent-copy strong{display:block;font-size:12px;color:#26384a;margin-bottom:3px}
.admin-recent-copy p{font-size:11px;color:#64748b;line-height:1.45;overflow-wrap:anywhere}
.admin-recent-meta{font-size:10px;color:#94a3b8;white-space:nowrap}
.admin-recent-empty{padding:22px;text-align:center;color:#94a3b8;font-size:12px}
@media(max-width:700px){.admin-overview{grid-template-columns:1fr}.admin-recent-item{flex-wrap:wrap}.admin-recent-meta{margin-left:20px}}
</style>
    <style>.admin-notifications-link{position:relative}.admin-notification-badge{margin-left:auto;min-width:21px;height:21px;padding:0 6px;border-radius:20px;background:#dc2626;color:#fff;font-size:11px;font-weight:800;display:inline-flex;align-items:center;justify-content:center}</style>
    <script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
</head>
<body>

<div class="admin-app-container">

    <aside class="sidebar">
        <div class="sidebar-brand">
            <img src="../logo/logo.png" alt="MediQR Logo" class="brand-logo-img">
            <div class="brand-title">
                <h2>MediQR</h2>
                <span>Admin Portal</span>
            </div>
        </div>

        <nav class="sidebar-menu">
            <a href="#patients" class="menu-item" data-view="patients">
                <i class="fa-solid fa-users"></i><span>Patients</span>
            </a>
            <a href="#add" class="menu-item" data-view="add">
                <i class="fa-solid fa-user-plus"></i><span>Add Patient</span>
            </a>
            <a href="notifications.php" class="menu-item admin-notifications-link">
                <i class="fa-solid fa-bell"></i><span>Notifications</span>
                <?php if ($adminUnreadCount > 0): ?><span class="admin-notification-badge"><?= $adminUnreadCount > 99 ? '99+' : $adminUnreadCount ?></span><?php endif; ?>
            </a>
            <a href="staff_management.php" class="menu-item">
                <i class="fa-solid fa-user-shield"></i><span>Staff Management</span>
            </a>
            <a href="activity_logs.php" class="menu-item">
                <i class="fa-solid fa-clock-rotate-left"></i><span>Activity Logs</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="admin-user-profile">
                <div class="admin-avatar"><i class="fa-solid fa-user"></i></div>
                <div class="admin-info">
                    <strong><?= htmlspecialchars($_SESSION['staff_name'] ?: $_SESSION['username'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <span>Administrator</span>
                </div>
            </div>
            <a href="../logout.php" class="logout-btn" title="Log out" aria-label="Log out">
                <i class="fa-solid fa-right-from-bracket"></i>
            </a>
        </div>
    </aside>

    <main class="main-content">
        <div class="workspace">

            <div class="admin-overview" aria-label="Activity overview">
                <div class="admin-overview-card"><div class="admin-overview-icon"><i class="fa-solid fa-chart-line"></i></div><div><span>Total recorded activities</span><strong><?= number_format($activitySummary['total']) ?></strong></div></div>
                <div class="admin-overview-card"><div class="admin-overview-icon"><i class="fa-solid fa-calendar-day"></i></div><div><span>Activities today</span><strong><?= number_format($activitySummary['today']) ?></strong></div></div>
                <div class="admin-overview-card"><div class="admin-overview-icon"><i class="fa-solid fa-bell"></i></div><div><span>Unread notifications</span><strong><?= number_format($adminUnreadCount) ?></strong></div></div>
            </div>
            <div class="admin-recent-activity">
                <div class="admin-recent-head"><h2>Recent System Activity</h2><a href="activity_logs.php">View all activity <i class="fa-solid fa-arrow-right"></i></a></div>
                <div class="admin-recent-list">
                    <?php if (!$activitySummary['recent']): ?>
                        <div class="admin-recent-empty">No system activity has been recorded yet.</div>
                    <?php else: ?>
                        <?php foreach ($activitySummary['recent'] as $activity):
                            $activityActor = trim(($activity['first_name'] ?? '') . ' ' . ($activity['middle_name'] ?? '') . ' ' . ($activity['last_name'] ?? ''));
                            if ($activityActor === '') $activityActor = $activity['username'] ?? 'System';
                        ?>
                            <div class="admin-recent-item">
                                <span class="admin-recent-dot"></span>
                                <div class="admin-recent-copy"><strong><?= htmlspecialchars($activity['activity_type'] ?? 'System activity', ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($activityActor, ENT_QUOTES, 'UTF-8') ?></strong><p><?= htmlspecialchars($activity['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></p></div>
                                <time class="admin-recent-meta"><?= htmlspecialchars($activity['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></time>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ===== Patients list ===== -->
            <section id="view-patients">
                <div class="page-title-row">
                    <div>
                        <h1>Patients</h1>
                        <p>Search and review registered patients</p>
                    </div>
                    <a href="#add" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Add patient</a>
                </div>

                <div class="card-container">
                    <div class="card-header">
                        <div class="search-container">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="searchInput" placeholder="Search by name, ID, or ward...">
                        </div>
                        <div class="search-filter">
                            <i class="fa-solid fa-filter"></i>
                            <select id="statusFilter" aria-label="Filter by status">
                                <option value="">All statuses</option>
                                <option>Outpatient</option>
                                <option>Admitted</option>
                                <option>Emergency</option>
                                <option>Discharged</option>
                                <option>Archived</option>
                            </select>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Patient</th>
                                    <th>Age / Sex</th>
                                    <th>Blood type</th>
                                    <th>Ward</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="patientRows"></tbody>
                        </table>
                        <p class="empty-state" id="emptyState" hidden>No patients match your search.</p>
                    </div>

                    <div class="table-footer" id="tableFooter"></div>
                </div>
            </section>

            <!-- ===== Add patient ===== -->
            <section id="view-add" hidden>
                <div class="page-title-row">
                    <div>
                        <h1>Add Patient</h1>
                        <p>Register a new patient record</p>
                    </div>
                </div>

                <!-- TODO: add_patient.php will receive this form and insert into the patients table -->
                <form id="addPatientForm" class="card-container patient-form" action="add_patient.php" method="post" novalidate>

                    <div class="form-section">
                        <h3 class="section-title">Identification</h3>
                        <div class="form-grid">
                            <div class="field">
                                <label for="hospital_id">Hospital ID <span class="req">*</span></label>
                                <input type="text" id="hospital_id" name="hospital_id" maxlength="50" placeholder="e.g. P-1032" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                        </div>
                        <div class="form-grid cols-3">
                            <div class="field">
                                <label for="first_name">First name <span class="req">*</span></label>
                                <input type="text" id="first_name" name="first_name" maxlength="100" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="middle_name">Middle name</label>
                                <input type="text" id="middle_name" name="middle_name" maxlength="100" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="last_name">Last name <span class="req">*</span></label>
                                <input type="text" id="last_name" name="last_name" maxlength="100" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h3 class="section-title">Personal details</h3>
                        <div class="form-grid cols-3">
                            <div class="field">
                                <label for="date_of_birth">Date of birth</label>
                                <input type="date" id="date_of_birth" name="date_of_birth">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="sex">Sex</label>
                                <select id="sex" name="sex">
                                    <option selected>Unknown</option>
                                    <option>Male</option>
                                    <option>Female</option>
                                    <option>Other</option>
                                </select>
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="blood_type">Blood type</label>
                                <select id="blood_type" name="blood_type">
                                    <option selected>Unknown</option>
                                    <option>A+</option><option>A-</option>
                                    <option>B+</option><option>B-</option>
                                    <option>AB+</option><option>AB-</option>
                                    <option>O+</option><option>O-</option>
                                </select>
                                <span class="field-error"></span>
                            </div>
                        </div>
                        <div class="form-grid">
                            <div class="field">
                                <label for="contact_number">Contact number</label>
                                <input type="tel" id="contact_number" name="contact_number" maxlength="25" placeholder="e.g. 0917 123 4567">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="address">Address</label>
                                <input type="text" id="address" name="address">
                                <span class="field-error"></span>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h3 class="section-title">Emergency contact</h3>
                        <div class="form-grid">
                            <div class="field">
                                <label for="emergency_contact">Contact name</label>
                                <input type="text" id="emergency_contact" name="emergency_contact" maxlength="150" autocomplete="off">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="emergency_number">Contact number</label>
                                <input type="tel" id="emergency_number" name="emergency_number" maxlength="25">
                                <span class="field-error"></span>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h3 class="section-title">Admission</h3>
                        <div class="form-grid">
                            <div class="field">
                                <label for="ward">Ward</label>
                                <input type="text" id="ward" name="ward" maxlength="100" placeholder="e.g. Ward 3A">
                                <span class="field-error"></span>
                            </div>
                            <div class="field">
                                <label for="patient_status">Status</label>
                                <select id="patient_status" name="patient_status">
                                    <option selected>Outpatient</option>
                                    <option>Admitted</option>
                                    <option>Emergency</option>
                                    <option>Discharged</option>
                                    <option>Archived</option>
                                </select>
                                <span class="field-error"></span>
                            </div>
                        </div>
                    </div>


                    <div class="form-section">
                        <h3 class="section-title">Clinical Information</h3>
                        <p class="clinical-intro">Add each item separately. Use the Add button to include more than one record. Dates can be selected from the calendar.</p>
                        <div class="clinical-section" data-clinical-section="allergies"><div class="clinical-section-heading"><h4>Allergies</h4><button type="button" class="add-record" data-add-record>+ Add allergy</button></div><div class="clinical-rows"></div></div>
                        <div class="clinical-section" data-clinical-section="medications"><div class="clinical-section-heading"><h4>Current medications</h4><button type="button" class="add-record" data-add-record>+ Add medication</button></div><div class="clinical-rows"></div></div>
                        <div class="clinical-section" data-clinical-section="history"><div class="clinical-section-heading"><h4>Medical history</h4><button type="button" class="add-record" data-add-record>+ Add condition</button></div><div class="clinical-rows"></div></div>
                        <div class="clinical-section" data-clinical-section="diagnoses"><div class="clinical-section-heading"><h4>Diagnoses</h4><button type="button" class="add-record" data-add-record>+ Add diagnosis</button></div><div class="clinical-rows"></div></div>
                        <div class="clinical-section" data-clinical-section="labs"><div class="clinical-section-heading"><h4>Laboratory results</h4><button type="button" class="add-record" data-add-record>+ Add result</button></div><div class="clinical-rows"></div></div>
                    </div>

                    <div class="form-actions">
                        <a href="#patients" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save patient</button>
                    </div>
                </form>
            </section>

        </div>
    </main>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script src="clinical-fields.js?v=clinical1"></script>
<script>initClinicalFields();</script>
<script src="admin.js?v=clinical1"></script>
</body>
</html>