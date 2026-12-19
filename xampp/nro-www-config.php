<?php
declare(strict_types=1);

return [
    // null detects /nro or the web root from the route.
    'base_path' => null,
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'rto',
        'user' => '',
        'password' => '',
    ],
    'hso' => [
        'endpoint' => 'http://127.0.0.1:8080/api/game-auth.php',
        'registration' => 'http://127.0.0.1:8080/pages/dangky.php',
        'home' => 'http://127.0.0.1:8080/',
        'code' => 'nro-web',
        'key' => '',
		'wallet_endpoint' => 'http://127.0.0.1:8080/api/game-wallet.php',
		'wallet_key' => '',
		'coin_topup' => 'http://127.0.0.1:8080/napatm.php',
    ],
    'game' => [
        'server_id' => 1,
		'server_name' => 'SPARKS',
        'ops_port' => 707,
        'ops_key' => '',
		'icon_dir' => 'C:/Games/RONGTHANONLINE-FULL/server/resources/icon',
		'shop_catalog_dir' => 'C:/Games/RONGTHANONLINE-FULL/server/nro-web-ops/shop-catalog',
	'giftcode_columns' => [
		'remaining' => 'ten_cot_luot_con_lai',
		'member' => 'ten_cot_mo_thanh_vien',
		'vip' => 'ten_cot_vip',
	],
	'shop_npc_map' => [
		'MA_SHOP_TREN_WEB' => 29,
	],
    ],
    // Add only IPs of proxies you operate that overwrite X-Forwarded-Proto.
    'trusted_proxies' => [],
];
