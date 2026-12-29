<?php
require_once __DIR__.'/catalog.php';
function sxChannel($uid){
    global $botToken,$admin;
    if((string)$uid===(string)$admin)return '';
    $path=overal_conf('data_dir').'/restored-channel';
    if(!is_file($path))$path='/etc/smile-shop/channel';
    $ch=is_file($path)?trim(file_get_contents($path)):'off';
    $channels=function_exists('ov_lock_channels')?ov_lock_channels():[];
    if($ch!=='off')array_unshift($channels,$ch);
    foreach(array_unique($channels) as $channel){
        $m=tg($botToken,'getChatMember',['chat_id'=>$channel,'user_id'=>$uid],6)['result']??[];
        $status=$m['status']??'';
        if(in_array($status,['member','administrator','creator'],true)||($status==='restricted'&&!empty($m['is_member'])))continue;
        return str_starts_with($channel,'@')?'https://t.me/'.substr($channel,1):(ov_cfg2('lockLink_'.$channel,'')?:'https://t.me/');
    }
    return '';
}
function sxCard($uid,$act,$out){
    global $from_id,$botToken,$admin,$connection;
    $from_id=$uid;
    $hash=(string)($_POST['hash']??'');
    $p=ov_q("SELECT id,price,type,plan_id,agent_count FROM pays WHERE user_id=? AND BINARY hash_id=? AND type IN ('INCREASE_WALLET','BUY_SUB','RENEW_ACCOUNT') AND state='pending' AND request_date>=? LIMIT 1",'ssi',$uid,$hash,time()-86400)[0]??null;
    if(!$p||$p['price']<=0||!ov_card_ok())$out(['error'=>'فاکتور معتبر نیست یا پرداخت کارت به کارت غیرفعال است.'],400);
    $renew=$p['type']==='RENEW_ACCOUNT';
    $buy=$renew||$p['type']==='BUY_SUB';
    $planId=$renew?(ov_q('SELECT fileid FROM orders_list WHERE id=? AND userid=? AND status=1','is',$p['plan_id'],$uid)[0]['fileid']??0):$p['plan_id'];
    $title='';
    if($buy){
        $plan=ov_q("SELECT p.title,p.catid,p.smile_protocols,p.protocol,c.title AS category_title,p.inbound_id,p.acount,s.ucount FROM server_plans p JOIN server_info s ON s.id=p.server_id LEFT JOIN server_categories c ON c.id=p.catid WHERE p.id=? AND p.active=1 AND s.active=1 AND s.state=1",'i',$planId)[0]??null;
        if(!$plan||(!$renew&&($plan['inbound_id']?$plan['acount']:$plan['ucount'])<max(1,(int)$p['agent_count'])))$out(['error'=>'ظرفیت این سرویس در دسترس نیست. اگر واریز کرده‌اید با پشتیبانی تماس بگیرید.'],409);
        $title=($renew?'تمدید ':'').mb_substr($plan['title'],0,100);
        if($act==='sxReceipt'&&(int)($_POST['amount']??0)!==(int)$p['price'])$out(['error'=>'مبلغ فاکتور تغییر کرده است.'],409);
    }
    $keys=ov_json_setting('PAYMENT_KEYS');
    $num=trim($keys['bankAccount']??'');$holder=trim($keys['holderName']??'');
    if($num==='')$out(['error'=>'شماره کارت تنظیم نشده است.'],400);
    if($act==='sxCard')$out(['purchase'=>$buy,'title'=>$title,'num'=>$num,'holder'=>$holder,'amount'=>(int)$p['price']]);
    if(($_POST['num']??'')!==$num)$out(['error'=>'شماره کارت تغییر کرده است. با پشتیبانی تماس بگیرید.'],409);
    $f=$_FILES['receipt']??[];
    $path=$f['tmp_name']??'';
    $im=is_uploaded_file($path)?@getimagesize($path):false;
    if(!$im||!in_array($im[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true)||$f['size']>5000000||$im[0]+$im[1]>10000)
        $out(['error'=>'عکس PNG یا JPG حداکثر ۵ مگابایت بفرستید.'],400);
    $connection->begin_transaction();
    try{
        if(ov_q("UPDATE pays SET state='have_sent' WHERE id=? AND state='pending' AND user_id=? AND price=? AND type=?",'isis',$p['id'],$uid,$p['price'],$p['type'])!==1)throw new RuntimeException();
        $category=$buy?sxSaleCategory(mb_substr($plan['category_title']??'',0,100),$plan):'';
        $cap=($buy?($renew?'♻️ تمدید':'🛍 خرید')." سرویس SmileXray\nدسته: ".($category!==''?$category:'بدون دسته')."\nپلن: $title":"💳 شارژ کیف پول SmileXray")."\nشناسه کاربر $uid\nمبلغ ".number_format($p['price'])." تومان\nکارت $num\nفاکتور ".$p['id'];
        $keyboard=['inline_keyboard'=>[[['text'=>'رد رسید','callback_data'=>'ovRej'.$hash],['text'=>$renew?'تأیید تمدید':($buy?'تأیید و تحویل سرویس':'تأیید و شارژ'),'callback_data'=>($renew?'approveRenewAcc':($buy?'accept':'approvePayment')).$hash]]]];
        $r=tg($botToken,'sendPhoto',['chat_id'=>$admin,'photo'=>new CURLFile($path,$im['mime'],'receipt.'.($im[2]===2?'jpg':'png')),'caption'=>$cap,'reply_markup'=>json_encode($keyboard)]);
        if(empty($r['result']['message_id']))throw new RuntimeException();
        if(ov_q("UPDATE pays SET message_id=?,chat_id=? WHERE id=?",'isi',$r['result']['message_id'],(string)$admin,$p['id'])!==1)throw new RuntimeException();
        $connection->commit();
    }catch(Throwable $e){$connection->rollback();$out(['error'=>'رسید ارسال نشد یا قبلاً ارسال شده. وضعیت فاکتور را بررسی کنید.'],409);}
    $out(['ok'=>true]);
}
function sxApprove($hash){
    return ov_q("UPDATE pays p JOIN users u ON u.userid=p.user_id SET p.state='approved',u.wallet=u.wallet+p.price WHERE p.hash_id=? AND p.type='INCREASE_WALLET' AND p.state='have_sent' AND p.price>0",'s',$hash)===2;
}
