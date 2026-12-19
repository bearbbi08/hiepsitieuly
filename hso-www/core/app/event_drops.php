<?php
function event_drop_chance_value(int $bp):string{return intdiv($bp,100).'.'.str_pad((string)($bp%100),2,'0',STR_PAD_LEFT);}
function event_drop_params():array{
 $action=input('action');if(!in_array($action,['event_drop_save','event_drop_reset'],true))throw new InvalidArgumentException('Thao tác rơi sự kiện không hợp lệ.');
 $p=['event_id'=>live_number('event_id',1,6,'Sự kiện'),'revision'=>input('revision')];if(!preg_match('/\A[a-f0-9]{64}\z/D',$p['revision']))throw new InvalidArgumentException('Tải lại trang để lấy cấu hình mới.');if($action==='event_drop_reset')return $p;
 $mode=input('mode');if(!in_array($mode,['legacy','off','custom'],true))throw new InvalidArgumentException('Chế độ rơi không hợp lệ.');$p['mode']=$mode;
 if($mode!=='custom'){if(isset($_POST['chance'])||isset($_POST['quantity'])||isset($_POST['items']))throw new InvalidArgumentException('Chỉ gửi vật phẩm/tỷ lệ/số lượng khi Tùy chỉnh.');return $p;}
 if(!preg_match('/\A([0-9]{1,3})(?:[.,]([0-9]{1,2}))?\z/D',input('chance'),$m)||($chance=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0'))>10000)throw new InvalidArgumentException('Tỷ lệ cần từ 0 đến 100%, tối đa hai chữ số thập phân.');
 $items=$_POST['items']??[];if(!is_array($items)||!$items||count($items)>100||array_values($items)!==$items)throw new InvalidArgumentException('Chọn từ 1 đến 100 loại vật phẩm.');
 $clean=[];$seen=[];foreach($items as $value){if(!is_string($value)||!preg_match('/\A([47]):([0-9]{1,5})\z/D',$value,$m)||(int)$m[2]>32767||!gift_item((int)$m[1],(int)$m[2]))throw new InvalidArgumentException('Vật phẩm rơi không tồn tại trong nhóm 4/7.');$key=(int)$m[1].':'.(int)$m[2];if(isset($seen[$key]))throw new InvalidArgumentException('Không chọn trùng vật phẩm.');$seen[$key]=true;$clean[]=['group'=>(int)$m[1],'id'=>(int)$m[2]];}
 return $p+['chance_bp'=>$chance,'quantity'=>live_number('quantity',1,100,'Số lượng khi rơi'),'items'=>$clean];
}
function event_drop_keys(array $items):array{return array_map(fn($item)=>(int)$item['group'].':'.(int)$item['id'],$items);}
