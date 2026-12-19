<?php
$mayEdit = (bool)$detail['editable'];
$progress = $detail['exp'];
$threshold = $detail['next_exp'] ?? '0';
$percent = (float)$threshold > 0 ? max(0, min(100, 100 * (float)$progress / (float)$threshold)) : 0;
$inventory = $detail[$storage];
$storageName = $storage === 'bag' ? 'Hành trang' : 'Rương đồ';
$detailPath = player_admin_path($filters, '#player-detail');
$dataUrl = url('admin/player-data.php');
?>
<section class="panel players-detail" id="player-detail" aria-labelledby="players-character-title">
    <div class="players-section-head">
        <div>
            <h2 id="players-character-title"><?= h($detail['name']) ?> <small>#<?= (int)$detail['id'] ?></small></h2>
            <span class="players-state<?= $detail['online'] ? ' is-online' : '' ?>"><?= $detail['online'] ? 'Online' : 'Offline' ?></span>
        </div>
        <a class="button secondary small" href="<?= h(url($detailPath)) ?>">↻ Tải lại</a>
    </div>
    <?php if ($error !== ''): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
    <div class="players-progress">
        <div>
            <div class="players-progress-numbers">
                <div><span class="muted">Cấp nhân vật</span><strong><?= (int)$detail['level'] ?></strong></div>
                <div><span class="muted">Kinh nghiệm</span><strong><?= h(player_admin_exp((string)$progress)) ?> EXP</strong></div>
            </div>
            <?php if ((float)$threshold > 0): ?>
                <progress value="<?= h((string)$percent) ?>" max="100" aria-label="Tiến độ EXP trong cấp này"></progress>
                <p class="muted">Mốc EXP của cấp này là <?= h(player_admin_exp((string)$threshold)) ?></p>
            <?php endif; ?>
        </div>
        <?php if ($mayEdit): ?>
        <details class="players-progress-edit">
            <summary>Chỉnh cấp và EXP</summary>
            <form method="post" action="<?= h(url($detailPath)) ?>" data-player-progress>
                <?php live_fields('player_admin', $connection); ?>
                <input type="hidden" name="player_id" value="<?= (int)$detail['id'] ?>">
                <input type="hidden" name="revision" value="<?= h($detail['revision']) ?>">
                <div class="players-form-row">
                    <label class="field"><span>Cấp (1–<?= (int)$detail['max_level'] ?>)</span>
                        <input name="level" type="number" min="1" max="<?= (int)$detail['max_level'] ?>" required value="<?= (int)$detail['level'] ?>">
                    </label>
                    <label class="field"><span>EXP trong cấp</span>
                        <input name="exp" type="text" inputmode="numeric" maxlength="20" pattern="-?[0-9]{1,19}" required value="<?= h($progress) ?>">
                    </label>
                </div>
                <?php live_password_field(); ?>
                <div class="players-form-actions">
                    <button name="operation" value="set_progress">Lưu cấp và EXP</button>
                    <button class="secondary" name="operation" value="reset_progress" formnovalidate>Reset về Lv.1</button>
                </div>
            </form>
        </details>
        <?php endif; ?>
    </div>
    <?php if (!$mayEdit): ?><p class="alert error">Nhân vật đang chuyển phiên hoặc điều khiển đệ tử. Trở về nhân vật chính rồi tải lại để chỉnh sửa.</p><?php endif; ?>

    <div class="players-items-head">
        <nav class="players-storage" aria-label="Kho vật phẩm">
            <?php foreach (['bag' => 'Hành trang', 'chest' => 'Rương đồ'] as $tab => $label):
                $selected = $tab === $storage;
                $tabPath = player_admin_path(array_replace($filters, ['storage' => $tab === 'chest' ? 'chest' : '']), '#player-inventory');
            ?>
                <a href="<?= h(url($tabPath)) ?>" <?= $selected ? 'aria-current="page"' : '' ?>>
                    <span><?= h($label) ?></span><small><?= (int)$detail[$tab]['used'] ?>/<?= (int)$detail[$tab]['capacity'] ?></small>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php if ($mayEdit): ?><button type="button" data-player-add>+ Thêm vật phẩm</button><?php endif; ?>
    </div>

    <div class="players-inventory" id="player-inventory" aria-label="<?= h($storageName) ?>">
        <?php foreach ($inventory['items'] as $item):
            $name = (string)$item['name'];
            $icon = $item['icon'] ?? null;
            $caption = $name . ' · ID ' . $item['id'] . ($item['group'] !== 3 ? ' · ×' . $item['quantity'] : '');
            if (!empty($item['expired'])) $caption .= ' · Hết hạn';
        ?>
            <button type="button" class="players-slot" data-kind="<?= h($item['kind']) ?>"
                    <?= !empty($item['expired']) ? 'data-expired="true"' : '' ?>
                    data-player-item="<?= h(json_encode($item, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>"
                    title="<?= h($caption) ?>" aria-label="<?= h($caption) ?>">
                <?php if ($icon !== null): ?>
                    <img data-player-icon src="<?= h($dataUrl . '?icon=' . (int)$icon) ?>" width="38" height="38" loading="lazy" decoding="async" alt="">
                <?php endif; ?>
                <span class="players-missing-icon" <?= $icon !== null ? 'hidden' : '' ?>><?= (int)$item['id'] ?></span>
                <?php if ($item['group'] !== 3): ?>
                    <span class="players-slot-value"><?= (int)$item['quantity'] ?></span>
                <?php elseif ((int)$item['tier'] > 0): ?>
                    <span class="players-slot-value">+<?= (int)$item['tier'] ?></span>
                <?php elseif ((int)$item['rank'] > 0): ?>
                    <span class="players-slot-value">C<?= (int)$item['rank'] ?></span>
                <?php endif; ?>
            </button>
        <?php endforeach; ?>
        <?php for ($empty = (int)$inventory['used']; $empty < (int)$inventory['capacity']; $empty++): ?>
            <span class="players-slot players-slot-empty" aria-hidden="true"></span>
        <?php endfor; ?>
    </div>

    <dialog class="players-dialog" data-player-dialog data-source="<?= h($dataUrl) ?>" data-storage-name="<?= h($storageName) ?>"
            aria-labelledby="players-dialog-title">
        <header class="players-dialog-header">
            <h2 id="players-dialog-title" data-player-title>Vật phẩm</h2>
            <button class="secondary small" type="button" data-player-close aria-label="Đóng chi tiết vật phẩm">Đóng</button>
        </header>
        <div class="players-item-detail" data-player-preview hidden>
            <div class="players-item-image"><img data-detail-icon width="46" height="46" alt=""><span class="players-missing-icon" hidden></span></div>
            <div><strong data-detail-name></strong><p class="muted" data-detail-meta></p></div>
        </div>
        <?php if ($mayEdit): ?>
        <form method="post" action="<?= h(url($detailPath)) ?>" data-player-item-form>
            <?php live_fields('player_admin', $connection); ?>
            <input type="hidden" name="player_id" value="<?= (int)$detail['id'] ?>">
            <input type="hidden" name="storage" value="<?= h($storage) ?>">
            <input type="hidden" name="slot_group">
            <input type="hidden" name="slot">
            <input type="hidden" name="revision">
            <label class="field" data-player-operation-field><span>Thao tác</span>
                <select name="operation" data-player-operation>
                    <option value="add">Thêm vật phẩm</option>
                    <option value="edit">Chỉnh sửa</option>
                    <option value="replace">Thay bằng vật phẩm khác</option>
                    <option value="reset_item">Reset cấp vật phẩm</option>
                    <option value="delete">Xóa vật phẩm</option>
                </select>
            </label>
            <fieldset class="players-fields" data-player-select hidden disabled>
                <label class="field"><span>Nhóm vật phẩm</span>
                    <select data-player-catalog>
                        <?php foreach (PLAYER_ADMIN_CATALOGS as $group => $label): ?><option value="<?= $group ?>"><?= h($label) ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="field"><span>Tìm trong danh mục</span>
                    <input type="search" data-player-item-search placeholder="Tên hoặc ID vật phẩm" maxlength="100" autocomplete="off">
                </label>
                <label class="field"><span>Vật phẩm</span>
                    <select name="template" data-player-template required><option value="">Chọn vật phẩm</option></select>
                </label>
                <p class="muted" data-player-catalog-status role="status"></p>
                <div class="players-item-detail" data-player-template-preview hidden>
                    <div class="players-item-image"><img data-detail-icon width="46" height="46" alt=""><span class="players-missing-icon" hidden></span></div>
                    <div><strong data-detail-name></strong><p class="muted" data-detail-meta></p></div>
                </div>
                <div class="players-form-row">
                    <label class="field" data-template-field="quantity" hidden><span>Số lượng</span>
                        <input name="quantity" type="number" min="1" max="32000" value="1" required disabled></label>
                    <label class="field" data-template-field="tier" hidden><span>Cường hóa (+0–15)</span>
                        <input name="tier" type="number" min="0" max="15" value="0" required disabled></label>
                    <label class="field" data-template-field="rank" hidden><span data-rank-label>Cấp chế tạo</span>
                        <input name="rank" type="number" min="0" max="15" value="0" required disabled></label>
                    <label class="field" data-template-field="color" hidden><span>Phẩm chất</span>
                        <select name="color" disabled>
                            <option value="0">Trắng</option><option value="1">Xanh lá</option><option value="2">Xanh dương</option>
                            <option value="3">Vàng</option><option value="4">Tím</option><option value="5">Cam</option>
                        </select>
                    </label>
                </div>
                <label class="check" data-template-field="locked" hidden><input name="locked" type="checkbox" value="1" disabled> Khóa vật phẩm</label>
            </fieldset>
            <fieldset class="players-fields" data-player-edit hidden disabled>
                <div class="players-form-row">
                    <label class="field" data-edit-field="quantity" hidden><span>Số lượng</span>
                        <input name="quantity" type="number" min="1" max="32000" required disabled></label>
                    <label class="field" data-edit-field="item_level" hidden><span>Cấp yêu cầu</span>
                        <input name="item_level" type="number" min="0" max="32767" required disabled></label>
                    <label class="field" data-edit-field="tier" hidden><span>Cường hóa (+0–15)</span>
                        <input name="tier" type="number" min="0" max="15" required disabled></label>
                    <label class="field" data-edit-field="rank" hidden><span data-rank-label>Cấp chế tạo</span>
                        <input name="rank" type="number" min="0" max="15" required disabled></label>
                </div>
                <label class="check" data-edit-field="locked" hidden><input name="locked" type="checkbox" value="1" disabled> Khóa vật phẩm</label>
                <p class="muted" data-player-rank-note hidden>Đổi cấp tạo lại chỉ số theo công thức game.</p>
            </fieldset>
            <p data-player-operation-note class="players-operation-note" hidden></p>
            <?php live_password_field(); ?>
            <div class="players-form-actions">
                <button type="submit" data-player-save>Lưu thay đổi</button>
                <button type="button" class="secondary" data-player-close>Hủy</button>
            </div>
        </form>
        <?php endif; ?>
    </dialog>
    <noscript><p class="muted">Bật JavaScript để mở chi tiết ô đồ và thao tác vật phẩm.</p></noscript>
</section>
