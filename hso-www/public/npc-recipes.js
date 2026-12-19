'use strict';
document.querySelectorAll('[data-quest-editor]').forEach(form=>{
 const objective=form.querySelector('[data-quest-objective]'),kill=form.querySelector('[data-quest-kill]');
 const rows=form.querySelector('[data-requirement-rows]'),template=form.querySelector('[data-requirement-template]');
 const message=form.querySelector('[data-requirement-message]'),add=form.querySelector('[data-requirement-add]');
 const rewardToggle=form.querySelector('[data-quest-item-toggle]');
 function updateType(){
  kill.hidden=kill.disabled=objective.value!=='kill';
  if(['craft','event'].includes(objective.value)){rewardToggle.checked=true;rewardToggle.dispatchEvent(new Event('change'));}
 }
 function init(row,seed){
  const group=row.querySelector('[data-requirement-group]'),search=row.querySelector('[data-requirement-search]');
  const item=row.querySelector('[data-requirement-item]'),hint=row.querySelector('[data-requirement-hint]');let timer,controller;
  async function load(){
   controller?.abort();controller=new AbortController();const selected=item.selectedOptions[0];hint.textContent='Đang tải nguyên liệu…';
   try{
    const address=new URL(row.dataset.itemsUrl,location.href);address.searchParams.set('group',group.value);address.searchParams.set('q',search.value);
    const response=await fetch(address,{credentials:'same-origin',headers:{Accept:'application/json'},signal:controller.signal});const data=await response.json();
    if(!response.ok)throw new Error(data.error||'Không tải được danh mục.');
    item.replaceChildren(new Option('— Chọn nguyên liệu —',''));
    data.items.forEach(entry=>item.add(new Option(`${entry.name} · ID ${entry.id}`,String(entry.id))));
    if(selected?.value){if(!Array.from(item.options).some(o=>o.value===selected.value))item.add(new Option(selected.textContent,selected.value));item.value=selected.value;}
    hint.textContent=`Hiện ${data.items.length}/${data.total} vật phẩm. Gõ tên hoặc ID để lọc.`;
   }catch(error){if(error.name!=='AbortError')hint.textContent='Chưa tải được danh mục. Thử tìm lại hoặc tải lại trang.';}
  }
  group.addEventListener('change',()=>{item.replaceChildren(new Option('— Chọn nguyên liệu —',''));search.value='';clearTimeout(timer);load();});
  search.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(load,250);});
  row.querySelector('[data-requirement-remove]').addEventListener('click',()=>{clearTimeout(timer);controller?.abort();row.remove();message.textContent='';add.disabled=false;});
  if(seed){group.value=String(seed.group);item.replaceChildren(new Option(`${seed.name||'Vật phẩm'} · ID ${seed.id}`,String(seed.id),true,true));row.querySelector('[name="required_qty[]"]').value=seed.quantity;row.querySelector('[name="required_consume[]"]').value=seed.consume?'1':'0';load();}
 }
 function append(seed){if(rows.children.length>=20){message.textContent='Tối đa 20 loại nguyên liệu. Gộp số lượng nếu trùng vật phẩm.';return;}const fragment=template.content.cloneNode(true),row=fragment.querySelector('[data-requirement-picker]');rows.append(fragment);init(row,seed);add.disabled=rows.children.length>=20;}
 rows.querySelectorAll('[data-requirement-picker]').forEach(row=>init(row));
 add.addEventListener('click',()=>{append();message.textContent='';});
 objective.addEventListener('change',updateType);updateType();add.disabled=rows.children.length>=20;
 const presetSelect=form.querySelector('[data-recipe-preset]'),presets=JSON.parse(form.querySelector('[data-recipe-presets]')?.textContent||'[]');
 form.querySelector('[data-recipe-apply]')?.addEventListener('click',()=>{
  const preset=presets[Number(presetSelect.value)];if(presetSelect.value===''||!preset){message.textContent='Chọn mẫu công thức trước.';return;}
  rows.querySelectorAll('[data-requirement-remove]').forEach(button=>button.click());preset.required_items.forEach(append);
  objective.value=preset.event_flow?'event':preset.objective;updateType();if(preset.event_flow)form.elements.namedItem('craft_minutes').value=Math.ceil((preset.craft_seconds||300)/60);form.elements.namedItem('cost_gold').value=preset.cost_gold;form.elements.namedItem('cost_gems').value=preset.cost_gems;
  const reward=form.querySelector('[data-live-picker]');reward.querySelector('[data-live-group]').value=String(preset.item_group);reward.querySelector('[data-live-search]').value='';
  const item=reward.querySelector('[data-live-item]');item.replaceChildren(new Option(`${preset.item_name} · ID ${preset.item_id}`,String(preset.item_id),true,true));item.dispatchEvent(new Event('change'));reward.querySelector('[data-live-search]').dispatchEvent(new Event('input'));
  form.elements.namedItem('item_qty').value=preset.item_qty;if(!form.elements.namedItem('quest_title').value.trim())form.elements.namedItem('quest_title').value='Nấu '+preset.item_name;
  message.textContent='Đã điền nguyên liệu, phí và thành phẩm. Chọn quà đổi, kiểm tra thời gian và NPC rồi lưu.';form.dispatchEvent(new Event('change'));
 });
 form.addEventListener('submit',event=>{
  if(objective.value!=='kill'&&!rows.children.length){event.preventDefault();message.textContent='Thêm ít nhất một nguyên liệu trước khi lưu nhiệm vụ.';add.focus();}
 },true);
});
