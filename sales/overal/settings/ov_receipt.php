<?php
require_once __DIR__.'/catalog.php';
/**
 * SmileXray v38: card-to-card, both sides —
 * what the customer sees (card box, copy buttons) and the receipt the owner gets
 * (user box, service box, card box, approve / reject-with-reason, user management).
 */

/** Card the customer was shown for this payment (kept so the receipt can name it). */
function ov_pay_card($hash, $set = null)
{
    $m = ov_json_setting('PAY_CARD');
    if ($set !== null) {
        $m[(string)$hash] = $set;
        if (count($m) > 400) $m = array_slice($m, -300, null, true);
        ov_setting_put('PAY_CARD', json_encode($m, JSON_UNESCAPED_UNICODE));
        return $set;
    }
    if (!empty($m[(string)$hash])) return $m[(string)$hash];
    $pk = ov_json_setting('PAYMENT_KEYS');
    return ['num' => (string)($pk['bankAccount'] ?? ''), 'holder' => (string)($pk['holderName'] ?? '')];
}

/**
 * Message to the customer: send a photo of the receipt.
 * $kind: buy | wallet | renew | extend
 */
function ov_card_prompt($hash, $kind = 'buy')
{
    $pk = ov_json_setting('PAYMENT_KEYS');
    $num = trim((string)($pk['bankAccount'] ?? ''));
    $holder = trim((string)($pk['holderName'] ?? ''));
    ov_pay_card($hash, ['num' => $num, 'holder' => $holder]);
    $p = ov_q("SELECT price FROM pays WHERE hash_id=?", 's', (string)$hash);
    $price = (int)($p[0]['price'] ?? 0);
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $after = [
        'buy'    => 'بعد از اینکه پرداختت تایید شد ( لینک سرور ) به صورت خودکار از طریق همین ربات برات ارسال میشه!',
        'wallet' => 'بعد از اینکه پرداختت تایید شد موجودی کیف پولت به صورت خودکار شارژ میشه!',
        'renew'  => 'بعد از اینکه پرداختت تایید شد سرویست به صورت خودکار تمدید میشه!',
        'extend' => 'بعد از اینکه پرداختت تایید شد به صورت خودکار به سرویست اضافه میشه!',
    ][$kind] ?? '';
    $t = "🤳 " . $e(ov_mv('ov_card_ask', 'عزیزم لطفا یه تصویر از فیش واریزی برام ارسال کن :')) . "\n\n"
       . "<blockquote>🔰 <code>" . $e($num) . "</code>" . ($holder !== '' ? " - " . $e($holder) : '') . "</blockquote>\n\n"
       . "💰 مبلغ: <b>" . number_format($price) . " تومان</b>  (" . number_format($price * 10) . " ریال)\n"
       . "⚠️ <b>دقیقاً همین مبلغ</b> رو واریز کن؛ اگه مبلغ واریزی دقیق نباشه، پرداخت تأیید نمی‌شه و رد می‌شه.\n\n"
       . "✅ <i>" . $e($after) . "</i>";
    $digits = preg_replace('/\D/', '', $num);
    $kb = [];   // v48: card number, then the amount in toman and in rial (banking apps ask for either)
    if ($digits !== '') $kb[] = [['text' => '💳 کپی شماره کارت', 'copy_text' => ['text' => $digits]]];
    if ($price > 0) $kb[] = [['text' => '📋 کپی مبلغ به تومان', 'copy_text' => ['text' => (string)$price]], ['text' => '📋 کپی مبلغ به ریال', 'copy_text' => ['text' => (string)($price * 10)]]];
    $kb[] = [['text' => '😪 منصرف شدم بیخیال', 'callback_data' => 'ovCardCancel']];
    sendMessage($t, json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE), 'HTML');
}

/**
 * Receipt photo for the owner (or the card group).
 * $info: title, server, name, volume, days, price, extra (one more line, optional)
 * $approveCb: the callback that approves this payment (the old approve handlers do the work)
 */
