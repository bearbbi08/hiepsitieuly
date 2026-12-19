'use strict';
document.querySelector('[data-event-choice]')?.addEventListener('change',event=>{
 const address=new URL(event.target.dataset.eventUrl,location.href);address.searchParams.set('event_id',event.target.value);address.hash='event-drops';location.assign(address);
});
const eventDropForm=document.querySelector('[data-event-drop-editor]');
if(eventDropForm){
 const mode=eventDropForm.querySelector('[data-event-drop-mode]'),fields=eventDropForm.querySelector('[data-event-drop-fields]');
 const list=eventDropForm.querySelector('[data-event-drop-items]'),search=eventDropForm.querySelector('[data-event-drop-search]'),suggested=eventDropForm.querySelector('[data-event-drop-suggested]');
 const count=eventDropForm.querySelector('[data-event-drop-count]'),preview=eventDropForm.querySelector('[data-event-drop-preview]');
 const chance=eventDropForm.querySelector('[data-event-drop-chance]'),quantity=eventDropForm.querySelector('[data-event-drop-quantity]');
 function update(){
  const custom=mode.value==='custom',selected=list.querySelectorAll('input:checked').length;fields.hidden=fields.disabled=!custom;
  const query=search.value.trim().toLocaleLowerCase('vi');list.querySelectorAll('[data-recommended]').forEach(row=>{row.hidden=(suggested.checked&&row.dataset.recommended!=='1'&&!row.querySelector('input').checked)||!row.textContent.toLocaleLowerCase('vi').includes(query);});
  count.textContent=`${selected} loại được chọn. Tối đa 100 loại. Các lựa chọn được giữ khi lọc.`;
  search.setCustomValidity(custom&&(selected===0||selected>100)?'Chọn từ 1 đến 100 loại vật phẩm.':'');chance.setCustomValidity('');
  if(!custom){preview.textContent=mode.value==='off'?'Tắt phần rơi sự kiện từ quái thường. Các cơ chế khác vẫn theo game.':'Dùng cơ chế rơi từ quái của source cho sự kiện đã chọn.';return;}
  if(!/^\d{1,3}(?:\.\d{1,2})?$/.test(chance.value)||Number(chance.value)>100){chance.setCustomValidity('Nhập tỷ lệ 0–100%, tối đa hai số thập phân.');preview.textContent='Nhập tỷ lệ rơi hợp lệ.';return;}
  preview.textContent=selected?`${chance.value}% cho mỗi lượt hạ đủ điều kiện; nếu trúng, rơi ${quantity.value||'…'} đơn vị của một loại ngẫu nhiên trong ${selected} loại đã chọn.`:'Chọn ít nhất một loại vật phẩm để lưu Tùy chỉnh.';
 }
 eventDropForm.querySelector('[data-event-drop-recommend]').addEventListener('click',()=>{list.querySelectorAll('[data-recommended="1"] input').forEach(input=>input.checked=true);update();});
 eventDropForm.querySelector('[data-event-drop-clear]').addEventListener('click',()=>{list.querySelectorAll('input').forEach(input=>input.checked=false);update();});
 [mode,suggested,list].forEach(el=>el.addEventListener('change',update));[search,chance,quantity].forEach(el=>el.addEventListener('input',update));update();
}
