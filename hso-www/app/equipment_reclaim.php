<?php
function reclaim_schema_sql(): string {
    return 'CREATE TABLE IF NOT EXISTS web_equipment_reclaims (request_id CHAR(36) NOT NULL PRIMARY KEY, player_id INT NOT NULL, player_name VARCHAR(100) NOT NULL, actor VARCHAR(100) NOT NULL, reason VARCHAR(500) NOT NULL, before_json MEDIUMTEXT NOT NULL, removed_json MEDIUMTEXT NOT NULL, after_json MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL, INDEX(player_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
}
function reclaim_schema(): void { try { query('SELECT request_id FROM web_equipment_reclaims LIMIT 0'); return; } catch (PDOException $e) { if (($e->errorInfo[1]??0)!==1146) throw $e; } db()->exec(reclaim_schema_sql()); }
function reclaim_params(): array {
    if(input('confirm_reclaim')!=='1') throw new InvalidArgumentException('Xác nhận đã kiểm tra danh sách trang bị trước khi thu hồi.');
    $player=input('player');if(!preg_match('/\A[a-zA-Z0-9]{1,100}\z/D',$player))throw new InvalidArgumentException('Chọn đúng nhân vật online.');
    $revision=input('revision');if(!preg_match('/\A[a-f0-9]{64}\z/D',$revision))throw new InvalidArgumentException('Quét trang bị trước khi thu hồi.');
    $reason=validated_text('reason',500);$raw=$_POST['items']??[];
    if(!is_array($raw)||!$raw||count($raw)>100)throw new InvalidArgumentException('Chọn từ 1 đến 100 trang bị để thu hồi.');
    $items=[];$used=[];
    foreach($raw as $v){if(!is_string($v)||!preg_match('/\A(bag|wear|box):([0-9]{1,3}):([a-f0-9]{64})\z/D',$v,$m)||(int)$m[2]>255||isset($used[$m[1].':'.(int)$m[2]]))throw new InvalidArgumentException('Vị trí trang bị không hợp lệ hoặc bị chọn trùng.');$used[$m[1].':'.(int)$m[2]]=true;$items[]=['location'=>$m[1],'slot'=>(int)$m[2],'fingerprint'=>$m[3]];}
    return ['player'=>$player,'revision'=>$revision,'items'=>$items,'reason'=>$reason,'allow_review'=>input('allow_review')==='1'];
}
function reclaim_scan(?array $connection,string $player): ?array {
    if(!$connection||$player==='')return null;
    if(($connection['equipment_reclaim_version']??0)!==1)throw new RuntimeException('Cập nhật web và JAR WebAdmin mới, rồi restart game để mở quét/thu hồi trang bị.');
    if(!preg_match('/\A[a-zA-Z0-9]{1,100}\z/D',$player))throw new InvalidArgumentException('Tên nhân vật không hợp lệ.');
    $data=live_read('/v1/equipment-scan/'.$player);
    if(!is_array($data['equipment_scan']??null))throw new RuntimeException('Kết quả quét từ game không hợp lệ.');
    return $data['equipment_scan'];
}
