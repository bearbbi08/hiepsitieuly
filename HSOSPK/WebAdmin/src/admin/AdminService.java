package admin;

import client.Player;
import core.Manager;
import core.SQL;
import core.SaveData;
import core.ServerManager;
import core.Service;
import event_daily.ChienTruong;
import event_daily.ChienTruongConfig;
import io.Session;
import map.Map;
import template.Item3;
import template.Item47;
import template.ItemTemplate3;
import template.ItemTemplate4;
import template.ItemTemplate7;
import template.Option;
import template.OptionItem;

import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.StandardCopyOption;
import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.ResultSet;
import java.sql.Statement;
import java.util.ArrayList;
import java.util.Collections;
import java.util.List;
import java.util.LinkedHashMap;
import java.util.Locale;
import java.util.regex.Pattern;

public final class AdminService {

    private static final long START_TIME = System.currentTimeMillis();
    // Ubuntu keeps configuration outside the game tree. Preserve that symlink when saving.
    private static final Path CONFIG_PATH = resolveConfigPath();
    private static Path resolveConfigPath() {
        Path path = Path.of("hso.conf");
        try { return path.toRealPath(); }
        catch (IOException ignored) { return path.toAbsolutePath().normalize(); }
    }
    private static volatile boolean maintenanceScheduled;

    private AdminService() {
    }

    public static ServerStats getStats() {
        Runtime runtime = Runtime.getRuntime();
        long usedMemory = runtime.totalMemory() - runtime.freeMemory();
        long maxMemory = runtime.maxMemory();

        int accounts = queryCount("SELECT COUNT(*) FROM `account`");
        int characters = queryCount("SELECT COUNT(*) FROM `player`");
        int activeMaps = 0;
        try {
            for (Map[] maps : Map.entrys) {
                if (maps == null) {
                    continue;
                }
                for (Map map : maps) {
                    if (map != null) {
                        activeMaps++;
                    }
                }
            }
        } catch (Exception ignored) {
        }

        return new ServerStats(
                getOnlinePlayers().size(),
                accounts,
                characters,
                usedMemory,
                maxMemory,
                System.currentTimeMillis() - START_TIME,
                Session.client_entrys.size(),
                activeMaps,
                Manager.gI().exp,
                Manager.gI().event
        );
    }

    public static List<PlayerInfo> getOnlinePlayers() {
        List<PlayerInfo> result = new ArrayList<>();
        for (Session session : sessionSnapshot()) {
            if (session == null || !session.connected || session.p == null) {
                continue;
            }
            Player player = session.p;
            int mapId = player.map == null ? -1 : player.map.map_id;
            result.add(new PlayerInfo(
                    player.name,
                    session.user,
                    player.level,
                    mapId,
                    session.ip,
                    player.get_vang(),
                    player.get_ngoc()
            ));
        }
        result.sort((a, b) -> a.name.compareToIgnoreCase(b.name));
        return result;
    }

    public static void saveAll() {
        SaveData.process();
    }

    public static void broadcast(String message) throws IOException {
        String value = message == null ? "" : message.trim();
        if (value.isEmpty()) {
            throw new IllegalArgumentException("Nội dung thông báo đang trống.");
        }
        Manager.gI().chatKTGprocess("@Server: " + value);
    }

    public static boolean kickPlayer(String playerName) {
        if (playerName == null || playerName.isBlank()) {
            return false;
        }
        for (Session session : sessionSnapshot()) {
            if (session != null && session.p != null
                    && playerName.equalsIgnoreCase(session.p.name)) {
                try {
                    session.close();
                    return true;
                } catch (IOException exception) {
                    throw new IllegalStateException("Không thể ngắt kết nối " + playerName, exception);
                }
            }
        }
        return false;
    }

