package core;

import java.io.IOException;
import java.net.BindException;
import java.net.InetSocketAddress;
import java.net.ServerSocket;
import java.util.Locale;

/** Binds the actual game socket and checks ports with the same address scopes. */
public final class ServerPorts {
    // JDBC defaults to 3306 when mysql-host does not specify a port.
    public static final int MYSQL_PORT = 3306;
    private static final boolean WINDOWS = System.getProperty("os.name", "").toLowerCase(Locale.ROOT).startsWith("windows");

    private ServerPorts() { }

    public static boolean conflictsWithDatabase(int port, String host) {
        int databasePort = MYSQL_PORT;
        int separator = host.lastIndexOf(':');
        if (separator > 0 && (host.indexOf(':') == separator || host.startsWith("[")) && !host.endsWith("]")) {
            databasePort = Integer.parseInt(host.substring(separator + 1));
            host = host.substring(0, separator);
        }
        return port == databasePort && (host.equalsIgnoreCase("localhost") || host.equals("::1")
                || host.equals("[::1]") || host.matches("127(?:\\.[0-9]{1,3}){3}"));
    }

    public static String databaseConflictMessage(int port) {
        return "Cổng game " + port + " (hso.conf) trùng cổng MySQL/MariaDB trên máy này. "
                + "Giữ MySQL/MariaDB chạy và chọn cổng game riêng.";
    }

    public static void checkGameDatabasePort(int port, String mysqlHost) throws IOException {
        if (conflictsWithDatabase(port, mysqlHost)) throw new IOException(databaseConflictMessage(port));
    }

    public static ServerSocket openGame(int port, String mysqlHost) throws IOException {
        if (port < 1 || port > 65535) throw new IOException("Cổng game trong hso.conf phải từ 1 đến 65535.");
        checkGameDatabasePort(port, mysqlHost);
        InetSocketAddress address = "1".equals(System.getenv("SPARKS_ALLOW_LAN"))
                ? new InetSocketAddress(port) : new InetSocketAddress("127.0.0.1", port);
        return bind(address, "game", "hso.conf");
    }

    public static void checkWebAdmin(int port) throws IOException {
        try (ServerSocket probe = bind(new InetSocketAddress("127.0.0.1", port), "WebAdmin", "web-admin.properties")) {
            // Only the loopback address is needed for the bridge.
        }
    }

    private static ServerSocket bind(InetSocketAddress address, String service, String file) throws IOException {
        ServerSocket socket = new ServerSocket();
        try {
            // Linux can restart after TIME_WAIT. Windows must keep the endpoint exclusive.
            socket.setReuseAddress(!WINDOWS);
            socket.bind(address);
            return socket;
        } catch (IOException failure) {
            try { socket.close(); } catch (IOException closeFailure) { failure.addSuppressed(closeFailure); }
            if (failure instanceof BindException) throw portInUse(service, address.getPort(), file, failure);
            throw new IOException("Không mở được cổng " + service + " " + address.getPort() + " (" + file + ").", failure);
        }
    }

    public static BindException portInUse(String service, int port, String file, IOException cause) {
        BindException failure = new BindException("Cổng " + service + " " + port + " (" + file
                + ") không sẵn sàng. Kiểm tra tiến trình đang giữ cổng.");
        failure.initCause(cause);
        return failure;
    }
}
