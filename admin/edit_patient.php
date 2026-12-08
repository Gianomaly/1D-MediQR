<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
function eh($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) { http_response_code(400); exit('Invalid patient ID.'); }
$stmt=$pdo->prepare('SELECT * FROM patients WHERE patient_id=? LIMIT 1'); $stmt->execute([$id]); $p=$stmt->fetch(PDO::FETCH_ASSOC);
if (!$p) { http_response_code(404); exit('Patient not found.'); }
?>
<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="<?= eh($_SESSION['csrf_token']) ?>"><title>Edit Patient | MediQR</title><link rel="stylesheet" href="admin.css">
<style>
body.patient-profile-page{height:auto;min-height:100vh;overflow-x:hidden;overflow-y:auto}
.edit-wrap{max-width:1000px;margin:auto;padding:30px 22px}.edit-card{background:#fff;padding:26px;border:1px solid #e8edf3;border-radius:14px}
.edit-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:16px 0 25px}
.edit-field label{display:block;font-size:13px;margin-bottom:6px;color:#526579}.edit-field input,.edit-field select{box-sizing:border-box;width:100%;padding:11px;border:1px solid #d8e0e9;border-radius:8px;font:inherit}
.edit-actions{display:flex;justify-content:flex-end;gap:10px}.edit-btn{display:inline-block;padding:11px 16px;border:0;border-radius:8px;text-decoration:none;font-weight:600;cursor:pointer}.primary{background:#1769aa;color:#fff}.secondary{background:#edf2f7;color:#34495e}
#msg{display:none;padding:12px;border-radius:8px;margin-bottom:15px}#msg.error{display:block;background:#fff0f0;color:#a52828}
@media(max-width:650px){.edit-grid{grid-template-columns:1fr}.edit-wrap{padding:18px 12px}.edit-card{padding:17px}}
</style></head><body class="patient-profile-page"><main class="edit-wrap">
<p><a class="edit-btn secondary" href="patient_profile.php?id=<?= (int)$id ?>">← Back to profile</a></p><h1>Edit Patient</h1><p>Update the registered patient information.</p><div id="msg" role="alert"></div>
<form id="editForm" class="edit-card"><input type="hidden" name="patient_id" value="<?= (int)$id ?>">
<h3>Identification</h3><div class="edit-grid">
<div class="edit-field"><label>Hospital ID *</label><input name="hospital_id" maxlength="50" required value="<?= eh($p['hospital_id']) ?>"></div>
<div class="edit-field"><label>First name *</label><input name="first_name" maxlength="100" required value="<?= eh($p['first_name']) ?>"></div>
<div class="edit-field"><label>Middle name</label><input name="middle_name" maxlength="100" value="<?= eh($p['middle_name']) ?>"></div>
<div class="edit-field"><label>Last name *</label><input name="last_name" maxlength="100" required value="<?= eh($p['last_name']) ?>"></div></div>
<h3>Personal Details</h3><div class="edit-grid">
<div class="edit-field"><label>Date of birth</label><input type="date" name="date_of_birth" max="<?= date('Y-m-d') ?>" value="<?= eh($p['date_of_birth']) ?>"></div>
<div class="edit-field"><label>Sex</label><select name="sex"><?php foreach(['Unknown','Male','Female','Other'] as $v): ?><option value="<?= eh($v) ?>" <?= $p['sex']===$v?'selected':'' ?>><?= eh($v) ?></option><?php endforeach; ?></select></div>
<div class="edit-field"><label>Blood type</label><select name="blood_type"><?php foreach(['Unknown','A+','A-','B+','B-','AB+','AB-','O+','O-'] as $v): ?><option value="<?= eh($v) ?>" <?= $p['blood_type']===$v?'selected':'' ?>><?= eh($v) ?></option><?php endforeach; ?></select></div>
<div class="edit-field"><label>Contact number</label><input name="contact_number" maxlength="25" value="<?= eh($p['contact_number']) ?>"></div>
<div class="edit-field" style="grid-column:1/-1"><label>Address</label><input name="address" value="<?= eh($p['address']) ?>"></div></div>
<h3>Emergency Contact</h3><div class="edit-grid">
<div class="edit-field"><label>Contact name</label><input name="emergency_contact" maxlength="150" value="<?= eh($p['emergency_contact']) ?>"></div>
<div class="edit-field"><label>Contact number</label><input name="emergency_number" maxlength="25" value="<?= eh($p['emergency_number']) ?>"></div></div>
<h3>Admission</h3><div class="edit-grid">
<div class="edit-field"><label>Ward</label><input name="ward" maxlength="100" value="<?= eh($p['ward']) ?>"></div>
<div class="edit-field"><label>Status</label><select name="patient_status"><?php foreach(['Outpatient','Admitted','Emergency','Discharged','Archived'] as $v): ?><option value="<?= eh($v) ?>" <?= $p['patient_status']===$v?'selected':'' ?>><?= eh($v) ?></option><?php endforeach; ?></select></div></div>
<div class="edit-actions"><a class="edit-btn secondary" href="patient_profile.php?id=<?= (int)$id ?>">Cancel</a><button class="edit-btn primary" type="submit">Save Changes</button></div></form></main>
<script>
const f=document.getElementById('editForm'),m=document.getElementById('msg');
f.addEventListener('submit',async e=>{e.preventDefault();const b=f.querySelector('button');b.disabled=true;b.textContent='Saving...';m.className='';m.textContent='';
try{const data=Object.fromEntries(new FormData(f).entries());const r=await fetch('update_patient.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify(data)});const out=await r.json();if(!r.ok||!out.success)throw new Error(out.message||'Update failed.');location.href='patient_profile.php?id='+encodeURIComponent(data.patient_id);}
catch(err){m.className='error';m.textContent=err.message;b.disabled=false;b.textContent='Save Changes';}});
</script></body></html>