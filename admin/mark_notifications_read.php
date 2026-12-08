<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: notifications.php');exit;}
$token=$_POST['csrf_token']??'';
if(empty($_SESSION['csrf_token'])||!is_string($token)||!hash_equals($_SESSION['csrf_token'],$token)){http_response_code(403);exit('Invalid request token. Refresh and try again.');}
$check=$pdo->prepare("SELECT account_status FROM staff_accounts WHERE staff_id=? LIMIT 1");$check->execute([(int)$_SESSION['staff_id']]);
if($check->fetchColumn()!=='Active'){http_response_code(403);exit('Account is not active.');}
$update=$pdo->prepare('UPDATE notifications SET is_read=1 WHERE staff_id=? AND is_read=0');$update->execute([(int)$_SESSION['staff_id']]);
header('Location: notifications.php');exit;
?>