'use strict';
(() => {
  const form = document.querySelector('[data-giftcode-builder]');
  if (!form) return;
  const holder = form.querySelector('[data-reward-rows]');
  const addButton = form.querySelector('[data-add-reward]');
  const submitButton = form.querySelector('[data-create-giftcode]');
  const status = form.querySelector('[data-builder-status]');
  const summary = form.querySelector('[data-reward-summary]');
  const slotsText = form.querySelector('[data-reward-slots]');
  const states = new WeakMap();
  const format = value => Number(value).toLocaleString('vi-VN');
  let nextIndex = 0;

  function announce(message, error = false) {
    status.textContent = message;
    status.classList.toggle('is-error', error);
  }
  function updateAvailability() {
    const rows = [...holder.querySelectorAll('[data-reward-row]')];
    submitButton.disabled = rows.some(row => states.get(row)?.pending || states.get(row)?.error);
    addButton.disabled = rows.length >= 30;
  }
  function updateSummary() {
    summary.replaceChildren(); let slots = 0;
    const combined = new Map();
    for (const row of holder.querySelectorAll('[data-reward-row]')) {
      const select = row.querySelector('[data-reward-item]');
      if (select.value === '') continue;
      const group = row.querySelector('[data-reward-group]').value;
      const quantity = Number(row.querySelector('[data-reward-quantity]').value);
      if (!Number.isInteger(quantity) || quantity < 1) continue;
      const special = ['8','9'].includes(group);
      const rank = row.querySelector('[data-reward-rank]').value;
      const color = row.querySelector('[data-reward-color]');
      const storageGroup = ['10','11'].includes(group) ? '7' : group;
      const key = storageGroup + ':' + select.value + (special ? ':' + rank + ':' + color.value + ':' + row.querySelector('[data-reward-clazz]').value : '');
      const suffix = special ? ' · Cấp ' + rank + ' · ' + color.selectedOptions[0].textContent : '';
      if (!combined.has(key)) combined.set(key, {name: (select.selectedOptions[0]?.textContent || ('ID ' + select.value)) + suffix, quantity: 0});
      combined.get(key).quantity += quantity;
      if (['3','8','9'].includes(group)) slots += quantity;
    }
    for (const [key, item] of combined) {
      const li = document.createElement('li'); li.textContent = item.name + ' × ' + format(item.quantity); summary.append(li);
      if (['4','7'].includes(key.split(':')[0])) slots++;
    }
    for (const [selector, label] of [['[data-reward-coin]', 'Coin tài khoản'], ['[data-reward-gold]', 'vàng'], ['[data-reward-gems]', 'ngọc']]) {
      const value = Number(form.querySelector(selector).value);
      if (Number.isInteger(value) && value > 0) { const li = document.createElement('li'); li.textContent = format(value) + ' ' + label; summary.append(li); }
    }
    if (!summary.children.length) {
      const li = document.createElement('li'); li.className = 'muted'; li.textContent = 'Chọn vật phẩm hoặc nhập Coin/vàng/ngọc để xem trước.'; summary.append(li);
    }
    slotsText.textContent = slots ? 'Cần ít nhất ' + format(slots) + ' ô hành trang trống. ' + (slots > 100 ? 'Hãy giảm phần thưởng xuống tối đa 100 ô.' : '') : '';
  }
  async function loadItems(row, sequence) {
    const state = states.get(row);
    const select = row.querySelector('[data-reward-item]');
    const hint = row.querySelector('[data-item-hint]');
    const chosen = select.value;
    if (state.controller) state.controller.abort();
    const controller = new AbortController(); state.controller = controller;
    const endpoint = new URL(form.dataset.itemsUrl, document.baseURI);
    endpoint.searchParams.set('group', row.querySelector('[data-reward-group]').value);
    endpoint.searchParams.set('q', row.querySelector('[data-item-search]').value.trim());
    hint.textContent = 'Đang tải danh sách item...'; hint.classList.remove('is-error'); select.disabled = true;
    try {
      const response = await fetch(endpoint, {credentials: 'same-origin', headers: {Accept: 'application/json'}, signal: controller.signal});
      if (sequence !== state.sequence || !row.isConnected) return;
      if (!response.ok) {
        if (response.status === 401) throw new Error('Phiên admin đã hết hạn. Hãy đăng nhập lại.');
        throw new Error('Chưa tải được danh sách item. Gõ lại từ khóa hoặc chọn lại nhóm để thử lại.');
      }
      const data = await response.json();
      if (sequence !== state.sequence || !row.isConnected) return;
      if (!Array.isArray(data.items)) throw new Error('Danh sách trả về chưa hợp lệ. Hãy đăng nhập lại rồi tải lại trang.');
      select.replaceChildren(new Option('— Xổ danh sách để chọn item —', ''));
      for (const item of data.items) select.add(new Option(item.name + ' · ID ' + item.id + (item.level == null ? '' : ' · Cấp ' + item.level), String(item.id)));
      if ([...select.options].some(option => option.value === chosen)) select.value = chosen;
      hint.textContent = data.items.length ? 'Hiện ' + data.items.length + '/' + data.total + ' item. Gõ tên hoặc ID để lọc.' : 'Không tìm thấy item. Hãy đổi từ khóa hoặc nhóm.';
      state.error = false;
    } catch (error) {
      if (sequence !== state.sequence || !row.isConnected || error.name === 'AbortError') return;
      state.error = true; hint.textContent = error.message; hint.classList.add('is-error');
    } finally {
      if (sequence === state.sequence && row.isConnected) {
        state.pending = false; select.disabled = false; updateAvailability(); updateSummary();
      }
    }
  }
  function queueLoad(row, delay = 0) {
    const state = states.get(row);
    clearTimeout(state.timer); if (state.controller) state.controller.abort();
    state.sequence++; state.pending = true; state.error = false;
    const sequence = state.sequence; updateAvailability();
    state.timer = setTimeout(() => loadItems(row, sequence), delay);
  }
  function configureSpecial(row, reset = false) {
    const group = Number(row.querySelector('[data-reward-group]').value);
    const special = group === 8 || group === 9;
    const fields = row.querySelector('[data-special-fields]'); fields.hidden = !special;
    const rank = row.querySelector('[data-reward-rank]');
    const oldRank = reset ? '0' : rank.value;
    rank.replaceChildren();
    for (let i = 0; i <= (group === 9 ? 15 : 9); i++) rank.add(new Option('Cấp ' + i, String(i)));
    rank.value = [...rank.options].some(o => o.value === oldRank) ? oldRank : '0';
    const color = row.querySelector('[data-reward-color]'); const oldColor = reset ? '4' : color.value;
    color.replaceChildren();
    ['Trắng','Xanh lá','Xanh dương','Vàng','Tím', ...(group === 8 ? ['Cam'] : [])].forEach((label,i) => color.add(new Option(label,String(i))));
    color.value = [...color.options].some(o => o.value === oldColor) ? oldColor : '4';
    fields.querySelectorAll('select').forEach(select => { select.disabled = !special; });
    row.querySelector('[data-clazz-field]').hidden = group !== 8;
    row.querySelector('[data-reward-clazz]').disabled = group !== 8;
    row.querySelector('[data-reward-quantity]').max = ['3','8','9'].includes(String(group)) ? '100' : '32000';
  }
  function wireRow(row) {
    const index = nextIndex++;
    states.set(row, {sequence: 0, pending: false, error: false, timer: null, controller: null});
    for (const [selector, field] of [['[data-reward-group]', 'group'], ['[data-reward-item]', 'item_id'], ['[data-reward-quantity]', 'quantity'], ['[data-reward-rank]', 'rank'], ['[data-reward-color]', 'color'], ['[data-reward-clazz]', 'clazz']]) row.querySelector(selector).name = 'rewards[' + index + '][' + field + ']';
    row.querySelector('[data-item-search]').setAttribute('aria-label', 'Tìm vật phẩm dòng ' + (index + 1));
    row.querySelector('[data-reward-item]').setAttribute('aria-label', 'Vật phẩm dòng ' + (index + 1));
    row.querySelector('[data-remove-reward]').setAttribute('aria-label', 'Xóa dòng vật phẩm ' + (index + 1));
    row.querySelector('[data-reward-quantity]').setAttribute('aria-label', 'Số lượng dòng ' + (index + 1));
    row.querySelector('[data-reward-group]').addEventListener('change', () => {
      row.querySelector('[data-item-search]').value = ''; row.querySelector('[data-reward-item]').value = '';
      configureSpecial(row, true);
      queueLoad(row); updateSummary();
    });
    configureSpecial(row);
    row.querySelectorAll('[data-special-fields] select').forEach(select => select.addEventListener('change', updateSummary));
    row.querySelector('[data-item-search]').addEventListener('input', () => queueLoad(row, 250));
    row.querySelector('[data-reward-item]').addEventListener('change', updateSummary);
    row.querySelector('[data-reward-quantity]').addEventListener('input', updateSummary);
    row.querySelector('[data-remove-reward]').addEventListener('click', () => {
      const state = states.get(row); clearTimeout(state.timer); if (state.controller) state.controller.abort();
      row.remove(); updateAvailability(); updateSummary(); announce('Đã xóa dòng vật phẩm.');
    });
  }
  const prototype = holder.querySelector('[data-reward-row]').cloneNode(true);
  holder.querySelectorAll('[data-reward-row]').forEach(wireRow);
  addButton.addEventListener('click', () => {
    if (holder.querySelectorAll('[data-reward-row]').length >= 30) { announce('Mỗi giftcode có tối đa 30 dòng vật phẩm.', true); return; }
    const row = prototype.cloneNode(true);
    row.querySelector('[data-reward-group]').value = '4'; row.querySelector('[data-item-search]').value = '';
    row.querySelector('[data-reward-item]').replaceChildren(new Option('— Đang tải item —', ''));
    row.querySelector('[data-reward-quantity]').value = '1'; row.querySelector('[data-reward-quantity]').max = '32000';
    holder.append(row); wireRow(row); queueLoad(row); row.querySelector('[data-item-search]').focus();
    updateSummary(); announce('Đã thêm dòng. Chọn nhóm, tìm item rồi nhập số lượng.');
  });
  form.querySelectorAll('[data-reward-coin],[data-reward-gold],[data-reward-gems]').forEach(input => input.addEventListener('input', updateSummary));
  form.addEventListener('submit', event => {
    updateAvailability();
    if (submitButton.disabled) { event.preventDefault(); announce('Hãy chờ danh sách item tải xong hoặc sửa lỗi tải trước khi tạo mã.', true); }
  });
  updateAvailability(); updateSummary();
})();
