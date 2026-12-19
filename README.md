<div align="center">
  <img src="hso-www/logo.png" alt="Hiệp Sĩ Tiểu Ly" width="181" height="76">
  <h1>Hiệp Sĩ Tiểu Ly · SPARKS</h1>
  <p>Máy chủ game Java, website người chơi và trang quản trị chạy cùng nhau trên Windows x64.</p>
  <p><a href="https://github.com/bearbbi08/hiepsitieuly/archive/refs/heads/main.zip"><strong>⬇️ Tải dự án ZIP</strong></a> · <a href="#cai-dat">🚀 Cài đặt</a> · <a href="#so-do">🗺️ Sơ đồ</a> · <a href="#su-co">🛠️ Xử lý lỗi</a> · <a href="LICENSE">Apache 2.0</a></p>
</div>

> **Khởi động nhanh** — Giải nén vào `C:\SPARKS`, mở **`CAI-DAT.bat`** một lần rồi đợi trang chủ tự mở. Những lần sau dùng **`CHAY-GAME.bat`**. Khi nghỉ, dùng **`DUNG-GAME.bat`** để máy chủ lưu dữ liệu.

Gói này chạy **máy chủ và website**. Để chơi, bạn cần ứng dụng game tương thích với máy chủ. Tệp JAR trong `HSOSPK/target` dùng cho máy chủ. Dự án gốc không kèm bộ cài ứng dụng chơi game.

<a id="cai-dat"></a>
## 🚀 Cài đặt trên Windows

### 1. Chuẩn bị máy

