(() => {
 "use strict";

 function displayValue(value, percent) {
  return percent ? (value / 100).toFixed(2) : String(value);
 }

 document.querySelectorAll('[data-options]').forEach(section => {
  const list = section.querySelector('[data-options-list]');
  const template = section.querySelector('[data-option-template]');
  const add = section.querySelector('[data-option-add]');
  const catalogue = new Map([...template.content.querySelectorAll('[data-percent]')]
   .map(option => [option.value, option]));
  const rows = () => [...list.querySelectorAll('[data-option-row]')];
  const usedIds = () => new Set(rows().map(row => row.querySelector('[data-option-id]').value));

  function updateRows() {
   const current = rows();
   const used = usedIds();
   add.disabled = current.length >= 64;
   section.querySelector('[data-options-count]').textContent = current.length + '/64 thuộc tính';
   current.forEach(row => {
    const select = row.querySelector('[data-option-id]');
    const option = select.selectedOptions[0];
    const hasAttribute = select.value !== '';
    const percent = option?.dataset.percent === '1';
    const unit = row.querySelector('[data-option-unit]');
    unit.hidden = !hasAttribute;
    unit.dataset.kind = percent ? 'percent' : 'integer';
    unit.textContent = percent ? 'Phần trăm (%)' : 'Số nguyên';
    row.querySelector('[data-option-current]').textContent = option?.dataset.original || 'Chưa có';
    const value = row.querySelector('[data-option-value]');
    value.min = percent ? 0 : (option?.dataset.min ?? 0);
    value.max = displayValue(Number(option?.dataset.max ?? 2000000000), percent);
    value.step = percent ? '0.01' : '1';
    value.inputMode = percent ? 'decimal' : 'numeric';
    value.required = hasAttribute;
    value.placeholder = hasAttribute ? (percent ? 'Ví dụ 12,50' : 'Ví dụ 250') : '';

    const cap = row.querySelector('[data-option-max]');
    if (cap) {
     cap.step = value.step;
     cap.max = value.max;
     cap.inputMode = value.inputMode;
     cap.required = hasAttribute;
     row.querySelector('[data-cap-unit]').textContent = percent ? '(%)' : '(số nguyên)';
    }
    for (const item of select.options) {
     item.disabled = item.value !== '' && item.value !== select.value && used.has(item.value);
    }
   });
  }

  function appendRow(id = '', value = '') {
   const row = template.content.firstElementChild.cloneNode(true);
   row.querySelector('[data-option-id]').value = id;
   row.querySelector('[data-option-value]').value = value;
   list.append(row);
   return row;
  }

  add.addEventListener('click', () => {
   if (rows().length >= 64) return;
   const row = appendRow();
   updateRows();
   row.querySelector('select').focus();
  });
  list.addEventListener('click', event => {
   const button = event.target.closest('[data-option-remove]');
   if (!button) return;
   button.closest('[data-option-row]').remove();
   updateRows();
  });
  list.addEventListener('change', event => {
   if (!event.target.matches('[data-option-id]')) return;
   const row = event.target.closest('[data-option-row]');
   row.querySelector('[data-option-value]').value = '';
   const cap = row.querySelector('[data-option-max]');
   if (cap) cap.value = '0';
   updateRows();
  });
  updateRows();

  const source = section.querySelector('[data-option-import]');
  if (!source) return;
  source.hidden = false;
  const owned = JSON.parse(source.dataset.owned);
  const query = source.querySelector('[data-source-query]');
  const search = source.querySelector('[data-source-search]');
  const items = source.querySelector('[data-source-item]');
  const options = source.querySelector('[data-source-attributes]');
  const copy = source.querySelector('[data-source-add]');
  const status = source.querySelector('[data-source-status]');
  let available = new Map();

  function setSources(templates) {
   available = new Map();
   items.replaceChildren(new Option('Chọn nguồn', ''));
   const groups = [['Món của nhân vật', owned], ['Mẫu vật phẩm', templates]];
   for (const [label, group] of groups) {
    if (group.length === 0) continue;
    const section = document.createElement('optgroup');
    section.label = label;
    for (const item of group) {
     const key = String(available.size);
     available.set(key, item);
     section.append(new Option(item.name + ' · ID ' + item.id + (item.location ? ' · ' + item.location : ''), key));
    }
    items.append(section);
   }
   if (templates.length === 1) items.value = String(owned.length);
   showAttributes();
  }

  function showAttributes() {
   options.replaceChildren();
   copy.disabled = true;
   const item = available.get(items.value);
   options.hidden = !item;
   if (!item) return;
   const used = usedIds();
   const shown = new Set();
   for (const [id, value] of item.options) {
    const option = catalogue.get(String(id));
    if (!option || shown.has(id) || !Number.isSafeInteger(value)
      || value < Number(option.dataset.min) || value > Number(option.dataset.max)) continue;
    const label = document.createElement('label');
    label.className = 'asset-source-choice';
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.value = String(id);
    checkbox.dataset.copyValue = displayValue(value, option.dataset.percent === '1');
    checkbox.disabled = used.has(String(id));
    const text = document.createElement('span');
    const unit = option.dataset.percent === '1' ? '%' : ' (số nguyên)';
    text.textContent = option.textContent + ' · ' + checkbox.dataset.copyValue + unit + (checkbox.disabled ? ' · Đã có' : '');
    label.append(checkbox, text);
    options.append(label);
    shown.add(id);
   }
   if (!shown.size) {
    const empty = document.createElement('p');
    empty.className = 'muted';
    empty.textContent = 'Nguồn này chưa có thuộc tính phù hợp với trình chỉnh.';
    options.append(empty);
   }
  }

  items.addEventListener('change', () => {
   status.textContent = '';
   showAttributes();
  });
  options.addEventListener('change', () => {
   copy.disabled = !options.querySelector('input:checked');
  });
  copy.addEventListener('click', () => {
   const used = usedIds();
   let free = 64 - rows().length;
   let added = 0;
   let last;
   for (const checkbox of options.querySelectorAll('input:checked:not(:disabled)')) {
    if (free <= 0 || used.has(checkbox.value)) continue;
    last = appendRow(checkbox.value, checkbox.dataset.copyValue);
    used.add(checkbox.value);
    free--;
    added++;
   }
   updateRows();
   showAttributes();
   status.textContent = added ? 'Đã thêm ' + added + ' thuộc tính vào biểu mẫu. Kiểm tra rồi bấm Lưu.'
    : 'Kiểm tra các dòng đã có và giới hạn 64 thuộc tính.';
   last?.querySelector('[data-option-value]').focus();
  });
  search.addEventListener('click', async () => {
   search.disabled = true;
   status.textContent = 'Đang tìm mẫu…';
   try {
    const url = new URL(source.dataset.url, window.location.href);
    url.searchParams.set('q', query.value.trim());
    const result = await fetch(url, {headers: {'Accept': 'application/json'}});
    if (!result.ok) throw new Error('search failed');
    const {items: templates} = await result.json();
    setSources(templates);
    status.textContent = templates.length ? 'Tìm thấy ' + templates.length + ' mẫu. Chọn nguồn để xem thuộc tính.'
     : 'Chưa tìm thấy mẫu có thuộc tính với tên hoặc ID này.';
   } catch {
    status.textContent = 'Chưa tìm được mẫu. Kiểm tra phiên admin rồi thử lại.';
   } finally {
    search.disabled = false;
   }
  });
  query.addEventListener('keydown', event => {
   if (event.key === 'Enter') {
    event.preventDefault();
    search.click();
   }
  });
  setSources([]);
 });
})();