    public static List<ItemInfo> findItems(String search, int itemGroup) {
        String keyword = search == null ? "" : search.trim().toLowerCase(Locale.ROOT);
        List<ItemInfo> result = new ArrayList<>();
        if (itemGroup == 0 || itemGroup == 3) {
            for (ItemTemplate3 template : ItemTemplate3.item) {
                if (template == null) {
                    continue;
                }
                String name = template.getName() == null ? "" : template.getName();
                String category = itemCategory(template.getType());
                boolean matches = matchesItem(keyword, template.getId(), name, category)
                        || (isWeaponKeyword(keyword) && template.getType() > 7);
                if (!matches) {
                    continue;
                }
                List<OptionInfo> options = new ArrayList<>();
                if (template.getOp() != null) {
                    for (Option option : template.getOp()) {
                        if (option != null) {
                            options.add(new OptionInfo(option.id, optionName(option.id), option.param, true));
                        }
                    }
                }
                result.add(new ItemInfo(
                        3, template.getId(), name, template.getType(), category,
                        template.getClazz(), template.getLevel(), template.getColor(), options
                ));
            }
        }
        if (itemGroup == 0 || itemGroup == 4) {
            for (ItemTemplate4 template : ItemTemplate4.item) {
                if (template == null) continue;
                String name = template.getName() == null ? "" : template.getName();
                String category = "Vật phẩm sử dụng / Loại 4";
                if (matchesItem(keyword, template.getId(), name,
                        category + " " + safeText(template.getContent()))) {
                    result.add(new ItemInfo(
                            4, template.getId(), name, template.getType(), category,
                            (byte) 0, (short) 0, (byte) 0, Collections.emptyList()
                    ));
                }
            }
        }
        if (itemGroup == 0 || itemGroup == 7) {
            for (ItemTemplate7 template : ItemTemplate7.item) {
                if (template == null) continue;
                String name = template.getName() == null ? "" : template.getName();
                String category = "Nguyên liệu / Sự kiện / Loại 7";
                if (matchesItem(keyword, template.getId(), name,
                        category + " " + safeText(template.getContent()))) {
                    result.add(new ItemInfo(
                            7, template.getId(), name, template.getType(), category,
                            (byte) 0, (short) 0, template.getColor(), Collections.emptyList()
                    ));
                }
            }
        }
        result.sort((left, right) -> {
            int groupCompare = Integer.compare(left.itemGroup, right.itemGroup);
            return groupCompare != 0 ? groupCompare : Short.compare(left.id, right.id);
        });
        if (result.size() > 1000) return new ArrayList<>(result.subList(0, 1000));
        return result;
    }

    public static List<ItemInfo> findEquipment(String search) {
        return findItems(search, 3);
    }

    public static List<OptionInfo> getAllOptions() {
        List<OptionInfo> result = new ArrayList<>();
        for (int i = 0; i < OptionItem.entrys.size(); i++) {
            result.add(new OptionInfo((byte) i, optionName(i), 0, false));
        }
        return result;
    }

    public static void grantEquipment(String playerName, short itemId, int quantity,
                                      int tier, boolean locked, List<OptionInfo> selectedOptions)
            throws IOException {
        core.EquipmentGate.LOCK.readLock().lock();
        try {
        if (quantity < 1 || quantity > 100) {
            throw new IllegalArgumentException("Số lượng trang bị phải từ 1 đến 100.");
        }
        if (tier < 0 || tier > 15) {
            throw new IllegalArgumentException("Cấp cường hóa phải từ 0 đến 15.");
        }
        Player player = findOnlinePlayer(playerName);
        if (player == null) {
            throw new IllegalArgumentException("Nhân vật không online hoặc không tồn tại.");
        }
        ItemTemplate3 template = findItemTemplate(itemId);
        if (template == null) {
            throw new IllegalArgumentException("Không tìm thấy trang bị ID " + itemId + ".");
        }
        if (player.item.get_bag_able() < quantity) {
            throw new IllegalArgumentException("Hành trang chỉ còn " + player.item.get_bag_able()
                    + " ô, không đủ chỗ nhận " + quantity + " món.");
        }

        synchronized (player) {
            for (int count = 0; count < quantity; count++) {
                Item3 item = new Item3();
                item.id = template.getId();
                item.name = template.getName();
                item.clazz = template.getClazz();
                item.type = template.getType();
                item.level = template.getLevel();
                item.icon = template.getIcon();
                item.color = template.getColor();
                item.part = template.getPart();
                item.tier = (byte) tier;
                item.tierStar = 0;
                item.islock = locked;
                item.time_use = 0;
                item.expiry_date = 0;
                item.op = new ArrayList<>();
                if (selectedOptions != null) {
                    for (OptionInfo option : selectedOptions) {
                        if (option != null && option.selected) {
                            item.op.add(new Option(option.id, option.param, item.id));
                        }
                    }
                }
                player.item.add_item_bag3(item);
            }
            player.item.char_inventory(3);
            player.flush();
            Service.send_notice_box(player.conn,
                    "Admin đã gửi " + quantity + " " + template.getName() + " vào hành trang.");
        }
        System.out.println("Buff item: " + player.name + " nhận " + quantity
                + " x [" + itemId + "] " + template.getName());
    
        } finally { core.EquipmentGate.LOCK.readLock().unlock(); }
    }

