<?php
require __DIR__.'/../overal/settings/smileCleanup.php';
$sale=['email'=>'one','sub_id'=>'abc'];
$now=1800000000;
$c=['email'=>'one','subId'=>'abc','enable'=>false,'expiryTime'=>0,'totalGB'=>0];
$row=['id'=>1,'protocol'=>'wg-c','settings'=>['clients'=>[$c]]];
function state($c){
    global $sale,$now,$row;
    $row['settings']['clients']=[$c];
    return sxLifecycleState($sale,sxLifecycleIndex([$row,['id'=>2]+$row]),$now);
}
if(sxCleanupDue(state($c),true,[],$now))exit(1);
$c['expiryTime']=($now-1)*1000;
if(!sxCleanupDue(state($c),true,[],$now)||count(state($c)['ids'])!==2)exit(2);
if(sxCleanupDue(state($c),false,[],$now+604798))exit(3);
if(!sxCleanupDue(state($c),false,[],$now+604799))exit(4);
$c['subId']='changed';
if(state($c)!==null)exit(5);
$c['subId']='abc';$c['expiryTime']=-1000;$c['totalGB']=100;
if(sxCleanupDue(state($c),true,[],$now))exit(6);
$row['clientStats']=[['email'=>'one','up'=>20,'down'=>80]];
$mark=['at'=>$now-604800,'version'=>state($c)['version']];
if(!sxCleanupDue(state($c),false,$mark,$now))exit(7);
$c['totalGB']=200;
if(sxCleanupDue(state($c),false,$mark,$now))exit(8);
