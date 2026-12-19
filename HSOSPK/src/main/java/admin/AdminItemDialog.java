package admin;

import javax.swing.BorderFactory;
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
import javax.swing.JSplitPane;
import javax.swing.JTable;
import javax.swing.JTextField;
import javax.swing.SpinnerNumberModel;
import javax.swing.SwingUtilities;
import javax.swing.event.DocumentEvent;
import javax.swing.event.DocumentListener;
import javax.swing.table.DefaultTableModel;
import java.awt.BorderLayout;
import java.awt.Dimension;
import java.awt.FlowLayout;
import java.awt.GridLayout;
import java.util.ArrayList;
import java.util.List;

final class AdminItemDialog extends JDialog {

    private final JComboBox<String> playerBox = new JComboBox<>();
    private final JComboBox<String> itemGroupBox = new JComboBox<>(new String[]{
            "Tất cả vật phẩm", "Trang bị (loại 3)", "Vật phẩm sử dụng (loại 4)",
            "Nguyên liệu / sự kiện (loại 7)"
    });
    private final JTextField searchField = new JTextField();
    private final DefaultTableModel itemModel;
    private final JTable itemTable;
    private final DefaultTableModel optionModel;
    private final JTable optionTable;
    private final JSpinner quantity = new JSpinner(new SpinnerNumberModel(1, 1, 32000, 1));
    private final JSpinner tier = new JSpinner(new SpinnerNumberModel(0, 0, 15, 1));
    private final JCheckBox locked = new JCheckBox("Khóa vật phẩm");
    private final JButton addOption = new JButton("Thêm chỉ số khác");
    private List<AdminService.ItemInfo> displayedItems = new ArrayList<>();

    AdminItemDialog(JFrame owner) {
        super(owner, "Buff vật phẩm cho người chơi", true);
        setLayout(new BorderLayout(8, 8));
        setMinimumSize(new Dimension(1080, 650));
        setSize(1180, 720);
        setLocationRelativeTo(owner);

        JPanel header = new JPanel(new GridLayout(3, 1, 5, 5));
        JPanel playerRow = new JPanel(new BorderLayout(8, 0));
        playerRow.add(new JLabel("Nhân vật online:"), BorderLayout.WEST);
        playerRow.add(playerBox, BorderLayout.CENTER);
        JButton refreshPlayers = new JButton("Cập nhật");
        refreshPlayers.addActionListener(event -> loadPlayers());
        playerRow.add(refreshPlayers, BorderLayout.EAST);

        JPanel groupRow = new JPanel(new BorderLayout(8, 0));
        groupRow.add(new JLabel("Nhóm vật phẩm:"), BorderLayout.WEST);
        groupRow.add(itemGroupBox, BorderLayout.CENTER);

        JPanel searchRow = new JPanel(new BorderLayout(8, 0));
        searchRow.add(new JLabel("Tìm ID, tên hoặc loại:"), BorderLayout.WEST);
        searchField.setToolTipText("Ví dụ: 123, kiếm, vũ khí, áo, nhẫn...");
        searchRow.add(searchField, BorderLayout.CENTER);
        header.add(playerRow);
        header.add(groupRow);
        header.add(searchRow);
        header.setBorder(BorderFactory.createEmptyBorder(8, 8, 0, 8));

        itemModel = new DefaultTableModel(
                new String[]{"Nhóm", "ID", "Tên vật phẩm", "Loại", "Class", "Level", "Màu"}, 0) {
            @Override
            public boolean isCellEditable(int row, int column) {
                return false;
            }
        };
        itemTable = new JTable(itemModel);
        itemTable.setAutoCreateRowSorter(true);
        itemTable.setRowHeight(24);
        itemTable.getSelectionModel().addListSelectionListener(event -> {
            if (!event.getValueIsAdjusting()) {
                loadSelectedItemOptions();
            }
        });

        optionModel = new DefaultTableModel(
                new String[]{"Chọn", "ID", "Tên chỉ số", "Giá trị"}, 0) {
            @Override
            public Class<?> getColumnClass(int column) {
                if (column == 0) return Boolean.class;
                if (column == 3) return Integer.class;
                return Object.class;
            }

            @Override
            public boolean isCellEditable(int row, int column) {
                return column == 0 || column == 3;
            }
        };
        optionTable = new JTable(optionModel);
        optionTable.setRowHeight(24);

        JPanel optionPanel = new JPanel(new BorderLayout(5, 5));
        optionPanel.add(new JLabel("Chỉ số của vật phẩm (tick để dùng, sửa trực tiếp giá trị)"),
                BorderLayout.NORTH);
        optionPanel.add(new JScrollPane(optionTable), BorderLayout.CENTER);
        addOption.addActionListener(event -> addCustomOption());
        JPanel optionFooter = new JPanel(new FlowLayout(FlowLayout.LEFT));
        optionFooter.add(addOption);
        optionPanel.add(optionFooter, BorderLayout.SOUTH);

        JSplitPane split = new JSplitPane(
                JSplitPane.HORIZONTAL_SPLIT,
                new JScrollPane(itemTable),
                optionPanel
        );
        split.setResizeWeight(0.58);
        split.setDividerLocation(620);

        JPanel footer = new JPanel(new BorderLayout());
        JPanel settings = new JPanel(new FlowLayout(FlowLayout.LEFT));
        settings.add(new JLabel("Số lượng:"));
        settings.add(quantity);
        settings.add(new JLabel("Cường hóa:"));
        settings.add(tier);
        settings.add(locked);
        footer.add(settings, BorderLayout.WEST);

        JButton grant = new JButton("BUFF VẬT PHẨM");
        grant.addActionListener(event -> grantSelectedItem());
        JPanel buttons = new JPanel(new FlowLayout(FlowLayout.RIGHT));
        buttons.add(grant);
        footer.add(buttons, BorderLayout.EAST);
        footer.setBorder(BorderFactory.createEmptyBorder(0, 8, 8, 8));

        add(header, BorderLayout.NORTH);
        add(split, BorderLayout.CENTER);
        add(footer, BorderLayout.SOUTH);

        searchField.getDocument().addDocumentListener(new DocumentListener() {
            public void insertUpdate(DocumentEvent event) { reloadItems(); }
            public void removeUpdate(DocumentEvent event) { reloadItems(); }
            public void changedUpdate(DocumentEvent event) { reloadItems(); }
        });
        itemGroupBox.addActionListener(event -> reloadItems());
        loadPlayers();
        reloadItems();
    }

