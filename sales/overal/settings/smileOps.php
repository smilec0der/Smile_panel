<?php
const SX_JOB_DDL="CREATE TABLE IF NOT EXISTS sx_jobs (
 id BIGINT PRIMARY KEY AUTO_INCREMENT, nonce CHAR(32) NOT NULL UNIQUE,
 kind VARCHAR(10) NOT NULL, plan INT NOT NULL, cfg TEXT NOT NULL, total INT NOT NULL,
 done INT NOT NULL DEFAULT 0, last_id BIGINT NOT NULL DEFAULT 0, state VARCHAR(12) NOT NULL DEFAULT 'queued',
 created BIGINT NOT NULL, issue VARCHAR(250) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
function sxWhole($v,$max=10000000){
    $v=trim((string)$v);
    if(!preg_match('/^[0-9]+$/D',$v)||(float)$v>$max)throw new RuntimeException("عدد صحیح بین صفر و $max وارد کنید.");
    return (int)$v;
}
function sxRates($post,$suffix='',$idx=null){
    $out=[];
    foreach(['speedLimitDown','speedLimitUp'] as $name){
        $v=$post[$name.$suffix]??null;
        if($idx!==null)$v=$v[$idx]??null;
        $out[$name]=$v===null||trim((string)$v)===''?null:sxWhole($v);
    }
    return $out;
}
function sxRateForm($rates=[],$suffix=''){
    foreach(['speedLimitDown'=>'دانلود','speedLimitUp'=>'آپلود'] as $name=>$label){
        echo '<label>سرعت '.$label.' (KB/s)<input data-sx-rate type="number" dir="ltr" min="0" max="10000000" step="1" name="'.h($name.$suffix).'" value="'.h($rates[$name]??'').'" placeholder="از اینباند"><small dir="ltr" class="muted" data-sx-result></small></label>';
    }
    echo '<small class="full muted">خالی برای استفاده از تنظیم اینباند، صفر برای نامحدود. ۵۰۰۰ کیلوبایت بر ثانیه تقریباً ۴۱ مگابیت بر ثانیه است. سرعت لحظه‌ای شروع اتصال ممکن است بیشتر باشد.</small>';
    static $printed=false;
    if(!$printed){
        $printed=true;
        ?>
        <script>
        (()=>{
          const refresh=()=>document.querySelectorAll('input[data-sx-rate]').forEach(el=>{
            const out=el.parentElement.querySelector('[data-sx-result]');
            out.textContent=el.valueAsNumber>0?' ≈ '+(el.valueAsNumber*0.008192).toFixed(2)+' Mbps':'';
          });
          window.addEventListener('load',refresh);
          document.addEventListener('input',e=>{if(e.target.matches('[data-sx-rate]'))refresh()});
          document.addEventListener('click',()=>requestAnimationFrame(refresh));
        })();
        </script>
        <?php
    }
}
function sxCleanupPolicy($cfg,$kind){
    $defaults=['enabled'=>true,'time'=>$kind==='trial'?0:7,'timeUnit'=>'days','traffic'=>$kind==='trial'?0:7,'trafficUnit'=>'days'];
    return ($cfg[$kind]??[])+$defaults;
}
function sxWait($policy,$key){
    return (int)$policy[$key]*($policy[$key.'Unit']==='hours'?3600:86400);
}
function sxJobKey($nonce,$n){
    $v=hash('sha256',$nonce.':'.$n);
    return substr($v,0,8).'-'.substr($v,8,4).'-4'.substr($v,13,3).'-a'.substr($v,17,3).'-'.substr($v,20,12);
}
function sxClientField($protocol){
    return match($protocol){
        'trojan','l2tp','pptp','openvpn','openconnect','sstp','ikev2','anytls','naive'=>'password',
        'shadowsocks'=>'email','hysteria','hysteria2'=>'auth',default=>'id'
    };
}

