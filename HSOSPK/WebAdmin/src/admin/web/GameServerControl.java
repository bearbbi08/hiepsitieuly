package admin.web;

import com.google.gson.JsonObject;
import com.google.gson.JsonParser;
import com.google.gson.JsonPrimitive;
import com.sun.net.httpserver.HttpExchange;
import com.sun.net.httpserver.HttpServer;
import core.ServerPorts;
import java.io.File;
import java.io.IOException;
import java.io.InputStream;
import java.net.BindException;
import java.net.HttpURLConnection;
import java.net.InetSocketAddress;
import java.net.Proxy;
import java.net.ServerSocket;
import java.net.Socket;
import java.net.URI;
import java.nio.channels.FileChannel;
import java.nio.channels.FileLock;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.StandardOpenOption;
import java.nio.file.attribute.PosixFilePermissions;
import java.security.MessageDigest;
import java.security.SecureRandom;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.HexFormat;
import java.util.List;
import java.util.Locale;
import java.util.Properties;
import java.util.UUID;
import java.util.concurrent.Executors;
import java.util.concurrent.TimeUnit;

/** Runs independently of the game JVM. The API can operate only its own Java child. */
public final class GameServerControl {
    private static final Path CONFIG = Path.of("server-control.properties");
    private static final Path DATA = Path.of("data", "web_admin");
    private static final Path LOG = DATA.resolve("server-control.log");
    private static final String GAME_JAR = "target/Knightageonline-1.0-jar-with-dependencies-panel.jar";
    private static final String BRIDGE_JAR = "WebAdmin/web-admin-bridge.jar";
    private final String instance = UUID.randomUUID().toString();
    private final String token;
    private final int port;

    private Process child;
    private GameConfig childConfig;
    private boolean ready;
    private boolean closing;
    private int revision;
    private String pending;
    private String lastId;
    private String lastAction;
    private String lastStatus;
    private String message = "";

    private GameServerControl(Properties config) {
        token = config.getProperty("token");
        port = Integer.parseInt(config.getProperty("port"));
    }

    public static void main(String[] args) throws IOException {
        if (!Files.isRegularFile(Path.of("hso.conf")) || !Files.isRegularFile(Path.of(GAME_JAR))) {
            throw new IOException("Chạy bộ điều khiển từ thư mục server game có hso.conf, data và target.");
        }
        Files.createDirectories(DATA);
        // Keep the channel and its lock until the controller JVM shuts down.
        FileChannel lockFile = FileChannel.open(DATA.resolve("server-control.lock"),
                StandardOpenOption.CREATE, StandardOpenOption.WRITE);
        FileLock lock = lockFile.tryLock();
        if (lock == null) {
            lockFile.close();
            throw new IOException("Bộ điều khiển server đã chạy trong thư mục game này.");
        }
        GameServerControl control = new GameServerControl(readOrCreateConfig());
        HttpServer api;
        try {
            api = HttpServer.create(new InetSocketAddress("127.0.0.1", control.port), 8);
        } catch (BindException error) {
            lockFile.close();
            throw ServerPorts.portInUse("điều khiển server", control.port, "server-control.properties", error);
        }
        var httpWorkers = Executors.newFixedThreadPool(2, job -> {
            Thread thread = new Thread(job, "hso-control-http");
            thread.setDaemon(true);
            return thread;
        });
        api.setExecutor(httpWorkers);
        api.createContext("/v1/", control::handle);
        Runtime.getRuntime().addShutdownHook(new Thread(() -> {
            api.stop(0);
            httpWorkers.shutdownNow();
            control.closeGame();
            try { lock.release(); lockFile.close(); } catch (IOException ignored) { }
        }, "hso-controller-stop"));
        api.start();
        System.out.println("Server Control ready: 127.0.0.1:" + control.port);
        System.out.println("Mở Vận hành → Kết nối & điều khiển trên web để bật game.");
    }