    public static void grantItem(String playerName, int itemGroup, short itemId, int quantity,
                                 int tier, boolean locked, List<OptionInfo> selectedOptions)
            throws IOException {
        if (itemGroup == 3) {
            grantEquipment(playerName, itemId, quantity, tier, locked, selectedOptions);
            return;
        }
        if (itemGroup != 4 && itemGroup != 7) {
            throw new IllegalArgumentException("Loại vật phẩm không hợp lệ.");
        }
        if (quantity < 1 || quantity > 32_000) {
            throw new IllegalArgumentException("Số lượng phải từ 1 đến 32000.");
        }
        Player player = findOnlinePlayer(playerName);
        if (player == null) {
            throw new IllegalArgumentException("Nhân vật không online hoặc không tồn tại.");
        }
        String itemName = findStackableItemName(itemGroup, itemId);
        if (itemName == null) {
            throw new IllegalArgumentException("Không tìm thấy vật phẩm loại "
                    + itemGroup + " ID " + itemId + ".");
        }
        synchronized (player) {
            Item47 item = new Item47();
            item.id = itemId;
            item.quantity = (short) quantity;
            item.category = (byte) itemGroup;
            player.item.add_item_bag47(itemGroup, item);
            player.item.char_inventory(itemGroup);
            player.flush();
            Service.send_notice_box(player.conn,
                    "Admin đã gửi " + quantity + " " + itemName + " vào hành trang.");
        }
        System.out.println("Buff item: " + player.name + " nhận " + quantity
                + " x loại " + itemGroup + " [" + itemId + "] " + itemName);
    }

    public static int buffEquipmentVersion() { return 1; }

    /** Build every item before changing the bag; ranks use the original crafting formulas. */
    public static void grantSpecialEquipment(String playerName,int group,short itemId,int quantity,
            int rank,int color,int clazz,int tier,boolean locked,List<OptionInfo> customOptions) throws IOException {
        core.EquipmentGate.LOCK.readLock().lock();
        try {
        core.GiftEquipment.require(group==8||group==9,"Nhóm trang bị đặc biệt không hợp lệ.");
        core.GiftEquipment.require(quantity>=1&&quantity<=100,"Số lượng trang bị từ 1 đến 100.");
        core.GiftEquipment.require(tier>=0&&tier<=15&&(group!=9||tier==0),"Mề đay dùng bậc nâng cấp, không có cường hóa riêng.");
        if(customOptions!=null) {
            core.GiftEquipment.require(!customOptions.isEmpty()&&customOptions.size()<=64,"Chọn từ 1 đến 64 thuộc tính.");
            java.util.Set<Byte> valid=new java.util.HashSet<>(),used=new java.util.HashSet<>();
            for(OptionInfo o:getAllOptions())valid.add(o.id);
            for(OptionInfo o:customOptions)core.GiftEquipment.require(o!=null&&o.selected&&valid.contains(o.id)&&used.add(o.id)&&o.param>=0&&o.param<=1_000_000,"Thuộc tính không hợp lệ hoặc bị trùng.");
        }
        Player player=findOnlinePlayer(playerName);
        core.GiftEquipment.require(player!=null,"Nhân vật không online hoặc không tồn tại.");
        com.google.gson.JsonObject row=new com.google.gson.JsonObject();
        row.addProperty("group",group);row.addProperty("id",itemId);row.addProperty("rank",rank);row.addProperty("color",color);row.addProperty("clazz",clazz);
        synchronized(player) {
            core.GiftEquipment.require(player.item.get_bag_able()>=quantity,"Hành trang không đủ ô trống cho toàn bộ trang bị.");
            List<Item3> generated=new ArrayList<>();
            for(int i=0;i<quantity;i++) {
                Item3 item=core.GiftEquipment.special(row);
                if(group==8)item.tier=(byte)tier;
                item.islock=locked;
                if(customOptions!=null) {
                    item.op=new ArrayList<>();
                    for(OptionInfo o:customOptions)item.op.add(new Option(o.id,o.param,item.id));
                }
                item.UpdateName();generated.add(item);
            }
            for(Item3 item:generated)player.item.add_item_bag3(item);
            player.item.char_inventory(3);player.flush();
            Service.send_notice_box(player.conn,"Admin đã gửi "+quantity+" "+generated.get(0).name+" vào hành trang.");
        }
        System.out.println("Buff special equipment: "+player.name+" nhận "+quantity+" x ["+itemId+"] cấp "+rank);
    
        } finally { core.EquipmentGate.LOCK.readLock().unlock(); }
    }

