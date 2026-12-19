package admin.web;

import admin.AdminService;
import BossHDL.BossManager;
import BossHDL.BossSpawnConfig;
import admin.AdminService.ItemInfo;
import admin.AdminService.OptionInfo;
import client.Player;
import com.google.gson.*;
import com.sun.net.httpserver.HttpExchange;
import com.sun.net.httpserver.HttpServer;
import core.Manager;
import core.MedalDropConfig;
import core.SQL;
import core.ServerPorts;
import event_daily.ChienTruong;
import io.Session;
import template.Itemsellcoin;
import template.Item3;
import template.Option;
import java.io.*;
import java.lang.management.ManagementFactory;
import java.net.BindException;
import java.net.InetSocketAddress;
import java.nio.ByteBuffer;
import java.nio.channels.FileChannel;
import java.nio.charset.StandardCharsets;
import java.nio.file.*;
import java.nio.file.attribute.PosixFilePermissions;
import java.security.MessageDigest;
import java.security.SecureRandom;
import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.ResultSet;
import java.sql.SQLException;
import java.time.Instant;
import java.util.*;
import java.util.concurrent.*;

/** Narrow, authenticated, loopback-only API. Never runs shell commands or arbitrary SQL. */
public final class WebAdminBridge {
    private static final Gson JSON = new GsonBuilder().disableHtmlEscaping().create();
    private static final Gson WIRE = new GsonBuilder().disableHtmlEscaping().serializeNulls().create();
    private static final Path CONFIG = Path.of("web-admin.properties");
    private static final Path ROOT = Path.of("data", "web_admin");
    private static final Path REQUESTS = ROOT.resolve("requests");
    private static final Path BACKUPS = ROOT.resolve("backups");
    private final String token;
    private final int port;
    private final String instance = UUID.randomUUID().toString();
    private final Object mutations = new Object();
    private volatile long lastGc;
    private HttpServer server;
    private ExecutorService executor;

    public WebAdminBridge() throws IOException {
        this(readConfig());
    }

    private WebAdminBridge(Properties properties) throws IOException {
        this(Integer.parseInt(properties.getProperty("port")), properties.getProperty("token"));
    }

    WebAdminBridge(int port, String token) throws IOException {
        this.port = port;
        this.token = token;
        Files.createDirectories(REQUESTS);
        Files.createDirectories(BACKUPS);
    }

    public static void setup() throws IOException {
        if (Files.exists(CONFIG)) {
            readConfig();
            System.out.println("Đã có web-admin.properties hợp lệ. Giữ nguyên khóa kết nối.");
            return;
        }
        byte[] bytes = new byte[32]; new SecureRandom().nextBytes(bytes);
        String data = "# Private; keep outside htdocs. Never share this file.\nport=19130\ntoken="
                + HexFormat.of().formatHex(bytes) + "\n";
        try { Files.createFile(CONFIG, PosixFilePermissions.asFileAttribute(PosixFilePermissions.fromString("rw-------"))); }
        catch (UnsupportedOperationException e) { Files.createFile(CONFIG); }
        Files.writeString(CONFIG, data, StandardCharsets.US_ASCII, StandardOpenOption.TRUNCATE_EXISTING);
        System.out.println("Đã tạo web-admin.properties. Cấp quyền đọc cho tài khoản Apache; không đặt file trong htdocs.");
    }

    static Properties readConfig() throws IOException {
        if (!Files.isRegularFile(CONFIG) || Files.size(CONFIG) > 4096) throw new IOException("Chạy setup-web-admin.bat trước.");
        Properties p = new Properties();
        try (InputStream in = Files.newInputStream(CONFIG)) { p.load(in); }
        if (!p.getProperty("token", "").matches("[a-f0-9]{64}")) throw new IOException("Khóa Web Admin không hợp lệ.");
        try {
            int port = Integer.parseInt(p.getProperty("port", "19130"));
            if (port < 1024 || port > 65535) throw new NumberFormatException();
            p.setProperty("port", Integer.toString(port));
        } catch (NumberFormatException e) { throw new IOException("Cổng Web Admin không hợp lệ."); }
        return p;
    }

    public static void checkInstallation() throws Exception {
        require(template.MainObject.bossDeathVersion()==1,"Classpath đang nạp luồng chết boss cũ.");
        require(core.CharacterStatLimits.percentLimitsVersion()==2&&core.AssetEditor.percentLimitsVersion()==2&&core.MountStatsConfig.percentLimitsVersion()==2,"Classpath đang nạp bộ thuộc tính còn trần 100% cũ.");
        require(core.AssetEditor.version()==1&&core.MountStatsConfig.version()==1&&client.Pet.assetEditorVersion()==1&&client.Player.assetEditorVersion()==1,"Classpath đang nạp bộ chỉnh thông số cũ.");
        require(core.CharacterStatLimits.version()==1&&client.Body2.characterLimitsVersion()==1&&core.Service.characterLimitsVersion()==1&&template.MainObject.characterLimitsVersion()==1&&template.Option.characterLimitsVersion()==1,"Classpath đang nạp thuộc tính/hồi HP MP cũ.");
        require(core.BattleUnitConfig.version()==1&&core.Manager.battleUnitsVersion()==1&&map.Mob_in_map.battleUnitsVersion()==1&&map.LeaveItemMap.battleUnitsVersion()==1&&event_daily.ChienTruong.battleUnitsVersion()==1,"Classpath đang nạp lính/nhà chiến trường cũ.");
        require(core.EventDropConfig.version()==1&&core.Manager.eventDropVersion()==1&&map.Mob_in_map.eventDropVersion()==1&&map.LeaveItemMap.eventDropVersion()==1,"Classpath đang nạp luồng rơi sự kiện cũ.");
        require(core.NpcQuestRecipe.version()==3&&core.NpcCraftRuntime.version()==2,"Classpath đang nạp nhiệm vụ NPC cũ.");
        require(core.NpcAdminConfig.version()==4&&core.NpcQuestRuntime.version()==5&&core.NpcAdminRuntime.version()==5&&core.MenuController.npcAdminVersion()==1&&client.Player.npcAdminVersion()==1&&io.Session.npcAdminVersion()==1&&map.Mob_in_map.npcAdminVersion()==1&&map.MapService.npcAdminVersion()==1&&client.Item.npcAdminVersion()==1,"Classpath đang nạp bộ NPC cũ.");
        require(core.MapAdminConfig.version()==1&&core.MapVipAccess.version()==1,"Classpath đang nạp quản lý MAP cũ.");
        map.Mob_in_map.class.getMethod("mapAdminVersion");
        require(map.MapService.mapAdminVersion()==1&&client.Player.mapAdminVersion()==1&&client.Process_Yes_no_box.mapAdminVersion()==1,"Classpath đang nạp luồng vào khu VIP cũ.");
        Session.class.getMethod("requireApprovedAccount");
        require(Player.class.getField("kimcuong").getType()==long.class, "Classpath đang nạp ví Ngọc 32 bit cũ.");
        Player.class.getMethod("getNgocBalance");
        require(core.EquipmentReclaim.version()==1 && client.Item.equipmentReclaimVersion()==1 && client.MessageHandler.equipmentReclaimVersion()==1,"Classpath đang nạp bộ thu hồi trang bị cũ.");
        require(core.GiftRewards.version()==1 && client.Player.giftRewardVersion()==1 && client.TextFromClient.giftRewardVersion()==1,"Classpath đang nạp giftcode cũ.");
        Manager.class.getMethod("medalDropVersion");
        map.Mob_in_map.class.getMethod("medalDropVersion");
        map.LeaveItemMap.class.getMethod("medalDropVersion");
        event_daily.ChienTruong.class.getMethod("medalDropVersion");
        event_daily.ChiemThanhManager.class.getMethod("medalDropVersion");
        require((int) BossManager.class.getMethod("spawnConfigVersion").invoke(null)==1,"Classpath đang nạp BossManager cũ.");
        require((int) BossManager.class.getMethod("bossControlsVersion").invoke(null)==1,"Classpath đang nạp BossManager chưa hỗ trợ HP/Dame.");
        require((int) map.Mob_in_map.class.getMethod("bossControlsVersion").invoke(null)==1,"Classpath đang nạp Mob_in_map cũ.");
        require(AdminService.buffEquipmentVersion()==1,"Classpath đang nạp AdminService chưa hỗ trợ Tinh Tú/mề đay theo cấp.");
        AdminService.class.getMethod("getBattlefieldSettings");
        AdminService.class.getMethod("grantItem", String.class, int.class, short.class, int.class, int.class, boolean.class, List.class);
        Itemsellcoin.class.getMethod("snapshot");
        Class.forName("event_daily.ChienTruongConfig");
    }

