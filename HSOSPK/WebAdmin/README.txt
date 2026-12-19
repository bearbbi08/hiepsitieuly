SPARKS • Máy chủ Java và cầu nối quản trị
========================================

Cài và chạy trên Windows
------------------------
1. Mở thư mục gốc của dự án, chạy CAI-DAT.bat và chờ thông báo sẵn sàng.
2. Những lần sau, dùng CHAY-GAME.bat. Mở http://127.0.0.1:8080/ để xem web.
3. Dùng DUNG-GAME.bat để lưu dữ liệu trước khi thoát hoặc cập nhật.

Xem ../../README.md để biết chi tiết. Trang quản trị tiếp tục dùng thông tin
đăng nhập cũ. Không đưa hso.conf, các tệp .properties và .private lên mạng.

Cổng mặc định trên máy
----------------------
• 19129  Máy chủ game.
• 19130  Cầu nối quản trị, chỉ nghe trên 127.0.0.1.
• 19131  Bộ điều khiển Java, chỉ nghe trên 127.0.0.1.
• 13306  MariaDB. Ví dụ cấu hình trong hso.conf.example ở thư mục cha.

Máy chủ game chỉ nhận kết nối nội bộ theo mặc định. Nếu cần cho thiết bị
khác kết nối, đặt SPARKS_ALLOW_LAN=1 trước khi khởi động. Khi đó cổng
19129 lắng nghe trên mọi giao diện mạng. Giới hạn truy cập bằng tường lửa
theo phạm vi mong muốn. Hai cổng quản trị vẫn chỉ hoạt động trên máy chủ.

Chạy trực tiếp khi phát triển
------------------------------
Mở thư mục HSOSPK và kiểm tra MariaDB, tài nguyên trong data, hso.conf,
web-admin.properties và server-control.properties đã sẵn sàng.

• WebAdmin/run-server-control.bat bật bộ điều khiển, chờ lệnh từ trang quản trị.
• WebAdmin/run-web-admin.bat bật game cùng cầu nối trực tiếp.
• Chọn một trong hai cách, tránh chạy song song với CHAY-GAME.bat.
• Trên Linux, tập lệnh .sh tương ứng yêu cầu Bash và Java 17 trở lên.
• Các tệp web-admin.properties và server-control.properties chứa khóa nội bộ.
  Giữ chúng ngoài thư mục gốc của web. Giữ data/web_admin/requests qua các
  lần khởi động để máy chủ nhận biết lệnh đã xử lý.

Biên dịch khi sửa mã
--------------------
Hai JAR có sẵn để chạy. Dừng game và sao lưu hai JAR trước khi biên dịch.
Bộ cài Windows đã kèm JDK. Nếu dùng Linux, thêm JDK 17 trở lên vào PATH.
Chạy WebAdmin/build.bat trên Windows hoặc WebAdmin/build.sh trên Linux
từ thư mục HSOSPK. Tập lệnh biên dịch src/main/java, cập nhật JAR máy chủ,
sau đó cập nhật các lớp tương thích liệt kê trong WebAdmin/build-sources.txt.

Bản gốc chứa một số lớp mới hơn mã nguồn kèm theo và thiếu mã nguồn của
GuildShop, GuildShopConfig, LockedAccountRewards, LockedRewardMailbox,
LockedRewardShares, PlayerAdmin và PlayerInventoryAdmin. Giữ cả hai JAR
trong dự án khi biên dịch ngoại tuyến. Các lớp khác phiên bản được giữ
trong JAR để bảo toàn chức năng quản trị. Không chạy mvn clean trong
thư mục HSOSPK vì lệnh này xóa JAR máy chủ đi kèm trong target.

Nhật ký của bản gốc
-------------------
Các ghi chú bên dưới mô tả bản cũ. Một số tài liệu, đường dẫn và bộ cài cũ
không có trong gói này. Khi cài đặt, làm theo ../../README.md.

22/11 — Các file SQL nâng cấp đã gom vào ../Database/UPGRADE_SPARKS.sql.
Bộ cài Ubuntu nhận .sql/.sql.gz và chạy nâng cấp schema sau khi nhập.
Xem ../Database/README.md và ../HUONG_DAN_UBUNTU_PROXMOX.md.

22/11 — Điều khiển server bằng web. Dừng game cũ, mở run-server-control.bat
và giữ cửa sổ này chạy. Vào Vận hành → Kết nối & điều khiển để chọn
đường dẫn và bật game. Xem ../CAP_NHAT_DIEU_KHIEN_SERVER.txt.

22/11 — Vàng & Ngọc: JAR mới tự chuẩn bị database ví trước khi mở
cổng game. Khi game thiếu quyền, xem hướng dẫn trong
../CAP_NHAT_VANG_NGOC.txt. Cầu nối báo wallet_version=1 khi ví sẵn sàng.