    public static List<GiftCodeInfo> getGiftCodes() {
        if (!SQL.is_connected) {
            return Collections.emptyList();
        }
        List<GiftCodeInfo> result = new ArrayList<>();
        String sql = "SELECT `id`,`giftname`,`limit`,`item3`,`item4`,`item7`,`vang`,`ngoc`,"
                + "`empty_box`,`giftfor` FROM `giftcode` ORDER BY `id` DESC LIMIT 500";
        try (Connection connection = SQL.gI().getConnection();
             PreparedStatement statement = connection.prepareStatement(sql);
             ResultSet rs = statement.executeQuery()) {
            while (rs.next()) {
                result.add(new GiftCodeInfo(
                        rs.getInt("id"),
                        rs.getString("giftname"),
                        rs.getInt("limit"),
                        rs.getString("item3"),
                        rs.getString("item4"),
                        rs.getString("item7"),
                        rs.getLong("vang"),
                        rs.getInt("ngoc"),
                        rs.getInt("empty_box"),
                        rs.getString("giftfor")
                ));
            }
            connection.rollback();
        } catch (Exception exception) {
            throw new IllegalStateException("Không đọc được danh sách giftcode.", exception);
        }
        return result;
    }

    public static void createGiftCode(String code, int limit, String giftFor,
                                      long gold, int gems, List<Short> item3Ids,
                                      String item4Json, String item7Json) {
        String normalized = code == null ? "" : code.trim().toLowerCase(Locale.ROOT);
        if (!Pattern.matches("^[a-z0-9]{1,15}$", normalized)) {
            throw new IllegalArgumentException("Giftcode chỉ gồm chữ thường/số và tối đa 15 ký tự.");
        }
        if (limit < 1) {
            throw new IllegalArgumentException("Giới hạn lượt dùng phải lớn hơn 0.");
        }
        String target = giftFor == null || giftFor.isBlank() ? "0" : giftFor.trim();
        String item3Json = equipmentIdsToJson(item3Ids);
        String normalizedItem4 = normalizeRewardJson(item4Json);
        String normalizedItem7 = normalizeRewardJson(item7Json);
        int emptySlots = (item3Ids == null ? 0 : item3Ids.size())
                + countJsonRewards(normalizedItem4) + countJsonRewards(normalizedItem7);

        String sql = "INSERT INTO `giftcode` (`giftname`,`limit`,`item3`,`item4`,`item5`,"
                + "`item7`,`item47random`,`countrandom`,`vang`,`ngoc`,`empty_box`,`message`,`giftfor`)"
                + " VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)";
        try (Connection connection = SQL.gI().getConnection();
             PreparedStatement statement = connection.prepareStatement(sql)) {
            statement.setString(1, normalized);
            statement.setInt(2, limit);
            statement.setString(3, item3Json);
            statement.setString(4, normalizedItem4);
            statement.setString(5, "[]");
            statement.setString(6, normalizedItem7);
            statement.setString(7, "[]");
            statement.setInt(8, 0);
            statement.setLong(9, gold);
            statement.setInt(10, gems);
            statement.setInt(11, Math.min(127, emptySlots));
            statement.setString(12, "Tạo từ HSO Control Panel");
            statement.setString(13, target);
            statement.executeUpdate();
            connection.commit();
        } catch (Exception exception) {
            throw new IllegalStateException("Không tạo được giftcode. Có thể tên code đã tồn tại.", exception);
        }
    }