    synchronized void reserve() throws IOException {
        if (server != null) return;
        try {
            server = HttpServer.create(new InetSocketAddress("127.0.0.1", port), 16);
        } catch (BindException error) {
            throw ServerPorts.portInUse("WebAdmin", port, "web-admin.properties", error);
        }
    }

    public synchronized void start() throws IOException {
        if (!SQL.is_connected) throw new IOException("Database game chưa sẵn sàng.");
        reserve();
        executor = new ThreadPoolExecutor(2, 4, 30, TimeUnit.SECONDS, new ArrayBlockingQueue<>(32),
                r -> { Thread t = new Thread(r, "web-admin-http"); t.setDaemon(true); return t; }, new ThreadPoolExecutor.AbortPolicy());
        server.setExecutor(executor);
        server.createContext("/v1/", this::handle);
        server.start();
        System.out.println("Web Admin ready: 127.0.0.1:" + port + " (local only)");
    }

    public synchronized void stop() {
        if (server != null) server.stop(executor == null ? 0 : 1);
        if (executor != null) executor.shutdownNow();
        server = null;
        executor = null;
    }

    private JsonObject identity() {
        JsonObject o = new JsonObject();
        o.addProperty("boss_death_version",1);o.addProperty("percent_limits_version",2);o.addProperty("asset_editor_version",1);o.addProperty("character_limits_version",1);o.addProperty("battle_units_version",1);o.addProperty("event_drop_version",1);o.addProperty("npc_accept_version",1);o.addProperty("npc_workflow_version",1);o.addProperty("npc_craft_version",1);o.addProperty("npc_recipe_version",1);o.addProperty("npc_admin_version",1);o.addProperty("map_admin_version",1);o.addProperty("equipment_reclaim_version", 1); o.addProperty("buff_equipment_version", 1); o.addProperty("gift_rewards_version", 1); o.addProperty("bridge_version", 1); o.addProperty("coin_wallet_version", 1); o.addProperty("buff_options_version", 1); o.addProperty("boss_spawn_version", 1); o.addProperty("boss_controls_version", 1); o.addProperty("medal_drop_version", 1); o.addProperty("instance_id", instance);
        String walletIssue = core.PlayerWalletSchema.issue();
        o.addProperty("wallet_version", walletIssue == null ? 1 : 0);
        if (walletIssue != null) o.addProperty("wallet_error", walletIssue);
        o.addProperty("game_account_admin_version", 1);
        String launchId = System.getProperty("sparks.launch-id", "");
        if (!launchId.isEmpty()) o.addProperty("launch_id", launchId);
        o.addProperty("database", Manager.gI().mysql_database);
        o.addProperty("server_time", Instant.now().toString());
        o.addProperty("timezone", TimeZone.getDefault().getID());
        return o;
    }

