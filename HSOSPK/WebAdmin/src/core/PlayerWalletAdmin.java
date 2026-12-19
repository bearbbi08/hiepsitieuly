package core;

import client.Player;
import com.google.gson.JsonElement;
import com.google.gson.JsonObject;
import com.google.gson.JsonParser;
import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.ResultSet;
import java.sql.SQLException;
import java.util.Locale;
import java.util.concurrent.TimeUnit;

/** Coordinates wallet adjustments with the same gate used by game input and inventory operations. */
public final class PlayerWalletAdmin {
    private PlayerWalletAdmin() { }

    private record Wallet(String name, long gold, long gems) { }

    public static JsonObject snapshot(int accountId, int playerId) throws Exception {
        PlayerWalletSchema.requireReady();
        require(EquipmentGate.LOCK.readLock().tryLock(3, TimeUnit.SECONDS), "Game đang bận. Tải lại số dư.");
        try {
            Player active = EquipmentGate.activePlayer(playerId);
            try (Connection c = SQL.gI().getConnection()) {
                Wallet wallet = ownedWallet(c, accountId, playerId, false);
                c.rollback();
                if (active == null) return snapshot(wallet, false, true);
                synchronized (active) {
                    require(active.conn.id == accountId, "Phiên đăng nhập không khớp tài khoản.");
                    return snapshot(new Wallet(wallet.name(), active.get_vang(), active.getNgocBalance()),
                            active.conn.connected, EquipmentGate.editablePlayer(active));
                }
            }
        } finally {
            EquipmentGate.LOCK.readLock().unlock();
        }
    }

    public static JsonObject adjust(int accountId, int playerId, String mode, long gold, long gems,
                                    String requestId, String actor) throws Exception {
        PlayerWalletSchema.requireReady();
        require("add".equals(mode) || "take".equals(mode), "Chọn Cấp hoặc Thu hồi.");
        require(gold >= 0 && gold <= CurrencyWallet.MAX && gems >= 0 && gems <= CurrencyWallet.MAX
                && (gold > 0 || gems > 0), "Nhập Vàng hoặc Ngọc từ 1 đến 20 tỷ.");
        try (Connection c = SQL.gI().getConnection()) {
            require(EquipmentGate.LOCK.writeLock().tryLock(3, TimeUnit.SECONDS),
                    "Game đang xử lý giao dịch. Tải lại số dư và thử lại.");
            try {
                Player active = EquipmentGate.activePlayer(playerId);
                if (active == null) {
                    return adjustLocked(c, accountId, playerId, null, mode, gold, gems, requestId, actor);
                }
                synchronized (active) {
                    require(EquipmentGate.editablePlayer(active) && active.conn.id == accountId,
                            "Nhân vật đang đổi phiên hoặc điều khiển đệ tử. Chuyển về nhân vật chính hoặc chờ thoát game xong rồi thử lại.");
                    return adjustLocked(c, accountId, playerId, active, mode, gold, gems, requestId, actor);
                }
            } finally {
                EquipmentGate.LOCK.writeLock().unlock();
            }
        }
    }

    private static JsonObject adjustLocked(Connection c, int accountId, int playerId, Player active, String mode,
                                           long gold, long gems, String requestId, String actor) throws SQLException {
        try {
            JsonObject previous = receipt(c, requestId);
            if (previous != null) {
                c.rollback();
                return previous;
            }
            require(count(c, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
                    + "AND TABLE_NAME='web_audit' AND ENGINE='InnoDB'") == 1,
                    "Cần cài bảng Nhật ký thao tác bằng InnoDB để lưu giao dịch.");
            Wallet stored = ownedWallet(c, accountId, playerId, true);
            long beforeGold = active == null ? stored.gold() : active.get_vang();
            long beforeGems = active == null ? stored.gems() : active.getNgocBalance();
            boolean taking = mode.equals("take");
            long afterGold = CurrencyWallet.GOLD.change(beforeGold, taking ? -gold : gold);
            long afterGems = CurrencyWallet.GEMS.change(beforeGems, taking ? -gems : gems);
            JsonObject result = snapshot(new Wallet(stored.name(), afterGold, afterGems), active != null, true);
            result.addProperty("request_id", requestId);
            result.addProperty("account_id", accountId);
            result.addProperty("player_id", playerId);
            result.addProperty("mode", mode);
            result.addProperty("gold_before", beforeGold);
            result.addProperty("gems_before", beforeGems);
            result.addProperty("gold_requested", gold);
            result.addProperty("gems_requested", gems);
            result.addProperty("gold_applied", Math.abs(afterGold - beforeGold));
            result.addProperty("gems_applied", Math.abs(afterGems - beforeGems));
            result.addProperty("message", (taking ? "Đã thu hồi" : "Đã cấp")
                    + " cho " + stored.name() + ": " + money(Math.abs(afterGold - beforeGold)) + " Vàng, "
                    + money(Math.abs(afterGems - beforeGems)) + " Ngọc. Số dư: "
                    + money(afterGold) + " Vàng và " + money(afterGems) + " Ngọc.");

            try (PreparedStatement q = c.prepareStatement("UPDATE player SET vang=?,kimcuong=? WHERE id=?")) {
                q.setQueryTimeout(5);
                q.setLong(1, afterGold);
                q.setLong(2, afterGems);
                q.setInt(3, playerId);
                // The row is already locked. Zero affected rows can mean the balance was already at its limit.
                q.executeUpdate();
            }
            try (PreparedStatement q = c.prepareStatement(
                    "INSERT INTO web_player_wallet_changes (request_id,account_id,player_id,result_json,created_at) VALUES (?,?,?,?,NOW())")) {
                q.setQueryTimeout(5);
                q.setString(1, requestId);
                q.setInt(2, accountId);
                q.setInt(3, playerId);
                q.setString(4, result.toString());
                q.executeUpdate();
            }
            try (PreparedStatement q = c.prepareStatement(
                    "INSERT INTO web_audit (actor,action,target,details,ip,created_at) VALUES (?,'player_wallet_adjust',?,?,'game-server',NOW())")) {
                q.setQueryTimeout(5);
                q.setString(1, actor);
                q.setString(2, stored.name());
                q.setString(3, result.toString());
                q.executeUpdate();
            }
            try {
                c.commit();
            } catch (SQLException uncertain) {
                if (active != null) {
                    // A late save must not overwrite balances when COMMIT could have succeeded.
                    active.already_setup = false;
                    active.conn.connected = false;
                }
                throw uncertain;
            }
            if (active != null) {
                active.setWalletBalances(afterGold, afterGems);
                active.sendWalletBalances();
            }
            return result;
        } catch (SQLException | RuntimeException error) {
            c.rollback();
            throw error;
        }
    }

