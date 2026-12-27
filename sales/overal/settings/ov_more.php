<?php
/**
 * SmileXray v15: gateway order, dollar prices, pending balance, link shortener, mini app,
 * auto-renew from the wallet, device question after purchase, ready-config management inside the bot.
 */

/* ------------------------------------------------------------------ gateway order */

const OV_GW_NAMES = ['wallet' => '👛 کیف پول', 'card' => '💳 کارت به کارت', 'zarinpal' => '🏦 زرین‌پال', 'nextpay' => '🏦 نکست‌پی', 'zibal' => '🏦 زیبال',
    'aqaye' => '🏦 آقای پرداخت', 'nowpay' => '🪙 NowPayments', 'weswap' => '💱 درگاه ارزی ریالی', 'tron' => '🔺 ترون', 'stars' => '⭐️ استارز تلگرام', 'paystar' => '💳 پی استار', 'vandar' => '💳 وندار', 'bitpay' => '💳 بیت پی', 'plisio' => '🪙 Plisio', 'ton' => '💎 TON', 'pm' => '💵 پرفکت مانی', 'overal' => '💳 OverPay'];

/** Which gateway a keyboard button belongs to (null = not a gateway). */
function ov_gw_of(array $b)
{
    $cb = (string)($b['callback_data'] ?? ''); $url = (string)($b['url'] ?? '');
    if ($url !== '' && preg_match('~pay/\?(zarinpal|nextpay|zibal|aqaye|nowpayment|vandar|paystar|bitpay|plisio)&~', $url, $m)) return $m[1] === 'nowpayment' ? 'nowpay' : $m[1];
    if ($url !== '' && strpos($url, 'overal.php?hash_id=') !== false) return 'overal';
    if (strpos($cb, 'ovPayTon') === 0) return 'ton';
    if (strpos($cb, 'ovPayPm') === 0) return 'pm';
    if ($cb === '') return null;
    if (stripos($cb, 'TronWallet') !== false) return 'tron';
    if (stripos($cb, 'WeSwap') !== false) return 'weswap';
    if (stripos($cb, 'CartToCart') !== false) return 'card';
    if (stripos($cb, 'Stars') !== false && stripos($cb, 'pay') === 0) return 'stars';
    if (preg_match('/^pay\w*WithWallet/', $cb)) return 'wallet';
    return null;
}
function ov_gw_order() { $o = json_decode((string)ov_setting('GATEWAY_ORDER', ''), true); return is_array($o) ? array_values(array_intersect($o, array_keys(OV_GW_NAMES))) : []; }

/** Puts the gateway rows of a keyboard in the chosen order (other rows stay where they are). */
function ov_gw_reorder($markup)
{
    if (!is_string($markup) || strpos($markup, 'inline_keyboard') === false) return $markup;
    if (!preg_match('~pay/\?|overal\.php\?hash_id|WithCartToCart|WithWallet|TronWallet|WeSwap~', $markup)) return $markup;
    $order = ov_gw_order();
    if (!$order) return $markup;
    $km = json_decode($markup, true);
    if (!isset($km['inline_keyboard']) || !is_array($km['inline_keyboard'])) return $markup;
    $slots = []; $rows = [];
    foreach ($km['inline_keyboard'] as $i => $row) {
        if (is_array($row) && count($row) === 1 && is_array($row[0]) && ($g = ov_gw_of($row[0])) !== null) { $slots[] = $i; $rows[] = [$g, $row]; }
    }
    if (count($rows) < 2) return $markup;
    $rank = array_flip($order);
    $idx = array_keys($rows);
    usort($idx, function ($a, $b) use ($rows, $rank) {
        $ra = $rank[$rows[$a][0]] ?? 100 + $a; $rb = $rank[$rows[$b][0]] ?? 100 + $b;
        return $ra <=> $rb;
    });
    foreach ($slots as $n => $pos) $km['inline_keyboard'][$pos] = $rows[$idx[$n]][1];
    return json_encode($km, JSON_UNESCAPED_UNICODE);
}

/* ------------------------------------------------------------------ dollar prices */

