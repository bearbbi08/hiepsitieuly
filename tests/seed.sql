-- Chạy ngay sau khi nhập hso_spk.sql vào CSDL trống, trước khi phục hồi
-- quản trị viên hoặc bật máy chủ. Chỉ đọc dữ liệu, không in nội dung riêng tư.
SET NAMES utf8mb4;
DELIMITER //
BEGIN NOT ATOMIC
  DECLARE expected_rows JSON DEFAULT '{
    "chiem_mo":16, "config_server":4, "event":6, "fashiontemplate":74,
    "item3":4812, "item4":328, "item5":33, "item7":494, "itemoption":191,
    "itemsell":19, "king_cup":1, "level":140, "loi_dai":8, "map_data":124,
    "maps":110, "mconfig":19, "mobs":220, "npc_data":33, "skills":1204,
    "web_settings":1
  }';
  DECLARE problem VARCHAR(128);
  DECLARE populated INT DEFAULT 0;

  IF (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()) <> 71
    OR (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()) <> 2 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Cần 71 bảng và 2 trigger trong CSDL SPARKS mới.';
  END IF;

  -- Mọi bảng ngoài danh sách trên phải trống, kể cả web_admins và account.
  FOR t IN (SELECT table_name AS tbl FROM information_schema.tables WHERE table_schema=DATABASE()) DO
    EXECUTE IMMEDIATE CONCAT('SELECT COUNT(*) INTO @rows_found FROM `', REPLACE(t.tbl,'`','``'), '`');
    IF @rows_found <> COALESCE(JSON_VALUE(expected_rows, CONCAT('$.', t.tbl)), 0) THEN
      SET problem = CONCAT('Sai số dòng hoặc có dữ liệu riêng trong bảng ', t.tbl);
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT=problem;
    END IF;
    IF @rows_found > 0 THEN SET populated = populated + 1; END IF;
  END FOR;

  IF populated <> JSON_LENGTH(expected_rows)
    OR EXISTS(SELECT 1 FROM mconfig WHERE id IN (1,2,3,4,5,6,8,11,12) AND data <> '')
    OR EXISTS(SELECT 1 FROM chiem_mo WHERE name_clan IS NOT NULL OR nhanban IS NOT NULL OR nhanban_save IS NOT NULL)
    OR EXISTS(SELECT 1 FROM loi_dai WHERE data <> '[]')
    OR EXISTS(SELECT 1 FROM `event` WHERE data IS NULL OR NOT JSON_VALID(data) OR data NOT REGEXP '^\\{"[a-z_]+":\\[\\](,"[a-z_]+":\\[\\])*\\}$')
    OR NOT EXISTS(SELECT 1 FROM web_settings WHERE id=1 AND JSON_LENGTH(value_json)=7
      AND JSON_CONTAINS_PATH(value_json,'all','$.registration_open','$.activation_fee','$.maintenance_enabled','$.server_name','$.title','$.operator','$.welcome')) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Kiểm tra lại cấu hình và dữ liệu sự kiện của bản công khai.';
  END IF;
  SELECT 'SPARKS OK' AS ket_qua, populated AS so_bang_co_du_lieu;
END//
DELIMITER ;
