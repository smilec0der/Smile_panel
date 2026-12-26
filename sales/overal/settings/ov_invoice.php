<?php
/**
 * v52: «خرید اعتباری با فاکتور» — partners (agents, or picked users) buy as much as they want without paying each time;
 * on a schedule (e.g. every Friday 12:00, or every 7 days) the bot sends each one an invoice of what they owe, with a pay button.
 * The debt lives in the wallet (it goes below zero), so any way of topping up the wallet also pays the invoice.
 * Used by the bot (config.php) and by the owner web panel (panel/invoices.php) — only plain mysqli helpers below.
 *
 * Settings: setting INVOICE_CFG. Per user (ov_user_meta): pp = 1 on / -1 off (overrides «who»), ppLimit = own credit limit.
 * Table ov_invoices: one row per invoice; paid when the wallet has come back up by the invoice amount (top-ups after it).
 */

const PP_DEF = [
    'on' => 0,            // the whole feature
    'who' => 'agents',    // agents = every agent · picked = only users switched on one by one
    'cycle' => 'week',    // week = one weekday · days = every N days
    'wday' => 5,          // 0 = Sunday … 5 = Friday, 6 = Saturday (PHP date('w'))
    'every' => 7,
    'hour' => 12,         // invoices go out at this hour
    'due' => 24,          // hours to pay after the invoice
    'limit' => 0,         // most a partner may owe (toman), 0 = no limit
    'remind' => 6,        // hours before the deadline: one reminder, 0 = none
    'over' => 'block',    // after the deadline: block = no more credit buys · off = also switch their configs off until paid
    'only' => 0,          // 1 = partners only see «دریافت اعتباری» (no other payment buttons)
    'min' => 1000,        // invoices under this are not sent
];
const PP_WDAYS = [6 => 'شنبه', 0 => 'یکشنبه', 1 => 'دوشنبه', 2 => 'سه‌شنبه', 3 => 'چهارشنبه', 4 => 'پنجشنبه', 5 => 'جمعه'];
const PP_KIND = ['BUY_SUB' => 'خرید', 'RENEW_ACCOUNT' => 'تمدید', 'RENEW_SCONFIG' => 'تمدید', 'INCREASE_DAY' => 'افزایش زمان', 'INCREASE_VOLUME' => 'افزایش حجم'];

