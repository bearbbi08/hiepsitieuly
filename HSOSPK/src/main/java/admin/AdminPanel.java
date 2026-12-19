package admin;

import javax.swing.BorderFactory;
import javax.swing.Box;
import javax.swing.BoxLayout;
import javax.swing.JButton;
import javax.swing.JCheckBox;
import javax.swing.JComboBox;
import javax.swing.JDialog;
import javax.swing.JFrame;
import javax.swing.JLabel;
import javax.swing.JOptionPane;
import javax.swing.JPanel;
import javax.swing.JScrollPane;
import javax.swing.JSpinner;
import javax.swing.JTable;
import javax.swing.JTextArea;
import javax.swing.JTextField;
import javax.swing.SpinnerNumberModel;
import javax.swing.SwingConstants;
import javax.swing.SwingUtilities;
import javax.swing.Timer;
import javax.swing.UIManager;
import javax.swing.table.DefaultTableModel;
import java.awt.BorderLayout;
import java.awt.Color;
import java.awt.Dimension;
import java.awt.Font;
import java.awt.FlowLayout;
import java.awt.GridLayout;
import java.awt.Insets;
import java.awt.event.WindowAdapter;
import java.awt.event.WindowEvent;
import java.io.PrintStream;
import java.nio.charset.StandardCharsets;
import java.util.List;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.lang.reflect.InvocationTargetException;

public final class AdminPanel extends JFrame {

    private static final Color BACKGROUND = new Color(17, 23, 34);
    private static final Color SIDEBAR = new Color(27, 38, 55);
    private static final Color CARD = new Color(31, 41, 57);
    private static final Color BUTTON = new Color(48, 67, 91);
    private static final Color ACCENT = new Color(63, 131, 248);
    private static final Color TEXT = new Color(235, 241, 250);
    private static final Color MUTED = new Color(145, 163, 184);

    private final ExecutorService workers = Executors.newSingleThreadExecutor(r -> {
        Thread thread = new Thread(r, "hso-admin-worker");
        thread.setDaemon(true);
        return thread;
    });
    private final JTextArea logArea = new JTextArea();
    private final JLabel statusLabel = new JLabel("Server đang chạy");
    private final JLabel onlineValue = valueLabel();
    private final JLabel accountValue = valueLabel();
    private final JLabel memoryValue = valueLabel();
    private final JLabel uptimeValue = valueLabel();
    private final JLabel sessionValue = valueLabel();
    private final JLabel mapValue = valueLabel();
    private final JLabel expValue = valueLabel();
    private final JLabel eventValue = valueLabel();
    private final JCheckBox autoRefresh = new JCheckBox("Tự động cập nhật", true);
    private Timer refreshTimer;

    private AdminPanel() {
        super("HSO Control Panel - Hiệp Sĩ Online");
        configureLookAndFeel();
        buildUi();
        installConsoleCapture();
        statusLabel.setText("Đang khởi động server...");
        refreshTimer = new Timer(3000, event -> {
            if (autoRefresh.isSelected()) {
                refreshStats();
            }
        });
        refreshTimer.start();
    }

    public static void open() {
        SwingUtilities.invokeLater(() -> {
            AdminPanel panel = new AdminPanel();
            panel.setVisible(true);
        });
    }

    public static void openAndWait() {
        if (SwingUtilities.isEventDispatchThread()) {
            AdminPanel panel = new AdminPanel();
            panel.setVisible(true);
            return;
        }
        try {
            SwingUtilities.invokeAndWait(() -> {
                AdminPanel panel = new AdminPanel();
                panel.setVisible(true);
            });
        } catch (InterruptedException exception) {
            Thread.currentThread().interrupt();
            throw new IllegalStateException("Không thể mở HSO Control Panel.", exception);
        } catch (InvocationTargetException exception) {
            throw new IllegalStateException("Không thể mở HSO Control Panel.", exception.getCause());
        }
    }

