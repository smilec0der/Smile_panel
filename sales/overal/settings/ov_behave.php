<?php
/**
 * SmileXray v19: what the v18 settings screens switch on —
 * card / ticket groups, referral percent, server & campaign discounts, first-buy code,
 * agent-only / customer-only servers, non-renewable servers, location-change limit,
 * creating small configs (support config at the end of a service, free config to a channel).
 */

/* ------------------------------------------------------------------ where things are sent */

function ov_card_target() { global $admin; $g = trim((string)ov_cfg2('cardGroup', '')); return $g !== '' ? $g : $admin; }
function ov_ticket_target() { global $admin; $g = trim((string)ov_cfg2('ticketGroup', '')); return $g !== '' ? $g : $admin; }
function ov_report_to($field, $text, $keys = null)
{
    $ch = trim((string)ov_cfg2($field, ''));
    if ($ch !== '') sendMessage($text, $keys, 'HTML', $ch);
}

/* ------------------------------------------------------------------ referral */

/** The old fixed reward per purchase is used only while no percent is set. */
function ov_porsant_legacy()
{
    global $botState;
    if (($botState['inviteState'] ?? 'on') === 'off') return false;
    return (float)ov_cfg2('porsantPercent', 0) <= 0;
}

/* ------------------------------------------------------------------ discounts without a code */

/** Percent off for a server: the biggest of «تخفیف سرور» and a running campaign. */
function ov_auto_discount_pct($sid)
{
    $sd = ov_json_setting('SERVER_DISCOUNT');
    $p = (float)($sd[(string)$sid] ?? 0);
    $c = ov_json_setting('CAMPAIGN');
    if (!empty($c['percent']) && ($c['end'] ?? 0) > time() && ($c['start'] ?? 0) <= time()) $p = max($p, (float)$c['percent']);
    return min(100, max(0, $p));
}
function ov_auto_discount($price, $sid, $planId = 0)
{
    $p = ov_auto_discount_pct($sid);
    // v75: the plan's own offer («تخفیف ویژه» / «شگفت‌انگیز») — whichever is cheaper for the buyer
    if ($planId && function_exists('ov_offer_for') && ($o = ov_offer_for($planId))) {
        $base = (int)(ov_q("SELECT price FROM server_plans WHERE id=?", 'i', (int)$planId)[0]['price'] ?? $price);
        $p = max($p, ov_offer_pct($o, $base));
    }
    return $p > 0 ? (int)($price - floor($price * $p / 100)) : $price;
}
function ov_campaign_line()
{
    $c = ov_json_setting('CAMPAIGN');
    if (empty($c['percent']) || ($c['end'] ?? 0) <= time()) return '';
    return "🔥 تخفیف ویژه " . ((float)$c['percent'] + 0) . "% تا " . jdate('Y/m/d H:i', (int)$c['end']);
}

/** Personal first-purchase code for a new user (percent from «تخفیف اولین خرید»). */
function ov_first_buy_code($uid)
{
    $pct = (float)ov_cfg2('firstBuyPercent', 0);
    if ($pct <= 0) return;
    $code = 'FB' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    $exp = time() + 7 * 86400;
    ov_q("INSERT INTO discounts (hash_id, type, amount, expire_date, expire_count, can_use) VALUES (?, 'percent', ?, ?, 1, 1)", 'sii', $code, (int)$pct, $exp);
    $msg = str_replace(['AMOUNT', 'CODE', 'EXPIRE'], [((int)$pct) . '%', "<code>$code</code>", jdate('Y/m/d', $exp)], ov_mv('first_use_discount', "اولین خریدت رو با AMOUNT تخفیف با کد CODE انجام بده\nمدت اعتبار این کد: EXPIRE"));
    sendMessage($msg, null, 'HTML', $uid);
}

/* ------------------------------------------------------------------ servers by user type */

