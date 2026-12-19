package core;

import client.Player;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.google.gson.JsonParser;
import java.io.IOException;
import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.ResultSet;
import java.sql.SQLException;
import java.util.Arrays;
import java.util.concurrent.TimeUnit;

/** Account and inventory writes share the gate used for character entry and inventory changes. */
public final class GameAccountAdmin {
    public static final String DELETE = "account_delete";
    public static final String RESET = "inventory_reset";
    private static final String[] BAG_COLUMNS = {"item3", "item4", "item7"};

    private GameAccountAdmin() { }

    public static boolean handles(String action) {
        return DELETE.equals(action) || RESET.equals(action);
    }

    public static JsonObject delete(int accountId, String username, String request, String actor) throws Exception {
        return run(DELETE, accountId, 0, username, request, actor);
    }

    public static JsonObject reset(int accountId, int playerId, String request, String actor) throws Exception {
        return run(RESET, accountId, playerId, null, request, actor);
    }

    private static JsonObject run(String action, int accountId, int playerId, String username,
                                  String request, String actor) throws Exception {
        try (Connection c = SQL.gI().getConnection()) {
            require(EquipmentGate.LOCK.writeLock().tryLock(3, TimeUnit.SECONDS),
                    "Game đang lưu hoặc xử lý giao dịch. Chờ một lúc rồi thử lại.");
            try {
                Player active = playerId == 0 ? null : EquipmentGate.activePlayer(playerId);
                if (active == null) return apply(c, action, accountId, playerId, username, request, actor, null);
                synchronized (active) {
                    require(EquipmentGate.editablePlayer(active) && active.conn.id == accountId
                            && active.item != null && active.item.bag3 != null && active.item.bag47 != null,
                            "Nhân vật đang đổi phiên hoặc điều khiển đệ tử. Về nhân vật chính hoặc thoát game rồi thử lại.");
                    return apply(c, action, accountId, playerId, username, request, actor, active);
                }
            } finally {
                EquipmentGate.LOCK.writeLock().unlock();
            }
        }
    }

    private static JsonObject apply(Connection c, String action, int accountId, int playerId, String username,
                                    String request, String actor, Player active) throws SQLException {
        JsonObject result = new JsonObject();
        try {
            requireTransactionalTables(c);
            try (PreparedStatement q = statement(c,
                    "SELECT status,result_json FROM web_live_commands WHERE request_id=? AND action=? FOR UPDATE",
                    request, action);
                 ResultSet rows = q.executeQuery()) {
                require(rows.next(), "Không tìm thấy lệnh quản trị.");
                String status = rows.getString("status");
                if ("done".equals(status)) {
                    JsonObject previous = JsonParser.parseString(rows.getString("result_json")).getAsJsonObject();
                    c.rollback();
                    return previous.getAsJsonObject("result");
                }
                require("pending".equals(status) || "unknown".equals(status), "Lệnh quản trị đã kết thúc.");
            }

            result.addProperty("account_id", accountId);
            JsonObject details = result.deepCopy();
            details.addProperty("request_id", request);
            try (PreparedStatement q = statement(c, "SELECT user,`char` FROM account WHERE id=? FOR UPDATE", accountId);
                 ResultSet account = q.executeQuery()) {
                require(account.next(), "Không tìm thấy tài khoản.");
                String name = account.getString("user");
                result.addProperty("user", name);
                details.addProperty("user", name);
                String characters = account.getString("char");
                if (DELETE.equals(action)) {
                    deleteAccount(c, accountId, name, username, characters, result, details);
                } else {
                    clearBag(c, playerId, characters, active, result, details);
                }
            }
            audit(c, action, actor, DELETE.equals(action) ? accountId : playerId, details);
            saveReceipt(c, request, result);
        } catch (IllegalArgumentException error) {
            c.rollback();
            throw error;
        } catch (SQLException error) {
            c.rollback();
            System.err.println("Game account transaction rolled back: SQLState=" + error.getSQLState());
            throw new IllegalArgumentException("Chưa lưu được thao tác. Kiểm tra database và thử lại.", error);
        }

        try {
            c.commit();
        } catch (SQLException uncertain) {
            if (active != null) {
                // A subsequent save must not overwrite a reset that might have committed.
                active.already_setup = false;
                active.conn.connected = false;
            }
            throw uncertain;
        }
        if (active != null) {
            Arrays.fill(active.item.bag3, null);
            active.item.bag47.clear();
            refresh(active);
        }
        return result;
    }

    private static void deleteAccount(Connection c, int accountId, String name, String confirmation, String characters,
                                      JsonObject result, JsonObject details) throws SQLException {
        require(confirmation.equals(name), "Tên tài khoản xác nhận không khớp.");
        require(EquipmentGate.sessions().stream().noneMatch(session -> session.usesGameAccount(accountId)),
                "Tài khoản còn phiên HSO đang mở. Thoát game và chờ lưu dữ liệu trước khi xóa.");
        details.addProperty("character_list", characters);
        try (PreparedStatement q = statement(c, "DELETE FROM account WHERE id=?", accountId)) {
            require(q.executeUpdate() == 1, "Không tìm thấy tài khoản.");
        }
        result.addProperty("message", "Đã xóa tài khoản đăng nhập " + name + ".");
    }

