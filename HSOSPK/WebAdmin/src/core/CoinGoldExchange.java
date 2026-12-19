package core;

import client.Player;
import io.Session;
import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.ResultSet;
import java.sql.SQLException;
import java.util.HexFormat;
import java.util.Map;
import java.util.UUID;
import java.util.WeakHashMap;
import java.util.concurrent.TimeUnit;
import java.util.concurrent.atomic.AtomicInteger;

import static core.LockedAccountRewards.statement;

/** Zulu exchanges Coin from the account for Vàng on the selected character. */
public final class CoinGoldExchange {
    private static final long GOLD_PER_COIN = 10_000L;
    public static final String RATE_LABEL = "1 Coin = " + Util.number_format(GOLD_PER_COIN) + " Vàng";
    private static final int FIRST_FORM_ID = 16000;
    private static final int FORM_ID_COUNT = 8000;
    private static final long FORM_LIFETIME = TimeUnit.MINUTES.toNanos(3);
    private static final AtomicInteger nextForm = new AtomicInteger();
    private static final Map<Session, Prompt> prompts = new WeakHashMap<>();

    private record Prompt(int type, int accountId, int playerId, int mapId, int zoneId, int npcId, long expiresAt) { }
    private record Receipt(long goldReceived, long coinBalance, long goldBalance) { }

    private CoinGoldExchange() { }

    public static boolean isExchangeForm(int type) {
        return type >= FIRST_FORM_ID && type < FIRST_FORM_ID + FORM_ID_COUNT;
    }

    static void open(Session conn, int npcId) throws IOException {
        try {
            Player player = atZulu(conn, npcId);
            PlayerWalletSchema.requireReady();
            if (!conn.requireApprovedAccount()) return;
            long available = CoinWallet.balance(conn.id);
            long capacity = (CurrencyWallet.GOLD.clamp(Long.MAX_VALUE) - player.get_vang()) / GOLD_PER_COIN;
            require(available > 0, "Bạn cần có Coin để đổi. " + RATE_LABEL + ".");
            require(capacity > 0, "Ví Vàng cần thêm chỗ trống để đổi. " + RATE_LABEL + ".");
            int form = FIRST_FORM_ID + Math.floorMod(nextForm.getAndIncrement(), FORM_ID_COUNT);
            synchronized (prompts) {
                prompts.put(conn, new Prompt(form, conn.id, player.index, player.map.map_id, player.map.zone_id,
                        npcId, System.nanoTime() + FORM_LIFETIME));
            }
            Service.send_box_input_text(conn, form, "Đổi Coin sang Vàng\n" + RATE_LABEL
                    + "\nCó thể đổi đến " + Util.number_format(Math.min(available, capacity)) + " Coin.",
                    new String[] { "Nhập số Coin cần đổi" });
        } catch (IllegalArgumentException error) {
            Service.send_notice_box(conn, error.getMessage());
        } catch (SQLException error) {
            showWalletError(conn, error);
        }
    }

    public static void submit(Session conn, int form, String value) throws IOException {
        try {
            Prompt prompt;
            synchronized (prompts) {
                prompt = prompts.get(conn);
                if (prompt == null || prompt.type() != form) return;
                prompts.remove(conn);
            }
            require(System.nanoTime() - prompt.expiresAt() < 0, "Hãy mở lại mục Đổi Coin sang Vàng tại Zulu.");
            Player player = atZulu(conn, prompt.npcId());
            require(prompt.accountId() == conn.id && prompt.playerId() == player.index
                    && prompt.mapId() == player.map.map_id && prompt.zoneId() == player.map.zone_id,
                    "Hãy mở lại mục Đổi Coin sang Vàng tại Zulu.");
            long coin = parseAmount(value);
            if (!conn.requireApprovedAccount()) return;
            Receipt receipt = exchange(player, coin);
            Service.send_notice_box(conn, "Đã đổi " + Util.number_format(coin) + " Coin, nhận "
                    + Util.number_format(receipt.goldReceived()) + " Vàng.\nCoin còn "
                    + Util.number_format(receipt.coinBalance()) + "\nVàng hiện có "
                    + Util.number_format(receipt.goldBalance()));
        } catch (IllegalArgumentException error) {
            Service.send_notice_box(conn, error.getMessage());
        } catch (SQLException error) {
            showWalletError(conn, error);
        }
    }

    private static Player atZulu(Session conn, int npcId) {
        Player player = conn.p;
        require(player != null && EquipmentGate.editablePlayer(player) && !player.isDie && player.map != null,
                "Hãy dùng nhân vật chính đang sống để đổi Coin.");
        require((npcId == -8 || npcId == -76)
                && (player.findNPC((byte) npcId) != null || NpcAdminRuntime.nativeAllowed(conn, npcId)),
                "Hãy đứng gần NPC Zulu để đổi Coin.");
        return player;
    }