    private static Properties readOrCreateConfig() throws IOException {
        if (!Files.exists(CONFIG)) {
            try {
                Files.createFile(CONFIG, PosixFilePermissions.asFileAttribute(
                        PosixFilePermissions.fromString("rw-r-----")));
            } catch (UnsupportedOperationException e) {
                Files.createFile(CONFIG);
            }
            byte[] random = new byte[32];
            new SecureRandom().nextBytes(random);
            Files.writeString(CONFIG, "# Private. Keep outside the web root.\nport=19131\ntoken="
                    + HexFormat.of().formatHex(random) + "\n", StandardCharsets.US_ASCII);
        }
        if (!Files.isRegularFile(CONFIG) || Files.size(CONFIG) > 4096) {
            throw new IOException("Kiểm tra file server-control.properties.");
        }
        Properties properties = new Properties();
        try (InputStream stream = Files.newInputStream(CONFIG)) { properties.load(stream); }
        if (!properties.getProperty("token", "").matches("[a-f0-9]{64}")) {
            throw new IOException("Khóa trong server-control.properties không hợp lệ.");
        }
        parsePort(properties.getProperty("port", ""), 1024);
        return properties;
    }

    private static int parsePort(String value, int minimum) throws IOException {
        if (value.matches("[0-9]{1,5}")) {
            int number = Integer.parseInt(value);
            if (number >= minimum && number <= 65535) return number;
        }
        throw new IOException("Cổng kết nối trong file cấu hình không hợp lệ.");
    }

    record GameConfig(String database, int gamePort, int bridgePort, String bridgeToken, String mysqlHost) {
        boolean databaseConflict() { return ServerPorts.conflictsWithDatabase(gamePort, mysqlHost); }
    }

    static GameConfig readGameConfig() throws IOException {
        Path file = Path.of("hso.conf");
        byte[] bytes;
        try (InputStream input = Files.newInputStream(file)) { bytes = input.readNBytes(262145); }
        if (bytes.length > 262144) throw new IOException("hso.conf vượt quá 256 KB.");
        // Match Manager's UTF-8 reader, including replacement of legacy Windows text bytes.
        String settings = new String(bytes, StandardCharsets.UTF_8);
        String database = "hso", gamePort = "19129", mysqlHost = "127.0.0.1";
        for (String line : settings.split("\n")) {
            if (line.startsWith("\uFEFF")) line = line.substring(1);
            String value = line.split("#", 2)[0];
            int separator = value.indexOf(':');
            if (separator < 0) continue;
            String key = value.substring(0, separator).trim();
            if (key.equals("mysql-database")) database = value.substring(separator + 1).trim();
            if (key.equals("port")) gamePort = value.substring(separator + 1).trim();
            if (key.equals("mysql-host")) mysqlHost = value.substring(separator + 1).trim();
        }
        Properties bridge = WebAdminBridge.readConfig();
        int game;
        try { game = Integer.parseInt(gamePort); }
        catch (NumberFormatException error) { throw new IOException("Cổng game trong hso.conf phải từ 1 đến 65535.", error); }
        if (game < 1 || game > 65535) throw new IOException("Cổng game trong hso.conf phải từ 1 đến 65535.");
        int bridgePort = parsePort(bridge.getProperty("port"), 1024);
        if (database.isEmpty() || database.length() > 100) throw new IOException("Kiểm tra mysql-database trong hso.conf.");
        if (game == bridgePort) throw new IOException("Game và WebAdmin đang cấu hình cùng cổng " + game
                + ". Chọn hai cổng riêng trong hso.conf và web-admin.properties.");
        return new GameConfig(database, game, bridgePort, bridge.getProperty("token"), mysqlHost);
    }

    private GameConfig gameConfig() throws IOException {
        GameConfig config = readGameConfig();
        if (port == config.gamePort || port == config.bridgePort) {
            throw new IOException("Game hoặc WebAdmin đang dùng cổng điều khiển " + port
                    + ". Kiểm tra hso.conf, web-admin.properties và server-control.properties.");
        }
        return config;
    }

    private static boolean listening(int port) {
        try (Socket probe = new Socket()) {
            probe.connect(new InetSocketAddress("127.0.0.1", port), 300);
            return true;
        } catch (IOException e) {
            return false;
        }
    }

