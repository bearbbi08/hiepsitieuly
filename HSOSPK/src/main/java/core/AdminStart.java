package core;

import admin.AdminPanel;
import java.awt.GraphicsEnvironment;

public class AdminStart {

    public static void main(String[] args) {
        Runtime.getRuntime().addShutdownHook(new Thread(() -> {
            if (SQL.is_connected) {
                SQL.gI().close();
                System.out.println("SERVER STOPPED!");
            }
        }));

        if (!GraphicsEnvironment.isHeadless()) {
            AdminPanel.openAndWait();
        } else {
            System.err.println("Môi trường không có giao diện đồ họa, server sẽ chạy không có panel.");
        }

        Thread serverThread = new Thread(() -> {
            try {
                ServerManager.gI().init();
                ServerManager.gI().running();
            } catch (Throwable throwable) {
                System.err.println("Không thể khởi động server:");
                throwable.printStackTrace();
            }
        }, "hso-server-main");
        serverThread.setDaemon(false);
        serverThread.start();
    }
}
