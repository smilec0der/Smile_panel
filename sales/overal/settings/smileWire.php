<?php
// Keep only delivery metadata. Neither private keys nor configuration files go to disk.
function sxWireInit(){
    static $ok=false;
    if($ok)return;
    if(!ov_q("SHOW TABLES LIKE 'sx_wire_docs'")){
        // CREATE TABLE commits any open transaction, so isolate it from checkout.
        $db=new mysqli(overal_conf('db_host'),overal_conf('db_user'),overal_conf('db_pass'),tenant_db_name(OVERAL_TENANT_ID));
        $db->query("CREATE TABLE IF NOT EXISTS sx_wire_docs (
            sub CHAR(32) PRIMARY KEY, due BIGINT NOT NULL, tries INT DEFAULT 0,
            sent TEXT, last_send BIGINT DEFAULT 0, INDEX(due)
        ) ENGINE=InnoDB");
        $db->close();
    }
    $ok=true;
}
function sxWireQueue($sub){
    try{
        sxWireInit();
        ov_q('INSERT IGNORE INTO sx_wire_docs(sub,due) VALUES(?,?)','si',$sub,time());
    }catch(Throwable $e){error_log('WireGuard queue unavailable');}
}
function sxWireRead($url,$limit){
    $body='';
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>['Accept: text/html'],
        CURLOPT_WRITEFUNCTION=>function($c,$part)use(&$body,$limit){
            if(strlen($body)+strlen($part)>$limit)return 0;
            $body.=$part;
            return strlen($part);
        }]);
    if(!curl_exec($ch)||curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200)throw new RuntimeException();
    return $body;
}
function sxWireKeys($html,$sub){
    $doc=new DOMDocument();
    if(!@$doc->loadHTML($html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))return [];
    $keys=[];
    foreach($doc->getElementsByTagName('a') as $a){
        if(preg_match('~/'.$sub.'/configs/(wgc-[0-9]+-[0-9]+)$~D',$a->getAttribute('href'),$m))$keys[$m[1]]=true;
    }
    return array_keys($keys);
}
function sxWireOwner($sub){
    $sale=ov_q('SELECT * FROM smile_sales WHERE sub_id=? AND ready=1','s',$sub)[0]??null;
    if(!$sale)return null;
    $uid=ov_q('SELECT userid FROM orders_list WHERE server_id=? AND SHA2(uuid,256)=? AND status=1 LIMIT 1','is',$sale['sid'],$sale['order_key'])[0]['userid']??null;
    if(!$uid && ov_q("SHOW TABLES LIKE 'sx_trials'"))
        $uid=ov_q('SELECT uid FROM sx_trials WHERE url=? AND SHA2(uuid,256)=? AND expires>?','ssi',$sale['url'],$sale['order_key'],time())[0]['uid']??null;
    if(!$uid||!ctype_digit((string)$uid)||!ov_q("SELECT userid FROM users WHERE userid=? AND COALESCE(step,'')<>'banned'",'s',$uid))return null;
    return [(string)$uid,$sale];
}
// Both the authenticated Mini App and the minute worker can pick up a purchase.
// Lock by subscription, and acknowledge each device only after Telegram accepts it.
function sxWireSend($token,$sub,$user=null,$key=''){
    if(!preg_match('/^[a-f0-9]{32}$/D',$sub)||($key!==''&&!preg_match('/^wgc-[0-9]+-[0-9]+$/D',$key)))return false;
    $lock='wire:'.OVERAL_TENANT_ID.':'.$sub;
    sxWireInit();
    if((ov_q('SELECT GET_LOCK(?,0) l','s',$lock)[0]['l']??0)!=1)return false;
    try{
        $row=ov_q('SELECT * FROM sx_wire_docs WHERE sub=?','s',$sub)[0]??null;
        if(!$key&&(!$row||!$row['due']||$row['due']>time()))return false;
        if($user===null && !$key){
            $tries=1+$row['tries'];
            ov_q('UPDATE sx_wire_docs SET tries=?,due=? WHERE sub=?','iis',$tries,$tries>=10?0:time()+min(900,30*$tries),$sub);
        }
        [$uid,$sale]=sxWireOwner($sub)??[null,null];
        if(!$uid||($user!==null&&(string)$user!==$uid)||($key&&$user===null))return false;
        $sources=[$sale['url']];
        if(!(int)$sale['plan_id']){
            try{$sources=sxTrialSources($GLOBALS['connection'],$sale,$sub)?:$sources;}
            catch(mysqli_sql_exception $e){}
        }
        if($key&&!$row)sxWireQueue($sub);
        $done=json_decode($row['sent']??'[]',true)?:[];
        if($key&&($row['last_send']??0)>time()-10)return in_array($key,$done,true);
        $keys=[];
        foreach(array_unique($sources) as $url){
            if(!sxOriginOK($url,$sub,sx_public_sub_base(OVERAL_TENANT_ID).$sub))continue;
            try{$keys=sxWireKeys(sxWireRead($url.'?html=1',16777216),$sub);}
            catch(RuntimeException $e){continue;}
            if($keys)break;
        }
        if(!$keys||($key&&!in_array($key,$keys,true)))return false;
        foreach($key?[$key]:array_diff($keys,$done) as $k){
            $conf=sxWireRead($url.'/configs/'.$k,262144);
            if(!str_contains($conf,'[Interface]')||!str_contains($conf,'[Peer]')||!preg_match('/^\s*PrivateKey\s*=/m',$conf)||str_contains($conf,'<html'))return false;
            $name='wg-'.substr($k,4).'.conf';
            $res=tg($token,'sendDocument',['chat_id'=>$uid,'document'=>new CURLStringFile($conf,$name,'application/octet-stream'),
                'caption'=>"🛡 WireGuard • SmileXray\nفایل را در WireGuard وارد کنید. این فایل شخصی است و نباید در اختیار دیگران قرار بگیرد."]);
            if(empty($res['ok']))return false;
            $done=array_values(array_unique([...$done,$k]));
            ov_q('UPDATE sx_wire_docs SET sent=?,last_send=? WHERE sub=?','sis',json_encode($done),time(),$sub);
        }
        if(!array_diff($keys,$done))ov_q('UPDATE sx_wire_docs SET due=0 WHERE sub=?','s',$sub);
        return true;
    }catch(Throwable $e){error_log('WireGuard delivery deferred');return false;}
    finally{ov_q('SELECT RELEASE_LOCK(?)','s',$lock);}
}
function sxWireTick($token){
    try{
        sxWireInit();
        $start=time();
        foreach(ov_q('SELECT sub FROM sx_wire_docs WHERE due>0 AND due<=? ORDER BY due LIMIT 25','i',$start) as $row){
            if(time()-$start>45)break;
            sxWireSend($token,$row['sub']);
        }
    }catch(Throwable $e){error_log('WireGuard delivery worker unavailable');}
}

