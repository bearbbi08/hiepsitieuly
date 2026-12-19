package admin.web;

import admin.AdminPanel;
import core.SQL;
import core.ServerManager;
import core.SaveData;
import core.ServerPorts;
import java.awt.GraphicsEnvironment;
import java.io.IOException;
import java.net.ServerSocket;
import java.nio.channels.FileChannel;
import java.nio.channels.FileLock;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.StandardOpenOption;
import java.util.Arrays;
import java.util.concurrent.atomic.AtomicBoolean;

/** Launches the original server and the local web bridge in the same JVM. */
public final class WebAdminStart {
    public static void main(String[] args) throws Exception {
        if (Arrays.asList(args).contains("--setup")) {
            WebAdminBridge.setup();
            return;
        }
        try {
            launch(args);
        } catch (IOException error) {
            System.err.println("Không khởi động được SPARKS. " + error.getMessage());
            System.exit(1);
        } catch (RuntimeException error) {
            error.printStackTrace();
            System.exit(1);
        }
    }

    private static void launch(String[] args) throws Exception {
        boolean managed = Arrays.asList(args).contains("--managed");
        WebAdminBridge.checkInstallation();
        Path lockPath = Path.of("data", "web_admin", "game-instance.lock");
        Files.createDirectories(lockPath.getParent());
        FileChannel gameFile = FileChannel.open(lockPath, StandardOpenOption.CREATE, StandardOpenOption.WRITE);
        boolean registered = false;
        AtomicBoolean initialized = new AtomicBoolean(false);
        try {
            FileLock gameLock = gameFile.tryLock();
            if (gameLock == null) {
                throw new IOException("Game đã chạy trong thư mục này. Hãy lưu và tắt phiên game đang chạy trước.");
            }
            GameServerControl.GameConfig config = GameServerControl.readGameConfig();
            WebAdminBridge bridge = new WebAdminBridge(config.bridgePort(), config.bridgeToken());
            ServerSocket listener = ServerPorts.openGame(config.gamePort(), config.mysqlHost());
            try {
                bridge.reserve();
                Runtime.getRuntime().addShutdownHook(new Thread(() -> {
                    try {
                        bridge.stop();
                        if (initialized.get() && SQL.is_connected) {
                            System.out.println("Web Admin: đang lưu dữ liệu trước khi dừng JVM...");
                            try { ServerManager.gI().close(); } catch (Throwable ignored) { }
                            try { SaveData.process(); }
                            catch (Throwable error) { System.err.println("Không hoàn tất lưu khi dừng: " + error.getClass().getSimpleName()); }
                        }
                    } finally {
                        try { if (SQL.is_connected) SQL.gI().close(); }
                        finally {
                            try { listener.close(); } catch (IOException ignored) { }
                            try { gameFile.close(); } catch (IOException ignored) { }
                        }
                    }
                }, "web-admin-stop"));
                registered = true;
            } finally {
                if (!registered) {
                    try { bridge.stop(); } finally { listener.close(); }
                }
            }
            if (!Arrays.asList(args).contains("--headless") && !GraphicsEnvironment.isHeadless()) {
                AdminPanel.openAndWait();
            }
            Thread server = new Thread(() -> {
                try {
                    ServerManager.gI().init(listener, config.database());
                    initialized.set(true);
                    bridge.start();
                    if (managed) waitForController();
                    ServerManager.gI().running();
                } catch (Throwable error) {
                    System.err.println("Không khởi động được game / Web Admin: " + error.getMessage());
                    error.printStackTrace();
                    System.exit(1);
                }
            }, "hso-server-main");
            server.setDaemon(false);
            server.start();
        } finally {
            if (!registered) gameFile.close();
        }
    }

    private static void waitForController() {
        Thread shutdown = new Thread(() -> {
            try { System.in.read(); } catch (IOException ignored) { }
            System.exit(0);
        }, "hso-managed-shutdown");
        shutdown.setDaemon(true);
        shutdown.start();
    }
}
