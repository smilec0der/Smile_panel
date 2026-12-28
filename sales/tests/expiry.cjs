const fs=require('node:fs');
const assert=require('node:assert/strict');
const page=fs.readFileSync('web/html/settings/panel/subscription/subpage.html','utf8');
const code=page.slice(page.indexOf('function showExpiry('),page.indexOf("document.querySelectorAll('.v2-panel"));
const el={};
const show=new Function('exp',code+';return showExpiry')(el);
const now=1800000000000;
for(const [sec,label] of [[0,'اعتبار زمانی نامحدود'],[-2592000,'30 روز اعتبار از اولین اتصال'],[-7200,'2 ساعت اعتبار از اولین اتصال'],[now/1000+2592000,'30 روز باقی‌مانده'],[now/1000+600,'10 دقیقه باقی‌مانده'],[now/1000-1,'اعتبار تمام شده']]){
 show(sec,now);
 assert.equal(el.textContent,label);
}
console.log('Expiry display checks passed');
