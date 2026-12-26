<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../overal/settings/smile.php';
function check($b){if(!$b)throw new Exception('Check failed at '.debug_backtrace()[0]['line']);}
function row($id,$proto){return ['id'=>$id,'protocol'=>$proto,'enable'=>true,'settings'=>'{"clients":[]}'];}
$rows=[row(7,'wg-c'),row(8,'vless'),row(9,'l2tp'),row(10,'openconnect'),row(11,'awg'),row(12,'openvpn')];
$posts=0;$order=null;
function xui_safe_email($remark,$key){return $remark;}
function ov_q($sql,$types,...$a){
 global $order;
 if(str_contains($sql,'server_plans'))return [['inbound_id'=>7,'limitip'=>2,'smile_base'=>'https://sub.example/sub/','smile_ids'=>'7,8,9,10,11,12','smile_protocols'=>'wg-c,vless,l2tp,openconnect,awg,openvpn']];
 if(str_contains($sql,'GET_LOCK'))return [['locked'=>1]];
 if(str_starts_with($sql,'SELECT * FROM smile_sales'))return $order?[$order]:[];
 if(str_starts_with($sql,'INSERT'))$order=array_combine(['sid','order_key','plan_id','remark','email','sub_id','url'],$a);
 if(str_starts_with($sql,'UPDATE'))$order['ready']=1;
 return 1;
}
function xui_call($sid,$method,$path,$data=null){
 global $rows,$posts;
 if($method==='GET')return [200,json_encode(['success'=>true,'obj'=>$rows])];
 $posts++;
 check(str_ends_with($data,'&inboundIds=7&inboundIds=8&inboundIds=9&inboundIds=10&inboundIds=11&inboundIds=12'));
 parse_str($data,$body);$c=json_decode($body['settings'],true)['clients'][0];
 check($c['totalGB']===5368709120 && $c['userLimitOverride']===2 && $c['expiryTime']===1900000000000);
 foreach($rows as &$r)$r['settings']=$body['settings'];
 return [200,'{}'];
}
check(smile_plan_ids(7,'8,7,9')===[7,8,9]);
try{smile_validate([9,13],array_merge($rows,[row(13,'l2tp')]));check(false);}catch(RuntimeException $e){}
$args=[1,'9f45d9d4-f2d4-417d-a2c2-7304454d89aa',7,1900000000000,'test',5,4];
check(smile_create(...$args)->success);
check(smile_create(...$args)->success && $posts===1);
check(preg_match('~^https://sub.example/sub/[a-f0-9]{32}$~D',$order['url']));
$rows[0]['settings']='{}';
check(!smile_create(...$args)->success && $posts===1);
$rows[0]['enable']=false;
check(!smile_create(...$args)->success && $posts===1);
echo "Bridge tests passed\n";
