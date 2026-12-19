<?php
function buff_item_groups(): array {
    return gift_item_groups() + [8=>'Đồ Tinh Tú',9=>'Mề đay / Medal'];
}
function buff_is_equipment(int $group): bool { return in_array($group,[3,8,9],true); }
function buff_item_params(?array $connection): array {
    $group=live_number('group',3,9,'Nhóm vật phẩm');
    if (!isset(buff_item_groups()[$group])) throw new InvalidArgumentException('Nhóm vật phẩm không hợp lệ.');
    $id=live_number('item_id',0,32767,'ID vật phẩm');
    if (!gift_item($group,$id)) throw new InvalidArgumentException('Không tìm thấy vật phẩm thuộc nhóm đã chọn.');
    $name=input('player');
    if ($name==='' || text_length($name)>100) throw new InvalidArgumentException('Chọn đúng tên nhân vật đang online.');
    if ($group===9 && !in_array(input('tier'),['','0'],true)) throw new InvalidArgumentException('Mề đay dùng bậc đã chọn, không có cường hóa riêng.');
    $params=['player'=>$name,'group'=>$group,'item_id'=>$id,
        'quantity'=>live_number('quantity',1,buff_is_equipment($group)?100:32000,'Số lượng'),
        'tier'=>in_array($group,[3,8],true)?live_number('tier',0,15,'Cường hóa'):0,
        'locked'=>buff_is_equipment($group) && input('locked')==='1',
        'options'=>buff_selected_options(gift_storage_group($group),$connection)];
    if (in_array($group,[8,9],true)) {
        if (($connection['buff_equipment_version']??0)!==1) throw new InvalidArgumentException('Cập nhật WWW và WebAdmin JAR mới, rồi khởi động lại game để buff Tinh Tú/mề đay theo cấp.');
        $params+=['rank'=>live_number('rank',0,$group===8?9:15,'Cấp bậc'),
            'color'=>live_number('color',0,$group===8?5:4,'Phẩm chất'),
            'clazz'=>$group===8?live_number('clazz',0,3,'Lớp nhân vật'):0];
    }
    return $params;
}