MỚI 17/11: Giới hạn thuộc tính theo admin, % tối đa 100%, hồi/hút
HP–MP chỉ bù phần thiếu. Đọc ../CAP_NHAT_GIOI_HAN_THUOC_TINH_HP_MP.txt.
Dùng JAR mới + 9 file web, restart một lần; giữ data và database.
Source/build đã thêm Body2, Service, MainObject, Option, CharacterStatLimits.

SỬA NÚT NHẬN NHIỆM VỤ: NPC -> Thông tin nhiệm vụ hiện trực tiếp
Nhận nhiệm vụ: [tên], trạng thái và lượt nhận riêng từng nhân vật.
Đọc SUA_LOI_NPC_NHAN_NHIEM_VU.txt; từ bản NPC ba mục chỉ thay JAR
WebAdmin và restart game một lần, giữ data và database hiện tại.

NPC BA MỤC: Thông tin nhiệm vụ / Góp nguyên liệu / Đổi quà. Góp từng
phần, đủ thì tự chế biến; nhận thành phẩm rồi đổi vàng/Coin/ngọc/Tinh Tú.
Đọc CAP_NHAT_NPC_BA_MUC_TU_CHE_BIEN.txt; thay BẢY file WWW + JAR,
restart một lần. Giữ data và database, không nhập lại SQL gốc.

API npc_workflow_version=1 bổ sung menu tách riêng, góp từng phần và quà
trang bị. Giữ các bảng NPC cũ; trạng thái contributing lưu tiến độ đã góp.

Lính/nhà chiến trường: API battle_units_version=1, chỉnh chỉ số theo
map/loại, áp dụng lần mở trận/hồi sinh kế tiếp; rơi đồ theo nguồn lính/nhà
áp dụng lượt hạ tiếp theo. Giữ data/battle_units.json; đọc
CAP_NHAT_LINH_NHA_CHIEN_TRUONG.txt để cập nhật SÁU file WWW + JAR.

Chế biến nhiệm vụ sự kiện: npc_craft_version=1, nhận/bắt đầu/chờ/nhận
thành phẩm/đổi quà tách riêng, thời gian và mỗi bước lưu bền vững. Đọc
CAP_NHAT_NHIEM_VU_CHE_BIEN.txt ở ngoài để cập nhật WWW/JAR và tạo bảng
web_npc_craft_jobs; giữ cả database + data khi sao lưu hoặc chuyển máy.

Rơi sự kiện: API event_drop_version=1; danh sách/tỷ lệ/số lượng riêng
cho sự kiện 1–6. Giữ data/event_drops.json; đọc hướng dẫn
CAP_NHAT_VAT_PHAM_ROI_SU_KIEN.txt ở ngoài để cập nhật WWW và JAR.
Đổi EXP/sự kiện trong hso.conf vẫn cần restart game.

NPC & nhiệm vụ: quản lý NPC/chức năng, nhiệm vụ diệt quái/nộp đồ/nấu theo
công thức, nguyên liệu và phí. API npc_admin_version=1, npc_recipe_version=1.
Đọc CAP_NHAT_NPC_NHIEM_VU.txt và CAP_NHAT_NGUYEN_LIEU_NHIEM_VU.txt ở ngoài;
cập nhật cả WWW/JAR, restart một lần. Giữ data/npc_admin.json và database.

Thư mục này đặt bên cạnh hso.conf trong server SPARKS, ngoài htdocs.

Quản lý Boss thêm HP/Dame và bật/tắt theo map. API boss_controls_version=1.
Chỉ số áp dụng từ lần xuất hiện kế tiếp; tắt gỡ boss hiện tại và chặn
xuất hiện lại, giữ cấu hình khi bật. Đọc CAP_NHAT_BOSS_HP_DAME.txt.
Giữ data/boss_spawn.json; đọc được bản v1 và ghi v2 khi lưu thay đổi.
Cập nhật cả WWW/JAR và ubuntu-runtime.py, restart một lần để nạp bản mới.

Rơi nguyên liệu mề đay: chọn từng nguồn, chế độ gốc/tắt/tùy chỉnh,
tỷ lệ 0–100%, danh sách nguyên liệu và số lượng 1–100. JAR kèm các lớp
Mob_in_map, LeaveItemMap, ChienTruong, ChiemThanhManager và MedalDropConfig
đã vá. Cập nhật cả WWW/JAR, restart một lần; chỉnh sau đó áp dụng trực tiếp.
Đọc CAP_NHAT_ROI_NGUYEN_LIEU_ME_DAY.txt ở thư mục ngoài. Giữ
data/medal_drops.json và bản sao lưu khi nâng cấp/chuyển máy;
API báo medal_drop_version=1, mặc định mọi nguồn dùng cơ chế gốc.