function ov_receipt_send($fileid, $hash, array $info, $approveCb, $target = null)
{
    global $from_id, $userInfo, $first_name, $username;
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $uname = trim((string)($userInfo['username'] ?? $username ?? ''));
    $uname = ($uname !== '' && $uname !== 'ندارد') ? '@' . ltrim($uname, '@') : '—';
    $card = ov_pay_card($hash);
    $vol = isset($info['volume']) && $info['volume'] !== null ? (((float)$info['volume'] > 0) ? ((float)$info['volume'] + 0) . ' گیگ' : 'نامحدود') : null;
    $days = isset($info['days']) && $info['days'] !== null ? (((float)$info['days'] > 0) ? ((float)$info['days'] + 0) . ' روز' : 'نامحدود') : null;

    $t = "❗️| 💳 " . $e($info['title'] ?? 'خرید جدید') . " ( کارت به کارت )\n\n"
       . "<blockquote><b>مشخصات کاربر</b>\n"
       . "◽️ آیدی کاربر: <code>" . $e($from_id) . "</code>\n"
       . "👨‍💼 اسم کاربر: " . $e($first_name ?: ($userInfo['name'] ?? '')) . "\n"
       . "⚡️ نام کاربری: " . $e($uname) . "\n"
       . "📱 شماره تماس: " . (!empty($userInfo['phone']) ? '<code>' . $e($userInfo['phone']) . '</code>' : '') . "\n\n"
       . "💰 موجودی کاربر: " . number_format((int)($userInfo['wallet'] ?? 0)) . " تومان</blockquote>\n\n";
    $svc = [];
    if (empty($info['server']) && !empty($info['server_id'])) {
        $si = ov_q("SELECT title FROM server_info WHERE id=?", 'i', (int)$info['server_id']);
        $info['server'] = $si[0]['title'] ?? '';
    }
    if (!empty($info['server'])) $svc[] = "🚦 سرور: " . $e($info['server']);
    if (isset($info['category'])) $svc[] = "🗂 دسته: " . $e($info['category']);
    if (isset($info['plan'])) $svc[] = "📦 پلن: " . $e($info['plan']);
    if (!empty($info['name'])) $svc[] = "✏️ نام سرویس: " . $e($info['name']);
    if ($vol !== null) $svc[] = "🔋 حجم سرویس: $vol";
    if ($days !== null) $svc[] = "⏰ مدت سرویس: $days";
    if (!empty($info['extra'])) $svc[] = $e($info['extra']);
    $t .= "<blockquote><b>" . (!empty($info['wallet']) ? 'مشخصات تراکنش' : 'مشخصات سرویس') . "</b>\n"
        . ($svc ? implode("\n", $svc) . "\n\n" : '')
        . "💰 مبلغ پرداختی: " . number_format((int)($info['price'] ?? 0)) . " تومان</blockquote>\n\n";
    if (trim((string)$card['num']) !== '')
        $t .= "<blockquote><b>اطلاعات واریزی</b>\n"
            . "💳 شماره کارت: <code>" . $e($card['num']) . "</code>\n"
            . "👤 نگهدارنده کارت: " . $e($card['holder']) . "</blockquote>\n\n";
    $t .= "<i>" . jdate('Y/m/d H:i:s') . "</i>";

    $kb = json_encode(['inline_keyboard' => [
        [['text' => 'عدم تایید ❌', 'callback_data' => 'ovRej' . $hash], ['text' => 'تایید ✅', 'callback_data' => $approveCb]],
        [['text' => '👤 مدیریت کاربر', 'callback_data' => 'ovUserNew' . $from_id]],
    ]], JSON_UNESCAPED_UNICODE);
    $to = $target ?? ov_card_target();
    $res = sendPhoto($fileid, $t, $kb, 'HTML', $to);
    // v75: «تأیید هوشمند رسید»
    if (function_exists('ov_air_queue')) { try { ov_air_queue($fileid, $hash, $approveCb, $res, $to); } catch (Throwable $ex) { error_log('ai receipt: ' . $ex->getMessage()); } }
    return $res;
}

/* ------------------------------------------------------------------ reject with a reason */

