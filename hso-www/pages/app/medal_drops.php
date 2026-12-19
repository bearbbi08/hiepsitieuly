<?php
function medal_sources(): array { return ['mob'=>'Quái thường','boss'=>'Boss','battlefield'=>'Lính chiến trường','siege'=>'Boss chiếm thành']; }
function medal_chance_bp(string $raw): int {
    if (!preg_match('/\A([0-9]{1,3})(?:[.,]([0-9]{1,2}))?\z/D',$raw,$m)) throw new InvalidArgumentException('Tỷ lệ từ 0 đến 100%, tối đa 2 chữ số thập phân.');
    $bp=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    if ($bp>10000) throw new InvalidArgumentException('Tỷ lệ từ 0 đến 100%.');
    return $bp;
}
function medal_chance_value(int $bp): string { return intdiv($bp,100).'.'.str_pad((string)($bp%100),2,'0',STR_PAD_LEFT); }
function medal_params(): array {
    $source=input('source'); if (!isset(medal_sources()[$source])) throw new InvalidArgumentException('Nguồn rơi không hợp lệ.');
    $revision=input('revision'); if (!preg_match('/\A[a-f0-9]{64}\z/D',$revision)) throw new InvalidArgumentException('Tải lại trang để lấy cấu hình mới nhất.');
    $params=['source'=>$source,'revision'=>$revision];
    if (input('action')==='medal_drop_reset') return $params;
    if (input('action')!=='medal_drop_save') throw new InvalidArgumentException('Thao tác rơi nguyên liệu không hợp lệ.');
    $mode=input('mode'); if (!in_array($mode,['legacy','off','custom'],true)) throw new InvalidArgumentException('Chế độ rơi không hợp lệ.');
    $params['mode']=$mode;
    if ($mode!=='custom') {
        if (isset($_POST['chance']) || isset($_POST['quantity']) || isset($_POST['material_ids'])) throw new InvalidArgumentException('Chỉ nhập tỷ lệ, số lượng và danh sách nguyên liệu khi dùng chế độ Tùy chỉnh.');
        return $params;
    }
    $ids=$_POST['material_ids']??[];
    if (!is_array($ids) || !$ids || count($ids)>300 || array_values($ids)!==$ids) throw new InvalidArgumentException('Chọn từ 1 đến 300 nguyên liệu.');
    $clean=[];
    foreach ($ids as $raw) {
        if (!is_string($raw) || !preg_match('/\A[0-9]{2,3}\z/D',$raw) || (int)$raw<46 || (int)$raw>345 || isset($clean[(int)$raw])) throw new InvalidArgumentException('Danh sách nguyên liệu có ID không hợp lệ hoặc bị trùng.');
        $clean[(int)$raw]=(int)$raw;
    }
    $params+=['chance_bp'=>medal_chance_bp(input('chance')),'quantity'=>live_number('quantity',1,100,'Số lượng mỗi lần rơi'),'material_ids'=>array_values($clean)];
    return $params;
}
