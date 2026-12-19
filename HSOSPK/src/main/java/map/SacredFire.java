package map;

public class SacredFire {

    public static final long DURATION = 3_600_000L;
    public static final int BASE_EXP_BONUS = 20;
    public static final int BASE_RADIUS = 120;

    public final short index;
    public final short x;
    public final short y;
    public final long expiresAt;
    private int expBonus;
    private int radius;

    public SacredFire(short index, short x, short y, long expiresAt) {
        this.index = index;
        this.x = x;
        this.y = y;
        this.expiresAt = expiresAt;
        this.expBonus = BASE_EXP_BONUS;
        this.radius = BASE_RADIUS;
    }

    public boolean isExpired(long now) {
        return now >= this.expiresAt;
    }

    public boolean isInside(int targetX, int targetY) {
        long deltaX = targetX - this.x;
        long deltaY = targetY - this.y;
        return deltaX * deltaX + deltaY * deltaY <= (long) this.radius * this.radius;
    }

    public synchronized void addOil() {
        this.expBonus += 5;
        this.radius += 10;
    }

    public synchronized int getExpBonus() {
        return this.expBonus;
    }

    public synchronized int getRadius() {
        return this.radius;
    }
}
