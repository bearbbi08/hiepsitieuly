(() => {
    const field = document.getElementById('shared-auth-url');
    const button = document.getElementById('shared-auth-copy');
    const status = document.getElementById('shared-auth-copy-status');

    field.value = window.location.origin + field.value;
    button.hidden = false;
    button.addEventListener('click', async () => {
        status.hidden = false;
        try {
            await navigator.clipboard.writeText(field.value);
            status.textContent = 'Đã sao chép URL.';
        } catch {
            field.focus();
            field.select();
            status.textContent = 'Đã chọn URL. Nhấn Ctrl+C để sao chép.';
        }
    });
})();