    private static void clearBag(Connection c, int playerId, String characters, Player active,
                                 JsonObject result, JsonObject details) throws SQLException {
        String name;
        JsonObject before = new JsonObject();
        try (PreparedStatement q = statement(c,
                "SELECT name,item3,item4,item7 FROM player WHERE id=? FOR UPDATE", playerId);
             ResultSet player = q.executeQuery()) {
            require(player.next(), "Không tìm thấy nhân vật.");
            name = player.getString("name");
            require(ownsCharacter(characters, name), "Nhân vật không thuộc tài khoản đã chọn.");
            if (active == null) {
                for (String column : BAG_COLUMNS) before.addProperty(column, player.getString(column));
            } else {
                require(active.index == playerId && name.equals(active.name), "Phiên chơi không khớp nhân vật.");
                before.addProperty("item3", GiftRewards.inventory(active.item.bag3).toString());
                before.addProperty("item4", GiftRewards.stackInventory(active.item.bag47, 4).toString());
                before.addProperty("item7", GiftRewards.stackInventory(active.item.bag47, 7).toString());
            }
        }
        try (PreparedStatement q = statement(c, "UPDATE player SET item3='[]',item4='[]',item7='[]' WHERE id=?", playerId)) {
            q.executeUpdate(); // An already empty bag is a valid reset.
        }
        for (JsonObject record : new JsonObject[]{result, details}) {
            record.addProperty("player_id", playerId);
            record.addProperty("player", name);
        }
        details.add("inventory_before", before);
        result.addProperty("message", "Đã đặt lại hành trang của " + name + ". Bản sao đã lưu trong Nhật ký thao tác.");
    }

    private static boolean ownsCharacter(String characters, String name) {
        if (characters == null || name == null) return false;
        try {
            JsonElement list = JsonParser.parseString(characters);
            if (!list.isJsonArray()) return false;
            for (JsonElement entry : list.getAsJsonArray()) {
                if (entry.isJsonPrimitive() && entry.getAsJsonPrimitive().isString()
                        && name.equalsIgnoreCase(entry.getAsString())) return true;
            }
        } catch (com.google.gson.JsonParseException invalid) {
            // Old database rows can contain a malformed character list.
        }
        return false;
    }

    private static void refresh(Player player) {
        try {
            EquipmentReclaim.cancelTrading(player);
            for (int group : new int[]{3, 4, 7}) player.item.char_inventory(group);
            Service.send_notice_box(player.conn, "Admin đã đặt lại hành trang. Giao dịch và gian hàng đang mở đã được đóng.");
        } catch (IOException | RuntimeException error) {
            System.err.println("Inventory reset refresh: " + error.getClass().getSimpleName());
        }
    }

    private static void requireTransactionalTables(Connection c) throws SQLException {
        try (PreparedStatement q = statement(c,
                "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' "
                        + "AND TABLE_NAME IN ('account','player','web_live_commands','web_audit')");
             ResultSet rows = q.executeQuery()) {
            require(rows.next() && rows.getInt(1) == 4,
                    "Cần bảng tài khoản, nhân vật và nhật ký dùng InnoDB để thực hiện thao tác.");
        }
    }

    private static void audit(Connection c, String action, String actor, int target, JsonObject details) throws SQLException {
        try (PreparedStatement q = statement(c,
                "INSERT INTO web_audit (actor,action,target,details,ip,created_at) VALUES (?,?,?,?,'game-server',NOW())",
                actor, action, String.valueOf(target), details.toString())) {
            q.executeUpdate();
        }
    }

    private static void saveReceipt(Connection c, String request, JsonObject result) throws SQLException {
        JsonObject receipt = new JsonObject();
        receipt.addProperty("request_id", request);
        receipt.addProperty("status", "done");
        receipt.add("message", result.get("message"));
        receipt.add("result", result);
        try (PreparedStatement q = statement(c,
                "UPDATE web_live_commands SET status='done',result_json=?,updated_at=NOW() WHERE request_id=?",
                receipt.toString(), request)) {
            require(q.executeUpdate() == 1, "Chưa lưu được kết quả lệnh.");
        }
    }

    public static JsonObject receipt(String request, String action) throws SQLException {
        try (Connection c = SQL.gI().getConnection();
             PreparedStatement q = statement(c, "SELECT result_json FROM web_live_commands "
                     + "WHERE request_id=? AND action=? AND status='done'", request, action);
             ResultSet row = q.executeQuery()) {
            return row.next() ? JsonParser.parseString(row.getString(1)).getAsJsonObject() : null;
        }
    }

    private static PreparedStatement statement(Connection c, String sql, Object... parameters) throws SQLException {
        PreparedStatement q = c.prepareStatement(sql);
        try {
            q.setQueryTimeout(5);
            for (int i = 0; i < parameters.length; i++) q.setObject(i + 1, parameters[i]);
            return q;
        } catch (SQLException error) {
            q.close();
            throw error;
        }
    }

    private static void require(boolean condition, String message) {
        if (!condition) throw new IllegalArgumentException(message);
    }
}
