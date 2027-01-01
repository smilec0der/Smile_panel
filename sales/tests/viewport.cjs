const assert=require('node:assert/strict');
const fs=require('node:fs');
const src=fs.readFileSync(__dirname+'/../overal/settings/miniapp.php','utf8');
const code=src.slice(src.indexOf('function sxViewport('),src.indexOf('if(tg)sxViewport(tg)'));
function fixture(version,preview='',fail=false,platform='android'){
 const handlers={},styles={},calls=[];
 const app={platform,
  isVersionAtLeast:v=>version>=Number(v),viewportHeight:844,
  onEvent:(k,f)=>handlers[k]=f,
  ready:()=>calls.push('ready'),expand:()=>calls.push('expand'),
  requestFullscreen:()=>{calls.push('fullscreen');if(fail)throw Error('unsupported')},
  safeAreaInset:{top:44,bottom:34},contentSafeAreaInset:{top:48}
 };
 const document={documentElement:{style:{setProperty:(k,v)=>styles[k]=v}}};
 const window={addEventListener:(k,f)=>handlers[k]=f};
 new Function('document','window','app','PV','theme',code+';sxViewport(app)')(document,window,app,preview,()=>{});
 return {calls,handlers,styles,app};
}
const {calls,handlers,styles,app}=fixture(8);
assert.deepEqual(calls,['ready','expand','fullscreen']);
assert.equal(styles['--sx-system-bottom'],'34px');
assert.equal(styles['--sx-content-top'],'48px');
app.safeAreaInset={left:44,right:44};app.viewportHeight=390;
handlers.orientationchange();
assert.equal(styles['--sx-height'],'390px');
assert.equal(styles['--sx-system-right'],'44px');
assert.equal(styles['--sx-system-bottom'],'0px');
handlers.fullscreenFailed({error:'UNSUPPORTED'});
assert.equal(calls.at(-1),'expand');
assert.deepEqual(fixture(7.5).calls,['ready','expand']);
assert.deepEqual(fixture(8,'preview').calls,['ready','expand']);
assert.equal(fixture(8,'',true).calls.at(-1),'expand');
for(const platform of ['tdesktop','macos','weba','webk','unigram','unknown','']){
 assert.deepEqual(fixture(9,'',false,platform).calls,['ready','expand']);
}
for(const platform of ['android_x','ios'])assert.equal(fixture(9,'',false,platform).calls.at(-1),'fullscreen');
console.log('Viewport tests passed');

// Exercise the real startup and navigation code with the Telegram launch URL.
const route=src.split('\n').find(l=>l.startsWith('function goTab('));
const boot=src.slice(src.indexOf("var start=Q.get('tab')"),src.indexOf(" .catch(function(e){$('#sp')"));
async function launch(query){
 const calls=[];
 const run=new Function('Q','api','home','paint','load','$','setTimeout','hap','fail',`
 let tab='trial',stack=[1],V={trial:1,home:1},TR;
 ${route}
 ${boot.replace('load().then','return load().then')}
 `);
 await run(new URLSearchParams(query),async k=>{calls.push(k);return {trials:{}}},k=>calls.push(k),()=>calls.push('paint'),async()=>{},()=>({}),()=>{},()=>{},assert.fail);
 return calls;
}
(async()=>{
 assert.deepEqual(await launch('?tab=trial'),['trial','trials','paint']);
 assert.deepEqual(await launch(''),['home']);
 console.log('Trial launch and ordinary entry passed');
})();
