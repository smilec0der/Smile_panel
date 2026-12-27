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
    return (empty($meta['days'])||(float)$meta['days']===(float)$days) &&
        (empty($meta['proto'])||isset(sxProtocols($types)[$meta['proto']]));
}
function sxGroup($cat,$meta,$p){
    $types=sxProtocols(($p['smile_protocols']??'')?:$p['protocol']);
    $key=($meta['proto']??'')?:array_key_first($types);
    $days=(float)$p['days'];
    $label=[7=>'هفتگی',30=>'ماهانه',60=>'دو ماهه',90=>'سه ماهه',365=>'سالانه'][(string)$days]??($days>0?$days.' روزه':'بدون محدودیت زمانی');
    return ['key'=>$cat['id'].'-'.$key.'-'.$days,'name'=>SX_PROTOCOLS[$key][0]??'VPN','icon'=>SX_PROTOCOLS[$key][1]??'','period'=>$label];
}
