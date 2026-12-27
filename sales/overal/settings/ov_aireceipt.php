<?php
/**
 * v75: «تأیید هوشمند رسید» — card-to-card receipts read by an AI vision model (any bank, any banking app screenshot,
 * ATM or POS slip). The model reads amount, destination card, tracking number and time; the bot checks them against
 * the invoice, the owner's cards and earlier receipts. When everything matches the payment is approved by itself
 * (through the same approve button the owner would press); otherwise the receipt stays for the owner with the AI notes.
 * Works with any OpenAI-compatible API (OpenAI, OpenRouter, Gemini, AvalAI, GapGPT, Metis …).
 */

const OV_AIR_PROVIDERS = [
    'openai'     => ['OpenAI', 'https://api.openai.com/v1', 'gpt-4o-mini'],
    'openrouter' => ['OpenRouter', 'https://openrouter.ai/api/v1', 'google/gemini-2.0-flash-001'],
    'gemini'     => ['Google Gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'gemini-2.0-flash'],
    'avalai'     => ['AvalAI (ایرانی)', 'https://api.avalai.ir/v1', 'gpt-4o-mini'],
    'gapgpt'     => ['GapGPT (ایرانی)', 'https://api.gapgpt.app/v1', 'gpt-4o-mini'],
    'metis'      => ['Metis (ایرانی)', 'https://api.metisai.ir/openai/v1', 'gpt-4o-mini'],
    'custom'     => ['سرویس دیگر (سازگار با OpenAI)', '', ''],
];

function ov_air_cfg()
{
    $d = ['on' => 0, 'provider' => 'openai', 'base' => '', 'key' => '', 'model' => '', 'auto' => 1, 'max_age' => 24, 'tol' => 0,
          'conf' => 80, 'card' => 1, 'track' => 1, 'kinds' => ['buy' => 1, 'wallet' => 1, 'renew' => 1, 'extend' => 1]];
    $c = json_decode((string)ov_setting('AI_RECEIPT', '{}'), true);
    return is_array($c) ? array_replace($d, $c) : $d;
}
function ov_air_endpoint(array $c)
{
    $p = OV_AIR_PROVIDERS[$c['provider']] ?? OV_AIR_PROVIDERS['custom'];
    $base = rtrim(trim((string)$c['base']) !== '' ? $c['base'] : $p[1], '/');
    $model = trim((string)$c['model']) !== '' ? $c['model'] : $p[2];
    return [$base, $model];
}

function ov_air_schema()
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (ov_setting('AIR_SCHEMA', '') === '1') return;
    ov_q("CREATE TABLE IF NOT EXISTS `ai_receipts` (`id` int NOT NULL AUTO_INCREMENT, `hash` varchar(64) NOT NULL, `file_id` varchar(255) NOT NULL DEFAULT '',
        `approve_cb` varchar(80) NOT NULL DEFAULT '', `kind` varchar(10) NOT NULL DEFAULT 'buy', `msg_id` bigint NOT NULL DEFAULT 0, `chat_id` varchar(32) NOT NULL DEFAULT '',
        `user_id` varchar(32) NOT NULL DEFAULT '', `amount` int NOT NULL DEFAULT 0, `state` varchar(10) NOT NULL DEFAULT 'queued', `track` varchar(40) NOT NULL DEFAULT '',
        `result` text, `notes` text, `created` int NOT NULL DEFAULT 0, `done` int NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`), KEY `k_hash` (`hash`), KEY `k_track` (`track`), KEY `k_state` (`state`, `created`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ov_setting_put('AIR_SCHEMA', '1');
}

/** called right after a receipt photo went to the owner */
function ov_air_queue($fileid, $hash, $approveCb, $sent, $chat)
{
    $c = ov_air_cfg();
    if (empty($c['on']) || trim((string)$c['key']) === '') return;
    $kind = preg_match('/^approvePayment/', $approveCb) ? 'wallet' : (preg_match('/^approveRenewAcc/', $approveCb) ? 'renew'
          : (preg_match('/^approveIncrease/', $approveCb) ? 'extend' : 'buy'));
    if (empty($c['kinds'][$kind])) return;
    ov_air_schema();
    $p = ov_q("SELECT user_id, price FROM pays WHERE hash_id=?", 's', (string)$hash);
    if (!$p) return;
    $msg = is_object($sent) ? (int)($sent->result->message_id ?? 0) : 0;
    ov_q("INSERT INTO ai_receipts (hash, file_id, approve_cb, kind, msg_id, chat_id, user_id, amount, created) VALUES (?,?,?,?,?,?,?,?,?)", 'ssssissii',
        (string)$hash, (string)$fileid, (string)$approveCb, $kind, $msg, (string)$chat, (string)$p[0]['user_id'], (int)$p[0]['price'], time());
    $id = (int)(ov_q("SELECT MAX(id) m FROM ai_receipts WHERE hash=?", 's', (string)$hash)[0]['m'] ?? 0);
    if (!$id) return;
    // after Telegram got its answer: the customer does not wait for the AI
    register_shutdown_function(function () use ($id) {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        ignore_user_abort(true); @set_time_limit(180);
        try { ov_air_run($id); } catch (Throwable $e) { error_log('ai receipt: ' . $e->getMessage()); }
    });
}

/** every minute (cron): receipts the shutdown run missed */
function ov_air_cron()
{
    $c = ov_air_cfg();
    if (empty($c['on'])) return;
    ov_air_schema();
    ov_q("UPDATE ai_receipts SET state='queued' WHERE state='running' AND created<?", 'i', time() - 600);
    foreach (ov_q("SELECT id FROM ai_receipts WHERE state='queued' AND created<? AND created>? ORDER BY id LIMIT 5", 'ii', time() - 60, time() - 86400) as $r) {
        try { ov_air_run((int)$r['id']); } catch (Throwable $e) { error_log('ai receipt: ' . $e->getMessage()); }
    }
}

/* ---------------------------------------------------------------- reading the photo */

function ov_air_photo($fileId)
{
    global $botToken;
    $f = bot('getFile', ['file_id' => $fileId]);
    $path = is_object($f) && !empty($f->ok) ? (string)$f->result->file_path : '';
    if ($path === '') throw new RuntimeException('عکس رسید از تلگرام دریافت نشد');
    $base = defined('OVERAL_TG') ? OVERAL_TG : 'https://api.telegram.org';
    $ch = curl_init($base . '/file/bot' . $botToken . '/' . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10]);
    if (function_exists('ov_tg_proxy') && ($px = ov_tg_proxy())) curl_setopt($ch, CURLOPT_PROXY, $px);
    sxTelegramCurl($ch);
    $img = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($img === false || $code !== 200 || strlen($img) < 200) throw new RuntimeException('عکس رسید از تلگرام دریافت نشد');
    return $img;
}

const OV_AIR_PROMPT = <<<'TXT'
You read Iranian bank transfer receipts (card-to-card / کارت به کارت, پایا, ساتنا, شبا) from any bank or banking app
(Mellat, Melli, Saderat, Tejarat, Sepah, Pasargad, Saman, Parsian, Resalat, Blu, Bale, Sib, 724, Asan Pardakht, Sekeh, ATM and POS slips…).
Digits may be Persian (۰-۹) or Arabic (٠-٩); write them as Latin digits. Read only what is printed; never guess.
Reply with ONLY one JSON object, no other text:
{"is_receipt":bool,"success":bool,"amount":int|null,"currency":"rial"|"toman"|null,"dest_card":string|null,"dest_sheba":string|null,
"dest_name":string|null,"src_card":string|null,"tracking":string|null,"ref":string|null,"date":"YYYY/MM/DD"|null,"calendar":"jalali"|"gregorian"|null,
"time":"HH:MM"|null,"bank":string|null,"edited":bool,"confidence":int,"notes":string}
- success: false when the receipt says failed / ناموفق / unsuccessful / pending.
- amount: the transferred amount as printed, digits only. currency: the unit printed next to it (ریال = rial, تومان = toman); if none is printed use rial.
- dest_card: destination card number exactly as printed, masked digits as * (e.g. 6037-99**-****-1234). dest_name: receiver name (نام گیرنده / به نام).
- tracking: شماره پیگیری / کد پیگیری / trace number. ref: شماره مرجع / reference / RRN.
- edited: true if the image looks edited, cropped to hide data, a screenshot of a screenshot with mismatched fonts, or not a real receipt.
- confidence: 0-100, how sure you are of amount, destination and tracking together.
- notes: one short sentence in Persian about anything odd (empty if none).
TXT;

/** asks the model; returns the decoded answer */
function ov_air_ask($img, $hint = '')
{
    $c = ov_air_cfg();
    [$base, $model] = ov_air_endpoint($c);
    if ($base === '' || $model === '' || trim((string)$c['key']) === '') throw new RuntimeException('سرویس هوش مصنوعی تنظیم نشده');
    $mime = (substr($img, 0, 3) === "\xFF\xD8\xFF") ? 'image/jpeg' : ((substr($img, 0, 4) === "\x89PNG") ? 'image/png' : 'image/webp');
    $body = ['model' => $model, 'temperature' => 0, 'max_tokens' => 600, 'messages' => [
        ['role' => 'system', 'content' => OV_AIR_PROMPT],
        ['role' => 'user', 'content' => [
            ['type' => 'text', 'text' => 'Read this receipt.' . ($hint !== '' ? ' ' . $hint : '')],
            ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . base64_encode($img)]],
        ]],
    ]];
    $ch = curl_init($base . '/chat/completions');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . trim((string)$c['key']), 'HTTP-Referer: https://overal.app', 'X-Title: Overal']]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('اتصال به سرویس هوش مصنوعی نشد: ' . $err);
    $j = json_decode($r, true);
    if ($code !== 200) throw new RuntimeException('سرویس هوش مصنوعی خطا داد (' . $code . '): ' . mb_substr((string)($j['error']['message'] ?? $r), 0, 160));
    $txt = (string)($j['choices'][0]['message']['content'] ?? '');
    if (is_array($j['choices'][0]['message']['content'] ?? null)) $txt = implode('', array_column($j['choices'][0]['message']['content'], 'text'));
    if (!preg_match('/\{.*\}/s', $txt, $m) || !is_array($a = json_decode($m[0], true))) throw new RuntimeException('پاسخ هوش مصنوعی قابل خواندن نبود');
    return $a;
}

function ov_air_digits($s) { return preg_replace('/[^0-9*]/', '', strtr((string)$s, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','x'=>'*','X'=>'*'])); }

/** does a (masked) card from the receipt match one of the owner's cards? */
function ov_air_card_match($seen, array $cards)
{
    $s = ov_air_digits($seen);
    if (strlen($s) < 8) return null;
    foreach ($cards as $c) {
        $n = preg_replace('/\D/', '', (string)($c['num'] ?? ''));
        if (strlen($n) !== 16 || strlen($s) !== 16) {
            // short or partial: the last 4 and first 6 that are visible must agree
            if (strlen($n) === 16 && substr($s, -4) === substr($n, -4) && (strpos(substr($s, 0, 6), '*') !== false || substr($s, 0, 6) === substr($n, 0, 6))) return $c;
            continue;
        }
        $ok = true;
        for ($i = 0; $i < 16; $i++) if ($s[$i] !== '*' && $s[$i] !== $n[$i]) { $ok = false; break; }
        if ($ok) return $c;
    }
    return false;
}
function ov_air_name_match($seen, array $cards)
{
    $norm = function ($v) { return preg_replace('/[\s\x{200C}\.]+/u', '', strtr(mb_strtolower((string)$v), ['ي' => 'ی', 'ك' => 'ک', 'آ' => 'ا', 'ة' => 'ه'])); };
    $s = $norm($seen);
    if (mb_strlen($s) < 3) return false;
    foreach ($cards as $c) { $h = $norm($c['holder'] ?? ''); if ($h !== '' && (mb_strpos($s, $h) !== false || mb_strpos($h, $s) !== false)) return true; }
    return false;
}
/** receipt date → unix time (Tehran), null when unreadable */
function ov_air_time($date, $time, $cal)
{
    if (!preg_match('#(\d{2,4})\D(\d{1,2})\D(\d{1,2})#', ov_air_digits_keep((string)$date), $m)) return null;
    [$y, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
    if ($y < 100) $y += $y > 50 ? 1300 : 1400;
    if ($cal === 'gregorian' || $y > 1900) { $g = [$y, $mo, $d]; }
    else { if (!function_exists('jalali_to_gregorian')) return null; $g = jalali_to_gregorian($y, $mo, $d); }
    $hm = preg_match('#(\d{1,2}):(\d{2})#', ov_air_digits_keep((string)$time), $t) ? [(int)$t[1], (int)$t[2]] : [12, 0];
    try { $dt = new DateTime(sprintf('%04d-%02d-%02d %02d:%02d', $g[0], $g[1], $g[2], $hm[0], $hm[1]), new DateTimeZone('Asia/Tehran')); } catch (Throwable $e) { return null; }
    return $dt->getTimestamp();
}
function ov_air_digits_keep($s) { return strtr((string)$s, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']); }

/**
 * Checks what the model read against the invoice. Returns [pass, list of [ok?, text], tracking]
 * $amount: invoice amount in toman; $paidAt: when the customer got the card (unix)
 */
function ov_air_check(array $a, $amount, $paidAt, $selfId = 0)
{
    $c = ov_air_cfg();
    $L = []; $pass = true;
    $add = function ($ok, $t) use (&$L, &$pass) { $L[] = [$ok, $t]; if ($ok === false) $pass = false; };

    if (empty($a['is_receipt'])) { $add(false, 'تصویر رسید بانکی نیست'); return [false, $L, '']; }
    $add(!empty($a['success']) ? true : false, !empty($a['success']) ? 'تراکنش موفق' : 'رسید، تراکنش ناموفق یا نامشخص را نشان می‌دهد');
    if (!empty($a['edited'])) $add(false, 'احتمال دستکاری یا ناقص بودن تصویر');

    // amount (rial or toman; some apps print toman without a unit)
    $amt = (int)ov_air_digits($a['amount'] ?? '');
    $toman = ($a['currency'] ?? 'rial') === 'toman' ? $amt : intdiv($amt, 10);
    $tol = max(0, (int)$c['tol']);
    $ok = $amt > 0 && (abs($toman - $amount) <= $tol || abs($amt - $amount) <= $tol);
    $add($ok, $amt > 0 ? 'مبلغ رسید: ' . number_format($toman) . ' تومان' . ($ok ? '' : ' (فاکتور: ' . number_format($amount) . ')') : 'مبلغ خوانده نشد');

    // destination
    if (!empty($c['card'])) {
        $cards = function_exists('ov_cards') ? ov_cards() : (array_values((array)json_decode((string)ov_setting('CARDS', '[]'), true)));
        $m = ov_air_card_match($a['dest_card'] ?? '', $cards);
        if ($m) $add(true, 'کارت مقصد درست است (' . substr(preg_replace('/\D/', '', $m['num']), -4) . ')');
        elseif ($m === false) $add(false, 'کارت مقصد با کارت‌های شما یکی نیست: ' . ($a['dest_card'] ?? ''));
        elseif (ov_air_name_match($a['dest_name'] ?? '', $cards)) $add(true, 'نام گیرنده درست است: ' . $a['dest_name']);
        else $add(false, 'کارت یا نام گیرنده در رسید پیدا نشد');
    }

    // tracking number: once only
    $track = substr(ov_air_digits($a['tracking'] ?? '') ?: ov_air_digits($a['ref'] ?? ''), 0, 40);
    if ($track !== '' && strlen($track) >= 4) {
        $dup = ov_q("SELECT hash FROM ai_receipts WHERE track=? AND state='approved' AND id<>? LIMIT 1", 'si', $track, (int)$selfId);
        $add(!$dup, $dup ? 'این شماره پیگیری قبلاً استفاده شده (' . $track . ')' : 'شماره پیگیری: ' . $track);
    } elseif (!empty($c['track'])) $add(false, 'شماره پیگیری خوانده نشد');

    // time
    $at = ov_air_time($a['date'] ?? '', $a['time'] ?? '', $a['calendar'] ?? 'jalali');
    $maxAge = max(1, (int)$c['max_age']) * 3600;
    if ($at === null) $add(null, 'تاریخ رسید خوانده نشد');
    elseif ($at > time() + 1800) $add(false, 'تاریخ رسید در آینده است');
    elseif ($at < min($paidAt, time()) - $maxAge) $add(false, 'رسید قدیمی است (' . (function_exists('jdate') ? jdate('Y/m/d H:i', $at) : date('Y-m-d H:i', $at)) . ')');
    else $add(true, 'زمان واریز: ' . (function_exists('jdate') ? jdate('Y/m/d H:i', $at) : date('Y-m-d H:i', $at)));

    $conf = (int)($a['confidence'] ?? 0);
    if ($conf < (int)$c['conf']) $add(false, 'اطمینان هوش مصنوعی کم است (' . $conf . '٪)');
    return [$pass, $L, $track];
}

/* ---------------------------------------------------------------- one receipt */

function ov_air_run($id)
{
    global $admin;
    ov_air_schema();
    $r = ov_q("SELECT * FROM ai_receipts WHERE id=?", 'i', (int)$id);
    if (!$r || !in_array($r[0]['state'], ['queued'], true)) return;
    $r = $r[0];
    if ((int)(ov_q("UPDATE ai_receipts SET state='running' WHERE id=? AND state='queued'", 'i', (int)$id)) < 1) return;
    $pay = ov_q("SELECT * FROM pays WHERE hash_id=?", 's', $r['hash']);
    if (!$pay || $pay[0]['state'] !== 'have_sent') { ov_q("UPDATE ai_receipts SET state='skip', done=? WHERE id=?", 'ii', time(), (int)$id); return; }
    $pay = $pay[0];
    try {
        $a = ov_air_ask(ov_air_photo($r['file_id']), 'The invoice amount is ' . (int)$r['amount'] . ' toman (' . ((int)$r['amount'] * 10) . ' rial).');
    } catch (Throwable $e) {
        ov_q("UPDATE ai_receipts SET state='error', notes=?, done=? WHERE id=?", 'sii', $e->getMessage(), time(), (int)$id);
        ov_air_note($r, null, [[null, '⚠️ ' . $e->getMessage()]], false);
        return;
    }
    [$pass, $L, $track] = ov_air_check($a, (int)$r['amount'], (int)($pay['request_date'] ?? $r['created']), (int)$id);
    $c = ov_air_cfg();
    $state = $pass && !empty($c['auto']) ? 'approved' : ($pass ? 'ok' : 'review');
    // two receipts with one tracking number in the same minute: only the first one is approved
    if ($state === 'approved' && $track !== '' && ov_q("SELECT id FROM ai_receipts WHERE track=? AND state IN ('approved','ok') AND id<>?", 'si', $track, (int)$id)) $state = 'review';
    ov_q("UPDATE ai_receipts SET state=?, track=?, result=?, notes=?, done=? WHERE id=?", 'ssssii', $state, $track, json_encode($a, JSON_UNESCAPED_UNICODE),
        json_encode($L, JSON_UNESCAPED_UNICODE), time(), (int)$id);
    $done = false;
    if ($state === 'approved') $done = ov_air_approve($r);
    if ($state === 'approved' && !$done) { ov_q("UPDATE ai_receipts SET state='review' WHERE id=?", 'i', (int)$id); $L[] = [false, 'تأیید خودکار انجام نشد؛ دستی بررسی کنید']; }
    ov_air_note($r, $a, $L, $done);
}

/** presses the receipt's approve button as the owner */
function ov_air_approve(array $r)
{
    global $admin, $botUrl;
    $from = ['id' => (int)$admin, 'is_bot' => false, 'first_name' => 'AI'];
    $chat = ['id' => (int)$admin, 'type' => 'private', 'first_name' => 'AI'];
    $upd = ['update_id' => random_int(1, 2000000000), 'callback_query' => ['id' => 'ovair' . random_int(1, 1e9), 'from' => $from, 'chat_instance' => '0', 'data' => (string)$r['approve_cb'],
        'message' => ['message_id' => 0, 'chat' => $chat, 'date' => time(), 'text' => '.']]];
    $url = $botUrl . 'bot.php';
    foreach ([true, false] as $resolve) {
        $ch = curl_init($url);
        $o = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($upd, JSON_UNESCAPED_UNICODE), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Telegram-Bot-Api-Secret-Token: ' . ($GLOBALS['__overalTenant']['webhook_secret'] ?? ''), 'X-Overal-Mini: capture']];
        if ($resolve) {
            $h = parse_url($url, PHP_URL_HOST); $port = parse_url($url, PHP_URL_PORT) ?: (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80);
            if (!$h || filter_var($h, FILTER_VALIDATE_IP)) continue;
            $o[CURLOPT_RESOLVE] = ["$h:$port:127.0.0.1"];
        }
        curl_setopt_array($ch, $o);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($res !== false && $code === 200) break;
    }
    $p = ov_q("SELECT state FROM pays WHERE hash_id=?", 's', $r['hash']);
    return $p && !in_array($p[0]['state'], ['have_sent', 'pending', 'send'], true) && $p[0]['state'] !== 'declined';
}

/** the AI's report under the receipt, and the receipt's buttons once approved */
function ov_air_note(array $r, $a, array $L, $approved)
{
    if (!(int)$r['msg_id'] || $r['chat_id'] === '') return;
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $t = $approved ? "🤖 <b>تأیید خودکار هوش مصنوعی</b> ✅\nهمه موارد درست بود و پرداخت تأیید شد.\n" : "🤖 <b>بررسی هوش مصنوعی</b> — نیاز به بررسی شما\n";
    $t .= "<blockquote>";
    foreach ($L as [$ok, $line]) $t .= ($ok === true ? '✅ ' : ($ok === false ? '❌ ' : '▫️ ')) . $e($line) . "\n";
    if ($a && !empty($a['bank'])) $t .= '🏦 ' . $e($a['bank']) . "\n";
    if ($a && !empty($a['notes'])) $t .= '📝 ' . $e($a['notes']) . "\n";
    $t = rtrim($t) . "</blockquote>";
    bot('sendMessage', ['chat_id' => $r['chat_id'], 'text' => $t, 'parse_mode' => 'HTML', 'reply_to_message_id' => (int)$r['msg_id'], 'allow_sending_without_reply' => true]);
    if ($approved) {
        $uid = $r['user_id'];
        bot('editMessageReplyMarkup', ['chat_id' => $r['chat_id'], 'message_id' => (int)$r['msg_id'], 'reply_markup' => json_encode(['inline_keyboard' => [
            [['text' => '✅ تایید شد (هوش مصنوعی)', 'callback_data' => 'dontsendanymore']],
            [['text' => '👤 مدیریت کاربر', 'callback_data' => 'ovUserNew' . $uid]],
        ]], JSON_UNESCAPED_UNICODE)]);
    }
}
