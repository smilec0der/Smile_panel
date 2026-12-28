<?php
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
    return $shop?tenant_bot_url(OVERAL_TENANT_ID).'s/'.$match[1]:$url;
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
            [$code,$raw]=xui_call($sid,'POST','/panel/api/inbounds/addClient',smile_post_body($ids,$client));
            if(!smile_matches(smile_panel_list($sid),$ids,$email,$sub))
                throw new RuntimeException('ایجاد عضویت کامل نشد. حساب را در Clients بررسی کنید. HTTP '.(int)$code);
        }
        if(empty($prior['ready']) && ov_q('UPDATE smile_sales SET ready=1 WHERE sid=? AND order_key=?','is',$sid,$hash)!==1)throw new RuntimeException('ثبت تحویل ناموفق بود.');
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
