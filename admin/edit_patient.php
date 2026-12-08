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

$clinical = [];
$clinicalTables = [
    'allergies' => 'SELECT allergy_name, reaction, severity FROM patient_allergies WHERE patient_id=? ORDER BY 1',
    'medications' => 'SELECT medication_name, dosage, frequency FROM patient_medications WHERE patient_id=? ORDER BY 1',
    'history' => 'SELECT condition_name, description, diagnosis_date FROM medical_history WHERE patient_id=? ORDER BY 1',
    'diagnoses' => 'SELECT diagnosis, prognosis, diagnosis_date FROM patient_diagnoses WHERE patient_id=? ORDER BY 1',
    'labs' => 'SELECT test_name, result, reference_range, remarks, test_date FROM laboratory_results WHERE patient_id=? ORDER BY 1'
];
foreach ($clinicalTables as $key => $sql) {
    $q = $pdo->prepare($sql);
    $q->execute([$id]);
    $clinical[$key] = $q->fetchAll(PDO::FETCH_ASSOC);
}
$clinicalForForm = [
    'allergies' => array_map(static fn($r) => ['allergen'=>$r['allergy_name'],'reaction'=>$r['reaction'],'severity'=>$r['severity']], $clinical['allergies']),
    'medications' => array_map(static fn($r) => ['name'=>$r['medication_name'],'dosage'=>$r['dosage'],'frequency'=>$r['frequency']], $clinical['medications']),
    'history' => array_map(static fn($r) => ['condition'=>$r['condition_name'],'description'=>$r['description'],'date'=>$r['diagnosis_date'] ? substr((string)$r['diagnosis_date'],0,10) : ''], $clinical['history']),
    'diagnoses' => array_map(static fn($r) => ['diagnosis'=>$r['diagnosis'],'notes'=>$r['prognosis'],'date'=>$r['diagnosis_date'] ? substr((string)$r['diagnosis_date'],0,10) : ''], $clinical['diagnoses']),
    'labs' => array_map(static fn($r) => ['test'=>$r['test_name'],'result'=>$r['result'],'reference_range'=>$r['reference_range'],'remarks'=>$r['remarks'],'date'=>$r['test_date'] ? substr((string)$r['test_date'],0,10) : ''], $clinical['labs'])
];
$toLines = static function(array $rows, array $fields): string {
    $lines = [];
    foreach ($rows as $row) {
        $values = [];
        foreach ($fields as $field) {
            $value = $row[$field] ?? '';
            if (in_array($field, ['diagnosis_date','test_date'], true) && $value) $value = substr((string)$value, 0, 10);
            $values[] = str_replace(["\\r","\\n","|"], [' ',' ','/'], (string)$value);
        }
        $lines[] = implode(' | ', $values);
    }
    return implode("\\n", $lines);
};
?>
<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="<?= eh($_SESSION['csrf_token']) ?>"><title>Edit Patient | MediQR</title><link rel="stylesheet" href="admin.css?v=clinical1">
<style>
body.patient-profile-page{height:auto;min-height:100vh;overflow-x:hidden;overflow-y:auto}
.edit-wrap{max-width:1000px;margin:auto;padding:30px 22px}.edit-card{background:#fff;padding:26px;border:1px solid #e8edf3;border-radius:14px}
.edit-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:16px 0 25px}
.edit-field label{display:block;font-size:13px;margin-bottom:6px;color:#526579}.edit-field input,.edit-field select{box-sizing:border-box;width:100%;padding:11px;border:1px solid #d8e0e9;border-radius:8px;font:inherit}
.edit-field textarea{box-sizing:border-box;width:100%;min-height:100px;padding:11px;border:1px solid #d8e0e9;border-radius:8px;font:inherit;resize:vertical}
.clinical-help{font-size:12px;color:#718096;margin:-8px 0 14px;line-height:1.5}
.clinical-section{background:#f8fafc;border:1px solid #e5eaf0;border-radius:12px;padding:16px;margin:12px 0}
.clinical-section-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}
.clinical-section-heading h4{font-size:14px;color:#26384a}
.add-record,.remove-record{border:0;border-radius:8px;padding:8px 11px;font-weight:600;cursor:pointer;font-size:12px}
.add-record{background:#e7f1ff;color:#1769aa}
.clinical-record-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr)) auto;gap:10px;align-items:end;background:#fff;border:1px solid #e4eaf0;border-radius:10px;padding:12px;margin-top:9px}
.clinical-input{display:flex;flex-direction:column;gap:5px;min-width:0}
.clinical-input span{font-size:11px;font-weight:600;color:#64748b}
.clinical-input input,.clinical-input select{width:100%;min-width:0;padding:9px 10px;border:1px solid #d8e0e9;border-radius:8px;background:#fff;font:inherit;font-size:13px}
.remove-record{background:#fff0f0;color:#b42318}
@media(max-width:800px){.clinical-record-row{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){.clinical-record-row{grid-template-columns:1fr}.clinical-section-heading{align-items:flex-start;flex-direction:column}}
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

<h3>Clinical Information</h3>
<p class="clinical-help">Add each item separately. Use the Add button to include more records. Select dates using the calendar. Remove a record with its Remove button.</p>
<div class="clinical-section" data-clinical-section="allergies"><div class="clinical-section-heading"><h4>Allergies</h4><button type="button" class="add-record" data-add-record>+ Add allergy</button></div><div class="clinical-rows"></div></div>
<div class="clinical-section" data-clinical-section="medications"><div class="clinical-section-heading"><h4>Current medications</h4><button type="button" class="add-record" data-add-record>+ Add medication</button></div><div class="clinical-rows"></div></div>
<div class="clinical-section" data-clinical-section="history"><div class="clinical-section-heading"><h4>Medical history</h4><button type="button" class="add-record" data-add-record>+ Add condition</button></div><div class="clinical-rows"></div></div>
<div class="clinical-section" data-clinical-section="diagnoses"><div class="clinical-section-heading"><h4>Diagnoses</h4><button type="button" class="add-record" data-add-record>+ Add diagnosis</button></div><div class="clinical-rows"></div></div>
<div class="clinical-section" data-clinical-section="labs"><div class="clinical-section-heading"><h4>Laboratory results</h4><button type="button" class="add-record" data-add-record>+ Add result</button></div><div class="clinical-rows"></div></div>
<div class="edit-actions"><a class="edit-btn secondary" href="patient_profile.php?id=<?= (int)$id ?>">Cancel</a><button class="edit-btn primary" type="submit">Save Changes</button></div></form></main>
<script src="clinical-fields.js?v=clinical1"></script>
<script>
const initialClinical = <?= json_encode($clinicalForForm, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;
initClinicalFields(document, initialClinical);
const f=document.getElementById('editForm'),m=document.getElementById('msg');
f.addEventListener('submit',async e=>{e.preventDefault();const b=f.querySelector('button');b.disabled=true;b.textContent='Saving...';m.className='';m.textContent='';
try{const data=Object.assign(Object.fromEntries(new FormData(f).entries()), window.collectClinicalData());const r=await fetch('update_patient.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify(data)});const out=await r.json();if(!r.ok||!out.success)throw new Error(out.message||'Update failed.');location.href='patient_profile.php?id='+encodeURIComponent(data.patient_id);}
catch(err){m.className='error';m.textContent=err.message;b.disabled=false;b.textContent='Save Changes';}});
</script></body></html>