/* ---------------- plain helpers that work in the bot and in the panel ---------------- */
function pp_db() { return $GLOBALS['connection'] ?? $GLOBALS['conn']; }
function pp_q($sql, $types = '', ...$args)
{
    $st = pp_db()->prepare($sql);
    if (!$st) return [];
    if ($types !== '') $st->bind_param($types, ...$args);
    $st->execute();
    $r = $st->get_result();
    $out = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
    if (!$r) $GLOBALS['pp_insert_id'] = $st->insert_id;
    $st->close();
    return $out;
}
function pp_setting($type, $def = '') { $r = pp_q("SELECT value FROM setting WHERE type=?", 's', $type); return $r ? (string)$r[0]['value'] : $def; }
function pp_setting_put($type, $v)
{
    if (pp_q("SELECT 1 x FROM setting WHERE type=?", 's', $type)) pp_q("UPDATE setting SET value=? WHERE type=?", 'ss', $v, $type);
    else pp_q("INSERT INTO setting (type, value) VALUES (?, ?)", 'ss', $type, $v);
}
function pp_cfg() { return array_merge(PP_DEF, json_decode(pp_setting('INVOICE_CFG', '{}'), true) ?: []); }
function pp_cfg_put(array $c) { pp_setting_put('INVOICE_CFG', json_encode(array_intersect_key(array_merge(pp_cfg(), $c), PP_DEF), JSON_UNESCAPED_UNICODE)); }
function pp_schema()
{
    static $done = false; if ($done) return; $done = true;
    pp_db()->query("CREATE TABLE IF NOT EXISTS `ov_user_meta` (`userid` varchar(32) NOT NULL, `data` text, PRIMARY KEY (`userid`)) DEFAULT CHARSET=utf8mb4");
    pp_db()->query("CREATE TABLE IF NOT EXISTS `ov_invoices` (`id` int NOT NULL AUTO_INCREMENT, `userid` varchar(32) NOT NULL, `amount` bigint NOT NULL DEFAULT 0,
        `wallet0` bigint NOT NULL DEFAULT 0, `items` text, `period_from` int NOT NULL DEFAULT 0, `period_to` int NOT NULL DEFAULT 0, `created_at` int NOT NULL,
        `due_at` int NOT NULL, `state` varchar(10) NOT NULL DEFAULT 'open', `paid_at` int DEFAULT NULL, `flags` varchar(40) NOT NULL DEFAULT '',
        PRIMARY KEY (`id`), KEY `u` (`userid`, `state`)) DEFAULT CHARSET=utf8mb4");
}
function pp_meta($uid) { pp_schema(); $r = pp_q("SELECT data FROM ov_user_meta WHERE userid=?", 's', (string)$uid); return $r ? (json_decode((string)$r[0]['data'], true) ?: []) : []; }
function pp_meta_put($uid, array $d)
{
    pp_schema(); $j = json_encode($d, JSON_UNESCAPED_UNICODE);
    if (pp_q("SELECT 1 x FROM ov_user_meta WHERE userid=?", 's', (string)$uid)) pp_q("UPDATE ov_user_meta SET data=? WHERE userid=?", 'ss', $j, (string)$uid);
    else pp_q("INSERT INTO ov_user_meta (userid, data) VALUES (?, ?)", 'ss', (string)$uid, $j);
}
function pp_send($uid, $text, $kb = null)
{
    $p = ['chat_id' => (string)$uid, 'text' => $text, 'parse_mode' => 'HTML'];
    if ($kb) $p['reply_markup'] = json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE);
    if (function_exists('bot')) return bot('sendMessage', $p);
    if (function_exists('bot_api')) return bot_api('sendMessage', $p);
    return null;
}
function pp_admin() { return $GLOBALS['admin'] ?? null; }
function pp_money($n) { return number_format((int)$n); }
function pp_date($ts) { if (!function_exists('jdate')) require_once __DIR__ . '/jdf.php'; return jdate('l j F · H:i', (int)$ts); }

/** v52.1: the partner's own invoice page on the web (signed link, no login). */
function pp_sig($uid) { return substr(hash_hmac('sha256', 'inv|' . $uid, (string)($GLOBALS['botToken'] ?? '')), 0, 20); }
function pp_link($uid, $inv = 0) { return rtrim((string)($GLOBALS['botUrl'] ?? ''), '/') . '/pay/invoice.php?u=' . rawurlencode((string)$uid) . '&k=' . pp_sig($uid) . ($inv ? '&i=' . (int)$inv : ''); }
function pp_web_btn($uid, $inv = 0, $label = '🌐 مشاهده فاکتور') { $l = pp_link($uid, $inv); return strpos($l, 'http') === 0 ? [['text' => $label, 'url' => $l]] : null; }