    private void buildUi() {
        setDefaultCloseOperation(DO_NOTHING_ON_CLOSE);
        setMinimumSize(new Dimension(1120, 720));
        setSize(1220, 790);
        setLocationRelativeTo(null);
        getContentPane().setBackground(BACKGROUND);
        setLayout(new BorderLayout(10, 10));

        add(buildSidebar(), BorderLayout.WEST);
        add(buildMainContent(), BorderLayout.CENTER);

        addWindowListener(new WindowAdapter() {
            @Override
            public void windowClosing(WindowEvent event) {
                int choice = JOptionPane.showConfirmDialog(
                        AdminPanel.this,
                        "Đóng cửa sổ sẽ ẩn panel, server vẫn tiếp tục chạy.",
                        "Ẩn HSO Control Panel",
                        JOptionPane.OK_CANCEL_OPTION
                );
                if (choice == JOptionPane.OK_OPTION) {
                    setVisible(false);
                }
            }
        });
    }

    private JPanel buildSidebar() {
        JPanel sidebar = new JPanel();
        sidebar.setBackground(SIDEBAR);
        sidebar.setPreferredSize(new Dimension(205, 0));
        sidebar.setBorder(BorderFactory.createEmptyBorder(14, 12, 14, 12));
        sidebar.setLayout(new BoxLayout(sidebar, BoxLayout.Y_AXIS));

        JLabel title = new JLabel("HSO ADMIN");
        title.setForeground(TEXT);
        title.setFont(new Font("SansSerif", Font.BOLD, 20));
        title.setAlignmentX(CENTER_ALIGNMENT);
        sidebar.add(title);
        sidebar.add(Box.createVerticalStrut(16));

        addSidebarButton(sidebar, "Lưu toàn bộ dữ liệu", this::saveData);
        addSidebarButton(sidebar, "Người chơi online", this::showOnlinePlayers);
        addSidebarButton(sidebar, "Buff vật phẩm", this::showItemBuffDialog);
        addSidebarButton(sidebar, "Quản lý Shop Coin", this::showShopCoinDialog);
        addSidebarButton(sidebar, "Quản lý GiftCode", this::showGiftCodeDialog);
        addSidebarButton(sidebar, "Gửi thông báo", this::showBroadcastDialog);
        addSidebarButton(sidebar, "Đổi hệ số EXP", this::showExpDialog);
        addSidebarButton(sidebar, "Đổi sự kiện", this::showEventDialog);
        addSidebarButton(sidebar, "Quản lý chiến trường", this::showBattlefieldDialog);
        addSidebarButton(sidebar, "Bảo trì sau 5 phút", this::scheduleMaintenance);
        addSidebarButton(sidebar, "Dọn bộ nhớ", () -> {
            System.gc();
            System.out.println("Đã yêu cầu JVM dọn bộ nhớ.");
            refreshStats();
        });
        sidebar.add(Box.createVerticalGlue());
        addSidebarButton(sidebar, "Khởi động lại", () -> confirmShutdown(true));
        addSidebarButton(sidebar, "Tắt server", () -> confirmShutdown(false));
        return sidebar;
    }