    private static boolean ownedPort(int port, GameConfig current) {
        return current != null && (port == current.gamePort || port == current.bridgePort);
    }

    private static void checkPorts(GameConfig next, GameConfig current) throws IOException {
        if (!ownedPort(next.gamePort, current)) {
            try (ServerSocket probe = ServerPorts.openGame(next.gamePort, next.mysqlHost)) { }
        } else {
            ServerPorts.checkGameDatabasePort(next.gamePort, next.mysqlHost);
        }
        if (!ownedPort(next.bridgePort, current)) ServerPorts.checkWebAdmin(next.bridgePort);
    }

    private synchronized JsonObject state() {
        GameConfig config = null;
        String problem = "";
        try { config = gameConfig(); }
        catch (IOException | IllegalArgumentException e) { problem = "Cấu hình máy chủ: " + e.getMessage(); }
        boolean owned = child != null && child.isAlive();
        if (pending == null && child != null && !owned) {
            if (ready) {
                message = "Game đã thoát. Xem nhật ký khởi động trên máy chủ.";
                lastStatus = "failed";
                revision++;
            }
            child = null;
            childConfig = null;
            ready = false;
        }
        boolean databaseConflict = config != null && config.databaseConflict();
        if (databaseConflict) problem = ServerPorts.databaseConflictMessage(config.gamePort);
        boolean external = false;
        if (pending == null && !owned && config != null && !databaseConflict) {
            try { checkPorts(config, null); }
            catch (IOException blocked) {
                external = true;
                problem = blocked.getMessage();
            }
        }
        String state = pending != null ? pending : owned ? (ready ? "running" : "unready")
                : external ? "external" : config == null || databaseConflict || "failed".equals(lastStatus) ? "failed" : "stopped";
        JsonObject out = new JsonObject();
        out.addProperty("control_version", 1);
        out.addProperty("instance_id", instance);
        out.addProperty("revision", revision);
        out.addProperty("database", owned ? childConfig.database : config == null ? "" : config.database);
        out.addProperty("state", state);
        if (databaseConflict) out.addProperty("port_conflict", "database");
        if (owned) out.addProperty("active_port", childConfig.gamePort);
        if (config != null) out.addProperty("configured_port", config.gamePort);
        boolean idle = pending == null && !closing;
        out.addProperty("can_start", idle && !owned && !external && !databaseConflict && config != null);
        out.addProperty("can_stop", idle && owned);
        out.addProperty("can_restart", idle && owned && !databaseConflict && config != null && config.database.equals(childConfig.database));
        out.addProperty("message", problem.isEmpty() ? message : problem);
        if (lastId != null) {
            out.addProperty("command_id", lastId);
            out.addProperty("action", lastAction);
            out.addProperty("result", lastStatus);
        }
        return out;
    }

    private synchronized JsonObject takeCommand(JsonObject task) {
        String action = string(task, "action");
        String id = string(task, "request_id");
        require(id.matches("[a-f0-9-]{36}") && List.of("start", "stop", "restart").contains(action),
                "Lệnh điều khiển không hợp lệ.");
        require(instance.equals(string(task, "instance_id")), "Bộ điều khiển vừa khởi động lại. Tải lại trang.");
        if (id.equals(lastId)) {
            require(action.equals(lastAction), "Mã lệnh đã được dùng.");
            return state();
        }
        JsonObject now = state();
        String intendedDb = string(task, "database");
        require(!intendedDb.isEmpty() && intendedDb.equals(now.get("database").getAsString()),
                "Website và bộ điều khiển đang dùng database khác nhau.");
        require(Integer.toString(revision).equals(string(task, "revision")),
                "Trạng thái server đã đổi. Làm mới trước khi gửi lệnh.");
        require(!now.has("port_conflict") || action.equals("stop"), string(now, "message"));
        require(now.get("can_" + action).getAsBoolean(), "Lệnh không phù hợp với trạng thái server hiện tại.");
        pending = switch (action) {
            case "start" -> "starting";
            case "stop" -> "stopping";
            default -> "restarting";
        };
        lastId = id;
        lastAction = action;
        lastStatus = "pending";
        message = "Đã nhận lệnh. Chờ server xử lý.";
        revision++;
        new Thread(() -> perform(action, intendedDb), "hso-control-" + action).start();
        return state();
    }

