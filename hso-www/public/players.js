'use strict';

for (const form of document.querySelectorAll('[data-player-progress]')) {
    form.addEventListener('submit', event => {
        if (event.submitter?.value === 'reset_progress' && !window.confirm('Reset cấp nhân vật về Lv.1 và EXP về 0?')) {
            event.preventDefault();
        }
    });
}

function showMissingIcon(image) {
    const fallback = image.nextElementSibling;
    image.hidden = true;
    fallback.hidden = false;
}

for (const image of document.querySelectorAll('[data-player-icon]')) {
    image.addEventListener('error', () => showMissingIcon(image));
    if (image.complete && !image.naturalWidth) showMissingIcon(image);
}

const playerDialog = document.querySelector('[data-player-dialog]');
if (playerDialog) initializePlayerDialog(playerDialog);

function initializePlayerDialog(dialog) {
    const form = dialog.querySelector('[data-player-item-form]');
    const title = dialog.querySelector('[data-player-title]');
    const preview = dialog.querySelector('[data-player-preview]');
    const source = new URL(dialog.dataset.source, window.location.href);
    const storage = dialog.dataset.storageName;
    let current = null;

    function displayItem(panel, item) {
        panel.hidden = !item;
        if (!item) return;
        const image = panel.querySelector('[data-detail-icon]');
        const fallback = image.nextElementSibling;
        fallback.textContent = item.id;
        if (Number.isInteger(item.icon)) {
            const optionUrl = new URL(source);
            optionUrl.searchParams.set('icon', item.icon);
            image.onerror = () => showMissingIcon(image);
            fallback.hidden = true;
            image.hidden = false;
            image.src = optionUrl;
        } else {
            image.onerror = null;
            image.removeAttribute('src');
            showMissingIcon(image);
        }
        panel.querySelector('[data-detail-name]').textContent = item.name;
        const groups = {
            equipment: 'Trang bị', star: 'Đồ Tinh Tú', 'legacy-star': 'Đồ Tinh Tú',
            medal: 'Mề đay', consumable: 'Vật phẩm sử dụng', material: 'Nguyên liệu',
            'medal-material': 'Nguyên liệu mề đay', unknown: 'Mẫu vật phẩm chưa có'
        };
        const details = ['ID ' + item.id, groups[item.kind] ?? 'Vật phẩm'];
        if (item.quantity && item.group !== 3) details.push('Số lượng ' + item.quantity);
        if (item.group === 3 && item.known) details.push('Cấp yêu cầu ' + item.level);
        if (item.locked) details.push('Đã khóa');
        if (item.expired) details.push('Hết hạn');
        panel.querySelector('[data-detail-meta]').textContent = details.join(' · ');
    }

    for (const button of dialog.querySelectorAll('[data-player-close]')) {
        button.addEventListener('click', () => dialog.close());
    }
    for (const button of document.querySelectorAll('[data-player-item]')) {
        button.addEventListener('click', () => {
            current = JSON.parse(button.dataset.playerItem);
            title.textContent = 'Vật phẩm trong ' + storage.toLocaleLowerCase('vi');
            displayItem(preview, current);
            if (form) setUpForm();
            dialog.showModal();
        });
    }
    if (!form) return;

    const operation = form.querySelector('[data-player-operation]');
    const operationField = form.querySelector('[data-player-operation-field]');
    const note = form.querySelector('[data-player-operation-note]');
    const selectFields = form.querySelector('[data-player-select]');
    const editFields = form.querySelector('[data-player-edit]');
    const catalog = form.querySelector('[data-player-catalog]');
    const search = form.querySelector('[data-player-item-search]');
    const picker = form.querySelector('[data-player-template]');
    const templatePreview = form.querySelector('[data-player-template-preview]');
    const status = form.querySelector('[data-player-catalog-status]');
    const save = form.querySelector('[data-player-save]');
    const cached = new Map();
    let items = [];
    let request = 0;

    document.querySelector('[data-player-add]').addEventListener('click', () => {
        current = null;
        title.textContent = 'Thêm vào ' + storage.toLocaleLowerCase('vi');
        displayItem(preview, null);
        setUpForm();
        dialog.showModal();
    });

    function setUpForm() {
        form.reset();
        form.elements.namedItem('slot_group').value = current?.group ?? '';
        form.elements.namedItem('slot').value = current?.slot ?? '';
        form.elements.namedItem('revision').value = current?.revision ?? '';
        for (const option of operation.options) {
            option.disabled = current ? option.value === 'add'
                || (option.value === 'edit' && !current.known)
                || (option.value === 'reset_item' && (current.group !== 3 || !current.known))
                : option.value !== 'add';
        }
        operationField.hidden = !current;
        operation.value = current ? (current.known ? 'edit' : 'replace') : 'add';
        if (current) {
            if (current.group !== 3) catalog.value = String(current.group);
            else if (['star', 'legacy-star'].includes(current.kind)) catalog.value = '8';
            else if (current.kind === 'medal') catalog.value = '9';
        }
        updateOperation();
    }

    function enableField(field, enabled) {
        field.hidden = !enabled;
        const input = field.querySelector('input, select');
        input.disabled = !enabled;
        return input;
    }

    function itemFields(area, item, editing) {
        const attribute = editing ? 'data-edit-field' : 'data-template-field';
        const equipment = item?.group === 3;
        const star = item?.kind === 'star';
        const medal = item?.kind === 'medal';
        const rank = equipment && (star || medal);
        const input = (key, show) => enableField(area.querySelector('[' + attribute + '="' + key + '"]'), show);
        input('quantity', Boolean(item) && !equipment).value = editing ? item?.quantity ?? 1 : 1;
        input('tier', equipment && !medal).value = editing ? item?.tier ?? 0 : 0;
        const rankInput = input('rank', rank);
        rankInput.max = star ? '9' : '15';
        rankInput.value = editing ? item?.rank ?? 0 : 0;
        area.querySelector('[data-rank-label]').textContent = star ? 'Cấp Tinh Tú (0–9)' : 'Cấp mề đay (0–15)';
        input('locked', equipment).checked = editing && Boolean(item?.locked);
        if (editing) {
            input('item_level', equipment && !rank).value = item?.level ?? 0;
            area.querySelector('[data-player-rank-note]').hidden = !rank;
        } else {
            const color = input('color', rank);
            color.options[5].disabled = medal;
            color.value = String(Math.min(item?.color ?? 0, medal ? 4 : 5));
        }
    }

    function updateOperation() {
        const mode = operation.value;
        const selecting = mode === 'add' || mode === 'replace';
        selectFields.hidden = selectFields.disabled = !selecting;
        editFields.hidden = editFields.disabled = mode !== 'edit';
        if (mode === 'edit') itemFields(editFields, current, true);
        const notes = {
            add: 'Vật phẩm trùng ID sẽ cộng vào chồng hiện có.',
            replace: 'Vật phẩm mới sẽ thay cho món đang chọn.',
            reset_item: 'Cấp về mặc định theo mẫu game và cường hóa về +0.',
            delete: 'Món đang chọn sẽ bị xóa khỏi kho.'
        };
        note.textContent = notes[mode] ?? '';
        note.hidden = !notes[mode];
        const labels = {add: 'Thêm vật phẩm', edit: 'Lưu thay đổi', replace: 'Thay vật phẩm', reset_item: 'Reset cấp', delete: 'Xóa vật phẩm'};
        save.textContent = labels[mode];
        save.disabled = selecting;
        if (selecting) loadCatalog();
    }

    async function loadCatalog() {
        const group = catalog.value;
        const version = ++request;
        items = [];
        search.value = '';
        picker.value = '';
        renderCatalog();
        status.textContent = 'Đang lấy danh mục từ game…';
        if (!cached.has(group)) {
            const catalogUrl = new URL(source);
            catalogUrl.searchParams.set('group', group);
            const promise = fetch(catalogUrl, {headers: {'Accept': 'application/json'}}).then(async response => {
                if (response.status === 401) throw new Error('Phiên admin hết hạn. Hãy đăng nhập lại.');
                const payload = await response.json();
                if (!response.ok) throw new Error(payload.error ?? 'Chưa tải được danh mục.');
                return payload.items;
            });
            cached.set(group, promise);
        }
        const promise = cached.get(group);
        try {
            const list = await promise;
            if (version !== request) return;
            items = list;
            renderCatalog();
        } catch (error) {
            if (cached.get(group) === promise) cached.delete(group);
            if (version === request) status.textContent = error instanceof Error ? error.message : 'Chưa tải được danh mục.';
        }
    }

    function normalize(text) {
        return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('vi').replace(/đ/g, 'd');
    }

    function renderCatalog() {
        const term = normalize(search.value.trim());
        const prior = picker.value;
        const matches = items.filter(item => normalize(item.name).includes(term) || String(item.id) === term);
        const options = [new Option('Chọn vật phẩm', '')];
        for (const item of matches.slice(0, 80)) {
            options.push(new Option(item.name + ' · ID ' + item.id, item.group + ':' + item.id));
        }
        picker.replaceChildren(...options);
        if (options.some(option => option.value === prior)) picker.value = prior;
        status.textContent = matches.length > 80
            ? 'Hiển thị 80 / ' + matches.length + ' vật phẩm. Gõ thêm để lọc.'
            : (matches.length ? matches.length + ' vật phẩm' : 'Không tìm thấy vật phẩm.');
        selectedTemplate();
    }

    function selectedTemplate() {
        const item = items.find(row => row.group + ':' + row.id === picker.value);
        itemFields(selectFields, item, false);
        displayItem(templatePreview, item);
        if (operation.value === 'add' || operation.value === 'replace') save.disabled = !item;
    }

    operation.addEventListener('change', updateOperation);
    catalog.addEventListener('change', loadCatalog);
    search.addEventListener('input', renderCatalog);
    picker.addEventListener('change', selectedTemplate);
    form.addEventListener('submit', event => {
        const messages = {
            delete: 'Xóa ' + current?.name + ' khỏi ' + storage.toLocaleLowerCase('vi') + '?',
            reset_item: 'Reset cấp của ' + current?.name + '?',
            replace: 'Thay vật phẩm ' + current?.name + '?'
        };
        if (messages[operation.value] && !window.confirm(messages[operation.value])) event.preventDefault();
    });
}
