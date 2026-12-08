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
$q=$pdo->prepare('UPDATE patients SET hospital_id=?,first_name=?,middle_name=?,last_name=?,date_of_birth=?,sex=?,blood_type=?,contact_number=?,address=?,emergency_contact=?,emergency_number=?,ward=?,patient_status=?,updated_at=CURRENT_TIMESTAMP WHERE patient_id=?');
$q->execute([$hid,$fn,$mn?:null,$ln,$dob?:null,$sex,$blood,$contact?:null,$address?:null,$ec?:null,$en?:null,$ward?:null,$status,$id]);
$check=$pdo->prepare('SELECT patient_id FROM patients WHERE patient_id=?');$check->execute([$id]);if(!$check->fetch())reply(404,['success'=>false,'message'=>'Patient not found.']);
$log=$pdo->prepare('INSERT INTO activity_logs (staff_id,activity_type,description) VALUES (?,?,?)');$log->execute([(int)$_SESSION['staff_id'],'Patient Updated','Updated patient record ID '.$id]);
reply(200,['success'=>true,'message'=>'Patient updated.']);
}catch(PDOException $e){error_log('MediQR patient update failed: '.$e->getMessage());reply(500,['success'=>false,'message'=>'Unable to update the patient.']);}
