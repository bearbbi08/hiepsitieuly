<?php
/** Read-only overview. Missing optional modules stay unknown instead of becoming zero. */
function dashboard_rows(string $sql, array $args=[]): ?array {
    try { return query($sql,$args)->fetchAll(); }
    catch (PDOException $e) { if (($e->errorInfo[1]??0)!==1146) error_log('[Admin overview] '.$e->getCode()); return null; }
}
function dashboard_count(string $sql, array $args=[]): ?int {
    $rows=dashboard_rows($sql,$args);return $rows===null?null:max(0,(int)($rows[0]['n']??0));
}
function dashboard_number(?int $value): string { return $value===null?'—':number_format($value); }
function dashboard_database(): array {
    $out=[
        'accounts'=>dashboard_count('SELECT COUNT(*) n FROM account'),
        'pending'=>dashboard_count('SELECT COUNT(*) n FROM account WHERE status=1'),
        'characters'=>dashboard_count('SELECT COUNT(*) n FROM player'),
        'posts'=>dashboard_count('SELECT COUNT(*) n FROM web_posts WHERE published=1'),
        'logs'=>dashboard_rows('SELECT actor,action,target,created_at FROM web_audit ORDER BY id DESC LIMIT 8'),
    ];
    $counts=dashboard_rows('SELECT status,COUNT(*) n FROM web_live_commands GROUP BY status');
    $out['commands']=$counts===null?null:['total'=>0,'done'=>0,'failed'=>0,'pending'=>0,'unknown'=>0,'reviewed'=>0];
    if($counts!==null)foreach($counts as $row){$n=max(0,(int)$row['n']);$out['commands']['total']+=$n;if(array_key_exists($row['status'],$out['commands'])&&$row['status']!=='total')$out['commands'][$row['status']]=$n;}
    $today=dashboard_rows('SELECT DATE(CURRENT_TIMESTAMP) day');$anchor=$today[0]['day']??date('Y-m-d');
    $begin=(new DateTimeImmutable($anchor))->modify('-6 days')->format('Y-m-d');
    $history=dashboard_rows("SELECT DATE(created_at) day,COUNT(*) total,SUM(status='done') done,SUM(status='failed') failed,SUM(status IN ('pending','unknown')) attention FROM web_live_commands WHERE created_at>=? AND created_at<? GROUP BY DATE(created_at) ORDER BY day",[$begin,(new DateTimeImmutable($anchor))->modify('+1 day')->format('Y-m-d')]);
    $out['history']=$history===null?null:[];
    if($history!==null){$byDay=[];foreach($history as $row)$byDay[$row['day']]=$row;for($i=0;$i<7;$i++){$day=(new DateTimeImmutable($begin))->modify('+'.$i.' days');$r=$byDay[$day->format('Y-m-d')]??[];$out['history'][]=['day'=>$day->format('Y-m-d'),'label'=>$day->format('d/m'),'total'=>(int)($r['total']??0),'done'=>(int)($r['done']??0),'failed'=>(int)($r['failed']??0),'attention'=>(int)($r['attention']??0)];}}
    return $out;
}
function dashboard_section(string $section): array {
    $spec=[
        'status'=>['/v1/status','bridge_version',null], 'event'=>['/v1/event-drops','event_drop_version','event_drops'],
        'npcs'=>['/v1/npcs','npc_admin_version','npc_admin'], 'maps'=>['/v1/maps','map_admin_version','map_admin'],
        'boss'=>['/v1/boss-spawns','boss_spawn_version','boss_spawns'], 'drops'=>['/v1/medal-drops','medal_drop_version','medal_drops'],
    ];
    if(!isset($spec[$section]))throw new InvalidArgumentException('Hạng mục không hợp lệ.');
    [$path,$cap,$key]=$spec[$section];$data=live_read($path);
    if(($data[$cap]??0)!==1)throw new RuntimeException('Phiên bản game chưa hỗ trợ hạng mục này.');
    $payload=$key===null?$data:($data[$key]??null);if(!is_array($payload))throw new RuntimeException('Thiếu dữ liệu vận hành.');
    switch($section){
        case 'status':
            $memory=$payload['memory']??[];$battle=$payload['battlefield']??[];
            return ['online'=>isset($payload['online'])?max(0,(int)$payload['online']):null,
                'memory'=>['used'=>isset($memory['used'])?(int)$memory['used']:null,'max'=>isset($memory['max'])?(int)$memory['max']:null,'uptime_ms'=>isset($memory['uptime_ms'])?(int)$memory['uptime_ms']:null],
                'battle'=>['status'=>isset($battle['status'])?(int)$battle['status']:null,'remaining_seconds'=>isset($battle['remaining_seconds'])?(int)$battle['remaining_seconds']:null,'houses'=>isset($battle['houses'])?(int)$battle['houses']:null],
                'server_time'=>is_string($payload['server_time']??null)?$payload['server_time']:null];
        case 'event':
            $event=isset($payload['active_event'])?(int)$payload['active_event']:null;$config=null;
            try{$saved=game_control_read();$config=['exp'=>!empty($saved['present']['exp'])?$saved['values']['exp']:null,'event'=>!empty($saved['present']['event'])?$saved['values']['event']:null];}catch(Throwable $e){}
            $active=null;foreach($payload['events']??[] as $row)if(($row['event_id']??null)===$event)$active=$row;
            return ['event'=>$event,'name'=>$event===null?'Chưa rõ sự kiện':(game_control_events()[$event]??'Sự kiện '.$event),
                'drop_mode'=>$active['mode']??null,'saved_exp'=>$config['exp']??null,'saved_event'=>$config['event']??null];
        case 'npcs':
            $npcs=$payload['npcs']??null;$quests=$payload['quests']??null;if(!is_array($npcs)||!is_array($quests))throw new RuntimeException('Thiếu dữ liệu NPC.');
            return ['npcs'=>count($npcs),'open_quests'=>count(array_filter($quests,fn($q)=>!empty($q['enabled']))),'total_quests'=>count($quests),
                'active_runs'=>dashboard_count("SELECT COUNT(*) n FROM web_npc_quest_runs WHERE status='active'")];
        case 'maps':
            $maps=$payload['maps']??null;$mobs=$payload['mobs']??null;if(!is_array($maps)||!is_array($mobs))throw new RuntimeException('Thiếu dữ liệu MAP.');
            return ['maps'=>count($maps),'zones'=>array_sum(array_map(fn($m)=>max(0,(int)($m['zones']??0)),$maps)),
                'vip_maps'=>count(array_filter($maps,fn($m)=>!empty($m['vip_supported']))),'custom_mobs'=>count(array_filter($mobs,fn($m)=>!empty($m['custom'])))];
        case 'boss':
            $rows=$payload['rows']??null;if(!is_array($rows))throw new RuntimeException('Thiếu dữ liệu Boss.');
            return ['sources'=>count($rows),'enabled'=>count(array_filter($rows,fn($r)=>!empty($r['enabled']))),'alive'=>array_sum(array_map(fn($r)=>max(0,(int)($r['active']??0)),$rows))];
        case 'drops':
            $rows=$payload['sources']??null;if(!is_array($rows))throw new RuntimeException('Thiếu dữ liệu rơi nguyên liệu.');
            return ['sources'=>count($rows),'custom'=>count(array_filter($rows,fn($r)=>($r['mode']??'')==='custom')),
                'off'=>count(array_filter($rows,fn($r)=>($r['mode']??'')==='off')),'legacy'=>count(array_filter($rows,fn($r)=>($r['mode']??'')==='legacy'))];
    }
    throw new InvalidArgumentException('Hạng mục không hợp lệ.');
}
function dashboard_audit_label(string $action): string {
    return ['live_requested'=>'Gửi lệnh game','live_result'=>'Kết quả lệnh game','live_reviewed'=>'Đối chiếu lệnh game',
        'npc_craft_contribute'=>'Góp nguyên liệu','npc_craft_receive'=>'Nhận thành phẩm','npc_craft_exchange'=>'Đổi quà nhiệm vụ',
        'npc_quest_reward'=>'Thưởng nhiệm vụ','giftcode_redeem'=>'Đổi giftcode','admin_login'=>'Đăng nhập admin',
        'post_create'=>'Thêm thông báo','post_update'=>'Sửa thông báo','settings_update'=>'Cập nhật cấu hình',
        'maintenance_update'=>'Cập nhật bảo trì','coin_change'=>'Điều chỉnh Coin'][$action]??$action;
}
