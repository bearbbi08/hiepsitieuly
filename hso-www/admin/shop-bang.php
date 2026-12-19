<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/live_game.php';

function guild_shop_url(array $params = [], string $anchor = ''): string {
    return url('admin/shop-bang.php' . ($params ? '?' . http_build_query($params) : '') . $anchor);
}

function guild_shop_price_label(string $price): string {
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $price);
}

function guild_shop_price(string $currency): string {
    $raw = input('price');
    if (!preg_match('/^[0-9]{1,19}$/D', $raw)) {
        throw new InvalidArgumentException('Nhập giá nguyên từ 0 trở lên, liền số.');
    }
    $price = ltrim($raw, '0') ?: '0';
    $maximum = $currency === 'gold' ? '9223372036854775807' : '2147483647';
    if (strlen($price) > strlen($maximum) || (strlen($price) === strlen($maximum) && strcmp($price, $maximum) > 0)) {
        throw new InvalidArgumentException('Giá vượt giới hạn quỹ bang. Tối đa ' . guild_shop_price_label($maximum) . '.');
    }
    return $price;
}

function guild_shop_currency_label(string $currency): string {
    return $currency === 'gold' ? 'Vàng' : 'Ngọc';
}

function guild_shop_image(array $item): void {
    $src = url('admin/player-data.php?' . http_build_query(['icon' => (int)$item['icon']]));
    echo '<span class="guild-shop-icon"><img src="' . h($src) . '" alt="" loading="lazy" width="46" height="46"></span>';
}

function guild_shop_matches(array $item, string $search): bool {
    if ($search === '' || (ctype_digit($search) && (string)$item['id'] === $search)) return true;
    return function_exists('mb_stripos')
        ? mb_stripos((string)$item['name'], $search, 0, 'UTF-8') !== false
        : stripos((string)$item['name'], $search) !== false;
}

$error = '';
if (is_post()) {
    check_csrf();
    try {
        $revision = input('revision');
        $currency = input('currency');
        $mode = input('mode');
        if (!preg_match('/^[a-f0-9]{64}$/D', $revision)) throw new InvalidArgumentException('Tải lại danh sách Shop Bang.');
        if (!in_array($currency, ['gold', 'gem'], true)) throw new InvalidArgumentException('Chọn Vàng hoặc Ngọc.');
        if (!in_array($mode, ['add', 'edit'], true)) throw new InvalidArgumentException('Chọn thao tác thêm hoặc sửa giá.');
        $id = live_number('item_id', 0, 32767, 'ID vật phẩm');
        $message = live_submit('guild_shop_upsert', [
            'revision' => $revision,
            'item_id' => $id,
            'price' => guild_shop_price($currency),
            'currency' => $currency,
            'mode' => $mode,
        ], 'shop_bang:' . $id);
        flash($message, str_contains($message, 'chưa rõ') ? 'warn' : 'success');
        redirect('admin/shop-bang.php?edit=' . $id . '#gia-ban');
    } catch (InvalidArgumentException | RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$connection = null;
$shop = null;
$connectError = '';
try {
    $connection = live_read('/v1/guild-shop');
    $shop = $connection['guild_shop'];
} catch (InvalidArgumentException | RuntimeException $exception) {
    $connectError = $exception->getMessage() === 'Không tìm thấy.'
        ? 'Game đang dùng bản chưa có Shop Bang. Chép JAR Shop Bang rồi khởi động lại game.'
        : $exception->getMessage();
}

$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (text_length($query) > 100) $query = '';
$preserveSearch = $query !== '' ? ['q' => $query] : [];
$sold = $shop['items'] ?? [];
$available = $shop['available'] ?? [];
$selected = null;
$mode = array_key_exists('add', $_GET) ? 'add' : 'edit';
$selectedId = filter_var($_GET[$mode] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 32767]]);
if ($selectedId !== false) {
    foreach ($mode === 'edit' ? $sold : $available as $item) {
        if ((int)$item['id'] === $selectedId) { $selected = $item; break; }
    }
}
$price = $selected ? (string)$selected['price'] : '';
$currency = $selected['currency'] ?? 'gold';
if ($error !== '' && $selected && input('item_id') === (string)$selected['id']) {
    $price = input('price');
    if (in_array(input('currency'), ['gold', 'gem'], true)) $currency = input('currency');
}

$pageTitle = 'Shop Bang';
$pageDescription = 'Chỉnh giá bán bằng Vàng hoặc Ngọc và thêm vật phẩm vào Kho Bang.';
$adminPage = 'shop-bang.php';
$pageStyles = ['public/live-admin.css?v=1', 'public/shop-bang.css?v=1'];
$pageScripts = ['public/live-admin.js?v=1'];
require dirname(__DIR__) . '/app/admin_header.php';
?>

<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if ($connection): live_connection($connection, ''); else: ?>
    <div class="alert error" role="alert"><?= h($connectError) ?> <a href="<?= h(url('admin/server-control.php')) ?>">Kết nối &amp; điều khiển</a></div>
<?php endif; ?>

