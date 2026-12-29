<?php
require __DIR__.'/../overal/settings/smile.php';
require __DIR__.'/../overal/settings/smileCleanup.php';
function verifyOp($ok){if(!$ok)throw new RuntimeException('Unexpected result');}
$policy=sxCleanupPolicy(['gift'=>['enabled'=>false]],'gift');
$state=['spent'=>true,'expired'=>10,'version'=>'a'];
verifyOp(!sxCleanupDue($state,false,[],900000,$policy));
$policy=['enabled'=>true,'time'=>2,'timeUnit'=>'hours','traffic'=>1,'trafficUnit'=>'days'];
verifyOp(!sxCleanupDue($state,false,[],7209,$policy));
verifyOp(sxCleanupDue($state,false,[],7210,$policy));
$state['expired']=0;
$mark=['at'=>30,'version'=>'a'];
verifyOp(!sxCleanupDue($state,false,$mark,86429,$policy));
verifyOp(sxCleanupDue($state,false,$mark,86430,$policy));
verifyOp(sxRates(['speedLimitUp'=>'0','speedLimitDown'=>''])===['speedLimitDown'=>null,'speedLimitUp'=>0]);
$connection=new class{function begin_transaction(){return true;}function rollback(){}function commit(){}};
$sale=['id'=>5,'order_key'=>'key','email'=>'client','uuid'=>'uuid','sub_id'=>'sub','plan_id'=>2];
function ov_q($sql,...$params){global $sale;return str_starts_with($sql,'SELECT')?[$sale]:1;}
$client=['id'=>'client','email'=>'client','subId'=>'sub','speedLimitDown'=>130,'enable'=>true,'totalGB'=>301];
$current=[1];
function xui_call($sid,$verb,$url,$body=''){
    global $client,$current;
    if($verb==='POST'){
        parse_str($body,$post);
        preg_match_all('/&inboundIds=(\d+)/',$body,$matches);
        verifyOp(in_array($post['id'],$current));
        $current=array_map('intval',$matches[1]);
        $client=json_decode($post['settings'],true)['clients'][0];
    }
    $rows=[];
    foreach([1,2,3,4] as $i)$rows[]=['id'=>$i,'enable'=>true,'protocol'=>'wg-c','settings'=>['clients'=>in_array($i,$current)?[$client]:[]]];
    return [200,json_encode(['success'=>true,'obj'=>$rows])];
}
$plan=['id'=>2,'server_id'=>3,'inbound_id'=>2,'smile_ids'=>'2,3','smile_protocols'=>'wg-c,wg-c'];
$cfg=['members'=>true,'limits'=>false,'previous'=>[1]];
sxSyncOne($plan,$cfg,$sale);
verifyOp($current===[2,3]&&$client['speedLimitDown']===130);
$current=[1,4];
sxSyncOne($plan,$cfg,$sale);
sort($current);
verifyOp($current===[2,3,4]);
$cfg['limits']=true;$cfg['members']=false;$cfg['rates']=sxRates(['speedLimitUp'=>500]);
sxSyncOne($plan,$cfg,$sale);
verifyOp($client['speedLimitDown']===null&&$client['speedLimitUp']===500&&$client['totalGB']===301&&$client['subId']==='sub');