function sxOriginOK($url,$id,$public){
    return str_starts_with($url,'https://') && str_ends_with($url,'/'.$id) &&
        filter_var($url,FILTER_VALIDATE_URL) && !preg_match('/[@?#\s]/',$url) &&
        !(strcasecmp(parse_url($url,PHP_URL_HOST),parse_url($public,PHP_URL_HOST))===0 &&
          (parse_url($url,PHP_URL_PORT)?:443)===(parse_url($public,PHP_URL_PORT)?:443) &&
          preg_match('~/(?:s|t/[0-9]+/s)/[a-f0-9]{32}$~D',parse_url($url,PHP_URL_PATH)));
}
// Only an administrator-configured source for this same trial server and
// inbound may be used. Never accept a destination from the HTTP request.
function sxTrialSources($db,$sale,$id){
    if((int)$sale['plan_id']!==0)return [];
    $q=$db->prepare("SELECT t.proto,s.value FROM sx_trials t JOIN setting s ON s.type='sx_trials'
        WHERE t.url=? AND SHA2(t.uuid,256)=? LIMIT 1");
    $q->bind_param('ss',$sale['url'],$sale['order_key']);
    $q->execute();
    $t=$q->get_result()->fetch_assoc();
    if(!$t)return [];
    $rule=json_decode($t['value'],true)['rules'][$t['proto']]??null;
    if(!$rule||(int)$rule['sid']!==(int)$sale['sid'])return [];
    $sources=[rtrim($rule['base'],'/').'/'.$id];
    $q=$db->prepare("SELECT DISTINCT TRIM(TRAILING '/' FROM smile_base) AS base FROM server_plans
        WHERE server_id=? AND active=1 AND price>0 AND smile_base LIKE 'https://%'
        AND (inbound_id=? OR FIND_IN_SET(?,smile_ids)) LIMIT 2");
    $iid=(int)$rule['iid'];
    $q->bind_param('iii',$sale['sid'],$iid,$iid);
    $q->execute();
    $bases=$q->get_result()->fetch_all(MYSQLI_ASSOC);
    if(count($bases)===1)$sources[]=$bases[0]['base'].'/'.$id;
    return $sources;
}
