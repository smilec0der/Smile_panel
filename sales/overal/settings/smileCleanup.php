<?php
// Only shop-issued accounts with a matching sale, server, email and subscription.
function sxLifecycleIndex($rows){
    $index=[];
    foreach($rows as $row){
        $cfg=is_array($row['settings'])?$row['settings']:json_decode($row['settings'],true);
        if(!is_array($cfg))throw new RuntimeException('Invalid panel data');
        $stats=array_column($row['clientStats']??[],null,'email');
        foreach($cfg['clients']??[] as $client){
            if(empty($client['email']))continue;
            $email=$client['email'];
            $index[strtolower(trim($email))][]=[$client,$stats[$email]??null,$row['protocol'],(int)$row['id']];
        }
    }
    return $index;
}

function sxLifecycleState($sale,$index,$now){
    $entries=$index[strtolower(trim($sale['email']))]??[];
    if(!$entries)return null;
    $ids=[];$expiry=null;$quota=null;$spent=false;
    foreach($entries as [$c,$stats,$protocol,$iid]){
        if($iid<=0||isset($ids[$iid])||$c['email']!==$sale['email']||empty($sale['sub_id'])||
            ($c['subId']??'')!==$sale['sub_id'])return null;
        $end=$c['expiryTime']??$stats['expiryTime']??null;
        $cap=$c['totalGB']??$stats['total']??null;
        if(!is_numeric($end)||!is_numeric($cap)||$cap<0)return null;
        if($expiry!==null&&($expiry!=(int)$end||$quota!=(int)$cap))return null;
        $expiry=(int)$end;$quota=(int)$cap;
        if($quota>0&&isset($stats['up'],$stats['down'])&&is_numeric($stats['up'])&&is_numeric($stats['down'])
            &&$stats['up']>=0&&$stats['down']>=0&&($stats['total']??$quota)==$quota
            &&$stats['up']+$stats['down']>=$quota)$spent=true;
        $ids[$iid]=[$c,$stats,$protocol];
    }
    return ['expired'=>$expiry>0&&$expiry<=$now*1000?(int)ceil($expiry/1000):0,
        'spent'=>$spent,'version'=>"$expiry/$quota",'ids'=>$ids];
}

function sxCleanupDue($state,$trial,$mark,$now){
    if($trial)return $state['expired']||$state['spent'];
    if($state['expired']&&$now-$state['expired']>=604800)return true;
    return $state['spent']&&($mark['version']??null)===$state['version']&&($mark['at']??0)>0&&$now-$mark['at']>=604800;
}

function sxRetireSale($s,$state,$mark,$now){
    global $connection;
    $sid=$s['sid'];$kind=$s['kind'];
    $committed=false;
    if(!$connection->begin_transaction())return;
    try{
        if($kind==='order'){
            $o=ov_q('SELECT * FROM orders_list WHERE id=? AND userid=? AND server_id=? AND uuid=? AND status=1 FOR UPDATE',
                'isis',$s['id'],$s['userid'],$sid,$s['uuid'])[0]??null;
            if(!$o||$o['expire_date']!=$s['expire_date']||$o['notif']!=$s['notif']||
                ov_q("SELECT id FROM pays WHERE user_id=? AND type='RENEW_ACCOUNT' AND plan_id=? AND state='have_sent' LIMIT 1",'si',$s['userid'],$s['id']))return;
        }
        $sale=ov_q('SELECT * FROM smile_sales WHERE sid=? AND order_key=? AND ready=1 FOR UPDATE','is',$sid,$s['order_key'])[0]??null;
        if(!$sale||$sale['sub_id']!==$s['sub_id']||$sale['email']!==$s['email'])return;
        // A renewal or traffic reset may have landed after the scheduled snapshot.
        $fresh=sxLifecycleState($s,sxLifecycleIndex(smile_panel_list($sid)),$now);
        if(!$fresh||$fresh['version']!==$state['version']||!sxCleanupDue($fresh,$kind==='trial',$mark,$now))return;
        foreach($fresh['ids'] as $iid=>$_){
            [$code,$raw]=xui_call($sid,'POST','/panel/api/inbounds/'.$iid.'/delClientByEmail/'.rawurlencode($sale['email']),'');
            if($code!==200||empty(json_decode($raw,true)['success']))throw new RuntimeException('Panel delete failed');
        }
        $remaining=sxLifecycleIndex(smile_panel_list($sid));
        if(isset($remaining[strtolower(trim($sale['email']))]))throw new RuntimeException('Membership still present');
        if($kind==='order'){
            $n=ov_q('UPDATE orders_list SET status=0,notif=0 WHERE id=? AND userid=? AND status=1','is',$s['id'],$s['userid']);
        }else{
            // Preserve trial history so exhaustion never unlocks a second free trial.
            $table=$kind==='trial'?'sx_trials':'sx_gifts';
            $n=ov_q("UPDATE $table SET expires=LEAST(expires,?) WHERE uuid=? AND uid=?",'iss',$now,$s['uuid'],$s['userid']);
        }
        if(!is_int($n)||$n<0||ov_q('UPDATE smile_sales SET ready=2 WHERE sid=? AND order_key=? AND ready=1','is',$sid,$s['order_key'])!==1)
            throw new RuntimeException('Could not archive service');
        ov_q('DELETE FROM setting WHERE type=?','s','sx_end_'.$sale['sub_id']);
        if(!$connection->commit())throw new RuntimeException('Commit failed');
        $committed=true;
    }finally{
        if(!$committed)$connection->rollback();
    }
}

