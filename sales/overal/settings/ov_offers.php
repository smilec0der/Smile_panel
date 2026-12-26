<?php
/**
 * v75: «تخفیف ویژه» like Okala — a plan's old price is struck through with its discount percent, «پیشنهاد شگفت‌انگیز»
 * deals have a countdown, and an offer can be limited to a number of sales. Shown in the bot and the mini app.
 *   kind: normal  = a discount on the plan until its end time
 *         amazing = «شگفت‌انگیز»: listed on top of the buy menu and in the mini app with a timer
 */

// the web panel loads this file without the bot's helpers
if (!function_exists('ov_q')) {
    function ov_q($sql, $types = '', ...$args)
    {
        $db = $GLOBALS['connection'] ?? $GLOBALS['conn'];
        $st = $db->prepare($sql);
        if (!$st) return [];
        if ($types !== '') $st->bind_param($types, ...$args);
        $st->execute();
        $r = $st->get_result();
        $out = $r ? $r->fetch_all(MYSQLI_ASSOC) : $st->affected_rows;
        $st->close();
        return $out;
    }
    function ov_setting($type, $default = null) { $r = ov_q("SELECT `value` FROM `setting` WHERE `type` = ? LIMIT 1", 's', $type); return is_array($r) && $r ? $r[0]['value'] : $default; }
    function ov_setting_put($type, $value)
    {
        $r = ov_q("SELECT COUNT(*) c FROM `setting` WHERE `type` = ?", 's', $type);
        if (($r[0]['c'] ?? 0) > 0) ov_q("UPDATE `setting` SET `value` = ? WHERE `type` = ?", 'ss', $value, $type);
        else ov_q("INSERT INTO `setting` (`type`, `value`) VALUES (?, ?)", 'ss', $type, $value);
    }
}

