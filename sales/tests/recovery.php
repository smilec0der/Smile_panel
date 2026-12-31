<?php
define('OVERAL_DATA',sys_get_temp_dir().'/recovery-'.bin2hex(random_bytes(8)));
require __DIR__.'/../overal/settings/xui_compat.php';
$admin=99;
$connection=new class {
    function prepare($sql){return $this;}
    function bind_param(...$args){}
    function execute(){}
    function get_result(){return $this;}
    function fetch_assoc(){return ['username'=>'smile-token','panel_url'=>'https://example.org'];}
    function close(){}
};
$messages=[];
function overal_bot_call($m,$data){
    global $messages,$fail;
    $messages[]=$data['text'];
    return (object)['ok'=>empty($fail)];
}
xui_mark_offline(1,'timeout');
xui_mark_offline(1,'timeout');
if(count($messages)!==1||!xui_is_offline(1)||xui_session(1)['ok'])exit(1);
$fail=true;
xui_mark_online(1);
if(xui_is_offline(1)||empty(xui_state(1)['offline_until']))exit(2);
$fail=false;
xui_mark_online(1);
xui_mark_online(1);
if(count($messages)!==3||!str_contains($messages[2],'برقرار')||isset(xui_state(1)['alerted']))exit(3);
foreach(glob(OVERAL_DATA.'/xui/*') as $f)unlink($f);
rmdir(OVERAL_DATA.'/xui');rmdir(OVERAL_DATA);
