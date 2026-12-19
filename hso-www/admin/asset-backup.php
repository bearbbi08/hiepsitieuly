<?php
require dirname(__DIR__).'/app/admin_init.php';
$id=$_GET['id']??'';
if(!is_string($id)||!preg_match('/\A[a-f0-9-]{36}\z/D',$id)){http_response_code(400);exit('Mã bản lưu không hợp lệ.');}
try{$row=one('SELECT * FROM web_asset_edits WHERE request_id=?',[$id]);}catch(Throwable $e){http_response_code(503);exit('Chưa đọc được bản lưu.');}
if(!$row){http_response_code(404);exit('Không tìm thấy bản lưu.');}
audit('asset_backup_download',$id);
$row['before']=json_decode($row['before_json'],true,512,JSON_THROW_ON_ERROR);$row['after']=json_decode($row['after_json'],true,512,JSON_THROW_ON_ERROR);unset($row['before_json'],$row['after_json']);
header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="asset-'.$id.'.json"');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
echo json_encode($row,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
