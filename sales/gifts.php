<?php
if(PHP_SAPI!=='cli')exit;
$root=__DIR__.'/www/overal-bot';
require $root.'/core/master.php';
$t=tenant_get(1);
if(!$t||!tenant_is_active($t))exit;
define('OVERAL_TENANT_ID',1);
define('OVERAL_DATA',tenant_data_dir(1));
$botToken=$t['bot_token'];$admin=$t['admin_id'];
$connection=new mysqli(overal_conf('db_host'),overal_conf('db_user'),overal_conf('db_pass'),tenant_db_name(1));
$connection->set_charset('utf8mb4');
foreach(['ov_tools','xui_compat','smile','trials'] as $name)require_once "$root/settings/$name.php";
if(ov_setting('sx_gifts_enabled','')||!empty(ov_json_setting('sx_trials')['direct']))sxGiftBatch($botToken);

sxJobTick();
sxProbeRecoveries();
sxWireTick($botToken);
