<?php
/**
 * SmileXray v39: «OverPay» — a card-to-card page on the web (pay/overal.php)
 * and automatic approval from the bank SMS forwarded by the owner's phone (pay/sms.php).
 */

/* ------------------------------------------------------------------ what the customer entered */

function ov_opay_get($hash) { $m = ov_json_setting('OPAY'); return (array)($m[(string)$hash] ?? []); }
function ov_opay_put($hash, array $v)
{
    $m = ov_json_setting('OPAY');
    $m[(string)$hash] = $v;
    $cut = time() - 3 * 86400;
    foreach ($m as $k => $x) if ((int)($x['at'] ?? 0) < $cut) unset($m[$k]);
    ov_setting_put('OPAY', json_encode($m, JSON_UNESCAPED_UNICODE));
}

/** The key the phone sends with every SMS (made once). */
function ov_opay_key()
{
    $c = ov_gwc('overal');
    if (empty($c['smsKey'])) { $c['smsKey'] = bin2hex(random_bytes(16)); ov_gwc_put('overal', $c); }
    return $c['smsKey'];
}
function ov_opay_sms_url() { return opay_base(OVERAL_TENANT_ID) . 'sms.php?key=' . ov_opay_key(); }

const OV_BANK_BIN = ['603799' => 'بانک ملی', '589210' => 'بانک سپه', '627648' => 'توسعه صادرات', '627961' => 'صنعت و معدن', '603770' => 'بانک کشاورزی', '628023' => 'بانک مسکن',
    '627760' => 'پست بانک', '502908' => 'توسعه تعاون', '627412' => 'اقتصاد نوین', '622106' => 'بانک پارسیان', '639194' => 'بانک پارسیان', '502229' => 'بانک پاسارگاد', '639347' => 'بانک پاسارگاد',
    '627488' => 'بانک کارآفرین', '621986' => 'بانک سامان', '639346' => 'بانک سینا', '639607' => 'بانک سرمایه', '636214' => 'بانک آینده', '502806' => 'بانک شهر', '502938' => 'بانک دی',
    '603769' => 'بانک صادرات', '610433' => 'بانک ملت', '991975' => 'بانک ملت', '627353' => 'بانک تجارت', '585983' => 'بانک تجارت', '589463' => 'بانک رفاه', '505785' => 'ایران زمین',
    '505416' => 'بانک گردشگری', '606373' => 'قرض‌الحسنه مهر', '504172' => 'بانک رسالت', '636795' => 'بانک مرکزی', '507677' => 'موسسه نور', '606256' => 'موسسه ملل', '505801' => 'موسسه کوثر', '628157' => 'موسسه توسعه'];