function ov_server_allowed($sid)
{
    global $userInfo, $from_id, $admin;
    if ($from_id == $admin || !empty($userInfo['isAdmin'])) return true;
    $x = ov_server_extra($sid);
    $agent = (int)($userInfo['is_agent'] ?? 0) === 1;
    if (!empty($x['agent_only']) && !$agent) return false;
    if (!empty($x['customer_only']) && $agent) return false;
    return true;
}
/** Drop buttons of servers the user may not buy from (called for every outgoing keyboard). */
function ov_filter_servers($markup)
{
    if (!is_string($markup) || strpos($markup, 'selectServer') === false) return $markup;
    if (!ov_json_setting('SERVER_EXTRA')) return $markup;
    $km = json_decode($markup, true);
    if (!isset($km['inline_keyboard'])) return $markup;
    foreach ($km['inline_keyboard'] as $i => $row) {
        $km['inline_keyboard'][$i] = array_values(array_filter((array)$row, function ($b) {
            return !(isset($b['callback_data']) && preg_match('/^selectServer(\d+)_/', $b['callback_data'], $m) && !ov_server_allowed($m[1]));
        }));
    }
    $km['inline_keyboard'] = array_values(array_filter($km['inline_keyboard']));
    return json_encode($km, JSON_UNESCAPED_UNICODE);
}

/* ------------------------------------------------------------------ guards on user actions */

function ov_behave_handle()
{
    global $from_id, $userInfo, $botState;
    $data = (string)($GLOBALS['data'] ?? '');
    if ($data === '') return;
    $adm = ov_is_admin();

    // test account follow-up
    if (preg_match('/^ovConn(Y|N)(\d+)$/', $data, $m)) {
        if ($m[1] === 'Y') {
            $kb = []; for ($i = 5; $i >= 1; $i--) $kb[] = [['text' => str_repeat('⭐️', $i), 'callback_data' => "ovSurvey{$m[2]}_$i"]];
            editText($GLOBALS['message_id'], ov_mv('have_connected_to_config', 'از یک تا پنج ستاره چه امتیازی بهش میدی ؟'), json_encode(['inline_keyboard' => $kb]), 'HTML');
        } else {
            editText($GLOBALS['message_id'], ov_mv('wont_connect_to_config', 'لطفا به اکانت پشتیبانی پیام بده تا برای اتصال بهت راهنمایی های لازم رو بفرسته'), json_encode(['inline_keyboard' => [[['text' => ov_bv('contact_to_support', 'ارتباط مستقیم با پشتیبانی'), 'callback_data' => 'supportSection']]]]));
        }
        exit;
    }
    // device chosen after a purchase
    if (preg_match('/^ovDevU(\d+)$/', $data, $m)) {
        $d = ov_devices()[(int)$m[1]] ?? null;
        if ($d) editText($GLOBALS['message_id'], "📱 <b>" . htmlspecialchars($d['name']) . "</b>\n━━━━━━━━━━━━━━\n" . ($d['text'] ?: '—'), json_encode(['inline_keyboard' => [[['text' => ov_bv('have_connected', 'وصل شدم'), 'callback_data' => 'ovConnOk'], ['text' => ov_bv('wont_connect', 'وصل نمیشه'), 'callback_data' => 'ovConnN0']]]]), 'HTML');
        exit;
    }
    if ($data === 'ovConnOk') { alert('🎉 عالیه! اتصال خوبی داشته باشید'); exit; }
    if (preg_match('/^selectServer(\d+)_/', $data, $m) && !ov_server_allowed($m[1])) { alert(ov_mv('this_section_is_disable', 'این قسمت غیر فعال است')); exit; }

    // non-renewable servers
    if (!$adm && preg_match('/^(renewAccount|increaseADay|increaseAVolume)(\d+)/', $data, $m)) {
        $o = ov_q("SELECT server_id FROM orders_list WHERE id=?", 'i', (int)$m[2]);
        if ($o && !(ov_server_extra($o[0]['server_id'])['renew'] ?? 1)) { alert(ov_mv('cant_renew_this_server_configs', 'امکان تمدید کانفیگ های این سرور نیست'), true); exit; }
    }
    // discount codes for agents
    if (!$adm && preg_match('/^haveDiscount/', $data) && (int)($userInfo['is_agent'] ?? 0) === 1 && !ov_cfg2('agentDiscountCode', 1)) { alert(ov_mv('this_section_is_disable', 'این قسمت غیر فعال است')); exit; }
    // location change limit
    if (!$adm && preg_match('/^switchServer(\d+)_(\d+)/', $data, $m)) {
        $lim = (int)ov_cfg2('switchLimitMinutes', 30) * 60;
        $meta = ov_meta($from_id); $last = (int)($meta['switch'][$m[2]] ?? 0);
        if ($lim > 0 && $last > time() - $lim) { alert('برای تغییر مجدد لوکیشن لطفا ' . ceil(($last + $lim - time()) / 60) . ' دقیقه دیگر صبر کنید', true); exit; }
        $meta['switch'][$m[2]] = time(); ov_meta_put($from_id, $meta);
    }
}