    private static Wallet ownedWallet(Connection c, int accountId, int playerId, boolean lock) throws SQLException {
        String suffix = lock ? " FOR UPDATE" : "";
        String characters;
        try (PreparedStatement q = c.prepareStatement("SELECT `char` FROM account WHERE id=?" + suffix)) {
            q.setQueryTimeout(5);
            q.setInt(1, accountId);
            try (ResultSet rows = q.executeQuery()) {
                require(rows.next(), "Không tìm thấy tài khoản.");
                characters = rows.getString(1);
            }
        }
        Wallet wallet;
        try (PreparedStatement q = c.prepareStatement("SELECT name,vang,kimcuong FROM player WHERE id=?" + suffix)) {
            q.setQueryTimeout(5);
            q.setInt(1, playerId);
            try (ResultSet rows = q.executeQuery()) {
                require(rows.next(), "Không tìm thấy nhân vật.");
                wallet = new Wallet(rows.getString(1), CurrencyWallet.GOLD.read(rows, "vang"),
                        CurrencyWallet.GEMS.read(rows, "kimcuong"));
            }
        }
        JsonElement names = JsonParser.parseString(characters == null ? "[]" : characters);
        require(names.isJsonArray(), "Danh sách nhân vật của tài khoản không hợp lệ.");
        for (JsonElement name : names.getAsJsonArray()) {
            if (name.isJsonPrimitive() && name.getAsJsonPrimitive().isString()
                    && wallet.name().equalsIgnoreCase(name.getAsString())) return wallet;
        }
        throw new IllegalArgumentException("Nhân vật không thuộc tài khoản này.");
    }

    private static JsonObject snapshot(Wallet wallet, boolean online, boolean adjustable) {
        JsonObject result = new JsonObject();
        result.addProperty("player", wallet.name());
        result.addProperty("gold", wallet.gold());
        result.addProperty("gems", wallet.gems());
        result.addProperty("online", online);
        result.addProperty("adjustable", adjustable);
        return result;
    }

    public static JsonObject receipt(String requestId) throws SQLException {
        try (Connection c = SQL.gI().getConnection()) {
            JsonObject value = receipt(c, requestId);
            c.rollback();
            return value;
        }
    }

    private static JsonObject receipt(Connection c, String requestId) throws SQLException {
        try (PreparedStatement q = c.prepareStatement("SELECT result_json FROM web_player_wallet_changes WHERE request_id=?")) {
            q.setQueryTimeout(5);
            q.setString(1, requestId);
            try (ResultSet rows = q.executeQuery()) {
                return rows.next() ? JsonParser.parseString(rows.getString(1)).getAsJsonObject() : null;
            }
        }
    }

    private static int count(Connection c, String sql) throws SQLException {
        try (PreparedStatement q = c.prepareStatement(sql); ResultSet rows = q.executeQuery()) {
            return rows.next() ? rows.getInt(1) : 0;
        }
    }

    private static String money(long amount) {
        return String.format(Locale.ROOT, "%,d", amount).replace(',', '.');
    }

    private static void require(boolean condition, String message) {
        if (!condition) throw new IllegalArgumentException(message);
    }
}