    public static void deleteGiftCode(int id) {
        try (Connection connection = SQL.gI().getConnection();
             PreparedStatement statement = connection.prepareStatement(
                     "DELETE FROM `giftcode` WHERE `id` = ?")) {
            statement.setInt(1, id);
            statement.executeUpdate();
            connection.commit();
        } catch (Exception exception) {
            throw new IllegalStateException("Không xóa được giftcode.", exception);
        }
    }

    public static void setExp(int exp) throws IOException {
        if (exp < 1 || exp > 1000) {
            throw new IllegalArgumentException("Hệ số EXP phải từ 1 đến 1000.");
        }
        Manager.gI().exp = exp;
        updateConfig("exp", Integer.toString(exp));
    }

    public static void setEventForNextRestart(int event) throws IOException {
        if (event < 0 || event > 6) {
            throw new IllegalArgumentException("Mã sự kiện phải từ 0 đến 6.");
        }
        updateConfig("event", Integer.toString(event));
    }

    public static BattlefieldSettings getBattlefieldSettings() {
        int status = ChienTruong.gI().getStatus();
        return new BattlefieldSettings(
                ChienTruongConfig.getDays(),
                ChienTruongConfig.getRegisterHour(),
                ChienTruongConfig.getRegisterMinute(),
                ChienTruongConfig.getStartHour(),
                ChienTruongConfig.getStartMinute(),
                ChienTruongConfig.getBattleMinutes(),
                ChienTruongConfig.getHousesPerFaction(),
                ChienTruongConfig.isRespawnHouses(),
                status,
                ChienTruong.gI().getTime());
    }

    public static void saveBattlefieldSettings(String days, int registerHour, int registerMinute,
            int startHour, int startMinute, int battleMinutes, int housesPerFaction,
            boolean respawnHouses) throws IOException {
        ChienTruongConfig.apply(days, registerHour, registerMinute, startHour, startMinute,
                battleMinutes, housesPerFaction, respawnHouses);
        LinkedHashMap<String, String> values = new LinkedHashMap<>();
        values.put("chien_truong_days", ChienTruongConfig.getDays());
        values.put("chien_truong_register_hour", Integer.toString(registerHour));
        values.put("chien_truong_register_minute", Integer.toString(registerMinute));
        values.put("chien_truong_start_hour", Integer.toString(startHour));
        values.put("chien_truong_start_minute", Integer.toString(startMinute));
        values.put("chien_truong_battle_minutes", Integer.toString(battleMinutes));
        values.put("chien_truong_houses_per_faction", Integer.toString(housesPerFaction));
        values.put("chien_truong_respawn_houses", Boolean.toString(respawnHouses));
        updateConfigs(values);
    }

    public static void openBattlefieldRegistration() throws IOException {
        if (!ChienTruong.gI().openRegisterForSeconds(ChienTruongConfig.getRegistrationSeconds())) {
            throw new IllegalStateException("Chiến trường đang mở đăng ký hoặc đang diễn ra.");
        }
        Manager.gI().chatKTGprocess("Chiến trường đã mở đăng ký. Hãy đến NPC Mr. Ballard tại Hang Lửa để đăng ký.");
    }

    public static void startBattlefieldNow() throws IOException {
        ChienTruong.gI().startNow();
    }

    public static void finishBattlefieldNow() throws IOException {
        ChienTruong.gI().finishNow();
    }

