<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

function audit_h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$logs = [];
$totalLogs = 0;
$pageError = '';
$perPage = 50;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$totalPages = 1;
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

$staffOptions = [];
try {
    $staffOptions = $pdo->query("
        SELECT sa.staff_id, sa.employee_id, sa.username,
               sd.first_name, sd.middle_name, sd.last_name
        FROM staff_accounts sa
        LEFT JOIN staff_details sd ON sd.staff_id = sa.staff_id
        ORDER BY sd.first_name, sd.last_name, sa.username
    ")->fetchAll(PDO::FETCH_ASSOC);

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

    $count = $pdo->prepare("SELECT COUNT(*) FROM activity_logs al {$whereSql}");
    $count->execute($params);
    $totalLogs = (int)$count->fetchColumn();
    $totalPages = max(1, (int)ceil($totalLogs / $perPage));
    $currentPage = min($currentPage, $totalPages);
    $offset = ($currentPage - 1) * $perPage;

    $query = $pdo->prepare("
        SELECT al.activity_id, al.staff_id, al.activity_type, al.description, al.created_at,
               sa.username, sa.employee_id,
               sd.first_name, sd.middle_name, sd.last_name
        FROM activity_logs al
        LEFT JOIN staff_accounts sa ON sa.staff_id = al.staff_id
        LEFT JOIN staff_details sd ON sd.staff_id = al.staff_id
        {$whereSql}
        ORDER BY al.created_at DESC, al.activity_id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $query->execute($params);
    $logs = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('MediQR activity log page error: ' . $e->getMessage());
    $pageError = 'Activity logs could not be loaded. Please try again later.';
}

$unreadQuery = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE staff_id = ? AND is_read = 0');
$unreadQuery->execute([(int)$_SESSION['staff_id']]);
$adminUnreadCount = (int)$unreadQuery->fetchColumn();
$paginationParams = array_filter([
    'activity' => $activityFilter,
    'staff' => $staffFilter,
    'from' => $dateFrom,
    'to' => $dateTo
], static fn($value) => $value !== '' && $value !== null);
$startRecord = $totalLogs > 0 ? (($currentPage - 1) * $perPage) + 1 : 0;
$endRecord = min($currentPage * $perPage, $totalLogs);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>MediQR | Activity Logs</title>
<link rel="stylesheet" href="admin.css?v=clinical1">
<script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
<style>
.admin-app-container{height:100vh;min-height:0;overflow:hidden}
.main-content{min-width:0;min-height:0;height:100vh;overflow:hidden}
.workspace{min-width:0;min-height:0;height:100%;overflow-y:auto;overflow-x:hidden;overscroll-behavior:contain}
.audit-page{width:100%;max-width:1200px!important;gap:20px!important;padding-bottom:32px}
.audit-header{display:flex;justify-content:space-between;align-items:center;gap:18px}
.audit-header h1{font-size:24px;margin-bottom:5px;color:#111827}
.audit-header p{font-size:13px;color:#6b7280}
.audit-stat{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:13px 17px;min-width:160px}
.audit-stat span{display:block;color:#6b7280;font-size:11px}
.audit-stat strong{font-size:22px;color:#172b4d}
.audit-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:13px 16px;flex-wrap:wrap}
.audit-filters{display:flex;align-items:end;gap:10px;flex-wrap:wrap;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px}
.audit-field{display:flex;flex-direction:column;gap:6px;min-width:145px;flex:1}
.audit-field label{font-size:10px;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.04em}
.audit-field select,.audit-field input{width:100%;border:1px solid #dbe2ea;border-radius:8px;padding:9px 10px;background:#fff;color:#334155;font-size:12px}
.audit-filter-btn,.audit-reset-btn{border-radius:8px;padding:10px 14px;font-size:12px;font-weight:700;text-decoration:none;cursor:pointer;border:0;white-space:nowrap}
.audit-filter-btn{background:#174b7a;color:#fff}.audit-reset-btn{background:#eef2f7;color:#475569}

.audit-search{width:min(360px,100%);border:1px solid #dbe2ea;border-radius:8px;padding:10px 12px;font-size:13px;outline:none}
.audit-search:focus{border-color:#93c5fd;box-shadow:0 0 0 3px #dbeafe}
.audit-meta{font-size:11px;color:#6b7280}
.audit-export-btn{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:8px;background:#15803d;color:#fff;text-decoration:none;font-size:12px;font-weight:800;white-space:nowrap}
.audit-export-btn:hover{background:#166534}
.audit-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:13px 16px}
.audit-page-links{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.audit-page-links a,.audit-page-links span{min-width:34px;height:34px;padding:0 10px;display:inline-flex;align-items:center;justify-content:center;border-radius:8px;font-size:12px;font-weight:700;text-decoration:none}
.audit-page-links a{background:#f1f5f9;color:#334155}
.audit-page-links a:hover{background:#dbeafe;color:#1d4ed8}
.audit-page-links .current{background:#174b7a;color:#fff}
.audit-page-links .disabled{background:#f8fafc;color:#cbd5e1}

.audit-table-wrap{background:#fff;border:1px solid #e5e7eb;border-radius:14px;overflow:auto}
.audit-table{width:100%;border-collapse:collapse;min-width:780px}
.audit-table th{text-align:left;background:#f9fafb;color:#6b7280;font-size:10px;text-transform:uppercase;letter-spacing:.05em;padding:13px 15px;border-bottom:1px solid #e5e7eb}
.audit-table td{padding:14px 15px;border-bottom:1px solid #f0f2f5;vertical-align:top;font-size:12px;color:#374151}
.audit-table tbody tr:last-child td{border-bottom:0}
.audit-type{display:inline-block;background:#eff6ff;color:#1d4ed8;border-radius:6px;padding:5px 8px;font-size:10px;font-weight:800}
.audit-actor strong{display:block;color:#111827;font-size:12px}
.audit-actor span{display:block;color:#8a94a3;font-size:10px;margin-top:4px}
.audit-description{max-width:520px;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.5}
.audit-date{white-space:nowrap;color:#64748b;font-size:11px}
.audit-view-btn{border:0;border-radius:7px;padding:8px 10px;background:#eff6ff;color:#1d4ed8;font-size:11px;font-weight:800;cursor:pointer;white-space:nowrap}
.audit-view-btn:hover{background:#dbeafe}
.audit-modal{position:fixed;inset:0;background:rgba(15,23,42,.55);display:none;align-items:center;justify-content:center;padding:20px;z-index:9999}
.audit-modal.open{display:flex}
.audit-modal-card{width:min(560px,100%);max-height:85vh;overflow:auto;background:#fff;border-radius:16px;box-shadow:0 24px 70px rgba(15,23,42,.25)}
.audit-modal-head{display:flex;align-items:center;justify-content:space-between;padding:18px 20px;border-bottom:1px solid #e5e7eb}
.audit-modal-head h2{font-size:17px;color:#172b4d;margin:0}
.audit-modal-close{width:34px;height:34px;border:0;border-radius:8px;background:#f1f5f9;color:#475569;cursor:pointer;font-size:16px}
.audit-modal-body{padding:20px;display:grid;grid-template-columns:1fr 1fr;gap:16px}
.audit-detail{min-width:0}
.audit-detail.full{grid-column:1/-1}
.audit-detail label{display:block;font-size:10px;font-weight:800;letter-spacing:.05em;text-transform:uppercase;color:#94a3b8;margin-bottom:6px}
.audit-detail div{font-size:13px;color:#334155;overflow-wrap:anywhere;line-height:1.5}
.audit-detail .description{white-space:pre-wrap;background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:12px}
.audit-modal-foot{padding:0 20px 18px;color:#94a3b8;font-size:10px}
@media(max-width:520px){.audit-modal-body{grid-template-columns:1fr}.audit-detail.full{grid-column:auto}}

.audit-empty{text-align:center;background:#fff;border:1px dashed #cbd5e1;border-radius:14px;padding:48px 20px;color:#64748b;font-size:13px}
.audit-empty i{font-size:28px;color:#94a3b8;margin-bottom:12px}
.audit-notice{padding:12px 15px;border-radius:10px;background:#eff6ff;color:#1d4ed8;font-size:13px}
.admin-notifications-link{position:relative}
.admin-notification-badge{margin-left:auto;min-width:21px;height:21px;padding:0 6px;border-radius:20px;background:#dc2626;color:#fff;font-size:11px;font-weight:800;display:inline-flex;align-items:center;justify-content:center}
@media(max-width:700px){.audit-header,.audit-toolbar{align-items:flex-start;flex-direction:column}.audit-search{width:100%}.workspace{padding:18px}}
</style>
</head>
<body>
<div class="admin-app-container">
<aside class="sidebar">
    <div class="sidebar-brand">
        <img src="../logo/logo.png" alt="MediQR Logo" class="brand-logo-img">
        <div class="brand-title"><h2>MediQR</h2><span>Admin Portal</span></div>
    </div>
    <nav class="sidebar-menu">
        <a href="admin.php#patients" class="menu-item"><i class="fa-solid fa-users"></i><span>Patients</span></a>
        <a href="admin.php#add" class="menu-item"><i class="fa-solid fa-user-plus"></i><span>Add Patient</span></a>
        <a href="notifications.php" class="menu-item admin-notifications-link"><i class="fa-solid fa-bell"></i><span>Notifications</span><?php if($adminUnreadCount>0):?><span class="admin-notification-badge"><?=$adminUnreadCount>99?'99+':$adminUnreadCount?></span><?php endif;?></a>
        <a href="staff_management.php" class="menu-item"><i class="fa-solid fa-user-shield"></i><span>Staff Management</span></a>
        <a href="activity_logs.php" class="menu-item active"><i class="fa-solid fa-clock-rotate-left"></i><span>Activity Logs</span></a>
    </nav>
    <div class="sidebar-footer">
        <div class="admin-user-profile"><div class="admin-avatar"><i class="fa-solid fa-user"></i></div><div class="admin-info"><strong><?=audit_h($_SESSION['staff_name'] ?: $_SESSION['username'])?></strong><span>Administrator</span></div></div>
        <a href="../logout.php" class="logout-btn" title="Log out" aria-label="Log out"><i class="fa-solid fa-right-from-bracket"></i></a>
    </div>
</aside>
<main class="main-content">
<div class="workspace">
<section class="audit-page">
    <div class="audit-header">
        <div><h1>Activity Logs</h1><p>Review recorded actions performed within the MediQR system.</p></div>
        <div class="audit-stat"><span>Total recorded activities</span><strong><?=number_format($totalLogs)?></strong></div>
    </div>
    <?php if($pageError!==''):?><div class="audit-notice"><?=audit_h($pageError)?></div><?php endif;?>
    <form method="GET" class="audit-filters">
        <div class="audit-field"><label for="activityFilter">Activity type</label><select name="activity" id="activityFilter"><option value="">All activities</option>
            <?php foreach (['User Login','User Logout','User Session Expired','Failed Login','Patient Created','Patient Updated','Patient Archived','Patient Record Access','QR Scan Denied','Staff Registration','Staff Account Approved','Staff Registration Rejected','Staff Role Changed','Staff Account Status Changed','Notification Deleted','Notifications Marked Read','Activity Logs Exported','Patient QR Code Viewed','Patient Profile Viewed','Patient Profile Printed','Staff Profile Updated','Staff Password Changed'] as $type): ?>
                <option value="<?=audit_h($type)?>" <?=$activityFilter===$type?'selected':''?>><?=audit_h($type)?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="audit-field"><label for="staffFilter">Staff member</label><select name="staff" id="staffFilter"><option value="">All staff</option>
            <?php foreach($staffOptions as $option): $optionName=trim(($option['first_name']??'').' '.($option['middle_name']??'').' '.($option['last_name']??'')); if($optionName==='')$optionName=$option['username']; ?>
                <option value="<?=(int)$option['staff_id']?>" <?=(string)$staffFilter===(string)$option['staff_id']?'selected':''?>><?=audit_h($optionName.' · '.($option['employee_id']??''))?></option>
            <?php endforeach; ?>
        </select></div>
        <div class="audit-field"><label for="dateFrom">From date</label><input type="date" name="from" id="dateFrom" value="<?=audit_h($dateFrom)?>"></div>
        <div class="audit-field"><label for="dateTo">To date</label><input type="date" name="to" id="dateTo" value="<?=audit_h($dateTo)?>"></div>
        <button class="audit-filter-btn" type="submit"><i class="fa-solid fa-filter"></i> Apply filters</button>
        <a class="audit-reset-btn" href="activity_logs.php">Reset</a>
    </form>
    <div class="audit-toolbar">
        <input type="search" id="auditSearch" class="audit-search" placeholder="Search displayed records..." aria-label="Search activity logs">
        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap"><span class="audit-meta">Showing <?=number_format($startRecord)?>–<?=number_format($endRecord)?> of <?=number_format($totalLogs)?> matching records</span><a class="audit-export-btn" href="export_activity_logs.php<?= $paginationParams ? '?' . audit_h(http_build_query($paginationParams)) : '' ?>"><i class="fa-solid fa-file-csv"></i> Export CSV</a></div>
    </div>
    <div class="audit-table-wrap">
    <?php if(!$logs):?>
        <div class="audit-empty"><i class="fa-regular fa-folder-open"></i><p>No activity has been recorded yet.</p></div>
    <?php else:?>
        <table class="audit-table">
            <thead><tr><th>Activity</th><th>Performed by</th><th>Description</th><th>Date &amp; time</th><th>Details</th></tr></thead>
            <tbody id="auditRows">
            <?php foreach($logs as $log):
                $fullName=trim(($log['first_name']??'').' '.($log['middle_name']??'').' '.($log['last_name']??''));
                $actor=$fullName!==''?$fullName:($log['username']??'System');
                $searchText=strtolower($actor.' '.($log['employee_id']??'').' '.($log['activity_type']??'').' '.($log['description']??''));
                $username=$log['username']??'Not available';
                $rawCreatedAt=$log['created_at']??'';
                $displayCreatedAt=$rawCreatedAt!=='' ? date('M j, Y, g:i A', strtotime($rawCreatedAt)) : '';
            ?>
                <tr class="audit-row" data-search="<?=audit_h($searchText)?>">
                    <td><span class="audit-type"><?=audit_h($log['activity_type']??'Activity')?></span></td>
                    <td class="audit-actor"><strong><?=audit_h($actor)?></strong><span><?=audit_h($log['employee_id']??'System / automated')?></span></td>
                    <td><div class="audit-description"><?=audit_h($log['description']??'No description provided.')?></div></td>
                    <td class="audit-date"><?=audit_h($displayCreatedAt)?></td>
                    <td><button type="button" class="audit-view-btn" data-id="<?= (int)$log['activity_id'] ?>" data-staff-id="<?= (int)($log['staff_id']??0) ?>" data-activity="<?=audit_h($log['activity_type']??'Activity')?>" data-actor="<?=audit_h($actor)?>" data-employee="<?=audit_h($log['employee_id']??'Not available')?>" data-username="<?=audit_h($username)?>" data-description="<?=audit_h($log['description']??'No description provided.')?>" data-date="<?=audit_h($displayCreatedAt)?>"><i class="fa-regular fa-eye"></i> View</button></td>
                </tr>
            <?php endforeach;?>
            </tbody>
        </table>
        <div class="audit-empty" id="auditNoMatch" hidden>No matching activity logs found.</div>
    <?php endif;?>
    </div>
    <?php if($totalPages > 1): ?>
    <nav class="audit-pagination" aria-label="Activity log pages">
        <span class="audit-meta">Page <?=number_format($currentPage)?> of <?=number_format($totalPages)?></span>
        <div class="audit-page-links">
            <?php if($currentPage > 1): ?>
                <a href="?<?=audit_h(http_build_query($paginationParams + ['page' => 1]))?>" aria-label="First page"><i class="fa-solid fa-angles-left"></i></a>
                <a href="?<?=audit_h(http_build_query($paginationParams + ['page' => $currentPage - 1]))?>" aria-label="Previous page"><i class="fa-solid fa-angle-left"></i></a>
            <?php else: ?>
                <span class="disabled"><i class="fa-solid fa-angles-left"></i></span>
                <span class="disabled"><i class="fa-solid fa-angle-left"></i></span>
            <?php endif; ?>
            <?php
                $windowStart = max(1, $currentPage - 2);
                $windowEnd = min($totalPages, $currentPage + 2);
                for ($pageNumber = $windowStart; $pageNumber <= $windowEnd; $pageNumber++):
            ?>
                <?php if($pageNumber === $currentPage): ?>
                    <span class="current" aria-current="page"><?=$pageNumber?></span>
                <?php else: ?>
                    <a href="?<?=audit_h(http_build_query($paginationParams + ['page' => $pageNumber]))?>"><?=$pageNumber?></a>
                <?php endif; ?>
            <?php endfor; ?>
            <?php if($currentPage < $totalPages): ?>
                <a href="?<?=audit_h(http_build_query($paginationParams + ['page' => $currentPage + 1]))?>" aria-label="Next page"><i class="fa-solid fa-angle-right"></i></a>
                <a href="?<?=audit_h(http_build_query($paginationParams + ['page' => $totalPages]))?>" aria-label="Last page"><i class="fa-solid fa-angles-right"></i></a>
            <?php else: ?>
                <span class="disabled"><i class="fa-solid fa-angle-right"></i></span>
                <span class="disabled"><i class="fa-solid fa-angles-right"></i></span>
            <?php endif; ?>
        </div>
    </nav>
    <?php endif; ?>
</section>
</div>
</main>
</div>
<div class="audit-modal" id="auditDetailModal" role="dialog" aria-modal="true" aria-labelledby="auditModalTitle">
    <div class="audit-modal-card">
        <div class="audit-modal-head"><h2 id="auditModalTitle">Activity Details</h2><button type="button" class="audit-modal-close" id="closeAuditModal" aria-label="Close"><i class="fa-solid fa-xmark"></i></button></div>
        <div class="audit-modal-body">
            <div class="audit-detail"><label>Activity ID</label><div id="detailId"></div></div>
            <div class="audit-detail"><label>Activity type</label><div id="detailActivity"></div></div>
            <div class="audit-detail"><label>Staff member</label><div id="detailActor"></div></div>
            <div class="audit-detail"><label>Employee ID</label><div id="detailEmployee"></div></div>
            <div class="audit-detail"><label>Username</label><div id="detailUsername"></div></div>
            <div class="audit-detail"><label>Staff account ID</label><div id="detailStaffId"></div></div>
            <div class="audit-detail full"><label>Date and time</label><div id="detailDate"></div></div>
            <div class="audit-detail full"><label>Full description</label><div class="description" id="detailDescription"></div></div>
        </div>
        <div class="audit-modal-foot">Audit information is read-only. Activity records cannot be edited from this page.</div>
    </div>
</div>
<script>
const auditModal=document.getElementById('auditDetailModal');
const closeAuditModal=()=>{auditModal?.classList.remove('open');};
document.querySelectorAll('.audit-view-btn').forEach(button=>{
    button.addEventListener('click',()=>{
        const fields={
            detailId:button.dataset.id,
            detailActivity:button.dataset.activity,
            detailActor:button.dataset.actor,
            detailEmployee:button.dataset.employee,
            detailUsername:button.dataset.username,
            detailStaffId:button.dataset.staffId==='0'?'System / not assigned':button.dataset.staffId,
            detailDate:button.dataset.date,
            detailDescription:button.dataset.description
        };
        Object.entries(fields).forEach(([id,value])=>{
            const element=document.getElementById(id);
            if(element) element.textContent=value||'Not available';
        });
        auditModal?.classList.add('open');
        document.getElementById('closeAuditModal')?.focus();
    });
});
document.getElementById('closeAuditModal')?.addEventListener('click',closeAuditModal);
auditModal?.addEventListener('click',event=>{if(event.target===auditModal)closeAuditModal();});
document.addEventListener('keydown',event=>{if(event.key==='Escape')closeAuditModal();});

const auditSearch=document.getElementById('auditSearch');
if(auditSearch){auditSearch.addEventListener('input',()=>{const term=auditSearch.value.trim().toLowerCase();let shown=0;document.querySelectorAll('.audit-row').forEach(row=>{const match=row.dataset.search.includes(term);row.hidden=!match;if(match)shown++;});const empty=document.getElementById('auditNoMatch');if(empty)empty.hidden=shown!==0;});}
</script>
</body>
</html>