    private void loadPlayers() {
        String selected = (String) playerBox.getSelectedItem();
        playerBox.removeAllItems();
        for (AdminService.PlayerInfo player : AdminService.getOnlinePlayers()) {
            playerBox.addItem(player.name);
        }
        if (selected != null) {
            playerBox.setSelectedItem(selected);
        }
    }

    private void reloadItems() {
        displayedItems = AdminService.findItems(searchField.getText(), selectedItemGroup());
        itemModel.setRowCount(0);
        for (AdminService.ItemInfo item : displayedItems) {
            itemModel.addRow(new Object[]{
                    item.itemGroup, item.id, item.name, item.category,
                    item.clazz, item.level, item.color
            });
        }
        optionModel.setRowCount(0);
        if (!displayedItems.isEmpty()) {
            itemTable.setRowSelectionInterval(0, 0);
        }
    }

    private void loadSelectedItemOptions() {
        int viewRow = itemTable.getSelectedRow();
        if (viewRow < 0) {
            return;
        }
        int modelRow = itemTable.convertRowIndexToModel(viewRow);
        AdminService.ItemInfo item = displayedItems.get(modelRow);
        optionModel.setRowCount(0);
        boolean equipment = item.itemGroup == 3;
        optionTable.setEnabled(equipment);
        addOption.setEnabled(equipment);
        tier.setEnabled(equipment);
        locked.setEnabled(equipment);
        for (AdminService.OptionInfo option : item.options) {
            optionModel.addRow(new Object[]{true, option.id, option.name, option.param});
        }
    }

    private void addCustomOption() {
        List<AdminService.OptionInfo> options = AdminService.getAllOptions();
        JComboBox<String> box = new JComboBox<>();
        for (AdminService.OptionInfo option : options) {
            box.addItem(option.id + " - " + option.name);
        }
        JSpinner value = new JSpinner(new SpinnerNumberModel(1, -2_000_000_000, 2_000_000_000, 1));
        JPanel panel = new JPanel(new GridLayout(2, 2, 6, 6));
        panel.add(new JLabel("Chỉ số:"));
        panel.add(box);
        panel.add(new JLabel("Giá trị:"));
        panel.add(value);
        if (JOptionPane.showConfirmDialog(this, panel, "Thêm chỉ số",
                JOptionPane.OK_CANCEL_OPTION) == JOptionPane.OK_OPTION && box.getSelectedIndex() >= 0) {
            AdminService.OptionInfo option = options.get(box.getSelectedIndex());
            optionModel.addRow(new Object[]{true, option.id, option.name, value.getValue()});
        }
    }

    private void grantSelectedItem() {
        String player = (String) playerBox.getSelectedItem();
        int viewRow = itemTable.getSelectedRow();
        if (player == null) {
            JOptionPane.showMessageDialog(this, "Hiện không có nhân vật online.");
            return;
        }
        if (viewRow < 0) {
            JOptionPane.showMessageDialog(this, "Hãy chọn một vật phẩm.");
            return;
        }
        int modelRow = itemTable.convertRowIndexToModel(viewRow);
        AdminService.ItemInfo item = displayedItems.get(modelRow);
        List<AdminService.OptionInfo> options = new ArrayList<>();
        try {
            if (optionTable.isEditing()) {
                optionTable.getCellEditor().stopCellEditing();
            }
            for (int row = 0; row < optionModel.getRowCount(); row++) {
                boolean selected = Boolean.TRUE.equals(optionModel.getValueAt(row, 0));
                byte id = Byte.parseByte(optionModel.getValueAt(row, 1).toString());
                int param = Integer.parseInt(optionModel.getValueAt(row, 3).toString());
                options.add(new AdminService.OptionInfo(
                        id, optionModel.getValueAt(row, 2).toString(), param, selected));
            }
            AdminService.grantItem(
                    player,
                    item.itemGroup,
                    item.id,
                    (Integer) quantity.getValue(),
                    (Integer) tier.getValue(),
                    locked.isSelected(),
                    options
            );
            JOptionPane.showMessageDialog(this,
                    "Đã buff [" + item.id + "] " + item.name + " cho " + player + ".");
        } catch (Exception exception) {
            exception.printStackTrace();
            JOptionPane.showMessageDialog(this,
                    exception.getMessage(), "Buff thất bại", JOptionPane.ERROR_MESSAGE);
        }
    }

    private int selectedItemGroup() {
        switch (itemGroupBox.getSelectedIndex()) {
            case 1:
                return 3;
            case 2:
                return 4;
            case 3:
                return 7;
            default:
                return 0;
        }
    }
}
