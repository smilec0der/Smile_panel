<?php
/**
 * v68: public sales reports — each successful order is also posted to a channel or group the owner chooses,
 * short and tidy (buyer's name half hidden, service, plan, amount, date) with a «buy now» button under it.
 * The owner's private report (ov_buy_report) stays as it is.
 * Works in the bot (ov_q) and in the panel; it needs no other file.
 */

const OV_PUBREP_DEF = [
    'on' => 0, 'chat' => '', 'kinds' => ['buy', 'renew'], 'amount' => 1, 'plan' => 1, 'service' => 1, 'buyer' => 'mask',
    'head' => '', 'btn' => '', 'btn_url' => '', 'footer' => '', 'last_err' => '', 'sent' => 0,
];
const OV_PUBREP_KINDS = ['buy' => ['🛒', 'سفارش موفق', 'خرید جدید'], 'renew' => ['♻️', 'تمدید موفق', 'تمدید سرویس'], 'day' => ['⏰', 'افزایش زمان', 'افزایش زمان'],
    'volume' => ['🔋', 'افزایش حجم', 'افزایش حجم'], 'wallet' => ['💳', 'شارژ کیف پول', 'شارژ کیف پول']];

function ov_pubrep_q($sql, $types = '', ...$a)
{
    if (function_exists('ov_q')) return ov_q($sql, $types, ...$a);
    if (function_exists('q')) return q($sql, $types, ...$a);
    return [];
}
function ov_pubrep_cfg()
{
    $r = ov_pubrep_q("SELECT `value` FROM `setting` WHERE `type`='OV_PUBREP' LIMIT 1");
    $c = json_decode((string)($r[0]['value'] ?? '{}'), true) ?: [];
    return array_merge(OV_PUBREP_DEF, $c);
}
function ov_pubrep_put(array $c)
{
    $v = json_encode(array_intersect_key(array_merge(ov_pubrep_cfg(), $c), OV_PUBREP_DEF), JSON_UNESCAPED_UNICODE);
    if (ov_pubrep_q("SELECT 1 x FROM `setting` WHERE `type`='OV_PUBREP'")) ov_pubrep_q("UPDATE `setting` SET `value`=? WHERE `type`='OV_PUBREP'", 's', $v);
    else ov_pubrep_q("INSERT INTO `setting` (`type`, `value`) VALUES ('OV_PUBREP', ?)", 's', $v);
}
/** «Hamid Nazari» → «Ham***ari»; short names keep only their first letter */
function ov_pubrep_mask($name)
{
    $n = trim(preg_replace('/\s+/u', ' ', (string)$name));
    if ($n === '') return 'کاربر';
    $l = mb_strlen($n);
    if ($l <= 3) return mb_substr($n, 0, 1) . '***';
    if ($l <= 6) return mb_substr($n, 0, 2) . '***';
    return mb_substr($n, 0, 3) . '***' . mb_substr($n, -3);
}
function ov_pubrep_bot() { $t = $GLOBALS['__overalTenant'] ?? []; return [(string)($t['bot_username'] ?? ''), (string)($t['display_name'] ?? $t['title'] ?? $t['name'] ?? '')]; }
function ov_pubrep_jdate($ts)
{
    if (!function_exists('jdate')) @include_once __DIR__ . '/jdf.php';
    return function_exists('jdate') ? jdate('j F Y، H:i', $ts) : date('Y/m/d H:i', $ts);
}

/**
 * The message and its button. $d: kind, name, service, plan, amount, ts, code
 * @return array [html, reply_markup json]
 */
