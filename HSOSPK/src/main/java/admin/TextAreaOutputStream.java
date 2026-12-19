package admin;

import javax.swing.JTextArea;
import javax.swing.SwingUtilities;
import java.io.IOException;
import java.io.OutputStream;
import java.nio.charset.StandardCharsets;

final class TextAreaOutputStream extends OutputStream {

    private final JTextArea textArea;
    private final OutputStream original;
    private final StringBuilder buffer = new StringBuilder();

    TextAreaOutputStream(JTextArea textArea, OutputStream original) {
        this.textArea = textArea;
        this.original = original;
    }

    @Override
    public synchronized void write(int value) throws IOException {
        original.write(value);
        if (value == '\n') {
            flushBuffer();
        } else if (value != '\r') {
            buffer.append((char) value);
        }
    }

    @Override
    public synchronized void write(byte[] bytes, int offset, int length) throws IOException {
        original.write(bytes, offset, length);
        String text = new String(bytes, offset, length, StandardCharsets.UTF_8);
        for (int i = 0; i < text.length(); i++) {
            char value = text.charAt(i);
            if (value == '\n') {
                flushBuffer();
            } else if (value != '\r') {
                buffer.append(value);
            }
        }
    }

    private void flushBuffer() {
        String line = buffer.append('\n').toString();
        buffer.setLength(0);
        SwingUtilities.invokeLater(() -> {
            textArea.append(line);
            int maxLength = 200_000;
            if (textArea.getDocument().getLength() > maxLength) {
                textArea.replaceRange("", 0, textArea.getDocument().getLength() - maxLength);
            }
            textArea.setCaretPosition(textArea.getDocument().getLength());
        });
    }
}