    private void handle(HttpExchange x) throws IOException {
        try {
            String auth = x.getRequestHeaders().getFirst("Authorization");
            if (!x.getRemoteAddress().getAddress().isLoopbackAddress() || auth == null
                    || !MessageDigest.isEqual(("Bearer " + token).getBytes(StandardCharsets.US_ASCII), auth.getBytes(StandardCharsets.US_ASCII))
                    || x.getRequestHeaders().containsKey("Origin")) {
                reply(x, 401, message("Không được phép.")); return;
            }
            String path = x.getRequestURI().getRawPath();
            if (x.getRequestURI().getRawQuery() != null) { reply(x, 400, message("URL không hợp lệ.")); return; }
            if ("GET".equals(x.getRequestMethod())) {
                JsonObject out = identity();
                switch (path) {
                    case "/v1/status" -> {
                        out.add("memory", memory()); out.add("battlefield", battlefield());
                        out.addProperty("online", AdminService.getOnlinePlayers().size());
                    }
                    case "/v1/shop" -> out.add("shop", shop());
                    case "/v1/mount-stats" -> out.add("mount_stats",core.MountStatsConfig.snapshot());
                    case "/v1/maps" -> out.add("map_admin",core.MapAdminConfig.snapshot());
                    case "/v1/character-limits" -> out.add("character_limits",core.CharacterStatLimits.snapshot());
                    case "/v1/npcs" -> out.add("npc_admin",core.NpcAdminConfig.snapshot());
                    case "/v1/boss-spawns" -> out.add("boss_spawns",BossSpawnConfig.snapshot());
                    case "/v1/battle-units" -> out.add("battle_units",core.BattleUnitConfig.snapshot());
                    case "/v1/event-drops" -> out.add("event_drops",core.EventDropConfig.snapshot());
                    case "/v1/medal-drops" -> out.add("medal_drops",MedalDropConfig.snapshot());
                    case "/v1/players" -> {
                        JsonArray players = new JsonArray();
                        for (AdminService.PlayerInfo p : AdminService.getOnlinePlayers()) {
                            JsonObject q = new JsonObject(); q.addProperty("name", p.name);
                            q.addProperty("level", p.level); q.addProperty("map_id", p.mapId); players.add(q);
                        }
                        out.add("players", players);
                        JsonArray attributes = new JsonArray();
                        for (OptionInfo option : AdminService.getAllOptions()) {
                            JsonObject row = new JsonObject(); row.addProperty("id", option.id); row.addProperty("name", option.name); attributes.add(row);
                        }
                        out.add("buff_options", attributes);
                    }
                    default -> {
                        if(path.matches("/v1/assets/[a-zA-Z0-9]{1,100}")) {
                            out.add("assets",core.AssetEditor.snapshot(online(path.substring("/v1/assets/".length()))));
                        } else if(path.matches("/v1/character-stats/[a-zA-Z0-9]{1,100}")) {
                            out.add("character_stats",core.CharacterStatLimits.monitor(online(path.substring("/v1/character-stats/".length()))));
                        } else if (path.matches("/v1/wallet/[1-9][0-9]{0,9}/[1-9][0-9]{0,9}")) {
                            String[] ids = path.substring("/v1/wallet/".length()).split("/");
                            out.add("wallet", core.PlayerWalletAdmin.snapshot(Integer.parseInt(ids[0]), Integer.parseInt(ids[1])));
                        } else if(path.matches("/v1/equipment-scan/[a-zA-Z0-9]{1,100}")) {
                            out.add("equipment_scan",core.EquipmentReclaim.scan(online(path.substring("/v1/equipment-scan/".length()))));
                        } else {
                            if (!path.matches("/v1/commands/[0-9a-f-]{36}")) { reply(x, 404, message("Không tìm thấy.")); return; }
                            Path file = requestPath(path.substring("/v1/commands/".length()));
                            if (!Files.exists(file)) { reply(x, 404, message("Chưa tìm thấy lệnh; không tự gửi lại.")); return; }
                            out.add("command", recoverPersistentCommand(file,readRecord(file)));
                        }
                    }
                }
                reply(x, 200, out); return;
            }
            if (!"POST".equals(x.getRequestMethod()) || !"/v1/commands".equals(path)) {
                reply(x, 405, message("Phương thức không hợp lệ.")); return;
            }
            String contentType = x.getRequestHeaders().getFirst("Content-Type");
            if (contentType == null || !contentType.toLowerCase(Locale.ROOT).startsWith("application/json")) {
                reply(x, 415, message("Cần JSON.")); return;
            }
            byte[] body = x.getRequestBody().readNBytes(32769);
            if (body.length > 32768) { reply(x, 413, message("Lệnh quá lớn.")); return; }
            JsonObject command;
            try { command = JsonParser.parseString(new String(body, StandardCharsets.UTF_8)).getAsJsonObject(); }
            catch (RuntimeException e) { reply(x, 400, message("JSON không hợp lệ.")); return; }
            synchronized (mutations) {
                // Coordinate with the original desktop shop editor as well as other web requests.
                if (command.has("action") && command.get("action").isJsonPrimitive() && command.get("action").getAsString().startsWith("shop_")) {
                    synchronized (Itemsellcoin.class) { reply(x, 200, execute(command)); }
                } else if (command.has("action") && command.get("action").isJsonPrimitive() && command.get("action").getAsString().startsWith("boss_spawn_")) {
                    synchronized (BossManager.class) { reply(x,200,execute(command)); }
                } else if (command.has("action") && command.get("action").isJsonPrimitive() && command.get("action").getAsString().startsWith("battle_")) {
                    synchronized (ChienTruong.gI()) {
                        if ("battle_settings".equals(command.get("action").getAsString())) {
                            // Atomic directory creation interoperates with PHP on Windows and Linux.
                            Path guard = Path.of("hso.conf").toRealPath().resolveSibling(".hso-web-config.guard");
                            try { Files.createDirectory(guard); }
                            catch (FileAlreadyExistsException e) { throw new IllegalArgumentException("Game hoặc web đang lưu cấu hình. Chờ thao tác đó hoàn tất."); }
                            try { reply(x, 200, execute(command)); } finally { Files.deleteIfExists(guard); }
                        } else reply(x, 200, execute(command));
                    }
                } else reply(x, 200, execute(command));
            }
        } catch (IllegalArgumentException e) {
            reply(x, 422, message(e.getMessage()));
        } catch (Throwable e) {
            System.err.println("Web Admin API: " + e.getClass().getSimpleName());
            reply(x, 503, message("Không xử lý được lệnh. Kiểm tra trạng thái trước khi thao tác lại."));
        } finally { x.close(); }
    }

    private JsonObject execute(JsonObject c) throws Exception {
        String id = str(c, "request_id", 36), action = str(c, "action", 50);
        Path record = requestPath(id);
        String fingerprint = hash(JSON.toJson(c));
        if (Files.exists(record)) {
            JsonObject previous = readRecord(record);
            require(fingerprint.equals(previous.get("fingerprint").getAsString()), "Mã lệnh đã dùng cho dữ liệu khác.");
            return recoverPersistentCommand(record,previous);
        }
        require(str(c, "database", 100).equals(Manager.gI().mysql_database), "Website và game không cùng database.");
        require(str(c, "instance_id", 36).equals(instance), "Game vừa khởi động lại. Tải lại trang trước khi gửi lệnh.");
        verifyDatabaseIntent(id, c);
        String actor = str(c, "actor", 100);
        JsonObject p = c.getAsJsonObject("params");
        require(p != null, "Thiếu dữ liệu lệnh.");
        Callable<JsonObject> operation = prepare(action, p, id, actor);
        JsonObject result = new JsonObject();
        result.addProperty("request_id", id); result.addProperty("fingerprint", fingerprint);
        result.addProperty("action", action); result.addProperty("actor", actor);
        result.addProperty("status", "started"); result.addProperty("created_at", Instant.now().toString());
        writeNew(record, JSON.toJson(result)); // durable BEFORE touching an inventory or runtime state
        try {
            JsonObject data = operation.call();
            result.addProperty("status", "done"); result.add("result", data);
            result.addProperty("message", data.has("message") ? data.get("message").getAsString() : "Đã thực hiện lệnh.");
        } catch (Throwable error) {
            boolean rejected=error instanceof IllegalArgumentException
                    && (core.GameAccountAdmin.handles(action)||action.equals("player_wallet")||action.equals("asset_edit")||action.startsWith("mount_stats_")||action.equals("equipment_reclaim")||action.startsWith("character_limit_")||action.startsWith("map_")||action.startsWith("npc_")||action.startsWith("event_drop_")||action.startsWith("battle_unit_")||action.startsWith("battle_drop_"));
            result.addProperty("status", rejected?"failed":"unknown");
            result.addProperty("message",rejected?error.getMessage():"Thao tác có thể đã áp dụng một phần. Kiểm tra trong game; không gửi lại lệnh.");
            System.err.println("Web Admin command " + id + ": " + error.getClass().getSimpleName());
        }
        result.addProperty("finished_at", Instant.now().toString());
        replaceRecord(record, JSON.toJson(result));
        return result;
    }

