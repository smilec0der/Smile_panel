<?php
require __DIR__.'/../overal/settings/ov_receipt.php';
$admin=9;
function jdate($fmt){return 'test';}
function ov_q($sql,...$args){
    global $category;
    if(str_contains($sql,'server_plans') && str_contains($sql,'server_categories') && $args===['i',7])
        return [['title'=>'50 GB','category_title'=>$category]];
    return [];
}
function sendMessage($message,$keys,$mode,$target){
    global $report;
    if($target!==9 || $mode!=='HTML')exit(1);
    $report=$message;
}
foreach(['WG & VPN'=>'WG &amp; VPN',''=>'بدون دسته'] as $category=>$expected){
    ov_buy_report('buy',11,50000,'wallet','',['plan_id'=>7]);
    if(!str_contains($report,"دسته: $expected\n▫️ پلن: 50 GB"))exit(2);
}
ov_buy_report('wallet',11,10000,'card','');
if(str_contains($report,'دسته:'))exit(3);
