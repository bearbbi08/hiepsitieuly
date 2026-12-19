<?php
require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/giftcodes.php';
$error = ''; $creating = false;
gift_schema_upgrade();
$form = ['giftname' => '', 'use_limit' => '100', 'gold' => '0', 'gems' => '0', 'coin' => '0', 'giftfor' => '', 'publish' => false];
$formRows = [['group' => '4', 'item_id' => '', 'quantity' => '1']];
if (is_post()) {
    check_csrf(); $creating = input('action') === 'create';
    try {
        if ($creating) {
            $id = gift_create($_POST);
            flash('Đã tạo giftcode ' . strtolower(input('giftname')) . '. Người chơi có thể nhận quà trong game.');
            redirect('admin/giftcodes.php?created=' . $id . '#giftcode-list');
        }
        if (!in_array(input('action'), ['', 'visibility'], true)) throw new InvalidArgumentException('Thao tác không hợp lệ.');
        $raw = $_POST['codes'] ?? [];
        if (!is_array($raw) || count($raw) > 100) throw new InvalidArgumentException('Chỉ chọn tối đa 100 giftcode.');
        $ids = [];
        foreach ($raw as $id) {
            if (!is_string($id) || !digits($id) || strlen($id) > 10) throw new InvalidArgumentException('Mã giftcode không hợp lệ.');
            $ids[] = (int)$id;
        }
        $ids = array_values(array_unique($ids));
        if ($ids) {
            $valid = query('SELECT id FROM giftcode WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND giftfor=\'0\'', $ids)->fetchAll(PDO::FETCH_COLUMN);
            if (count($valid) !== count($ids)) throw new InvalidArgumentException('Một số giftcode dành riêng cho nhân vật; không thể công khai.');
        }
        save_settings(['public_codes' => $ids], 'giftcode_visibility', static function (array $previous, array $current): void {
            $published = array_diff(telegram_public_ids($current), telegram_public_ids($previous));
            telegram_queue_gifts($published, $current);
        });
        flash('Đã lưu danh sách giftcode công khai.'); redirect('admin/giftcodes.php#giftcode-list');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        if ($creating) {
            foreach (['giftname','use_limit','gold','gems','coin','giftfor'] as $key) $form[$key] = input($key);
            $form['publish'] = input('publish') === '1';
            $posted = $_POST['rewards'] ?? []; $formRows = [];
            if (is_array($posted)) foreach (array_slice($posted, 0, 30) as $row) {
                if (!is_array($row)) continue;
                $clean = [];
                foreach (['group','item_id','quantity','rank','color','clazz'] as $key) $clean[$key] = is_string($row[$key] ?? null) ? $row[$key] : '';
                $formRows[] = $clean;
            }
            if (!$formRows) $formRows = [['group' => '4', 'item_id' => '', 'quantity' => '1']];
        }
    }
}
$rows = query('SELECT g.id,g.giftname,g.`limit`,g.giftfor,g.item3,g.item4,g.item7,g.item47random,g.vang,g.ngoc,g.empty_box,r.coin,r.equipment_json FROM giftcode g LEFT JOIN web_gift_rewards r ON r.gift_id=g.id ORDER BY g.id DESC LIMIT 500')->fetchAll();
$selected = array_map('intval', settings()['public_codes']); $catalogs = [];
foreach ($formRows as $row) {
    $group = (int)$row['group']; if (!isset(gift_reward_groups()[$group])) $group = 4;
    if (!isset($catalogs[$group])) $catalogs[$group] = gift_catalog($group);
}
$pageTitle = 'Giftcode'; $pageDescription = 'Tặng Coin, Tinh Tú, mề đay và nguyên liệu mề đay cấp 2, cấp 3.';
$adminPage = 'giftcodes.php'; $pageStyles = ['public/giftcodes.css?v=3']; $pageScripts = ['public/giftcodes.js?v=4'];
require dirname(__DIR__) . '/app/admin_header.php';
?>
<?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<section class="panel gift-create-panel" id="create-giftcode">
<div class="gift-section-heading"><div><h2>Tạo giftcode mới</h2><p class="section-note">Chọn Coin, Tinh Tú, mề đay hoặc nguyên liệu mề đay cấp 2/cấp 3.</p></div><span class="tag warn">Thêm mã & chọn quà</span></div>
<form method="post" data-giftcode-builder data-items-url="<?= h(url('admin/giftcode-items.php')) ?>">
<?= csrf_field() ?><input type="hidden" name="action" value="create">
<div class="split"><label class="field"><span>Mã giftcode</span><input name="giftname" required maxlength="15" pattern="[a-zA-Z0-9]{1,15}" placeholder="Ví dụ: tanthu2026" autocomplete="off" value="<?= h($form['giftname']) ?>"><small>1–15 chữ/số; tự chuyển thành chữ thường.</small></label><label class="field"><span>Số lượt sử dụng</span><input type="number" name="use_limit" required min="1" max="2000000000" value="<?= h($form['use_limit']) ?>"><small>Mỗi nhân vật nhận cùng một mã một lần theo quy tắc game.</small></label></div>
<div class="gift-reward-heading"><div><h3>Vật phẩm trong giftcode</h3><p class="muted">Thêm dòng, chọn nhóm rồi xổ danh sách để chọn item. Gõ tên hoặc ID để tìm nhanh.</p></div><button type="button" class="btn secondary" data-add-reward>+ Thêm dòng vật phẩm</button></div>
<div class="gift-reward-rows" data-reward-rows>
<?php foreach ($formRows as $index => $row):
    $group = (int)$row['group']; if (!isset(gift_reward_groups()[$group])) $group = 4;
    $catalog = $catalogs[$group]; $items = $catalog['items']; $chosen = null;
    if (digits($row['item_id']) && strlen($row['item_id']) < 6) $chosen = gift_item($group, (int)$row['item_id']);
    if ($chosen && !in_array((int)$chosen['id'], array_column($items, 'id'), true)) $items[] = ['id' => (int)$chosen['id'], 'name' => $chosen['name'], 'level' => null];