    public static synchronized boolean scheduleMaintenance(int totalSeconds) {
        if (maintenanceScheduled) {
            return false;
        }
        maintenanceScheduled = true;
        Thread worker = new Thread(() -> {
            try {
                for (int remaining = totalSeconds; remaining > 0; remaining--) {
                    if (remaining == totalSeconds || remaining == 180 || remaining == 60
                            || remaining == 30 || remaining == 10) {
                        String timeText = remaining >= 60
                                ? (remaining / 60) + " phút"
                                : remaining + " giây";
                        try {
                            broadcast("Máy chủ sẽ bảo trì sau " + timeText
                                    + ". Vui lòng thoát game để tránh mất dữ liệu.");
                        } catch (Exception exception) {
                            exception.printStackTrace();
                        }
                        System.out.println("Bảo trì sau " + timeText + ".");
                    }
                    Thread.sleep(1000);
                }
                shutdown(false);
            } catch (InterruptedException exception) {
                Thread.currentThread().interrupt();
                maintenanceScheduled = false;
            }
        }, "hso-maintenance-countdown");
        worker.setDaemon(false);
        worker.start();
        return true;
    }

    public static void shutdown(boolean restart) {
        Thread worker = new Thread(() -> {
            try {
                System.out.println(restart
                        ? "Đang lưu dữ liệu và khởi động lại server..."
                        : "Đang lưu dữ liệu và tắt server...");
                try {
                    Manager.gI().chatKTGprocess("@Server: Máy chủ đang lưu dữ liệu và sẽ ngắt kết nối.");
                } catch (Exception ignored) {
                }
                SaveData.process();
                if (restart) {
                    Files.writeString(Path.of("restart.flag"), "restart", StandardCharsets.UTF_8);
                }
                for (Session session : sessionSnapshot()) {
                    if (session == null) {
                        continue;
                    }
                    try {
                        session.p = null;
                        session.close();
                    } catch (Exception ignored) {
                    }
                }
                try {
                    Manager.gI().close();
                } catch (Exception ignored) {
                }
                try {
                    ServerManager.gI().close();
                } catch (Exception ignored) {
                }
                try {
                    SQL.gI().close();
                } catch (Exception ignored) {
                }
            } catch (Exception exception) {
                exception.printStackTrace();
            } finally {
                System.exit(0);
            }
        }, "hso-admin-shutdown");
        worker.setDaemon(false);
        worker.start();
    }

    public static String formatDuration(long millis) {
        long seconds = Math.max(0, millis / 1000);
        long days = seconds / 86_400;
        long hours = (seconds % 86_400) / 3_600;
        long minutes = (seconds % 3_600) / 60;
        long remainSeconds = seconds % 60;
        return days > 0
                ? String.format(Locale.ROOT, "%dd %02d:%02d:%02d", days, hours, minutes, remainSeconds)
                : String.format(Locale.ROOT, "%02d:%02d:%02d", hours, minutes, remainSeconds);
    }

    private static int queryCount(String sql) {
        if (!SQL.is_connected) {
            return 0;
        }
        try (Connection connection = SQL.gI().getConnection();
             Statement statement = connection.createStatement();
             ResultSet resultSet = statement.executeQuery(sql)) {
            return resultSet.next() ? resultSet.getInt(1) : 0;
        } catch (Exception exception) {
            System.err.println("Không thể đọc thống kê CSDL: " + exception.getMessage());
            return 0;
        }
    }

    private static Player findOnlinePlayer(String playerName) {
        if (playerName == null) {
            return null;
        }
        for (Session session : sessionSnapshot()) {
            if (session != null && session.connected && session.p != null
                    && playerName.equalsIgnoreCase(session.p.name)) {
                return session.p;
            }
        }
        return null;
    }

    private static ItemTemplate3 findItemTemplate(short itemId) {
        for (ItemTemplate3 template : ItemTemplate3.item) {
            if (template != null && template.getId() == itemId) {
                return template;
            }
        }
        return null;
    }

    private static String itemCategory(byte type) {
        if (type == 0 || type == 1) return "Áo/Giáp";
        if (type == 2) return "Nón";
        if (type == 3) return "Găng tay";
        if (type == 4) return "Nhẫn";
        if (type == 5) return "Dây chuyền";
        if (type == 6) return "Giày";
        if (type == 7) return "Trang bị khác";
        if (type > 7) return "Vũ khí";
        return "Khác";
    }

