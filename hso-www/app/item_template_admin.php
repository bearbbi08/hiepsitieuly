<?php
declare(strict_types=1);

const TEMPLATE_STAR_SQL = '(id BETWEEN 3732 AND 3736 OR id BETWEEN 3807 AND 3811 OR id BETWEEN 3897 AND 3901 OR id BETWEEN 4656 AND 4675)';
const ITEM_TEMPLATE_GROUPS = [
    'gear' => [3, 'Tất cả trang bị', '1=1'],
    'normal' => [3, 'Trang bị thường', 'type BETWEEN 0 AND 11 AND type<>7 AND NOT ' . TEMPLATE_STAR_SQL],
    'star' => [3, 'Trang bị Tinh Tú', TEMPLATE_STAR_SQL],
    'medal' => [3, 'Mề đay', 'id BETWEEN 4587 AND 4590'],
    'wing' => [3, 'Cánh', 'type=7'],
    'cloak' => [3, 'Áo choàng và giáp', '(type=23 OR id BETWEEN 4784 AND 4787)'],
    'usable' => [4, 'Vật phẩm sử dụng', '1=1'],
    'material' => [7, 'Nguyên liệu và đá nâng cấp', '1=1'],
    'medal2' => [7, 'Nguyên liệu mề đay cấp 2', 'type=54 AND id BETWEEN 146 AND 245'],
    'medal3' => [7, 'Nguyên liệu mề đay cấp 3', 'type=54 AND id BETWEEN 246 AND 345'],
];

function template_options_catalog(): array
{
    $rows = query('SELECT id,name,isPercentInfoItem FROM itemoption WHERE id BETWEEN 0 AND 255 ORDER BY id')->fetchAll();
    return array_map(static function (array $row): array {
        $id = (int)$row['id'];
        return [
            'id' => $id, 'name' => (string)$row['name'],
            'percent' => ($id >= 7 && $id <= 13) || ($id >= 15 && $id <= 20) || ($id >= 27 && $id <= 36) || (int)$row['isPercentInfoItem'] === 1,
            'min' => template_gem_option($id) ? -1 : 0, 'maximum' => 2000000000,
        ];
    }, $rows);
}

function template_gem_option(int $id): bool
{
    return ($id >= 58 && $id <= 60) || ($id >= 100 && $id <= 107);
}

function template_revision(array $row): string
{
    return hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
}

function template_update_values(int $storage, array $row, array $catalog): array
{
    $changes = ['name' => validated_text('name', 255)];
    if ($storage === 3) {
        $changes['level'] = asset_int('level', 1, 32762);
        $changes['clazz'] = asset_int('clazz', 0, 4);
        $changes['color'] = asset_int('color', 0, (int)$row['id'] >= 4587 && (int)$row['id'] <= 4590 ? 4 : 5);
        $options = asset_options($catalog, 'option');
        foreach ($options as &$pair) {
            [$id, $value] = $pair;
            if (template_gem_option($id) && $value !== -1 && !gift_item(7, $value)) {
                throw new InvalidArgumentException('Chọn mã ngọc khảm có trong danh mục Nguyên liệu.');
            }
            // Game loads the option identifier with Byte.parseByte.
            $pair[0] = $id > 127 ? $id - 256 : $id;
        }
        unset($pair);
        $changes['data'] = json_encode($options, JSON_THROW_ON_ERROR);
        if (strlen($changes['data']) > 255) throw new InvalidArgumentException('Dữ liệu thuộc tính của mẫu vượt 255 ký tự. Giảm số dòng thuộc tính.');
    } else {
        $changes['content'] = validated_text('content', $storage === 4 ? 255 : 1000, false);
        $changes['price'] = asset_int('price', 0, 2147483647);
        $changes['value'] = asset_int('value', -32768, 32767);
        if ($storage === 7) $changes['setcolorname'] = asset_int('setcolorname', 0, 5);
    }
    return $changes;
}