    private JPanel buildMainContent() {
        JPanel main = new JPanel(new BorderLayout(10, 10));
        main.setBackground(BACKGROUND);
        main.setBorder(BorderFactory.createEmptyBorder(10, 0, 10, 10));

        JPanel header = new JPanel(new BorderLayout());
        header.setOpaque(false);
        JLabel heading = new JLabel("Tổng quan máy chủ Hiệp Sĩ Online");
        heading.setForeground(TEXT);
        heading.setFont(new Font("SansSerif", Font.BOLD, 22));
        statusLabel.setForeground(new Color(98, 211, 137));
        statusLabel.setHorizontalAlignment(SwingConstants.RIGHT);
        header.add(heading, BorderLayout.WEST);
        header.add(statusLabel, BorderLayout.EAST);

        JPanel cards = new JPanel(new GridLayout(4, 2, 10, 10));
        cards.setOpaque(false);
        cards.add(statCard("Người chơi online", onlineValue));
        cards.add(statCard("Tài khoản / Nhân vật", accountValue));
        cards.add(statCard("RAM JVM", memoryValue));
        cards.add(statCard("Uptime server", uptimeValue));
        cards.add(statCard("Session kết nối", sessionValue));
        cards.add(statCard("Map đang nạp", mapValue));
        cards.add(statCard("Hệ số EXP", expValue));
        cards.add(statCard("Sự kiện hiện tại", eventValue));

        JPanel top = new JPanel(new BorderLayout(0, 10));
        top.setOpaque(false);
        top.add(header, BorderLayout.NORTH);
        top.add(cards, BorderLayout.CENTER);

        JPanel logPanel = new JPanel(new BorderLayout(8, 8));
        logPanel.setBackground(CARD);
        logPanel.setBorder(BorderFactory.createEmptyBorder(10, 10, 10, 10));
        JPanel logToolbar = new JPanel(new BorderLayout());
        logToolbar.setOpaque(false);
        JLabel logTitle = new JLabel("Nhật ký server");
        logTitle.setForeground(TEXT);
        logTitle.setFont(new Font("SansSerif", Font.BOLD, 14));
        JPanel actions = new JPanel();
        actions.setOpaque(false);
        autoRefresh.setOpaque(false);
        autoRefresh.setForeground(TEXT);
        JButton refresh = smallButton("Cập nhật", this::refreshStats);
        JButton clear = smallButton("Xóa log", () -> logArea.setText(""));
        actions.add(refresh);
        actions.add(clear);
        actions.add(autoRefresh);
        logToolbar.add(logTitle, BorderLayout.WEST);
        logToolbar.add(actions, BorderLayout.EAST);

        logArea.setEditable(false);
        logArea.setBackground(new Color(9, 14, 22));
        logArea.setForeground(new Color(203, 213, 225));
        logArea.setCaretColor(TEXT);
        logArea.setFont(new Font(Font.MONOSPACED, Font.PLAIN, 13));
        logArea.setLineWrap(true);
        JScrollPane logScroll = new JScrollPane(logArea);
        logScroll.setPreferredSize(new Dimension(0, 260));
        logScroll.setBorder(BorderFactory.createLineBorder(new Color(62, 76, 96)));

        logPanel.add(logToolbar, BorderLayout.NORTH);
        logPanel.add(logScroll, BorderLayout.CENTER);

        main.add(top, BorderLayout.NORTH);
        main.add(logPanel, BorderLayout.CENTER);
        return main;
    }

    private JPanel statCard(String title, JLabel value) {
        JPanel card = new JPanel(new BorderLayout(0, 8));
        card.setBackground(CARD);
        card.setBorder(BorderFactory.createEmptyBorder(12, 14, 12, 14));
        JLabel titleLabel = new JLabel(title);
        titleLabel.setForeground(MUTED);
        titleLabel.setFont(new Font("SansSerif", Font.PLAIN, 13));
        card.add(titleLabel, BorderLayout.NORTH);
        card.add(value, BorderLayout.CENTER);
        return card;
    }

    private JButton sidebarButton(String text, Runnable action) {
        JButton button = new JButton(text);
        button.setMaximumSize(new Dimension(Integer.MAX_VALUE, 39));
        button.setPreferredSize(new Dimension(180, 39));
        button.setAlignmentX(CENTER_ALIGNMENT);
        button.setBackground(BUTTON);
        button.setForeground(TEXT);
        button.setFocusPainted(false);
        button.setBorder(BorderFactory.createEmptyBorder(8, 10, 8, 10));
        button.setFont(new Font("SansSerif", Font.BOLD, 12));
        button.addActionListener(event -> action.run());
        return button;
    }

    private void addSidebarButton(JPanel sidebar, String text, Runnable action) {
        sidebar.add(sidebarButton(text, action));
        sidebar.add(Box.createVerticalStrut(7));
    }

    private JButton smallButton(String text, Runnable action) {
        JButton button = new JButton(text);
        button.setBackground(BUTTON);
        button.setForeground(TEXT);
        button.setFocusPainted(false);
        button.setMargin(new Insets(6, 10, 6, 10));
        button.addActionListener(event -> action.run());
        return button;
    }

    private void refreshStats() {
        workers.submit(() -> {
            AdminService.ServerStats stats = AdminService.getStats();
            SwingUtilities.invokeLater(() -> {
                onlineValue.setText(Integer.toString(stats.onlinePlayers));
                accountValue.setText(stats.accounts + " / " + stats.characters);
                memoryValue.setText(formatMb(stats.usedMemory) + " / " + formatMb(stats.maxMemory));
                uptimeValue.setText(AdminService.formatDuration(stats.uptime));
                sessionValue.setText(Integer.toString(stats.sessions));
                mapValue.setText(Integer.toString(stats.activeMaps));
                expValue.setText("x" + stats.exp);
                eventValue.setText(eventName(stats.event));
                statusLabel.setText("Server đang chạy • Port " + core.Manager.gI().server_port);
            });
        });
    }