function ov_reject_finish($hash, $reason, $msgId, $chatId)
{
    $p = ov_q("SELECT * FROM pays WHERE hash_id=?", 's', (string)$hash);
    if (!$p) return false;
    $p = $p[0];
    if(ov_q("UPDATE pays SET state='declined' WHERE hash_id=? AND state IN ('have_sent','pending','send')", 's', (string)$hash)!==1)return false;
    $reason = trim((string)$reason);
    if (function_exists('ov_opay_get') && ($op = ov_opay_get($hash))) { $op['reason'] = $reason; ov_opay_put($hash, $op); }
    opay_tx_update(OVERAL_TENANT_ID, $hash, ['state' => 'declined', 'reason' => $reason, 'done_at' => date('Y-m-d H:i:s')]);
    $msg = "❌ <b>پرداخت شما تایید نشد</b>\n💰 مبلغ: " . number_format((int)$p['price']) . " تومان"
         . ($reason !== '' ? "\n📝 دلیل: " . htmlspecialchars($reason) : '')
         . "\n\nاگر فکر می‌کنید اشتباهی رخ داده، با پشتیبانی در تماس باشید.";
    sendMessage($msg, json_encode(['inline_keyboard' => [[['text' => '🎧 پشتیبانی', 'callback_data' => 'supportSection']]]]), 'HTML', $p['user_id']);
    $label = '❌ رد شد' . ($reason !== '' ? ': ' . mb_substr($reason, 0, 40) : '');
    if ($msgId) bot('editMessageReplyMarkup', ['chat_id' => $chatId, 'message_id' => $msgId, 'reply_markup' => json_encode(['inline_keyboard' => [[['text' => $label, 'callback_data' => 'dontsendanymore']]]], JSON_UNESCAPED_UNICODE)]);
    return true;
}

