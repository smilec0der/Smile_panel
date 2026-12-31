const assert=require('node:assert/strict');
const src=require('node:fs').readFileSync(__dirname+'/../overal/settings/miniapp.php','utf8');
const code=src.slice(src.indexOf('async function sxLoadDetails('),src.indexOf('function bind(){',src.indexOf('async function sxLoadDetails(')));
const id='a'.repeat(32),url='https://shop.example.org/s/'+id+'/configs/wgc-1-0';
async function run(version){
 const buttons=[],calls=[],downloads=[];
 const document={createElement(tag){
  const el={append(){},dataset:{},classList:{add(){}}};
  if(tag==='button')buttons.push(el);
  return el;
 }};
 const box={dataset:{details:id},isConnected:true,append(){}};
 const tg={isVersionAtLeast:v=>version>=Number(v),downloadFile:d=>downloads.push(d)};
 const fetch=async()=>({ok:true,json:async()=>({usage:[],groups:[{fields:[{url},{url:url.slice(0,-1)+'1'}]}]})});
 const api=async(a,p)=>{assert.equal(a,'wireDoc');calls.push(p);return {sent:true}};
 await new Function('tg','document','api','fetch','box','toast','esc','fa',code+';return sxLoadDetails(box)')(tg,document,api,fetch,box,()=>{},String,String);
 assert.deepEqual(calls,[{sub:id}]);
 assert.equal(buttons.length,4);
 await buttons[0].onclick();
 if(version>=8)assert.deepEqual(downloads,[{url,file_name:'wg-1-0.conf'}]);
 else assert.deepEqual(calls[1],{sub:id,key:'wgc-1-0'});
 await buttons[3].onclick();
 assert.deepEqual(calls.at(-1),{sub:id,key:'wgc-1-1'});
}
Promise.all([run(8),run(7)]).then(()=>console.log('Telegram download and chat fallback passed'));
