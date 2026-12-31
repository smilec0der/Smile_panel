<?php
require_once __DIR__.'/smileOps.php';
require_once __DIR__.'/smileWire.php';
// Smile_panel bridge for Overal. A purchase owns one account and one quota.
function smile_plan_ids($primary, $csv) {
    $out=[];
    foreach (array_merge([(string)$primary],explode(',',(string)$csv)) as $v) {
        $v=trim($v);
        if ($v==='') continue;
        if(!ctype_digit($v) || (int)$v<1 || (int)$v>2147483647) throw new RuntimeException('شناسهٔ ورودی نامعتبر است.');
        $out[(int)$v]=(int)$v;
    }
    if (!$out) throw new RuntimeException('یک ورودی انتخاب کنید.');
    return array_values($out);
}
function smile_validate($ids,$rows) {
    $types=[];
    foreach ($ids as $id) {
        $match=null;
        foreach ($rows as $item) if ((int)$item['id']===$id) {$match=$item; break;}
        if (!$match || empty($match['enable'])) throw new RuntimeException("ورودی $id فعال نیست یا در دسترس نیست.");
        $p=strtolower($match['protocol']);
        if(!in_array($p,['wg-c','awg','openvpn','l2tp','openconnect','vmess','vless','trojan','shadowsocks','sstp','ikev2','pptp','tuic','hysteria','hysteria2','anytls','naive'],true))
            throw new RuntimeException("پروتکل ورودی $id پشتیبانی نمی‌شود.");
        if(in_array($p,['l2tp','pptp','ikev2'],true) && in_array($p,$types,true)) throw new RuntimeException("دو ورودی $p برای یک حساب مجاز نیست.");
        $types[]=$p;
    }
    return $types;
}
function smile_panel_list($sid) {
    [$code,$raw]=xui_call($sid,'GET','/panel/api/inbounds/list');
    $j=json_decode($raw,true);
    if ($code!==200 || empty($j['success']) || !is_array($j['obj'])) throw new RuntimeException('دریافت ورودی‌های Smile_panel ناموفق بود.');
    return $j['obj'];
}
function smile_post_body($ids,$client) {
    $body=http_build_query(['id'=>$ids[0],'settings'=>json_encode(['clients'=>[$client]],JSON_THROW_ON_ERROR)]);
    foreach($ids as $id) $body.='&inboundIds='.(int)$id;
    return $body;
}
function sxDisplaySub($url){
    if(!$url || !preg_match('~/([a-f0-9]{32})$~D',$url,$match) || !function_exists('ov_setting') || !defined('OVERAL_TENANT_ID'))return $url;
    static $shop=null;
    $shop??=ov_setting('sx_sub_host','panel')==='shop';
    return $shop?sx_public_sub_base(OVERAL_TENANT_ID).$match[1]:$url;
}
function smile_link_by_token($token) {
    if (!is_string($token) || $token==='') return null;
    $row=ov_q('SELECT s.url FROM orders_list o JOIN smile_sales s ON s.sid=o.server_id AND s.order_key=SHA2(o.uuid,256) AND s.ready=1 WHERE BINARY o.token=? LIMIT 1','s',$token);
    return sxDisplaySub($row[0]['url']??null);
}
function smile_client($types,$uuid,$email,$cap,$volume,$expiry,$sub,$flow) {
    $pw=bin2hex(random_bytes(14));
    $login='sm'.bin2hex(random_bytes(6));
    $proto=$types[0];
    $id=in_array($proto,['vless','vmess','tuic'],true)?$uuid:(in_array($proto,['wg-c','awg'],true)?$email:$login);
    return ['id'=>$id,'email'=>$email,'enable'=>true,'uuid'=>$uuid,'vpnUsername'=>$login,
        'password'=>$pw,'auth'=>bin2hex(random_bytes(16)),'naiveUsername'=>$login,
        'flow'=>$flow==='None'?'':$flow,'security'=>'auto','totalGB'=>(int)floor((float)$volume*1073741824),
        'expiryTime'=>(int)$expiry,'limitIp'=>0,'userLimitOverride'=>(int)$cap,'subId'=>$sub,'reset'=>0,'tgId'=>0];
}
function smile_create($sid,$key,$primary,$expiry,$remark,$volume,$planId,$trial=null,$custom=null) {
    $plan=$custom??ov_q('SELECT * FROM server_plans WHERE id=? AND server_id=?','ii',$planId,$sid)[0]??null;
    if(!$plan)return (object)['success'=>false,'msg'=>'پلن پیدا نشد.'];
    if(empty($plan['smile_base']))return null;
    $lock='sm:'.substr(hash('sha256',$sid.'|'.$key),0,56);
    try {
        if(!$key || (int)$plan['inbound_id']!==(int)$primary || (int)$plan['limitip']<1 || (int)$plan['limitip']>3 || $volume<0)
            throw new RuntimeException('مشخصات سفارش با پلن هم‌خوانی ندارد.');
        if ((int)(ov_q('SELECT GET_LOCK(?,10) AS locked','s',$lock)[0]['locked']??0)!==1) throw new RuntimeException('درخواست در حال پردازش است.');
        $hash=hash('sha256',$key);
        $prior=ov_q('SELECT * FROM smile_sales WHERE sid=? AND order_key=?','is',$sid,$hash)[0]??null;
        $ids=smile_plan_ids($primary,$plan['smile_ids']);
        $rows=smile_panel_list($sid);
        $types=smile_validate($ids,$rows);
        if($trial!==null){
            if(array_keys(sxProtocols(implode(',',$types)))!==(array)$trial||$volume<=0||$expiry<=time()*1000)throw new RuntimeException();
            $plan['limitip']=1;
        }
        if(implode(',',$types)!==$plan['smile_protocols'])throw new RuntimeException('پروتکل پلن تغییر کرده است.');
        if((int)($prior['ready']??0)===2)throw new RuntimeException('این سرویس قبلاً حذف شده است.');
        if ($prior && ((int)$prior['plan_id']!==(int)$planId || $prior['remark']!==$remark)) throw new RuntimeException('شناسهٔ خرید تکراری است.');
        $sub=$prior['sub_id']??bin2hex(random_bytes(16));
        $url=$prior['url']??(rtrim($plan['smile_base'],'/').'/'.$sub);
        $email=$prior['email']??xui_safe_email($remark,$key);
        if(!$prior){
            $ok=ov_q('INSERT INTO smile_sales(sid,order_key,plan_id,remark,email,sub_id,url) VALUES(?,?,?,?,?,?,?)','isissss',$sid,$hash,$planId,$remark,$email,$sub,$url);
            if($ok!==1) throw new RuntimeException('ثبت سفارش برای صدور سرویس ممکن نشد.');
        }
        if(!smile_matches($rows,$ids,$email,$sub)){
            if(!empty($prior['ready'])) throw new RuntimeException('عضویت مشتری تغییر کرده است. بررسی دستی لازم است.');
            $client=smile_client($types,$key,$email,$plan['limitip'],$volume,$expiry,$sub,$plan['flow']??'');
            $rates=$custom['rates']??($planId&&function_exists('ov_json_setting')?ov_json_setting('sx_rates_'.$planId):[]);
            $client+=array_filter(sxRates($rates),fn($v)=>$v!==null);
            [$code,$raw]=xui_call($sid,'POST','/panel/api/inbounds/addClient',smile_post_body($ids,$client));
            if(!smile_matches(smile_panel_list($sid),$ids,$email,$sub))
                throw new RuntimeException('ایجاد عضویت کامل نشد. حساب را در Clients بررسی کنید. HTTP '.(int)$code);
        }
        if(empty($prior['ready']) && ov_q('UPDATE smile_sales SET ready=1 WHERE sid=? AND order_key=?','is',$sid,$hash)!==1)throw new RuntimeException('ثبت تحویل ناموفق بود.');
        if(empty($custom['gift']) && in_array('wg-c',$types,true) && ($planId || $trial!==null))sxWireQueue($sub);
        $GLOBALS['smile_created'][$sid][$key]=$url;
        $url=sxDisplaySub($url);
        $GLOBALS['smile_names'][$url]=implode(' + ',array_unique(array_map(fn($p)=>['wg-c'=>'WireGuard','openconnect'=>'Cisco','awg'=>'Amnezia','openvpn'=>'OpenVPN'][$p]??strtoupper($p),$types)));

        return (object)['success'=>true,'msg'=>'','obj'=>null];
    }catch(Throwable $e){
        error_log('Smile sale '.(int)$planId.' failed: '.get_class($e));
        return (object)['success'=>false,'msg'=>'خطای ایجاد اشتراک Smile؛ ورودی‌ها و سفارش را بررسی کنید.'];
    }finally{ov_q('SELECT RELEASE_LOCK(?)','s',$lock);}
}
function smile_matches($rows,$ids,$email,$sub){
    $actual=[];
    foreach($rows as $r){
        $cfg=is_array($r['settings'])?$r['settings']:json_decode($r['settings'],true);
        foreach($cfg['clients']??[] as $c){
            if(($c['subId']??'')!==$sub) continue;
            if(($c['email']??'')!==$email || empty($c['enable'])) return false;
            $actual[]=(int)$r['id'];
        }
    }
    sort($actual);sort($ids);
    return $actual===$ids;
}

