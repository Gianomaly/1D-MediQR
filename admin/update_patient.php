<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');
header('Content-Type: application/json; charset=utf-8');
function reply(int $s,array $b):void{http_response_code($s);echo json_encode($b);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST')reply(405,['success'=>false,'message'=>'Method not allowed.']);
$t=$_SERVER['HTTP_X_CSRF_TOKEN']??'';
if(empty($_SESSION['csrf_token'])||!hash_equals($_SESSION['csrf_token'],$t))reply(403,['success'=>false,'message'=>'Session expired. Refresh and try again.']);
$x=json_decode(file_get_contents('php://input'),true);
if(!is_array($x))reply(400,['success'=>false,'message'=>'Invalid form data.']);
$id=filter_var($x['patient_id']??null,FILTER_VALIDATE_INT);
$hid=trim($x['hospital_id']??'');$fn=trim($x['first_name']??'');$mn=trim($x['middle_name']??'');$ln=trim($x['last_name']??'');
$dob=trim($x['date_of_birth']??'');$sex=$x['sex']??'Unknown';$blood=$x['blood_type']??'Unknown';
$contact=trim($x['contact_number']??'');$address=trim($x['address']??'');$ec=trim($x['emergency_contact']??'');$en=trim($x['emergency_number']??'');$ward=trim($x['ward']??'');$status=$x['patient_status']??'Outpatient';
if(!$id||$id<1)reply(422,['success'=>false,'message'=>'Invalid patient ID.']);
if($hid===''||!preg_match('/^[A-Za-z0-9-]{1,50}$/',$hid))reply(422,['success'=>false,'message'=>'Enter a valid Hospital ID.']);
if($fn===''||$ln===''||mb_strlen($fn)>100||mb_strlen($mn)>100||mb_strlen($ln)>100||mb_strlen($ec)>150||mb_strlen($ward)>100)reply(422,['success'=>false,'message'=>'Check required names and field lengths.']);
if(!in_array($sex,['Male','Female','Other','Unknown'],true)||!in_array($blood,['A+','A-','B+','B-','AB+','AB-','O+','O-','Unknown'],true)||!in_array($status,['Admitted','Discharged','Emergency','Outpatient','Archived'],true))reply(422,['success'=>false,'message'=>'One of the selected options is invalid.']);
if($dob!==''){$d=DateTime::createFromFormat('Y-m-d',$dob);if(!$d||$d->format('Y-m-d')!==$dob||$d>new DateTime('today'))reply(422,['success'=>false,'message'=>'Enter a valid date of birth.']);}
foreach([$contact,$en] as $phone)if($phone!==''&&!preg_match('/^[0-9+()\-\s]{7,25}$/',$phone))reply(422,['success'=>false,'message'=>'Enter a valid contact number.']);
try{
$q=$pdo->prepare('SELECT patient_id FROM patients WHERE hospital_id=? AND patient_id<>?');$q->execute([$hid,$id]);if($q->fetch())reply(409,['success'=>false,'message'=>'That Hospital ID belongs to another patient.']);

$check=$pdo->prepare('SELECT patient_id, first_name, middle_name, last_name, hospital_id FROM patients WHERE patient_id=?');$check->execute([$id]);$existingPatient=$check->fetch(PDO::FETCH_ASSOC);if(!$existingPatient)reply(404,['success'=>false,'message'=>'Patient not found.']);
$pdo->beginTransaction();
$q=$pdo->prepare('UPDATE patients SET hospital_id=?,first_name=?,middle_name=?,last_name=?,date_of_birth=?,sex=?,blood_type=?,contact_number=?,address=?,emergency_contact=?,emergency_number=?,ward=?,patient_status=?,updated_at=CURRENT_TIMESTAMP WHERE patient_id=?');

$q->execute([$hid,$fn,$mn?:null,$ln,$dob?:null,$sex,$blood,$contact?:null,$address?:null,$ec?:null,$en?:null,$ward?:null,$status,$id]);

$lineList = static function($value): array {
    return array_values(array_filter(array_map('trim', preg_split('/\\r\\n|\\r|\\n/', (string)$value)), static fn($line) => $line !== ''));
};
$splitLine = static fn(string $line): array => array_map('trim', explode('|', $line));
$validClinicalDate = static function(string $value): ?string {
    if ($value === '') return null;
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return ($d && $d->format('Y-m-d') === $value) ? $value : null;
};

// Replace the clinical lists in one transaction so the profile matches the submitted form.
foreach (['patient_allergies','patient_medications','medical_history','patient_diagnoses','laboratory_results'] as $table) {
    $del = $pdo->prepare("DELETE FROM {$table} WHERE patient_id=?");
    $del->execute([$id]);
}
foreach ($lineList($x['clinical_allergies'] ?? '') as $line) {
    [$name,$reaction,$severity] = array_pad($splitLine($line),3,'');
    if ($name === '') continue;
    if (!in_array($severity,['Mild','Moderate','Severe','Unknown'],true)) $severity='Unknown';
    $s=$pdo->prepare('INSERT INTO patient_allergies (patient_id,allergy_name,reaction,severity) VALUES (?,?,?,?)');
    $s->execute([$id,mb_substr($name,0,150),$reaction?:null,$severity]);
}
foreach ($lineList($x['clinical_medications'] ?? '') as $line) {
    [$name,$dosage,$frequency] = array_pad($splitLine($line),3,'');
    if ($name==='') continue;
    $s=$pdo->prepare('INSERT INTO patient_medications (patient_id,medication_name,dosage,frequency,medication_status) VALUES (?,?,?,?,"Active")');
    $s->execute([$id,mb_substr($name,0,150),$dosage?:null,$frequency?:null]);
}
foreach ($lineList($x['clinical_history'] ?? '') as $line) {
    [$condition,$description,$dateText] = array_pad($splitLine($line),3,'');
    if ($condition==='') continue;
    $date=$validClinicalDate($dateText);
    if ($dateText!=='' && !$date) reply(422,['success'=>false,'message'=>'A medical history date is invalid. Use YYYY-MM-DD.']);
    $s=$pdo->prepare('INSERT INTO medical_history (patient_id,condition_name,description,diagnosis_date,recorded_by) VALUES (?,?,?,?,?)');
    $s->execute([$id,mb_substr($condition,0,200),$description?:null,$date,(int)$_SESSION['staff_id']]);
}
foreach ($lineList($x['clinical_diagnoses'] ?? '') as $line) {
    [$diagnosis,$notes,$dateText] = array_pad($splitLine($line),3,'');
    if ($diagnosis==='') continue;
    $date=$validClinicalDate($dateText);
    if ($dateText!=='' && !$date) reply(422,['success'=>false,'message'=>'A diagnosis date is invalid. Use YYYY-MM-DD.']);
    $s=$pdo->prepare('INSERT INTO patient_diagnoses (patient_id,diagnosis,prognosis,diagnosed_by,diagnosis_date,status) VALUES (?,?,?,?,?,"Active")');
    $s->execute([$id,mb_substr($diagnosis,0,255),$notes?:null,(int)$_SESSION['staff_id'],$date ? $date.' 00:00:00' : date('Y-m-d H:i:s')]);
}
foreach ($lineList($x['clinical_labs'] ?? '') as $line) {
    [$test,$result,$range,$remarks,$dateText] = array_pad($splitLine($line),5,'');
    if ($test==='') continue;
    $date=$validClinicalDate($dateText);
    if ($dateText!=='' && !$date) reply(422,['success'=>false,'message'=>'A laboratory result date is invalid. Use YYYY-MM-DD.']);
    $s=$pdo->prepare('INSERT INTO laboratory_results (patient_id,test_name,result,reference_range,remarks,performed_by,test_date) VALUES (?,?,?,?,?,?,?)');
    $s->execute([$id,mb_substr($test,0,150),$result?:null,$range?:null,$remarks?:null,(int)$_SESSION['staff_id'],$date ? $date.' 00:00:00' : null]);
}

$check=$pdo->prepare('SELECT patient_id FROM patients WHERE patient_id=?');$check->execute([$id]);if(!$check->fetch())reply(404,['success'=>false,'message'=>'Patient not found.']);
$patientFullName = trim($fn . ' ' . $ln);
$notificationTitle = 'Patient record updated: ' . $patientFullName;
$notificationMessage = 'Hospital ID: ' . $hid . '. The patient profile and/or clinical information has been updated. Open the patient record to review the latest information.';

// Routine patient updates go to active clinical staff, not administrators.
$notify=$pdo->prepare("
    INSERT INTO notifications (staff_id, patient_id, title, message, category, severity)
    SELECT sa.staff_id, ?, ?, ?, 'Patient', 'Medium'
    FROM staff_accounts sa
    INNER JOIN staff_roles sr ON sr.role_id = sa.role_id
    WHERE sa.account_status = 'Active'
      AND sr.role_name IN (
          'Doctor', 'Nurse', 'Medical Technologist', 'Midwife', 'Dentist',
          'Radiologic Technologist', 'Pharmacist', 'Physical Therapist',
          'Respiratory Therapist', 'Nursing Assistant', 'Medical Records Officer'
      )
      AND sa.staff_id <> ?
");
$notify->execute([$id, $notificationTitle, $notificationMessage, (int)$_SESSION['staff_id']]);
$pdo->commit();
$log=$pdo->prepare('INSERT INTO activity_logs (staff_id,activity_type,description) VALUES (?,?,?)');$log->execute([(int)$_SESSION['staff_id'],'Patient Updated','Updated patient record ID '.$id]);
reply(200,['success'=>true,'message'=>'Patient updated.']);
}catch(PDOException $e){error_log('MediQR patient update failed: '.$e->getMessage());reply(500,['success'=>false,'message'=>'Unable to update the patient.']);}