function template_save(int $storage, array $selected, array $catalog): void
{
    $table = 'item' . $storage;
    $id = (int)$selected['id'];
    $reason = validated_text('reason', 500);
    if (text_length($reason) < 3) throw new InvalidArgumentException('Nhập lý do chỉnh từ 3 đến 500 ký tự.');
    live_password();
    asset_schema();
    $transactional = query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME IN (?,'web_asset_edits','web_audit') AND LOWER(ENGINE)='innodb'", [$table])->fetchColumn();
    if ((int)$transactional !== 3) throw new InvalidArgumentException('Bảng vật phẩm và nhật ký cần dùng InnoDB.');
    $changes = template_update_values($storage, $selected, $catalog);
    global $currentAdmin;
    db()->beginTransaction();
    try {
        $before = one("SELECT * FROM `$table` WHERE id=? FOR UPDATE", [$id]);
        if (!$before || !hash_equals(template_revision($before), input('revision'))) {
            throw new InvalidArgumentException('Mẫu đã thay đổi. Tải lại trước khi lưu.');
        }
        $fields = implode(',', array_map(static fn (string $column): string => "`$column`=?", array_keys($changes)));
        query("UPDATE `$table` SET $fields WHERE id=?", [...array_values($changes), $id]);
        $after = one("SELECT * FROM `$table` WHERE id=?", [$id]);
        $request = live_uuid();
        $target = 'Mẫu ' . $table . ' #' . $id;
        query('INSERT INTO web_asset_edits (request_id,player_id,player_name,actor,reason,kind,slot,before_json,after_json,created_at)
            VALUES (?,0,?,?,?,?,?,?,?,NOW())',
            [$request,$target,'admin:' . $currentAdmin['id'],$reason,'tpl' . $storage,$id,
             json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
             json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        audit('item_template_edit', $target, ['request_id'=>$request, 'reason'=>$reason, 'name'=>$after['name']]);
        db()->commit();
    } catch (Throwable $error) {
        if (db()->inTransaction()) db()->rollBack();
        throw $error;
    }
}

$group = is_string($_GET['group'] ?? null) && isset(ITEM_TEMPLATE_GROUPS[$_GET['group']]) ? $_GET['group'] : 'gear';
[$storage, , $constraint] = ITEM_TEMPLATE_GROUPS[$group];
$table = 'item' . $storage;
$q = is_string($_GET['q'] ?? null) ? trim(substr($_GET['q'], 0, 90)) : '';
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>32767]]);
$selection = ['mode'=>'templates','group'=>$group,'q'=>$q];
$selected = null;
$catalog = [];
$rows = [];
$history = [];
$error = '';
if (is_post()) check_csrf();
try {
    $selected = $id !== false ? one("SELECT * FROM `$table` WHERE id=? AND ($constraint)", [$id]) : null;
    if ($storage === 3 && $selected) $catalog = template_options_catalog();
    if (is_post()) {
        if (input('action') !== 'template_save' || !$selected) throw new InvalidArgumentException('Chọn mẫu vật phẩm cần chỉnh.');
        template_save($storage, $selected, $catalog);
        flash('Đã lưu mẫu vật phẩm. Khởi động lại game để nạp thông số.');
        redirect('admin/asset-editor.php?' . http_build_query($selection + ['id'=>$id]) . '#asset-edit');
    }
} catch (InvalidArgumentException | RuntimeException $e) {
    $error = $e instanceof PDOException ? 'Chưa đọc hoặc lưu được mẫu vật phẩm. Kiểm tra quyền SQL của website.' : $e->getMessage();
    if ($e instanceof PDOException) error_log('[HSO item template] ' . $e->getCode() . ' ' . ($e->errorInfo[1] ?? 0));
}
try {
    $match = '1=1';
    $args = [];
    if ($q !== '') {
        $match = "(id=? OR name LIKE ? ESCAPE '!')";
        $args = [digits($q) && strlen($q) < 6 ? (int)$q : -1, '%' . strtr($q, ['!'=>'!!', '%'=>'!%', '_'=>'!_']) . '%'];
    }
    $rows = query("SELECT id,name FROM `$table` WHERE id BETWEEN 0 AND 32767 AND ($constraint) AND $match ORDER BY id LIMIT 101", $args)->fetchAll();
    $history = query("SELECT request_id,player_name,reason,created_at FROM web_asset_edits
        WHERE kind IN ('tpl3','tpl4','tpl7') ORDER BY created_at DESC LIMIT 20")->fetchAll();
} catch (PDOException $e) {
    if ((int)($e->errorInfo[1] ?? 0) !== 1146) {
        error_log('[HSO item template list] ' . $e->getCode());
        $error = $error ?: 'Chưa đọc được danh mục hoặc bản lưu mẫu vật phẩm.';
    }
}

$pageTitle = 'Thông số trang bị & pet';
$pageDescription = 'Chỉnh mẫu trang bị, vật phẩm sử dụng và nguyên liệu nâng cấp.';
$adminPage = 'asset-editor.php';
$pageStyles = ['public/live-admin.css?v=2','public/asset-editor.css?v=2'];
$pageScripts = ['public/asset-editor.js?v=3'];
require __DIR__ . '/admin_header.php';
asset_tabs('templates');
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<section class="panel">
    <h2>Chọn mẫu vật phẩm</h2>
    <form method="get">
        <input type="hidden" name="mode" value="templates">
        <div class="split">
            <label class="field"><span>Nhóm</span><select name="group">
                <?php foreach (ITEM_TEMPLATE_GROUPS as $key => [, $name]): ?>
                <option value="<?= h($key) ?>"<?= $group === $key ? ' selected' : '' ?>><?= h($name) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label class="field"><span>Tìm tên hoặc ID</span><input type="search" name="q" value="<?= h($q) ?>" maxlength="90"></label>
        </div>
        <button class="secondary" type="submit">Tìm mẫu</button>
    </form>
    <?php if ($rows): ?>
    <form class="asset-pick" method="get">
        <?php foreach ($selection as $key => $value): ?><input type="hidden" name="<?= h($key) ?>" value="<?= h($value) ?>"><?php endforeach; ?>
        <label class="field"><span>Mẫu</span><select name="id" required>
            <option value="">Chọn vật phẩm</option>
            <?php if ($selected && !in_array((int)$selected['id'], array_map('intval', array_column(array_slice($rows, 0, 100), 'id')), true)): ?>
            <option value="<?= (int)$selected['id'] ?>" selected><?= h($selected['name']) ?> · ID <?= (int)$selected['id'] ?></option>
            <?php endif; ?>
            <?php foreach (array_slice($rows, 0, 100) as $row): ?>
            <option value="<?= (int)$row['id'] ?>"<?= (int)$row['id'] === $id ? ' selected' : '' ?>><?= h($row['name']) ?> · ID <?= (int)$row['id'] ?></option>
            <?php endforeach; ?>
        </select></label>
        <button class="secondary" type="submit">Mở thông số</button>
    </form>
    <?php if (count($rows) > 100): ?><p class="muted">Hiển thị 100 kết quả đầu. Tìm theo tên hoặc ID để thu hẹp.</p><?php endif; ?>
    <?php else: ?><p class="muted">Chưa tìm thấy mẫu.</p><?php endif; ?>
</section>
<?php if ($selected): ?>
<section class="panel" id="asset-edit">
    <h2><?= h($selected['name']) ?> · ID <?= (int)$selected['id'] ?></h2>
    <p class="muted">Game nạp mẫu khi khởi động. Để chỉnh chỉ số của một món đã cấp, mở <strong>Trang bị &amp; pet nhân vật</strong>.</p>
    <form method="post" data-confirm="Lưu thay đổi cho mẫu vật phẩm này?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="template_save">
        <input type="hidden" name="revision" value="<?= h(is_post() ? input('revision') : template_revision($selected)) ?>">
        <label class="field"><span>Tên</span><input name="name" required maxlength="255" value="<?= h(is_post() ? input('name') : $selected['name']) ?>"></label>
        <div class="asset-fields">
        <?php if ($storage === 3): ?>
            <?php asset_number_field('level','Cấp yêu cầu gốc',(int)$selected['level'],1,32762);
            asset_number_field('clazz','Lớp nhân vật (4 = mọi lớp)',(int)$selected['clazz'],0,4);
            asset_number_field('color','Phẩm chất',(int)$selected['color'],0,$id >= 4587 && $id <= 4590 ? 4 : 5); ?>
        <?php else: ?>
            <?php asset_number_field('value','Giá trị mẫu (số nguyên)',(int)$selected['value'],-32768,32767);
            asset_number_field('price','Giá trong mẫu (số nguyên)',(int)$selected['price'],0,2147483647);
            if ($storage === 7) asset_number_field('setcolorname','Màu tên',(int)$selected['setcolorname'],0,5); ?>
        <?php endif; ?>
        </div>
        <?php if ($storage === 3):
            asset_option_fields($catalog, asset_template_attributes((string)$selected['data']), 'option', 'Thuộc tính gốc', false, true);
        else: ?>
            <label class="field"><span>Mô tả</span><textarea name="content" maxlength="<?= $storage === 4 ? 255 : 1000 ?>"><?= h(is_post() ? input('content') : $selected['content']) ?></textarea></label>
            <p class="muted">Giá trị mẫu được dùng theo công dụng của từng vật phẩm. Tỷ lệ nâng cấp do công thức trong game quyết định.</p>
        <?php endif; ?>
        <label class="field"><span>Lý do chỉnh</span><textarea name="reason" required minlength="3" maxlength="500"><?= h(input('reason')) ?></textarea></label>
        <?php live_password_field(); ?>
        <button type="submit">Lưu mẫu</button>
    </form>
</section>
<?php endif; ?>
<?php if ($history): ?>
<section class="panel">
    <h2>Bản lưu mẫu gần đây</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Thời điểm</th><th>Mẫu</th><th>Lý do</th><th>Bản lưu</th></tr></thead>
        <tbody><?php foreach ($history as $row): ?>
            <tr><td><?= h($row['created_at']) ?></td><td><?= h($row['player_name']) ?></td><td><?= h($row['reason']) ?></td>
                <td><a href="<?= h(url('admin/asset-backup.php?id=' . $row['request_id'])) ?>">Tải JSON</a></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/admin_footer.php'; ?>
