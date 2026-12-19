'use strict';
const medalSelection=document.querySelector('[data-medal-selection]');
medalSelection?.querySelector('[data-medal-source]').addEventListener('change',()=>medalSelection.requestSubmit());
const medalForm=document.querySelector('[data-medal-edit]');
if (medalForm) {
  const mode=medalForm.querySelector('[data-medal-mode]'), fields=medalForm.querySelector('[data-medal-fields]');
  const chance=medalForm.querySelector('[data-medal-chance]'), quantity=medalForm.querySelector('[data-medal-quantity]');
  const search=medalForm.querySelector('[data-medal-search]');
  const list=medalForm.querySelector('[data-medal-materials]'), count=medalForm.querySelector('[data-medal-count]'), preview=medalForm.querySelector('[data-medal-preview]');
  function updateMedalPreview() {
    const custom=mode.value==='custom', selected=list.querySelectorAll('input:checked').length;
    fields.hidden=!custom; fields.disabled=!custom; chance.setCustomValidity('');
    search.setCustomValidity(custom && selected===0?'Chọn ít nhất một loại nguyên liệu trước khi lưu.':'');
    count.textContent=`${selected} nguyên liệu được chọn. Các mục đã chọn vẫn được giữ khi lọc.`;
    if (!custom) { preview.textContent=mode.value==='off'?'Tắt rơi nguyên liệu từ nguồn này. Các phần thưởng khác vẫn theo game.':'Giữ toàn bộ cơ chế rơi nguyên liệu gốc của nguồn này.';return; }
    if (!/^\d{1,3}(?:\.\d{1,2})?$/.test(chance.value) || Number(chance.value)>100) { chance.setCustomValidity('Nhập tỷ lệ 0–100%, tối đa hai chữ số thập phân.');preview.textContent='Nhập tỷ lệ hợp lệ.';return; }
    preview.textContent=selected===0?'Chọn ít nhất một loại nguyên liệu trước khi lưu.':`${chance.value}% cơ hội cho mỗi lượt hạ đủ điều kiện. Khi trúng, rơi ${quantity.value || '…'} đơn vị của một loại ngẫu nhiên trong ${selected} loại đã chọn.`;
  }
  search.addEventListener('input',event=>{
    const query=event.target.value.trim().toLocaleLowerCase('vi');
    list.querySelectorAll('.medal-material').forEach(row=>{row.hidden=!row.textContent.toLocaleLowerCase('vi').includes(query);});
  });
  medalForm.querySelector('[data-medal-check-visible]').addEventListener('click',()=>{list.querySelectorAll('.medal-material').forEach(row=>{if(!row.hidden)row.querySelector('input').checked=true;});updateMedalPreview();});
  medalForm.querySelector('[data-medal-clear]').addEventListener('click',()=>{list.querySelectorAll('input').forEach(input=>{input.checked=false;});updateMedalPreview();});
  mode.addEventListener('change',updateMedalPreview);chance.addEventListener('input',updateMedalPreview);quantity.addEventListener('input',updateMedalPreview);list.addEventListener('change',updateMedalPreview);
  updateMedalPreview();
}
