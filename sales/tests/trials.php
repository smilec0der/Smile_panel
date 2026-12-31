<?php
define('OVERAL_TENANT_ID',1);
function overal_conf($k){return ['db_host'=>'localhost','db_user'=>'root','db_pass'=>''][$k];}
function tenant_db_name($id){return 'smile4_t_1';}
require 'settings/ov_tools.php';
require 'settings/trials.php';
require 'settings/smile.php';
require 'settings/ov_miniui.php';
$meta=['proto'=>'v2ray,wg-c','days'=>30,'exact'=>true];
if(!sxValidPlan($meta,'wg-c,vless',30)||sxValidPlan($meta,'wg-c',30))exit(9);
$mix=sxGroup(['id'=>3],$meta,['days'=>30,'smile_protocols'=>'vless,wg-c']);
if(count($mix['icons'])!==2||$mix['name']!=='V2Ray + WireGuard')exit(10);
$connection=new mysqli('localhost','root','','smile4_t_1');
function xui_safe_email($s,$key){return $s;}
function xui_call($sid,$verb,$path,$data=null){
    global $clients;
    if($verb==='POST'){
        parse_str($data,$p);
        $c=json_decode($p['settings'],true)['clients'][0];
        if($c['totalGB']!==536870912||$c['userLimitOverride']!==1||$c['expiryTime']<=time()*1000)throw new Exception('Quota mismatch');
        $clients[]=$c;
    }
    return [200,json_encode(['success'=>true,'obj'=>[['id'=>1,'enable'=>true,'protocol'=>'wg-c','settings'=>['clients'=>$clients??[]]]]])];
}
foreach(['christmas','nowruz','valentine'] as $k)if(ov_mini_ui(['theme'=>$k])['theme']!==$k)exit(1);
ov_q(SX_TRIAL_DDL);
ov_q("UPDATE server_plans SET inbound_id=1,limitip=3,acount=10,smile_base='https://panel.example.org/sub' WHERE server_id=91");
$id=ov_q('SELECT id FROM server_plans WHERE server_id=91')[0]['id'];
$rule=['limit'=>1,'days'=>30,'gb'=>0.5,'hours'=>24,'plan'=>$id];
ov_q("INSERT INTO setting(type,value) VALUES ('sx_trials',?)",'s',json_encode(['limit'=>1,'days'=>30,'rules'=>['wg-c'=>$rule]]));
$url=sxClaim('11','wg-c');
if(!str_starts_with($url,'https://panel.example.org/sub/'))exit(2);
try{sxClaim('11','wg-c');exit(3);}catch(DomainException $e){}
if(count(sxTrialLinks(11))!==1)exit(4);
ov_q('UPDATE sx_trials SET created=created-2678400,expires=expires-2678400');
if(sxClaim('11','wg-c')===$url||count($clients)!==2)exit(5);
ov_q("UPDATE setting SET value=JSON_SET(value,'$.limit',3) WHERE type='sx_trials'");
try{sxClaim('11','wg-c');exit(6);}catch(DomainException $e){}
ov_q("UPDATE setting SET value=JSON_SET(value,'$.limit',1) WHERE type='sx_trials'");

function tg($token,$method,$data){global $calls;$calls++;return ['ok'=>true];}
$calls=0;
ov_q(SX_GIFT_DDL);
$r=array_replace($rule,['sid'=>91,'iid'=>1,'plan'=>0,'type'=>'wg-c','proto'=>'wg-c','base'=>'https://panel.example.org/sub','title'=>'Test']);
ov_q("INSERT INTO sx_gifts(batch,uid,rule,message) VALUES ('test',11,?,'hello')",'s',json_encode($r));
sxGiftBatch('mock');sxGiftBatch('mock');
if($calls!==1||count($clients)!==3)exit(12);
ov_q("DELETE FROM sx_gifts WHERE batch='test'");

$backup=ov_json_setting('sx_trials');
$r['ids']='1';
$r['hours']=2;
ov_setting_put('sx_trials',json_encode(['direct'=>true,'days'=>30,'limit'=>1,'rules'=>['new'=>$r,'second'=>$r]]));
if(!sxClaim('12','new')||count($clients)!==4)exit(13);
if(!sxClaim('12','second')||count($clients)!==5)exit(14);
foreach(['new','second'] as $name){
    try{sxClaim('12',$name);exit(15);}catch(DomainException $e){}
}
ov_setting_put('sx_trials',json_encode($backup));
