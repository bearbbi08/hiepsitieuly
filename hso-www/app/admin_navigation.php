<?php
/** Shared navigation: routes stay stable; grouping is presentation only. */
function admin_navigation_groups(): array {
    return [
        'config' => ['label'=>'Cấu hình','icon'=>'settings','items'=>[
            'maintenance.php'=>['Bảo trì website','shield'], 'settings.php'=>['Cấu hình website','settings'],
            'telegram.php'=>['Bot Telegram','bell'],
            'memory.php'=>['Dọn bộ nhớ','server'], 'live-commands.php'=>['Nhật ký lệnh game','terminal'],
            'audit.php'=>['Nhật ký thao tác','history'], 'posts.php'=>['Thông báo','bell'], 'security.php'=>['Mật khẩu admin','lock'],
        ]],
        'operations' => ['label'=>'Vận hành','icon'=>'activity','items'=>[
            'server-control.php'=>['Kết nối & điều khiển','server'], 'game-settings.php'=>['EXP & Sự kiện','spark'], 'asset-editor.php'=>['Thông số trang bị & pet','sliders'],
                'character-limits.php'=>['Giới hạn thuộc tính','shield'], 'npcs.php'=>['NPC & Nhiệm vụ','people'],
            'maps.php'=>['Quản lý MAP','map'], 'boss-spawns.php'=>['Quản lý Boss','target'],
            'battlefield.php'=>['Quản lý chiến trường','swords'], 'medal-drops.php'=>['Rơi nguyên liệu mề đay','gem'],
        ]],
        'resources' => ['label'=>'Tài nguyên','icon'=>'layers','items'=>[
            'players.php'=>['Người chơi','people'], 'coin-topups.php'=>['Đối soát nạp Coin','coin'],
            'shop-coin.php'=>['Shop Coin','shop'], 'shop-bang.php'=>['Shop Bang','shop'], 'shared-accounts.php'=>['Tài khoản liên game','lock'],
            'giftcodes.php'=>['Giftcode','ticket'], 'backup.php'=>['Sao lưu dữ liệu','database'],
        ]],
    ];
}
function admin_player_management_sections(): array {
    return [
        'players.php' => ['label' => 'Nhân vật', 'detail' => 'Cấp, EXP và kho đồ', 'icon' => 'people'],
        'accounts.php' => ['label' => 'Tài khoản game', 'detail' => 'Tạo, duyệt và khóa', 'icon' => 'shield'],
        'coins.php' => ['label' => 'Nạp & Chỉnh Coin', 'detail' => 'Số dư tài khoản', 'money' => ['coin']],
        'player-wallet.php' => ['label' => 'Vàng & Ngọc', 'detail' => 'Ví từng nhân vật', 'money' => ['gold', 'gem']],
        'buff-items.php' => ['label' => 'Buff vật phẩm', 'detail' => 'Cấp và thu hồi đồ', 'icon' => 'gift'],
    ];
}

function admin_currency_icon(string $currency, int $size = 26): string {
    if (!in_array($currency, ['coin', 'gold', 'gem'], true)) return '';
    return '<img class="player-money-icon" src="' . h(url('public/player-money/' . $currency . '.png'))
        . '" alt="" width="' . $size . '" height="' . $size . '">';
}

function admin_navigation_context(string $page): array {
    foreach (admin_navigation_groups() as $id=>$group) if (isset($group['items'][$page])) return ['id'=>$id,'group'=>$group['label'],'page'=>$group['items'][$page][0]];
    return ['id'=>'','group'=>'Trung tâm quản trị','page'=>'Tổng quan'];
}
function admin_icon(string $name, string $class=''): string {
    $paths = [
        'home'=>'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1Z"/>',
        'settings'=>'<path d="m10 3-.5 2a7 7 0 0 0-2 1.2L5.5 6l-2 3.5L5 11a7 7 0 0 0 0 2l-1.5 1.5 2 3.5 2-.2a7 7 0 0 0 2 1.2l.5 2h4l.5-2a7 7 0 0 0 2-1.2l2 .2 2-3.5L19 13a7 7 0 0 0 0-2l1.5-1.5-2-3.5-2 .2a7 7 0 0 0-2-1.2L14 3Z"/><circle cx="12" cy="12" r="3"/>',
        'shield'=>'<path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6Z"/><path d="m8 12 3 3 5-6"/>',
        'server'=>'<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01M16 6.5h2M16 17.5h2M12 10v4"/>',
        'terminal'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="m7 9 3 3-3 3m6 0h4"/>',
        'history'=>'<path d="M3 11a9 9 0 1 1 2 7M3 5v6h6m3-4v5l3 2"/>',
        'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"/>',
        'lock'=>'<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>',
        'activity'=>'<path d="M2 12h4l3-8 6 16 3-8h4"/>',
        'spark'=>'<path d="m13 2-3 7-7 3 7 3 3 7 3-7 6-3-6-3Zm-9 1v4M2 5h4"/>',
        'people'=>'<circle cx="9" cy="7" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3m2-17a3 3 0 0 1 0 6m1 4a5 5 0 0 1 3 4v3"/>',
        'map'=>'<path d="m3 5 6-2 6 2 6-2v16l-6 2-6-2-6 2Zm6-2v16m6-14v16"/>',
        'target'=>'<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/><path d="m12 12 8-8m-4 0h4v4"/>',
        'swords'=>'<path d="m3 3 5 1 10 12-3 3L4 8Zm12 13 5 5m-7-3 6-6M21 3l-5 1-3 4M3 21l6-6"/>',
        'gem'=>'<path d="m3 8 4-5h10l4 5-9 13Zm0 0h18M7 3l5 18 5-18"/>',
        'layers'=>'<path d="m12 3 10 5-10 5L2 8Zm-9 10 9 5 9-5M3 18l9 5 9-5"/>',
        'coin'=>'<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 4 16 4 16 0V6M4 12v6c0 4 16 4 16 0v-6"/>',
        'shop'=>'<path d="M3 10h18l-2-7H5Zm1 0v11h16V10M9 21v-7h6v7"/>',
        'gift'=>'<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13m0-13H8a3 3 0 1 1 3-3Zm0 0h4a3 3 0 1 0-3-3Z"/>',
        'ticket'=>'<path d="M3 6h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4Zm12 0v2m0 3v2m0 3v2"/>',
        'database'=>'<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v7c0 4 16 4 16 0V5M4 12v7c0 4 16 4 16 0v-7"/>',
        'arrow'=>'<path d="M5 12h14m-5-5 5 5-5 5"/>',
        'refresh'=>'<path d="M20 7v5h-5M4 17v-5h5M20 12a8 8 0 0 0-14-5M4 12a8 8 0 0 0 14 5"/>',
        'chevron'=>'<path d="m8 10 4 4 4-4"/>',
        'menu'=>'<path d="M4 6h16M4 12h16M4 18h16"/>',
        'motion'=>'<path d="m10 4 10 8-10 8ZM3 6h3M2 12h4M3 18h3"/>',
        'logout'=>'<path d="M9 3H4v18h5m5-5 4-4-4-4m-6 4h13"/>',
    ];
    return '<svg class="admin-icon '.h($class).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??$paths['layers']).'</svg>';
}
