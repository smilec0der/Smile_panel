<?php
const SX_PROTOCOLS=['wg-c'=>['WireGuard','wg.png'],'awg'=>['Amnezia','awg.png'],'openvpn'=>['OpenVPN','ov.ico'],'openconnect'=>['Cisco','cisco.svg'],'l2tp'=>['L2TP','l2tp.svg'],'v2ray'=>['V2Ray','v2.png'],'pptp'=>['PPTP',''],'sstp'=>['SSTP',''],'ikev2'=>['IKEv2',''],'tuic'=>['TUIC',''],'hysteria'=>['Hysteria',''],'hysteria2'=>['Hysteria 2',''],'anytls'=>['AnyTLS',''],'naive'=>['Naive','']];
function sxProtocols($raw){
    $types=[];
    foreach(explode(',',strtolower($raw)) as $code){
        $code=trim($code);
        if(in_array($code,['vless','vmess','trojan','shadowsocks'],true))$code='v2ray';
        if(isset(SX_PROTOCOLS[$code]))$types[$code]=SX_PROTOCOLS[$code];
    }
    return $types;
}
function sxValidPlan($meta,$types,$days){
    $wanted=sxProtocols($meta['proto']??'');
    $actual=sxProtocols($types);
    return (empty($meta['days'])||(float)$meta['days']===(float)$days) &&
        !array_diff_key($wanted,$actual) && (empty($meta['exact'])||!$wanted||!array_diff_key($actual,$wanted));
}
function sxNames($types){
    return implode(' + ',array_column(sxProtocols($types),0));
}
function sxMark($p){
    if($p[0]==='V2Ray')return '<img alt="V2" style="width:28px;height:28px;border-radius:8px;object-fit:cover;clip-path:inset(0 round 7px)" src="../assets/smile/v2mark.png">';
    if(!$p[1])return htmlspecialchars($p[0]);
    return '<img style="width:26px;height:26px;object-fit:contain" src="../assets/smile/'.$p[1].'" alt="">';
}
function sxGroup($cat,$meta,$p){
    $types=sxProtocols(($p['smile_protocols']??'')?:$p['protocol']);
    ksort($types);$key=implode('+',array_keys($types));$first=reset($types);
    $days=(float)$p['days'];
    $label=[7=>'هفتگی',30=>'ماهانه',60=>'دو ماهه',90=>'سه ماهه',365=>'سالانه'][(string)$days]??($days>0?$days.' روزه':'بدون محدودیت زمانی');
    return ['key'=>$cat['id'].'-'.$key.'-'.$days,'name'=>implode(' + ',array_column($types,0))?:'VPN','icon'=>$first[1]??'','icons'=>array_values($types),'period'=>$label];
}

// Use the purchased plan's inbound protocols, as in the Mini App catalog.
function sxSaleCategory($title,array $plan){
    $title=trim((string)$title);
    if($title==='')$title='بدون دسته';
    $types=sxProtocols($plan['smile_protocols']??'');
    if(!$types && !empty($plan['catid']) && function_exists('ov_json_setting')){
        $meta=ov_json_setting('sxcat_'.(int)$plan['catid']);
        $types=sxProtocols($meta['proto']??'');
    }
    if(!$types)$types=sxProtocols($plan['protocol']??'');
    $names=[];
    foreach($types as [$name]){
        if(!preg_match('~(?<![a-z0-9])'.preg_quote($name,'~').'(?![a-z0-9])~i',$title))$names[]=$name;
    }
    return $names?$title.' - '.implode(' + ',$names):$title;
}
