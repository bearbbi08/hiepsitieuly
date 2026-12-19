<?php
const BUFF_OPTION_LIMIT = 64;
const BUFF_OPTION_VALUE_MAX = 1000000;

/** The runtime catalog uses signed byte IDs, exactly as stored on equipment. */
function buff_option_catalog(?array $connection): array {
    if (($connection['buff_options_version']??0)!==1) return [];
    $rows=$connection['buff_options']??null;
    if (!is_array($rows) || count($rows)>256) throw new RuntimeException('Danh sách thuộc tính từ game không hợp lệ.');
    $catalog=[];
    foreach ($rows as $row) {
        if (!is_array($row) || !is_int($row['id']??null) || $row['id'] < -128 || $row['id'] > 127 || !is_string($row['name']??null) || $row['name']==='' || text_length($row['name'])>500 || isset($catalog[$row['id']])) throw new RuntimeException('Danh sách thuộc tính từ game không hợp lệ.');
        $catalog[$row['id']]=$row['name'];
    }
    return $catalog;
}
function buff_selected_options(int $group, ?array $connection): ?array {
    $mode=input('option_mode')?:'template';
    if (!in_array($mode,['template','custom'],true)) throw new InvalidArgumentException('Chế độ thuộc tính không hợp lệ.');
    $ids=$_POST['option_id']??[]; $values=$_POST['option_value']??[];
    if (!is_array($ids) || !is_array($values) || count($ids)>BUFF_OPTION_LIMIT || count($ids)!==count($values) || array_keys($ids)!==array_keys($values) || array_values($ids)!==$ids || array_values($values)!==$values) throw new InvalidArgumentException('Mỗi dòng cần một thuộc tính và giá trị; tối đa 64 dòng.');
    if ($group!==3) {
        if ($mode!=='template' || $ids) throw new InvalidArgumentException('Chỉ trang bị loại 3 mới có thuộc tính tùy chọn.');
        return null;
    }
    if ($mode==='template') {
        if ($ids) throw new InvalidArgumentException('Đang dùng thuộc tính gốc. Bỏ các dòng tùy chọn hoặc chọn Tự chọn thuộc tính.');
        return null;
    }
    $catalog=buff_option_catalog($connection);
    if (!$catalog) throw new InvalidArgumentException('Cập nhật WebAdmin JAR mới và khởi động lại game để dùng thuộc tính tùy chọn.');
    if (!$ids) throw new InvalidArgumentException('Thêm ít nhất một dòng thuộc tính khi dùng chế độ tự chọn.');
    $result=[]; $used=[];
    foreach ($ids as $i=>$rawId) {
        if (!is_string($rawId) || !preg_match('/\A-?(?:0|[1-9][0-9]{0,2})\z/D',$rawId) || (string)(int)$rawId!==$rawId || !isset($catalog[(int)$rawId])) throw new InvalidArgumentException('Dòng '.($i+1).': chọn thuộc tính có trong danh sách của game.');
        $id=(int)$rawId; $value=$values[$i];
        if (isset($used[$id])) throw new InvalidArgumentException('Mỗi thuộc tính chỉ được chọn một lần.');
        if (!is_string($value) || !preg_match('/\A(?:0|[1-9][0-9]{0,6})\z/D',$value) || (int)$value>BUFF_OPTION_VALUE_MAX) throw new InvalidArgumentException('Dòng '.($i+1).': giá trị phải là số nguyên từ 0 đến 1.000.000.');
        $used[$id]=true; $result[]=[$id,(int)$value];
    }
    return $result;
}
function buff_option_form_rows(): array {
    $ids=is_array($_POST['option_id']??null)?array_values($_POST['option_id']):[];
    $values=is_array($_POST['option_value']??null)?array_values($_POST['option_value']):[];
    $rows=[];
    foreach (array_slice($ids,0,BUFF_OPTION_LIMIT) as $i=>$id) $rows[]=[is_string($id)?substr($id,0,5):'',is_string($values[$i]??null)?substr($values[$i],0,12):''];
    return $rows?:[['','']];
}
function buff_option_form_row(array $catalog, string $id='', string $value=''): void {
    ?>
    <div class="buff-option-row" data-buff-option-row>
      <label class="field"><span>Thuộc tính</span><select name="option_id[]" required data-buff-option-id><option value="">— Xổ danh sách chọn thuộc tính —</option><?php foreach ($catalog as $key=>$name): ?><option value="<?= (int)$key ?>" <?= $id===(string)$key?'selected':'' ?>><?= h($name) ?> · ID <?= (int)$key ?></option><?php endforeach; ?></select></label>
      <label class="field"><span>Giá trị</span><input type="number" name="option_value[]" min="0" max="1000000" step="1" required value="<?= h($value) ?>" inputmode="numeric" placeholder="Ví dụ: 1000" data-buff-option-value></label>
      <button type="button" class="btn secondary" data-buff-option-remove aria-label="Xóa dòng thuộc tính này">Xóa dòng</button>
    </div>
    <?php
}