function sxLifecycleRun(){
    $now=time();
    $sources=["SELECT o.id,o.userid,o.uuid,o.expire_date,o.notif,o.server_id origin_sid,o.amount,o.fileid,'order' kind
        FROM orders_list o WHERE o.status=1"];
    foreach(['sx_trials'=>'trial','sx_gifts'=>'gift'] as $table=>$kind){
        if(ov_q("SHOW TABLES LIKE '$table'"))
            $sources[]="SELECT 0,uid,uuid,expires,0,NULL,0,0,'$kind' FROM $table WHERE url IS NOT NULL AND uuid IS NOT NULL";
    }
    $sql="SELECT a.*,s.sid,s.order_key,s.email,s.sub_id,s.sub_id sxsub,s.email sxemail,
        p.days pdays,p.title ptitle,p.price pprice,p.active pactive,o.remark,o.inbound_id
        FROM (".implode(' UNION ALL ',$sources).") a
        JOIN smile_sales s ON s.order_key=SHA2(a.uuid,256) AND (a.origin_sid IS NULL OR a.origin_sid=s.sid) AND s.ready=1
        JOIN server_config sc ON sc.id=s.sid AND sc.username='smile-token'
        LEFT JOIN orders_list o ON a.kind='order' AND o.id=a.id
        LEFT JOIN server_plans p ON p.id=a.fileid AND p.server_id=s.sid
        ORDER BY s.sid,s.order_key";
    $last=null;$index=[];
    foreach(ov_q($sql) as $s){
        try{
            if($last!==$s['sid']){
                $last=$s['sid'];$index=[];
                $index=sxLifecycleIndex(smile_panel_list($last));
            }
            $state=sxLifecycleState($s,$index,$now);
            if(!$state)continue;
            $trial=$s['kind']==='trial';
            $mark=[];$key='sx_end_'.$s['sub_id'];
            if(!$trial){
                $mark=ov_json_setting($key);
                if(!$state['spent']&&$mark)ov_q('DELETE FROM setting WHERE type=?','s',$key);
                if($state['spent']&&($mark['version']??null)!==$state['version']){
                    $mark=['at'=>$now,'version'=>$state['version']];
                    ov_setting_put($key,json_encode($mark));
                }
            }
            if(sxCleanupDue($state,$trial,$mark,$now)){
                sxRetireSale($s,$state,$mark,$now);
            }elseif($s['kind']==='order'&&!$state['expired']&&!$state['spent']&&$s['amount']>0){
                $account=$state['ids'][$s['inbound_id']]??null;
                if($account&&!empty($account[0]['enable'])&&($account[1]['enable']??true))sxWarnOrder($s,$account);
            }
        }catch(Throwable $e){error_log('Smile lifecycle: server '.(int)$s['sid'].' skipped, code '.$e->getCode());}
    }
}
