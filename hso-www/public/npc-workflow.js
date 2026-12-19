'use strict';
document.querySelectorAll('[data-quest-editor]').forEach(form=>{
 const objective=form.querySelector('[data-quest-objective]'),timer=form.querySelector('[data-quest-cook-time]'),exchange=form.querySelector('[data-event-exchange]');
 const reward=form.querySelector('[data-quest-item-toggle]'),exchangeToggle=form.querySelector('[data-exchange-toggle]'),exchangeFields=form.querySelector('[data-exchange-fields]');
 function update(){
  const event=objective.value==='event',craft=event||objective.value==='craft';timer.hidden=timer.disabled=!event;exchange.hidden=exchange.disabled=!event;
  reward.required=craft;if(craft&&!reward.checked){reward.checked=true;reward.dispatchEvent(new Event('change'));}
  exchangeFields.hidden=exchangeFields.disabled=!event||!exchangeToggle.checked;
  form.querySelector('[data-product-heading]').textContent=event?'Thành phẩm sau chế biến':'Vật phẩm thưởng';
  form.querySelector('[data-product-label]').textContent=event?'Thành phẩm nhận sau khi chế biến':'Thêm phần thưởng vật phẩm';
  form.querySelector('[data-product-legend]').textContent=event?'Thành phẩm của một mẻ':'Vật phẩm thưởng';
  form.querySelector('[data-quest-reward-heading]').textContent=event?'Quà khi đổi thành phẩm':'Thưởng khi hoàn thành';
  const preview=form.querySelector('[data-npc-workflow-preview]');preview.textContent=event?`Nhận nhiệm vụ → góp nguyên liệu nhiều lần → đủ thì tự chế biến ${form.elements.namedItem('craft_minutes').value||'…'} phút → nhận thành phẩm → đổi quà. Mẻ tiếp tục khi thoát game; mỗi bước chỉ xử lý một lần.`:'Nhận nhiệm vụ → hoàn thành điều kiện → nhận thưởng. Nhiệm vụ này giữ cơ chế hoàn tất thông thường.';
 }
 const tabs=Array.from(form.querySelectorAll('[data-quest-tab]')),sections=Array.from(form.querySelectorAll('[data-quest-section]'));form.querySelector('[data-quest-tabs]').setAttribute('role','tablist');
 function show(key){tabs.forEach(tab=>{const active=tab.dataset.questTab===key;tab.setAttribute('role','tab');tab.id='npc-tab-'+tab.dataset.questTab;tab.setAttribute('aria-controls','npc-section-'+tab.dataset.questTab);tab.setAttribute('aria-selected',String(active));tab.tabIndex=active?0:-1;});sections.forEach(section=>{section.hidden=section.dataset.questSection!==key;section.id='npc-section-'+section.dataset.questSection;section.setAttribute('role','tabpanel');section.setAttribute('aria-labelledby','npc-tab-'+section.dataset.questSection);});}
 tabs.forEach((tab,index)=>{tab.addEventListener('click',()=>show(tab.dataset.questTab));tab.addEventListener('keydown',event=>{let next;if(event.key==='ArrowRight')next=(index+1)%tabs.length;else if(event.key==='ArrowLeft')next=(index+tabs.length-1)%tabs.length;else if(event.key==='Home')next=0;else if(event.key==='End')next=tabs.length-1;else return;event.preventDefault();show(tabs[next].dataset.questTab);tabs[next].focus();});});let showingInvalid=false;form.addEventListener('invalid',event=>{if(showingInvalid)return;const section=event.target.closest('[data-quest-section]');if(section){show(section.dataset.questSection);showingInvalid=true;setTimeout(()=>{showingInvalid=false;},0);}},true);show('info');
 form.addEventListener('change',update);form.addEventListener('input',update);update();
 const picker=form.querySelector('[data-exchange-picker]');if(!picker)return;
 const special=picker.parentElement.querySelector('[data-exchange-special]'),rank=form.querySelector('[data-exchange-rank]'),color=form.querySelector('[data-exchange-color]'),quantity=form.elements.namedItem('exchange_qty');
 const group=picker.querySelector('[data-exchange-group]'),search=picker.querySelector('[data-exchange-search]'),item=picker.querySelector('[data-exchange-item]'),hint=picker.querySelector('[data-exchange-hint]');let timerId,controller;
 async function load(){
  controller?.abort();controller=new AbortController();hint.textContent='Đang tải quà…';
  try{const address=new URL(picker.dataset.itemsUrl,location.href);address.searchParams.set('group',group.value);address.searchParams.set('q',search.value);const response=await fetch(address,{credentials:'same-origin',headers:{Accept:'application/json'},signal:controller.signal}),data=await response.json();if(!response.ok)throw new Error(data.error||'Chưa tải được danh sách.');const chosen=item.selectedOptions[0];item.replaceChildren(new Option('— Chọn quà —',''));data.items.forEach(row=>item.add(new Option(`${row.name} · ID ${row.id}`,String(row.id))));if(chosen?.value){if(!Array.from(item.options).some(o=>o.value===chosen.value))item.add(new Option(chosen.textContent,chosen.value));item.value=chosen.value;}hint.textContent=`Hiện ${data.items.length}/${data.total} vật phẩm. Gõ tên hoặc ID để tìm.`;}catch(error){if(error.name!=='AbortError')hint.textContent='Chưa tải được quà. Thử tìm lại hoặc tải lại trang.';}
 }
 function specialFields(){const g=group.value,isSpecial=g==='8'||g==='9';special.hidden=special.disabled=!isSpecial;quantity.max=['3','8','9'].includes(g)?'100':'32000';rank.max=g==='9'?'15':'9';const selected=color.value,labels=['Trắng','Xanh lá','Xanh dương','Vàng','Tím','Cam'];color.replaceChildren(...labels.slice(0,g==='9'?5:6).map((label,id)=>new Option(label,String(id))));color.value=Array.from(color.options).some(option=>option.value===selected)?selected:'0';}
 specialFields();group.addEventListener('change',()=>{specialFields();item.replaceChildren(new Option('— Chọn quà —',''));search.value='';clearTimeout(timerId);load();});search.addEventListener('input',()=>{clearTimeout(timerId);timerId=setTimeout(load,250);});
});