// A VPN login need not use the shop UUID (WireGuard, L2TP, etc.).
function sxAccountIndex($rows){
    $out=[];
    foreach($rows as $row){
        $settings=is_array($row['settings'])?$row['settings']:json_decode($row['settings'],true);
        $stats=array_column($row['clientStats']??[],null,'email');
        foreach($settings['clients']??[] as $c){
            if(empty($c['email'])||empty($c['subId']))continue;
            $out[$row['id']][$c['subId']]=[$c,$stats[$c['email']]??null,$row['protocol']];
        }
    }
    return $out;
}
// Negative notification codes never overlap scheduled deletion timestamps.
function sxLowQuota($order,$client,$stats,$now){
    $sent=match((int)$order['notif']){-2=>1,-3=>2,-4=>3,default=>0};
    $total=(int)($client['totalGB']??$stats['total']??0);
    $left=(int)($client['expiryTime']??$stats['expiryTime']??0)/1000-$now;
    $lines=[];$flags=$sent;
    if(!($sent&1)&&$total>0&&isset($stats['up'],$stats['down'])){
        $bytes=max(0,$total-$stats['up']-$stats['down']);
        if($bytes*10<=$total){
            $flags|=1;
            $size=$bytes>=1073741824?round($bytes/1073741824,2).' گیگابایت':ceil($bytes/1048576).' مگابایت';
            $lines[]=$bytes?"📦 فقط $size از حجمت مونده.":"📦 حجم سرویس تموم شده.";
        }
    }
    if(!($sent&2)&&$left>0&&$order['pdays']>0&&$left*10<=$order['pdays']*86400){
        $flags|=2;
        $when=$left>=3600?ceil($left/3600).' ساعت':ceil($left/60).' دقیقه';
        $lines[]="⏳ فقط $when از اعتبارت مونده.";
    }
    if(!$lines)return null;
    return [-1-$flags,"⚠️ سرویس ".$order['remark']."\nپلن ".$order['ptitle']."\n".implode("\n",$lines)."\nبرای تمدید همین پلن، روش پرداخت رو انتخاب کن."];
}
function sxWarnOrder($o,$account){
    [$client,$stats]=$account;
    if($client['email']!==$o['sxemail']||!$o['pactive']||$o['pprice']<=0)return;
    $notice=sxLowQuota($o,$client,$stats,time());
    if(!$notice)return;
    [$code,$text]=$notice;
    $keys=['inline_keyboard'=>[[['text'=>'♻️ تمدید همین پلن و پرداخت','callback_data'=>'renewAccount'.$o['id']]]]];
    $r=sendMessage($text,json_encode($keys,JSON_UNESCAPED_UNICODE),null,$o['userid']);
    if(!empty($r->ok)){
        ov_q('UPDATE orders_list SET notif=? WHERE id=? AND notif=? AND expire_date=?','iiii',$code,$o['id'],$o['notif'],$o['expire_date']);
        if(ov_exp_cfg('warnOwner'))sendMessage("👤 ".$o['userid']."\n".$text,null,null,$GLOBALS['admin']);
    }
}

