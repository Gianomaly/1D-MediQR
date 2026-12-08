<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_role('Administrator');
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: notifications.php');exit;}
$token=$_POST['csrf_token']??'';
if(empty($_SESSION['csrf_token'])||!is_string($token)||!hash_equals($_SESSION['csrf_token'],$token)){http_response_code(403);exit('Invalid request token. Refresh and try again.');}
$id=filter_input(INPUT_POST,'notification_id',FILTER_VALIDATE_INT);
if(!$id||$id<1){header('Location: notifications.php');exit;}
$delete=$pdo->prepare('DELETE FROM notifications WHERE notification_id=? AND staff_id=? LIMIT 1');
$delete->execute([$id,(int)$_SESSION['staff_id']]);
header('Location: notifications.php');exit;
?>