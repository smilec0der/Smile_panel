<?php
function sxTransportFile(){return overal_conf('data_dir').'/telegram-transport.json';}
function sxTransport(){
    if(isset($GLOBALS['sx_candidate']))return $GLOBALS['sx_candidate'];
    $path=sxTransportFile();
    if(!is_file($path))return ['proxy'=>'','mode'=>'webhook'];
    if(is_link($path))throw new RuntimeException('Invalid transport path');
    return json_decode(file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
}
function sxParseProxy($value){
    $v=trim($value);
    if($v==='')return '';
    $u=parse_url($v);
    if(!$u||!in_array($u['scheme']??'',['http','https','socks5','socks5h'],true)||
       empty($u['host'])||empty($u['port'])||isset($u['query'])||isset($u['fragment'])||!empty($u['path'])||
       preg_match('~[\s\\\\]~',$v)||strlen($v)>1024)throw new RuntimeException('آدرس پروکسی و پورت را بررسی کنید.');
    return preg_replace('~^socks5://~','socks5h://',$v);
}
function sxSaveTransport($cfg){
    $file=sxTransportFile();
    $temp=tempnam(dirname($file),'tg-');
    if(!$temp||!file_put_contents($temp,json_encode($cfg,JSON_THROW_ON_ERROR))||!chmod($temp,0600))throw new RuntimeException('خطای ذخیره تنظیمات');
    if(PHP_SAPI==='cli' && fileowner($temp)===0){chown($temp,'smilebot');chgrp($temp,'smilebot');}
    if(!rename($temp,$file))throw new RuntimeException('خطای ذخیره تنظیمات');
}
function sxTelegramCurl($ch){
    $p=sxTransport()['proxy'];
    if($p!=='')curl_setopt_array($ch,[CURLOPT_PROXY=>sxParseProxy($p),CURLOPT_NOPROXY=>'',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    return $ch;
}
function sxTelegramGet($url){
    $ch=sxTelegramCurl(curl_init($url));
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>45,CURLOPT_FAILONERROR=>true]);
    return curl_exec($ch);
}
function sxSetTransport($cfg,$t){
    $old=sxTransport();
    $GLOBALS['sx_candidate']=$cfg;
    try{
        $me=tg($t['bot_token'],'getMe');
        if(empty($me['ok'])||($me['result']['id']??null)!=$t['bot_id'])throw new RuntimeException('تست ارتباط با تلگرام موفق نبود؛ تنظیمات قبلی حفظ شد.');
        if(empty(tenant_set_webhook($t,false)['ok']))throw new RuntimeException('تغییر روش دریافت پیام انجام نشد.');
        try{sxSaveTransport($cfg);}catch(Throwable $e){$GLOBALS['sx_candidate']=$old;tenant_set_webhook($t,false);throw $e;}
    }finally{unset($GLOBALS['sx_candidate']);}
}
