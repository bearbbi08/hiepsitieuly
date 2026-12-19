<?php
function boss_chance_bp(string $raw): int {
    if (!preg_match('/\A([0-9]{1,3})(?:[.,]([0-9]{1,2}))?\z/D',$raw,$m)) throw new InvalidArgumentException('Tỷ lệ cần từ 0 đến 100%, tối đa 2 chữ số thập phân.');
    $bp=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    if ($bp>10000) throw new InvalidArgumentException('Tỷ lệ cần từ 0 đến 100%.');
    return $bp;
}
function boss_chance_value(int $bp): string { return intdiv($bp,100).'.'.str_pad((string)($bp%100),2,'0',STR_PAD_LEFT); }
function boss_duration(int $seconds): string {
    if ($seconds%3600===0) return intdiv($seconds,3600).' giờ';
    if ($seconds%60===0) return intdiv($seconds,60).' phút';
    return $seconds.' giây';
}
function boss_optional_stat(string $name,int $min,int $max,string $label): ?int {
    if (!isset($_POST[$name]) || !is_string($_POST[$name])) throw new InvalidArgumentException('Thiếu trường '.$label.'.');
    if ($_POST[$name]==='') return null;
    return live_number($name,$min,$max,$label);
}
function boss_control_params(): array {
    if (!in_array(input('enabled'),['0','1'],true)) throw new InvalidArgumentException('Trạng thái boss không hợp lệ.');
    return ['enabled'=>input('enabled')==='1','hp'=>boss_optional_stat('hp',1,2000000000,'HP boss'),'damage'=>boss_optional_stat('damage',0,100000000,'Dame boss')];
}