    private void saveData() {
        statusLabel.setText("Đang lưu dữ liệu...");
        workers.submit(() -> {
            try {
                AdminService.saveAll();
                showInfo("Đã lưu dữ liệu nhân vật, bang hội, BXH và sự kiện.");
            } catch (Exception exception) {
                showError("Lưu dữ liệu thất bại", exception);
            } finally {
                SwingUtilities.invokeLater(() -> statusLabel.setText("Server đang chạy"));
            }
        });
    }

    private void showOnlinePlayers() {
        workers.submit(() -> {
            List<AdminService.PlayerInfo> players = AdminService.getOnlinePlayers();
            SwingUtilities.invokeLater(() -> openPlayerDialog(players));
        });
    }

    private void openPlayerDialog(List<AdminService.PlayerInfo> players) {
        String[] columns = {"Nhân vật", "Tài khoản", "Level", "Map", "IP", "Vàng", "Ngọc"};
        DefaultTableModel model = new DefaultTableModel(columns, 0) {
            @Override
            public boolean isCellEditable(int row, int column) {
                return false;
            }
        };
        for (AdminService.PlayerInfo player : players) {
            model.addRow(new Object[]{
                    player.name, player.account, player.level, player.mapId,
                    player.ip, player.gold, player.gems
            });
        }

        JTable table = new JTable(model);
        table.setAutoCreateRowSorter(true);
        table.setRowHeight(25);
        JDialog dialog = new JDialog(this, "Người chơi online (" + players.size() + ")", true);
        dialog.setLayout(new BorderLayout(8, 8));
        dialog.add(new JScrollPane(table), BorderLayout.CENTER);
        JButton kick = new JButton("Kick người chơi đã chọn");
        kick.addActionListener(event -> {
            int row = table.getSelectedRow();
            if (row < 0) {
                JOptionPane.showMessageDialog(dialog, "Hãy chọn một người chơi.");
                return;
            }
            String name = model.getValueAt(table.convertRowIndexToModel(row), 0).toString();
            if (JOptionPane.showConfirmDialog(dialog, "Kick " + name + " khỏi server?",
                    "Xác nhận", JOptionPane.YES_NO_OPTION) == JOptionPane.YES_OPTION) {
                boolean kicked = AdminService.kickPlayer(name);
                JOptionPane.showMessageDialog(dialog, kicked ? "Đã kick " + name : "Người chơi đã offline.");
                dialog.dispose();
            }
        });
        JPanel footer = new JPanel(new BorderLayout());
        footer.setBorder(BorderFactory.createEmptyBorder(0, 8, 8, 8));
        footer.add(kick, BorderLayout.EAST);
        dialog.add(footer, BorderLayout.SOUTH);
        dialog.setSize(900, 480);
        dialog.setLocationRelativeTo(this);
        dialog.setVisible(true);
    }

    private void showBroadcastDialog() {
        JTextArea input = new JTextArea(5, 35);
        input.setLineWrap(true);
        int choice = JOptionPane.showConfirmDialog(this, new JScrollPane(input),
                "Gửi thông báo toàn server", JOptionPane.OK_CANCEL_OPTION);
        if (choice == JOptionPane.OK_OPTION) {
            workers.submit(() -> {
                try {
                    AdminService.broadcast(input.getText());
                    showInfo("Đã gửi thông báo tới toàn bộ người chơi.");
                } catch (Exception exception) {
                    showError("Không gửi được thông báo", exception);
                }
            });
        }
    }

    private void showItemBuffDialog() {
        if (template.ItemTemplate3.item.isEmpty()) {
            JOptionPane.showMessageDialog(this,
                    "Danh mục vật phẩm chưa được nạp. Hãy chờ server khởi động xong.",
                    "Server chưa sẵn sàng",
                    JOptionPane.WARNING_MESSAGE);
            return;
        }
        new AdminItemDialog(this).setVisible(true);
    }

    private void showGiftCodeDialog() {
        if (!core.SQL.is_connected) {
            JOptionPane.showMessageDialog(this,
                    "Database chưa kết nối nên chưa thể quản lý GiftCode.",
                    "Database chưa sẵn sàng",
                    JOptionPane.WARNING_MESSAGE);
            return;
        }
        new GiftCodeDialog(this).setVisible(true);
    }

