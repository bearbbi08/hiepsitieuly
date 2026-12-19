package core;

import java.nio.charset.StandardCharsets;
import java.security.GeneralSecurityException;
import java.security.MessageDigest;
import java.security.SecureRandom;
import java.sql.SQLTransientException;
import java.util.HexFormat;
import java.util.concurrent.Semaphore;
import java.util.regex.Matcher;
import java.util.regex.Pattern;
import javax.crypto.SecretKeyFactory;
import javax.crypto.spec.PBEKeySpec;

/** Credential format shared with the registration and password forms on the website. */
public final class GameCredentials {
    private static final String PREFIX = "{HSO-PBKDF2-SHA256-V1}$";
    private static final int ROUNDS = 600_000;
    private static final Pattern ENCODED = Pattern.compile(Pattern.quote(PREFIX) + "([a-f0-9]{32})\\$([a-f0-9]{64})");
    private static final Pattern NAME = Pattern.compile("[a-zA-Z0-9@.]{1,15}");
    private static final Pattern GUEST = Pattern.compile("knightauto_hsr_[0-9]{1,30}");
    private static final Pattern NEW_PASSWORD = Pattern.compile("[a-zA-Z0-9@.]{6,15}");
    private static final HexFormat HEX = HexFormat.of();
    private static final SecureRandom RANDOM = new SecureRandom();
    private static final Semaphore HASH_SLOTS = new Semaphore(Math.min(8, Math.max(2, Runtime.getRuntime().availableProcessors())));

    private GameCredentials() { }

    public static boolean validName(String name) {
        return NAME.matcher(name).matches() || isGuest(name);
    }

    public static boolean isGuest(String name) {
        return name != null && GUEST.matcher(name).matches();
    }

    public static boolean validPassword(String password) {
        return !password.isEmpty() && password.getBytes(StandardCharsets.UTF_8).length <= 255 && password.indexOf(0) < 0;
    }

    public static boolean validNewPassword(String password) {
        return NEW_PASSWORD.matcher(password).matches();
    }

    public static boolean isLegacy(String stored) {
        return !stored.startsWith(PREFIX);
    }

    public static boolean verify(String password, String stored) throws SQLTransientException {
        if (stored == null || stored.isEmpty() || !validPassword(password)) return false;
        if (isLegacy(stored)) {
            return MessageDigest.isEqual(stored.getBytes(StandardCharsets.UTF_8), password.getBytes(StandardCharsets.UTF_8));
        }
        Matcher encoded = ENCODED.matcher(stored);
        return encoded.matches() && MessageDigest.isEqual(HEX.parseHex(encoded.group(2)), derive(password, HEX.parseHex(encoded.group(1))));
    }

    public static String hash(String password) throws SQLTransientException {
        byte[] salt = new byte[16];
        RANDOM.nextBytes(salt);
        return PREFIX + HEX.formatHex(salt) + "$" + HEX.formatHex(derive(password, salt));
    }

    private static byte[] derive(String password, byte[] salt) throws SQLTransientException {
        if (!HASH_SLOTS.tryAcquire()) throw new SQLTransientException("Game password check is busy");
        PBEKeySpec spec = new PBEKeySpec(password.toCharArray(), salt, ROUNDS, 256);
        try {
            return SecretKeyFactory.getInstance("PBKDF2WithHmacSHA256").generateSecret(spec).getEncoded();
        } catch (GeneralSecurityException error) {
            throw new SQLTransientException("Game password hash is unavailable", error);
        } finally {
            spec.clearPassword();
            HASH_SLOTS.release();
        }
    }
}