?>
<div class="gift-reward-row" data-reward-row>
<label class="field gift-group"><span>Nhóm vật phẩm</span><select name="rewards[<?= $index ?>][group]" data-reward-group><?php foreach (gift_reward_groups() as $value => $label): ?><option value="<?= $value ?>" <?= $group === $value ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
<div class="gift-item-picker"><label class="field gift-search"><span>Tìm tên hoặc ID</span><input type="search" data-item-search placeholder="Ví dụ: HP, đá cường hóa, 100..." autocomplete="off" maxlength="100" aria-label="Tìm vật phẩm dòng <?= $index+1 ?>"></label><label class="field gift-select"><span>Vật phẩm</span><select name="rewards[<?= $index ?>][item_id]" data-reward-item aria-label="Vật phẩm dòng <?= $index+1 ?>"><option value="">— Xổ danh sách để chọn item —</option><?php foreach ($items as $item): ?><option value="<?= (int)$item['id'] ?>" <?= $row['item_id'] === (string)$item['id'] ? 'selected' : '' ?>><?= h($item['name']) ?> · ID <?= (int)$item['id'] ?><?= isset($item['level']) ? ' · Cấp ' . (int)$item['level'] : '' ?></option><?php endforeach; ?></select></label><small class="gift-item-hint muted" data-item-hint aria-live="polite">Hiện <?= count($catalog['items']) ?>/<?= (int)$catalog['total'] ?> item. Có thể gõ tên hoặc ID để lọc.</small></div>
<label class="field gift-quantity"><span>Số lượng</span><input type="number" name="rewards[<?= $index ?>][quantity]" data-reward-quantity required min="1" max="<?= in_array($group, [3,8,9], true) ? 100 : 32000 ?>" value="<?= h($row['quantity']) ?>" aria-label="Số lượng dòng <?= $index+1 ?>"></label>
<button type="button" class="btn secondary gift-remove" data-remove-reward aria-label="Xóa dòng vật phẩm <?= $index+1 ?>">Xóa</button>
<div class="gift-special" data-special-fields <?= !in_array($group, [8,9], true) ? 'hidden' : '' ?>>
<label class="field"><span>Cấp bậc</span><select name="rewards[<?= $index ?>][rank]" data-reward-rank><?php for ($rank=0; $rank<=($group===9?15:9); $rank++): ?><option value="<?= $rank ?>" <?= (string)($row['rank']??'0')===(string)$rank?'selected':'' ?>>Cấp <?= $rank ?></option><?php endfor; ?></select></label>
<label class="field"><span>Phẩm chất</span><select name="rewards[<?= $index ?>][color]" data-reward-color><?php foreach (gift_colors($group) as $color=>$label): ?><option value="<?= $color ?>" <?= (string)($row['color']??'4')===(string)$color?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
<label class="field" data-clazz-field><span>Lớp cho đồ dùng chung</span><select name="rewards[<?= $index ?>][clazz]" data-reward-clazz><?php foreach ([0=>'Chiến binh',1=>'Sát thủ',2=>'Pháp sư',3=>'Xạ thủ'] as $clazz=>$label): ?><option value="<?= $clazz ?>" <?= (string)($row['clazz']??'0')===(string)$clazz?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select><small>Đồ có lớp riêng sẽ dùng lớp gốc của món đồ.</small></label>
<p class="muted gift-special-note">Tinh Tú cấp 0–9; mề đay cấp 0–15. Chỉ số được tạo theo công thức chế tạo/nâng cấp của game.</p>
</div>
</div>
<?php endforeach; ?>
</div>
<noscript><div class="alert info">Bật JavaScript để thêm dòng, đổi nhóm và tìm vật phẩm. Danh sách ban đầu vẫn chọn được.</div></noscript>
<div class="gift-currency-grid"><label class="field"><span>Coin tài khoản</span><input type="number" name="coin" data-reward-coin required min="0" max="2000000000000000" step="1" value="<?= h($form['coin']) ?>"><small>Cộng vào ví Coin của tài khoản nhận mã.</small></label><label class="field"><span>Vàng</span><input type="number" name="gold" data-reward-gold required min="0" max="2000000000" value="<?= h($form['gold']) ?>"></label><label class="field"><span>Ngọc</span><input type="number" name="gems" data-reward-gems required min="0" max="2000000000" value="<?= h($form['gems']) ?>"></label><label class="field"><span>Dành riêng cho nhân vật</span><input name="giftfor" maxlength="100" placeholder="Để trống = tất cả nhân vật" value="<?= h($form['giftfor']) ?>"><small>Nhập đúng tên nhân vật, không nhập tên tài khoản.</small></label></div>
<div class="gift-preview" aria-live="polite"><h3>Quà đã chọn</h3><ul data-reward-summary><li class="muted">Chọn vật phẩm hoặc nhập Coin/vàng/ngọc để xem trước.</li></ul><p class="muted" data-reward-slots></p></div>
<label class="check"><input type="checkbox" name="publish" value="1" <?= $form['publish'] ? 'checked' : '' ?>> Hiện mã này trên trang chủ sau khi tạo</label>
<p class="muted">Mã công khai còn lượt sẽ vào hàng gửi nếu đã bật <a href="<?= h(url('admin/telegram.php')) ?>">thông báo Telegram</a>.</p>
<div class="gift-submit-row"><button type="submit" data-create-giftcode>Tạo giftcode</button><span class="muted">Trang bị tối đa 100 món; vật phẩm loại 4/7 tối đa 32.000 mỗi loại item.</span></div>
<p class="gift-builder-status muted" data-builder-status role="status"></p>
</form></section>
<section class="panel" id="giftcode-list"><h2>Giftcode đã có</h2><p class="section-note">Bấm “Xem quà” để xổ phần thưởng. Đánh dấu các mã muốn hiện trên trang chủ rồi lưu.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="visibility"><div class="table-wrap"><table class="giftcode-table"><thead><tr><th>Công khai</th><th>Giftcode</th><th>Phần thưởng</th><th>Lượt còn lại</th><th>Dành cho</th></tr></thead><tbody>
<?php foreach ($rows as $row): $private = (string)($row['giftfor'] ?? '') !== '0'; $lines = gift_reward_lines($row); ?>
<tr><td><?php if (!$private): ?><label class="check"><input type="checkbox" name="codes[]" value="<?= (int)$row['id'] ?>" <?= in_array((int)$row['id'], $selected, true) ? 'checked' : '' ?> aria-label="<?= h('Công khai ' . $row['giftname']) ?>"></label><?php else: ?>—<?php endif; ?></td><td><code><?= h($row['giftname']) ?></code><small class="gift-code-id">#<?= (int)$row['id'] ?></small></td><td><details class="gift-reward-details"><summary>Xem quà<?= $lines ? ' (' . count($lines) . ')' : '' ?></summary><?php if ($lines): ?><ul><?php foreach ($lines as $line): ?><li><?= h($line) ?></li><?php endforeach; ?></ul><?php else: ?><p class="muted">Chưa có vật phẩm/Coin/vàng/ngọc được cấu hình.</p><?php endif; ?><small>Yêu cầu <?= (int)$row['empty_box'] ?> ô hành trang trống.</small></details></td><td><span class="tag <?= (int)$row['limit'] > 0 ? 'ok' : '' ?>"><?= (int)$row['limit'] > 0 ? number_format((int)$row['limit']) : 'Hết lượt' ?></span></td><td><?= $private ? h($row['giftfor']) : 'Tất cả' ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" class="empty">Chưa có giftcode. Tạo mã đầu tiên ở phía trên.</td></tr><?php endif; ?>
</tbody></table></div><p class="muted">Hiển thị 500 mã gần nhất. Mã riêng cho nhân vật và mã hết lượt không hiện công khai.</p><button type="submit">Lưu danh sách công khai</button></form></section>
<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