    private void showShopCoinDialog() {
        if (template.ItemTemplate3.item.isEmpty() || core.Manager.item_sell == null) {
            JOptionPane.showMessageDialog(this,
                    "Danh mục vật phẩm chưa được nạp. Hãy chờ server khởi động xong.",
                    "Server chưa sẵn sàng",
                    JOptionPane.WARNING_MESSAGE);
            return;
        }
        new ShopCoinDialog(this).setVisible(true);
    }

    private void showExpDialog() {
        JSpinner spinner = new JSpinner(new SpinnerNumberModel(core.Manager.gI().exp, 1, 1000, 1));
        int choice = JOptionPane.showConfirmDialog(this, spinner,
                "Hệ số EXP mới", JOptionPane.OK_CANCEL_OPTION);
        if (choice == JOptionPane.OK_OPTION) {
            try {
                int exp = (Integer) spinner.getValue();
                AdminService.setExp(exp);
                System.out.println("Đã đổi hệ số EXP thành x" + exp);
                refreshStats();
            } catch (Exception exception) {
                showError("Không đổi được EXP", exception);
            }
        }
    }

    private void showEventDialog() {
        String[] events = {
                "0 - Không có sự kiện",
                "1 - Giáng Sinh",
                "2 - Sự kiện Hè",
                "3 - Vu Lan",
                "4 - Tết Nguyên Đán",
                "5 - Trung Thu",
                "6 - Halloween"
        };
        JComboBox<String> comboBox = new JComboBox<>(events);
        comboBox.setSelectedIndex(Math.max(0, Math.min(6, core.Manager.gI().event)));
        int choice = JOptionPane.showConfirmDialog(this, comboBox,
                "Chọn sự kiện cho lần khởi động tiếp theo", JOptionPane.OK_CANCEL_OPTION);
        if (choice == JOptionPane.OK_OPTION) {
            try {
                int event = comboBox.getSelectedIndex();
                AdminService.setEventForNextRestart(event);
                JOptionPane.showMessageDialog(this,
                        "Đã lưu sự kiện " + eventName(event) + ".\nHãy khởi động lại server để nạp dữ liệu sự kiện.");
            } catch (Exception exception) {
                showError("Không lưu được sự kiện", exception);
            }
        }
    }

