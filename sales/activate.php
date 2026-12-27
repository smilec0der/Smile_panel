<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/overal/core/master.php';
function ensure($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$t=tenant_get(1);
if(!$t){
    echo "Admin Telegram numeric ID: ";
    $admin=trim(fgets(STDIN));
    ensure(preg_match('/^[1-9][0-9]{0,15}$/D',$admin),'Invalid ID');
    echo "New bot token (hidden): ";
    ensure(stream_isatty(STDIN),'Interactive terminal required');
    system('stty -echo',$status);ensure(!$status,'Cannot hide input');
    try{$token=trim(fgets(STDIN));}finally{system('stty echo');echo PHP_EOL;}
    ensure(preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D',$token),'Bad token');
    $r=tg($token,'getMe');ensure(!empty($r['ok']),'Telegram getMe failed');
    $me=$r['result'];
    $hook=tg($token,'getWebhookInfo');
    ensure(!empty($hook['ok']) && empty($hook['result']['url']),'Use a new bot without an existing webhook');
    ensure(overal_q("INSERT INTO tenants(id,title,bot_token,bot_id,bot_username,bot_name,admin_id,plan,status,expires_at,webhook_secret) VALUES(1,'SmileXray',?,?,?,?,?,'premium','active','2099-12-31',?)",'ssssss',$token,$me['id'],$me['username'],$me['first_name'],$admin,bin2hex(random_bytes(26)))===1,'Cannot register bot');
    $t=tenant_get(1);
}
[$u,$p]=tenant_panel_creds(1);
ensure($p!=='' && $u!=='','No panel credentials');
echo tenant_panel_url($t)."\nLogin: $u\nPassword: $p\n";
ensure(!empty(tenant_set_webhook($t,false)['ok']),'Webhook failed');
$menu=['type'=>'web_app','text'=>'🟣 پنل من 🟠','web_app'=>['url'=>tenant_bot_url(1).'settings/miniapp.php']];
ensure(!empty(tg($t['bot_token'],'setChatMenuButton',['menu_button'=>json_encode($menu)])['ok']),'Menu failed');
echo "Telegram menu and message delivery configured.\n";
