<?php
require_once __DIR__.'/catalog.php';
function sxTrialPlans($rows){
    $list=[];
    foreach($rows as $p){
        $types=sxProtocols($p['smile_protocols']);
        if(count($types)!==1 || !$p['inbound_id'] || !str_starts_with($p['smile_base'],'https://'))continue;
        $list[array_key_first($types)][$p['id']]=$p;
    }
    return $list;
}
const SX_TRIAL_SQL="SELECT p.*,s.title location FROM server_plans p JOIN server_info s ON s.id=p.server_id JOIN server_categories c ON c.id=p.catid WHERE p.active=1 AND s.active=1 AND s.state=1 AND c.active=1 AND p.price>0 AND p.smile_base<>'' ORDER BY p.id";
const SX_TRIAL_DDL="CREATE TABLE IF NOT EXISTS sx_trials (uuid CHAR(36) PRIMARY KEY,uid BIGINT NOT NULL,proto VARCHAR(20) NOT NULL,plan INT NOT NULL,gb DECIMAL(9,3) NOT NULL,created BIGINT NOT NULL,expires BIGINT NOT NULL,url TEXT, INDEX history(uid,created)) ENGINE=InnoDB";
const SX_GIFT_DDL="CREATE TABLE IF NOT EXISTS sx_gifts (batch CHAR(32),uid BIGINT,uuid CHAR(36) UNIQUE,rule TEXT NOT NULL,message TEXT NOT NULL,state VARCHAR(16) DEFAULT 'queued',url TEXT,expires BIGINT DEFAULT 0,PRIMARY KEY(batch,uid),INDEX(state)) ENGINE=InnoDB";
function sxIssue($uid,$rule,$key,$expires,$gift=false){
    $sid=$rule['sid'];$id=$rule['iid'];
    $custom=['gift'=>$gift,'rates'=>$rule['rates']??[],'inbound_id'=>$id,'smile_base'=>$rule['base'],'limitip'=>1,'smile_ids'=>$rule['ids']??'','smile_protocols'=>$rule['type'],'flow'=>$rule['flow']??''];
    $res=smile_create($sid,$key,$id,$expires*1000,'trial'.substr(str_replace('-','',$key),0,20),$rule['gb'],0,array_keys(sxProtocols($rule['type'])),$custom);
    if(empty($res->success))throw new DomainException('صدور تأیید نشد. دوباره تلاش کنید.');
    return $GLOBALS['smile_created'][$sid][$key];
}
function sxTrials($uid){
    $cfg=ov_json_setting('sx_trials');
    if(empty($cfg['rules']))return [];
    $plans=sxTrialPlans(ov_q(SX_TRIAL_SQL));
    $result=[];
    foreach($cfg['rules'] as $k=>$rule){
        if(isset($rule['sid'])){
            [$name,$icon]=SX_PROTOCOLS[$rule['proto']];
            $name=implode(' + ',array_column(sxProtocols($rule['type']),0)).' · '.$rule['title'];
            $result[$k]=compact('name','icon')+array_intersect_key($rule,array_flip(['gb','hours','days','limit']));
            continue;
        }
        if(!isset($plans[$k][$rule['plan']]))continue;
        [$name,$icon]=SX_PROTOCOLS[$k];
        $result[$k]=compact('name','icon')+$rule;
    }
    return $result;
}
function sxTrialLinks($uid){
    if(!ov_json_setting('sx_trials')&&!ov_setting('sx_gifts_enabled',''))return [];
    $rows=ov_q('SELECT proto,url FROM sx_trials WHERE uid=? AND expires>? AND url IS NOT NULL ORDER BY created DESC','si',$uid,time());
    if(ov_setting('sx_gifts_enabled','')||!empty(ov_json_setting('sx_trials')['direct']))$rows=array_merge($rows,ov_q("SELECT 'هدیه' proto,url FROM sx_gifts WHERE uid=? AND expires>? AND url IS NOT NULL",'si',$uid,time()));
    foreach($rows as &$r)$r['url']=sxDisplaySub($r['url']);
    return $rows;
}
function sxTrialUsage($uid,$k,$now,$days){
    $reset=ov_json_setting('sx_trial_reset');
    $reset=$reset['plans'][$k]??$reset; // preserve the previous global reset for untouched plans
    $at=(int)($reset['at']??0);
    $since=max($now-$days*86400,$at-1);
    $rows=ov_q('SELECT uuid,created FROM sx_trials WHERE uid=? AND proto=? AND created>? AND (url IS NOT NULL OR expires>?)','ssii',$uid,$k,$since,$now);
    $excluded=array_flip($reset['ids']??[]);
    $used=0;
    foreach($rows as $row){
        if((int)$row['created']===$at && isset($excluded[$row['uuid']]))continue;
        $used++;
    }
    return $used;
}
function sxClaim($uid,$k){
    if(!ctype_digit((string)$uid)||$uid<1)throw new DomainException('کاربر نامعتبر است.');
    $lock='trial:'.OVERAL_TENANT_ID.':'.$uid;
    if((ov_q('SELECT GET_LOCK(?,2) l','s',$lock)[0]['l']??0)!=1)throw new DomainException('درخواست قبلی در حال بررسی است.');
    try{
        $cfg=ov_json_setting('sx_trials');
        $rule=$cfg['rules'][$k]??null;
        if(!$rule)throw new DomainException('این تست فعلاً فعال نیست.');
        $now=time();
        $row=ov_q('SELECT * FROM sx_trials WHERE uid=? AND proto=? AND url IS NULL AND expires>? ORDER BY created DESC LIMIT 1','ssi',$uid,$k,$now)[0]??null;
        if(!$row){
            $available=sxTrialPlans(ov_q(SX_TRIAL_SQL))[$k][$rule['plan']]??null;
            if(empty($rule['sid']) && (!$available || $available['acount']<=0))throw new DomainException('ظرفیت تست تکمیل است.');
            // Each rule owns its rolling quota. Retry pending issuance under the same lock.
            $days=max(1,(int)($rule['days']??$cfg['days']??30));
            $limit=max(1,(int)($rule['limit']??$cfg['limit']??1));
            $n=sxTrialUsage($uid,$k,$now,$days);
            if($n>=$limit)throw new DomainException("سهمیه این پلن در $days روز گذشته تمام شده است. می‌توانید پلن دیگری انتخاب کنید.");
            $h=bin2hex(random_bytes(16));
            $key=substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20);
            $row=['uuid'=>$key,'plan'=>$rule['plan'],'gb'=>$rule['gb'],'expires'=>$now+$rule['hours']*3600];
            if(ov_q('INSERT INTO sx_trials(uuid,uid,proto,plan,gb,created,expires) VALUES(?,?,?,?,?,?,?)','sssidii',$key,$uid,$k,$row['plan'],$row['gb'],$now,$row['expires'])!==1)throw new RuntimeException();
        }
        if(isset($rule['sid'])){
            $url=sxIssue($uid,array_replace($rule,['gb'=>$row['gb']]),$row['uuid'],$row['expires']);
            if(ov_q('UPDATE sx_trials SET url=? WHERE uuid=? AND uid=?','sss',$url,$row['uuid'],$uid)!==1)throw new RuntimeException();
            return sxDisplaySub($url);
        }
        $plan=sxTrialPlans(ov_q(SX_TRIAL_SQL))[$k][$row['plan']]??null;
        if(!$plan||$rule['plan']!=$row['plan'])throw new DomainException('پلن تست تغییر کرده است. با پشتیبانی تماس بگیرید.');
        $sid=$plan['server_id'];$key=$row['uuid'];
        $res=smile_create($sid,$key,$plan['inbound_id'],$row['expires']*1000,'trial'.substr(str_replace('-','',$key),0,20),$row['gb'],$plan['id'],$k);
        $url=$GLOBALS['smile_created'][$sid][$key]??'';
        if(empty($res->success)||!$url||ov_q('UPDATE sx_trials SET url=? WHERE uuid=? AND uid=?','sss',$url,$key,$uid)!==1)
            throw new DomainException('صدور تأیید نشد. برای پیگیری همین تست دوباره تلاش کنید.');
        return sxDisplaySub($url);
    }finally{ov_q('SELECT RELEASE_LOCK(?)','s',$lock);}
}

