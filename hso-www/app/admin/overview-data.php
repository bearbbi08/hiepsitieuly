<?php
define('SPARKS_ADMIN',true);
require dirname(__DIR__).'/app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){header('Allow: GET');http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Chỉ đọc báo cáo bằng GET.'],JSON_UNESCAPED_UNICODE);exit;}
$previousTouch=$_SESSION['admin_touch']??null;$viewer=admin();
if($viewer!==null&&$previousTouch!==null)$_SESSION['admin_touch']=$previousTouch; // Passive polling must not extend the admin idle session.
if(!$viewer){http_response_code(401);echo json_encode(['ok'=>false,'message'=>'Phiên admin đã hết hạn. Đăng nhập lại để xem dữ liệu.'],JSON_UNESCAPED_UNICODE);exit;}
$section=$_GET['section']??'status';
if(!is_string($section)||!in_array($section,['status','event','npcs','maps','boss','drops'],true)){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Hạng mục không hợp lệ.'],JSON_UNESCAPED_UNICODE);exit;}
session_write_close();
require dirname(__DIR__).'/app/live_game.php';require dirname(__DIR__).'/app/admin_dashboard.php';
try{echo json_encode(['ok'=>true,'section'=>$section,'fetched_at'=>date(DATE_ATOM),'data'=>dashboard_section($section)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}
catch(Throwable $e){error_log('[Overview '.$section.'] '.$e->getMessage());http_response_code(503);echo json_encode(['ok'=>false,'section'=>$section,'message'=>'Chưa lấy được dữ liệu. Kiểm tra kết nối game và mở lại hạng mục.'],JSON_UNESCAPED_UNICODE);}
