<style>.ov-inb-box{grid-column:1/-1;border:1px solid var(--border,rgba(148,163,184,.22));background:var(--surface,rgba(255,255,255,.03));border-radius:14px;padding:12px 13px;display:flex;flex-direction:column;gap:9px;margin:2px 0 4px}
.ov-inb-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.ov-inb-title{font-size:12.5px;font-weight:800}
.ov-inb-acts{display:flex;align-items:center;gap:6px;flex-wrap:nowrap;flex:1 1 240px;max-width:340px}
.ov-inb-search{width:auto !important;flex:1 1 140px;height:32px !important;margin:0 !important;padding:0 10px !important;border-radius:9px;border:1px solid var(--border,rgba(148,163,184,.25));background:var(--input-bg,rgba(0,0,0,.18));color:inherit;font-size:12px}
#ovInbRefresh{white-space:nowrap;flex-shrink:0;margin:0 !important}
.ov-inb-status{font-size:11.5px;line-height:1.5}
.ov-inb-status.is-err{color:#fb7185;font-weight:700}
.ov-inb-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px;max-height:220px;overflow-y:auto;padding:2px}
.ov-inb-card{text-align:start;font-family:inherit;color:inherit;cursor:pointer;border:1px solid var(--border,rgba(148,163,184,.22));background:var(--input-bg,rgba(0,0,0,.16));border-radius:11px;padding:9px 10px;display:flex;flex-direction:column;gap:5px;transition:border-color .15s,background .15s,transform .12s}
.ov-inb-card:hover{border-color:var(--accent,#e2be5b);transform:translateY(-1px)}
.ov-inb-card.is-sel{border-color:var(--accent,#e2be5b);background:rgba(226,190,91,.14);box-shadow:0 0 0 1px rgba(226,190,91,.45) inset}
.ov-inb-card.is-off{opacity:.65}
.ov-inb-top{display:flex;align-items:center;justify-content:space-between;gap:6px}
.ov-inb-rem{font-size:12.5px;font-weight:800;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ov-inb-id{font-size:11px;font-weight:900;padding:1px 7px;border-radius:999px;background:rgba(226,190,91,.18);color:var(--accent,#e2be5b);direction:ltr;flex-shrink:0}
.ov-inb-tags{display:flex;align-items:center;gap:5px;flex-wrap:wrap;font-size:10.5px;direction:ltr}
.ov-inb-tag{padding:1px 6px;border-radius:6px;background:rgba(148,163,184,.14);font-weight:700}
.ov-inb-tag.is-on{color:#34d399;background:rgba(16,185,129,.16)}
.ov-inb-tag.is-off{color:#fb7185;background:rgba(244,63,94,.16)}
.ov-inb-tag.is-rl{color:#38bdf8;background:rgba(56,189,248,.16)}

[data-vision][hidden]{display:none!important}.wrap{max-width:1100px;margin:auto}[data-delete]{color:#ff879c}
</style>
<?php function sxPicker(){ ?>
<div class="ov-inb-box"><div class="ov-inb-head"><span class="ov-inb-title">📡 انتخاب اینباند از روی پنل سرور</span><div class="ov-inb-acts"><input type="search" class="ov-inb-search" placeholder="جستجو، نام، پورت یا آیدی"><button data-reload class="btn" type="button">🔄 بروزرسانی</button></div></div><div class="ov-inb-status" role="status"></div><div class="ov-inb-grid"></div></div>
<?php } ?>
<script>
window.addEventListener('load',()=>{
 const cache=new Map();
 document.querySelectorAll('[data-test-plan]').forEach(card=>{
  const server=card.querySelector('[data-server]'),list=card.querySelector('[data-inbound]'),status=card.querySelector('[role=status]');
  let seq=0,items=[],selected=list.value.split(',').filter(Boolean);
  const grid=card.querySelector('.ov-inb-grid'),search=card.querySelector('[type=search]');
  function render(){
    list.value=selected.join(',');
    grid.replaceChildren();
    card.querySelector('[data-vision]').hidden=!items.some(x=>x.protocol==='vless'&&selected.includes(String(x.id)));
    status.textContent=items.length+' اینباند · انتخاب شده '+(list.value||'هیچ‌کدام');
    for(const it of items){
      if(![it.id,it.remark,it.protocol,it.network,it.port,it.security].join(' ').toLowerCase().includes(search.value.trim().toLowerCase()))continue;
      const id=String(it.id),sel=selected.includes(id),btn=document.createElement('button');
      btn.type='button';btn.className='ov-inb-card'+(sel?' is-sel':'')+(it.enable?'':' is-off');
      btn.disabled=!it.enable&&!sel;btn.setAttribute('aria-pressed',sel);
      const esc=v=>{const el=document.createElement('span');el.textContent=String(v??'');return el.innerHTML.replaceAll('"','&quot;')};
      const net=it.network?'<span class="ov-inb-tag">'+esc(it.network.toUpperCase())+'</span>':'';
      const sec=it.security&&it.security!=='none'?'<span class="ov-inb-tag is-rl">'+esc(it.security.toUpperCase())+'</span>':'';
      btn.innerHTML=`<div class="ov-inb-top"><span class="ov-inb-rem" title="${esc(it.remark)}">${esc(it.remark||('Inbound #'+it.id))}</span><span class="ov-inb-id">#${it.id}</span></div>
        <div class="ov-inb-tags"><span class="ov-inb-tag">${esc((it.protocol||'').toUpperCase())}</span>${net}${sec}<span class="ov-inb-tag">:${it.port}</span><span class="ov-inb-tag">👥 ${it.clients}</span><span class="ov-inb-tag ${it.enable?'is-on':'is-off'}">${it.enable?'فعال':'خاموش'}</span></div>
      `;
      btn.onclick=()=>{selected=sel?selected.filter(v=>v!==id):[...selected,id];render()};
      grid.append(btn);
    }
  }
  async function load(refresh=false){
    const sid=server.value,request=++seq;items=[];render();
    if(!sid){status.textContent='ابتدا سرور را انتخاب کنید.';return;}
    status.textContent='در حال دریافت از پنل…';
    try{
      if(refresh||!cache.has(sid))cache.set(sid,api('inbounds_list',{server_id:sid}));
      const data=await cache.get(sid);
      if(request!==seq)return;
      if(!Array.isArray(data?.inbounds)||data.error)throw Error(data?.error||'دریافت ناموفق بود.');
      items=data.inbounds;render();
    }catch(e){if(request===seq){cache.delete(sid);status.textContent=e.message;}}
  }
  server.onchange=()=>{selected=[];search.value='';load()};
  search.oninput=render;
  card.querySelector('[data-reload]').onclick=()=>load(true);
  const del=card.querySelector('[data-delete]');
  if(del)del.onclick=()=>{if(confirm('این تست پس از ذخیره حذف شود؟')){card.querySelector('[name^=remove]').value='1';card.style.display='none'}};
  load();
 });
});
</script>