    private static JsonObject recoverPersistentCommand(Path file,JsonObject record) throws Exception {
        String action = record.has("action") ? record.get("action").getAsString() : "";
        if (core.GameAccountAdmin.handles(action) && !"done".equals(record.get("status").getAsString())) {
            JsonObject saved = core.GameAccountAdmin.receipt(record.get("request_id").getAsString(), action);
            if (saved != null) {
                record.addProperty("status", "done");
                record.add("message", saved.get("message"));
                record.add("result", saved.get("result"));
                record.addProperty("finished_at", Instant.now().toString());
                replaceRecord(file, JSON.toJson(record));
            }
            return record;
        }
        if (record.has("action") && "player_wallet".equals(record.get("action").getAsString())
                && !"done".equals(record.get("status").getAsString())) {
            JsonObject saved = core.PlayerWalletAdmin.receipt(record.get("request_id").getAsString());
            if (saved != null) {
                record.addProperty("status", "done");
                record.addProperty("message", saved.get("message").getAsString());
                record.add("result", saved);
                record.addProperty("finished_at", Instant.now().toString());
                replaceRecord(file,JSON.toJson(record));
            }
            return record;
        }
        if(record.has("action")&&record.get("action").getAsString().equals("asset_edit")&&!record.get("status").getAsString().equals("done")){
            try(Connection c=SQL.gI().getConnection();PreparedStatement q=c.prepareStatement("SELECT player_name FROM web_asset_edits WHERE request_id=?")){
                q.setString(1,record.get("request_id").getAsString());try(ResultSet r=q.executeQuery()){if(r.next()){record.addProperty("status","done");record.addProperty("message","Đã xác nhận bản lưu thông số của "+r.getString(1)+".");record.addProperty("finished_at",Instant.now().toString());replaceRecord(file,JSON.toJson(record));}}
            }return record;
        }
        if(!record.has("action")||!record.get("action").getAsString().equals("equipment_reclaim")||record.get("status").getAsString().equals("done"))return record;
        try(Connection c=SQL.gI().getConnection();PreparedStatement q=c.prepareStatement("SELECT player_name,removed_json FROM web_equipment_reclaims WHERE request_id=?")) {
            q.setString(1,record.get("request_id").getAsString());
            try(ResultSet r=q.executeQuery()) {
                if(!r.next())return record;
                int count=JsonParser.parseString(r.getString(2)).getAsJsonArray().size();
                String message="Đã xác nhận từ bản gốc: thu hồi "+count+" trang bị của "+r.getString(1)+".";
                record.addProperty("status","done");record.addProperty("message",message);record.addProperty("finished_at",Instant.now().toString());
                replaceRecord(file,JSON.toJson(record));return record;
            }
        }
    }

    private static void verifyDatabaseIntent(String id, JsonObject command) throws Exception {
        // A matching name alone cannot distinguish two MySQL hosts. The durable web intent proves
        // that PHP and this JVM are connected to the very same database before any mutation.
        try (Connection db = SQL.gI().getConnection();
                PreparedStatement q = db.prepareStatement("SELECT payload_json FROM web_live_commands WHERE request_id=?")) {
            q.setString(1, id);
            try (ResultSet rows = q.executeQuery()) {
                require(rows.next() && JsonParser.parseString(rows.getString(1)).equals(command),
                        "Không tìm thấy lệnh trùng khớp trong database game. Kiểm tra website dùng đúng MySQL.");
            }
            db.rollback();
        }
    }