/* ---------------- who, how much ---------------- */
function pp_user($uid) { $r = pp_q("SELECT * FROM users WHERE userid=?", 's', (string)$uid); return $r[0] ?? null; }
/** Is this user (row of `users`) buying on credit with invoices? */
function pp_user_on($u, $cfg = null)
{
    $cfg = $cfg ?? pp_cfg();
    if (!$u || empty($cfg['on'])) return false;
    $m = pp_meta($u['userid']);
    if ((int)($m['pp'] ?? 0) === 1) return true;
    if ((int)($m['pp'] ?? 0) === -1) return false;
    return $cfg['who'] === 'agents' && (int)$u['is_agent'] === 1;
}
function pp_limit($uid, $cfg = null) { $m = pp_meta($uid); return isset($m['ppLimit']) && $m['ppLimit'] !== '' ? (int)$m['ppLimit'] : (int)($cfg ?? pp_cfg())['limit']; }
function pp_open($uid) { pp_schema(); return pp_q("SELECT * FROM ov_invoices WHERE userid=? AND state='open' ORDER BY id DESC LIMIT 1", 's', (string)$uid)[0] ?? null; }
/** Toman spent from the wallet (purchases) since a time. */
function pp_spent_since($uid, $ts)
{
    return (int)(pp_q("SELECT COALESCE(SUM(price),0) s FROM pays WHERE user_id=? AND state='paid_with_wallet' AND request_date >= ?", 'si', (string)$uid, (int)$ts)[0]['s'] ?? 0);
}
/** What is still unpaid on an invoice (top-ups after it count, new purchases after it do not). */
function pp_left(array $inv, $wallet = null)
{
    if ($inv['state'] !== 'open') return 0;
    $wallet = $wallet ?? (int)(pp_user($inv['userid'])['wallet'] ?? 0);
    $paid = $wallet - (int)$inv['wallet0'] + pp_spent_since($inv['userid'], (int)$inv['created_at']);
    return max(0, (int)$inv['amount'] - max(0, $paid));
}
/** May this credit purchase go through? Returns '' or the reason shown to the user. */
function pp_can_buy($u, $price)
{
    $cfg = pp_cfg();
    $inv = pp_open($u['userid']);
    if ($inv && (int)$inv['due_at'] < time() && pp_left($inv, (int)$u['wallet']) > 0)
        return "⛔️ مهلت پرداخت فاکتور قبلی شما تمام شده است.\nبرای خرید دوباره، اول فاکتور را تسویه کنید: منوی اصلی ← 🧾 فاکتور و تسویه";
    $lim = pp_limit($u['userid'], $cfg);
    $after = -((int)$u['wallet'] - (int)$price);
    if ($lim > 0 && $after > $lim) return "⚠️ سقف خرید اعتباری شما " . pp_money($lim) . " تومان است و با این خرید به " . pp_money($after) . " تومان می‌رسد.\nبرای ادامه، بخشی از بدهی را تسویه کنید.";
    return '';
}

/* ---------------- schedule ---------------- */
function pp_next($cfg = null, $from = null)
{
    $cfg = $cfg ?? pp_cfg(); $from = $from ?? time();
    $h = max(0, min(23, (int)$cfg['hour']));
    if ($cfg['cycle'] === 'days') {
        $last = (int)pp_setting('INVOICE_LAST', '0') ?: (int)pp_setting('INVOICE_SINCE', '0') ?: $from;
        $t = strtotime(date('Y-m-d', $last + max(1, (int)$cfg['every']) * 86400) . sprintf(' %02d:00', $h));
        while ($t <= $last) $t += 86400;
        return $t;
    }
    $t = strtotime(date('Y-m-d', $from) . sprintf(' %02d:00', $h));
    for ($i = 0; $i < 8; $i++) { if ((int)date('w', $t) === (int)$cfg['wday'] && $t > $from) return $t; $t = strtotime('+1 day', $t); }
    return $t;
}