- Windows 10 hoặc 11 x64, Windows PowerShell 5.1 và quyền ghi vào thư mục dự án.
- Chừa khoảng **3 GB** trống cho tệp tải, phần giải nén và cơ sở dữ liệu ban đầu. Dành thêm dung lượng cho dữ liệu phát sinh và bản sao lưu.
- Kết nối Internet trong lần cài đầu. Các gói công cụ tải thêm khoảng **310–335 MB** tùy máy.
- Nếu đã có bản đang chạy, hãy dừng và sao lưu theo [hướng dẫn](#sao-luu) trước khi nâng cấp.

### 2. Tải và giải nén

1. Chọn **[Tải ZIP](https://github.com/bearbbi08/hiepsitieuly/archive/refs/heads/main.zip)** hoặc **Code → Download ZIP** trên GitHub.
2. Nhấp chuột phải vào ZIP, chọn **Extract All… / Giải nén tất cả**. Nên dùng đường dẫn ngắn như `C:\SPARKS`.
3. Mở thư mục có cả `CAI-DAT.bat`, `HSOSPK` và `hso-www`. Nếu Windows ẩn đuôi tệp, chọn **View → Show → File name extensions** để nhận diện đúng tệp.
4. **Chủ máy chủ** dùng bản riêng đã kèm `.private\admin.sql` hoặc đặt tệp quản trị cũ đã được tách riêng vào đúng vị trí đó. Bản ZIP công khai vẫn chạy được game và website khi thiếu tệp này.

### 3. Mở `CAI-DAT.bat`

Nhấp đúp một lần, giữ cửa sổ mở trong lúc cài. Nếu Windows hỏi quyền cài **Microsoft Visual C++ Redistributable**, kiểm tra nhà phát hành Microsoft rồi chọn **Yes**. Các gói Java, PHP và MariaDB được giải nén riêng trong dự án. Bạn không cần cài trước XAMPP, Maven hay chỉnh PATH.

```mermaid
flowchart TD
  A["📦 Giải nén dự án"] --> B["🖱️ Mở CAI-DAT.bat"]
  B --> C["1 · Tải và kiểm tra SHA-256 các công cụ"]
  C --> D["2 · Giải nén tài nguyên và ghi cấu hình riêng"]
  D --> E["3 · Bật MariaDB trên cổng 13306"]
  E --> F{"Đã có bảng dữ liệu?"}
  F -->|Chưa| G["Nạp hso_spk.sql và kiểm tra 71 bảng"]
  F -->|Rồi| H["Giữ dữ liệu hiện tại"]
  G --> I["Khôi phục quản trị cũ nếu có tệp riêng và bảng còn trống"]
  H --> I
  I --> J["4 · Bật website PHP"]
  J --> K["5 · Bật máy chủ Java và kiểm tra kết nối"]
  K --> L["✅ Tự mở trang chủ"]
```

### 4. Kiểm tra kết quả

| Bạn muốn làm gì? | Mở ở đâu? | Dấu hiệu thành công |
| --- | --- | --- |
| 🌐 Xem trang chủ | [127.0.0.1:8080](http://127.0.0.1:8080/) | Trang chủ và hình ảnh hiển thị |
| 🛡️ Vào quản trị | [127.0.0.1:8080/admin/](http://127.0.0.1:8080/admin/) | Hiện biểu mẫu đăng nhập khi có dữ liệu quản trị cũ |
| 🎮 Kết nối game từ cùng máy | Máy chủ `127.0.0.1` · cổng `19129` | Ứng dụng game kết nối được tới máy chủ |
| 🔎 Kiểm tra cổng game | PowerShell · `Test-NetConnection 127.0.0.1 -Port 19129` | Dòng `TcpTestSucceeded` có giá trị `True` |

**Trang quản trị dùng nguyên tài khoản và mật khẩu cũ.** Bản công khai không chứa tên đăng nhập, mật khẩu hay mã băm của tài khoản này. Khi chưa có bản ghi quản trị, trang trả về HTTP 403. Nếu vừa bổ sung tệp riêng sau lần cài đầu, hãy dừng game và mở lại `CAI-DAT.bat`. Trình cài chỉ khôi phục khi bảng `web_admins` trống.

Tài khoản người chơi mới cần được quản trị viên duyệt theo cơ chế sẵn có của game. Bản khởi tạo công khai để trống dữ liệu tài khoản, nhân vật, thanh toán, nhật ký và khóa tích hợp. Các chức năng Telegram, thanh toán và liên kết ngoài cần cấu hình riêng của nhà vận hành.

## 🎛️ Sử dụng hằng ngày

| Tệp | Khi dùng | Tác dụng |
| --- | --- | --- |
| [📥 CAI-DAT.bat](CAI-DAT.bat) | Lần đầu hoặc cần bổ sung tệp thiếu | Tải công cụ, kiểm tra gói, tạo cấu hình, nạp CSDL lần đầu và bật hệ thống |
| [▶️ CHAY-GAME.bat](CHAY-GAME.bat) | Mỗi lần mở lại | Dùng công cụ đã cài, bật dịch vụ và mở trình duyệt |
| [⏹️ DUNG-GAME.bat](DUNG-GAME.bat) | Trước khi tắt máy hoặc cập nhật | Yêu cầu game lưu và dừng, tiếp theo đóng bộ điều khiển, web và MariaDB |
| [💾 HSOSPK/backuptool.bat](HSOSPK/backuptool.bat) | Khi muốn sao lưu định kỳ | Ghi bản SQL mới nhất vào `.private\backup.sql` mỗi 30 phút khi cửa sổ đang mở |

**Đóng trình duyệt vẫn để game chạy.** Hãy dùng `DUNG-GAME.bat` và chờ hoàn tất trước khi tắt máy. Tránh mở song song các tập lệnh Java trong `HSOSPK\WebAdmin` khi đang dùng bộ cài.

<a id="so-do"></a>
## 🗺️ Sơ đồ kết nối

```mermaid
flowchart LR
  P["🎮 Ứng dụng game"] -->|TCP 19129| J["Java 17 · Game"]
  U["🌐 Trình duyệt"] -->|HTTP 8080| W["PHP · hso-www"]
  W -->|Điều khiển 19131| C["GameServerControl"]
  C -->|Bật và dừng| J
  W -->|Quản trị 19130| B["WebAdmin Bridge"]
  B --- J
  W -->|SQL 13306| DB[("MariaDB · hso_spk")]
  J -->|SQL 13306| DB
  J --> R["HSOSPK/data"]
```

Cả năm cổng mặc định đều nghe trên `127.0.0.1` của máy chủ. Cổng **19130** và **19131** dùng cho giao tiếp nội bộ. Trình duyệt chỉ cần truy cập **8080**. Bộ cài dùng máy chủ PHP tích hợp để chạy cục bộ.

<details>
<summary>📡 Kết nối từ máy khác trong cùng mạng LAN</summary>

Dừng game trước. Mở PowerShell tại thư mục dự án, sau đó chạy hai dòng sau trong cùng cửa sổ.

```powershell
$env:SPARKS_ALLOW_LAN = '1'
.\CHAY-GAME.bat
```

Tùy chọn này cho cổng game **19129** lắng nghe trên mọi giao diện. Chỉ cho phép kết nối từ mạng riêng cần dùng trong Windows Firewall. Trên thiết bị khác, nhập IPv4 của máy chủ trong mạng LAN và cổng `19129`. Website, cơ sở dữ liệu và hai cổng quản trị vẫn ở máy chủ. Muốn về chế độ cục bộ, dừng game rồi mở lại `CHAY-GAME.bat` từ File Explorer.

</details>

## 📁 Tệp và thư mục

```text
SPARKS/
├── CAI-DAT.bat                 Bắt đầu tại đây
├── CHAY-GAME.bat              Khởi động lại
├── DUNG-GAME.bat              Lưu và dừng
├── assets/                    36 gói ZIP và manifest SHA-256
├── HSOSPK/
│   ├── src/                   Mã nguồn máy chủ
│   ├── target/                JAR máy chủ kèm thư viện
│   ├── WebAdmin/              Mã nguồn, JAR và tập lệnh cầu nối
│   ├── data/                  Cấu hình game và tài nguyên sau giải nén
│   └── hso.conf.example       Mẫu cấu hình máy chủ
├── hso-www/                   Website, quản trị, API và router PHP
├── hso_spk.sql                Lược đồ và dữ liệu game khởi tạo
├── xampp/                     Cấu hình mẫu cho tích hợp NRO tùy chọn
├── tools/windows/             Trình cài PowerShell và danh sách gói
├── tests/                     Kiểm tra dữ liệu và khởi động Windows
├── .cache/                    Các bộ cài đã tải, chỉ trên máy
├── .runtime/                  Công cụ, CSDL và nhật ký, chỉ trên máy
├── .private/                  Tệp riêng và bản sao lưu, chỉ trên máy
└── LICENSE                    Apache License 2.0
```

### 📦 Các gói được cài tự động

| Công cụ | Phiên bản x64 | Mục đích |
| --- | --- | --- |
| [Amazon Corretto JDK](https://docs.aws.amazon.com/corretto/latest/corretto-17-ug/downloads-list.html) | 17.0.21 | Chạy máy chủ và biên dịch Java |
| [MariaDB ZIP](https://mariadb.com/docs/server/server-management/install-and-upgrade-mariadb/installing-mariadb/binary-packages/installing-mariadb-windows-zip-packages) | 11.8.10 | Lưu dữ liệu trong `.runtime\db` |
| [PHP NTS](https://www.php.net/downloads.php?os=windows) | 8.4.29 | Chạy website, bật PDO MySQL, mbstring, cURL, OpenSSL, GD, Fileinfo và ZIP |
| [Microsoft Visual C++ Runtime](https://learn.microsoft.com/en-us/cpp/windows/latest-supported-vc-redist) | v14 | Thư viện Windows dùng bởi các chương trình gốc, cài khi thiếu hoặc quá cũ |

[Danh mục công cụ](tools/windows/packages.json) ghi URL và SHA-256 của từng gói. [Danh mục tài nguyên](assets/manifest.json) ghi mã kiểm tra và số tệp của từng ZIP. Bộ cài tái sử dụng gói tải hợp lệ, giữ lại tệp game đã giải nén và bổ sung tệp còn thiếu.

<a id="sao-luu"></a>
## 💾 Sao lưu và cập nhật

1. Khi MariaDB đang chạy, mở `HSOSPK\backuptool.bat`. Chờ thông báo lưu thành công. Sao chép `.private\backup.sql` ra nơi riêng, đặt tên theo ngày rồi nhấn **Ctrl+C** để dừng sao lưu định kỳ. Lần sao lưu sau sẽ thay bản trong thư mục này.
2. Mở `DUNG-GAME.bat`. Sau khi dừng hẳn, sao lưu cả thư mục dự án nếu muốn giữ chính xác trạng thái, ảnh đã chỉnh, cấu hình và dữ liệu vừa lưu.
3. Giữ cùng nhau `.private`, `.runtime\db`, `HSOSPK\data`, `HSOSPK\hso.conf` và hai tệp `.properties` khi chuyển máy. Nên thử bản mới ở thư mục riêng và giữ bản cũ đến khi kiểm tra xong.

> 🔒 Không đăng công khai thư mục cài đặt đang dùng. Các tệp cấu hình nội bộ, tệp SQL riêng và nhật ký đã được loại khỏi Git. Khi chia sẻ, hãy dùng ZIP tải từ GitHub.

<a id="su-co"></a>
## 🛠️ Xử lý lỗi

| Triệu chứng | Cách kiểm tra và xử lý |
| --- | --- |
| Không thấy tệp BAT hoặc chạy rồi tắt | Giải nén toàn bộ ZIP. Trong PowerShell mở tại thư mục gốc, chạy `.\CAI-DAT.bat` để đọc thông báo. |
| Tải gói lỗi hoặc sai SHA-256 | Kiểm tra kết nối và ngày giờ Windows. Chạy lại bộ cài. Nếu lỗi ở `assets`, tải lại ZIP dự án và thay đúng gói báo lỗi. |
| Cổng bị chiếm | Chạy `Get-NetTCPConnection -LocalPort 8080,13306,19129,19130,19131 -State Listen`. Xác định ứng dụng theo `OwningProcess`. Nếu là bản SPARKS đang bật, dùng `DUNG-GAME.bat`. |
| Website chưa hiện | Mở đúng [http://127.0.0.1:8080/](http://127.0.0.1:8080/). Kiểm tra `.runtime\logs\web.err.log` và `.runtime\logs\db.err.log`. |
| Trang quản trị báo 403 | Xác nhận đang dùng đúng bản riêng và có `.private\admin.sql`, rồi dừng và chạy lại `CAI-DAT.bat`. Dùng thông tin đăng nhập cũ. |
| Game chưa sẵn sàng | Xem `HSOSPK\data\web_admin\server-control.log` và `.runtime\logs\control.err.log`. Kiểm tra đủ hai JAR, dữ liệu và cổng `19129`. |
| Có bảng nhưng thiếu `seed.done` hoặc thiếu `root.ini` | Dừng dịch vụ và giữ nguyên dữ liệu. Khôi phục đúng bản sao của `.private` cùng `.runtime\db`. Nếu vừa cài mới bị ngắt, thử lại trong thư mục trống khác. |

## 🧰 Dành cho người phát triển

- [Kiểm tra CSDL](tests/seed.sql) chạy sau lần nạp đầu và trước khi nhập quản trị riêng. Bản khởi tạo có 71 bảng, 2 trigger và 20 bảng chứa dữ liệu, gồm 110 bản đồ và 220 loại quái.
- [Kiểm tra Windows](tests/windows.ps1) chạy trên bản tải mới, kiểm tra khởi động, HTTP, cổng và bật lại sau khi dừng. Dùng `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tests\windows.ps1` trong thư mục chưa có dữ liệu riêng.
- Sau khi dừng game, dùng [WebAdmin/build.bat](HSOSPK/WebAdmin/build.bat) để biên dịch lại bằng JDK đã cài. **Giữ cả hai JAR gốc**. Bảy mô-đun WebAdmin chỉ có bản biên dịch trong gói gốc. Danh sách mô-đun và quy trình build nằm trong [ghi chú Java](HSOSPK/WebAdmin/README.txt). Lệnh `mvn clean` sẽ xóa JAR ở `target`.
- Thông tin kết nối nằm trong `.private\web.json`, `HSOSPK\hso.conf`, `HSOSPK\web-admin.properties` và `HSOSPK\server-control.properties`. Bộ cài sinh mật khẩu CSDL và khóa nội bộ riêng cho từng máy.

## 📜 Giấy phép

Dự án sử dụng [Apache License 2.0](LICENSE). Các thư viện, hình ảnh và thành phần của bên thứ ba giữ giấy phép và quyền của chủ sở hữu tương ứng.
