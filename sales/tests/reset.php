<?php
define('OVERAL_TENANT_ID',1);
require 'core/master.php';
require 'settings/ov_tools.php';
require 'settings/trials.php';
require 'settings/smile.php';
$connection=new mysqli('localhost','root','','smile4_t_1');
function xui_safe_email($s,$key){return $s;}
function xui_call($sid,$verb,$path,$data=null){
    global $clients;
    if($verb==='POST'){
        parse_str($data,$p);
        $clients[]=json_decode($p['settings'],true)['clients'][0];
    }
    return [200,json_encode(['success'=>true,'obj'=>[['id'=>1,'enable'=>true,'protocol'=>'wg-c','settings'=>['clients'=>$clients??[]]]]])];
}
$old=ov_json_setting('sx_trials');
$plan=['sid'=>91,'iid'=>1,'ids'=>'1','type'=>'wg-c','base'=>'https://panel.example.org/sub','plan'=>0,'days'=>30,'limit'=>1,'gb'=>0.5,'hours'=>1];
ov_setting_put('sx_trials',json_encode(['rules'=>['wg-c'=>$plan,'new'=>$plan,'second'=>$plan]]));
if(!sxTrialUsage(12,'second',time(),30))throw new Exception('Unselected quota lost');
try{sxClaim('12','second');throw new Exception('Unselected trial allowed');}
catch(DomainException $e){if(!str_contains($e->getMessage(),'سهمیه'))throw $e;}
foreach([[11,'wg-c'],[12,'new']] as [$uid,$k]){
    if(sxTrialUsage($uid,$k,time(),30)!==0)throw new Exception('Quota not reset');
    if(!sxClaim((string)$uid,$k))throw new Exception('Claim failed');
    try{sxClaim((string)$uid,$k);throw new Exception('Duplicate allowed');}
    catch(DomainException $e){if(!str_contains($e->getMessage(),'سهمیه'))throw $e;}
}
ov_setting_put('sx_trials',json_encode($old));