function sxSyncOne($plan,$cfg,$sale){
    global $connection;
    $sid=(int)$plan['server_id'];
    $connection->begin_transaction();
    try{
        $locked=ov_q('SELECT * FROM smile_sales WHERE sid=? AND order_key=? AND ready=1 FOR UPDATE','is',$sid,$sale['order_key'])[0]??null;
        if(!$locked||$locked['sub_id']!==$sale['sub_id']||$locked['plan_id']!=$plan['id'])throw new RuntimeException();
        $want=smile_plan_ids($plan['inbound_id'],$plan['smile_ids']);
        $list=smile_panel_list($sid);
        if(implode(',',smile_validate($want,$list))!==$plan['smile_protocols'])throw new RuntimeException();
        $read=function($list)use($sale){
            $found=[];
            foreach(sxAccountIndex($list) as $iid=>$clients){
                $row=$clients[$sale['sub_id']]??null;
                if(!$row)continue;
                if($row[0]['email']!==$sale['email'])throw new RuntimeException();
                $found[$iid]=$row;
            }
            if(!$found)throw new RuntimeException();
            return $found;
        };
        $current=$read($list);
        $ids=array_keys($current);
        $target=$cfg['members']?array_values(array_unique(array_merge($want,array_diff($ids,$cfg['previous'])))):$ids;
        $update=function($current,$anchor,$desired)use($cfg,$sid){
            [$client,,$proto]=$current[$anchor];
            $identity=$client[sxClientField($proto)]??'';
            if($identity==='')throw new RuntimeException();
            if($cfg['limits'])$client=array_replace($client,$cfg['rates']);
            $body=smile_post_body(array_merge([$anchor],array_diff($desired,[$anchor])),$client);
            [$code,$raw]=xui_call($sid,'POST','/panel/api/inbounds/updateClient/'.rawurlencode($identity),$body);
            if($code!==200||empty(json_decode($raw,true)['success']))throw new RuntimeException();
        };
        // The API always retains its anchor. Attach first if nothing overlaps.
        $overlap=array_intersect($target,$ids);
        if(!$overlap){
            $update($current,$ids[0],array_merge($ids,$target));
            $current=$read(smile_panel_list($sid));
            $overlap=array_intersect($target,array_keys($current));
            if(!$overlap)throw new RuntimeException();
        }
        $update($current,reset($overlap),$target);
        $after=$read(smile_panel_list($sid));
        if(array_diff($target,array_keys($after))||array_diff(array_keys($after),$target))throw new RuntimeException();
        if($cfg['limits'])foreach($cfg['rates'] as $k=>$v){
            if(($after[$target[0]][0][$k]??null)!==$v)throw new RuntimeException();
        }
        if($cfg['members']){
            $n=ov_q('UPDATE orders_list SET inbound_id=?,protocol=? WHERE id=? AND server_id=? AND fileid=? AND uuid=? AND status=1',
                'isiiis',$want[0],$after[$want[0]][2],$sale['id'],$sid,$plan['id'],$sale['uuid']);
            if(!is_int($n)||$n<0)throw new RuntimeException();
        }
        $connection->commit();
    }catch(Throwable $e){$connection->rollback();throw $e;}
}
function sxJobTick(){
    if(!ov_q("SHOW TABLES LIKE 'sx_jobs'"))return;
    if((int)(ov_q("SELECT GET_LOCK('sx_job_worker',0) ok")[0]['ok']??0)!==1)return;
    try{
        $start=microtime(true);
        for($step=0;$step<30&&microtime(true)-$start<42;$step++){
            $job=ov_q("SELECT * FROM sx_jobs WHERE state='queued' ORDER BY id LIMIT 1")[0]??null;
            if(!$job)break;
            $id=$job['id'];$n=1+(int)$job['done'];$last=0;
            try{
                $cfg=json_decode($job['cfg'],true,32,JSON_THROW_ON_ERROR);
                if($job['kind']==='bulk'){
                    $key=sxJobKey($job['nonce'],$n);
                    $ttl=$cfg['hours']*3600000;
                    $exp=$ttl?($cfg['first']?-$ttl:time()*1000+$ttl):0;
                    $remark=$cfg['prefix'].'-'.substr($job['nonce'],0,8).'-'.$n;
                    $r=smile_create($cfg['sid'],$key,$cfg['inbound_id'],$exp,$remark,$cfg['gb'],0,null,$cfg);
                    if(empty($r->success))throw new RuntimeException();
                }else{
                    $plan=ov_q("SELECT * FROM server_plans WHERE id=? AND server_id=?",'ii',$job['plan'],$cfg['sid'])[0]??null;
                    if(!$plan||$plan['smile_ids']!==$cfg['ids'])throw new RuntimeException();
                    $sale=ov_q("SELECT o.id,o.uuid,s.email,s.sub_id,s.order_key FROM orders_list o JOIN smile_sales s ON s.sid=o.server_id AND s.order_key=SHA2(o.uuid,256)
                      WHERE o.status=1 AND o.fileid=? AND o.server_id=? AND s.plan_id=o.fileid AND s.ready=1 AND o.id>? AND o.id<=? ORDER BY o.id LIMIT 1",
                      'iiii',$job['plan'],$cfg['sid'],$job['last_id'],$cfg['max'])[0]??null;
                    if(!$sale){ov_q("UPDATE sx_jobs SET state='done' WHERE id=?",'i',$id);continue;}
                    $last=$sale['id'];
                    sxSyncOne($plan,$cfg,$sale);
                }
                ov_q("UPDATE sx_jobs SET last_id=?,done=?,state=IF(state='queued' AND total<=?,'done',state) WHERE id=?",'iiii',$last,$n,$n,$id);
            }catch(Throwable $e){
                $why=$job['kind']==='bulk'?'ساخت حساب '.$n.' تأیید نشد.':'همگام‌سازی سفارش '.$last.' تأیید نشد.';
                ov_q("UPDATE sx_jobs SET state='failed',issue=? WHERE id=? AND state='queued'",'si',$why.' اتصال، اینباند و حساب را بررسی کنید.',$id);
            }
        }
    }finally{ov_q("SELECT RELEASE_LOCK('sx_job_worker')");}
}
