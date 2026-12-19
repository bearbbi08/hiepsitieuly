'use strict';
const bossSelection=document.querySelector('[data-boss-selection]');
if (bossSelection) {
  bossSelection.querySelector('[data-boss-map]').addEventListener('change',()=>{
    const address=new URL(bossSelection.action,location.href);
    address.search='';
    address.searchParams.set('map_id',bossSelection.querySelector('[data-boss-map]').value);
    location.assign(address.href);
  });
  bossSelection.querySelector('[data-boss-select]').addEventListener('change',()=>bossSelection.requestSubmit());
}
document.querySelector('[data-boss-search]')?.addEventListener('input',event=>{
  const query=event.target.value.trim().toLocaleLowerCase('vi');
  document.querySelectorAll('[data-boss-table] tbody tr').forEach(row=>{row.hidden=!row.textContent.toLocaleLowerCase('vi').includes(query);});
});
const bossForm=document.querySelector('[data-boss-edit]');
if (bossForm) {
  const chance=bossForm.querySelector('[data-boss-chance]'), retry=bossForm.querySelector('[data-boss-retry]'), preview=bossForm.querySelector('[data-boss-preview]');
  const enabled=bossForm.querySelector('[data-boss-enabled]'), hp=bossForm.querySelector('[data-boss-hp]'), damage=bossForm.querySelector('[data-boss-damage]');
  function updateBossPreview() {
    chance.setCustomValidity('');
    if (!/^\d{1,3}(?:\.\d{1,2})?$/.test(chance.value) || Number(chance.value)>100) {
      chance.setCustomValidity('Nhập tỷ lệ từ 0 đến 100%, tối đa 2 chữ số thập phân.');
      preview.textContent='Nhập tỷ lệ hợp lệ để xem cách áp dụng.'; return;
    }
    const value=Number(chance.value);
    if(enabled.value==='0') { preview.textContent='Tắt boss tại mọi khu của map đã chọn: gỡ boss đang sống, không cấp quà, không xuất hiện lại. HP/Dame và tỷ lệ vẫn được lưu để dùng khi bật lại.';return; }
    preview.textContent=value===0?'Tạm dừng lần xuất hiện tiếp theo. Boss đang sống tiếp tục ở trong map.':value===100?'Boss xuất hiện khi hết thời gian hồi sinh gốc, vào lượt kiểm tra tiếp theo.':`Mỗi lượt đủ điều kiện có ${chance.value}% cơ hội xuất hiện. Nếu trượt, thử lại sau ${retry.value || '…'} giây; mỗi khu thử độc lập.`;
    preview.textContent+=` Lần xuất hiện kế tiếp dùng HP ${hp.value || 'gốc theo khu'}, Dame ${damage.value || 'theo công thức gốc'}. Boss đang sống giữ chỉ số hiện tại.`;
  }
  chance.addEventListener('input',updateBossPreview); retry.addEventListener('input',updateBossPreview); updateBossPreview();
  enabled.addEventListener('change',updateBossPreview);hp.addEventListener('input',updateBossPreview);damage.addEventListener('input',updateBossPreview);
}
