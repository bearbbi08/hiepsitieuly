package admin;

import javax.swing.BorderFactory;
import javax.swing.JButton;
import javax.swing.JDialog;
import javax.swing.JFrame;
import javax.swing.JLabel;
import javax.swing.JOptionPane;
import javax.swing.JPanel;
import javax.swing.JScrollPane;
import javax.swing.JSpinner;
import javax.swing.JTable;
import javax.swing.JTextField;
import javax.swing.SpinnerNumberModel;
import javax.swing.table.DefaultTableModel;
import java.awt.BorderLayout;
import java.awt.Dimension;
import java.awt.FlowLayout;
import java.awt.GridLayout;
import java.util.ArrayList;
import java.util.List;

final class GiftCodeDialog extends JDialog {

    private final DefaultTableModel model;
    private final JTable table;
    private List<AdminService.GiftCodeInfo> giftCodes = new ArrayList<>();

    GiftCodeDialog(JFrame owner) {
        super(owner, "Quản lý GiftCode", true);
        setLayout(new BorderLayout(8, 8));
        setMinimumSize(new Dimension(1050, 600));
        setSize(1150, 680);
        setLocationRelativeTo(owner);

        JLabel info = new JLabel(
                "Game đã có GiftCode: hỗ trợ trang bị, item 4/7, vàng, ngọc, code chung và code riêng.");
        info.setBorder(BorderFactory.createEmptyBorder(8, 8, 0, 8));
        add(info, BorderLayout.NORTH);

        model = new DefaultTableModel(
                new String[]{"ID", "Code", "Còn lượt", "Trang bị", "Item 4", "Item 7",
                        "Vàng", "Ngọc", "Dành cho"}, 0) {
            @Override
            public boolean isCellEditable(int row, int column) {
                return false;
            }
        };
        table = new JTable(model);
        table.setAutoCreateRowSorter(true);
        table.setRowHeight(25);
        add(new JScrollPane(table), BorderLayout.CENTER);

        JButton create = new JButton("Tạo GiftCode");
        create.addActionListener(event -> createGiftCode());
        JButton delete = new JButton("Xóa code đã chọn");
        delete.addActionListener(event -> deleteSelected());
        JButton refresh = new JButton("Cập nhật");
        refresh.addActionListener(event -> reload());
        JPanel footer = new JPanel(new FlowLayout(FlowLayout.RIGHT));
        footer.add(refresh);
        footer.add(delete);
        footer.add(create);
        footer.setBorder(BorderFactory.createEmptyBorder(0, 8, 8, 8));
        add(footer, BorderLayout.SOUTH);
        reload();
    }

    private void reload() {
        try {
            giftCodes = AdminService.getGiftCodes();
            model.setRowCount(0);
            for (AdminService.GiftCodeInfo code : giftCodes) {
                model.addRow(new Object[]{
                        code.id, code.code, code.limit, code.item3, code.item4, code.item7,
                        code.gold, code.gems, "0".equals(code.giftFor) ? "Tất cả" : code.giftFor
                });
            }
        } catch (Exception exception) {
            JOptionPane.showMessageDialog(this, exception.getMessage(),
                    "Không đọc được GiftCode", JOptionPane.ERROR_MESSAGE);
        }
    }

    private void createGiftCode() {
        JTextField code = new JTextField();
        JSpinner limit = new JSpinner(new SpinnerNumberModel(100, 1, 2_000_000_000, 1));
        JTextField giftFor = new JTextField();
        JSpinner gold = new JSpinner(new SpinnerNumberModel(0L, 0L, 2_000_000_000_000_000L, 1000L));
        JSpinner gems = new JSpinner(new SpinnerNumberModel(0, 0, 2_000_000_000, 100));
        JTextField item3 = new JTextField();
        JTextField item4 = new JTextField("[]");
        JTextField item7 = new JTextField("[]");

        JPanel form = new JPanel(new GridLayout(8, 2, 7, 7));
        form.add(new JLabel("Tên code:"));
        form.add(code);
        form.add(new JLabel("Số lượt dùng:"));
        form.add(limit);
        form.add(new JLabel("Nhân vật riêng (trống = tất cả):"));
        form.add(giftFor);
        form.add(new JLabel("Vàng:"));
        form.add(gold);
        form.add(new JLabel("Ngọc:"));
        form.add(gems);
        form.add(new JLabel("ID trang bị, cách nhau dấu phẩy:"));
        form.add(item3);
        form.add(new JLabel("Item loại 4, ví dụ [[1,10]]:"));
        form.add(item4);
        form.add(new JLabel("Item loại 7, ví dụ [[1,10]]:"));
        form.add(item7);

        if (JOptionPane.showConfirmDialog(this, form, "Tạo GiftCode",
                JOptionPane.OK_CANCEL_OPTION, JOptionPane.PLAIN_MESSAGE) != JOptionPane.OK_OPTION) {
            return;
        }
        try {
            AdminService.createGiftCode(
                    code.getText(),
                    (Integer) limit.getValue(),
                    giftFor.getText(),
                    ((Number) gold.getValue()).longValue(),
                    (Integer) gems.getValue(),
                    parseEquipmentIds(item3.getText()),
                    item4.getText(),
                    item7.getText()
            );
            reload();
            JOptionPane.showMessageDialog(this, "Đã tạo giftcode " + code.getText().toLowerCase() + ".");
        } catch (Exception exception) {
            exception.printStackTrace();
            JOptionPane.showMessageDialog(this, exception.getMessage(),
                    "Tạo GiftCode thất bại", JOptionPane.ERROR_MESSAGE);
        }
    }

    private List<Short> parseEquipmentIds(String text) {
        List<Short> result = new ArrayList<>();
        if (text == null || text.isBlank()) {
            return result;
        }
        for (String value : text.split(",")) {
            if (!value.isBlank()) {
                result.add(Short.parseShort(value.trim()));
            }
        }
        return result;
    }

    private void deleteSelected() {
        int viewRow = table.getSelectedRow();
        if (viewRow < 0) {
            JOptionPane.showMessageDialog(this, "Hãy chọn giftcode cần xóa.");
            return;
        }
        int row = table.convertRowIndexToModel(viewRow);
        AdminService.GiftCodeInfo code = giftCodes.get(row);
        if (JOptionPane.showConfirmDialog(this, "Xóa giftcode " + code.code + "?",
                "Xác nhận", JOptionPane.YES_NO_OPTION) == JOptionPane.YES_OPTION) {
            AdminService.deleteGiftCode(code.id);
            reload();
        }
    }
}
