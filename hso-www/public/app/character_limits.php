<?php
function character_limit_display(?int $value,bool $percent): string {
    if($value===null)return '—';
    return $percent?number_format($value/100,2,',','.') . '%':number_format($value,0,',','.');
}
function character_limit_input(int $value,bool $percent): string {return $percent?number_format($value/100,2,'.',''):(string)$value;}
function character_limit_params(array $rows): array {
    $action=input('action');if(!in_array($action,['character_limit_save','character_limit_reset'],true))throw new InvalidArgumentException('Thao tác giới hạn không hợp lệ.');
    $key=input('key');$row=null;foreach($rows as $r)if(($r['key']??'')===$key)$row=$r;
    if(!$row)throw new InvalidArgumentException('Chọn thuộc tính hợp lệ từ danh sách.');
    $revision=input('revision');if(!preg_match('/\A[a-f0-9]{64}\z/D',$revision))throw new InvalidArgumentException('Tải lại trang để lấy cấu hình mới nhất.');
    $params=['key'=>$key,'revision'=>$revision];if($action==='character_limit_reset')return $params;
    $raw=input('maximum');
    if($row['percent']){
        if(!preg_match('/\A([0-9]{1,3})(?:[.,]([0-9]{1,2}))?\z/D',$raw,$m))throw new InvalidArgumentException('Nhập 0–100%, tối đa 2 chữ số thập phân.');
        $maximum=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }else{
        if(!preg_match('/\A[0-9]{1,10}\z/D',$raw))throw new InvalidArgumentException('Giới hạn dạng số cần là số nguyên.');
        $maximum=(int)$raw;
    }
    if($maximum<(int)$row['min']||$maximum>(int)$row['hard_max'])throw new InvalidArgumentException($row['percent']?'Thuộc tính % không được vượt 100%.':'Giới hạn nằm ngoài khoảng cho phép.');
    $params['maximum']=$maximum;return $params;
}