    private static boolean matchesItem(String keyword, short id, String name, String extra) {
        return keyword.isEmpty()
                || Short.toString(id).contains(keyword)
                || name.toLowerCase(Locale.ROOT).contains(keyword)
                || extra.toLowerCase(Locale.ROOT).contains(keyword);
    }

    private static String safeText(String value) {
        return value == null ? "" : value;
    }

    private static String findStackableItemName(int itemGroup, short itemId) {
        if (itemGroup == 4) {
            for (ItemTemplate4 template : ItemTemplate4.item) {
                if (template != null && template.getId() == itemId) return template.getName();
            }
        } else if (itemGroup == 7) {
            for (ItemTemplate7 template : ItemTemplate7.item) {
                if (template != null && template.getId() == itemId) return template.getName();
            }
        }
        return null;
    }

    private static boolean isWeaponKeyword(String keyword) {
        return keyword.equals("vu khi") || keyword.equals("vũ khí")
                || keyword.equals("vukhi") || keyword.equals("weapon");
    }

    private static String optionName(int id) {
        int unsignedId = id < 0 ? id + 256 : id;
        if (unsignedId >= 0 && unsignedId < OptionItem.entrys.size()) {
            String name = OptionItem.entrys.get(unsignedId).getName();
            if (name != null && !name.isBlank()) {
                return name;
            }
        }
        return "Option " + id;
    }

    private static String equipmentIdsToJson(List<Short> ids) {
        if (ids == null || ids.isEmpty()) {
            return "[]";
        }
        StringBuilder json = new StringBuilder("[");
        for (Short id : ids) {
            if (id == null || findItemTemplate(id) == null) {
                throw new IllegalArgumentException("Có ID trang bị không hợp lệ: " + id);
            }
            if (json.length() > 1) {
                json.append(',');
            }
            json.append('[').append(id).append(",1]");
        }
        return json.append(']').toString();
    }

    private static String normalizeRewardJson(String json) {
        String value = json == null ? "" : json.trim();
        if (value.isEmpty()) {
            return "[]";
        }
        if (!value.matches("^\\[\\s*(\\[\\s*\\d+\\s*,\\s*\\d+\\s*]\\s*,?\\s*)*]$")) {
            throw new IllegalArgumentException(
                    "Vật phẩm loại 4/7 phải theo dạng [[id,số lượng],[id,số lượng]].");
        }
        return value;
    }

    private static int countJsonRewards(String json) {
        int count = 0;
        for (int i = 0; i < json.length(); i++) {
            if (json.charAt(i) == '[' && i + 1 < json.length() && json.charAt(i + 1) != '[') {
                count++;
            }
        }
        return count;
    }

    private static List<Session> sessionSnapshot() {
        synchronized (Session.client_entrys) {
            return new ArrayList<>(Session.client_entrys);
        }
    }

    private static synchronized void updateConfig(String key, String value) throws IOException {
        LinkedHashMap<String, String> values = new LinkedHashMap<>();
        values.put(key, value);
        updateConfigs(values);
    }

    private static synchronized void updateConfigs(java.util.Map<String, String> values) throws IOException {
        List<String> lines = Files.exists(CONFIG_PATH)
                ? Files.readAllLines(CONFIG_PATH, StandardCharsets.UTF_8)
                : new ArrayList<>();
        List<String> updated = new ArrayList<>();
        List<String> remaining = new ArrayList<>(values.keySet());
        for (String line : lines) {
            String trimmed = line.trim();
            boolean replaced = false;
            if (!trimmed.startsWith("#")) {
                for (String key : values.keySet()) {
                    if (trimmed.matches("^" + Pattern.quote(key) + "\\s*:.*$")) {
                        updated.add(key + ": " + values.get(key));
                        remaining.remove(key);
                        replaced = true;
                        break;
                    }
                }
            }
            if (!replaced) {
                updated.add(line);
            }
        }
        for (String key : remaining) {
            updated.add(key + ": " + values.get(key));
        }

        Path temp = CONFIG_PATH.resolveSibling(CONFIG_PATH.getFileName() + ".tmp");
        Files.write(temp, updated, StandardCharsets.UTF_8);
        try {
            if (Files.exists(CONFIG_PATH)) Files.setPosixFilePermissions(temp, Files.getPosixFilePermissions(CONFIG_PATH));
        } catch (UnsupportedOperationException ignored) { /* Windows uses ACLs. */ }
        try {
            Files.move(temp, CONFIG_PATH, StandardCopyOption.REPLACE_EXISTING, StandardCopyOption.ATOMIC_MOVE);
        } catch (IOException exception) {
            Files.move(temp, CONFIG_PATH, StandardCopyOption.REPLACE_EXISTING);
        }
    }

