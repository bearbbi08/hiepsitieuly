'use strict';
document.querySelectorAll('[data-live-picker]').forEach(picker=>{
  const group=picker.querySelector('[data-live-group]'),search=picker.querySelector('[data-live-search]'),select=picker.querySelector('[data-live-item]'),hint=picker.querySelector('[data-live-hint]');
  const form=picker.closest('form');let timer,controller;
  const preview=()=>{
    const equipment=['3','8','9'].includes(group.value),special=['8','9'].includes(group.value);
    form.querySelectorAll('[data-equipment-only]:not([data-buff-tier-field])').forEach(el=>{el.hidden=!equipment;});
    const qty=form.querySelector('[data-live-quantity]');if(qty)qty.max=equipment?'100':'32000';
    const target=form.querySelector('[data-live-selection]');
    const rank=form.querySelector('[data-buff-rank]'),color=form.querySelector('[data-buff-color]');
    const details=special?` · ${group.value==='9'?'Bậc':'Cấp'} ${rank?.value||0} · ${color?.selectedOptions[0]?.textContent||''}`:'';
    if(target)target.textContent=select.value?`${qty?qty.value:1} × ${select.selectedOptions[0].textContent}${details}${equipment?(form.querySelector('[data-buff-option-mode]')?.value==='custom'?' · Thuộc tính tự chọn':special?' · Chỉ số theo cấp/phẩm chất':' · Thuộc tính gốc của trang bị'):''}`:'Chọn vật phẩm để xem trước.';
  };
  const fetchItems=async()=>{
    if(controller)controller.abort();controller=new AbortController();const chosen=select.selectedOptions[0];
    hint.textContent='Đang tải danh sách…';
    try{
      const address=new URL(picker.dataset.itemsUrl,location.href);address.searchParams.set('group',group.value);address.searchParams.set('q',search.value);
      const r=await fetch(address,{credentials:'same-origin',signal:controller.signal,headers:{Accept:'application/json'}});const data=await r.json();
      if(!r.ok)throw new Error(data.error||'Không tải được danh sách.');
      select.replaceChildren(new Option('— Xổ danh sách để chọn item —',''));
      data.items.forEach(item=>select.add(new Option(`${item.name} · ID ${item.id}`,String(item.id))));
      if(chosen&&chosen.value){if(!Array.from(select.options).some(o=>o.value===chosen.value))select.add(new Option(chosen.textContent,chosen.value));select.value=chosen.value;}
      hint.textContent=`Hiện ${data.items.length}/${data.total} item. Gõ tên hoặc ID để lọc.`;preview();
    }catch(error){if(error.name!=='AbortError')hint.textContent='Không tải được danh sách. Làm mới trang hoặc thử lại.';}
  };
  search.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(fetchItems,250);});
  group.addEventListener('change',()=>{select.value='';search.value='';fetchItems();preview();});
  form.querySelectorAll('[data-buff-special] select').forEach(el=>el.addEventListener('change',preview));
  select.addEventListener('change',preview);form.querySelector('[data-buff-option-mode]')?.addEventListener('change',preview);form.querySelector('[data-live-quantity]')?.addEventListener('input',preview);preview();
});
document.querySelector('[data-live-table-search]')?.addEventListener('input',event=>{const q=event.target.value.trim().toLocaleLowerCase('vi');document.querySelectorAll('[data-live-table] tbody tr').forEach(row=>{row.hidden=!row.textContent.toLocaleLowerCase('vi').includes(q);});});
document.querySelectorAll('form[data-live-submit]').forEach(form=>form.addEventListener('submit',event=>{if(event.defaultPrevented)return;const button=form.querySelector('button[type="submit"],button:not([type])');if(button){button.disabled=true;button.textContent='Đang gửi lệnh…';}}));
