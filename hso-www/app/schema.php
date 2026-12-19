<?php
function install_schema(): void {
    require_once __DIR__.'/npcs.php';
    npc_quest_schema();
    require_once __DIR__.'/maps.php';
    map_vip_schema();
    require_once __DIR__.'/game_auth_clients.php';
    $ddl = [
        'CREATE TABLE IF NOT EXISTS web_admins (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, session_version INT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS web_settings (id INT PRIMARY KEY, value_json MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS web_posts (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(180) NOT NULL, content MEDIUMTEXT NOT NULL, published TINYINT NOT NULL DEFAULT 1, pinned TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS web_audit (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor VARCHAR(100) NOT NULL, action VARCHAR(80) NOT NULL, target VARCHAR(150) NOT NULL, details MEDIUMTEXT NOT NULL, ip VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS web_login_attempts (bucket CHAR(64) PRIMARY KEY, attempts INT UNSIGNED NOT NULL, window_start BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        game_auth_client_schema_sql(),
        'CREATE TABLE IF NOT EXISTS web_live_commands (request_id CHAR(36) PRIMARY KEY, admin_id INT UNSIGNED NOT NULL, action VARCHAR(50) NOT NULL, target VARCHAR(150) NOT NULL, status VARCHAR(12) NOT NULL, payload_json MEDIUMTEXT NOT NULL, result_json MEDIUMTEXT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX(status), INDEX(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ];
    foreach ($ddl as $sql) db()->exec($sql);
    require_once __DIR__ . '/giftcodes.php';
    gift_schema_upgrade();
    require_once __DIR__ . '/equipment_reclaim.php';
    reclaim_schema();
    query('INSERT IGNORE INTO web_settings (id,value_json) VALUES (1,?)', [json_encode(defaults(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
}