    public static final class BattlefieldSettings {
        public final String days;
        public final int registerHour;
        public final int registerMinute;
        public final int startHour;
        public final int startMinute;
        public final int battleMinutes;
        public final int housesPerFaction;
        public final boolean respawnHouses;
        public final int status;
        public final int remainingSeconds;

        public BattlefieldSettings(String days, int registerHour, int registerMinute,
                int startHour, int startMinute, int battleMinutes, int housesPerFaction,
                boolean respawnHouses, int status, int remainingSeconds) {
            this.days = days;
            this.registerHour = registerHour;
            this.registerMinute = registerMinute;
            this.startHour = startHour;
            this.startMinute = startMinute;
            this.battleMinutes = battleMinutes;
            this.housesPerFaction = housesPerFaction;
            this.respawnHouses = respawnHouses;
            this.status = status;
            this.remainingSeconds = remainingSeconds;
        }
    }

    public static final class ServerStats {
        public final int onlinePlayers;
        public final int accounts;
        public final int characters;
        public final long usedMemory;
        public final long maxMemory;
        public final long uptime;
        public final int sessions;
        public final int activeMaps;
        public final int exp;
        public final int event;

        private ServerStats(int onlinePlayers, int accounts, int characters,
                            long usedMemory, long maxMemory, long uptime,
                            int sessions, int activeMaps, int exp, int event) {
            this.onlinePlayers = onlinePlayers;
            this.accounts = accounts;
            this.characters = characters;
            this.usedMemory = usedMemory;
            this.maxMemory = maxMemory;
            this.uptime = uptime;
            this.sessions = sessions;
            this.activeMaps = activeMaps;
            this.exp = exp;
            this.event = event;
        }
    }

    public static final class PlayerInfo {
        public final String name;
        public final String account;
        public final int level;
        public final int mapId;
        public final String ip;
        public final long gold;
        public final int gems;

        private PlayerInfo(String name, String account, int level, int mapId,
                           String ip, long gold, int gems) {
            this.name = name;
            this.account = account;
            this.level = level;
            this.mapId = mapId;
            this.ip = ip;
            this.gold = gold;
            this.gems = gems;
        }
    }

    public static final class ItemInfo {
        public final int itemGroup;
        public final short id;
        public final String name;
        public final byte type;
        public final String category;
        public final byte clazz;
        public final short level;
        public final byte color;
        public final List<OptionInfo> options;

        private ItemInfo(int itemGroup, short id, String name, byte type, String category,
                         byte clazz, short level, byte color, List<OptionInfo> options) {
            this.itemGroup = itemGroup;
            this.id = id;
            this.name = name;
            this.type = type;
            this.category = category;
            this.clazz = clazz;
            this.level = level;
            this.color = color;
            this.options = options;
        }
    }

    public static final class OptionInfo {
        public final byte id;
        public final String name;
        public int param;
        public boolean selected;

        public OptionInfo(byte id, String name, int param, boolean selected) {
            this.id = id;
            this.name = name;
            this.param = param;
            this.selected = selected;
        }
    }

    public static final class GiftCodeInfo {
        public final int id;
        public final String code;
        public final int limit;
        public final String item3;
        public final String item4;
        public final String item7;
        public final long gold;
        public final int gems;
        public final int emptySlots;
        public final String giftFor;

        private GiftCodeInfo(int id, String code, int limit, String item3,
                             String item4, String item7, long gold, int gems,
                             int emptySlots, String giftFor) {
            this.id = id;
            this.code = code;
            this.limit = limit;
            this.item3 = item3;
            this.item4 = item4;
            this.item7 = item7;
            this.gold = gold;
            this.gems = gems;
            this.emptySlots = emptySlots;
            this.giftFor = giftFor;
        }
    }
}
