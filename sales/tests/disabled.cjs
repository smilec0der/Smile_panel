const assert=require('node:assert/strict');
const source=require('node:fs').readFileSync(__dirname+'/../../web/html/clients.html','utf8');
const loader=source.slice(source.indexOf('      statusKey()'),source.indexOf('      async loadAssignable()'));
const action=source.slice(source.indexOf('      async confirmDisabled()'),source.indexOf('      confirmDelete(row)'));
const requests=[], batches=[];
let confirm, mismatch=false, errors=0;
const HttpUtil={
 async get(url){
  requests.push(url);
  const q=new URL(url,'https://example.org').searchParams;
  assert.equal(q.get('status'),'disable');
  assert.equal(q.get('search'),'group & 2');
  const page=Number(q.get('page'));
  return {success:true,obj:{total:501,sort:'disable',rows:Array.from({length:page===1?500:1},(_,i)=>{
   const id=(page-1)*500+i+1;
   return {id,email:'client'+id,enable:mismatch&&id===501,memberships:id===501?[]:[{inboundId:3},{inboundId:7}]};
  })}};
 },
 async post(url,{data}){
  const batch=JSON.parse(data);
  assert.equal(batch.op,'deleteDisabled');
  batches.push(batch);
  return {success:true,obj:{applied:Object.keys(batch.disabledIds).length}};
 }
};
const methods=new Function('HttpUtil','themeSwitcher','localStorage','return ({'+loader+action+'})')(HttpUtil,{}, {});
const vm={...methods,disabledBusy:false,sortKey:'disable',search:'group & 2',pagination:{current:1,pageSize:50},listRequest:0,selectedEmails:[],
 $confirm(opts){confirm=opts},$message:{success(){},warning(){errors++}},$error(){errors++},
 clearSelection(){},getDBInbounds(){},onSelectChange(){}
};
(async()=>{
 await vm.loadClients();
 assert.equal(vm.pagination.total,501);
 await vm.confirmDisabled();
 assert.match(confirm.title,/501/);
 assert.match(confirm.content,/group & 2/);
 confirm.onCancel();
 assert.equal(batches.length,0);
 await vm.confirmDisabled();
 await confirm.onOk();
 assert.deepEqual(batches.map(b=>Object.keys(b.disabledIds).length),[200,200,101]);
 assert.equal(batches.flatMap(b=>b.targets).length,1001);
 assert.equal(batches[2].targets.at(-1).inboundId,0);
 assert.equal(errors,0);
 confirm=null;mismatch=true;
 await vm.confirmDisabled();
 assert.equal(confirm,null);
 assert.equal(errors,1);
 assert.equal(batches.length,3);
 vm.sortKey='newest';
 await vm.confirmDisabled();
 assert.equal(confirm,null);
 console.log('501 accounts, multi-inbound selection, cancellation, changed state and search passed');
})();