function ov_usd_rate()
{
    global $botState;
    $r = (float)($botState['USDRate'] ?? 0);
    if ($r > 0) return $r;
    $f = defined('OVERAL_DATA') ? OVERAL_DATA . '/rates.json' : '';
    $c = $f && is_readable($f) ? json_decode((string)file_get_contents($f), true) : null;
    return (float)($c['usd'] ?? 0);
}
/** "120,000 تومان" → "120,000 تومان (≈ $1.12)". */
function ov_usd_text($t)
{
    if (!is_string($t) || mb_strpos($t, 'تومان') === false || strpos($t, '≈ $') !== false || !function_exists('ov_flag') || !ov_flag('usdPriceState')) return $t;
    $rate = ov_usd_rate();
    if ($rate <= 0) return $t;
    return preg_replace_callback('/([0-9۰-۹][0-9۰-۹,٬]*)\s*تومان/u', function ($m) use ($rate) {
        $n = (float)str_replace([',', '٬'], '', strtr($m[1], ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']));
        if ($n < 1000) return $m[0];
        $u = $n / $rate;
        return $m[0] . ' (≈ $' . ($u >= 100 ? number_format($u) : number_format($u, 2)) . ')';
    }, $t);
}

/** Called by bot() for every outgoing request. */
function ov_out_filter($method, array $datas)
{
    if (isset($datas['reply_markup'])) $datas['reply_markup'] = ov_gw_reorder($datas['reply_markup']);
    if (isset($datas['reply_markup']) && function_exists('ov_filter_servers')) $datas['reply_markup'] = ov_filter_servers($datas['reply_markup']);
    if (isset($datas['reply_markup']) && function_exists('ov_gw_buttons')) $datas['reply_markup'] = ov_gw_buttons($datas['reply_markup']);
    if (isset($datas['reply_markup']) && function_exists('ov_agent_panel_keys')) $datas['reply_markup'] = ov_agent_panel_keys($datas['reply_markup'], $datas['text'] ?? '');
    if (isset($datas['reply_markup']) && function_exists('ov_receipt_marks')) $datas['reply_markup'] = ov_receipt_marks($datas['reply_markup']);
    if (isset($datas['text']) && is_string($datas['text'])) $datas['text'] = str_replace('تومان تومان', 'تومان', $datas['text']);   // «AMOUNT تومان» with an amount that already says تومان
    if (in_array($method, ['sendMessage', 'editMessageText'], true) && isset($datas['text'])) $datas['text'] = ov_usd_text($datas['text']);
    if (in_array($method, ['sendPhoto', 'editMessageCaption', 'sendDocument'], true) && isset($datas['caption'])) $datas['caption'] = ov_usd_text($datas['caption']);
    return $datas;
}

/* ------------------------------------------------------------------ pending balance */

function ov_pending_wallet($uid)
{
    if (!ov_flag('pendingBalanceState')) return 0;
    $r = ov_q("SELECT COALESCE(SUM(price),0) s FROM pays WHERE user_id=? AND type='INCREASE_WALLET' AND state='have_sent'", 's', (string)$uid);
    return (int)($r[0]['s'] ?? 0);
}

/* ------------------------------------------------------------------ link shortener */

function ov_short($url)
{
    if(function_exists('smile_link_by_token') && preg_match('~subLink[.]php[?]token=([A-Za-z0-9._-]+)$~',$url,$sm) && ($dest=smile_link_by_token($sm[1])))return $dest;
    if(str_contains($url,'settings/subLink.php?token=') && !empty($GLOBALS['smile_created']))return $url;
    if (function_exists('ov_xui_sub') && preg_match('~subLink\.php\?token=([A-Za-z0-9._\-]+)$~', (string)$url, $tm) && ($xs = ov_xui_sub($tm[1]))) return $xs;   // «ساب لینک xui»
    if (!function_exists('ov_flag') || !ov_flag('shortLinkState') || !preg_match('~^https?://~', (string)$url)) return $url;
    static $mem = [];
    if (isset($mem[$url])) return $mem[$url];
    ov_schema();
    $h = sha1($url);
    $r = ov_q("SELECT short FROM ov_short WHERE h=?", 's', $h);
    if ($r) return $mem[$url] = $r[0]['short'];
    $ch = curl_init('https://is.gd/create.php?format=simple&url=' . rawurlencode($url));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4]);
    $s = trim((string)curl_exec($ch));
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !preg_match('~^https://is\.gd/[A-Za-z0-9_]+$~', $s)) return $mem[$url] = $url;
    ov_q("INSERT INTO ov_short (h, url, short) VALUES (?, ?, ?)", 'sss', $h, $url, $s);
    return $mem[$url] = $s;
}

/* ------------------------------------------------------------------ mini app */

