<?php 
//==================================================
include '../baseInfo.php';
include '../config.php';

//====================//  Get  //==============================
$hash_id = $_GET['hash_id'];
if(!isset($_GET['zarinpal']) && !isset($_GET['nowpayment']) && !isset($_GET['nextpay']) && !isset($_GET['zibal']) && !isset($_GET['aqaye']) && !isset($_GET['vandar']) && !isset($_GET['paystar']) && !isset($_GET['bitpay']) && !isset($_GET['plisio'])){
    showForm("درگاه پرداخت شناسایی نشد!");
    exit();
}

$stmt = $connection->prepare("SELECT * FROM `pays` WHERE `hash_id` = ? AND `state` = 'pending'");
$stmt->bind_param("s", $hash_id);
$stmt->execute();
$payInfo = $stmt->get_result();
$stmt->close();
if(mysqli_num_rows($payInfo)==0){
    showForm("کد پرداخت یافت نشد");
}else{
    $payParam = $payInfo->fetch_assoc();
    
    $fid = $payParam['plan_id'];
    
    $stmt = $connection->prepare("SELECT * FROM `server_plans` WHERE `id`=?");
    $stmt->bind_param("i", $fid);
    $stmt->execute();
    $file_detail = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    $server_id = $file_detail['server_id'];
    $acount = $file_detail['acount'];
    $inbound_id = $file_detail['inbound_id'];
    
    
    $orderId= $payParam['id'];
    $amount = $payParam['price'];
    $payType = $payParam['type'];
    //========================== // config // ==============================
    
    
    if($acount == 0 and $inbound_id != 0 && $payType == "BUY_SUB"){
        showForm('ظرفیت این کانکشن پر شده است');
        exit;
    }
    if($inbound_id == 0 && $payType == "BUY_SUB") {
        $stmt = $connection->prepare("SELECT * FROM `server_info` WHERE `id`=?");
        $stmt->bind_param("i", $server_id);
        $stmt->execute();
        $server_info = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if($server_info['ucount'] == 0) {
            showForm('ظرفیت این سرور پر شده است');
            exit;
        }
    }elseif($payType == "BUY_SUB"){
        if($acount != 0 && $acount < $text){
            showForm("روی این پلن فقط $acount اکانت میشه ساخت");
            exit();
        }
    }
    
    if($payType == "BUY_SUB") $type = "خرید اکانت";
    elseif($payType == "RENEW_ACCOUNT"){
        $type = "تمدید اکانت";
        $oid = $payParam['plan_id'];
        $stmt = $connection->prepare("SELECT * FROM `orders_list` WHERE `id` = ?");
        $stmt->bind_param("i", $oid);
        $stmt->execute();
        $order = $stmt->get_result();
        $stmt->close();
        if($order->num_rows == 0){
            showForm($mainValues['config_not_found']);
            exit();
        }

    }
    elseif($payType == "RENEW_SCONFIG") $type = "تمدید اکانت";
    elseif($payType == "INCREASE_WALLET") $type ="شارژ کیف پول";
    elseif(preg_match('/^INCREASE_DAY_(\d+)_(\d+)/',$payType)) $type = "افزایش زمان اکانت";
    elseif(preg_match('/^INCREASE_VOLUME_(\d+)_(\d+)/',$payType)) $type = "افزایش حجم اکانت";
    
    
    
    $stmt = $connection->prepare("SELECT * FROM `setting` WHERE `type` = 'PAYMENT_KEYS'");
    $stmt->execute();
    $paymentKeys = $stmt->get_result()->fetch_assoc()['value'];
    if(!is_null($paymentKeys)) $paymentKeys = json_decode($paymentKeys,true);
    else $paymentKeys = array();
    $stmt->close();
    
    if(isset($_GET['nowpayment'])){
        require_once __DIR__ . '/../core/gateways.php';
        $dollarPrice = ov_rates()['usd'] ?? 0;
        if (!$dollarPrice) { showForm("قیمت دلار در دسترس نیست؛ چند دقیقه دیگر دوباره امتحان کنید."); exit; }
        $base_url = 'https://api.nowpayments.io/v1/invoice';
    
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['X-API-KEY: ' . $paymentKeys['nowpayment'], 'Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
            'price_amount' => ($amount / $dollarPrice),
            'price_currency' => 'usd',
            'order_id' => $hash_id,
            'order_description' => $type,
            'success_url' => $botUrl . 'pay/back.php?nowpayment',
            'is_fee_paid_by_user' => true
        ]));
        curl_setopt($ch, CURLOPT_URL, $base_url);
        $res = json_decode(curl_exec($ch));
        $payid = $res->id;
        
        $stmt = $connection->prepare("UPDATE `pays` SET `payid` = ? WHERE `hash_id` = ?");
        $stmt->bind_param("is", $payid, $hash_id);
        $stmt->execute();
        $stmt->close();
        header('Location: '.$res->invoice_url);
    }
    elseif(isset($_GET['zarinpal'])){
        // Zarinpal REST API v4 (amounts in rial; the bot stores toman)
        $CallbackURL = $botUrl . "pay/back.php?zarinpal&hash_id=$hash_id";
        $ch = curl_init('https://payment.zarinpal.com/pg/v4/payment/request.json');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['merchant_id' => $paymentKeys['zarinpal'], 'amount' => (int)$amount * 10,
                'callback_url' => $CallbackURL, 'description' => $type ?: "خرید اکانت", 'metadata' => ['order_id' => (string)$hash_id]], JSON_UNESCAPED_UNICODE)]);
        $res = json_decode((string)curl_exec($ch), true);
        curl_close($ch);
        if ((int)($res['data']['code'] ?? 0) === 100 && !empty($res['data']['authority'])) {
            $authority = $res['data']['authority'];
            $stmt = $connection->prepare("UPDATE `pays` SET `payid` = ? WHERE `hash_id` = ?");
            $stmt->bind_param("ss", $authority, $hash_id);
            $stmt->execute();
            $stmt->close();
            header('Location: https://payment.zarinpal.com/pg/StartPay/' . $authority);
        } else {
            showForm("اتصال به درگاه زرین‌پال ناموفق بود" . (isset($res['errors']['code']) ? " (کد " . $res['errors']['code'] . ")" : "") . ". لطفاً به پشتیبانی اطلاع دهید.");
        }
    }
    elseif(isset($_GET['nextpay'])){        
        $Description = "خرید اشتراک";
        $CallbackURL = $botUrl . "pay/back.php?nextpay&hash_id=$hash_id";
    
        $curl = curl_init();
        curl_setopt_array($curl, array(
            CURLOPT_URL => 'https://nextpay.org/nx/gateway/token',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => 'api_key='.$paymentKeys['nextpay'] .'&amount='.$amount.'&order_id='.$orderId.'&currency=IRT&callback_uri='.$CallbackURL,
        ));
        $response = curl_exec($curl);
        curl_close($curl);
        $response = json_decode($response);
        if ($response->code == '-1'){
            $startGateWayUrl = "https://nextpay.org/nx/gateway/payment/".$response->trans_id;
            $transId = $response->trans_id;            
            $stmt = $connection->prepare("UPDATE `pays` SET `payid` = ? WHERE `hash_id` = ?");
            $stmt->bind_param("ss", $transId, $hash_id);
            $stmt->execute();
            $stmt->close();
            header('location: '.$startGateWayUrl);
        } else {
            showForm("تراکنش با خطا مواجه شده است");
        }
        
        
    }
    elseif(isset($_GET['zibal'])){
        // Zibal (amounts in rial)
        $res = ov_pay_post('https://gateway.zibal.ir/v1/request', json_encode(['merchant' => (string)($paymentKeys['zibal'] ?? ''), 'amount' => (int)$amount * 10,
            'callbackUrl' => $botUrl . "pay/back.php?zibal&hash_id=$hash_id", 'orderId' => (string)$hash_id, 'description' => $type ?: "خرید اکانت"], JSON_UNESCAPED_UNICODE), true);
        if ((int)($res['result'] ?? 0) === 100 && !empty($res['trackId'])) {
            $tid = (string)$res['trackId'];
            $stmt = $connection->prepare("UPDATE `pays` SET `payid` = ? WHERE `hash_id` = ?");
            $stmt->bind_param("ss", $tid, $hash_id);
            $stmt->execute();
            $stmt->close();
            header('Location: https://gateway.zibal.ir/start/' . $tid);
        } else showForm("اتصال به درگاه زیبال ناموفق بود" . (isset($res['result']) ? " (کد " . (int)$res['result'] . ")" : "") . ". لطفاً به پشتیبانی اطلاع دهید.");
    }
    elseif(isset($_GET['aqaye'])){
        // AqayePardakht (amounts in toman)
        $res = ov_pay_post('https://panel.aqayepardakht.ir/api/v2/create', json_encode(['pin' => (string)($paymentKeys['aqayepardakht'] ?? ''), 'amount' => (int)$amount,
            'callback' => $botUrl . "pay/back.php?aqaye&hash_id=$hash_id", 'invoice_id' => (string)$hash_id, 'description' => $type ?: "خرید اکانت"], JSON_UNESCAPED_UNICODE), true);
        if (($res['status'] ?? '') === 'success' && !empty($res['transid'])) {
            $tid = (string)$res['transid'];
            $stmt = $connection->prepare("UPDATE `pays` SET `payid` = ? WHERE `hash_id` = ?");
            $stmt->bind_param("ss", $tid, $hash_id);
            $stmt->execute();
            $stmt->close();
            header('Location: https://panel.aqayepardakht.ir/startpay/' . $tid);
        } else showForm("اتصال به درگاه آقای پرداخت ناموفق بود" . (isset($res['code']) ? " (کد " . htmlspecialchars((string)$res['code']) . ")" : "") . ". لطفاً به پشتیبانی اطلاع دهید.");
    }
}

