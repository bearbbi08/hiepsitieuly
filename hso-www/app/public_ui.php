<?php
/** Shared presentation for player pages; authentication stays in bootstrap. */
function site_icon(string $name,string $class=''): string {
    static $paths=[
        'home'=>'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1Z"/>',
        'download'=>'<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>',
        'arrow'=>'<path d="M4 12h16m-6-6 6 6-6 6"/>',
        'user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
        'users'=>'<circle cx="9" cy="7" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3m2-17a3 3 0 0 1 0 6m1 4a5 5 0 0 1 3 4v3"/>',
        'lock'=>'<rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>',
        'eye'=>'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'=>'<path d="m3 3 18 18M10 5a12 12 0 0 1 12 7 18 18 0 0 1-4 4M6 6a18 18 0 0 0-4 6s4 7 10 7a12 12 0 0 0 4-1m-6-8a3 3 0 0 0 4 4"/>',
        'spark'=>'<path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5Z"/>',
        'gift'=>'<rect x="3" y="8" width="18" height="4" rx="2"/><path d="M5 12v9h14v-9M12 8v13m0-13H8a3 3 0 1 1 3-3Zm0 0h4a3 3 0 1 0-3-3Z"/>',
        'trophy'=>'<path d="M8 3h8v6a4 4 0 0 1-8 0Zm0 2H4v3a4 4 0 0 0 4 4m8-7h4v3a4 4 0 0 1-4 4m-4 1v5m-4 3h8m-6-3h4v3"/>',
        'shield'=>'<path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6Z"/><path d="m8 12 3 3 5-6"/>',
        'copy'=>'<rect x="8" y="8" width="12" height="13" rx="2"/><path d="M16 8V3H3v13h5"/>',
        'coin'=>'<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 4 16 4 16 0V6M4 12v6c0 4 16 4 16 0v-6"/>',
        'card'=>'<rect x="2" y="4" width="20" height="16" rx="3"/><path d="M2 9h20M6 15h4"/>',
        'bank'=>'<path d="m3 8 9-5 9 5ZM5 10v8m7-8v8m7-8v8M3 21h18"/>',
        'news'=>'<path d="M4 3h13v17a1 1 0 0 0 2 0V8h3v12a3 3 0 0 1-3 3H5a3 3 0 0 1-3-3V3Zm3 4h7M7 11h7m-7 4h7"/>',
        'chevron'=>'<path d="m6 9 6 6 6-6"/>',
        'motion'=>'<path d="m10 4 10 8-10 8ZM3 6h3M2 12h4M3 18h3"/>',
        'logout'=>'<path d="M9 3H4v18h5m5-5 4-4-4-4m-6 4h13"/>',
        'help'=>'<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 1 1 4 3c-1 .5-1 1-1 2m0 3h.01"/>',
    ];
    $key=isset($paths[$name])?$name:'spark';
    return '<svg class="site-icon site-icon-'.$key.' '.h($class).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$paths[$key].'</svg>';
}
function site_platforms(): array {
    return [
        'android'=>['name'=>'Android','file'=>'APK','image'=>'android.png','description'=>'Dành cho điện thoại và máy tính bảng Android.'],
        'java'=>['name'=>'Java / J2ME','file'=>'JAR','image'=>'jar.png','description'=>'Dành cho thiết bị hoặc trình giả lập Java.'],
        'pc'=>['name'=>'Windows PC','file'=>'PC','image'=>'PC.png','description'=>'Trải nghiệm game trên máy tính Windows.'],
        'ios'=>['name'=>'iPhone / iPad','file'=>'iOS','image'=>'ip.png','description'=>'Phiên bản dành cho thiết bị iOS.'],
    ];
}
function site_auth_intro(bool $register=false): void {
    $config=settings();
    ?>
    <aside class="auth-story" aria-label="Giới thiệu tài khoản" data-motion-scene>
        <img class="auth-art" src="<?= h(url('public/images/bg/banner/4.png')) ?>" width="1366" height="768" alt="" decoding="async">
        <div class="auth-story-content"><span class="eyebrow"><?= site_icon('spark') ?> <?= h($config['server_name']) ?></span>
        <h2><?= $register?'Khởi đầu một<br> hành trình mới.':'Chào mừng<br> hiệp sĩ trở lại.' ?></h2>
        <p><?= $register?'Tạo tài khoản, theo dõi trạng thái duyệt và sẵn sàng bước vào thế giới hiệp sĩ.':'Đăng nhập để quản lý tài khoản, xem số dư và theo dõi trạng thái duyệt của bạn.' ?></p>
        <a class="story-link" href="<?= h(url('#tai-game')) ?>">Chọn phiên bản game <?= site_icon('arrow') ?></a></div>
        <?php if (!$register): ?>
            <div class="auth-story-note"><?= site_icon('shield') ?><span>Tài khoản mới cần kích hoạt trước khi tạo nhân vật và chơi game.</span></div>
        <?php endif; ?>
    </aside>
    <?php
}

function site_telegram_activation(string $username): void
{
    require_once __DIR__ . '/telegram_queue.php';
    $botLink = telegram_player_bot_link();
    ?>
    <p>Mở chat riêng với bot Telegram của game, bấm <strong>Bắt đầu</strong> rồi gửi tên đăng nhập <strong><?= h($username) ?></strong>. Bot sẽ duyệt tài khoản và gửi giftcode công khai còn lượt.</p>
    <?php if ($botLink !== ''): ?>
        <a class="btn" href="<?= h($botLink) ?>" target="_blank" rel="noopener noreferrer">Mở bot Telegram <?= site_icon('arrow') ?></a>
    <?php endif; ?>
    <?php
}
