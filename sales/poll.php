<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/www/overal-bot/core/master.php';
if(sxTransport()['mode']!=='poll')exit;
$base=overal_conf('data_dir');
$lock=fopen($base.'/poll.lock','c');
if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit;
$t=tenant_get(1);
if(!$t)exit;
$url=tenant_bot_url(1).'bot.php';
$u=parse_url($url);
if(($u['scheme']??'')!=='https')exit(1);
$file=$base.'/poll-offset-'.$t['bot_id'];
$offset=(int)@file_get_contents($file);
$end=time()+600;
while(time()<$end && sxTransport()['mode']==='poll'){
    $result=tg($t['bot_token'],'getUpdates',['timeout'=>20,'offset'=>$offset,'limit'=>10],32);
    if(empty($result['ok'])){sleep(5);continue;}
    foreach($result['result'] as $event){
        if(sxTransport()['mode']!=='poll')exit;
        $ch=curl_init($url);
        curl_setopt_array($ch,[CURLOPT_POSTFIELDS=>json_encode($event),CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Telegram-Bot-Api-Secret-Token: '.$t['webhook_secret']],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>120,CURLOPT_RESOLVE=>[$u['host'].':'.($u['port']??443).':127.0.0.1'],CURLOPT_PROXY=>'']);
        if(curl_exec($ch)===false||curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200)exit(1);
        $offset=(int)$event['update_id']+1;
        if(!file_put_contents($file.'.tmp',(string)$offset)||!rename($file.'.tmp',$file))exit(1);
    }
}
