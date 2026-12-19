<?php
require dirname(__DIR__).'/app/admin_init.php';
$id=is_string($_GET['id']??null)?$_GET['id']:'';
if(!preg_match('/\A[a-f0-9-]{36}\z/D',$id))fail_page('Không có bản gốc','Mã thu hồi không hợp lệ.',404);
$row=one('SELECT * FROM web_equipment_reclaims WHERE request_id=?',[$id]);
if(!$row)fail_page('Không có bản gốc','Không tìm thấy lệnh thu hồi đã hoàn tất.',404);
foreach(['before_json','removed_json','after_json'] as $k)$row[$k]=json_decode($row[$k],true,512,JSON_THROW_ON_ERROR);
header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="thu_hoi_'.$id.'.json"');
echo json_encode($row,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