function ov_receipt_handle()
{
    global $from_id, $userInfo, $update, $message_id, $buttonValues, $removeKeyboard, $cancelKey;
    $data = (string)($GLOBALS['data'] ?? '');
    $text = isset($update->callback_query) ? null : ($GLOBALS['text'] ?? null);
    $step = (string)($userInfo['step'] ?? '');

    if ($data === 'ovCardCancel') {
        setUser();
        alert('لغو شد');
        editText($message_id, '❌ پرداخت لغو شد.');
        sendMessage($GLOBALS['mainValues']['reached_main_menu'] ?? 'منوی اصلی', getMainKeys());
        exit;
    }
    if (!ov_is_admin()) return;

    // «مدیریت کاربر» under a receipt: the profile comes as a new message (the receipt photo stays)
    if (preg_match('/^ovUserNew(\d+)$/', $data, $m)) {
        $pr = function_exists('ov_user_profile') ? ov_user_profile($m[1]) : null;
        alert('');
        if ($pr) sendMessage($pr[0], $pr[1], 'HTML'); else alert('کاربر پیدا نشد', true);
        exit;
    }

    // «عدم تایید ❌»: ask the reason
    if (preg_match('/^ovRej(\w+)$/', $data, $m)) {
        $p = ov_q("SELECT state FROM pays WHERE hash_id=?", 's', $m[1]);
        if (!$p) { alert('این پرداخت پیدا نشد', true); exit; }
        if (!in_array($p[0]['state'], ['have_sent', 'pending', 'send'], true)) { alert('این رسید قبلاً بررسی شده است', true); exit; }
        $chat = $update->callback_query->message->chat->id ?? $from_id;
        setUser('ovRejW' . $m[1] . '|' . $message_id . '|' . $chat);
        alert('');
        sendMessage('📝 دلیل عدم تایید رو بنویس:', json_encode(['inline_keyboard' => [[['text' => '🚫 بدون دلیل', 'callback_data' => 'ovRejN' . $m[1]]]]]));
        sendMessage('یا «انصراف» را بزنید تا رسید دست‌نخورده بماند.', $cancelKey);
        exit;
    }
    if (preg_match('/^ovRejW(\w+)\|(\d+)\|(-?\d+)$/', $step, $m)) {
        $noReason = preg_match('/^ovRejN' . preg_quote($m[1], '/') . '$/', $data);
        if (isset($text) && $text === ($buttonValues['cancel'] ?? '')) {
            setUser();
            sendMessage('رسید دست‌نخورده ماند.', $removeKeyboard);
            sendMessage($GLOBALS['mainValues']['reached_main_menu'] ?? 'منوی اصلی', getAdminKeys());
            exit;
        }
        if ($noReason || (isset($text) && trim($text) !== '')) {
            setUser();
            if ($noReason) { alert('رد شد'); delMessage(); }
            ov_reject_finish($m[1], $noReason ? '' : $text, (int)$m[2], $m[3]);
            sendMessage('✅ رسید رد شد و به کاربر خبر داده شد.', $removeKeyboard);
            sendMessage($GLOBALS['mainValues']['reached_main_menu'] ?? 'منوی اصلی', getAdminKeys());
            exit;
        }
    }
    if (preg_match('/^ovRejN\w+$/', $data)) { alert('این رسید قبلاً بررسی شده است', true); exit; }

    // agency request: reject with a reason too
    if (preg_match('/^agencyDecline(\d+)$/', $data, $m)) {
        $chat = $update->callback_query->message->chat->id ?? $from_id;
        setUser('ovAgRejW' . $m[1] . '|' . $message_id . '|' . $chat);
        alert('');
        sendMessage('📝 دلیل رد درخواست نمایندگی رو بنویس:', json_encode(['inline_keyboard' => [[['text' => '🚫 بدون دلیل', 'callback_data' => 'ovAgRejN' . $m[1]]]]]));
        sendMessage('یا «انصراف» را بزنید تا درخواست دست‌نخورده بماند.', $cancelKey);
        exit;
    }
    if (preg_match('/^ovAgRejW(\d+)\|(\d+)\|(-?\d+)$/', $step, $m)) {
        $noReason = $data === 'ovAgRejN' . $m[1];
        if (isset($text) && $text === ($buttonValues['cancel'] ?? '')) {
            setUser(); sendMessage('درخواست دست‌نخورده ماند.', $removeKeyboard); sendMessage($GLOBALS['mainValues']['reached_main_menu'] ?? 'منوی اصلی', getAdminKeys()); exit;
        }
        if ($noReason || (isset($text) && trim($text) !== '')) {
            setUser();
            if ($noReason) { alert('رد شد'); delMessage(); }
            $reason = $noReason ? '' : trim($text);
            setUser(-1, 'is_agent', $m[1]);
            sendMessage(($GLOBALS['mainValues']['agency_request_declined'] ?? '❌ درخواست نمایندگی شما رد شد') . ($reason !== '' ? "\n📝 دلیل: " . $reason : ''), null, null, $m[1]);
            bot('editMessageReplyMarkup', ['chat_id' => $m[3], 'message_id' => (int)$m[2], 'reply_markup' => json_encode(['inline_keyboard' => [[['text' => '❌ رد شد' . ($reason !== '' ? ': ' . mb_substr($reason, 0, 40) : ''), 'callback_data' => 'overalch']]]], JSON_UNESCAPED_UNICODE)]);
            sendMessage('✅ درخواست رد شد و به کاربر خبر داده شد.', $removeKeyboard);
            sendMessage($GLOBALS['mainValues']['reached_main_menu'] ?? 'منوی اصلی', getAdminKeys());
            exit;
        }
    }
    if (preg_match('/^ovAgRejN\d+$/', $data)) { alert('این درخواست قبلاً بررسی شده است', true); exit; }
}

/** Receipt buttons after the old approve / decline code ran: one clear «✅ تایید شد» / «❌ رد شد» row. */
function ov_receipt_marks($markup)
{
    if (!is_string($markup) || (strpos($markup, 'dontsendanymore') === false && strpos($markup, 'overalch') === false)) return $markup;
    $km = json_decode($markup, true);
    if (!isset($km['inline_keyboard'])) return $markup;
    $done = null; $user = null; $hasRej = false;
    foreach ($km['inline_keyboard'] as $row) foreach ((array)$row as $b) {
        $cb = (string)($b['callback_data'] ?? ''); $t = trim((string)($b['text'] ?? ''));
        if (strpos($cb, 'ovRej') === 0) $hasRej = true;
        if (strpos($cb, 'ovUserNew') === 0) $user = $b;
        if (($cb === 'dontsendanymore' || $cb === 'overalch') && ($t === '✅' || $t === '❌')) $done = $t;
    }
    if ($done === null) return $markup;
    if (!$hasRej && $user === null) {     // older receipts: just a clearer label
        foreach ($km['inline_keyboard'] as $i => $row) foreach ((array)$row as $j => $b)
            if (in_array(trim((string)($b['text'] ?? '')), ['✅', '❌'], true)) $km['inline_keyboard'][$i][$j]['text'] = trim($b['text']) === '✅' ? '✅ تایید شد' : '❌ رد شد';
        return json_encode($km, JSON_UNESCAPED_UNICODE);
    }
    $rows = [[['text' => $done === '✅' ? '✅ تایید شد' : '❌ رد شد', 'callback_data' => 'dontsendanymore']]];
    if ($user) $rows[] = [$user];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE);
}