function ov_pubrep_build(array $c, array $d)
{
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $kind = isset(OV_PUBREP_KINDS[$d['kind'] ?? '']) ? $d['kind'] : 'buy';
    [$ico, $title] = OV_PUBREP_KINDS[$kind];
    $head = trim((string)$c['head']) !== '' && $kind === 'buy' ? trim((string)$c['head']) : "$ico $title";
    // the details sit in Telegram's blue quote box
    $t = '<b>' . $e($head) . "</b>\n<code>#" . $e($d['code']) . "</code>\n";
    $rows = [];
    if ($c['buyer'] !== 'hide') $rows[] = '👤 خریدار: <b>' . $e($c['buyer'] === 'full' ? $d['name'] : ov_pubrep_mask($d['name'])) . '</b>';
    if ((int)$c['service'] && ($d['service'] ?? '') !== '') $rows[] = '🛠 سرویس: ' . $e($d['service']);
    if ((int)$c['plan'] && ($d['plan'] ?? '') !== '') $rows[] = '📦 پلن: ' . $e($d['plan']);
    if ((int)$c['amount'] && (int)($d['amount'] ?? 0) > 0) $rows[] = '💰 مبلغ: <b>' . number_format((int)$d['amount']) . '</b> تومان';
    if ($rows) $t .= '<blockquote>' . implode("\n", $rows) . "</blockquote>\n";
    $t .= '🕒 ' . $e(ov_pubrep_jdate((int)($d['ts'] ?? time())));
    if (trim((string)$c['footer']) !== '') $t .= "\n\n" . $e(trim((string)$c['footer']));
    [$bu, $bn] = ov_pubrep_bot();
    $url = trim((string)$c['btn_url']) !== '' ? trim((string)$c['btn_url']) : ($bu !== '' ? 'https://t.me/' . $bu : '');
    $kb = null;
    if ($url !== '' && preg_match('#^(https?://|tg://)#i', $url)) {
        $btn = trim((string)$c['btn']) !== '' ? trim((string)$c['btn']) : '🛍 خرید آنی' . ($bn !== '' ? ' از ' . $bn : '');
        $kb = json_encode(['inline_keyboard' => [[['text' => mb_substr($btn, 0, 60), 'url' => $url]]]], JSON_UNESCAPED_UNICODE);
    }
    return [$t, $kb];
}
/** «ORD-20261112-670501»: the date and a short number that stays the same for one payment */
function ov_pubrep_code($seed) { return 'ORD-' . date('Ymd') . '-' . str_pad((string)(crc32((string)$seed) % 1000000), 6, '0', STR_PAD_LEFT); }

/** called by ov_buy_report after the owner's own report (bot side) */
function ov_pubrep_send($kind, $uid, $amount, $hash, array $info)
{
    $c = ov_pubrep_cfg();
    if (!(int)$c['on'] || trim((string)$c['chat']) === '' || !in_array($kind, (array)$c['kinds'], true)) return;
    $u = ov_pubrep_q("SELECT name, username FROM users WHERE userid=?", 's', (string)$uid); $u = $u[0] ?? [];
    $name = trim((string)($u['name'] ?? '')); if ($name === '') $name = ltrim((string)($u['username'] ?? ''), '@');
    $srv = (string)($info['server'] ?? '');
    if ($srv === '' && !empty($info['server_id'])) $srv = (string)(ov_pubrep_q("SELECT title FROM server_info WHERE id=?", 'i', (int)$info['server_id'])[0]['title'] ?? '');
    $plan = '';
    if (!empty($info['plan_id'])) $plan = (string)(ov_pubrep_q("SELECT title FROM server_plans WHERE id=?", 'i', (int)$info['plan_id'])[0]['title'] ?? '');
    if ($plan === '') {
        $p = [];
        if (isset($info['volume']) && $info['volume'] !== '') $p[] = (float)$info['volume'] > 0 ? ((float)$info['volume'] + 0) . ' گیگ' : 'حجم نامحدود';
        if (isset($info['days']) && $info['days'] !== '') $p[] = (float)$info['days'] > 0 ? ((float)$info['days'] + 0) . ' روز' : 'زمان نامحدود';
        $plan = implode(' · ', $p);
    }
    [$t, $kb] = ov_pubrep_build($c, ['kind' => $kind, 'name' => $name, 'service' => $srv !== '' ? $srv : 'VPN', 'plan' => $plan, 'amount' => (int)$amount, 'ts' => time(),
        'code' => ov_pubrep_code($hash !== '' ? $hash : $uid . '|' . microtime(true))]);
    $p = ['chat_id' => trim((string)$c['chat']), 'text' => $t, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    if ($kb) $p['reply_markup'] = $kb;
    $r = function_exists('bot') ? bot('sendMessage', $p) : null;
    $ok = $r && !empty($r->ok);
    ov_pubrep_put(['sent' => (int)$c['sent'] + ($ok ? 1 : 0), 'last_err' => $ok ? '' : (string)($r->description ?? 'ارسال نشد')]);
}

/** v68: the pre-invoice in a quote box — an empty description line is dropped */
function ov_invoice_clean($t)
{
    $t = preg_replace('/^📝[ \t]*(?:\r?\n|(?=<\/blockquote>))/mu', '', (string)$t);
    return preg_replace("/\n{3,}/", "\n\n", $t);
}
