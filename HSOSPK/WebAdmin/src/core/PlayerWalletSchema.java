package core;

import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.ResultSet;
import java.sql.SQLException;
import java.sql.Statement;
import java.util.HashMap;
import java.util.Locale;
import java.util.Map;

/** Prepares wallet storage before any player can log in. */
public final class PlayerWalletSchema {
    private static final String LEDGER = "web_player_wallet_changes";
    private static final String NORMALIZE = """
            UPDATE player
            SET vang=LEAST(20000000000,GREATEST(0,COALESCE(vang,0))),
                kimcuong=LEAST(20000000000,GREATEST(0,COALESCE(kimcuong,0)))
            WHERE vang IS NULL OR vang<0 OR vang>20000000000
               OR kimcuong IS NULL OR kimcuong<0 OR kimcuong>20000000000
            """;
    private static final String CREATE_LEDGER = """
            CREATE TABLE IF NOT EXISTS web_player_wallet_changes (
                request_id CHAR(36) PRIMARY KEY,
                account_id INT NOT NULL,
                player_id INT NOT NULL,
                result_json MEDIUMTEXT NOT NULL,
                created_at DATETIME NOT NULL,
                KEY player_time (player_id,created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            """;
    private static String issue = "Game chưa kiểm tra database Vàng/Ngọc.";

    private PlayerWalletSchema() { }

    private record Columns(long gold, long gems) {
        boolean fullCapacity() {
            return gold >= CurrencyWallet.MAX && gems >= CurrencyWallet.MAX;
        }

        void applyLimits() {
            CurrencyWallet.GOLD.setStorageLimit(gold);
            CurrencyWallet.GEMS.setStorageLimit(gems);
        }

        String widenSql() {
            if (gold >= CurrencyWallet.MAX) return "ALTER TABLE player MODIFY COLUMN kimcuong BIGINT DEFAULT 0";
            if (gems >= CurrencyWallet.MAX) return "ALTER TABLE player MODIFY COLUMN vang BIGINT DEFAULT 0";
            return "ALTER TABLE player MODIFY COLUMN vang BIGINT DEFAULT 0, MODIFY COLUMN kimcuong BIGINT DEFAULT 0";
        }
    }

    public static String issue() {
        return issue;
    }

    static void requireReady() {
        if (issue != null) throw new IllegalArgumentException(issue);
    }

    static void prepare() throws SQLException {
        String database = Manager.gI().mysql_database;
        String manual = "Kiểm tra quyền ALTER, CREATE, UPDATE trên database " + database
                + " để game tự cập nhật cấu trúc ví khi khởi động lại.";
        try (Connection c = SQL.gI().getConnection(); Statement s = c.createStatement()) {
            s.setQueryTimeout(60);
            Columns columns = columns(c);
            Map<String, String> engines = engines(s);
            if (!columns.fullCapacity() || !engines.containsKey(LEDGER)) {
                try {
                    // Repair outliers before widening. DDL commits independently on MySQL/MariaDB.
                    int repaired = s.executeUpdate(NORMALIZE);
                    c.commit();
                    if (!columns.fullCapacity()) s.executeUpdate(columns.widenSql());
                    if (!engines.containsKey(LEDGER)) s.executeUpdate(CREATE_LEDGER);
                    System.out.println("Vàng/Ngọc: đã nâng cấp database " + database
                            + ", chuẩn hóa " + repaired + " số dư nhân vật.");
                } catch (SQLException error) {
                    c.rollback();
                    System.err.println("Vàng/Ngọc: nâng cấp tự động ở database " + database
                            + " gặp lỗi MySQL " + error.getErrorCode() + ": " + error.getMessage());
                }
                // An ALTER may have succeeded even if a later statement failed.
                columns = columns(c);
                engines = engines(s);
            }

            columns.applyLimits();
            issue = null;
            if (!columns.fullCapacity() || !engines.containsKey(LEDGER)) {
                issue = "Chưa nâng cấp xong Vàng/Ngọc. " + manual;
            } else {
                for (String table : new String[]{"account", "player", "web_audit", LEDGER}) {
                    if (!"InnoDB".equalsIgnoreCase(engines.get(table))) {
                        issue = "Database " + database + " cần bảng " + table
                                + " dùng InnoDB để ghi giao dịch Vàng/Ngọc.";
                        break;
                    }
                }
                if (issue == null) {
                    try (ResultSet ignored = s.executeQuery(
                            "SELECT request_id,account_id,player_id,result_json,created_at FROM " + LEDGER + " LIMIT 0")) {
                        // Check that an existing ledger has all the required columns.
                    } catch (SQLException error) {
                        issue = "Không đọc được bảng nhật ký Vàng/Ngọc trong database " + database
                                + ". Kiểm tra cấu trúc và quyền truy cập bảng " + LEDGER + ".";
                        System.err.println("Vàng/Ngọc: " + error.getMessage());
                    }
                }
            }
            c.rollback();
        }
        if (issue != null) {
            System.err.println("Vàng/Ngọc: " + issue + " Game vẫn chạy với giới hạn theo cột đang có.");
        }
    }

    private static Columns columns(Connection c) throws SQLException {
        long gold = 0;
        long gems = 0;
        try (PreparedStatement q = c.prepareStatement("SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE "
                + "FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='player' "
                + "AND COLUMN_NAME IN ('vang','kimcuong')")) {
            q.setQueryTimeout(10);
            try (ResultSet r = q.executeQuery()) {
                while (r.next()) {
                    long max = columnLimit(r.getString(2), r.getString(3));
                    if ("vang".equalsIgnoreCase(r.getString(1))) gold = max;
                    else gems = max;
                }
            }
        }
        if (gold == 0 || gems == 0) {
            throw new SQLException("Cần hai cột số nguyên player.vang và player.kimcuong trong database game.");
        }
        return new Columns(gold, gems);
    }

    private static long columnLimit(String type, String columnType) {
        int bits = switch (type.toLowerCase(Locale.ROOT)) {
            case "tinyint" -> 8;
            case "smallint" -> 16;
            case "mediumint" -> 24;
            case "int" -> 32;
            case "bigint" -> 64;
            default -> 0;
        };
        if (bits == 64) return CurrencyWallet.MAX;
        if (bits == 0) return 0;
        boolean unsigned = columnType.toLowerCase(Locale.ROOT).contains("unsigned");
        return (1L << (unsigned ? bits : bits - 1)) - 1;
    }

    private static Map<String, String> engines(Statement s) throws SQLException {
        Map<String, String> tables = new HashMap<>();
        try (ResultSet r = s.executeQuery("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE "
                + "TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('account','player','web_audit','" + LEDGER + "')")) {
            while (r.next()) tables.put(r.getString(1), r.getString(2));
        }
        return tables;
    }
}
