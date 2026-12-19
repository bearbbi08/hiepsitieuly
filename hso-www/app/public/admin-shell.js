'use strict';
(()=>{
 const shell=document.querySelector('.admin-shell');if(!shell)return;
 const read=key=>{try{return localStorage.getItem(key);}catch{return null;}},write=(key,value)=>{try{localStorage.setItem(key,value);}catch{}};
 document.querySelectorAll('[data-admin-nav-group]').forEach(group=>{
  const key='sparks.admin.nav.'+group.dataset.adminNavGroup,saved=read(key);
  if(group.dataset.hasCurrent==='true')group.open=true;else if(saved!==null)group.open=saved==='open';
  group.addEventListener('toggle',()=>write(key,group.open?'open':'closed'));
 });
 const sidebar=document.querySelector('.admin-sidebar'),menu=document.querySelector('[data-admin-menu]'),mobile=matchMedia('(max-width:900px)');
 function close(){sidebar.classList.remove('is-mobile-open');menu.setAttribute('aria-expanded',mobile.matches?'false':'true');}
 menu.addEventListener('click',()=>{const open=sidebar.classList.toggle('is-mobile-open');menu.setAttribute('aria-expanded',String(open));});
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&mobile.matches&&sidebar.classList.contains('is-mobile-open')){close();menu.focus();}});
 if(mobile.addEventListener)mobile.addEventListener('change',close);else mobile.addListener(close);close();shell.classList.add('is-nav-ready');
 const motion=document.querySelector('[data-admin-motion]'),reduced=matchMedia('(prefers-reduced-motion:reduce)');
 function renderMotion(){const off=reduced.matches||read('sparks.admin.motion')==='off';shell.classList.toggle('motion-off',off);motion.hidden=false;motion.setAttribute('aria-pressed',String(off));motion.querySelector('span').textContent='Chuyển động: '+(off?'Tắt':'Bật');motion.disabled=reduced.matches;motion.title=reduced.matches?'Đang theo tùy chọn giảm chuyển động của thiết bị':'Bật / tắt chuyển động trong trang quản trị';}
 motion.addEventListener('click',()=>{write('sparks.admin.motion',shell.classList.contains('motion-off')?'on':'off');renderMotion();});
 if(reduced.addEventListener)reduced.addEventListener('change',renderMotion);else reduced.addListener(renderMotion);renderMotion();
})();
