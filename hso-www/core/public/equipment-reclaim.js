'use strict';
document.querySelectorAll('[data-reclaim-form]').forEach(form=>{
  const boxes=Array.from(form.querySelectorAll('input[name="items[]"]:not(:disabled)'));
  const counter=form.querySelector('[data-reclaim-count]');
  function update(){const selected=boxes.filter(b=>b.checked);counter.textContent=`Đã chọn ${selected.length}/100 món.`;boxes.forEach(b=>b.setCustomValidity(selected.length>100?'Mỗi lệnh tối đa 100 trang bị.':''));}
  form.querySelector('[data-reclaim-select-invalid]').addEventListener('click',()=>{boxes.forEach(b=>b.checked=['over','invalid'].includes(b.closest('tr').dataset.reclaimStatus));update();});
  boxes.forEach(b=>b.addEventListener('change',update));update();
});