/* ---------------- invoices ---------------- */
/** Purchases paid from the wallet in a period, with the config names, volume and days (snapshot kept in the invoice). */
function pp_items($uid, $from, $to)
{
    $rows = pp_q("SELECT type, price, request_date, agent_count, plan_id, description FROM pays WHERE user_id=? AND state='paid_with_wallet' AND request_date >= ? AND request_date < ? ORDER BY request_date", 'sii', (string)$uid, (int)$from, (int)$to);
    $plan = function ($id) { static $c = []; return $c[$id] ??= (pp_q("SELECT title, volume, days FROM server_plans WHERE id=?", 'i', (int)$id)[0] ?? null); };
    $order = function ($id) { return pp_q("SELECT remark, fileid FROM orders_list WHERE id=?", 'i', (int)$id)[0] ?? null; };
    $used = [];
    $out = [];
    foreach ($rows as $r) {
        $type = (string)$r['type']; $n = max(1, (int)$r['agent_count']);
        $it = ['k' => 'خرید', 't' => '', 'p' => (int)$r['price'], 'at' => (int)$r['request_date'], 'n' => $n, 'cfg' => [], 'vol' => 0, 'days' => 0];
        if ($type === 'BUY_SUB') {
            $pl = $plan($r['plan_id']);
            if ($pl) { $it['t'] = (string)$pl['title']; $it['vol'] = (float)$pl['volume'] * $n; $it['days'] = (int)$pl['days']; }
            // the configs this purchase made (same plan, made right after the payment)
            foreach (pp_q("SELECT id, remark FROM orders_list WHERE userid=? AND fileid=? AND date >= ? AND date <= ? ORDER BY id", 'siii', (string)$uid, (int)$r['plan_id'], (int)$r['request_date'], (int)$r['request_date'] + 6 * 3600) as $o) {
                if (isset($used[$o['id']]) || count($it['cfg']) >= $n) continue;
                $used[$o['id']] = 1; $it['cfg'][] = (string)$o['remark'];
            }
        } elseif ($type === 'RENEW_ACCOUNT' || $type === 'RENEW_SCONFIG') {
            $it['k'] = 'تمدید';
            if ($type === 'RENEW_ACCOUNT') { $o = $order($r['plan_id']); if ($o) { $it['cfg'][] = (string)$o['remark']; $pl = $plan($o['fileid']); } }
            else { $d = json_decode((string)$r['description'], true) ?: []; if (!empty($d['remark'])) $it['cfg'][] = (string)$d['remark']; $pl = $plan($r['plan_id']); }
            if (!empty($pl)) { $it['t'] = (string)$pl['title']; $it['vol'] = (float)$pl['volume']; $it['days'] = (int)$pl['days']; }
        } elseif (preg_match('/^INCREASE_(DAY|VOLUME)_(\d+)_(\d+)/', $type, $m)) {
            $day = $m[1] === 'DAY';
            $it['k'] = $day ? 'افزایش زمان' : 'افزایش حجم';
            $o = $order($m[2]); if ($o) $it['cfg'][] = (string)$o['remark'];
            $x = pp_q("SELECT volume FROM " . ($day ? 'increase_day' : 'increase_plan') . " WHERE id=?", 'i', (int)$m[3])[0] ?? null;
            if ($x) { if ($day) $it['days'] = (int)$x['volume']; else $it['vol'] = (float)$x['volume']; }
            $it['t'] = $day ? ($it['days'] ? $it['days'] . ' روز' : 'زمان اضافه') : ($it['vol'] ? $it['vol'] . ' گیگ' : 'حجم اضافه');
        } else { $it['k'] = PP_KIND[$type] ?? 'خرید'; }
        $out[] = $it;
    }
    return $out;
}
function pp_invoice_text(array $inv, $left = null)
{
    $items = json_decode((string)$inv['items'], true) ?: [];
    $left = $left ?? pp_left($inv);
    $t = "🧾 <b>فاکتور شماره " . (int)$inv['id'] . "</b>\n";
    $t .= "📅 بازه: " . pp_date($inv['period_from']) . " تا " . pp_date($inv['period_to']) . "\n━━━━━━━━━━━━━━\n";
    $sum = 0;
    foreach (array_slice($items, 0, 25) as $it) {
        $sum += $it['p']; $cfg = (array)($it['cfg'] ?? []);
        $t .= "▫️ " . $it['k'] . ($it['t'] !== '' ? ' ' . htmlspecialchars($it['t']) : '') . ($it['n'] > 1 ? ' × ' . $it['n'] : '') . " — " . pp_money($it['p']) . " تومان"
            . ($cfg ? "\n      <code>" . htmlspecialchars($cfg[0]) . "</code>" . (count($cfg) > 1 ? ' و ' . (count($cfg) - 1) . ' کانفیگ دیگر' : '') : '') . "\n";
    }
    if (count($items) > 25) { foreach (array_slice($items, 25) as $it) $sum += $it['p']; $t .= "▫️ و " . (count($items) - 25) . " خرید دیگر\n"; }
    if (!$items) $t .= "▫️ بدهی دوره‌های قبل\n";
    $t .= "━━━━━━━━━━━━━━\n🛒 تعداد خرید: " . count($items) . " · جمع خریدها: " . pp_money($sum) . " تومان\n";
    $t .= "💰 <b>مبلغ فاکتور: " . pp_money($inv['amount']) . " تومان</b>\n";
    if ($inv['state'] === 'paid') return $t . "✅ پرداخت شده";
    if ($left < (int)$inv['amount']) $t .= "💳 پرداخت‌شده: " . pp_money((int)$inv['amount'] - $left) . " · مانده: <b>" . pp_money($left) . "</b> تومان\n";
    $t .= "⏳ مهلت پرداخت: " . pp_date($inv['due_at']);
    return $t;
}
function pp_pay_kb(array $inv)
{
    return array_values(array_filter([pp_web_btn($inv['userid'], (int)$inv['id'], '🌐 مشاهده فاکتور و پرداخت'), [['text' => '💳 پرداخت در ربات', 'callback_data' => 'ovInvPay' . (int)$inv['id']]], [['text' => '🧾 فاکتور و تسویه', 'callback_data' => 'ovInv']]]));
}
/** A pays row (wallet top-up) for what is owed on this invoice (or all debt). Returns [hash, amount] or null. */
function pp_make_pay($u, $inv = null)
{
    $amount = $inv ? pp_left($inv, (int)$u['wallet']) : max(0, -(int)$u['wallet']);
    if ($amount <= 0) return null;
    $hash = function_exists('RandomString') ? RandomString() : substr(str_shuffle('abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 9);
    pp_q("DELETE FROM pays WHERE user_id=? AND type='INCREASE_WALLET' AND state='pending'", 's', (string)$u['userid']);
    pp_q("INSERT INTO pays (hash_id, description, user_id, type, plan_id, volume, day, price, request_date, state) VALUES (?, ?, ?, 'INCREASE_WALLET', 0, 0, 0, ?, ?, 'pending')",
        'ssiii', $hash, $inv ? 'invoice#' . $inv['id'] : 'invoice', (int)$u['userid'], $amount, time());
    return [$hash, $amount];
}

/** Bills one user now (if they owe). Returns the invoice or null. */
function pp_issue_user($u, $cfg = null, $now = null)
{
    $cfg = $cfg ?? pp_cfg(); $now = $now ?? time();
    $debt = max(0, -(int)$u['wallet']);
    $prev = pp_open($u['userid']);
    if ($prev && pp_left($prev, (int)$u['wallet']) <= 0) { pp_mark_paid($prev, $u); $prev = null; }
    if ($debt < max(1, (int)$cfg['min'])) return null;
    $from = $prev ? (int)$prev['period_from'] : (int)(pp_q("SELECT MAX(period_to) m FROM ov_invoices WHERE userid=? AND state IN ('paid','merged')", 's', (string)$u['userid'])[0]['m'] ?? 0);
    if (!$from) $from = (int)(pp_meta($u['userid'])['ppSince'] ?? 0) ?: $now - 30 * 86400;
    $due = $now + max(1, (int)$cfg['due']) * 3600;
    $flags = '';
    if ($prev) { $due = min($due, max((int)$prev['due_at'], $now + 3600)); $flags = $prev['flags']; pp_q("UPDATE ov_invoices SET state='merged' WHERE id=?", 'i', (int)$prev['id']); }
    pp_q("INSERT INTO ov_invoices (userid, amount, wallet0, items, period_from, period_to, created_at, due_at, state, flags) VALUES (?,?,?,?,?,?,?,?,'open',?)",
        'siisiiiis', (string)$u['userid'], $debt, (int)$u['wallet'], json_encode(pp_items($u['userid'], $from, $now), JSON_UNESCAPED_UNICODE), $from, $now, $now, $due, $flags);
    $inv = pp_q("SELECT * FROM ov_invoices WHERE id=?", 'i', (int)$GLOBALS['pp_insert_id'])[0];
    pp_send($u['userid'], "سلام 👋 فاکتور این دوره‌ی شما آماده است.\n\n" . pp_invoice_text($inv, $debt) . "\n\nبرای پرداخت روی دکمه زیر بزنید؛ هر روش پرداخت (کارت به کارت، درگاه، شارژ کیف پول) فاکتور را تسویه می‌کند.", pp_pay_kb($inv));
    return $inv;
}
function pp_mark_paid(array $inv, $u = null)
{
    $u = $u ?? pp_user($inv['userid']);
    pp_q("UPDATE ov_invoices SET state='paid', paid_at=? WHERE id=? AND state='open'", 'ii', time(), (int)$inv['id']);
    $back = strpos((string)$inv['flags'], 'off') !== false;
    if ($back && function_exists('ov_user_configs_set')) ov_user_configs_set($inv['userid'], true);
    pp_send($inv['userid'], "✅ فاکتور شماره " . (int)$inv['id'] . " (" . pp_money($inv['amount']) . " تومان) تسویه شد. ممنون 🙏" . ($back ? "\n🔓 کانفیگ‌های شما دوباره فعال شدند." : '') . "\nمی‌توانید مثل قبل اعتباری خرید کنید.");
    if (pp_admin()) pp_send(pp_admin(), "✅ <b>تسویه فاکتور</b>\n👤 " . htmlspecialchars((string)($u['name'] ?? '')) . " <code>" . $inv['userid'] . "</code>\n🧾 شماره " . (int)$inv['id'] . " · " . pp_money($inv['amount']) . " تومان",
        [[['text' => '👤 مدیریت کاربر', 'callback_data' => 'ovUserNew' . $inv['userid']]]]);
}
/** Paid? reminder? deadline? — for one open invoice. */
function pp_watch(array $inv, $cfg, $now)
{
    $u = pp_user($inv['userid']); if (!$u) return;
    $left = pp_left($inv, (int)$u['wallet']);
    if ($left <= 0) { pp_mark_paid($inv, $u); return; }
    $flags = (string)$inv['flags'];
    $setFlag = function ($f) use (&$flags, $inv) { $flags = trim($flags . ',' . $f, ','); pp_q("UPDATE ov_invoices SET flags=? WHERE id=?", 'si', $flags, (int)$inv['id']); };
    if ((int)$cfg['remind'] > 0 && strpos($flags, 'rem') === false && $now >= (int)$inv['due_at'] - (int)$cfg['remind'] * 3600 && $now < (int)$inv['due_at']) {
        $setFlag('rem');
        pp_send($inv['userid'], "⏰ یادآوری: " . max(1, round(((int)$inv['due_at'] - $now) / 3600)) . " ساعت تا مهلت پرداخت فاکتور مانده است.\n\n" . pp_invoice_text($inv, $left), pp_pay_kb($inv));
    }
    if (strpos($flags, 'over') === false && $now >= (int)$inv['due_at']) {
        $setFlag('over');
        $off = $cfg['over'] === 'off' && function_exists('ov_user_configs_set');
        if ($off) { ov_user_configs_set($inv['userid'], false); $setFlag('off'); }
        pp_send($inv['userid'], "⛔️ مهلت پرداخت فاکتور شماره " . (int)$inv['id'] . " تمام شد.\n💰 مانده: " . pp_money($left) . " تومان\n\n" . ($off ? "کانفیگ‌های شما تا پرداخت فاکتور غیرفعال شدند و " : '') . "خرید اعتباری تا تسویه بسته است.", pp_pay_kb($inv));
        if (pp_admin()) pp_send(pp_admin(), "⛔️ <b>فاکتور سررسید گذشته</b>\n👤 " . htmlspecialchars((string)$u['name']) . " <code>" . $inv['userid'] . "</code>\n🧾 شماره " . (int)$inv['id'] . " · مانده " . pp_money($left) . " تومان" . ($off ? "\n🔒 کانفیگ‌ها غیرفعال شدند" : ''),
            [[['text' => '👤 مدیریت کاربر', 'callback_data' => 'ovUserNew' . $inv['userid']]]]);
    }
}
/** Partners currently on credit billing (for the cron and the panel). */
function pp_partners($cfg = null)
{
    $cfg = $cfg ?? pp_cfg(); pp_schema();
    $ids = array_column(pp_q("SELECT userid FROM ov_user_meta WHERE data LIKE '%\"pp\":1%'"), 'userid');
    $rows = $cfg['who'] === 'agents' ? pp_q("SELECT * FROM users WHERE is_agent=1") : [];
    foreach ($ids as $id) if (!in_array((string)$id, array_map('strval', array_column($rows, 'userid')), true) && ($u = pp_user($id))) $rows[] = $u;
    return array_values(array_filter($rows, fn($u) => pp_user_on($u, $cfg)));
}
function pp_cron($now = null)
{
    $cfg = pp_cfg(); if (empty($cfg['on'])) return;
    $now = $now ?? time(); pp_schema();
    $next = (int)pp_setting('INVOICE_NEXT', '0');
    if (!$next) { pp_setting_put('INVOICE_NEXT', (string)pp_next($cfg, $now)); $next = PHP_INT_MAX; }
    if ($now >= $next) {
        pp_setting_put('INVOICE_LAST', (string)$now);
        pp_setting_put('INVOICE_NEXT', (string)pp_next($cfg, $now + 60));
        $n = 0; $sum = 0;
        foreach (pp_partners($cfg) as $u) if ($inv = pp_issue_user($u, $cfg, $now)) { $n++; $sum += (int)$inv['amount']; }
        if ($n && pp_admin()) pp_send(pp_admin(), "🧾 <b>فاکتورهای این دوره فرستاده شد</b>\n👥 " . $n . " همکار · 💰 " . pp_money($sum) . " تومان\n⏭ دوره بعد: " . pp_date(pp_next($cfg, $now + 60)));
    }
    foreach (pp_q("SELECT * FROM ov_invoices WHERE state='open'") as $inv) pp_watch($inv, $cfg, $now);
}

/* ---------------- bot side ---------------- */
/** Payment buttons: a partner gets «دریافت اعتباری» on top (it uses the wallet handler, which may go below zero). */
function ov_pp_keys(array $kb, $walletCb)
{
    global $userInfo;
    if (!pp_user_on($userInfo)) return $kb;
    $row = [['text' => '🧾 دریافت اعتباری — پرداخت در فاکتور', 'callback_data' => $walletCb]];
    $rest = array_values(array_filter($kb, fn($r) => ($r[0]['callback_data'] ?? '') !== $walletCb));
    return !empty(pp_cfg()['only']) ? [$row] : array_merge([$row], $rest);
}
function ov_pp_menu_row()
{
    global $userInfo;
    if (!$userInfo || !pp_user_on($userInfo)) return null;
    $inv = pp_open($userInfo['userid']);
    $left = $inv ? pp_left($inv, (int)$userInfo['wallet']) : 0;
    return [['text' => '🧾 فاکتور و تسویه' . ($left > 0 ? ' (' . pp_money($left) . ')' : ''), 'callback_data' => 'ovInv']];
}
function ov_pp_view($u)
{
    $cfg = pp_cfg();
    $debt = max(0, -(int)$u['wallet']);
    $inv = pp_open($u['userid']);
    $lim = pp_limit($u['userid'], $cfg);
    $t = "🧾 <b>فاکتور و تسویه</b>\n\n";
    $t .= "🛒 خرید اعتباری: " . ($inv && (int)$inv['due_at'] < time() && pp_left($inv, (int)$u['wallet']) > 0 ? '⛔️ بسته (فاکتور سررسید گذشته)' : '✅ فعال') . "\n";
    $t .= "💳 بدهی فعلی: <b>" . pp_money($debt) . "</b> تومان" . ($lim > 0 ? " از سقف " . pp_money($lim) : '') . "\n";
    if ((int)$u['wallet'] > 0) $t .= "👛 موجودی کیف پول: " . pp_money($u['wallet']) . " تومان\n";
    $t .= "📅 صدور فاکتور بعدی: " . pp_date(pp_next($cfg)) . "\n";
    $kb = [];
    if ($inv) { $t .= "\n" . pp_invoice_text($inv); $kb = pp_pay_kb($inv); array_pop($kb); }
    elseif ($debt > 0) { $t .= "\nمی‌توانید همین الان هم بدهی را تسویه کنید."; $kb[] = [['text' => '💳 تسویه همین الان', 'callback_data' => 'ovInvPay0']]; }
    $hist = pp_q("SELECT * FROM ov_invoices WHERE userid=? AND state='paid' ORDER BY id DESC LIMIT 5", 's', (string)$u['userid']);
    if ($hist) { $t .= "\n\n📜 فاکتورهای پرداخت‌شده:"; foreach ($hist as $h) $t .= "\n▫️ شماره " . $h['id'] . " · " . pp_money($h['amount']) . " تومان · " . pp_date($h['paid_at']); }
    if (!$inv && ($w = pp_web_btn($u['userid'], 0, '🌐 صفحه فاکتورهای من'))) $kb[] = $w;
    $kb[] = [['text' => '🔙 منوی اصلی', 'callback_data' => 'mainMenu']];
    return [$t, json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE)];
}
/** Payment methods for an amount (wallet top-up, so the debt goes down). */
function ov_pp_pay_keys($hash, $amount)
{
    global $botState, $buttonValues, $botUrl;
    $k = [];
    if (function_exists('ov_card_ok') && ov_card_ok()) $k[] = [['text' => $buttonValues['cart_to_cart'], 'callback_data' => "increaseWalletWithCartToCart" . $hash]];
    if (($botState['nowPaymentWallet'] ?? '') == "on") $k[] = [['text' => $buttonValues['now_payment_gateway'], 'url' => $botUrl . "pay/?nowpayment&hash_id=" . $hash]];
    if (($botState['zarinpal'] ?? '') == "on") $k[] = [['text' => $buttonValues['zarinpal_gateway'], 'url' => $botUrl . "pay/?zarinpal&hash_id=" . $hash]];
    if (($botState['nextpay'] ?? '') == "on") $k[] = [['text' => $buttonValues['nextpay_gateway'], 'url' => $botUrl . "pay/?nextpay&hash_id=" . $hash]];
    if (($botState['zibalState'] ?? '') == "on") $k[] = [['text' => "🏦 درگاه زیبال", 'url' => $botUrl . "pay/?zibal&hash_id=" . $hash]];
    if (($botState['aqayeState'] ?? '') == "on") $k[] = [['text' => "🏦 درگاه آقای پرداخت", 'url' => $botUrl . "pay/?aqaye&hash_id=" . $hash]];
    if (($botState['weSwapState'] ?? '') == "on") $k[] = [['text' => $buttonValues['weswap_gateway'], 'callback_data' => "payWithWeSwap" . $hash]];
    if (($botState['tronWallet'] ?? '') == "on") $k[] = [['text' => $buttonValues['tron_gateway'], 'callback_data' => "payWithTronWallet" . $hash]];
    if (($botState['starsState'] ?? '') == "on" && (int)($botState['starsRate'] ?? 0) > 0) $k[] = [['text' => "⭐️ پرداخت با استارز تلگرام (" . number_format(ceil($amount / (int)$botState['starsRate'])) . " استار)", 'callback_data' => "payWithStars" . $hash]];
    $k[] = [['text' => '🔙 برگشت', 'callback_data' => 'ovInv']];
    return json_encode(['inline_keyboard' => $k], JSON_UNESCAPED_UNICODE);
}
/** Bot: callbacks ovInv, ovInvPay{id}; links from the web page: /start ovinv, /start ovinvpay{id}. */
function ov_pp_handle()
{
    global $data, $text, $from_id, $message_id;
    $deep = is_string($text) && preg_match('/^\/start ovinv(pay)?(\d*)$/', trim($text), $dm);
    if ($data === 'ovInv' || ($deep && empty($dm[1]))) {
        $u = pp_user($from_id);
        if (!$u || !pp_user_on($u)) { $deep ? sendMessage('این بخش برای شما فعال نیست.') : alert('این بخش برای شما فعال نیست.'); exit; }
        [$t, $k] = ov_pp_view($u); $deep ? sendMessage($t, $k, 'HTML') : editText($message_id, $t, $k, 'HTML'); exit;
    }
    if (preg_match('/^ovInvPay(\d+)$/', (string)$data, $m) || ($deep && !empty($dm[1]) && ($m = [0, $dm[2] ?: '0']))) {
        $u = pp_user($from_id); if (!$u) exit;
        $inv = (int)$m[1] ? pp_q("SELECT * FROM ov_invoices WHERE id=? AND userid=?", 'is', (int)$m[1], (string)$from_id)[0] ?? null : null;
        $say = function ($t, $k = null) use ($deep, $message_id) { $deep ? sendMessage($t, $k, 'HTML') : editText($message_id, $t, $k, 'HTML'); };
        if ($inv && $inv['state'] !== 'open') { $deep ? sendMessage('✅ این فاکتور قبلاً پرداخت شده است.') : alert('✅ این فاکتور قبلاً پرداخت شده است.', true); exit; }
        $mp = pp_make_pay($u, $inv);
        if (!$mp) { if ($inv) pp_mark_paid($inv, $u); $deep ? sendMessage('✅ بدهی ندارید.') : alert('✅ بدهی ندارید.', true); exit; }
        [$hash, $amount] = $mp;
        $say("💳 <b>پرداخت " . ($inv ? 'فاکتور شماره ' . $inv['id'] : 'بدهی') . "</b>\n\nمبلغ: <b>" . pp_money($amount) . "</b> تومان\n\nروش پرداخت را انتخاب کنید. بعد از تأیید پرداخت، فاکتور خودکار تسویه می‌شود.", ov_pp_pay_keys($hash, $amount));
        exit;
    }
}