Quản lý tỷ lệ Boss: JAR đã kèm BossHDL.BossManager/BossSpawnConfig để xét
xác suất theo từng boss/map. Mặc định 100%; cấu hình lưu trong data của
game và được giữ khi restart. Xem CAP_NHAT_BOSS_MAP.txt trước khi cập nhật.

Buff trang bị: chọn thuộc tính/giá trị trên web, giữ chế độ thuộc tính gốc
khi không tùy chỉnh. Đọc CAP_NHAT_BUFF_THUOC_TINH.txt; cần cập nhật cả WWW
và JAR mới. API thông báo buff_options_version=1 và kiểm tra dữ liệu đã lưu.

Quà tân thủ mới: 10.000 vàng + 100 ngọc khi tạo nhân vật, không cấp lại
khi đăng nhập. Đọc CAP_NHAT_TAN_THU.txt ở thư mục ngoài để cập nhật JAR.

14/11: thêm CoinWallet long/BIGINT, vá Player.update_coin và thông tin ví.
Cần nâng cấp Coin tại Admin -> Nạp & chỉnh Coin trước khi bật game mới.
Đọc CAP_NHAT_COIN.txt ở thư mục ngoài; GM được cấp 10 tỷ một lần, không
nạp lại sau khi tiêu. Không chạy JAR cũ với số dư Coin hơn 2 tỷ.
Database/UPGRADE_SPARKS.sql nâng cấp cấu trúc; dấu cấp GM nằm trong database sao lưu.

UBUNTU/PROXMOX: xem HUONG_DAN_UBUNTU_PROXMOX.md ở thư mục ngoài.
Bộ cài Ubuntu tạo sparks.service để tự chạy; dùng systemctl thay file BAT.

1. Chạy setup-web-admin.bat một lần.
2. Tắt game cũ, chạy run-web-admin.bat thay run.bat.
3. Trong WWW/config.php trỏ game_bridge_config đến web-admin.properties.

Đọc CAP_NHAT_QUAN_TRI_GAME.txt ở thư mục ngoài để xem đầy đủ cách cập nhật.

web-admin-bridge.jar đã biên dịch cho Java 17. Ngoài cầu nối admin, bản mới
chứa io.Session và client.MessageHandler được vá từ bộ SPARKS gốc để buộc
tài khoản được admin duyệt trước khi đăng nhập/tạo/vào nhân vật.
src chứa mã nguồn cầu nối và các lớp game đã vá; build.bat dùng JDK 17+.
src/admin/AdminService.java hỗ trợ file cấu hình symlink trên Ubuntu,
src/core/Manager.java ẩn mật khẩu cấu hình trong log. build.sh dùng trên Linux.
JVM được yêu cầu lưu dữ liệu khi nhận SIGTERM rồi mới đóng MySQL.
Đọc CAP_NHAT_DUYET_TAI_KHOAN.txt để cập nhật. Giữ JAR cầu nối trước JAR game trong classpath. Giữ nguyên web-admin.properties nếu đã setup từ bản trước.

Không chép thư mục này hoặc web-admin.properties vào htdocs. Không mở cổng
19130 ra Internet. Không chia sẻ file khóa. Cầu nối chỉ nghe 127.0.0.1.
Giữ data/web_admin/requests sau cập nhật/khởi động lại để chống lệnh lặp.

17/11 — Thông số trang bị & pet: asset_editor_version=1. Đọc
CAP_NHAT_THONG_SO_TRANG_BI_VA_SUA_ADMIN.txt ở thư mục ngoài. Cập nhật đủ
web + JAR, restart một lần. Chỉnh sau đó áp dụng trực tiếp. Sao lưu
web_asset_edits, data/mount_stats.json và toàn bộ data/web_admin.
Source bổ sung Pet, AssetEditor, MountStatsConfig; các script build
đã bao gồm Pet. Phòng thủ phẳng (option 14) là số, không phải %.

17/11 — Bỏ trần cứng 100%: percent_limits_version=2. Đã đổi bộ
CharacterStatLimits, AssetEditor và MountStatsConfig; mặc định chỉ
còn giới hạn lưu số kỹ thuật, admin tự đặt trần cho từng thuộc tính.
Giữ cấu hình tùy chỉnh cũ; dùng Khôi phục mặc định để bỏ trần riêng.
Đọc BO_GIOI_HAN_100_PHAN_TRAM.txt ở thư mục ngoài. Cập nhật đủ web/JAR,
restart một lần. Giữ bảo vệ HP/MP hiện tại không vượt mức tối đa.

17/11 — Sửa boss không chết: boss_death_version=1. Chốt HP sau khi
tính phần hồi bù của boss, xử lý đúng đòn kết liễu. Giữ percent_limits_version=2
và giới hạn HP/MP hiện tại. Thay JAR và restart game một lần; đọc
SUA_LOI_BOSS_KHONG_CHET.txt ở thư mục ngoài.
