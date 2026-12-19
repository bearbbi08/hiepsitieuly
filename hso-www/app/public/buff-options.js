'use strict';
document.querySelectorAll('[data-buff-options]').forEach(editor => {
  const form=editor.closest('form'), mode=editor.querySelector('[data-buff-option-mode]');
  const fields=editor.querySelector('[data-buff-option-fields]'), rows=editor.querySelector('[data-buff-option-rows]');
  const add=editor.querySelector('[data-buff-option-add]'), template=editor.querySelector('[data-buff-option-template]');
  const summary=editor.querySelector('[data-buff-option-summary]'), count=editor.querySelector('[data-buff-option-count]');
  const group=form.querySelector('[data-live-group]'), ready=editor.dataset.buffOptionsReady==='1';
  function update() {
    const equipment=['3','8','9'].includes(group.value);
    const special=['8','9'].includes(group.value);
    mode.querySelector('option[value=template]').textContent=special?'Tạo thuộc tính theo cấp và phẩm chất':'Giữ thuộc tính gốc của trang bị';
    mode.disabled=!equipment;
    if (!ready) mode.value='template';
    const custom=equipment && ready && mode.value==='custom';
    fields.hidden=!custom; fields.disabled=!custom;
    const list=Array.from(rows.querySelectorAll('[data-buff-option-row]')), seen=new Map(), selected=[];
    list.forEach(row => {
      const id=row.querySelector('[data-buff-option-id]'), value=row.querySelector('[data-buff-option-value]');
      id.setCustomValidity(''); value.setCustomValidity('');
      if (id.value!=='') {
        if (seen.has(id.value)) {
          id.setCustomValidity('Thuộc tính này đã được chọn ở dòng khác.');
          seen.get(id.value).setCustomValidity('Thuộc tính này đã được chọn ở dòng khác.');
        } else seen.set(id.value,id);
        selected.push(`${id.selectedOptions[0].textContent}: ${value.value===''?'chưa nhập':value.value}`);
      }
      if (value.value!=='' && (!/^(0|[1-9][0-9]{0,6})$/.test(value.value) || Number(value.value)>1000000)) value.setCustomValidity('Nhập số nguyên từ 0 đến 1.000.000, không có dấu phân cách.');
      row.querySelector('[data-buff-option-remove]').disabled=list.length<=1;
    });
    add.disabled=list.length>=64;
    count.textContent=`${list.length}/64 dòng thuộc tính. Mỗi thuộc tính chỉ chọn một lần.`;
    summary.textContent=!custom?(special?'Tạo chỉ số theo cấp và phẩm chất đã chọn bằng công thức game.':'Giữ thuộc tính gốc theo ID trang bị đã chọn.'):selected.length?`Sẽ cấp các thuộc tính: ${selected.join(' · ')}`:'Chọn thuộc tính trong danh sách và nhập giá trị cho từng dòng.';
  }
  add.addEventListener('click',()=>{
    if (rows.querySelectorAll('[data-buff-option-row]').length>=64) return;
    const next=template.content.cloneNode(true); rows.append(next); update();
    rows.lastElementChild.querySelector('select').focus();
  });
  rows.addEventListener('click',event=>{
    const remove=event.target.closest('[data-buff-option-remove]');
    if (!remove || rows.querySelectorAll('[data-buff-option-row]').length<=1) return;
    const row=remove.closest('[data-buff-option-row]'), next=row.nextElementSibling || row.previousElementSibling;
    row.remove(); update(); next?.querySelector('select').focus();
  });
  rows.addEventListener('input',update); rows.addEventListener('change',update);
  mode.addEventListener('change',update); group.addEventListener('change',update); update();
});