function ov_offers_schema()
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (ov_setting('OFFERS_SCHEMA', '') === '1') return;
    ov_q("CREATE TABLE IF NOT EXISTS `plan_offers` (`id` int NOT NULL AUTO_INCREMENT, `plan_id` int NOT NULL, `kind` varchar(8) NOT NULL DEFAULT 'normal',
        `percent` float NOT NULL DEFAULT 0, `price` int NOT NULL DEFAULT 0, `starts` int NOT NULL DEFAULT 0, `ends` int NOT NULL DEFAULT 0,
        `qty` int NOT NULL DEFAULT 0, `sold` int NOT NULL DEFAULT 0, `label` varchar(60) NOT NULL DEFAULT '', `active` tinyint NOT NULL DEFAULT 1, `created` int NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`), KEY `k_plan` (`plan_id`, `active`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ov_setting_put('OFFERS_SCHEMA', '1');
}

/** the running offer of a plan (or null) */
function ov_offer_for($planId)
{
    static $cache = [];
    $planId = (int)$planId;
    if ($planId <= 0) return null;
    if (array_key_exists($planId, $cache)) return $cache[$planId];
    ov_offers_schema();
    $now = time();
    $r = ov_q("SELECT * FROM plan_offers WHERE plan_id=? AND active=1 AND starts<=? AND (ends=0 OR ends>?) ORDER BY (kind='amazing') DESC, id DESC", 'iii', $planId, $now, $now);
    foreach ($r as $o) {
        $o['sold'] = ov_offer_sold_count($o);
        if ((int)$o['qty'] > 0 && $o['sold'] >= (int)$o['qty']) continue;   // sold out
        return $cache[$planId] = $o;
    }
    return $cache[$planId] = null;
}

/** sales of the plan since the offer started (paid orders), so every way of paying counts */
function ov_offer_sold_count(array $o)
{
    if ((int)$o['qty'] <= 0) return 0;
    $from = max((int)$o['starts'], (int)$o['created']);
    return (int)(ov_q("SELECT COUNT(*) c FROM orders_list WHERE fileid=? AND date>=? AND amount>0", 'ii', (int)$o['plan_id'], $from)[0]['c'] ?? 0);
}

/** discount percent of an offer for a plan whose list price is $base */
function ov_offer_pct(array $o, $base)
{
    $base = (int)$base;
    if ((int)$o['price'] > 0 && $base > 0) return max(0, min(100, ($base - (int)$o['price']) / $base * 100));
    return max(0, min(100, (float)$o['percent']));
}

/** all running «شگفت‌انگیز» offers with their plans, for the buy menu and the mini app */
function ov_amazing_list($limit = 12)
{
    ov_offers_schema();
    $now = time(); $out = [];
    foreach (ov_q("SELECT o.*, p.title pt, p.price pp, p.volume pv, p.days pd, p.server_id psid, p.catid pcat, s.title st, s.flag sf
                   FROM plan_offers o JOIN server_plans p ON p.id=o.plan_id JOIN server_info s ON s.id=p.server_id
                   WHERE o.kind='amazing' AND o.active=1 AND o.starts<=? AND (o.ends=0 OR o.ends>?)
                     AND p.active=1 AND p.price>0 AND s.active=1 AND s.state=1 ORDER BY o.ends=0, o.ends, o.id DESC LIMIT " . (int)$limit, 'ii', $now, $now) as $o) {
        $o['sold'] = ov_offer_sold_count($o);
        if ((int)$o['qty'] > 0 && $o['sold'] >= (int)$o['qty']) continue;
        $pct = ov_offer_pct($o, (int)$o['pp']);
        $out[] = ['offer' => (int)$o['id'], 'id' => (int)$o['plan_id'], 'srv' => (int)$o['psid'], 'cat' => (int)$o['pcat'], 'title' => $o['pt'], 'server' => trim($o['sf'] . ' ' . $o['st']),
            'vol' => (float)$o['pv'], 'days' => (float)$o['pd'], 'old' => (int)$o['pp'], 'price' => (int)($o['pp'] - floor($o['pp'] * $pct / 100)), 'pct' => (int)round($pct),
            'ends' => (int)$o['ends'], 'left' => (int)$o['qty'] > 0 ? (int)$o['qty'] - (int)$o['sold'] : -1, 'qty' => (int)$o['qty'], 'label' => (string)$o['label']];
    }
    return $out;
}


/* ---------------------------------------------------------------- how it looks in the bot */
function ov_fa_digits($s) { return strtr((string)$s, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']); }
/** struck-through text for button labels (Telegram buttons have no formatting) */
function ov_strike($s) { $o = ''; foreach (preg_split('//u', (string)$s, -1, PREG_SPLIT_NO_EMPTY) as $ch) $o .= $ch . "\u{0336}"; return $o; }
/** «۲ روز و ۵ ساعت» / «۳ ساعت و ۱۲ دقیقه» */
function ov_offer_left($sec)
{
    $sec = max(0, (int)$sec);
    $d = intdiv($sec, 86400); $h = intdiv($sec % 86400, 3600); $m = intdiv($sec % 3600, 60);
    if ($d > 0) return ov_fa_digits($d) . ' روز' . ($h ? ' و ' . ov_fa_digits($h) . ' ساعت' : '');
    if ($h > 0) return ov_fa_digits($h) . ' ساعت' . ($m ? ' و ' . ov_fa_digits($m) . ' دقیقه' : '');
    return ov_fa_digits(max(1, $m)) . ' دقیقه';
}
/** label of a plan button: «🔥 ۲۵٪ · پلن ۱ ماهه — ۱۵۰,۰۰۰ تومان  ̶2̶0̶0̶,̶0̶0̶0̶» */
function ov_offer_button($planId, $name, $base, $final)
{
    if ($final >= $base || $base <= 0) return null;
    $pct = (int)round(($base - $final) / $base * 100);
    $o = ov_offer_for($planId);
    $tag = $o && $o['kind'] === 'amazing' ? '⚡️' : '🔥';
    return "$tag " . ov_fa_digits($pct) . "٪ · $name - " . number_format($final) . " تومان  " . ov_strike(number_format($base));
}
/** lines added to the invoice of a discounted plan */
function ov_offer_invoice_lines($planId, $base, $final)
{
    if ($final >= $base || $base <= 0) return '';
    $pct = (int)round(($base - $final) / $base * 100);
    $o = ov_offer_for($planId);
    $t = "\n🏷 قیمت قبل: <s>" . number_format($base) . "</s> تومان  ·  <b>" . ov_fa_digits($pct) . "٪ تخفیف</b>";
    if ($o) {
        if ($o['kind'] === 'amazing') $t = "\n⚡️ <b>پیشنهاد شگفت‌انگیز" . ($o['label'] !== '' ? ' · ' . htmlspecialchars($o['label']) : '') . "</b>" . $t;
        if ((int)$o['ends'] > 0) $t .= "\n⏳ فقط " . ov_offer_left((int)$o['ends'] - time()) . " دیگر";
        if ((int)$o['qty'] > 0) $t .= "\n📦 " . ov_fa_digits(max(0, (int)$o['qty'] - (int)$o['sold'])) . " عدد باقی مانده";
    }
    return $t;
}
/** «⚡️ پیشنهاد شگفت‌انگیز» list in the bot */
function ov_amazing_message()
{
    $list = ov_amazing_list(10);
    if (!$list) return [null, null];
    $t = "⚡️ <b>پیشنهادهای شگفت‌انگیز</b>\nفقط برای مدت محدود؛ زودتر از تمام شدن بخر 👇\n";
    $kb = [];
    foreach ($list as $o) {
        $t .= "\n<blockquote>" . htmlspecialchars($o['server']) . " · <b>" . htmlspecialchars($o['title']) . "</b>"
            . ($o['label'] !== '' ? "\n🎯 " . htmlspecialchars($o['label']) : '')
            . "\n💰 <s>" . number_format($o['old']) . "</s> ← <b>" . number_format($o['price']) . " تومان</b> (" . ov_fa_digits($o['pct']) . "٪)"
            . ($o['ends'] ? "\n⏳ " . ov_offer_left($o['ends'] - time()) . " مانده" : '')
            . ($o['left'] >= 0 ? "\n📦 " . ov_fa_digits($o['left']) . " عدد باقی مانده" : '') . "</blockquote>";
        $kb[] = [['text' => "⚡️ " . $o['title'] . " · " . number_format($o['price']) . " تومان", 'callback_data' => "selectPlan{$o['id']}_{$o['cat']}_none"]];
    }
    return [$t, $kb];
}
