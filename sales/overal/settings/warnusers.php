<?php
include_once '../baseInfo.php';
include_once '../config.php';
$time = time();

if(file_exists(OVERAL_DATA . "/warnOffset.txt")) $warnOffset = file_get_contents(OVERAL_DATA . "/warnOffset.txt");
else $warnOffset = 0;
$limit = 50;

$stmt = $connection->prepare("SELECT o.*,p.days pdays,p.title ptitle,p.price pprice,p.active pactive,s.email sxemail,s.sub_id sxsub
 FROM orders_list o LEFT JOIN server_plans p ON p.id=o.fileid AND p.server_id=o.server_id
 LEFT JOIN smile_sales s ON s.sid=o.server_id AND s.order_key=SHA2(o.uuid,256) AND s.ready=1 AND s.plan_id=p.id
 WHERE o.status=1 AND o.notif BETWEEN -4 AND 0 ORDER BY o.server_id,o.id LIMIT ? OFFSET ?");
$stmt->bind_param("ii", $limit, $warnOffset);
$stmt->execute();
$orders = $stmt->get_result();
$stmt->close();

if($orders){
    if($orders->num_rows>0){
        while ($order = $orders->fetch_assoc()){
            $send = false;
    	    $from_id = $order['userid'];
    	    $token = $order['token'];
            $remark = $order['remark'];
            $uuid = $order['uuid']??"0";
            $server_id = $order['server_id'];
            $inbound_id = $order['inbound_id'];
            $links_list = $order['link']; 
            $notif = $order['notif'];
            $expiryTime = "";
            $amount = $order['amount'];

        	$stmt = $connection->prepare("SELECT * FROM `server_config` WHERE `id` = ?");
        	$stmt->bind_param('i', $server_id);
        	$stmt->execute();
        	$serverConfig = $stmt->get_result()->fetch_assoc();
        	$stmt->close();
        	$serverType = $serverConfig['type'];
            $panel_url = $serverConfig['panel_url'];

            
            if(!empty($order['sxsub']) && $order['amount']>0){
                if(($sxSid??null)!==$server_id){
                    $sxSid=$server_id;
                    try{$sxIndex=sxAccountIndex(smile_panel_list($server_id));}
                    catch(Throwable $e){$sxIndex=[];}
                }
                $account=$sxIndex[$inbound_id][$order['sxsub']]??null;
                if(!$account)continue;
                if(!empty($account[0]['enable'])&&($account[1]['enable']??true)){
                    sxWarnOrder($order,$account);
                    continue;
                }
                $found=true;$enable=false;
            }else{
            $found = false;
            $logedIn = false;
            
            if($serverType == "marzban"){
                $info = getMarzbanUser($server_id, $remark);
                if(isset($info->username)){
                    $found = true;
                    $logedIn = true;
                    $total = $info->data_limit;
                    $totalLeft = $total - $info->used_traffic;
                    $expiryTime = $info->expire;
                    $enable = $info->status == "active"?true:false;
                }elseif(isset($info->detail)){
                    if($info->detail == "User not found") $logedIn = true;
                }
            }else{
                $response = getJson($server_id); 
                if($response->success){
                    $response = $response->obj;
                    $logedIn = true;
                    foreach($response as $row){
                        if($inbound_id == 0) { 
                            $clients = json_decode($row->settings)->clients;
                            if($clients[0]->id == $uuid || $clients[0]->password == $uuid) {
                                $found = true;
                                $total = $row->total;
                                $up = $row->up;
                                $down = $row->down;
                                $expiryTime = substr($row->expiryTime, 0, -3);
                                $enable = $row->enable;
                                break;
                            }
                        }else{
                            if($row->id == $inbound_id) {
                                $settings = json_decode($row->settings, true); 
                                $clients = $settings['clients'];
                                
                                $clientsStates = $row->clientStats;
                                foreach($clients as $key => $client){
                                    if($client['id'] == $uuid || $client['password'] == $uuid){
                                        $found = true;
                                        $email = $client['email'];
                                        $emails = array_column($clientsStates,'email');
                                        $emailKey = array_search($email,$emails);
                                        
                                        $total = $client['totalGB'];
                                        $up = $clientsStates[$emailKey]->up;
                                        $enable = $clientsStates[$emailKey]->enable;
                                        $down = $clientsStates[$emailKey]->down; 
                                        $expiryTime = substr($clientsStates[$emailKey]->expiryTime, 0, -3);
                                        break;
                                    }
                                }
                            }
                        }
                    }
                    $totalLeft = $total - $up - $down;
                }
            }
            if(!$found) continue;
            }
            
            $leftgb = round( ($totalLeft) / 1073741824, 2);
            if($enable && $notif == 0){
                // warning: N days or N GB before the end (تنظیمات کرونجاب ← هشدار اتمام)
                $send = "";
                $ovWarnD = ov_exp_cfg('warnDays'); $ovWarnG = ov_exp_cfg('warnGB');
                if($ovWarnD > 0 && (int)$expiryTime > 0 && $expiryTime < time() + 86400 * $ovWarnD) $send = "روز";
                elseif($ovWarnG > 0 && (float)$total > 0 && $leftgb < $ovWarnG) $send = "گیگ";
                if($send != ""){
                    $ovLeft = $send == "روز" ? (($ovH = ($expiryTime - time()) / 3600) < 24 ? max(1, ceil($ovH)) . " ساعت" : ceil($ovH / 24) . " روز") : max(0, $leftgb) . " گیگ";
                    $msg = "💡 کاربر گرامی،
از سرویس $remark تنها $ovLeft باقی مانده است.
می‌توانید از بخش «کانفیگ‌های من» سرویس را تمدید کنید یا سرویس جدید بخرید.";
                    sendMessage($msg, json_encode(['inline_keyboard' => [[['text' => trim($buttonValues['renew_config'] ?? '♻ تمدید سرویس'), 'callback_data' => 'renewAccount' . $order['id']]]]]), null, $from_id);
                    if (!empty(ov_exp_cfg('warnOwner'))) sendMessage("⏳ هشدار اتمام\n👤 <code>$from_id</code> · <code>" . htmlspecialchars($remark) . "</code>\nباقی‌مانده: $ovLeft", null, 'HTML', $admin);

                    $stmt = $connection->prepare("UPDATE `orders_list` SET `notif`= -1 WHERE `uuid`=?");
                    $stmt->bind_param("s", $uuid);
                    $stmt->execute();
                    $stmt->close();
                }
            }elseif(!$enable){
                $ovDelD = ov_exp_cfg('deleteDays');
                if($ovDelD <= 0) continue;   // ended services are kept (set in the bot: تنظیمات اتمام سرویس)
                $newTIme = $time + 86400 * $ovDelD;

                $stmt = $connection->prepare("UPDATE `orders_list` SET `notif`= ? WHERE `uuid`=?");
                $stmt->bind_param("is", $newTIme, $uuid);
                $stmt->execute();
                $stmt->close();
            }
        }
        file_put_contents(OVERAL_DATA . "/warnOffset.txt", $warnOffset + $limit);
    }else unlink(OVERAL_DATA . '/warnOffset.txt');
}


$stmt = $connection->prepare("SELECT * FROM `orders_list` WHERE `status`=1 AND `notif` > 0 AND `notif` < ? LIMIT 50");
$stmt->bind_param("i", $time);
$stmt->execute();
$orders = $stmt->get_result();
$stmt->close();

if($orders){
    if($orders->num_rows>0){
        while ($order = $orders->fetch_assoc()){
            $send = false;
    	    $from_id = $order['userid'];
    	    $token = $order['token'];
            $remark = $order['remark'];
            $uuid = $order['uuid']??"0";
            $server_id = $order['server_id'];
            $inbound_id = $order['inbound_id'];
            $links_list = $order['link']; 
            $notif = $order['notif'];
            
        	$stmt = $connection->prepare("SELECT * FROM `server_config` WHERE `id` = ?");
        	$stmt->bind_param('i', $server_id);
        	$stmt->execute();
        	$serverConfig = $stmt->get_result()->fetch_assoc();
        	$stmt->close();
        	$serverType = $serverConfig['type'];
            $panel_url = $serverConfig['panel_url'];

            $found = false;
            $logedIn = false;
            
            if($serverType == "marzban"){
                $info = getMarzbanUser($server_id, $remark);
                if(isset($info->username)){
                    $found = true;
                    $logedIn = true;
                    $total = $info->data_limit;
                    $totalLeft = $total - $info->used_traffic;
                    $expiryTime = $info->expire;
                    $enable = $info->status == "active"?true:false;
                }elseif(isset($info->detail)){
                    if($info->detail == "User not found") $logedIn = true;
                }
            }else{
                $response = getJson($server_id); 
                if($response->success){
                    $logedIn = true;
                    $response = $response->obj;
                    foreach($response as $row){
                        if($inbound_id == 0) {
                            $clients = json_decode($row->settings)->clients;
                            if($clients[0]->id == $uuid || $clients[0]->password == $uuid) {
                                $total = $row->total;
                                $up = $row->up;
                                $down = $row->down;
                                $expiryTime = substr($row->expiryTime, 0, -3);
                                $enable = $row->enable;
                                $found = true;
                                break;
                            }
                        }else{
                            if($row->id == $inbound_id) {
                                $settings = json_decode($row->settings, true); 
                                $clients = $settings['clients'];
                                
                                
                                $clientsStates = $row->clientStats;
                                foreach($clients as $key => $client){
                                    if($client['id'] == $uuid || $client['password'] == $uuid){
                                        $email = $client['email'];
                                        $emails = array_column($clientsStates,'email');
                                        $emailKey = array_search($email,$emails);
                                        
                                        $total = $client['totalGB'];
                                        $up = $clientsStates[$emailKey]->up;
                                        $enable = $clientsStates[$emailKey]->enable;
                                        $down = $clientsStates[$emailKey]->down; 
                                        $expiryTime = substr($clientsStates[$emailKey]->expiryTime, 0, -3);
                                        $found = true;
                                        break;
                                    }
                                }
                            }
                        }
                    } 
                    $totalLeft = $total - $up - $down;
                }
            }
            
            if(!$found && !$logedIn) continue;
            
            $leftgb = round( ($totalLeft) / 1073741824, 2);
            if($expiryTime <= time()) $send = true; elseif($leftgb <= 0) $send = true;
            if($send){
                if($serverType == "marzban") $res = deleteMarzban($server_id, $remark);
                else{if($inbound_id > 0) $res = deleteClient($server_id, $inbound_id, $uuid, 1); else $res = deleteInbound($server_id, $uuid, 1); }
        		if(!is_null($res)){
                    // «🔋|💰 حذف خودکار کانفیگ» to the customer and to the owner
                    $ovU = $connection->query("SELECT * FROM `users` WHERE `userid` = '" . $connection->real_escape_string((string)$from_id) . "'")->fetch_assoc() ?: [];
                    $ovP = $connection->query("SELECT * FROM `server_plans` WHERE `id` = " . (int)$order['fileid'])->fetch_assoc() ?: [];
                    $ovUser = trim((string)($ovU['username'] ?? ''));
                    $msg = strtr($mainValues['config_automate_deleted'] ?? '🔋|💰 حذف خودکار کانفیگ REMARK', [
                        'USER-ID' => $from_id, 'FIRSTNAME' => htmlspecialchars((string)($ovU['name'] ?? '')),
                        'USERNAME' => ($ovUser !== '' && $ovUser !== 'ندارد') ? '@' . htmlspecialchars(ltrim($ovUser, '@')) : '—',
                        'REMARK' => htmlspecialchars($remark), 'VOLUME' => (string)($ovP['volume'] ?? '—'), 'DAYS' => (string)($ovP['days'] ?? '—'),
                        'LEFTMB' => (float)$total > 0 ? max(0, round($totalLeft / 1048576)) . ' MB' : 'نامحدود',
                        'EXPIRYDAY' => (int)$expiryTime > 0 ? max(0, (int)ceil(($expiryTime - time()) / 86400)) : '—',
                    ]) . "\n\n" . jdate('Y/m/d H:i:s');
                    sendMessage($msg, null, 'HTML', $from_id);
                    sendMessage($msg, null, 'HTML', $admin);
                    $stmt = $connection->prepare("DELETE FROM `orders_list` WHERE `uuid`=?");
                    $stmt->bind_param("s", $uuid);
                    $stmt->execute();
                    $stmt->close();
                    continue;
        		}
            }                
            else{
                $stmt = $connection->prepare("UPDATE `orders_list` SET `notif`= 0 WHERE `uuid`=?");
                $stmt->bind_param("s", $uuid);
                $stmt->execute();
                $stmt->close();
            }
        }
    }
}