    private void showBattlefieldDialog() {
        final AdminService.BattlefieldSettings settings;
        try {
            settings = AdminService.getBattlefieldSettings();
        } catch (Exception exception) {
            showError("Chiến trường chưa sẵn sàng", exception);
            return;
        }

        JDialog dialog = new JDialog(this, "Quản lý chiến trường", true);
        dialog.setLayout(new BorderLayout(10, 10));

        JPanel form = new JPanel(new GridLayout(7, 2, 8, 8));
        form.setBorder(BorderFactory.createEmptyBorder(12, 12, 0, 12));

        JCheckBox[] dayChecks = new JCheckBox[7];
        int[] calendarDays = {2, 3, 4, 5, 6, 7, 1};
        String[] dayNames = {"Thứ Hai", "Thứ Ba", "Thứ Tư", "Thứ Năm", "Thứ Sáu", "Thứ Bảy", "Chủ Nhật"};
        JPanel daysPanel = new JPanel(new FlowLayout(FlowLayout.LEFT, 5, 0));
        for (int i = 0; i < dayChecks.length; i++) {
            dayChecks[i] = new JCheckBox(dayNames[i], containsDay(settings.days, calendarDays[i]));
            daysPanel.add(dayChecks[i]);
        }

        JSpinner registerHour = new JSpinner(new SpinnerNumberModel(settings.registerHour, 0, 23, 1));
        JSpinner registerMinute = new JSpinner(new SpinnerNumberModel(settings.registerMinute, 0, 59, 1));
        JSpinner startHour = new JSpinner(new SpinnerNumberModel(settings.startHour, 0, 23, 1));
        JSpinner startMinute = new JSpinner(new SpinnerNumberModel(settings.startMinute, 0, 59, 1));
        JSpinner battleMinutes = new JSpinner(new SpinnerNumberModel(settings.battleMinutes, 1, 1440, 1));
        JSpinner houses = new JSpinner(new SpinnerNumberModel(settings.housesPerFaction, 1, 15, 1));
        JCheckBox respawnHouses = new JCheckBox("Nhà chính hồi sinh ngay sau khi bị phá", settings.respawnHouses);
        JLabel battlefieldStatus = new JLabel(battlefieldStatusText(settings));

        form.add(new JLabel("Ngày diễn ra:"));
        form.add(daysPanel);
        form.add(new JLabel("Mở đăng ký (giờ : phút):"));
        form.add(timePanel(registerHour, registerMinute));
        form.add(new JLabel("Bắt đầu chiến trường (giờ : phút):"));
        form.add(timePanel(startHour, startMinute));
        form.add(new JLabel("Thời gian chiến đấu (phút):"));
        form.add(battleMinutes);
        form.add(new JLabel("Số nhà chính mỗi phe (1-15):"));
        form.add(houses);
        form.add(new JLabel("Hồi sinh nhà chính:"));
        form.add(respawnHouses);
        form.add(new JLabel("Trạng thái hiện tại:"));
        form.add(battlefieldStatus);

        JPanel actions = new JPanel(new FlowLayout(FlowLayout.RIGHT));
        JButton save = new JButton("Lưu cấu hình");
        JButton open = new JButton("Mở đăng ký ngay");
        JButton start = new JButton("Bắt đầu ngay");
        JButton finish = new JButton("Kết thúc/đóng");
        JButton close = new JButton("Đóng");

        save.addActionListener(event -> {
            try {
                StringBuilder selectedDays = new StringBuilder();
                for (int i = 0; i < dayChecks.length; i++) {
                    if (dayChecks[i].isSelected()) {
                        if (selectedDays.length() > 0) {
                            selectedDays.append(',');
                        }
                        selectedDays.append(calendarDays[i]);
                    }
                }
                AdminService.saveBattlefieldSettings(
                        selectedDays.toString(),
                        (Integer) registerHour.getValue(), (Integer) registerMinute.getValue(),
                        (Integer) startHour.getValue(), (Integer) startMinute.getValue(),
                        (Integer) battleMinutes.getValue(), (Integer) houses.getValue(),
                        respawnHouses.isSelected());
                JOptionPane.showMessageDialog(dialog, "Đã lưu cấu hình chiến trường và áp dụng ngay.");
                refreshBattlefieldStatus(battlefieldStatus);
            } catch (Exception exception) {
                showDialogError(dialog, exception);
            }
        });
        open.addActionListener(event -> runBattlefieldAction(dialog, battlefieldStatus,
                AdminService::openBattlefieldRegistration, "Đã mở đăng ký chiến trường."));
        start.addActionListener(event -> runBattlefieldAction(dialog, battlefieldStatus,
                AdminService::startBattlefieldNow, "Đã bắt đầu chiến trường."));
        finish.addActionListener(event -> runBattlefieldAction(dialog, battlefieldStatus,
                AdminService::finishBattlefieldNow, "Đã kết thúc/đóng chiến trường."));
        close.addActionListener(event -> dialog.dispose());

        actions.add(save);
        actions.add(open);
        actions.add(start);
        actions.add(finish);
        actions.add(close);
        dialog.add(form, BorderLayout.CENTER);
        dialog.add(actions, BorderLayout.SOUTH);
        dialog.pack();
        dialog.setMinimumSize(new Dimension(900, 410));
        dialog.setLocationRelativeTo(this);
        dialog.setVisible(true);
    }

    private JPanel timePanel(JSpinner hour, JSpinner minute) {
        JPanel panel = new JPanel(new FlowLayout(FlowLayout.LEFT, 6, 0));
        panel.add(hour);
        panel.add(new JLabel(":"));
        panel.add(minute);
        return panel;
    }

    private static boolean containsDay(String days, int day) {
        for (String value : days.split(",")) {
            if (value.trim().equals(Integer.toString(day))) {
                return true;
            }
        }
        return false;
    }

    private static String battlefieldStatusText(AdminService.BattlefieldSettings settings) {
        String name = switch (settings.status) {
            case 1 -> "Đang mở đăng ký";
            case 2 -> "Đang chiến đấu";
            default -> "Đang nghỉ";
        };
        return name + " - còn " + AdminService.formatDuration(settings.remainingSeconds * 1000L);
    }

    private void refreshBattlefieldStatus(JLabel label) {
        label.setText(battlefieldStatusText(AdminService.getBattlefieldSettings()));
    }

