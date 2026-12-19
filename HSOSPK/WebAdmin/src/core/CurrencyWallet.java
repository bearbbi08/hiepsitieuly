package core;

import java.math.BigDecimal;
import java.sql.ResultSet;
import java.sql.SQLException;

/** Bounds for an individual character's Vàng and Ngọc balance. */
public enum CurrencyWallet {
    GOLD, GEMS;

    public static final long MAX = 20_000_000_000L;
    // Old inventory packets have a signed 32-bit Ngọc field.
    public static final int LEGACY_GEMS_MAX = 2_000_000_000;
    private long maximum = MAX;

    // Called before the game opens its listener.
    void setStorageLimit(long limit) {
        maximum = Math.min(MAX, limit);
    }

    public long clamp(long balance) {
        return Math.max(0L, Math.min(maximum, balance));
    }

    public long read(ResultSet row, String column) throws SQLException {
        BigDecimal balance = row.getBigDecimal(column);
        if (balance == null || balance.signum() < 0) return 0;
        return balance.min(BigDecimal.valueOf(maximum)).longValue();
    }

    public long change(long balance, long delta) {
        long current = clamp(balance);
        if (delta < -current) return 0;
        if (delta > maximum - current) return maximum;
        return current + delta;
    }

    /** Keep gift/quest awards atomic: a full wallet must not consume the reward. */
    public long reward(long balance, long amount) {
        long current = clamp(balance);
        if (amount < 0 || amount > maximum - current) {
            throw new IllegalArgumentException("Ví Vàng/Ngọc không đủ chỗ để nhận phần thưởng.");
        }
        return current + amount;
    }

    public static int legacyGems(long balance) {
        return (int)Math.min(LEGACY_GEMS_MAX, GEMS.clamp(balance));
    }
}