    private void checkRestartPorts(String database) throws IOException {
        GameConfig next = gameConfig();
        if (!database.equals(next.database)) throw new IOException("Database thay đổi sau khi gửi lệnh.");
        GameConfig current;
        synchronized (this) { current = childConfig; }
        if (current == null) throw new IOException("Tiến trình game đã thay đổi. Làm mới trạng thái.");
        checkPorts(next, current);
    }

    private void perform(String action, String database) {
        String error = null;
        try {
            if (action.equals("restart")) checkRestartPorts(database);
            if (!action.equals("start")) stopGame();
            if (!action.equals("stop")) startGame(database);
        } catch (IOException | InterruptedException | RuntimeException e) {
            error = e.getMessage() == null ? "Chưa hoàn tất lệnh điều khiển. Xem nhật ký trên máy chủ." : e.getMessage();
            System.err.println("Server Control: " + e.getClass().getSimpleName() + ": " + error);
        }
        synchronized (this) {
            pending = null;
            lastStatus = error == null ? "done" : "failed";
            message = error == null ? (action.equals("stop") ? "Game đã tắt." : "Game đã sẵn sàng.") : error;
            revision++;
        }
    }

    private void startGame(String database) throws IOException, InterruptedException {
        GameConfig config = gameConfig();
        if (!database.equals(config.database)) throw new IOException("Database vừa thay đổi sau khi gửi lệnh.");
        checkPorts(config, null);
        String runId = UUID.randomUUID().toString();
        Process launched;
        synchronized (this) {
            if (closing) throw new IOException("Bộ điều khiển đang dừng.");
            List<String> command = buildCommand(runId);
            launched = new ProcessBuilder(command).redirectErrorStream(true)
                    .redirectOutput(ProcessBuilder.Redirect.appendTo(LOG.toFile())).start();
            child = launched;
            childConfig = config;
            ready = false;
        }
        long deadline = System.nanoTime() + TimeUnit.SECONDS.toNanos(90);
        while (launched.isAlive() && System.nanoTime() < deadline) {
            if (ready(config, runId) && listening(config.gamePort) && launched.isAlive()) {
                synchronized (this) { ready = true; }
                return;
            }
            TimeUnit.MILLISECONDS.sleep(500);
        }
        if (launched.isAlive()) launched.getOutputStream().close();
        else checkPorts(config, null);
        throw new IOException("Game chưa khởi động thành công. Xem data/web_admin/server-control.log trên máy chủ.");
    }

    private static List<String> buildCommand(String runId) {
        boolean windows = System.getProperty("os.name").toLowerCase(Locale.ROOT).startsWith("windows");
        String java = Path.of(System.getProperty("java.home"), "bin", windows ? "java.exe" : "java").toString();
        List<String> command = new ArrayList<>();
        command.add(java);
        String options = System.getenv("JAVA_OPTS");
        if (options != null && !options.isBlank()) command.addAll(Arrays.asList(options.trim().split("\\s+")));
        command.addAll(List.of("-Djava.awt.headless=true", "-Dfile.encoding=UTF-8", "-Duser.timezone=Asia/Ho_Chi_Minh",
                "-Dsparks.launch-id=" + runId, "-cp", String.join(File.pathSeparator, BRIDGE_JAR, GAME_JAR),
                "admin.web.WebAdminStart", "--headless", "--managed"));
        return command;
    }

    private static boolean ready(GameConfig config, String runId) {
        HttpURLConnection request = null;
        try {
            URI endpoint = URI.create("http://127.0.0.1:" + config.bridgePort + "/v1/status");
            request = (HttpURLConnection) endpoint.toURL().openConnection(Proxy.NO_PROXY);
            request.setConnectTimeout(800);
            request.setReadTimeout(1000);
            request.setInstanceFollowRedirects(false);
            request.setRequestProperty("Authorization", "Bearer " + config.bridgeToken);
            try (InputStream body = request.getInputStream()) {
                JsonObject response = JsonParser.parseString(new String(body.readNBytes(65536),
                        StandardCharsets.UTF_8)).getAsJsonObject();
                return runId.equals(string(response, "launch_id")) && config.database.equals(string(response, "database"));
            }
        } catch (IOException | RuntimeException e) {
            return false;
        } finally {
            if (request != null) request.disconnect();
        }
    }