function sxRenewAccount($sid,$iid,$uuid,$gb,$days){
    try{
        $sale=ov_q('SELECT email,sub_id FROM smile_sales WHERE sid=? AND order_key=SHA2(?,256) AND ready=1','is',$sid,$uuid)[0]??null;
        if(!$sale)throw new RuntimeException();
        $account=sxAccountIndex(smile_panel_list($sid))[$iid][$sale['sub_id']]??null;
        if(!$account||$account[0]['email']!==$sale['email'])throw new RuntimeException();
        [$c,$stats,$protocol]=$account;
        $field=sxClientField($protocol);
        if(empty($c[$field])||$gb<0||$days<0)throw new RuntimeException();
        $keep=ov_flag('renewCumulative');
        $now=time()*1000;
        $c['expiryTime']=$days>0?max($now,$keep?(int)($c['expiryTime']??0):0)+$days*86400000:0;
        $used=(int)($stats['up']??0)+(int)($stats['down']??0);
        $c['totalGB']=$gb>0?(int)floor($gb*1073741824)+($keep?max((int)($c['totalGB']??0),$used):0):0;
        $c['enable']=true;
        $post=function($path,$body)use($sid){
            [$code,$raw]=xui_call($sid,'POST','/panel/api/inbounds/'.$path,$body);
            if($code!==200||empty(json_decode($raw,true)['success']))throw new RuntimeException();
        };
        // Omitting inboundIds preserves the existing membership set.
        $post('updateClient/'.rawurlencode($c[$field]),http_build_query(['id'=>$iid,'settings'=>json_encode(['clients'=>[$c]],JSON_THROW_ON_ERROR)]));
        if(!$keep)$post((int)$iid.'/resetClientTraffic/'.rawurlencode($sale['email']),'');
        return (object)['success'=>true,'expiry'=>(int)($c['expiryTime']/1000)];
    }catch(Throwable $e){
        return (object)['success'=>false,'msg'=>'تمدید در پنل تأیید نشد. وضعیت سرویس را با پشتیبانی بررسی کنید.'];
    }
}

