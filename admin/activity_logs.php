<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

function audit_h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$logs = [];
$totalLogs = 0;
try {
    $countQuery = $pdo->query('SELECT COUNT(*) FROM activity_logs');
    $totalLogs = (int)$countQuery->fetchColumn();

    $query = $pdo->query("
        SELECT al.activity_id, al.staff_id, al.activity_type, al.description, al.created_at,
               sa.username, sa.employee_id,
               sd.first_name, sd.middle_name, sd.last_name
        FROM activity_logs al
        LEFT JOIN staff_accounts sa ON sa.staff_id = al.staff_id
        LEFT JOIN staff_details sd ON sd.staff_id = al.staff_id
        ORDER BY al.created_at DESC, al.activity_id DESC
        LIMIT 200
    ");
    $logs = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('MediQR activity log page error: ' . $e->getMessage());
    $pageError = 'Activity logs could not be loaded. Please try again later.';
}

$unreadQuery = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE staff_id = ? AND is_read = 0');
$unreadQuery->execute([(int)$_SESSION['staff_id']]);
$adminUnreadCount = (int)$unreadQuery->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs | MediQR Admin</title>
    <link rel="stylesheet" href="admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .audit-page{max-width:1400px;margin:0 auto;padding:28px}
        .audit-heading{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:22px}
        .audit-heading h1{font-size:25px;color:#172b4d;margin:0 0 6px}
        .audit-heading p{font-size:13px;color:#64748b;margin:0}
        .audit-count{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:13px 18px;min-width:145px}
        .audit-count span{display:block;color:#64748b;font-size:11px}.audit-count strong{display:block;color:#172b4d;font-size:24px;margin-top:3px}
        .audit-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:13px 15px;margin-bottom:14px}
        .audit-search{width:min(360px,100%);border:1px solid #dbe2ea;border-radius:8px;padding:10px 12px;font-size:13px}
        .audit-table-wrap{background:#fff;border:1px solid #e2e8f0;border-radius:13px;overflow:auto}
        .audit-table{width:100%;border-collapse:collapse;min-width:780px}
        .audit-table th{text-align:left;background:#f8fafc;color:#64748b;font-size:10px;text-transform:uppercase;letter-spacing:.06em;padding:13px 15px;border-bottom:1px solid #e2e8f0}
        .audit-table td{padding:14px 15px;border-bottom:1px solid #eef2f7;vertical-align:top;font-size:12px;color:#334155}
        .audit-table tr:last-child td{border-bottom:0}
        .audit-type{display:inline-block;background:#eff6ff;color:#1d4ed8;border-radius:6px;padding:5px 8px;font-size:10px;font-weight:800}
        .audit-actor strong{display:block;color:#172b4d;font-size:12px}.audit-actor span{display:block;color:#94a3b8;font-size:10px;margin-top:3px}
        .audit-description{max-width:520px;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.5}
        .audit-date{white-space:nowrap;color:#64748b;font-size:11px}
        .audit-empty{text-align:center;padding:48px 20px;color:#64748b;font-size:13px}
        @media(max-width:700px){.audit-page{padding:18px}.audit-heading{flex-direction:column}.audit-toolbar{align-items:stretch;flex-direction:column}.audit-search{width:100%}}
    </style>
</head>
<body>
<div class="admin-layout">
    <aside class="sidebar">
        <div class="sidebar-brand">
            <img src="../logo/logo.png" alt="MediQR Logo" class="brand-logo-img">
            <div class="brand-title"><h2>MediQR</h2><span>Admin Portal</span></div>
        </div>
        <nav class="sidebar-menu">
            <a href="admin.php" class="menu-item"><i class="fa-solid fa-users"></i><span>Patients</span></a>
            <a href="admin.php#add" class="menu-item"><i class="fa-solid fa-user-plus"></i><span>Add Patient</span></a>
            <a href="notifications.php" class="menu-item"><i class="fa-solid fa-bell"></i><span>Notifications</span><?php if($adminUnreadCount>0):?><span class="admin-notification-badge"><?=$adminUnreadCount>99?'99+':$adminUnreadCount?></span><?php endif;?></a>
            <a href="staff_management.php" class="menu-item"><i class="fa-solid fa-user-shield"></i><span>Staff Management</span></a>
            <a href="activity_logs.php" class="menu-item active"><i class="fa-solid fa-clock-rotate-left"></i><span>Activity Logs</span></a>
        </nav>
        <div class="sidebar-footer">
            <div class="admin-user-profile"><div class="admin-avatar"><i class="fa-solid fa-user"></i></div><div><strong><?=audit_h($_SESSION['staff_name'] ?: $_SESSION['username'])?></strong><span>Administrator</span></div></div>
            <a href="../logout.php" class="logout-btn" title="Log out" aria-label="Log out"><i class="fa-solid fa-right-from-bracket"></i></a>
        </div>
    </aside>
    <main class="main-content">
        <section class="audit-page">
            <div class="audit-heading">
                <div><h1>Activity Logs</h1><p>Review recorded actions performed within the MediQR system.</p></div>
                <div class="audit-count"><span>Total recorded activities</span><strong><?=number_format($totalLogs)?></strong></div>
            </div>
            <?php if(!empty($pageError)):?><div class="alert alert-danger"><?=audit_h($pageError)?></div><?php endif;?>
            <div class="audit-toolbar">
                <input type="search" id="auditSearch" class="audit-search" placeholder="Search staff, activity, or description..." aria-label="Search activity logs">
                <span style="font-size:11px;color:#64748b">Showing the latest <?=count($logs)?> records (maximum 200)</span>
            </div>
            <div class="audit-table-wrap">
                <?php if(!$logs):?><div class="audit-empty"><i class="fa-regular fa-folder-open"></i><p>No activity has been recorded yet.</p></div>
                <?php else:?>
                <table class="audit-table">
                    <thead><tr><th>Activity</th><th>Performed by</th><th>Description</th><th>Date &amp; time</th></tr></thead>
                    <tbody id="auditRows">
                    <?php foreach($logs as $log):
                        $fullName=trim(($log['first_name']??'').' '.($log['middle_name']??'').' '.($log['last_name']??''));
                        $actor=$fullName!==''?$fullName:($log['username']??'System');
                        $searchText=strtolower($actor.' '.($log['employee_id']??'').' '.($log['activity_type']??'').' '.($log['description']??''));
                    ?>
                    <tr class="audit-row" data-search="<?=audit_h($searchText)?>">
                        <td><span class="audit-type"><?=audit_h($log['activity_type']??'Activity')?></span></td>
                        <td class="audit-actor"><strong><?=audit_h($actor)?></strong><span><?=audit_h($log['employee_id']??'System / automated')?></span></td>
                        <td><div class="audit-description"><?=audit_h($log['description']??'No description provided.')?></div></td>
                        <td class="audit-date"><?=audit_h($log['created_at']??'')?></td>
                    </tr>
                    <?php endforeach;?>
                    </tbody>
                </table>
                <div class="audit-empty" id="auditNoMatch" hidden>No matching activity logs found.</div>
                <?php endif;?>
            </div>
        </section>
    </main>
</div>
<script>
const auditSearch=document.getElementById('auditSearch');
if(auditSearch){auditSearch.addEventListener('input',()=>{const term=auditSearch.value.trim().toLowerCase();let shown=0;document.querySelectorAll('.audit-row').forEach(row=>{const match=row.dataset.search.includes(term);row.hidden=!match;if(match)shown++;});const empty=document.getElementById('auditNoMatch');if(empty)empty.hidden=shown!==0;});}
</script>
</body>
</html>