function ov_bank_of($num) { $d = preg_replace('/\D/', '', (string)$num); return OV_BANK_BIN[substr($d, 0, 6)] ?? ''; }
function ov_en_digits($s) { return strtr((string)$s, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']); }
function ov_luhn($n) { if (!preg_match('/^\d{16}$/', $n)) return false; $s = 0; for ($i = 0; $i < 16; $i++) { $d = (int)$n[$i]; if ($i % 2 === 0) { $d *= 2; if ($d > 9) $d -= 9; } $s += $d; } return $s % 10 === 0; }

/** What a pay row is for, in words (title, service line). */
function ov_pay_label(array $p)
{
    $t = (string)$p['type'];
    if ($t === 'INCREASE_WALLET') return ['شارژ کیف پول', ''];
    if ($t === 'RENEW_ACCOUNT' || $t === 'RENEW_SCONFIG') {
        $o = ov_q("SELECT remark FROM orders_list WHERE id=?", 'i', (int)$p['plan_id']);
        return ['تمدید سرویس', $o[0]['remark'] ?? ''];
    }
    if (strpos($t, 'INCREASE_DAY') === 0) return ['افزایش زمان', ''];
    if (strpos($t, 'INCREASE_VOLUME') === 0) return ['افزایش حجم', ''];
    $pl = ov_q("SELECT title, volume, days FROM server_plans WHERE id=?", 'i', (int)$p['plan_id']);
    if ($pl) return ['خرید سرویس', trim($pl[0]['title'] . ' · ' . ((float)$pl[0]['volume'] > 0 ? ((float)$pl[0]['volume'] + 0) . ' گیگ' : 'نامحدود') . ' · ' . ((int)$pl[0]['days'] > 0 ? (int)$pl[0]['days'] . ' روز' : 'نامحدود'))];
    return ['خرید سرویس', (string)$p['description']];
}

/* ------------------------------------------------------------------ owner side */

/** Receipt (text) to the owner when the customer presses «واریز کردم». */
function ov_opay_notify_owner($hash)
{
    $p = ov_q("SELECT * FROM pays WHERE hash_id=?", 's', (string)$hash);
    if (!$p) return;
    $p = $p[0]; $o = ov_opay_get($hash);
    $u = ov_q("SELECT * FROM users WHERE userid=?", 's', (string)$p['user_id']);
    $u = $u[0] ?? [];
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    [$title, $svc] = ov_pay_label($p);
    $un = trim((string)($u['username'] ?? '')); $un = ($un !== '' && $un !== 'ندارد') ? '@' . ltrim($un, '@') : '—';
    $src = (string)($o['card'] ?? '');
    $t = "❗️| 💳 $title ( OverPay )\n\n"
       . "<blockquote><b>مشخصات کاربر</b>\n◽️ آیدی کاربر: <code>" . $e($p['user_id']) . "</code>\n👨‍💼 اسم کاربر: " . $e($u['name'] ?? '') . "\n⚡️ نام کاربری: " . $e($un)
       . "\n📱 شماره تماس: <code>" . $e($o['phone'] ?? '') . "</code>\n\n💰 موجودی کاربر: " . number_format((int)($u['wallet'] ?? 0)) . " تومان</blockquote>\n\n"
       . "<blockquote><b>مشخصات پرداخت</b>\n" . ($svc !== '' ? "✏️ " . $e($svc) . "\n" : '')
       . "💳 کارت مبدا: <code>" . $e(trim(chunk_split($src, 4, ' '))) . "</code>" . (ov_bank_of($src) ? ' (' . ov_bank_of($src) . ')' : '') . "\n👤 صاحب کارت مبدا: " . $e($o['holder'] ?? '')
       . "\n\n💰 مبلغ: " . number_format((int)$p['price']) . " تومان</blockquote>\n\n"
       . "<blockquote><b>اطلاعات واریزی</b>\n💳 کارت مقصد: <code>" . $e($o['dest'] ?? '') . "</code>\n👤 نگهدارنده: " . $e($o['destHolder'] ?? '') . "</blockquote>\n\n"
       . (!empty(ov_gwc('overal')['sms']) ? "📩 <i>اگر پیامک بانک برسد، خودکار تأیید می‌شود.</i>\n" : '')
       . "<i>" . jdate('Y/m/d H:i:s') . "</i>";
    $kb = json_encode(['inline_keyboard' => [
        [['text' => 'عدم تایید ❌', 'callback_data' => 'ovRej' . $hash], ['text' => 'تایید ✅', 'callback_data' => 'ovOpOk' . $hash]],
        [['text' => '👤 مدیریت کاربر', 'callback_data' => 'ovUserNew' . $p['user_id']]],
    ]], JSON_UNESCAPED_UNICODE);
    $r = sendMessage($t, $kb, 'HTML', ov_card_target());
    if (is_object($r) && !empty($r->ok)) ov_q("UPDATE pays SET message_id=?, chat_id=? WHERE hash_id=?", 'iss', (int)$r->result->message_id, (string)$r->result->chat->id, (string)$hash);
}

/** Approve: the same delivery the online gateways use. $how goes into the owner's receipt. */
function ov_opay_approve($hash, $how = 'manual')
{
    $p = ov_q("SELECT * FROM pays WHERE hash_id=?", 's', (string)$hash);
    if (!$p || !in_array($p[0]['state'], ['pending', 'send'], true)) return false;
    $sent = ov_complete_pay($hash, 'overal');
    $p2 = ov_q("SELECT state FROM pays WHERE hash_id=?", 's', (string)$hash);
    $ok = $p2 && !in_array($p2[0]['state'], ['pending', 'send'], true);
    if (!$ok && $sent) { sleep(2); $p2 = ov_q("SELECT state FROM pays WHERE hash_id=?", 's', (string)$hash); $ok = $p2 && !in_array($p2[0]['state'], ['pending', 'send'], true); }
    if ($ok) opay_tx_save(OVERAL_TENANT_ID, $hash, ['state' => 'approved', 'via' => $how === 'sms' ? 'sms' : 'manual', 'done_at' => date('Y-m-d H:i:s')]);
    if ($ok && !empty($p[0]['message_id'])) {
        bot('editMessageReplyMarkup', ['chat_id' => $p[0]['chat_id'], 'message_id' => (int)$p[0]['message_id'], 'reply_markup' => json_encode(['inline_keyboard' => [
            [['text' => $how === 'sms' ? '✅ تایید خودکار با پیامک' : '✅ تایید شد', 'callback_data' => 'dontsendanymore']],
            [['text' => '👤 مدیریت کاربر', 'callback_data' => 'ovUserNew' . $p[0]['user_id']]]]], JSON_UNESCAPED_UNICODE)]);
    }
    return $ok;
}

/* ------------------------------------------------------------------ bank SMS */

/** Amount (toman) and the card digits a bank SMS talks about; null when it is not a deposit. */
function ov_sms_parse($text)
{
    $t = ov_en_digits((string)$text);
    $t = str_replace(['٬', '،'], ',', $t);
    $flat = preg_replace('/\s+/u', ' ', $t);
    if (!preg_match('/واریز|انتقال\s*به|انتقال\s*وجه\s*به|دریافت|\+\s*[\d,]{3,}|[\d,]{3,}\s*\+|deposit|credit/iu', $flat)) return null;
    if (preg_match('/برداشت|خرید|\-\s*[\d,]{4,}|[\d,]{4,}\s*\-/u', $flat) && !preg_match('/واریز|\+/u', $flat)) return null;
    // the balance is not the amount
    $noBal = preg_replace('/(مانده|موجودی|باقیمانده|balance)\s*[:：]?\s*[\d,]+/iu', ' ', $flat);
    $amount = null;
    foreach (['/(?:واریز|انتقال\s*به|دریافت|مبلغ|\+)\s*[:：]?\s*([\d][\d,\.]{2,})/u', '/([\d][\d,\.]{2,})\s*(?:ریال|تومان)?\s*\+/u', '/([\d]{1,3}(?:,\d{3})+)/u'] as $re) {
        if (preg_match($re, $noBal, $m)) { $amount = (int)str_replace([',', '.'], '', $m[1]); break; }
    }
    if (!$amount) return null;
    $toman = preg_match('/تومان/u', $noBal) ? $amount : (int)round($amount / 10);
    $last4 = preg_match('/\*+\s*(\d{4})\b|(\d{4})\s*\*+|کارت\s*[:：]?\s*\d*\*+(\d{4})/u', $flat, $m) ? ($m[1] ?: ($m[2] ?: $m[3])) : '';
    return ['toman' => $toman, 'rial' => $toman * 10, 'last4' => $last4];
}

function ov_sms_log($row)
{
    $l = (array)json_decode((string)ov_setting('OPAY_SMS', '[]'), true);
    array_unshift($l, $row);
    ov_setting_put('OPAY_SMS', json_encode(array_slice($l, 0, 30), JSON_UNESCAPED_UNICODE));
}

/** One bank SMS in: find the waiting payment with that exact amount and approve it. Returns a short result. */
function ov_sms_handle($text, $from = '')
{
    global $admin;
    $r = ov_sms_parse($text);
    $row = ['at' => time(), 'from' => mb_substr((string)$from, 0, 40), 'text' => mb_substr((string)$text, 0, 300), 'res' => ''];
    if (!$r) { $row['res'] = 'not a deposit'; ov_sms_log($row); opay_sms_save(OVERAL_TENANT_ID, $from, $text, 0, 'not_deposit'); return 'ignored'; }
    $since = time() - 3 * 3600;
    $cands = [];
    foreach (ov_json_setting('OPAY') as $hash => $o) {
        if ((int)($o['at'] ?? 0) < $since || empty($o['dest'])) continue;
        $p = ov_q("SELECT hash_id, price, state FROM pays WHERE hash_id=? AND state IN ('pending','send')", 's', (string)$hash);
        if ($p && (int)$p[0]['price'] === (int)$r['toman']) $cands[] = [$hash, $o];
    }
    if (count($cands) > 1 && $r['last4'] !== '') {
        $f = array_values(array_filter($cands, function ($c) use ($r) { return substr((string)($c[1]['card'] ?? ''), -4) === $r['last4']; }));
        if ($f) $cands = $f;
    }
    if (count($cands) !== 1) {
        $row['res'] = count($cands) ? 'several matches' : 'no match ' . number_format($r['toman']);
        ov_sms_log($row);
        opay_sms_save(OVERAL_TENANT_ID, $from, $text, $r['toman'], count($cands) ? 'several' : 'no_match');
        return $row['res'];
    }
    [$hash, $o] = $cands[0];
    // v51: the deposit is found, but the buyer first sees «در حال بررسی واریز» for a few seconds on the payment page
    // (even if they forgot «واریز کردم»); the page then asks for the approval. If the page is closed, cron approves it.
    $o['via'] = 'sms'; $o['hit'] = time(); $o['sms_toman'] = (int)$r['toman']; ov_opay_put($hash, $o);
    $row['res'] = 'matched ' . $hash;
    ov_sms_log($row);
    opay_sms_save(OVERAL_TENANT_ID, $from, $text, $r['toman'], 'approved', $hash);
    return $row['res'];
}

/** v51: approve a payment the bank SMS already matched (from the payment page, or cron when the page was closed). */
function ov_opay_finish_hit($hash)
{
    global $admin;
    // one at a time: the page and cron may both try, the service must be delivered once
    $lk = fopen(OVERAL_DATA . '/opay-' . preg_replace('/\W/', '', (string)$hash) . '.lock', 'c');
    if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) return false;
    try {
        $o = ov_opay_get($hash);
        if (empty($o['hit'])) return false;
        $ok = ov_opay_approve($hash, 'sms');
        $p = ov_q("SELECT state FROM pays WHERE hash_id=?", 's', (string)$hash);
        if (!$ok) {               // already approved another way: forget the match; otherwise try again next minute
            if (!$p || !in_array($p[0]['state'], ['pending', 'send'], true)) { $o = ov_opay_get($hash); unset($o['hit']); ov_opay_put($hash, $o); }
            return false;
        }
        $o = ov_opay_get($hash); unset($o['hit']); $o['done'] = time(); ov_opay_put($hash, $o);
    } finally { flock($lk, LOCK_UN); fclose($lk); }
    sendMessage("📩 <b>تأیید خودکار با پیامک</b>\n💰 " . number_format((int)($o['sms_toman'] ?? 0)) . " تومان · فاکتور <code>$hash</code>", null, 'HTML', $admin);
    return true;
}
/** Cron: matched payments whose page did not come back for them (closed tab) are approved after a minute. */
function ov_opay_cron_hits()
{
    foreach (ov_json_setting('OPAY') as $hash => $o) if (!empty($o['hit']) && (int)$o['hit'] < time() - 60) ov_opay_finish_hit($hash);
}

/* ------------------------------------------------------------------ owner guide */

function ov_opay_status_rows()
{
    global $botState;
    $l = (array)json_decode((string)ov_setting('OPAY_SMS', '[]'), true);
    $ico = ['ok' => '✅', 'warn' => '🟡', 'off' => '❌'];
    $out = '';
    foreach (opay_status(ov_gwc('overal'), count(ov_cards()), ov_gw_on('overal'), opay_allowed(OVERAL_TENANT_ID), (int)($l[0]['at'] ?? 0)) as [$st, $label]) $out .= $ico[$st] . ' ' . $label . "\n";
    return $out;
}
function ov_opay_guide($first = false)
{
    $t = "📖 <b>راهنمای راه‌اندازی «OverPay»</b>\n\n"
       . ($first ? "این درگاه به مشتری یک صفحه پرداخت می‌دهد: کارت مقصد و مبلغ دقیق را می‌بیند، واریز می‌کند و شما تأیید می‌کنید (یا پیامک بانک خودکار تأیید می‌کند).\n\n" : '')
       . "<b>وضعیت شما</b>\n" . ov_opay_status_rows() . "\n";
    $n = ['1️⃣', '2️⃣', '3️⃣', '4️⃣', '5️⃣', '6️⃣', '7️⃣', '8️⃣'];
    foreach (opay_guide_steps() as $i => [$title, $body]) $t .= $n[$i] . ' <b>' . htmlspecialchars($title) . "</b>\n" . htmlspecialchars($body) . "\n\n";
    $t .= "💡 <b>نکته‌ها</b>\n";
    foreach (opay_guide_tips() as $tip) $t .= '▫️ ' . htmlspecialchars($tip) . "\n";
    return [$t, ov_kb([[['text' => '➕ ثبت کارت مقصد', 'callback_data' => 'ovGateCards_overal'], ['text' => '📲 اتصال گوشی', 'callback_data' => 'ovOpSms']],
                       [['text' => '⚙️ رفتن به تنظیمات درگاه', 'callback_data' => 'ovGateP_overal']]])];
}

/* ------------------------------------------------------------------ v44: compact settings page */

function ov_opay_page()
{
    $c = ov_gwc('overal'); $cc = ov_gwc('card');
    $on = function ($v) { return $v ? '✅' : '❌'; };
    $rand = !empty($c['rand']) || !empty($c['sms']);
    $rows = [
        [['text' => '📖 راهنما', 'callback_data' => 'ovOpHelp'], ['text' => '📲 اتصال گوشی', 'callback_data' => 'ovOpSms']],
        [['text' => 'درگاه: ' . (ov_gw_on('overal') ? '✅ روشن' : '❌ خاموش'), 'callback_data' => 'ovGateS_overalPayState_overal'], ['text' => '📩 تأیید با پیامک: ' . $on(!empty($c['sms'])), 'callback_data' => 'ovGateT_sms_overal']],
        [['text' => '💳 کارت‌های مقصد (' . count(ov_cards()) . ' کارت)', 'callback_data' => 'ovGateCards_overal']],
        [['text' => '🎲 مبلغ رندم: ' . $on($rand), 'callback_data' => 'ovGateT_rand_overal'], ['text' => '↕️ ' . number_format((int)($c['randMin'] ?? $cc['randMin'] ?? 50)) . ' تا ' . number_format((int)($c['randMax'] ?? $cc['randMax'] ?? 800)) . ' تومان', 'callback_data' => 'ovGateR_overal']],
        [['text' => '🛒 خرید: ' . $on($c['buy'] ?? 1), 'callback_data' => 'ovGateT_buy_overal'], ['text' => '👛 شارژ کیف پول: ' . $on($c['wallet'] ?? 1), 'callback_data' => 'ovGateT_wallet_overal']],
        [['text' => '📜 پیامک‌های دریافتی', 'callback_data' => 'ovOpLog'], ['text' => '⚙️ بیشتر', 'callback_data' => 'ovGateM_overal']],
    ];
    if (!opay_allowed(OVERAL_TENANT_ID)) array_unshift($rows, [['text' => '⛔️ این درگاه توسط مدیریت SmileXray برای ربات شما غیرفعال شده', 'callback_data' => 'dontsendanymore']]);
    $rows[] = ov_back('ovGate');
    $t = "💳 <b>OverPay</b>\n\n<b>وضعیت شما</b>\n" . ov_opay_status_rows()
       . (!empty($c['sms']) && empty($c['rand']) ? "\n<i>با تأیید پیامکی، مبلغ رندم همیشه روشن است.</i>\n" : '')
       . "\nروی هر گزینه بزنید تا تغییر کند.";
    return [$t, ov_kb($rows)];
}
function ov_opay_more()
{
    $c = ov_gwc('overal');
    $rows = [
        [['text' => '🎁 کش‌بک: ' . (!empty($c['cb']) ? ($c['cb'] + 0) . '%' : 'تنظیم نشده'), 'callback_data' => 'ovGateN_cb_overal'], ['text' => '💰 حداقل کش‌بک: ' . (!empty($c['cbMin']) ? number_format($c['cbMin']) . ' ت' : 'تنظیم نشده'), 'callback_data' => 'ovGateN_cbMin_overal']],
        [['text' => '✏️ نام روی دکمه پرداخت: ' . ($c['name'] ?? 'پیش‌فرض'), 'callback_data' => 'ovGateName_overal']],
        [['text' => '🔄 ساخت آدرس پیامک جدید', 'callback_data' => 'ovOpKey']],
        ov_back('ovGateP_overal'),
    ];
    return ["⚙️ <b>تنظیمات بیشتر — OverPay</b>\n\n🎁 کش‌بک: درصدی از شارژ کیف پول که به کاربر هدیه داده می‌شود.\n✏️ نام: متنی که مشتری روی دکمه پرداخت می‌بیند.\n🔄 آدرس جدید: اگر آدرس پیامک لو رفته، یک آدرس تازه بسازید (آدرس قبلی از کار می‌افتد).", ov_kb($rows)];
}

/* ------------------------------------------------------------------ v44: phone guide with pictures */

/** [picture file, caption] for each step; $os = ios | and */
function ov_phone_steps($os) { return opay_phone_steps($os, ov_opay_sms_url()); }
/** Picture file of a step: assets/guide/NAME.png */
function ov_phone_pic($name) { return dirname(__DIR__) . '/assets/guide/' . $name . '.png'; }
/** Sends (or replaces) the photo of step $n with « قبلی / بعدی » buttons. */
function ov_phone_show($os, $n)
{
    global $message_id, $from_id, $botToken;
    $steps = ov_phone_steps($os);
    $n = max(0, min(count($steps) - 1, (int)$n));
    [$pic, $cap] = $steps[$n];
    $nav = [];
    if ($n > 0) $nav[] = ['text' => '▶️ قبلی', 'callback_data' => "ovOpG_{$os}_" . ($n - 1)];
    $nav[] = ['text' => ($n + 1) . ' از ' . count($steps), 'callback_data' => 'dontsendanymore'];
    if ($n < count($steps) - 1) $nav[] = ['text' => 'بعدی ◀️', 'callback_data' => "ovOpG_{$os}_" . ($n + 1)];
    $kb = [$nav];
    if ($n === count($steps) - 1) $kb[] = [['text' => '🧪 تست اتصال', 'callback_data' => 'ovOpTest']];
    $kb[] = [['text' => '🔙 برگشت', 'callback_data' => 'ovOpSmsN']];
    $cap = ($os === 'ios' ? '🍏 <b>آیفون</b>' : '🤖 <b>اندروید</b>') . " — اتصال گوشی\n\n" . $cap;
    $markup = json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE);
    // Telegram file ids are kept so a picture is uploaded once per bot
    $fid = ov_json_setting('GUIDE_FID');
    $file = ov_phone_pic($pic);
    $media = !empty($fid[$pic]) ? $fid[$pic] : (is_file($file) ? 'attach://pic' : null);
    $res = null;
    $cb = isset($GLOBALS['update']->callback_query->message->photo);
    if ($cb && $media) $res = ov_tg_multipart('editMessageMedia', ['chat_id' => $from_id, 'message_id' => $message_id, 'reply_markup' => $markup,
        'media' => json_encode(['type' => 'photo', 'media' => $media, 'caption' => $cap, 'parse_mode' => 'HTML'], JSON_UNESCAPED_UNICODE)], $media === 'attach://pic' ? $file : null);
    if (empty($res->ok)) {
        if ($cb || !empty($GLOBALS['data'])) delMessage();
        if ($media) $res = ov_tg_multipart('sendPhoto', ['chat_id' => $from_id, 'caption' => $cap, 'parse_mode' => 'HTML', 'reply_markup' => $markup] + ($media !== 'attach://pic' ? ['photo' => $media] : []), $media === 'attach://pic' ? $file : null, 'photo');
        if (empty($res->ok)) { sendMessage($cap, $markup, 'HTML'); return; }       // no picture: the text still guides
    }
    $ph = $res->result->photo ?? null;
    if (is_array($ph) && $ph && empty($fid[$pic])) { $fid[$pic] = end($ph)->file_id; ov_setting_put('GUIDE_FID', json_encode($fid)); }
}
/** Bot API call with one uploaded file ($field = 'photo' for sendPhoto, 'pic' for attach://pic). */
function ov_tg_multipart($method, array $p, $file = null, $field = 'pic')
{
    global $botToken;
    if ($file) $p[$field] = new CURLFile($file, 'image/png', basename($file));
    $ch = curl_init(OVERAL_TG . "/bot{$botToken}/$method");
    sxTelegramCurl($ch);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $p, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40]);
    $r = curl_exec($ch); curl_close($ch);
    return json_decode((string)$r);
}
/** Text of the «📲 اتصال گوشی» page. */
function ov_opay_phone_page()
{
    $c = ov_gwc('overal');
    $u = ov_opay_sms_url();
    $t = "📲 <b>اتصال گوشی برای تأیید خودکار</b>\n\n"
       . "گوشی‌ای که پیامک‌های بانکِ کارت مقصد روی آن می‌آید، هر پیامک بانک را به آدرس اختصاصی شما می‌فرستد و ربات پرداخت را خودکار تأیید می‌کند.\n\n"
       . "🔗 آدرس اختصاصی:\n<code>" . htmlspecialchars($u) . "</code>\n⚠️ این آدرس را به کسی ندهید.\n\n"
       . (empty($c['sms']) ? "🟡 «📩 تأیید با پیامک» هنوز خاموش است؛ بعد از اتصال روشنش کنید.\n\n" : '')
       . "گوشی شما کدام است؟ 👇";
    $kb = ov_kb([
        [['text' => '🍏 آیفون', 'callback_data' => 'ovOpG_ios_0'], ['text' => '🤖 اندروید', 'callback_data' => 'ovOpG_and_0']],
        [['text' => '🧪 تست اتصال', 'callback_data' => 'ovOpTest']],
        ov_back('ovGateP_overal'),
    ]);
    return [$t, $kb];
}