<?php if ($shop): ?>
    <?php if ($selected): ?>
        <section class="panel guild-shop-editor" id="gia-ban">
            <div class="guild-shop-selected">
                <?php guild_shop_image($selected); ?>
                <div>
                    <h2><?= $mode === 'add' ? 'Thêm vào Shop Bang' : 'Sửa giá bán' ?></h2>
                    <p><?= h($selected['name']) ?> <span class="muted">#<?= (int)$selected['id'] ?></span></p>
                </div>
            </div>
            <form method="post" action="<?= h(guild_shop_url([$mode => (int)$selected['id']] + $preserveSearch, '#gia-ban')) ?>" data-live-submit>
                <?php live_fields('guild_shop_upsert', $connection); ?>
                <input type="hidden" name="revision" value="<?= h($shop['revision']) ?>">
                <input type="hidden" name="mode" value="<?= h($mode) ?>">
                <input type="hidden" name="item_id" value="<?= (int)$selected['id'] ?>">
                <div class="split">
                    <label class="field"><span>Giá mỗi vật phẩm</span><input type="text" inputmode="numeric" pattern="[0-9]{1,19}" maxlength="19" name="price" value="<?= h($price) ?>" required></label>
                    <label class="field"><span>Loại tiền</span><select name="currency">
                        <option value="gold" <?= $currency === 'gold' ? 'selected' : '' ?>>Vàng</option>
                        <option value="gem" <?= $currency === 'gem' ? 'selected' : '' ?>>Ngọc</option>
                    </select></label>
                </div>
                <?php live_password_field(); ?>
                <div class="guild-shop-actions">
                    <button type="submit"><?= $mode === 'add' ? 'Thêm vật phẩm' : 'Lưu giá bán' ?></button>
                    <a class="btn secondary" href="<?= h(guild_shop_url($preserveSearch)) ?>">Đóng</a>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <section class="panel">
        <header class="guild-shop-heading">
            <h2>Đang bán <span class="tag"><?= count($sold) ?> vật phẩm</span></h2>
            <a class="btn secondary" href="#them-vat-pham">Thêm vật phẩm</a>
        </header>
        <form method="get" action="<?= h(guild_shop_url()) ?>" class="guild-shop-filter" role="search">
            <label class="field"><span>Tìm vật phẩm</span><input type="search" name="q" value="<?= h($query) ?>" maxlength="100" placeholder="Nhập tên hoặc ID"></label>
            <button type="submit">Tìm</button>
            <?php if ($query !== ''): ?><a class="btn secondary" href="<?= h(guild_shop_url()) ?>">Xóa lọc</a><?php endif; ?>
        </form>
        <?php $foundSold = array_filter($sold, static fn(array $item): bool => guild_shop_matches($item, $query)); ?>
        <div class="guild-shop-grid">
            <?php foreach ($foundSold as $item): ?>
                <article class="guild-shop-item">
                    <?php guild_shop_image($item); ?>
                    <div class="guild-shop-item-text">
                        <h3><?= h($item['name']) ?></h3>
                        <small class="muted">ID <?= (int)$item['id'] ?></small>
                        <p class="guild-shop-price <?= $item['currency'] === 'gold' ? 'is-gold' : 'is-gem' ?>"><?= h(guild_shop_price_label((string)$item['price'])) ?> <?= h(guild_shop_currency_label($item['currency'])) ?></p>
                    </div>
                    <a class="btn secondary guild-shop-select" href="<?= h(guild_shop_url(['edit' => (int)$item['id']] + $preserveSearch, '#gia-ban')) ?>" aria-label="Sửa giá <?= h($item['name']) ?>">Sửa giá</a>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if (!$foundSold): ?><p class="muted">Chưa có vật phẩm đang bán khớp từ khóa.</p><?php endif; ?>
    </section>

    <section class="panel" id="them-vat-pham">
        <header class="guild-shop-heading"><h2>Thêm vật phẩm</h2></header>
        <p class="section-note">Thú cưỡi vĩnh viễn từ dữ liệu game, có thể sử dụng trong Kho Bang.</p>
        <?php $foundAvailable = array_filter($available, static fn(array $item): bool => guild_shop_matches($item, $query)); ?>
        <div class="guild-shop-grid">
            <?php foreach ($foundAvailable as $item): ?>
                <article class="guild-shop-item">
                    <?php guild_shop_image($item); ?>
                    <div class="guild-shop-item-text"><h3><?= h($item['name']) ?></h3><small class="muted">ID <?= (int)$item['id'] ?></small></div>
                    <a class="btn secondary guild-shop-select" href="<?= h(guild_shop_url(['add' => (int)$item['id']] + $preserveSearch, '#gia-ban')) ?>" aria-label="Thêm <?= h($item['name']) ?>">Chọn</a>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if (!$foundAvailable): ?><p class="muted"><?= $query !== '' ? 'Chưa có vật phẩm thêm mới khớp từ khóa.' : 'Các thú cưỡi tương thích đã có trong Shop Bang.' ?></p><?php endif; ?>
    </section>
<?php endif; ?>

<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