    private Callable<JsonObject> prepare(String action, JsonObject p, String requestId, String actor) throws Exception {
        switch (action) {
            case "asset_edit" -> {
                Player player=online(str(p,"player",100));
                return ()->{require(online(player.name)==player,"Nhân vật đã đổi phiên. Tải lại.");return core.AssetEditor.edit(player,p,requestId,actor);};
            }
            case "mount_stats_save","mount_stats_reset" -> {
                String key=str(p,"key",20),revision=str(p,"revision",64);
                JsonObject data=action.equals("mount_stats_save")?core.AssetEditor.object(p,"data"):null;
                return ()->{core.MountStatsConfig.save(key,data,revision);synchronized(Session.client_entrys){for(Session session:Session.client_entrys)if(session!=null&&session.p!=null&&session.p.already_setup)synchronized(session.p){core.CharacterStatLimits.normalize(session.p);core.Service.send_char_main_in4(session.p);}}return message("Đã lưu thông số thú cưỡi. Áp dụng cho mọi nhân vật dùng loại này; giữ sau restart.");};
            }
            case "npc_create","npc_update","npc_delete","npc_reset","npc_quest_create","npc_quest_update","npc_quest_delete" -> {
                return ()->{core.NpcAdminConfig.mutate(action,p);return message("Đã lưu NPC/nhiệm vụ. Hiển thị NPC nạp khi đổi khu/map; menu áp dụng ngay.");};
            }

            case "map_vip_save","map_vip_reset","map_mob_save","map_mob_reset" -> {
                int mapId=core.MapAdminConfig.number(p,"map_id",0,32767);
                String expected=str(p,"revision",64);require(expected.matches("[a-f0-9]{64}"),"Tải lại cấu hình MAP.");
                if(action.startsWith("map_vip_")){
                    core.MapAdminConfig.validateVip(mapId);int limit=action.equals("map_vip_save")?core.MapAdminConfig.number(p,"limit",0,1000):3;
                    return ()->{if(action.equals("map_vip_save"))core.MapAdminConfig.saveVip(mapId,limit,expected);else core.MapAdminConfig.resetVip(mapId,expected);return message("Đã lưu giới hạn VIP cho map "+mapId+".");};
                }
                int mobId=core.MapAdminConfig.number(p,"mob_id",0,32767);core.MapAdminConfig.validateMob(mapId,mobId);
                if(action.equals("map_mob_save"))core.MapAdminConfig.validateMobValues(p);
                return ()->{if(action.equals("map_mob_save"))core.MapAdminConfig.saveMob(mapId,mobId,p,expected);else core.MapAdminConfig.resetMob(mapId,mobId,expected);return message("Đã lưu thông số quái/map. Áp dụng khi quái hồi sinh.");};
            }
            case "player_wallet" -> {
                int accountId = number(p, "account_id", 1, Integer.MAX_VALUE);
                int playerId = number(p, "player_id", 1, Integer.MAX_VALUE);
                String mode = str(p, "mode", 4);
                long gold = integer(p, "gold", 0, core.CurrencyWallet.MAX);
                long gems = integer(p, "gems", 0, core.CurrencyWallet.MAX);
                return () -> core.PlayerWalletAdmin.adjust(accountId, playerId, mode, gold, gems, requestId, actor);
            }
            case core.GameAccountAdmin.DELETE -> {
                int accountId = number(p, "account_id", 1, Integer.MAX_VALUE);
                String username = str(p, "username", 255);
                return () -> core.GameAccountAdmin.delete(accountId, username, requestId, actor);
            }
            case core.GameAccountAdmin.RESET -> {
                int accountId = number(p, "account_id", 1, Integer.MAX_VALUE);
                int playerId = number(p, "player_id", 1, Integer.MAX_VALUE);
                return () -> core.GameAccountAdmin.reset(accountId, playerId, requestId, actor);
            }
            case "equipment_reclaim" -> {
                Player player=online(str(p,"player",100));
                return () -> { require(online(player.name)==player,"Nhân vật đã đổi phiên đăng nhập. Quét lại."); return core.EquipmentReclaim.reclaim(player,p,requestId,actor); };
            }
            case "shop_upsert" -> {
                checkRevision(p, shop());
                short id = (short) number(p, "item_id", 0, 32767);
                ItemInfo template = item(3, id);
                int price = number(p, "price", 1, Integer.MAX_VALUE);
                byte color = (byte) number(p, "color", -128, 127);
                String mode = str(p, "mode", 6);
                require(mode.equals("add") || mode.equals("edit"), "Chế độ shop không hợp lệ.");
                require(mode.equals("add") == (Itemsellcoin.find(id) == null), "Item đã thay đổi. Tải lại danh sách shop.");
                List<Option> options = options(p.get("options"), template);
                backup(Path.of("data", "shop_coin.json"), "shop_coin");
                return () -> { Itemsellcoin.upsert(id, price, color, options); return message("Đã lưu " + template.name + " trong shop Coin."); };
            }
            case "shop_remove" -> {
                checkRevision(p, shop()); short id = (short) number(p, "item_id", 0, 32767);
                require(Itemsellcoin.find(id) != null, "Item không còn trong shop.");
                backup(Path.of("data", "shop_coin.json"), "shop_coin");
                return () -> { Itemsellcoin.remove(id); return message("Đã xóa item ID " + id + " khỏi shop Coin."); };
            }
            case "shop_toggle" -> {
                checkRevision(p, shop()); boolean enabled = bool(p, "enabled");
                backup(Path.of("data", "shop_coin.json"), "shop_coin");
                return () -> { Itemsellcoin.setEnabled(enabled); return message(enabled ? "Đã mở shop Coin." : "Đã đóng shop Coin."); };
            }
            case "buff_item" -> {
                String name = str(p, "player", 100);
                int group = number(p, "group", 3, 9);
                require(group==3||group==4||group==7||group==8||group==9,"Nhóm vật phẩm không hợp lệ.");
                boolean special=group==8||group==9;
                int nativeGroup=special?3:group;
                short id = (short) number(p, "item_id", 0, 32767);
                ItemInfo template = item(nativeGroup, id);
                require(!special || (group==8?id>=4656&&id<=4675:id>=4587&&id<=4590),"Vật phẩm không thuộc nhóm Tinh Tú/mề đay đã chọn.");
                int quantity = number(p, "quantity", 1, nativeGroup == 3 ? 100 : 32000);
                int tier = number(p, "tier", 0, 15); boolean locked = bool(p, "locked");
                int rank=special?number(p,"rank",0,group==8?9:15):0;
                int color=special?number(p,"color",0,group==8?5:4):0;
                int clazz=special?number(p,"clazz",0,3):0;
                require(group!=9||tier==0,"Mề đay dùng bậc nâng cấp, không có cường hóa riêng.");
                Player player = online(name);
                validateBag(player, nativeGroup, id, quantity);
                List<OptionInfo> parsedOptions = buffOptions(p.get("options"), template, nativeGroup);
                boolean custom=p.has("options")&&!p.get("options").isJsonNull();
                List<OptionInfo> selectedOptions=special&&!custom?null:parsedOptions;
                return () -> {
                    synchronized (player) {
                        require(online(name) == player, "Nhân vật đã đổi phiên đăng nhập.");
                        validateBag(player, nativeGroup, id, quantity);
                        int expected = player.item.total_item_by_id(nativeGroup, id) + quantity;
                        if(special) AdminService.grantSpecialEquipment(name,group,id,quantity,rank,color,clazz,tier,locked,selectedOptions);
                        else AdminService.grantItem(name, group, id, quantity, tier, locked, selectedOptions);
                        require(savedQuantity(player.index, nativeGroup, id) == expected,
                                "Game chưa xác nhận lưu đủ vật phẩm vào database.");
                        if (nativeGroup == 3) verifySavedEquipment(player);
                    }
                    String[] colors={"Trắng","Xanh lá","Xanh dương","Vàng","Tím","Cam"};
                    return message("Đã gửi " + quantity + " × " + template.name + (special?" · Cấp "+rank+" · "+colors[color]:"") + " cho " + name + ".");
                };
            }
            case "character_limit_save", "character_limit_reset" -> {
                String key=str(p,"key",30),revision=str(p,"revision",64);
                Integer maximum=action.equals("character_limit_reset")?null:number(p,"maximum",0,2_000_000_000);
                return ()->{core.CharacterStatLimits.save(key,maximum,revision);int count=core.CharacterStatLimits.refreshOnline();return message("Đã cập nhật giới hạn thuộc tính; áp dụng cho "+count+" nhân vật online. Giới hạn % luôn tối đa 100%.");};
            }
            case "event_drop_save", "event_drop_reset" -> {
                String revision=str(p,"revision",64);int event=number(p,"event_id",1,6);
                String mode=action.equals("event_drop_reset")?"legacy":str(p,"mode",10);
                require(Set.of("legacy","off","custom").contains(mode),"Chế độ rơi không hợp lệ.");
                Integer chance=null,quantity=null;List<core.EventDropConfig.Item> items=null;
                if(mode.equals("custom")){chance=number(p,"chance_bp",0,10000);quantity=number(p,"quantity",1,100);items=core.EventDropConfig.items(p.get("items"));require(!items.isEmpty(),"Chọn ít nhất một vật phẩm rơi.");}
                else require(!p.has("chance_bp")&&!p.has("quantity")&&!p.has("items"),"Chỉ gửi danh sách/tỷ lệ/số lượng ở chế độ Tùy chỉnh.");
                Integer rate=chance,qty=quantity;List<core.EventDropConfig.Item> chosen=items;
                return ()->{core.EventDropConfig.save(event,mode,rate,qty,chosen,revision);return message("Đã lưu vật phẩm rơi cho sự kiện ID "+event+". Áp dụng khi sự kiện này đang chạy; đổi sự kiện trong hso.conf cần khởi động lại game.");};
            }
            case "medal_drop_save", "medal_drop_reset" -> {
                checkRevision(p,MedalDropConfig.snapshot());
                String source=str(p,"source",16), revision=str(p,"revision",64);MedalDropConfig.validateSource(source);
                if(action.equals("medal_drop_reset")) return () -> {
                    MedalDropConfig.save(source,"legacy",null,null,null,revision);
                    return message("Đã khôi phục nguồn rơi nguyên liệu về cơ chế gốc.");
                };
                String mode=str(p,"mode",10);
                require(mode.equals("legacy") || mode.equals("off") || mode.equals("custom"),"Chế độ rơi không hợp lệ.");
                if(!mode.equals("custom")) {
                    require(!p.has("chance_bp") && !p.has("quantity") && !p.has("material_ids"),"Chỉ gửi tỷ lệ, số lượng và nguyên liệu khi dùng chế độ Tùy chỉnh.");
                    return () -> {
                        MedalDropConfig.save(source,mode,null,null,null,revision);
                        return message(mode.equals("off")?"Đã tắt rơi nguyên liệu từ nguồn đã chọn.":"Đã dùng lại cơ chế rơi nguyên liệu gốc.");
                    };
                }
                int rate=number(p,"chance_bp",0,10000), quantity=number(p,"quantity",1,100);
                List<Short> ids=MedalDropConfig.materialIds(p.get("material_ids"));
                return () -> {
                    MedalDropConfig.save(source,mode,rate,quantity,ids,revision);
                    return message("Đã lưu tỷ lệ rơi nguyên liệu mề đay. Áp dụng trực tiếp cho các lượt rơi tiếp theo.");
                };
            }
            case "boss_spawn_save", "boss_spawn_reset" -> {
                checkRevision(p,BossSpawnConfig.snapshot());
                int mapId=number(p,"map_id",0,32767), bossId=number(p,"boss_id",0,32767);
                BossSpawnConfig.validatePair(mapId,bossId);
                String revision=str(p,"revision",64);
                if (action.equals("boss_spawn_reset")) return () -> {
                    BossSpawnConfig.reset(mapId,bossId,revision);
                    return message("Đã bật boss và khôi phục tỷ lệ 100%, thử lại 60 giây, HP/Dame gốc cho lần xuất hiện kế tiếp.");
                };
                int chance=number(p,"chance_bp",0,10000), retry=number(p,"retry_seconds",10,86400);
                boolean enabled=BossSpawnConfig.bool(p,"enabled");
                Integer hp=BossSpawnConfig.optionalNumber(p,"hp",1,2_000_000_000),damage=BossSpawnConfig.optionalNumber(p,"damage",0,100_000_000);
                return () -> {
                    BossSpawnConfig.save(mapId,bossId,chance,retry,enabled,hp,damage,revision);
                    return message(enabled?"Đã lưu cấu hình boss. HP/Dame áp dụng từ lần xuất hiện kế tiếp; boss đang sống giữ chỉ số hiện tại.":"Đã tắt boss tại map đã chọn, gỡ boss đang sống và chặn xuất hiện lại. Không cấp quà khi tắt.");
                };
            }
            case "battle_unit_save", "battle_unit_reset" -> {
                int map=number(p,"map_id",0,32767),mob=number(p,"mob_id",0,32767);String revision=str(p,"revision",64);
                JsonObject values=action.equals("battle_unit_reset")?null:p.getAsJsonObject("values");require(action.equals("battle_unit_reset")||values!=null,"Thiếu thông số lính/nhà.");
                return ()->{core.BattleUnitConfig.saveUnit(map,mob,values,revision);return message("Đã lưu lính/nhà. Chỉ số áp dụng khi mở trận hoặc hồi sinh tiếp theo, không hồi máu đối tượng đang sống.");};
            }
            case "battle_drop_save", "battle_drop_reset" -> {
                String source=str(p,"source",10),revision=str(p,"revision",64),mode=action.equals("battle_drop_reset")?"legacy":str(p,"mode",10);
                require(Set.of("legacy","off","custom").contains(mode),"Chế độ rơi không hợp lệ.");Integer chance=null,qty=null;List<core.BattleUnitConfig.Item> items=null;
                if(mode.equals("custom")){chance=number(p,"chance_bp",0,10000);qty=number(p,"quantity",1,100);items=core.BattleUnitConfig.items(p.get("items"));}
                else require(!p.has("chance_bp")&&!p.has("quantity")&&!p.has("items"),"Chỉ gửi tỷ lệ/số lượng/vật phẩm ở chế độ Tùy chỉnh.");
                Integer rate=chance,quantity=qty;List<core.BattleUnitConfig.Item> chosen=items;
                return ()->{core.BattleUnitConfig.saveLoot(source,mode,rate,quantity,chosen,revision);return message("Đã lưu rơi đồ chiến trường. Lượt hạ tiếp theo dùng cấu hình mới; giữ nguyên điểm và luật thắng trận.");};
            }
            case "battle_settings" -> {
                checkRevision(p, battlefield());
                require(AdminService.getBattlefieldSettings().status == 0, "Chỉ sửa lịch khi chiến trường đang nghỉ.");
                String days = str(p, "days", 13); require(days.matches("[1-7](,[1-7])*"), "Ngày chiến trường không hợp lệ.");
                int rh = number(p, "register_hour", 0, 23), rm = number(p, "register_minute", 0, 59);
                int sh = number(p, "start_hour", 0, 23), sm = number(p, "start_minute", 0, 59);
                int duration = number(p, "battle_minutes", 1, 1440), houses = number(p, "houses", 1, 15);
                boolean respawn = bool(p, "respawn");
                require(sh * 60 + sm > rh * 60 + rm, "Giờ bắt đầu phải sau giờ mở đăng ký trong cùng ngày.");
                backup(Path.of("hso.conf"), "hso_conf");
                return () -> { AdminService.saveBattlefieldSettings(days, rh, rm, sh, sm, duration, houses, respawn); return message("Đã lưu lịch chiến trường vào game và hso.conf."); };
            }
            case "battle_open", "battle_start", "battle_finish" -> {
                int expected = number(p, "expected_status", 0, 2), actual = AdminService.getBattlefieldSettings().status;
                require(expected == actual, "Trạng thái chiến trường đã thay đổi. Tải lại trang.");
                require(action.equals("battle_open") ? actual == 0 : action.equals("battle_start") ? actual == 1 : actual != 0,
                        "Thao tác không phù hợp trạng thái chiến trường.");
                return () -> {
                    if (action.equals("battle_open")) AdminService.openBattlefieldRegistration();
                    else if (action.equals("battle_start")) AdminService.startBattlefieldNow();
                    else AdminService.finishBattlefieldNow();
                    return message(action.equals("battle_open") ? "Đã mở đăng ký chiến trường." : action.equals("battle_start") ? "Đã bắt đầu chiến trường." : "Đã kết thúc / đóng đăng ký chiến trường.");
                };
            }
            case "memory_gc" -> {
                require(System.currentTimeMillis() - lastGc >= 60000, "Chờ ít nhất 60 giây giữa hai lần yêu cầu dọn bộ nhớ.");
                return () -> {
                    lastGc = System.currentTimeMillis(); JsonObject result = new JsonObject(); result.add("before", memory());
                    System.gc(); result.add("after", memory());
                    result.addProperty("message", "Đã yêu cầu JVM thu gom rác. Lượng RAM thu hồi do Java quyết định.");
                    return result;
                };
            }
            default -> throw new IllegalArgumentException("Thao tác không được hỗ trợ.");
        }
    }