if (isset($payParam) && (isset($_GET['vandar']) || isset($_GET['paystar']) || isset($_GET['bitpay']) || isset($_GET['plisio']))) {
    $save = function ($id) use ($connection, $hash_id) { $stmt = $connection->prepare("UPDATE `pays` SET `payid` = ? WHERE `hash_id` = ?"); $id = (string)$id; $stmt->bind_param("ss", $id, $hash_id); $stmt->execute(); $stmt->close(); };
    $cb = function ($g) use ($botUrl, $hash_id) { return $botUrl . "pay/back.php?$g&hash_id=$hash_id"; };
    if (isset($_GET['vandar'])) {
        $res = ov_pay_post('https://ipg.vandar.io/api/v3/send', json_encode(['api_key' => (string)($paymentKeys['vandar'] ?? ''), 'amount' => (int)$amount * 10, 'callback_url' => $cb('vandar'), 'factorNumber' => (string)$hash_id]));
        if ((int)($res['status'] ?? 0) === 1 && !empty($res['token'])) { $save($res['token']); header('Location: https://ipg.vandar.io/v3/' . $res['token']); }
        else showForm("اتصال به درگاه وندار ناموفق بود. لطفاً به پشتیبانی اطلاع دهید.");
    } elseif (isset($_GET['paystar'])) {
        $sign = hash_hmac('sha512', ((int)$amount * 10) . '#' . $hash_id . '#' . $cb('paystar'), (string)($paymentKeys['paystarKey'] ?? ''));
        $ch = curl_init('https://core.paystar.ir/api/pardakht/create');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . (string)($paymentKeys['paystarId'] ?? '')],
            CURLOPT_POSTFIELDS => json_encode(['amount' => (int)$amount * 10, 'order_id' => (string)$hash_id, 'callback' => $cb('paystar'), 'sign' => $sign, 'callback_method' => 1])]);
        $res = json_decode((string)curl_exec($ch), true); curl_close($ch);
        if ((int)($res['status'] ?? 0) === 1 && !empty($res['data']['token'])) { $save($res['data']['ref_num'] ?? $res['data']['token']); header('Location: https://core.paystar.ir/api/pardakht/payment?token=' . urlencode($res['data']['token'])); }
        else showForm("اتصال به درگاه پی استار ناموفق بود. لطفاً به پشتیبانی اطلاع دهید.");
    } elseif (isset($_GET['bitpay'])) {
        $ch = curl_init('https://bitpay.ir/payment/gateway-send');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['api' => (string)($paymentKeys['bitpay'] ?? ''), 'amount' => (int)$amount * 10, 'redirect' => $cb('bitpay'), 'factorId' => (string)$hash_id, 'description' => $type])]);
        $r = trim((string)curl_exec($ch)); curl_close($ch);
        if (ctype_digit($r) && (int)$r > 0) { $save($r); header('Location: https://bitpay.ir/payment/gateway-' . $r . '-get'); }
        else showForm("اتصال به درگاه بیت پی ناموفق بود (کد " . htmlspecialchars($r) . "). لطفاً به پشتیبانی اطلاع دهید.");
    } else {
        $usd = function_exists('ov_usd_rate') ? ov_usd_rate() : 0;
        if ($usd <= 0) { showForm("قیمت دلار در دسترس نیست؛ چند دقیقه دیگر دوباره امتحان کنید."); exit; }
        $q = ['api_key' => (string)($paymentKeys['plisio'] ?? ''), 'order_number' => (string)$hash_id, 'order_name' => $type ?: 'Order', 'source_currency' => 'USD',
              'source_amount' => round($amount / $usd, 2), 'callback_url' => $cb('plisio') . '&json=true', 'success_invoice_url' => $cb('plisio')];
        if (!empty($paymentKeys['plisioCur'])) $q['currency'] = $paymentKeys['plisioCur'];
        $res = json_decode((string)@file_get_contents('https://api.plisio.net/api/v1/invoices/new?' . http_build_query($q)), true);
        if (($res['status'] ?? '') === 'success' && !empty($res['data']['invoice_url'])) { $save($res['data']['txn_id']); header('Location: ' . $res['data']['invoice_url']); }
        else showForm("اتصال به درگاه Plisio ناموفق بود" . (isset($res['data']['message']) ? ': ' . htmlspecialchars($res['data']['message']) : '') . ".");
    }
}

