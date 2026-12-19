<?php
require_once __DIR__.'/admin_navigation.php';
$activeAdminPage=$adminPage??basename((string)($_SERVER['SCRIPT_NAME']??'index.php'));
$playerManagementSections = function_exists('admin_player_management_sections') ? admin_player_management_sections() : [];
$playerManagementCurrent = $playerManagementSections[$activeAdminPage] ?? null;
$sidebarAdminPage = $playerManagementCurrent ? 'players.php' : $activeAdminPage;
$adminContext = admin_navigation_context($sidebarAdminPage);
$adminHeading = $playerManagementCurrent ? 'Người chơi' : $pageTitle;
$adminBrowserTitle = $playerManagementCurrent ? $playerManagementCurrent['label'] . ' · Người chơi' : $pageTitle;
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?= h($adminBrowserTitle) ?> · SPARKS Admin</title><link rel="icon" href="<?= h(url('public/images/logo/obito.png')) ?>"><link rel="stylesheet" href="<?= h(url('public/site.css')) ?>"><link rel="stylesheet" href="<?= h(url('public/admin-shell.css?v=1')) ?>"><script defer src="<?= h(url('public/site.js')) ?>"></script><script defer src="<?= h(url('public/admin-shell.js?v=1')) ?>"></script><?php foreach (($pageStyles??[]) as $asset):?><link rel="stylesheet" href="<?= h(url($asset)) ?>"><?php endforeach;?>
<?php if ($playerManagementCurrent): ?><link rel="stylesheet" href="<?= h(url('public/player-management.css?v=1')) ?>"><?php endif; ?>
<?php foreach (($pageScripts??[]) as $asset):?><script defer src="<?= h(url($asset)) ?>"></script><?php endforeach;?></head>
<body class="admin-body admin-shell"><a class="admin-skip" href="#admin-content">Đi tới nội dung</a><div class="admin-layout">
<aside class="admin-sidebar"><div class="admin-brand-row"><a class="brand" href="<?= h(url('admin/')) ?>"><img src="<?= h(url('logo.png?v=2')) ?>" width="184" height="85" alt="Hiệp Sĩ Tiểu Ly"></a><button type="button" class="admin-menu-toggle" aria-controls="admin-sidebar-panel" aria-expanded="true" data-admin-menu><?= admin_icon('menu') ?><span>Danh mục</span></button></div><p class="admin-label">Trung tâm quản trị</p>
<div class="admin-sidebar-panel" id="admin-sidebar-panel"><nav class="admin-nav" aria-label="Quản trị"><a class="admin-overview-link <?= $activeAdminPage==='index.php'?'active':'' ?>" href="<?= h(url('admin/index.php')) ?>" <?= $activeAdminPage==='index.php'?'aria-current="page"':'' ?>><?= admin_icon('home') ?><span>Tổng quan</span></a>
<?php (static function(string $activeAdminPage,array $adminContext): void { foreach(admin_navigation_groups() as $navGroupId=>$navGroup):$activeNavGroup=$adminContext['id']===$navGroupId;?>
<details class="admin-nav-group" data-admin-nav-group="<?= $navGroupId ?>" data-has-current="<?= $activeNavGroup?'true':'false' ?>" <?= $activeNavGroup||($adminContext['id']===''&&$navGroupId==='operations')?'open':'' ?>><summary><?= admin_icon($navGroup['icon']) ?><span><?= h($navGroup['label']) ?></span><small><?= count($navGroup['items']) ?></small><?= admin_icon('chevron','admin-nav-chevron') ?></summary><div class="admin-nav-items"><?php foreach($navGroup['items'] as $navFile=>[$navName,$navIcon]):?><a class="<?= $activeAdminPage===$navFile?'active':'' ?>" href="<?= h(url('admin/'.$navFile)) ?>" <?= $activeAdminPage===$navFile?'aria-current="page"':'' ?>><?= admin_icon($navIcon) ?><span><?= h($navName) ?></span><?php if($activeAdminPage===$navFile):?><i class="admin-current-dot" aria-hidden="true"></i><?php endif;?></a><?php endforeach;?></div></details>
<?php endforeach; })($sidebarAdminPage,$adminContext);?></nav><div class="sidebar-foot"><a href="<?= h(url()) ?>">Xem website <?= admin_icon('arrow') ?></a><a href="<?= h(url('admin/logout.php')) ?>"><?= admin_icon('logout') ?> Đăng xuất admin</a></div></div></aside>
<main class="admin-main<?= $playerManagementCurrent ? ' player-management-main' : '' ?>" id="admin-content">
<header class="admin-top<?= $playerManagementCurrent ? ' player-management-header' : '' ?>"><div><p class="admin-breadcrumb"><?= h($adminContext['group']) ?> <span>/</span> <?= h($playerManagementCurrent['label'] ?? $adminContext['page']) ?></p><h1><?= h($adminHeading) ?></h1><p class="muted"><?= h($pageDescription??'') ?></p></div><div class="admin-toolbar"><button type="button" class="admin-motion-toggle" data-admin-motion aria-pressed="false" hidden><?= admin_icon('motion') ?><span>Chuyển động: Bật</span></button><span class="tag admin-profile">Admin · <?= h($currentAdmin['username']) ?></span></div></header>
<?php if ($playerManagementCurrent): ?>
<nav class="player-management-sections" aria-label="Chức năng quản lý người chơi">
    <?php foreach ($playerManagementSections as $playerRoute => $playerSection):
        $isPlayerSection = $playerRoute === $activeAdminPage;
        $isLegacyWalletAnchor = $activeAdminPage === 'buff-items.php' && $playerRoute === 'player-wallet.php';
    ?>
    <a class="player-management-tab" href="<?= h(url('admin/' . $playerRoute)) ?>"
        <?= $isPlayerSection ? 'aria-current="page"' : '' ?>
        <?= $isLegacyWalletAnchor ? 'id="player-wallet"' : '' ?>>
        <span class="player-management-tab-icon<?= isset($playerSection['money']) ? ' is-money' : '' ?>">
            <?php if (isset($playerSection['money'])): ?>
                <?php foreach ($playerSection['money'] as $playerMoney): ?>
                    <?= admin_currency_icon($playerMoney) ?>
                <?php endforeach; ?>
            <?php else: ?>
                <?= admin_icon($playerSection['icon']) ?>
            <?php endif; ?>
        </span>
        <span class="player-management-tab-text">
            <strong><?= h($playerSection['label']) ?></strong>
            <small><?= h($playerSection['detail']) ?></small>
        </span>
    </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php messages(); ?>
