(() => {
 document.querySelectorAll('[data-options]').forEach(section => {
  const list=section.querySelector('[data-options-list]'),add=section.querySelector('[data-option-add]');
  const update=()=>{
   const rows=[...list.querySelectorAll('[data-option-row]')];add.disabled=rows.length>=64;
   section.querySelector('[data-options-count]').textContent=' '+rows.length+'/64 thuộc tính';
   rows.forEach(row=>{
    const select=row.querySelector('[data-option-id]'),option=select.selectedOptions[0],pct=option?.dataset.percent==='1';
    row.querySelector('[data-option-unit]').textContent=pct?'%':'';
    const value=row.querySelector('[data-option-value]');value.min=option?.dataset.min??0;value.max=pct?Number(option?.dataset.max??2000000000)/100:option?.dataset.max??2000000000;value.step=pct?'0.01':'1';value.required=select.value!=='';
    const max=row.querySelector('[data-option-max]');if(max){max.max=value.max;max.step=value.step;max.required=select.value!=='';}
    for(const item of select.options)item.disabled=item.value!==''&&item.value!==select.value&&rows.some(other=>other!==row&&other.querySelector('[data-option-id]').value===item.value);
   });
  };
  add.addEventListener('click',()=>{if(list.children.length>=64)return;list.append(section.querySelector('[data-option-template]').content.cloneNode(true));update();list.lastElementChild.querySelector('select').focus();});
  list.addEventListener('click',event=>{const button=event.target.closest('[data-option-remove]');if(button){button.closest('[data-option-row]').remove();update();}});
  list.addEventListener('change',update);update();
 });
})();
