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
function sxTrials($uid){
    $cfg=ov_json_setting('sx_trials');
    if(empty($cfg['rules']))return [];
    $plans=sxTrialPlans(ov_q(SX_TRIAL_SQL));
    $result=[];
    foreach($cfg['rules'] as $k=>$rule){
        if(!isset($plans[$k][$rule['plan']]))continue;
        [$name,$icon]=SX_PROTOCOLS[$k];
        $result[$k]=compact('name','icon')+$rule;
    }
    return $result;
}
function sxTrialLinks($uid){
    if(!ov_json_setting('sx_trials'))return [];
    $rows=ov_q('SELECT proto,url FROM sx_trials WHERE uid=? AND expires>? AND url IS NOT NULL ORDER BY created DESC','si',$uid,time());
    foreach($rows as &$r)$r['url']=sxDisplaySub($r['url']);
    return $rows;
}
function sxClaim($uid,$k){
    if(!ctype_digit((string)$uid)||$uid<1)throw new DomainException('کاربر نامعتبر است.');
    $lock='trial:'.OVERAL_TENANT_ID.':'.$uid;
    if((ov_q('SELECT GET_LOCK(?,2) l','s',$lock)[0]['l']??0)!=1)throw new DomainException('درخواست قبلی در حال بررسی است.');
    try{
        $cfg=ov_json_setting('sx_trials');
        $rule=sxTrials($uid)[$k]??null;
        if(!$rule)throw new DomainException('این تست فعلاً فعال نیست.');
        $now=time();
        $row=ov_q('SELECT * FROM sx_trials WHERE uid=? AND proto=? AND url IS NULL AND expires>? ORDER BY created DESC LIMIT 1','ssi',$uid,$k,$now)[0]??null;
        if(!$row){
            $available=sxTrialPlans(ov_q(SX_TRIAL_SQL))[$k][$rule['plan']]??null;
            if(!$available || $available['acount']<=0)throw new DomainException('ظرفیت تست تکمیل است.');
            foreach([['',$cfg],[$k,$rule]] as [$proto,$r]){
                $n=ov_q("SELECT COUNT(*) n FROM sx_trials WHERE uid=? AND (proto=? OR ?='') AND created>? AND (url IS NOT NULL OR expires>?)",'issii',$uid,$proto,$proto,$now-$r['days']*86400,$now)[0]['n']??PHP_INT_MAX;
                if($n>=$r['limit'])throw new DomainException('سهمیه تست در این بازه تمام شده است.');
            }
            $h=bin2hex(random_bytes(16));
            $key=substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20);
            $row=['uuid'=>$key,'plan'=>$rule['plan'],'gb'=>$rule['gb'],'expires'=>$now+$rule['hours']*3600];
            if(ov_q('INSERT INTO sx_trials(uuid,uid,proto,plan,gb,created,expires) VALUES(?,?,?,?,?,?,?)','sssidii',$key,$uid,$k,$row['plan'],$row['gb'],$now,$row['expires'])!==1)throw new RuntimeException();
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
