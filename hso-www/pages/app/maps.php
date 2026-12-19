<?php
function map_vip_schema_sql(): string {
    return 'CREATE TABLE IF NOT EXISTS web_map_vip_usage (player_id INT NOT NULL, map_id INT NOT NULL, usage_day DATE NOT NULL, used INT UNSIGNED NOT NULL DEFAULT 0, pass_until BIGINT NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL, PRIMARY KEY(player_id,map_id), INDEX(map_id,usage_day)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
}
function map_vip_schema(): void { db()->exec(map_vip_schema_sql()); }
function map_optional_number(string $key,int $min,int $max,string $label): ?int {
    if(!isset($_POST[$key])||!is_string($_POST[$key]))throw new InvalidArgumentException('Thiếu trường '.$label.'.');
    return $_POST[$key]===''?null:live_number($key,$min,$max,$label);
}
function map_admin_params(string $action): array {
    if(!in_array($action,['map_vip_save','map_vip_reset','map_mob_save','map_mob_reset'],true))throw new InvalidArgumentException('Thao tác MAP không hợp lệ.');
    $revision=input('revision');if(!preg_match('/\A[a-f0-9]{64}\z/D',$revision))throw new InvalidArgumentException('Tải lại cấu hình MAP trước khi lưu.');
    $p=['revision'=>$revision,'map_id'=>live_number('map_id',0,32767,'ID map')];
    if(str_starts_with($action,'map_vip_')){if($action==='map_vip_save')$p['limit']=live_number('limit',0,1000,'Lượt VIP tối đa');}
    else{
        $p['mob_id']=live_number('mob_id',0,32767,'ID quái');
        if($action==='map_mob_save')$p+=['hp'=>map_optional_number('hp',1,2000000000,'HP quái'),'damage'=>map_optional_number('damage',0,100000000,'Dame quái'),'level'=>map_optional_number('level',1,139,'Cấp quái'),'respawn_seconds'=>map_optional_number('respawn_seconds',1,86400,'Hồi sinh')];
    }
    return $p;
}