    private void stopGame() throws IOException, InterruptedException {
        Process running;
        synchronized (this) { running = child; ready = false; }
        if (running == null) return;
        // EOF on the private stdin pipe asks the Java child to run its shutdown hook on both OSes.
        running.getOutputStream().close();
        if (!running.waitFor(105, TimeUnit.SECONDS)) {
            throw new IOException("Game vẫn đang lưu dữ liệu. Chờ hoàn tất rồi kiểm tra lại trạng thái.");
        }
        synchronized (this) { child = null; childConfig = null; }
        if (running.exitValue() != 0) {
            throw new IOException("Game tắt với lỗi. Xem data/web_admin/server-control.log trước khi bật lại.");
        }
    }

    private void closeGame() {
        synchronized (this) { closing = true; }
        try { stopGame(); }
        catch (IOException | InterruptedException e) { System.err.println("Server Control: " + e.getMessage()); }
    }

    private void handle(HttpExchange exchange) throws IOException {
        try {
            String auth = exchange.getRequestHeaders().getFirst("Authorization");
            if (!exchange.getRemoteAddress().getAddress().isLoopbackAddress() || auth == null
                    || !MessageDigest.isEqual(("Bearer " + token).getBytes(StandardCharsets.US_ASCII),
                    auth.getBytes(StandardCharsets.US_ASCII)) || exchange.getRequestHeaders().containsKey("Origin")) {
                reply(exchange, 401, message("Không được phép."));
            } else if (exchange.getRequestURI().getRawQuery() != null) {
                reply(exchange, 400, message("Đường dẫn không hợp lệ."));
            } else if (exchange.getRequestMethod().equals("GET") && exchange.getRequestURI().getRawPath().equals("/v1/status")) {
                reply(exchange, 200, state());
            } else if (exchange.getRequestMethod().equals("POST") && exchange.getRequestURI().getRawPath().equals("/v1/control")) {
                String mime = exchange.getRequestHeaders().getFirst("Content-Type");
                require(mime != null && mime.toLowerCase(Locale.ROOT).startsWith("application/json"), "Lệnh cần dữ liệu JSON.");
                byte[] body = exchange.getRequestBody().readNBytes(2049);
                require(body.length <= 2048, "Lệnh quá lớn.");
                JsonObject command;
                try { command = JsonParser.parseString(new String(body, StandardCharsets.UTF_8)).getAsJsonObject(); }
                catch (RuntimeException e) { throw new IllegalArgumentException("Lệnh JSON không hợp lệ."); }
                reply(exchange, 200, takeCommand(command));
            } else {
                reply(exchange, 404, message("Không tìm thấy chức năng."));
            }
        } catch (IllegalArgumentException e) {
            reply(exchange, 422, message(e.getMessage()));
        } finally { exchange.close(); }
    }

    private static String string(JsonObject data, String name) {
        return data.get(name) instanceof JsonPrimitive primitive && primitive.isString() ? primitive.getAsString() : "";
    }

    private static void require(boolean condition, String text) {
        if (!condition) throw new IllegalArgumentException(text);
    }

    private static JsonObject message(String text) {
        JsonObject result = new JsonObject();
        result.addProperty("message", text);
        return result;
    }

    private static void reply(HttpExchange exchange, int status, JsonObject response) throws IOException {
        byte[] encoded = response.toString().getBytes(StandardCharsets.UTF_8);
        exchange.getResponseHeaders().set("Content-Type", "application/json; charset=utf-8");
        exchange.getResponseHeaders().set("Cache-Control", "no-store");
        exchange.sendResponseHeaders(status, encoded.length);
        exchange.getResponseBody().write(encoded);
    }
}
