package admin;

import org.json.simple.JSONArray;
import org.json.simple.JSONValue;
import template.ItemTemplate3;
import template.Itemsellcoin;
import template.Option;

import javax.swing.BorderFactory;
import javax.swing.JButton;
import javax.swing.JDialog;
import javax.swing.JLabel;
import javax.swing.JOptionPane;
import javax.swing.JPanel;
import javax.swing.JScrollPane;
import javax.swing.JSpinner;
import javax.swing.JTable;
import javax.swing.JTextArea;
import javax.swing.JTextField;
import javax.swing.RowFilter;
import javax.swing.SpinnerNumberModel;
import javax.swing.event.DocumentEvent;
import javax.swing.event.DocumentListener;
import javax.swing.table.DefaultTableModel;
import javax.swing.table.TableRowSorter;
import java.awt.BorderLayout;
import java.awt.Dimension;
import java.awt.FlowLayout;
import java.awt.Frame;
import java.awt.GridLayout;
import java.util.ArrayList;
import java.util.List;

public final class ShopCoinDialog extends JDialog {

    private final DefaultTableModel model;
    private final JTable table;
    private final JLabel status = new JLabel();
    private final JButton toggle = new JButton();

    public ShopCoinDialog(Frame owner) {
        super(owner, "Quản lý Shop Coin", true);
        model = new DefaultTableModel(new String[]{"ID", "Tên trang bị", "Giá Coin", "Màu", "Options"}, 0) {
            @Override
            public boolean isCellEditable(int row, int column) {
                return false;
            }
        };
        table = new JTable(model);
        buildUi();
        refreshTable();
    }

    private void buildUi() {
        setLayout(new BorderLayout(8, 8));
        setDefaultCloseOperation(DISPOSE_ON_CLOSE);

        JPanel header = new JPanel(new BorderLayout(8, 8));
        header.setBorder(BorderFactory.createEmptyBorder(10, 10, 0, 10));
        JPanel state = new JPanel(new FlowLayout(FlowLayout.LEFT, 8, 0));
        toggle.addActionListener(event -> toggleShop());
        state.add(status);
        state.add(toggle);

        JTextField search = new JTextField(24);
        search.setToolTipText("Tìm theo ID hoặc tên trang bị");
        JPanel searchPanel = new JPanel(new FlowLayout(FlowLayout.RIGHT, 6, 0));
        searchPanel.add(new JLabel("Tìm kiếm:"));
        searchPanel.add(search);
        header.add(state, BorderLayout.WEST);
        header.add(searchPanel, BorderLayout.EAST);

        table.setAutoCreateRowSorter(true);
        table.setRowHeight(25);
        table.getColumnModel().getColumn(0).setPreferredWidth(60);
        table.getColumnModel().getColumn(1).setPreferredWidth(260);
        table.getColumnModel().getColumn(2).setPreferredWidth(110);
        table.getColumnModel().getColumn(3).setPreferredWidth(55);
        table.getColumnModel().getColumn(4).setPreferredWidth(430);
        TableRowSorter<DefaultTableModel> sorter = new TableRowSorter<>(model);
        table.setRowSorter(sorter);
        search.getDocument().addDocumentListener(new DocumentListener() {
            private void filter() {
                String text = search.getText().trim();
                sorter.setRowFilter(text.isEmpty() ? null : RowFilter.regexFilter("(?i)" + java.util.regex.Pattern.quote(text)));
            }

            @Override
            public void insertUpdate(DocumentEvent event) {
                filter();
            }

            @Override
            public void removeUpdate(DocumentEvent event) {
                filter();
            }

            @Override
            public void changedUpdate(DocumentEvent event) {
                filter();
            }
        });

        JPanel actions = new JPanel(new FlowLayout(FlowLayout.RIGHT));
        JButton add = new JButton("Thêm trang bị");
        JButton edit = new JButton("Sửa mục đã chọn");
        JButton delete = new JButton("Xóa mục đã chọn");
        JButton refresh = new JButton("Cập nhật danh sách");
        JButton close = new JButton("Đóng");
        add.addActionListener(event -> openEditor(null));
        edit.addActionListener(event -> {
            Itemsellcoin selected = selectedItem();
            if (selected != null) {
                openEditor(selected);
            }
        });
        delete.addActionListener(event -> deleteSelected());
        refresh.addActionListener(event -> refreshTable());
        close.addActionListener(event -> dispose());
        actions.add(add);
        actions.add(edit);
        actions.add(delete);
        actions.add(refresh);
        actions.add(close);

        add(header, BorderLayout.NORTH);
        add(new JScrollPane(table), BorderLayout.CENTER);
        add(actions, BorderLayout.SOUTH);
        setSize(new Dimension(1050, 620));
        setLocationRelativeTo(getOwner());
    }

    private void refreshTable() {
        model.setRowCount(0);
        for (Itemsellcoin item : Itemsellcoin.snapshot()) {
            String name = item.id >= 0 && item.id < ItemTemplate3.item.size()
                    ? ItemTemplate3.item.get(item.id).getName() : "<ID không tồn tại>";
            model.addRow(new Object[]{item.id, name, item.price, item.color, formatOptions(item.op)});
        }
        boolean enabled = Itemsellcoin.isEnabled();
        status.setText(enabled ? "Trạng thái: ĐANG MỞ" : "Trạng thái: ĐANG TẮT");
        toggle.setText(enabled ? "Tắt Shop Coin" : "Bật Shop Coin");
    }