    private static long parseAmount(String value) {
        String input = value.strip();
        require(input.matches("[0-9]{1,16}"), "Hãy nhập số Coin nguyên từ 1 trở lên, liền số.");
        long coin = Long.parseLong(input);
        require(coin >= 1 && coin <= CoinWallet.MAX, "Số Coin cần đổi nằm ngoài giới hạn.");
        return coin;
    }

    private static Receipt exchange(Player player, long cost) throws SQLException {
        PlayerWalletSchema.requireReady();
        Session session = player.conn;
        synchronized (player) {
            require(EquipmentGate.editablePlayer(player) && !player.isDie, "Phiên chơi đã thay đổi. Hãy thử lại tại Zulu.");
            long goldBefore = player.get_vang();
            long room = CurrencyWallet.GOLD.clamp(Long.MAX_VALUE) - goldBefore;
            long capacity = room / GOLD_PER_COIN;
            require(cost <= capacity, "Ví Vàng hiện chỉ đủ chỗ đổi tối đa " + Util.number_format(capacity) + " Coin.");
            long goldReceived = cost * GOLD_PER_COIN;
            long goldAfter = goldBefore + goldReceived;
            try (Connection c = SQL.gI().getConnection()) {
                long coinBefore;
                try {
                    try (PreparedStatement account = statement(c, """
                            SELECT coin FROM account WHERE id=? AND BINARY user=? AND status=0 AND `lock`=0
                              AND JSON_CONTAINS(IF(JSON_VALID(`char`),`char`,'[]'),JSON_QUOTE(?)) FOR UPDATE
                            """, session.id, session.user, player.name); ResultSet row = account.executeQuery()) {
                        require(row.next(), "Tài khoản hoặc nhân vật chưa đủ điều kiện đổi Coin.");
                        coinBefore = row.getLong(1);
                    }
                    require(coinBefore >= cost, "Bạn chỉ có " + Util.number_format(Math.max(0L, coinBefore)) + " Coin.");
                    require(coinBefore <= CoinWallet.MAX, "Số dư Coin chưa hợp lệ. Hãy báo quản trị viên.");
                    try (PreparedStatement character = statement(c, "SELECT name FROM player WHERE id=? FOR UPDATE", player.index);
                         ResultSet row = character.executeQuery()) {
                        require(row.next() && player.name.equals(row.getString(1)), "Dữ liệu nhân vật đã thay đổi.");
                    }
                    long coinAfter = coinBefore - cost;
                    try (PreparedStatement debit = statement(c, "UPDATE account SET coin=? WHERE id=?", coinAfter, session.id);
                         PreparedStatement credit = statement(c, "UPDATE player SET vang=? WHERE id=?", goldAfter, player.index)) {
                        debit.executeUpdate();
                        credit.executeUpdate();
                    }
                    recordExchange(c, player, cost, coinBefore, coinAfter, goldReceived);
                    try {
                        c.commit();
                    } catch (SQLException uncertain) {
                        // The old in-memory balance must not overwrite an exchange that might have committed.
                        player.already_setup = false;
                        session.connected = false;
                        throw uncertain;
                    }
                    session.coin = coinAfter;
                    player.setWalletBalances(goldAfter, player.getNgocBalance());
                    player.sendWalletBalances();
                    return new Receipt(goldReceived, coinAfter, goldAfter);
                } catch (SQLException | RuntimeException error) {
                    c.rollback();
                    throw error;
                }
            }
        }
    }

    private static void recordExchange(Connection c, Player player, long cost, long before, long after, long gold)
            throws SQLException {
        Session session = player.conn;
        String request = UUID.randomUUID().toString();
        String fingerprint;
        try {
            String data = request + ":" + session.id + ":" + player.index + ":" + cost + ":" + gold;
            fingerprint = HexFormat.of().formatHex(MessageDigest.getInstance("SHA-256")
                    .digest(data.getBytes(StandardCharsets.UTF_8)));
        } catch (NoSuchAlgorithmException error) {
            throw new SQLException(error);
        }
        try (PreparedStatement receipt = statement(c, """
                INSERT INTO web_coin_transactions
                    (request_id,fingerprint,account_id,account_user,actor,operation,amount,delta,balance_before,balance_after,reason,created_at)
                VALUES (?,?,?,?,'game:zulu','coin_to_gold',?,?,?,?,?,NOW())
                """, request, fingerprint, session.id, session.user, cost, -cost, before, after,
                "Đổi tại Zulu, nhận " + gold + " Vàng cho nhân vật " + player.name)) {
            receipt.executeUpdate();
        }
    }

    private static void showWalletError(Session conn, SQLException error) throws IOException {
        System.err.println("Đổi Coin sang Vàng: SQLState=" + error.getSQLState());
        Service.send_notice_box(conn, "Chưa đọc được kết quả đổi Coin. Hãy kiểm tra số dư trước khi thử lại.");
    }

    private static void require(boolean condition, String message) {
        if (!condition) throw new IllegalArgumentException(message);
    }
}