function ov_miniapp_url() { global $botUrl; return $botUrl . 'settings/miniapp.php'; }
/** Keeps the bot's menu button in step with the switch (called once per update, cheap). */
function ov_miniapp_sync()
{
    $want = ov_flag('miniAppState') && tenant_feature('mini') && strpos(ov_miniapp_url(), 'https://') === 0 ? 'on:' . ov_miniapp_url() : 'off';
    $have = (string)ov_setting('MINIAPP_SYNC', 'off');
    if ($want === $have) return;
    $mb = $want === 'off' ? ['type' => 'commands'] : ['type' => 'web_app', 'text' => '🟣 پنل من 🟠', 'web_app' => ['url' => ov_miniapp_url()]];
    $r = bot('setChatMenuButton', ['menu_button' => json_encode($mb, JSON_UNESCAPED_UNICODE)]);
    if (!empty($r->ok)) ov_setting_put('MINIAPP_SYNC', $want);
}

/* ------------------------------------------------------------------ auto-renew */

function ov_autorenew_on($orderId)
{
    global $from_id;
    $o = ov_q("SELECT userid FROM orders_list WHERE id=?", 'i', (int)$orderId);
    if (!$o) return false;
    return in_array((int)$orderId, array_map('intval', ov_meta($o[0]['userid'])['ar'] ?? []), true);
}

/** Renews one order from the owner's wallet. Returns [ok, message]. */
function ov_autorenew_order(array $o)
{
    global $connection;
    $plan = ov_q("SELECT * FROM server_plans WHERE id=? AND active=1", 'i', (int)$o['fileid']);
    if (!$plan) return [false, 'plan'];
    $plan = $plan[0];
    $price = (int)$plan['price'];
    if ($price <= 0) return [false, 'free'];
    $paid = ov_q("UPDATE users SET wallet = wallet - ? WHERE userid=? AND wallet >= ?", 'isi', $price, (string)$o['userid'], $price);
    if (!$paid) return [false, 'wallet'];
    $cfg = ov_q("SELECT type FROM server_config WHERE id=?", 'i', (int)$o['server_id']);
    $days = (int)$plan['days']; $volume = $plan['volume'];
    if (($cfg[0]['type'] ?? '') === 'marzban') $r = editMarzbanConfig($o['server_id'], ['remark' => $o['remark'], 'days' => $days, 'volume' => $volume]);
    elseif ((int)$o['inbound_id'] > 0) $r = editClientTraffic($o['server_id'], $o['inbound_id'], $o['uuid'], $volume, $days, 'renew');
    else $r = editInboundTraffic($o['server_id'], $o['uuid'], $volume, $days, 'renew');
    if (is_null($r) || (is_object($r) && isset($r->success) && !$r->success)) {
        ov_q("UPDATE users SET wallet = wallet + ? WHERE userid=?", 'is', $price, (string)$o['userid']);
        return [false, 'server'];
    }
    $time = time();
    $newExpire = $time + $days * 86400;
    $connection->query("UPDATE `orders_list` SET `expire_date` = " . (int)$newExpire . ov_renew_sql() . ", `notif` = 0 WHERE `id` = " . (int)$o['id']);
    $stmt = $connection->prepare("INSERT INTO `increase_order` VALUES (NULL, ?, ?, ?, ?, ?, ?)");
    $uid = (int)$o['userid']; $sid = (int)$o['server_id']; $iid = (int)$o['inbound_id']; $rem = $o['remark'];
    $stmt->bind_param("iiisii", $uid, $sid, $iid, $rem, $price, $time);
    $stmt->execute(); $stmt->close();
    return [true, $price];
}

/* ------------------------------------------------------------------ device question */

function ov_device_keys()
{
    $dv = function_exists('ov_devices') ? ov_devices() : [];
    if ($dv) {
        $rows = []; $pair = [];
        foreach ($dv as $i => $d) { $pair[] = ['text' => '📱 ' . $d['name'], 'callback_data' => 'ovDevU' . $i]; if (count($pair) === 2) { $rows[] = $pair; $pair = []; } }
        if ($pair) $rows[] = $pair;
        return ov_kb($rows);
    }
    $g = array_values(ov_json_setting('CONNECT_GUIDE'));
    if (!$g) return null;
    $rows = []; $pair = [];
    foreach ($g as $i => $d) { $pair[] = ['text' => '📱 ' . $d['name'], 'callback_data' => 'ovgDev' . $i]; if (count($pair) === 2) { $rows[] = $pair; $pair = []; } }
    if ($pair) $rows[] = $pair;
    return ov_kb($rows);
}

/* ------------------------------------------------------------------ ready configs: admin screens */

