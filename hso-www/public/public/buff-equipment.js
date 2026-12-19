'use strict';
document.querySelectorAll('[data-buff-special]').forEach(editor=>{
  const form=editor.closest('form'),group=form.querySelector('[data-live-group]');
  const rank=editor.querySelector('[data-buff-rank]'),color=editor.querySelector('[data-buff-color]');
  const clazz=editor.querySelector('[data-buff-clazz]'),tier=form.querySelector('[name=tier]');
  function update(reset=false){
    const star=group.value==='8',medal=group.value==='9',special=star||medal;
    const oldRank=reset?'0':rank.value,oldColor=reset?'4':color.value;
    rank.replaceChildren();
    for(let i=0;i<=(medal?15:9);i++)rank.add(new Option(`${medal?'Bậc':'Cấp'} ${i}`,String(i)));
    rank.value=Array.from(rank.options).some(o=>o.value===oldRank)?oldRank:'0';
    color.replaceChildren();
    ['Trắng','Xanh lá','Xanh dương','Vàng','Tím',...(star?['Cam']:[])].forEach((name,i)=>color.add(new Option(name,String(i))));
    color.value=Array.from(color.options).some(o=>o.value===oldColor)?oldColor:'4';
    editor.hidden=!special;rank.disabled=color.disabled=!special;rank.required=color.required=special;
    editor.querySelector('[data-buff-rank-label]').textContent=medal?'Bậc mề đay':'Cấp Tinh Tú';
    editor.querySelector('[data-buff-clazz-field]').hidden=!star;clazz.disabled=!star;clazz.required=star;
    const enhancement=group.value==='3'||star;
    form.querySelector('[data-buff-tier-field]').hidden=!enhancement;tier.disabled=!enhancement;tier.required=enhancement;
    form.querySelector('[name=locked]').disabled=!['3','8','9'].includes(group.value);
  }
  group.addEventListener('change',()=>update(true));update();
});
