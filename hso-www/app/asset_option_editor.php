<?php
declare(strict_types=1);

function asset_template_attributes(string $data): array
{
    $rows = json_decode($data, true);
    $attributes = [];
    if (!is_array($rows) || !array_is_list($rows)) return $attributes;
    foreach ($rows as $row) {
        if (!is_array($row) || !array_is_list($row) || count($row) !== 2) continue;
        $id = filter_var($row[0], FILTER_VALIDATE_INT, ['options'=>['min_range'=>-128,'max_range'=>255]]);
        $value = filter_var($row[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>-2147483648,'max_range'=>2147483647]]);
        if ($id !== false && ($id & 255) !== 255 && $value !== false) $attributes[] = [$id & 255, $value];
    }
    return $attributes;
}

function asset_value_for_display(int $value, bool $percent): string
{
    return $percent ? number_format($value / 100, 2, '.', '') : (string)$value;
}

function asset_option_fields(array $catalog, array $options, string $prefix, string $title, bool $pet = false,
                             bool $canImport = false, array $ownedSources = []): void
{
    $byId = array_column($options, null, 0);
    $known = array_column($catalog, null, 'id');
    $groups = ['Phần trăm (%)'=>[], 'Số nguyên'=>[]];
    foreach ($catalog as $meta) $groups[$meta['percent'] ? 'Phần trăm (%)' : 'Số nguyên'][] = $meta;
    $ids = $_POST[$prefix . '_id'] ?? [];
    if (is_post() && is_array($ids) && (isset($_POST[$prefix . '_id']) || input($prefix . '_present') === '1')) {
        $options = [];
        foreach (array_slice($ids, 0, 64, true) as $index => $id) {
            if (!is_string($id) || !digits($id) || !isset($known[(int)$id])) continue;
            $value = $_POST[$prefix . '_value'][$index] ?? '';
            $max = $_POST[$prefix . '_max'][$index] ?? '0';
            $options[] = [(int)$id, is_string($value) ? $value : '', is_string($max) ? $max : '', 'draft'=>true];
        }
    }
    $render = static function (?array $option) use ($known, $byId, $groups, $prefix, $pet): void {
        $id = $option[0] ?? '';
        $meta = $known[$id] ?? null;
        $percent = $meta['percent'] ?? false;
        $draft = $option['draft'] ?? false;
        $value = $option === null ? '' : ($draft ? (string)$option[1] : asset_value_for_display((int)$option[1], $percent));
        $cap = $draft ? (string)$option[2] : asset_value_for_display((int)($option[2] ?? 0), $percent);
        $step = $percent ? '0.01' : '1';
        $min = $percent ? '0' : (string)($meta['min'] ?? 0);
        $max = asset_value_for_display((int)($meta['maximum'] ?? 2000000000), $percent);
        $current = isset($byId[$id]) ? asset_value_for_display((int)$byId[$id][1], $percent) . ($percent ? '%' : '') : 'Chưa có';
        ?>
        <div class="asset-option" data-option-row>
            <label class="field">
                <span>Thuộc tính</span>
                <select name="<?= h($prefix) ?>_id[]" data-option-id>
                    <option value="">Chọn thuộc tính</option>
                    <?php foreach ($groups as $label => $fields): if (!$fields) continue; ?>
                    <optgroup label="<?= h($label) ?>">
                        <?php foreach ($fields as $field):
                            $key = $field['id'];
                            $original = isset($byId[$key]) ? asset_value_for_display((int)$byId[$key][1], $field['percent']) . ($field['percent'] ? '%' : '') : '';
                        ?>
                        <option value="<?= (int)$key ?>" data-percent="<?= $field['percent'] ? '1' : '0' ?>"
                            data-min="<?= (int)$field['min'] ?>" data-max="<?= (int)$field['maximum'] ?>"
                            data-original="<?= h($original) ?>"<?= (string)$id === (string)$key ? ' selected' : '' ?>><?= h($field['name'] . ' · #' . $key) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field asset-value-field">
                <span>Giá trị mới <small class="asset-unit" data-option-unit data-kind="<?= $percent ? 'percent' : 'integer' ?>"<?= $meta === null ? ' hidden' : '' ?>><?= $percent ? 'Phần trăm (%)' : 'Số nguyên' ?></small></span>
                <input type="number" name="<?= h($prefix) ?>_value[]" value="<?= h($value) ?>" data-option-value
                    min="<?= h($min) ?>" max="<?= h($max) ?>" step="<?= h($step) ?>"
                    inputmode="<?= $percent ? 'decimal' : 'numeric' ?>"<?= $meta !== null ? ' required' : '' ?>>
                <small class="muted">Hiện tại <strong data-option-current><?= h($current) ?></strong></small>
            </label>
            <?php if ($pet): ?>
                <label class="field">
                    <span>Giá trị tối đa <small data-cap-unit><?= $percent ? '(%)' : '(số nguyên)' ?></small></span>
                    <input type="number" name="<?= h($prefix) ?>_max[]" value="<?= h($cap) ?>" data-option-max min="0"
                        max="<?= h($max) ?>" step="<?= h($step) ?>" inputmode="<?= $percent ? 'decimal' : 'numeric' ?>"<?= $meta !== null ? ' required' : '' ?>>
                    <small class="muted">0 là cố định</small>
                </label>
            <?php endif; ?>
            <button type="button" class="btn secondary" data-option-remove aria-label="Xóa dòng thuộc tính">Xóa</button>
        </div>
        <?php
    };
    ?>
    <section class="asset-options" data-options>
        <h3><?= h($title) ?></h3>
        <p class="muted">Dòng phần trăm nhận tối đa hai chữ số thập phân, ví dụ 12,50%. Dòng số nguyên nhận theo số hiển thị, ví dụ 250. Admin có thể đặt % trên 100% trong khoảng game hỗ trợ.</p>
        <input type="hidden" name="<?= h($prefix) ?>_present" value="1">
        <div data-options-list><?php foreach ($options as $o) $render($o); ?></div>
        <template data-option-template><?php $render(null); ?></template>
        <div class="actions asset-option-actions">
            <button type="button" class="btn secondary" data-option-add>Thêm thuộc tính</button>
            <span class="muted" data-options-count aria-live="polite"></span>
        </div>
        <?php if ($canImport): ?>
        <details class="asset-source" data-option-import hidden data-url="<?= h(url('admin/asset-option-sources.php')) ?>"
            data-owned="<?= h(json_encode($ownedSources, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)) ?>">
            <summary>Lấy thuộc tính từ vật phẩm khác</summary>
            <div class="asset-source-search">
                <label class="field"><span>Tên hoặc ID mẫu nguồn</span><input type="search" autocomplete="off" maxlength="90" data-source-query></label>
                <button type="button" class="btn secondary" data-source-search>Tìm mẫu</button>
            </div>
            <label class="field"><span>Vật phẩm nguồn</span><select data-source-item><option value="">Chọn nguồn</option></select></label>
            <div class="asset-source-attributes" data-source-attributes hidden></div>
            <button type="button" class="btn secondary" data-source-add disabled>Thêm thuộc tính đã chọn</button>
            <p class="muted asset-source-status" data-source-status role="status"></p>
        </details>
        <?php endif; ?>
    </section>
    <?php
}