/* ------------------------------------------------------------------ owner buttons in the bot */

function ov_opay_handle()
{
    global $message_id;
    $data = (string)($GLOBALS['data'] ?? '');
    if ($data === '' || !ov_is_admin()) return;
    if ($data === 'ovOpHelp' || $data === 'ovGateP_overal') {
        if (function_exists('ov_perm2') && !ov_perm2('gateways')) { alert('⛔️ به این بخش دسترسی ندارید'); exit; }
        $c = ov_gwc('overal');
        if ($data === 'ovGateP_overal' && !empty($c['helpSeen'])) return;      // the normal settings page
        if (empty($c['helpSeen'])) { $c['helpSeen'] = 1; ov_gwc_put('overal', $c); }
        setUser();
        [$t, $k] = ov_opay_guide($data === 'ovGateP_overal');
        ov_show($t, $k);
        exit;
    }
    if (preg_match('/^ovOpOk(\w+)$/', $data, $m)) {
        alert('⏳ در حال ارسال سرویس…');
        if (!ov_opay_approve($m[1], 'manual')) alert('این پرداخت قبلاً بررسی شده یا پیدا نشد', true);
        exit;
    }
    if ($data === 'ovOpSms' || $data === 'ovOpSmsN') {
        [$t, $k] = ov_opay_phone_page();
        if ($data === 'ovOpSmsN' || isset($GLOBALS['update']->callback_query->message->photo)) { delMessage(); sendMessage($t, $k, 'HTML'); } else ov_show($t, $k);
        exit;
    }
    if (preg_match('/^ovOpG_(ios|and)_(\d+)$/', $data, $m)) { ov_phone_show($m[1], (int)$m[2]); exit; }
    if ($data === 'ovOpTest') {
        $c = ov_gwc('overal');
        $l = (array)json_decode((string)ov_setting('OPAY_SMS', '[]'), true);
        $ping = (int)($c['pingAt'] ?? 0); $sms = (int)($l[0]['at'] ?? 0);
        $ago = function ($ts) { $d = time() - $ts; return $d < 90 ? 'همین الان' : ($d < 3600 ? floor($d / 60) . ' دقیقه پیش' : ($d < 86400 ? floor($d / 3600) . ' ساعت پیش' : jdate('m/d H:i', $ts))); };
        if (!$ping && !$sms) $msg = "❌ هنوز چیزی از گوشی نرسیده.\n\nمراحل راهنما را کامل کنید و در برنامه گوشی یک بار اجرا / تست را بزنید، بعد دوباره تست کنید.";
        else {
            $msg = "✅ گوشی به ربات وصل است\n\n📡 آخرین تماس: " . $ago(max($ping, $sms));
            if ($sms) $msg .= "\n📩 آخرین پیامک: " . $ago($sms) . "\nنتیجه: " . mb_substr((string)($l[0]['res'] ?? ''), 0, 30);
            if (empty($c['sms'])) $msg .= "\n\n🟡 «تأیید با پیامک» خاموش است";
        }
        alert($msg, true);
        exit;
    }
    if ($data === 'ovOpKey') {
        $c = ov_gwc('overal'); $c['smsKey'] = bin2hex(random_bytes(16)); ov_gwc_put('overal', $c);
        alert('آدرس جدید ساخته شد؛ آدرس قبلی دیگر کار نمی‌کند. آن را در برنامه گوشی عوض کنید.', true);
        [$t, $k] = ov_opay_phone_page(); ov_show($t, $k); exit;
    }
    if ($data === 'ovOpLog') {
        $l = (array)json_decode((string)ov_setting('OPAY_SMS', '[]'), true);
        $t = "📜 <b>آخرین پیامک‌های دریافتی</b>\n\n";
        if (!$l) $t .= "هنوز پیامکی نرسیده. برنامه گوشی را از «🔗 آدرس پیامک» تنظیم کنید.";
        foreach (array_slice($l, 0, 10) as $x) {
            $res = (string)($x['res'] ?? '');
            $ico = strpos($res, 'approved') === 0 ? '✅' : (strpos($res, 'no match') === 0 ? '⚪️' : '➖');
            $t .= $ico . ' <i>' . jdate('m/d H:i', (int)$x['at']) . "</i> · " . htmlspecialchars($res) . "\n<code>" . htmlspecialchars(mb_substr((string)$x['text'], 0, 120)) . "</code>\n\n";
        }
        ov_show($t, ov_kb([[['text' => '🔄 بروزرسانی', 'callback_data' => 'ovOpLog']], ov_back('ovGateP_overal')]));
        exit;
    }
}