/* ------------------------------------------------------------------ purchase report for the owner (after a payment went through) */

const OV_GATE_TITLES = ['overal' => 'OverPay', 'zarinpal' => 'زرین‌پال', 'nextpay' => 'نکست‌پی', 'zibal' => 'زیبال', 'aqaye' => 'آقای پرداخت',
    'nowpayment' => 'NowPayments', 'nowpay' => 'NowPayments', 'weswap' => 'درگاه ارزی ریالی', 'tron' => 'ترون', 'stars' => 'استارز تلگرام', 'paystar' => 'پی استار',
    'vandar' => 'وندار', 'bitpay' => 'بیت پی', 'plisio' => 'Plisio', 'ton' => 'TON', 'pm' => 'پرفکت مانی', 'wallet' => 'کیف پول', 'card' => 'کارت به کارت'];
function ov_gate_title($g) { $g = (string)$g; return OV_GATE_TITLES[$g] ?? OV_GATE_TITLES[strtolower($g)] ?? $g; }

/**
 * $kind: buy | renew | day | volume | wallet
 * $info: remark, server_id, plan_id, volume, days, extra, wallet_before
 */
function ov_buy_report($kind, $uid, $amount, $gate, $hash, array $info = [])
{
    global $admin;
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $u = ov_q("SELECT * FROM users WHERE userid=?", 's', (string)$uid); $u = $u[0] ?? [];
    $un = trim((string)($u['username'] ?? '')); $un = ($un !== '' && $un !== 'ندارد') ? ltrim($un, '@') : '';
    $phone = trim((string)($u['phone'] ?? ''));
    if ($phone === '' && $hash && function_exists('ov_opay_get')) $phone = (string)(ov_opay_get($hash)['phone'] ?? '');
    $name = trim((string)($u['name'] ?? '')) !== '' ? $u['name'] : 'بدون نام';
    [$ico, $head] = ['buy' => ['🛍', 'خرید جدید'], 'renew' => ['♻️', 'تمدید سرویس'], 'day' => ['⏰', 'افزایش زمان'], 'volume' => ['🔋', 'افزایش حجم'], 'wallet' => ['💰', 'شارژ کیف پول']][$kind] ?? ['✅', 'پرداخت'];
    // v66: renewals paid inside the bot's own app are marked as such
    if ($hash && ov_q("SHOW TABLES LIKE 'app_renew'") && ov_q("SELECT id FROM app_renew WHERE ref=?", 's', (string)$hash)) $head .= ' · 📱 از اپلیکیشن';
    $nth = (int)(ov_q("SELECT COUNT(*) c FROM orders_list WHERE userid=?", 's', (string)$uid)[0]['c'] ?? 0);
    $line = '┄┄┄┄┄┄┄┄┄┄┄┄┄┄┄';

    $t = "$ico <b>$head</b>  ·  " . $e(ov_gate_title($gate)) . "\n$line\n";
    $t .= "<blockquote>👤 <b>مشخصات کاربر</b>\n"
        . "▫️ نام: <a href=\"tg://user?id=" . $e($uid) . "\">" . $e($name) . "</a>\n"
        . "▫️ آیدی: <code>" . $e($uid) . "</code>\n"
        . "▫️ یوزرنیم: " . ($un !== '' ? '@' . $e($un) : '<i>ندارد</i>') . "\n"
        . "▫️ شماره: " . ($phone !== '' ? '<code>' . $e($phone) . '</code>' : '<i>ثبت نشده</i>') . "\n"
        . "▫️ موجودی: <b>" . number_format((int)($u['wallet'] ?? 0)) . "</b> تومان"
        . ($nth > 0 ? "\n▫️ تعداد سرویس‌ها: <b>" . number_format($nth) . "</b>" : '') . "</blockquote>\n";
    if ($kind === 'wallet') {
        $before = isset($info['wallet_before']) ? (int)$info['wallet_before'] : (int)($u['wallet'] ?? 0) - (int)$amount;
        $t .= "<blockquote>👛 <b>مشخصات شارژ</b>\n▫️ موجودی قبل: " . number_format($before) . " تومان\n▫️ مبلغ شارژ: <b>+" . number_format((int)$amount) . "</b> تومان\n▫️ موجودی بعد: " . number_format($before + (int)$amount) . " تومان</blockquote>\n";
    } else {
        $srv = (string)($info['server'] ?? '');
        if ($srv === '' && !empty($info['server_id'])) { $s = ov_q("SELECT title FROM server_info WHERE id=?", 'i', (int)$info['server_id']); $srv = $s[0]['title'] ?? ''; }
        $plan = '';
        $category = '';
        if (!empty($info['plan_id'])) {
            $p = ov_q("SELECT p.title,p.catid,p.smile_protocols,p.protocol,c.title AS category_title FROM server_plans p LEFT JOIN server_categories c ON c.id=p.catid WHERE p.id=?", 'i', (int)$info['plan_id']);
            $plan = $p[0]['title'] ?? '';
            $category = sxSaleCategory($p[0]['category_title'] ?? '',$p[0]??[]);
        }
        $rows = [];
        if ($srv !== '') $rows[] = "▫️ سرور: " . $e($srv);
        if ($kind === 'buy' && $plan !== '') $rows[] = "▫️ دسته: " . $e($category !== '' ? $category : 'بدون دسته');
        if ($plan !== '') $rows[] = "▫️ پلن: " . $e($plan);
        if (!empty($info['remark'])) $rows[] = "▫️ نام سرویس: <code>" . $e($info['remark']) . "</code>";
        if (isset($info['volume']) && $info['volume'] !== '') $rows[] = ($kind === 'volume' ? '▫️ حجم اضافه: ' : '▫️ حجم: ') . (((float)$info['volume'] > 0) ? '<b>' . ((float)$info['volume'] + 0) . '</b> گیگ' : 'نامحدود');
        if (isset($info['days']) && $info['days'] !== '') $rows[] = ($kind === 'day' ? '▫️ زمان اضافه: ' : '▫️ مدت: ') . (((float)$info['days'] > 0) ? '<b>' . ((float)$info['days'] + 0) . '</b> روز' : 'نامحدود');
        if (!empty($info['extra'])) $rows[] = '▫️ ' . $e(preg_replace('/^[^\p{L}\p{N}]+/u', '', (string)$info['extra']));
        if ($rows) $t .= "<blockquote>📦 <b>مشخصات سرویس</b>\n" . implode("\n", $rows) . "</blockquote>\n";
    }
    $how = 'دستی (تأیید مدیر)';
    if ($gate === 'wallet') $how = 'خودکار (کسر از کیف پول)';
    elseif ($gate === 'overal' && $hash) { if ((ov_opay_get($hash)['via'] ?? '') === 'sms') $how = 'خودکار با پیامک بانک'; }
    elseif ($gate !== 'overal' && $gate !== 'card') $how = 'خودکار (درگاه آنلاین)';
    $t .= "<blockquote>💳 <b>مشخصات پرداخت</b>\n▫️ مبلغ: <b>" . number_format((int)$amount) . "</b> تومان\n▫️ روش: " . $e(ov_gate_title($gate)) . "\n▫️ تأیید: $how"
        . ($hash ? "\n▫️ کد فاکتور: <code>" . $e($hash) . "</code>" : '') . "</blockquote>\n$line\n🕐 " . jdate('Y/m/d  ·  H:i:s');
    $kb = [
        [['text' => '👤 مدیریت کاربر', 'callback_data' => 'ovUserNew' . $uid, 'style' => 'primary']],
        [['text' => '📦 سرویس‌های کاربر', 'callback_data' => 'uS' . $uid . '_1', 'style' => 'success'], ['text' => '💬 چت با کاربر', 'url' => $un !== '' ? 'https://t.me/' . $un : 'tg://user?id=' . $uid]],
    ];
    sendMessage($t, json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE), 'HTML', $admin);
    // v68: the short public report in the owner's channel / group
    if (function_exists('ov_pubrep_send')) { try { ov_pubrep_send($kind, $uid, $amount, (string)$hash, $info); } catch (Throwable $ex) {} }
}