/* ------------------------------------------------------------------ small configs made by the bot */

/**
 * Builds one config from a plan with its own size and time (support config, free channel config).
 * Returns ['remark', 'link', 'sub'] or null.
 */
function ov_make_config($planId, $volumeGB, $seconds, $tag, $uid)
{
    global $botUrl;
    $p = ov_q("SELECT * FROM server_plans WHERE id=?", 'i', (int)$planId);
    if (!$p) return null;
    $p = $p[0];
    $sid = (int)$p['server_id']; $iid = (int)$p['inbound_id'];
    $cfg = ov_q("SELECT * FROM server_config WHERE id=?", 'i', $sid);
    $info = ov_q("SELECT remark FROM server_info WHERE id=?", 'i', $sid);
    if (!$cfg) return null;
    $remark = ov_remark_prefix() . ($info[0]['remark'] ?? 'srv') . '-' . $tag . '-' . rand(1000, 99999) . ov_remark_suffix();
    $days = max(1, (int)ceil($seconds / 86400));
    $token = RandomString(30);
    $proto = $p['protocol'] ?: 'vless';
    if ($cfg[0]['type'] === 'marzban') {
        $r = addMarzbanUser($sid, $remark, $volumeGB, $days, (int)$planId);
        if (empty($r->success)) return null;
        $uuid = $token = str_replace('/sub/', '', $r->sub_link);
        $links = (array)$r->vray_links; $port = 0;
    } else {
        $uuid = generateRandomString(42, $proto);
        $expMs = (time() + $seconds) * 1000;
        if ($iid > 0) {
            $r = addInboundAccount($sid, $uuid, $iid, $expMs, $remark, $volumeGB, (int)$p['limitip'] ?: 1, null, (int)$planId);
            $port = 0;
        } else {
            $port = rand(20000, 60000);
            $r = addUser($sid, $uuid, $proto, $port, $expMs, $remark, $volumeGB, $p['type'] ?: 'tcp', 'none', false, (int)$planId);
        }
        if (!is_object($r) || empty($r->success)) return null;
        $links = getConnectionLink($sid, $uuid, $proto, $remark, $port, $p['type'] ?: 'tcp', $iid, false, false, 0, null);
    }
    $link = is_array($links) ? (string)($links[0] ?? '') : (string)$links;
    $now = time();
    ov_q("INSERT INTO orders_list (userid, token, transid, fileid, server_id, inbound_id, remark, uuid, protocol, expire_date, link, amount, status, date, notif, rahgozar)
          VALUES (?, ?, '', ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?, 0, 0)", 'ssiiisssisi',
        (string)$uid, $token, (int)$planId, $sid, $iid, $remark, $uuid, $proto, $now + $seconds, json_encode(is_array($links) ? $links : [$link]), $now);
    return ['remark' => $remark, 'link' => $link, 'sub' => ov_short($botUrl . 'settings/subLink.php?token=' . $token)];
}
