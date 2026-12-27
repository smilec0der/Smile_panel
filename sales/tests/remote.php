<?php
// Only the shop persistence is stubbed. All HTTPS operations reach the real Go handlers.
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../overal/settings/smile.php';
require __DIR__.'/../overal/settings/xui_compat.php';
require __DIR__.'/../overal/core/xui_login.php';
define('OVERAL_DATA',dirname(ini_get('curl.cainfo')));
$connection=new class {
    function prepare($sql){return $this;}
    function bind_param($types,$sid){if($sid!==2)throw new RuntimeException("Wrong destination");}
    function execute(){}
    function get_result(){return $this;}
    function fetch_assoc(){return ['username'=>'smile-token','password'=>str_repeat('a',64),'panel_url'=>$GLOBALS['argv'][1]];}
    function close(){}
};
function ov_q($sql,$types,...$a) {
    global $argv;
    if(str_contains($sql,'server_plans'))return [['inbound_id'=>$argv[2],'limitip'=>1,'smile_base'=>'https://remote.example/sub/', 'smile_protocols'=>'vless,vmess','smile_ids'=>$argv[2].','.$argv[3]]];
    if(str_contains($sql,'GET_LOCK'))return [['locked'=>1]];
    if(str_starts_with($sql,'SELECT * FROM smile_sales'))return [];
    return 1;
}
if(!xui_test_login($argv[1],'smile-token',str_repeat('a',64))['ok'])throw new Exception('Token rejected');
$list=json_decode(xui_legacy(2,'/panel/inbound/list',[]),true);
if(empty($list['success']) || count($list['obj'])!==2)throw new Exception('Invalid inventory');
$res=smile_create(2,'a727fb5d-abda-4c7f-b9d0-46353b857efd',(int)$argv[2],1900000000000,'remote-test',5,4);
if(!$res->success)throw new Exception('Provisioning failed');
echo "Provisioned remote customer on both inbounds\n";