    private void toggleShop() {
        boolean next = !Itemsellcoin.isEnabled();
        int choice = JOptionPane.showConfirmDialog(this,
                (next ? "Bật" : "Tắt") + " Shop Coin ngay bây giờ?",
                "Xác nhận", JOptionPane.YES_NO_OPTION);
        if (choice != JOptionPane.YES_OPTION) {
            return;
        }
        try {
            Itemsellcoin.setEnabled(next);
            refreshTable();
        } catch (Exception exception) {
            showError(exception);
        }
    }

    private Itemsellcoin selectedItem() {
        int selected = table.getSelectedRow();
        if (selected < 0) {
            JOptionPane.showMessageDialog(this, "Hãy chọn một vật phẩm trong danh sách.");
            return null;
        }
        int row = table.convertRowIndexToModel(selected);
        short id = Short.parseShort(model.getValueAt(row, 0).toString());
        Itemsellcoin item = Itemsellcoin.find(id);
        if (item == null) {
            JOptionPane.showMessageDialog(this, "Vật phẩm không còn tồn tại. Hãy cập nhật danh sách.");
        }
        return item;
    }

    private void openEditor(Itemsellcoin current) {
        boolean editing = current != null;
        int maxId = Math.max(0, Math.min(Short.MAX_VALUE, ItemTemplate3.item.size() - 1));
        int currentId = editing ? current.id : 0;
        JSpinner id = new JSpinner(new SpinnerNumberModel(currentId, 0, maxId, 1));
        JSpinner price = new JSpinner(new SpinnerNumberModel(editing ? current.price : 1, 1, Integer.MAX_VALUE, 100));
        JSpinner color = new JSpinner(new SpinnerNumberModel(editing ? (int) current.color : 0,
                Byte.MIN_VALUE, Byte.MAX_VALUE, 1));
        JTextArea options = new JTextArea(editing ? formatOptions(current.op) : "[]", 8, 42);
        options.setLineWrap(true);
        options.setWrapStyleWord(true);
        if (editing) {
            id.setEnabled(false);
        }

        JPanel fields = new JPanel(new GridLayout(4, 2, 8, 8));
        fields.add(new JLabel("ID trang bị:"));
        fields.add(id);
        fields.add(new JLabel("Giá Coin:"));
        fields.add(price);
        fields.add(new JLabel("Màu vật phẩm:"));
        fields.add(color);
        fields.add(new JLabel("Options dạng [[id,value], ...]:"));
        fields.add(new JScrollPane(options));
        fields.setPreferredSize(new Dimension(620, 280));

        int choice = JOptionPane.showConfirmDialog(this, fields,
                editing ? "Sửa vật phẩm Shop Coin" : "Thêm vật phẩm Shop Coin",
                JOptionPane.OK_CANCEL_OPTION, JOptionPane.PLAIN_MESSAGE);
        if (choice != JOptionPane.OK_OPTION) {
            return;
        }
        try {
            short itemId = ((Integer) id.getValue()).shortValue();
            if (itemId >= ItemTemplate3.item.size()) {
                throw new IllegalArgumentException("ID " + itemId + " không tồn tại trong danh mục trang bị.");
            }
            if (!editing && Itemsellcoin.find(itemId) != null) {
                throw new IllegalArgumentException("ID này đã có trong Shop Coin. Hãy dùng chức năng Sửa.");
            }
            List<Option> parsedOptions = parseOptions(options.getText());
            Itemsellcoin.upsert(itemId, (Integer) price.getValue(), ((Integer) color.getValue()).byteValue(), parsedOptions);
            refreshTable();
            JOptionPane.showMessageDialog(this,
                    (editing ? "Đã cập nhật " : "Đã thêm ") + ItemTemplate3.item.get(itemId).getName() + ".");
        } catch (Exception exception) {
            showError(exception);
        }
    }

    private void deleteSelected() {
        Itemsellcoin item = selectedItem();
        if (item == null) {
            return;
        }
        String name = item.id < ItemTemplate3.item.size() ? ItemTemplate3.item.get(item.id).getName() : Short.toString(item.id);
        int choice = JOptionPane.showConfirmDialog(this,
                "Xóa " + name + " khỏi Shop Coin?", "Xác nhận xóa", JOptionPane.YES_NO_OPTION,
                JOptionPane.WARNING_MESSAGE);
        if (choice != JOptionPane.YES_OPTION) {
            return;
        }
        try {
            Itemsellcoin.remove(item.id);
            refreshTable();
        } catch (Exception exception) {
            showError(exception);
        }
    }

    private static List<Option> parseOptions(String text) {
        Object parsed = JSONValue.parse(text.trim());
        if (!(parsed instanceof JSONArray values)) {
            throw new IllegalArgumentException("Options phải là JSON, ví dụ [[7,5000],[37,1]].");
        }
        List<Option> result = new ArrayList<>();
        try {
            for (Object value : values) {
                JSONArray pair = (JSONArray) value;
                if (pair.size() != 2) {
                    throw new IllegalArgumentException();
                }
                result.add(new Option(Byte.parseByte(pair.get(0).toString()),
                        Integer.parseInt(pair.get(1).toString())));
            }
        } catch (Exception exception) {
            throw new IllegalArgumentException("Mỗi option phải có dạng [id,value], ID từ -128 đến 127.");
        }
        return result;
    }

    @SuppressWarnings("unchecked")
    private static String formatOptions(List<Option> options) {
        JSONArray values = new JSONArray();
        for (Option option : options) {
            JSONArray pair = new JSONArray();
            pair.add(option.id);
            pair.add(option.getParam(0));
            values.add(pair);
        }
        return values.toJSONString();
    }

    private void showError(Exception exception) {
        exception.printStackTrace();
        JOptionPane.showMessageDialog(this,
                exception.getMessage() == null ? exception.toString() : exception.getMessage(),
                "Không thực hiện được", JOptionPane.ERROR_MESSAGE);
    }
}