    private static Player online(String name) {
        for (Session s : new ArrayList<>(Session.client_entrys)) {
            if (s != null && s.connected && s.p != null && name.equals(s.p.name)) return s.p;
        }
        throw new IllegalArgumentException("Nhân vật không online hoặc không tồn tại.");
    }

    private static void validateBag(Player p, int group, short id, int quantity) {
        synchronized (p) {
            int current = group == 3 ? 0 : p.item.total_item_by_id(group, id);
            require(current + (long) quantity <= 32000 || group == 3, "Tổng vật phẩm cùng loại vượt 32.000; game sẽ cắt số lượng. Hãy giảm số lượng.");
            int slots = group == 3 ? quantity : current > 0 ? 0 : 1;
            require(p.item.get_bag_able() >= slots, "Hành trang không đủ ô trống.");
        }
    }

    private static int savedQuantity(int playerId, int group, short itemId) throws Exception {
        // The original Player.flush logs some SQL errors instead of propagating them.
        // Verify durable inventory before reporting success to the website.
        try (Connection db = SQL.gI().getConnection();
                PreparedStatement q = db.prepareStatement("SELECT item" + group + " FROM player WHERE id=?")) {
            q.setInt(1, playerId); int total = 0;
            try (ResultSet rows = q.executeQuery()) {
                require(rows.next(), "Nhân vật không còn trong database.");
                for (JsonElement raw : JsonParser.parseString(rows.getString(1)).getAsJsonArray()) {
                    JsonArray row = raw.getAsJsonArray();
                    if (row.get(0).getAsInt() == itemId) total += group == 3 ? 1 : row.get(1).getAsInt();
                }
            }
            db.rollback(); return total;
        }
    }