// Lock invoice and order before applying a paid renewal. No second account.
function sxSettleRenewal($hash,$actor,$card){
    global $connection;
    $connection->begin_transaction();
    try{
        $p=ov_q("SELECT * FROM pays WHERE BINARY hash_id=? AND type='RENEW_ACCOUNT' FOR UPDATE",'s',$hash)[0]??null;
        if(!$p||(!$card&&(string)$p['user_id']!==(string)$actor)||$p['state']!==($card?'have_sent':'pending')||$p['price']<0)throw new RuntimeException();
        $uid=$p['user_id'];
        $o=ov_q("SELECT o.*,p.days,p.volume FROM orders_list o JOIN server_plans p ON p.id=o.fileid AND p.server_id=o.server_id
            WHERE o.id=? AND o.userid=? AND o.status=1 AND p.active=1 FOR UPDATE",'is',$p['plan_id'],$uid)[0]??null;
        if(!$o)throw new RuntimeException();
        if((xui_server($o['server_id'])['username']??'')!=='smile-token'){
            $connection->rollback();return;
        }
        if(!ov_q('SELECT sid FROM smile_sales WHERE sid=? AND order_key=SHA2(?,256) AND ready=1 FOR UPDATE','is',$o['server_id'],$o['uuid']))throw new RuntimeException();
        if(!$card&&$p['price']>0&&ov_q('UPDATE users SET wallet=wallet-? WHERE userid=? AND wallet>=?','isi',$p['price'],$uid,$p['price'])!==1)
            throw new DomainException('موجودی کیف پول کافی نیست.');
        if(ov_q('UPDATE pays SET state=? WHERE id=?','si',$card?'approved':'paid_with_wallet',$p['id'])!==1)throw new RuntimeException();
        $r=sxRenewAccount($o['server_id'],$o['inbound_id'],$o['uuid'],$o['volume'],$o['days']);
        if(!$r->success)throw new RuntimeException();
        if(!is_int(ov_q('UPDATE orders_list SET expire_date=?,notif=0 WHERE id=?','ii',$r->expiry,$o['id'])))throw new RuntimeException();
        ov_q('INSERT INTO increase_order VALUES(NULL,?,?,?,?,?,?)','siisii',$uid,$o['server_id'],$o['inbound_id'],$o['remark'],$p['price'],time());
        ov_q("DELETE FROM setting WHERE type=CONCAT('sx_end_', (SELECT sub_id FROM smile_sales WHERE sid=? AND order_key=SHA2(?,256)))",'is',$o['server_id'],$o['uuid']);
        $connection->commit();
    }catch(Throwable $e){
        $connection->rollback();
        alert($e instanceof DomainException?$e->getMessage():'تمدید انجام نشد یا فاکتور قبلاً بررسی شده. وضعیت سرویس را بررسی کنید.',true);
        exit;
    }
    sendMessage("✅ سرویس ".$o['remark']." با همان لینک تمدید شد.",null,null,$uid);
    if($card)editKeys(json_encode(['inline_keyboard'=>[]]));
    ov_buy_report('renew',$uid,$p['price'],$card?'card':'wallet',$hash,['plan_id'=>$o['fileid'],'remark'=>$o['remark'],'volume'=>$o['volume'],'days'=>$o['days']]);
    exit;
}
