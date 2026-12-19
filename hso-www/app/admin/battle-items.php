<?php
define('SPARKS_ADMIN',true);require dirname(__DIR__).'/app/bootstrap.php';header('Content-Type: application/json; charset=utf-8');
if(!admin()){http_response_code(401);echo json_encode(['error'=>'Phiên admin đã hết hạn.']);exit;}
require dirname(__DIR__).'/app/giftcodes.php';require dirname(__DIR__).'/app/battle_units.php';
try{$group=gift_uint($_GET['group']??'7',3,7,'Nhóm vật phẩm');$search=$_GET['q']??'';if(!is_string($search)||text_length($search)>100)throw new InvalidArgumentException('Từ khóa quá dài.');echo json_encode(battle_catalog($group,trim($search)),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);}