    private static ItemInfo item(int group, short id) {
        for (ItemInfo i : AdminService.findItems(Short.toString(id), group)) if (i.id == id) return i;
        throw new IllegalArgumentException("Không tìm thấy vật phẩm trong bộ nhớ game.");
    }

    private static List<OptionInfo> buffOptions(JsonElement raw, ItemInfo template, int group) {
        boolean custom = raw != null && !raw.isJsonNull();
        if (group != 3) {
            require(!custom, "Vật phẩm loại 4/7 không có thuộc tính tùy chọn.");
            return template.options;
        }
        if (!custom) return template.options; // Older/default forms preserve template stats.
        require(raw.isJsonArray() && raw.getAsJsonArray().size() >= 1, "Chọn ít nhất một thuộc tính.");
        List<Option> parsed = options(raw, template);
        Map<Byte, String> names = new HashMap<>();
        for (OptionInfo o : AdminService.getAllOptions()) names.put(o.id, o.name);
        List<OptionInfo> selected = new ArrayList<>();
        for (Option o : parsed) {
            require(o.param >= 0 && o.param <= 1_000_000, "Giá trị thuộc tính phải từ 0 đến 1.000.000.");
            selected.add(new OptionInfo(o.id, names.get(o.id), o.param, true));
        }
        return selected;
    }

    /** Verify the persisted ID, lock, tier and every base attribute, not just item count. */
    private static void verifySavedEquipment(Player player) throws Exception {
        JsonArray expected = new JsonArray();
        for (Item3 item : player.item.bag3) {
            if (item == null) continue;
            JsonArray row = new JsonArray(); row.add(item.id); row.add(item.clazz); row.add(item.type);
            row.add(item.level); row.add(item.icon); row.add(item.color); row.add(item.part); row.add(item.islock ? 1 : 0); row.add(item.tier);
            JsonArray attributes = new JsonArray();
            for (Option op : item.op) { JsonArray pair = new JsonArray(); pair.add(op.id); pair.add(op.getParam(0)); attributes.add(pair); }
            row.add(attributes); row.add(item.tierStar); row.add(item.time_use); row.add(item.expiry_date); expected.add(row);
        }
        try (Connection db = SQL.gI().getConnection(); PreparedStatement q = db.prepareStatement("SELECT item3 FROM player WHERE id=?")) {
            q.setInt(1, player.index);
            JsonArray actual = new JsonArray();
            try (ResultSet rs = q.executeQuery()) {
                require(rs.next(), "Nhân vật không còn trong database.");
                for (JsonElement element : JsonParser.parseString(rs.getString(1)).getAsJsonArray()) {
                    JsonArray saved = element.getAsJsonArray();
                    require(saved.size() == 13, "Dữ liệu trang bị đã lưu không đúng cấu trúc.");
                    actual.add(saved);
                }
            }
            db.rollback();
            require(expected.equals(actual), "Chưa xác nhận lưu đúng thuộc tính trang bị. Kiểm tra nhật ký và hành trang trước khi buff tiếp.");
        }
    }

    private static List<Option> options(JsonElement raw, ItemInfo template) {
        List<Option> result = new ArrayList<>();
        if (raw == null || raw.isJsonNull()) {
            if (template.options != null) for (OptionInfo o : template.options) result.add(new Option(o.id, o.param));
            return result;
        }
        require(raw.isJsonArray() && raw.getAsJsonArray().size() <= 64, "Tối đa 64 dòng thuộc tính.");
        Set<Integer> used = new HashSet<>();
        Set<Integer> valid = new HashSet<>(); for (OptionInfo o : AdminService.getAllOptions()) valid.add((int)o.id);
        for (JsonElement row : raw.getAsJsonArray()) {
            require(row.isJsonArray() && row.getAsJsonArray().size() == 2, "Thuộc tính cần dạng [[ID,giá trị]].");
            JsonObject q = new JsonObject(); q.add("id", row.getAsJsonArray().get(0)); q.add("param", row.getAsJsonArray().get(1));
            int id = number(q, "id", -128, 127), param = number(q, "param", Integer.MIN_VALUE, Integer.MAX_VALUE);
            require(valid.contains(id) && used.add(id), "ID thuộc tính không tồn tại hoặc bị trùng.");
            result.add(new Option(id, param));
        }
        return result;
    }