function sxGiftBatch($token){
    if((ov_q("SELECT GET_LOCK('sxGiftBatch',0) l")[0]['l']??0)!=1)return;
    try{
        foreach(ov_q("SELECT * FROM sx_gifts WHERE state IN ('queued','issuing') ORDER BY state,batch,uid LIMIT 30") as $r){
            $uid=$r['uid'];$rule=json_decode($r['rule'],true);
            if(!$r['uuid']){
                $h=bin2hex(random_bytes(16));
            $key=substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20);
                $expires=time()+3600*$rule['hours'];
                if(ov_q("UPDATE sx_gifts SET uuid=?,expires=?,state='issuing' WHERE batch=? AND uid=? AND state='queued'",'siss',$key,$expires,$r['batch'],$uid)!==1)continue;
            }else{$key=$r['uuid'];$expires=$r['expires'];}
            try{
                if(!ov_q("SELECT userid FROM users WHERE userid=? AND COALESCE(step,'')<>'banned'",'s',$uid))throw new RuntimeException();
                $url=sxIssue($uid,$rule,$key,$expires,true);
                if(!$url)throw new RuntimeException();
            }catch(Throwable $e){ov_q("UPDATE sx_gifts SET state='failed' WHERE uuid=?",'s',$key);continue;}
            if(ov_q("UPDATE sx_gifts SET url=?,state='sending' WHERE uuid=? AND state='issuing'",'ss',$url,$key)!==1)continue;
            try{$ok=tg($token,'sendMessage',['chat_id'=>$uid,'text'=>$r['message'].PHP_EOL.sxDisplaySub($url)])['ok']??false;}
            catch(Throwable $e){$ok=false;}
            ov_q("UPDATE sx_gifts SET state=? WHERE uuid=?",'ss',$ok?'sent':'notify_failed',$key);
        }
    }finally{ov_q("SELECT RELEASE_LOCK('sxGiftBatch')");}
}
