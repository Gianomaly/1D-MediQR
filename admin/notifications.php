<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');

$staffId = (int)$_SESSION['staff_id'];
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf_token'];

$q = $pdo->prepare("SELECT n.notification_id,n.title,n.message,n.category,n.severity,n.is_read,n.created_at,n.patient_id,
 p.hospital_id,p.first_name AS patient_first_name,p.last_name AS patient_last_name
 FROM notifications n LEFT JOIN patients p ON p.patient_id=n.patient_id
 WHERE n.staff_id=? ORDER BY n.created_at DESC,n.notification_id DESC LIMIT 150");
$q->execute([$staffId]); $notifications=$q->fetchAll(PDO::FETCH_ASSOC);
$unread=0; foreach($notifications as $n) if(!(int)$n['is_read']) $unread++;
function nh($v): string { return htmlspecialchars((string)($v??''),ENT_QUOTES,'UTF-8'); }
function ntime(string $date): string { try { $d=new DateTime($date); return $d->format('M j, Y · g:i A'); } catch(Throwable $e){return 'Recently';} }
$icons=['System'=>'fa-gear','Patient'=>'fa-user-injured','Account'=>'fa-user-shield','Other'=>'fa-bell'];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>MediQR | Administrator Notifications</title><link rel="stylesheet" href="admin.css?v=clinical1"><script src="https://kit.fontawesome.com/464eb7faeb.js" crossorigin="anonymous"></script>
<style>
.notifications-page{max-width:1200px!important;gap:20px!important}.notif-header{display:flex;justify-content:space-between;align-items:center;gap:18px}.notif-header h1{font-size:24px;margin-bottom:5px}.notif-header p{font-size:13px;color:#6b7280}.notif-summary{display:flex;gap:12px;flex-wrap:wrap}.notif-stat{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:13px 17px;min-width:145px}.notif-stat span{display:block;color:#6b7280;font-size:11px}.notif-stat strong{font-size:22px;color:#172b4d}.notif-tools{display:flex;align-items:center;justify-content:space-between;gap:12px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:13px 16px}.notif-filters{display:flex;gap:7px;flex-wrap:wrap}.notif-filter{border:1px solid #e2e8f0;background:#f8fafc;color:#475569;border-radius:8px;padding:8px 12px;font-size:12px;font-weight:600;cursor:pointer}.notif-filter.active{background:#eaf2ff;border-color:#bfdbfe;color:#1d4ed8}.notif-mark{border:0;background:#eaf2ff;color:#1d4ed8;border-radius:8px;padding:9px 12px;font-weight:700;font-size:12px;cursor:pointer}.notif-list{display:flex;flex-direction:column;gap:11px}.notif-card{display:flex;gap:14px;background:#fff;border:1px solid #e5eaf0;border-left:4px solid #94a3b8;border-radius:13px;padding:17px;box-shadow:0 2px 7px rgba(15,23,42,.03)}.notif-card.unread{background:#fbfdff;border-color:#dbeafe;border-left-color:#3b82f6}.notif-card[data-severity="Critical"]{border-left-color:#dc2626}.notif-card[data-severity="High"]{border-left-color:#ea580c}.notif-card[data-severity="Medium"]{border-left-color:#2563eb}.notif-card[data-severity="Low"]{border-left-color:#059669}.notif-icon{width:42px;height:42px;flex:0 0 42px;border-radius:12px;background:#eff6ff;color:#2563eb;display:grid;place-items:center}.notif-card[data-severity="Critical"] .notif-icon{background:#fee2e2;color:#b91c1c}.notif-card[data-severity="High"] .notif-icon{background:#ffedd5;color:#c2410c}.notif-body{flex:1;min-width:0}.notif-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}.notif-title{font-size:14px;color:#172b4d;font-weight:700}.notif-tags{display:flex;gap:6px;flex-wrap:wrap;margin:7px 0}.notif-tag{font-size:10px;font-weight:800;border-radius:6px;padding:4px 7px;background:#f1f5f9;color:#475569}.notif-tag.critical{background:#fee2e2;color:#b91c1c}.notif-tag.high{background:#ffedd5;color:#c2410c}.notif-tag.medium{background:#dbeafe;color:#1d4ed8}.notif-tag.low{background:#d1fae5;color:#047857}.notif-message{font-size:13px;color:#475569;line-height:1.55;white-space:normal;overflow-wrap:anywhere}.notif-patient{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}.notif-patient span{font-size:11px;color:#475569;background:#f8fafc;border:1px solid #e2e8f0;border-radius:7px;padding:5px 8px}.notif-time{font-size:11px;color:#94a3b8;margin-top:10px}.notif-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:12px}.notif-actions a{font-size:11px;font-weight:700;color:#2563eb;text-decoration:none}.notif-delete{border:0;background:#fff1f2;color:#be123c;border-radius:7px;padding:7px 9px;font-size:11px;font-weight:700;cursor:pointer}.notif-card[hidden]{display:none!important}.notif-empty{text-align:center;background:#fff;border:1px dashed #cbd5e1;border-radius:14px;padding:55px 20px;color:#64748b}.notif-empty i{font-size:30px;color:#94a3b8;margin-bottom:12px}.notif-empty h3{color:#334155;margin-bottom:6px}.notif-empty p{font-size:12px}.notif-new{font-size:9px;color:#2563eb;font-weight:800}
@media(max-width:700px){.notif-header,.notif-tools{align-items:flex-start;flex-direction:column}.notif-card{padding:13px}.workspace{padding:18px}}
</style></head><body><div class="admin-app-container">
<aside class="sidebar"><div class="sidebar-brand"><img src="../logo/logo.png" alt="MediQR Logo" class="brand-logo-img"><div class="brand-title"><h2>MediQR</h2><span>Admin Portal</span></div></div>
<nav class="sidebar-menu">
<a href="admin.php#patients" class="menu-item"><i class="fa-solid fa-users"></i><span>Patients</span></a>
<a href="admin.php#add" class="menu-item"><i class="fa-solid fa-user-plus"></i><span>Add Patient</span></a>
<a href="notifications.php" class="menu-item active"><i class="fa-solid fa-bell"></i><span>Notifications</span><?php if($unread):?><span class="admin-notification-badge"><?= $unread>99?'99+':$unread ?></span><?php endif;?></a>
<a href="staff_management.php" class="menu-item"><i class="fa-solid fa-user-shield"></i><span>Staff Management</span></a>
<a href="activity_logs.php" class="menu-item"><i class="fa-solid fa-clock-rotate-left"></i><span>Activity Logs</span></a></nav>
<div class="sidebar-footer"><div class="admin-user-profile"><div class="admin-avatar"><i class="fa-solid fa-user"></i></div><div class="admin-info"><strong><?=nh($_SESSION['staff_name']?:$_SESSION['username'])?></strong><span>Administrator</span></div></div><a href="../logout.php" class="logout-btn" title="Log out"><i class="fa-solid fa-right-from-bracket"></i></a></div></aside>
<main class="main-content"><div class="workspace"><section class="notifications-page">
<div class="notif-header"><div><h1>Notifications</h1><p>Review patient updates, staff account activity, and system security alerts.</p></div><div class="notif-summary"><div class="notif-stat"><span>Total notifications</span><strong><?=count($notifications)?></strong></div><div class="notif-stat"><span>Unread notifications</span><strong><?=$unread?></strong></div></div></div>
<div class="notif-tools"><div class="notif-filters" role="group" aria-label="Filter notifications"><button class="notif-filter active" data-filter="All">All</button><button class="notif-filter" data-filter="Unread">Unread</button><button class="notif-filter" data-filter="Patient">Patients</button><button class="notif-filter" data-filter="Account">Accounts</button><button class="notif-filter" data-filter="System">System</button></div>
<?php if($unread):?><form method="post" action="mark_notifications_read.php"><input type="hidden" name="csrf_token" value="<?=nh($csrf)?>"><button class="notif-mark" type="submit"><i class="fa-solid fa-check-double"></i> Mark all as read</button></form><?php endif;?></div>
<div class="notif-list" id="notifList">
<?php foreach($notifications as $n): $cat=$n['category']?:'Other';$sev=$n['severity']?:'Low';$isUnread=!(int)$n['is_read'];$patientName=trim(($n['patient_first_name']??'').' '.($n['patient_last_name']??''));$message=str_replace('\\n',"\n",(string)$n['message']);?>
<article class="notif-card <?=$isUnread?'unread':''?>" data-category="<?=nh($cat)?>" data-unread="<?=$isUnread?'1':'0'?>" data-severity="<?=nh($sev)?>">
<div class="notif-icon"><i class="fa-solid <?=nh($icons[$cat]??'fa-bell')?>"></i></div><div class="notif-body"><div class="notif-top"><h3 class="notif-title"><?=nh($n['title'])?></h3><?php if($isUnread):?><span class="notif-new">● NEW</span><?php endif;?></div>
<div class="notif-tags"><span class="notif-tag"><?=nh($cat)?></span><span class="notif-tag <?=strtolower(nh($sev))?>"><?=strtoupper(nh($sev))?> PRIORITY</span></div>
<p class="notif-message"><?=nl2br(nh($message))?></p>
<?php if($patientName!==''):?><div class="notif-patient"><span><i class="fa-solid fa-user"></i> <?=nh($patientName)?></span><?php if($n['hospital_id']):?><span><i class="fa-solid fa-id-card"></i> Hospital ID: <?=nh($n['hospital_id'])?></span><?php endif;?></div><?php endif;?>
<div class="notif-time"><?=nh(ntime($n['created_at']))?></div><div class="notif-actions"><?php if($n['patient_id']):?><a href="patient_profile.php?id=<?=(int)$n['patient_id']?>">View patient record <i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endif;?>
<form method="post" action="delete_notification.php" onsubmit="return confirm('Delete this notification? This cannot be undone.');"><input type="hidden" name="csrf_token" value="<?=nh($csrf)?>"><input type="hidden" name="notification_id" value="<?=(int)$n['notification_id']?>"><button class="notif-delete" type="submit"><i class="fa-regular fa-trash-can"></i> Delete</button></form></div></div></article>
<?php endforeach;?>
<div class="notif-empty" id="notifEmpty" <?=$notifications?'hidden':''?>><i class="fa-regular fa-bell-slash"></i><h3>No notifications yet</h3><p>New staff, patient, and security updates will appear here.</p></div>
</div></section></div></main></div>
<script>
document.querySelectorAll('.notif-filter').forEach(button=>button.addEventListener('click',()=>{
 document.querySelectorAll('.notif-filter').forEach(b=>b.classList.remove('active'));button.classList.add('active');
 let visible=0;document.querySelectorAll('.notif-card').forEach(card=>{const f=button.dataset.filter;const show=f==='All'||(f==='Unread'&&card.dataset.unread==='1')||card.dataset.category===f;card.hidden=!show;if(show)visible++;});
 document.getElementById('notifEmpty').hidden=visible!==0;
}));
</script></body></html>