    private static JsonObject shop() {
        synchronized (Itemsellcoin.class) {
            JsonObject out = new JsonObject(); out.addProperty("enabled", Itemsellcoin.isEnabled());
            JsonArray rows = new JsonArray();
            for (Itemsellcoin i : Itemsellcoin.snapshot()) {
                JsonObject row = new JsonObject(); row.addProperty("id", i.id); row.addProperty("price", i.price); row.addProperty("color", i.color);
                try { row.addProperty("name", item(3, i.id).name); } catch (IllegalArgumentException e) { row.addProperty("name", "Item ID " + i.id); }
                JsonArray ops = new JsonArray();
                for (Option op : i.op) { JsonArray pair = new JsonArray(); pair.add(op.id); pair.add(op.param); ops.add(pair); }
                row.add("options", ops); rows.add(row);
            }
            out.add("items", rows); out.addProperty("revision", hash(JSON.toJson(out))); return out;
        }
    }

    private static JsonObject battlefield() {
        AdminService.BattlefieldSettings b = AdminService.getBattlefieldSettings();
        JsonObject out = new JsonObject();
        out.addProperty("days", b.days); out.addProperty("register_hour", b.registerHour); out.addProperty("register_minute", b.registerMinute);
        out.addProperty("start_hour", b.startHour); out.addProperty("start_minute", b.startMinute);
        out.addProperty("battle_minutes", b.battleMinutes); out.addProperty("houses", b.housesPerFaction); out.addProperty("respawn", b.respawnHouses);
        out.addProperty("revision", hash(JSON.toJson(out)));
        out.addProperty("status", b.status); out.addProperty("remaining_seconds", b.remainingSeconds);
        return out;
    }

    private JsonObject memory() {
        Runtime r = Runtime.getRuntime(); JsonObject o = new JsonObject();
        o.addProperty("used", r.totalMemory() - r.freeMemory()); o.addProperty("committed", r.totalMemory()); o.addProperty("max", r.maxMemory());
        o.addProperty("uptime_ms", ManagementFactory.getRuntimeMXBean().getUptime());
        o.addProperty("threads", ManagementFactory.getThreadMXBean().getThreadCount());
        o.addProperty("gc_wait_seconds", Math.max(0, (60000 - (System.currentTimeMillis() - lastGc) + 999) / 1000));
        return o;
    }

    private static void checkRevision(JsonObject params, JsonObject actual) {
        require(str(params, "revision", 64).equals(actual.get("revision").getAsString()), "Dữ liệu đã được sửa. Tải lại trang trước khi lưu.");
    }

    private static void backup(Path source, String prefix) throws IOException {
        if (!Files.isRegularFile(source)) {
            if (prefix.equals("hso_conf")) throw new IOException("Không tìm thấy hso.conf.");
            return;
        }
        require(Files.isWritable(source) && Files.isWritable(source.toAbsolutePath().getParent()), "File game chưa có quyền ghi.");
        Files.copy(source, BACKUPS.resolve(prefix + "_" + System.currentTimeMillis() + "_" + UUID.randomUUID() + ".bak"));
    }

    private static Path requestPath(String id) {
        require(id.matches("[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}"), "Mã lệnh không hợp lệ.");
        return REQUESTS.resolve(id + ".json");
    }
    private static JsonObject readRecord(Path p) throws IOException { return JsonParser.parseString(Files.readString(p, StandardCharsets.UTF_8)).getAsJsonObject(); }
    private static void writeNew(Path file, String value) throws IOException {
        try (FileChannel f = FileChannel.open(file, StandardOpenOption.CREATE_NEW, StandardOpenOption.WRITE)) {
            ByteBuffer bytes = StandardCharsets.UTF_8.encode(value); while (bytes.hasRemaining()) f.write(bytes); f.force(true);
        }
    }
    private static void replaceRecord(Path file, String value) throws IOException {
        Path temp = Files.createTempFile(REQUESTS, ".result-", ".tmp");
        try {
            try (FileChannel f = FileChannel.open(temp, StandardOpenOption.WRITE, StandardOpenOption.TRUNCATE_EXISTING)) {
                ByteBuffer bytes = StandardCharsets.UTF_8.encode(value); while (bytes.hasRemaining()) f.write(bytes); f.force(true);
            }
            try { Files.move(temp, file, StandardCopyOption.REPLACE_EXISTING, StandardCopyOption.ATOMIC_MOVE); }
            catch (AtomicMoveNotSupportedException e) { Files.move(temp, file, StandardCopyOption.REPLACE_EXISTING); }
        } finally { Files.deleteIfExists(temp); }
    }
    private static String str(JsonObject o, String key, int max) {
        JsonElement e = o.get(key);
        require(e != null && e.isJsonPrimitive() && e.getAsJsonPrimitive().isString(), "Thiếu " + key + ".");
        String s = e.getAsString(); require(!s.isBlank() && s.length() <= max && s.indexOf('\0') < 0, "Giá trị " + key + " không hợp lệ."); return s;
    }
    private static int number(JsonObject o, String key, int min, int max) {
        return (int)integer(o, key, min, max);
    }
    private static long integer(JsonObject o, String key, long min, long max) {
        JsonElement e = o.get(key); require(e != null && e.isJsonPrimitive() && e.getAsJsonPrimitive().isNumber(), "Thiếu số " + key + ".");
        String value = e.getAsString(); require(value.matches("-?[0-9]{1,11}"), "Số nguyên không hợp lệ.");
        long n; try { n = Long.parseLong(value); } catch (NumberFormatException ex) { throw new IllegalArgumentException("Số nguyên quá lớn."); }
        require(n >= min && n <= max, "Giá trị " + key + " ngoài giới hạn."); return n;
    }
    private static boolean bool(JsonObject o, String key) {
        JsonElement e = o.get(key); require(e != null && e.isJsonPrimitive() && e.getAsJsonPrimitive().isBoolean(), "Thiếu lựa chọn " + key + "."); return e.getAsBoolean();
    }
    private static String hash(String s) {
        try { return HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256").digest(s.getBytes(StandardCharsets.UTF_8))); }
        catch (Exception e) { throw new IllegalStateException(e); }
    }
    private static void require(boolean ok, String message) { if (!ok) throw new IllegalArgumentException(message); }
    private static JsonObject message(String text) { JsonObject o = new JsonObject(); o.addProperty("message", text); return o; }
    private static void reply(HttpExchange x, int status, JsonObject data) throws IOException {
        byte[] bytes = WIRE.toJson(data).getBytes(StandardCharsets.UTF_8);
        x.getResponseHeaders().set("Content-Type", "application/json; charset=utf-8");
        x.getResponseHeaders().set("Cache-Control", "no-store"); x.getResponseHeaders().set("X-Content-Type-Options", "nosniff");
        x.sendResponseHeaders(status, bytes.length); x.getResponseBody().write(bytes);
    }
}