/** JSON POST for the gateways; returns the decoded answer. */
function ov_pay_post($url, $json, $assoc = true)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'], CURLOPT_POSTFIELDS => $json]);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode((string)$r, $assoc);
}


function showForm($msg){
    ?>
    <html dir="rtl">
        <head>
          <meta charset="utf-8"><meta name="viewport" content="width=device-width">
    		<title><?php echo $msg;?></title>
            <meta name="next-head-count" content="4">
            <link rel="stylesheet" href="../assets/20bb620751bbea45.css">
            <noscript data-n-css=""></noscript>
    
            <link rel="icon" type="image/png" href="../assets/brand/favicon.png" />
        </head>
        <body>
            <div id="__next">
                <section class="ant-layout ant-layout-rtl PayPing-layout background--primary justify-center" style="min-height:100vh">
                    <header class="ant-layout-header PayPing-header-logo justify-center align-center"></header>
                    <main class="ant-layout-content justify-center align-center flex-column">
                        <div class="ant-row ant-row-center ant-row-rtl PayPing-row w-100">
                            <div class="ant-col PayPing-col PayPing-error-card ant-col-xs-23 ant-col-rtl ant-col-sm-20 ant-col-md-16 ant-col-lg-12 ant-col-xl-8 ant-col-xxl-6">
                                <div class="py-2 align-center color--danger flex-column">
                                    <svg fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" class="PayPing-icon" stroke-width="1" width="100">
                                        <circle cx="12" cy="12" r="11"></circle>
                                        <path d="M15.3 8.7l-6.6 6.6M8.7 8.7l6.6 6.6"></path>
                                    </svg>
                                    <div class="py-2"><?php echo $msg; ?></div>
                                </div>
                            </div>
                        </div>
                    </main>
                </section>
            </div>
        <!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body>
    </html>
<?php
}
?>
