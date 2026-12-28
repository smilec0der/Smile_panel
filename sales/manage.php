<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/overal/core/master.php';
function sxInviteUpgrade($db){
    $flag="sx_invite_10000_v1";
    if($db->query("SELECT 1 FROM setting WHERE type='$flag' LIMIT 1")->num_rows)return;
    if(!$db->query("UPDATE setting SET value='10000' WHERE type='INVITE_BANNER_AMOUNT' AND value='3000'"))exit(3);
    if(!$db->query("INSERT INTO setting(type,value) VALUES('$flag','1')"))exit(3);
}
if(($argv[1]??'')==='first'){
    $db=new mysqli(overal_conf('db_host'),overal_conf('db_user'),overal_conf('db_pass'),tenant_db_name(1));
    sxInviteUpgrade($db);
    $db->query("UPDATE setting SET value=JSON_SET(value,'$.miniAppState','on') WHERE type='BOT_STATES'");
    exit;
}
if(($argv[1]??'')==='proxy'){
    $proxy=sxParseProxy(stream_get_contents(STDIN));
    $mode=sxTransport()['mode'];
    sxSaveTransport(compact('proxy','mode'));
    exit;
}
$t=tenant_get(1);
if(!$t)exit(1);
$token=$t['bot_token'];
$action=$argv[1]??'';
if($action==='credentials'){
    [$name,$pass]=json_decode(stream_get_contents(STDIN),true);
    try{sxUpdateLogin(1,$name,$pass);}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(3);}
    exit;
}
if($action==='brand'){
    sxInviteUpgrade(new mysqli(overal_conf('db_host'),overal_conf('db_user'),overal_conf('db_pass'),tenant_db_name(1)));
    overal_q("UPDATE tenants SET title='SmileXray' WHERE id=1 AND LOWER(REPLACE(title,' ','')) IN ('smilevpn','overal','overall')");
    exit;
}
if($action==='check'){
    $result=tg($token,'getChatMember',['chat_id'=>$argv[2],'user_id'=>$t['bot_id']]);
    exit(in_array($result['result']['status']??'',['administrator','creator'],true)?0:1);
}
if($action==='sync'){
    if(empty(tenant_set_webhook($t,false)['ok']))exit(4);
    $menu=['type'=>'web_app','text'=>'🟣 پنل من 🟠','web_app'=>['url'=>tenant_bot_url(1).'settings/miniapp.php']];
    $r=tg($token,'setChatMenuButton',['menu_button'=>json_encode($menu)]);
    exit(!empty($r['ok'])?0:5);
}
if($action==='status'){
    $r=tg($token,'getWebhookInfo');
    if(empty($r['ok']))exit(6);
    echo 'Bot: @'.$t['bot_username']."\nLogin: ".$t['panel_user']."\nPanel: ".tenant_panel_url($t)."\nWebhook: ".$r['result']['url']."\nPending: ".$r['result']['pending_update_count']."\n";
    exit;
}
exit(2);