function ov_ra_view()
{
    ov_schema();
    $plans = ov_q("SELECT p.*, (SELECT COUNT(*) FROM ov_ready_items i WHERE i.plan_id=p.id AND i.sold_to IS NULL) stock,
                          (SELECT COUNT(*) FROM ov_ready_items i WHERE i.plan_id=p.id AND i.sold_to IS NOT NULL) sold FROM ov_ready_plans p ORDER BY p.id");
    $t = "⚡️ <b>کانفیگ‌های آماده</b>\n" . OV_LINE . "\nکانفیگ‌هایی که از قبل ساخته‌اید را اینجا بگذارید؛ کاربر با کیف پول می‌خرد و فوراً تحویل می‌گیرد.\n"
       . "وضعیت فروش در منو: " . (ov_flag('readyState') ? '🟢 روشن' : '🔴 خاموش (از «وضعیت دکمه‌ها» روشن کنید)');
    $rows = [];
    foreach ($plans as $p) $rows[] = [['text' => ($p['active'] ? '' : '⏸ ') . $p['title'] . ' · موجودی ' . $p['stock'] . ' · فروخته ' . $p['sold'], 'callback_data' => 'ovRAp' . $p['id']]];
    $rows[] = [['text' => '➕ پلن جدید', 'callback_data' => 'ovRAnew']];
    $rows[] = ov_back('managePanel');
    return [$t, ov_kb($rows)];
}
function ov_ra_plan_view($id)
{
    $p = ov_q("SELECT * FROM ov_ready_plans WHERE id=?", 'i', (int)$id);
    if (!$p) return ov_ra_view();
    $p = $p[0];
    $stock = (int)ov_q("SELECT COUNT(*) c FROM ov_ready_items WHERE plan_id=? AND sold_to IS NULL", 'i', $p['id'])[0]['c'];
    $sold = (int)ov_q("SELECT COUNT(*) c FROM ov_ready_items WHERE plan_id=? AND sold_to IS NOT NULL", 'i', $p['id'])[0]['c'];
    $t = "⚡️ <b>" . htmlspecialchars($p['title']) . "</b>\n" . OV_LINE . "\n💰 قیمت: " . number_format($p['price']) . " تومان\n📦 موجودی: $stock\n✅ فروخته‌شده: $sold\n"
       . "وضعیت: " . ($p['active'] ? '🟢 در حال فروش' : '⏸ متوقف') . ($p['note'] !== '' ? "\n📝 " . htmlspecialchars($p['note']) : '');
    return [$t, ov_kb([
        [['text' => '➕ افزودن کانفیگ', 'callback_data' => 'ovRAadd' . $p['id']]],
        [['text' => $p['active'] ? '⏸ توقف فروش' : '▶️ شروع فروش', 'callback_data' => 'ovRAt' . $p['id']], ['text' => '✏️ نام و قیمت', 'callback_data' => 'ovRAe' . $p['id']]],
        [['text' => '🗑 حذف پلن', 'callback_data' => 'ovRAd' . $p['id']]],
        ov_back('ovRA'),
    ])];
}

/* ------------------------------------------------------------------ last time a user used the bot */

function ov_last_seen($uid) { ov_schema(); $r = ov_q("SELECT at FROM ov_seen WHERE userid=?", 's', (string)$uid); return (int)($r[0]['at'] ?? 0); }
function ov_seen_mark($uid)
{
    if (!$uid) return;
    ov_schema();
    ov_q("INSERT INTO ov_seen (userid, at) VALUES (?, ?) ON DUPLICATE KEY UPDATE at=VALUES(at)", 'si', (string)$uid, time());
}

/* ------------------------------------------------------------------ bot callbacks */

function ov_more_handle()
{
    global $from_id, $admin, $userInfo, $message_id, $update, $buttonValues, $cancelKey, $removeKeyboard;
    $text = isset($update->callback_query) ? null : ($GLOBALS['text'] ?? null);   // a button press is not a typed answer
    $data = (string)($GLOBALS['data'] ?? '');   // local copy: never create the global (bot.php checks isset($data))
    $step = (string)($userInfo['step'] ?? '');
    $cancel = isset($text) && $text === ($buttonValues['cancel'] ?? '');
    $isAdm = ov_is_admin();

    ov_miniapp_sync();
    ov_seen_mark($from_id);
    ov_behave_handle();
    ov_order_tools_handle();
    ov_receipt_handle();
    ov_opay_handle();
    ov_gate_handle();
    ov_extra_handle();
    $data = (string)($GLOBALS['data'] ?? $data);

    /* auto-renew switch on an own config */
    if (preg_match('/^ovAr(\d+)$/', $data, $m)) {
        if (!ov_flag('autoRenewState')) { alert('غیرفعال است'); exit; }
        $o = ov_q("SELECT * FROM orders_list WHERE id=? AND userid=?", 'is', (int)$m[1], (string)$from_id);
        if (!$o) { alert('این کانفیگ متعلق به شما نیست'); exit; }
        $meta = ov_meta($from_id); $ar = array_map('intval', $meta['ar'] ?? []);
        if (in_array((int)$m[1], $ar, true)) { $ar = array_values(array_diff($ar, [(int)$m[1]])); $msg = '🔁 تمدید خودکار خاموش شد'; }
        else {
            $ar[] = (int)$m[1];
            $plan = ov_q("SELECT price FROM server_plans WHERE id=?", 'i', (int)$o[0]['fileid']);
            $msg = '🔁 تمدید خودکار روشن شد. ' . (int)ov_flag_num('autoRenewDays') . ' روز مانده به پایان، اگر کیف پول شما ' . number_format((int)($plan[0]['price'] ?? 0)) . ' تومان موجودی داشته باشد، خودکار تمدید می‌شود.';
        }
        $meta['ar'] = $ar; ov_meta_put($from_id, $meta);
        alert($msg, true);
        $k = getOrderDetailKeys($from_id, (int)$m[1]);
        if (is_array($k)) editText($message_id, $k['msg'], $k['keyboard'], 'HTML');
        exit;
    }

    if (!$isAdm) return;
    ov_admin2_handle();
    $data = (string)($GLOBALS['data'] ?? $data);

    /* gateway order */
    if ($data === 'ovGwOrder' || preg_match('/^ovGwUp_(\w+)$/', $data, $m) || $data === 'ovGwReset') {
        $order = ov_gw_order();
        foreach (array_keys(OV_GW_NAMES) as $g) if (!in_array($g, $order, true)) $order[] = $g;
        if (!empty($m[1]) && ($i = array_search($m[1], $order, true)) !== false && $i > 0) { [$order[$i - 1], $order[$i]] = [$order[$i], $order[$i - 1]]; ov_setting_put('GATEWAY_ORDER', json_encode($order)); }
        if ($data === 'ovGwReset') { ov_setting_put('GATEWAY_ORDER', '[]'); $order = array_keys(OV_GW_NAMES); }
        $rows = [];
        foreach ($order as $n => $g) $rows[] = [['text' => ($n + 1) . '. ' . OV_GW_NAMES[$g], 'callback_data' => 'overalch'], ['text' => $n ? '⬆️ بالاتر' : '—', 'callback_data' => $n ? 'ovGwUp_' . $g : 'overalch']];
        $rows[] = [['text' => '♻️ ترتیب پیش‌فرض', 'callback_data' => 'ovGwReset']];
        $rows[] = ov_back('gateWays_Channels');
        ov_show("🔃 <b>ترتیب نمایش درگاه‌ها</b>\n" . OV_LINE . "\nدرگاه‌های روشن به همین ترتیب به کاربر نشان داده می‌شوند. با «بالاتر» جابه‌جا کنید.", ov_kb($rows));
        exit;
    }

    /* ready configs */
    if ($data === 'ovRA') { setUser(); [$t, $k] = ov_ra_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovRAp(\d+)$/', $data, $m)) { setUser(); [$t, $k] = ov_ra_plan_view($m[1]); ov_show($t, $k); exit; }
    if (preg_match('/^ovRAt(\d+)$/', $data, $m)) { setUser(); ov_q("UPDATE ov_ready_plans SET active=1-active WHERE id=?", 'i', (int)$m[1]); [$t, $k] = ov_ra_plan_view($m[1]); ov_show($t, $k); exit; }
    if (preg_match('/^ovRAd(\d+)$/', $data, $m)) {
        ov_show("🗑 پلن و کانفیگ‌های فروخته‌نشده‌اش حذف شود؟", ov_kb([[['text' => '✅ بله، حذف شود', 'callback_data' => 'ovRAdd' . $m[1]], ['text' => '❌ نه', 'callback_data' => 'ovRAp' . $m[1]]]]));
        exit;
    }
    if (preg_match('/^ovRAdd(\d+)$/', $data, $m)) {
        ov_q("DELETE FROM ov_ready_items WHERE plan_id=? AND sold_to IS NULL", 'i', (int)$m[1]);
        ov_q("DELETE FROM ov_ready_plans WHERE id=?", 'i', (int)$m[1]);
        alert('حذف شد'); [$t, $k] = ov_ra_view(); ov_show($t, $k); exit;
    }
    if ($data === 'ovRAnew' || preg_match('/^ovRAe(\d+)$/', $data, $m)) {
        setUser($data === 'ovRAnew' ? 'ovRAnew' : 'ovRAe' . $m[1]); delMessage();
        sendMessage("✏️ نام و قیمت پلن را این‌طور بفرستید:\n<code>نام پلن | قیمت تومان</code>\nمثلاً: <code>۳۰ گیگ یک‌ماهه | 120000</code>\n\nخط دوم (اختیاری) توضیحی است که کاربر می‌بیند.", $cancelKey, 'HTML');
        exit;
    }
    if (($step === 'ovRAnew' || preg_match('/^ovRAe(\d+)$/', $step, $m)) && !$cancel && isset($text) && !isset($update->callback_query)) {
        $lines = preg_split('/\R/u', trim($text), 2);
        $pp = array_map('trim', explode('|', $lines[0]));
        $price = (int)str_replace([',', '٬'], '', ov_en_num($pp[1] ?? ''));
        if (count($pp) < 2 || $pp[0] === '' || $price <= 0) { sendMessage('⚠️ قالب درست نیست. مثال: <code>۳۰ گیگ | 120000</code>', null, 'HTML'); exit; }
        $note = mb_substr(trim($lines[1] ?? ''), 0, 500);
        ov_schema();
        if ($step === 'ovRAnew') { ov_q("INSERT INTO ov_ready_plans (title, price, note) VALUES (?, ?, ?)", 'sis', mb_substr($pp[0], 0, 100), $price, $note); $id = ov_q("SELECT MAX(id) m FROM ov_ready_plans")[0]['m']; }
        else { $id = (int)$m[1]; ov_q("UPDATE ov_ready_plans SET title=?, price=?, note=? WHERE id=?", 'sisi', mb_substr($pp[0], 0, 100), $price, $note, $id); }
        setUser();
        sendMessage('✅ ذخیره شد.', $removeKeyboard);
        [$t, $k] = ov_ra_plan_view($id); sendMessage($t, $k, 'HTML');
        exit;
    }
    if (preg_match('/^ovRAadd(\d+)$/', $data, $m)) {
        setUser('ovRAadd' . $m[1]); delMessage();
        sendMessage("📥 کانفیگ‌ها را بفرستید؛ هر کانفیگ در یک خط.\nمی‌توانید فایل txt هم بفرستید. چند پیام پشت سر هم هم قبول است.\nدر پایان «انصراف» یا /start را بزنید.", $cancelKey);
        exit;
    }
    if (preg_match('/^ovRAadd(\d+)$/', $step, $m) && !$cancel && !isset($update->callback_query) && (isset($text) || isset($update->message->document))) {
        $raw = (string)($text ?? '');
        if (isset($update->message->document)) {
            $doc = $update->message->document;
            if (($doc->file_size ?? 0) > 2 * 1048576) { sendMessage('⚠️ فایل حداکثر ۲ مگابایت.'); exit; }
            global $botToken;
            $f = bot('getFile', ['file_id' => $doc->file_id]);
            $raw = !empty($f->ok) ? (string)@file_get_contents(OVERAL_TG . "/file/bot{$botToken}/" . $f->result->file_path) : '';
        }
        $n = 0;
        foreach (preg_split('/\R/u', $raw) as $ln) {
            $ln = trim($ln, " \t\xEF\xBB\xBF");
            if ($ln === '' || mb_strlen($ln) > 6000 || !preg_match('~^[a-z0-9+.-]+://~i', $ln)) continue;
            ov_q("INSERT INTO ov_ready_items (plan_id, config) VALUES (?, ?)", 'is', (int)$m[1], $ln); $n++;
        }
        $stock = (int)ov_q("SELECT COUNT(*) c FROM ov_ready_items WHERE plan_id=? AND sold_to IS NULL", 'i', (int)$m[1])[0]['c'];
        sendMessage($n ? "✅ $n کانفیگ اضافه شد. موجودی فعلی: $stock\nاگر کانفیگ دیگری دارید بفرستید، وگرنه «انصراف» را بزنید." : "⚠️ کانفیگی پیدا نشد. هر خط باید با vless:// یا vmess:// و … شروع شود.");
        exit;
    }
}