    private void runBattlefieldAction(JDialog owner, JLabel status, BattlefieldAction action, String success) {
        try {
            action.run();
            JOptionPane.showMessageDialog(owner, success);
            refreshBattlefieldStatus(status);
        } catch (Exception exception) {
            showDialogError(owner, exception);
        }
    }

    private void showDialogError(JDialog owner, Exception exception) {
        exception.printStackTrace();
        JOptionPane.showMessageDialog(owner,
                exception.getMessage() == null ? exception.toString() : exception.getMessage(),
                "Không thực hiện được", JOptionPane.ERROR_MESSAGE);
    }

    @FunctionalInterface
    private interface BattlefieldAction {
        void run() throws Exception;
    }

    private void confirmShutdown(boolean restart) {
        String action = restart ? "khởi động lại" : "tắt";
        int choice = JOptionPane.showConfirmDialog(
                this,
                "Panel sẽ lưu dữ liệu, ngắt người chơi rồi " + action + " server.",
                "Xác nhận " + action,
                JOptionPane.YES_NO_OPTION,
                JOptionPane.WARNING_MESSAGE
        );
        if (choice == JOptionPane.YES_OPTION) {
            statusLabel.setText("Đang " + action + " server...");
            AdminService.shutdown(restart);
        }
    }

    private void scheduleMaintenance() {
        int choice = JOptionPane.showConfirmDialog(
                this,
                "Server sẽ thông báo đếm ngược và tự tắt sau 5 phút.",
                "Lên lịch bảo trì",
                JOptionPane.YES_NO_OPTION,
                JOptionPane.WARNING_MESSAGE
        );
        if (choice == JOptionPane.YES_OPTION) {
            boolean started = AdminService.scheduleMaintenance(300);
            if (started) {
                statusLabel.setText("Đã lên lịch bảo trì sau 5 phút");
                JOptionPane.showMessageDialog(this, "Đã bắt đầu đếm ngược bảo trì.");
            } else {
                JOptionPane.showMessageDialog(this, "Đã có một lịch bảo trì đang chạy.");
            }
        }
    }

    private void installConsoleCapture() {
        try {
            PrintStream originalOut = System.out;
            PrintStream originalErr = System.err;
            System.setOut(new PrintStream(
                    new TextAreaOutputStream(logArea, originalOut),
                    true,
                    StandardCharsets.UTF_8
            ));
            System.setErr(new PrintStream(
                    new TextAreaOutputStream(logArea, originalErr),
                    true,
                    StandardCharsets.UTF_8
            ));
            System.out.println("HSO Control Panel đã kết nối với server.");
        } catch (Exception exception) {
            exception.printStackTrace();
        }
    }

    private static JLabel valueLabel() {
        JLabel label = new JLabel("...");
        label.setForeground(TEXT);
        label.setFont(new Font("SansSerif", Font.BOLD, 19));
        return label;
    }

    private static String formatMb(long bytes) {
        return String.format(LocaleHolder.ROOT, "%.1f MB", bytes / 1024d / 1024d);
    }

    private static String eventName(int event) {
        switch (event) {
            case 1:
                return "1 - Giáng Sinh";
            case 2:
                return "2 - Sự kiện Hè";
            case 3:
                return "3 - Vu Lan";
            case 4:
                return "4 - Tết Nguyên Đán";
            case 5:
                return "5 - Trung Thu";
            case 6:
                return "6 - Halloween";
            default:
                return "0 - Không có";
        }
    }

    private void showInfo(String message) {
        SwingUtilities.invokeLater(() -> JOptionPane.showMessageDialog(
                this, message, "HSO Control Panel", JOptionPane.INFORMATION_MESSAGE));
    }

    private void showError(String title, Exception exception) {
        exception.printStackTrace();
        SwingUtilities.invokeLater(() -> JOptionPane.showMessageDialog(
                this,
                exception.getMessage() == null ? exception.toString() : exception.getMessage(),
                title,
                JOptionPane.ERROR_MESSAGE
        ));
    }

    private static void configureLookAndFeel() {
        UIManager.put("Button.arc", 4);
        UIManager.put("Component.arc", 4);
    }

    private static final class LocaleHolder {
        private static final java.util.Locale ROOT = java.util.Locale.ROOT;
    }
}
