<?php
/**
 * SmileXray v18: admin screens laid out like the reference bot —
 * reports, x-ui table, gift targets, servers extras, messages to groups, main buttons, discounts,
 * bot settings menu, channels, cron times, admins + 17 permissions, referral, start text,
 * menu button texts, connection guides, devices, logo / QR templates, JSON texts, end-of-account,
 * auto account to channel.
 */

/* ------------------------------------------------------------------ permissions (17, like the reference) */

/* v45: the list lives in core/perms.php (shared with the web panel) */
function ov_perm_list($uid) { return ov_perm_resolve(ov_json_setting('ADMIN_PERMS'), $uid); }
function ov_perm2($key, $uid = null)
{
    global $from_id, $admin;
    $uid = $uid ?? $from_id;
    if ($uid == $admin) return true;
    return in_array($key, ov_perm_list($uid), true);
}
/** which permission a callback needs (null = none) */
function ov_perm_of_callback($d)
{
    $map = [
        '/^(ovtTop)/' => 'top',
        '/^(ovtExport)/' => 'export',
        '/^(botReports|ovtSrv|ovBRx)/' => 'stats',
        '/^(ticketsList|ovTk)/' => 'tickets',
        '/^(userReports|searchUsersConfig|uP\d|uS\d|uPay\d|userOrderDetails|ovu)/' => 'userinfo',
        '/^(adminsList|addNewAdmin|admView|admDel|ovPmV|ovPmG|ovPm\d)/' => 'admins',
        '/^(uWp|uWm|increaseUserWallet|decreaseUserWallet|ovFinAll)/' => 'wallet',
        '/^(createMultipleAccounts|createAcc)/' => 'create',
        '/^(giftVolumeAndDay|giftToServer|ovGift)/' => 'gift',
        '/^(ovtPost)/' => 'post',
        '/^(admG_msg|ovMsg|message2All|forwardToAll|messageToSpeceficUser|ovPinAll|ovUnpinAll|ovCancelAll|ovTg|ovBc)/' => 'broadcast',
        '/^(uBan|uUnban|banUser|unbanUser)/' => 'banned',
        '/^(serversSetting|nextServerPage|showServerSettings|toggleServerState|ovSx|ovSbk|ovNewServer|addNewServer|addNewMarzbanPanel|addNewPasarguardPanel|ovtOrphan)/' => 'servers',
        '/^(categoriesSetting|nextCategoryPage|overalcategory|addNewCategory)/' => 'cats',
        '/^(ovRA)/' => 'ready',
        '/^(backplan|plansList|planDetails|ovNewPlan|addNewPlan|volumePlanSettings|dayPlanSettings|editCustomPlan)/' => 'plans',
        '/^(mainMenuButtons|delMainButton|addNewMainButton|ovMb|ovLayout)/' => 'buttons',
        '/^(discount_codes|ovDc)/' => 'discounts',
        '/^(ovtResetAsk|ovtResetDo)/' => 'testreset',
        '/^(ovtDraw)/' => 'draw',
        '/^(ovStartTxt|ovBtnTxt|ovJson)/' => 'texts',
        '/^(ovtGuide|ovDev)/' => 'software',
        '/^(admG_cfg|botSettings|ovFlags|ovFp|ovF_|ovCron|ovLogo|ovtQr|ovAutoAcc|ovEndAcc|ovtProxy|inviteSetting)/' => 'settings',
        '/^(gateWays_Channels|changeGateWays|changePaymentKeys|ovGw|ovChan|ovGate|ovCard|ovOp(?!Ok))/' => 'gateways',
        '/^(ovFin|ovDp)/' => 'payments',
        '/^(agentsList|rejectedAgentList|agentDetails)/' => 'agents',
        '/^(overalWebPanel|ovWebAddr)$/' => 'webpanel',
    ];
    foreach ($map as $re => $k) if (preg_match($re, $d)) return $k;
    return null;
}

function ov_perms2_view($uid)
{
    $have = ov_perm_list($uid);
    $u = ov_q("SELECT name FROM users WHERE userid=?", 's', (string)$uid);
    $rows = [];
    foreach (OV_PERM_GROUPS as $g => [$title, $items]) {
        $n = count(array_intersect(array_keys($items), $have));
        $rows[] = [['text' => $title . ' (' . $n . '/' . count($items) . ')', 'callback_data' => 'overalch'],
                   ['text' => $n === count($items) ? '❌ هیچ‌کدام' : '✅ همه', 'callback_data' => "ovPmG{$uid}_{$g}_" . ($n === count($items) ? 0 : 1)]];
        $line = [];
        foreach ($items as $k => $l) {
            $line[] = ['text' => (in_array($k, $have, true) ? '✅ ' : '❌ ') . $l, 'callback_data' => "ovPm{$uid}_$k"];
            if (count($line) === 2) { $rows[] = $line; $line = []; }
        }
        if ($line) $rows[] = $line;
    }
    $rows[] = ov_back('adminsList');
    $all = count(ov_perm_flat());
    return ["🛡 <b>دسترسی‌های ادمین</b> " . htmlspecialchars(trim((string)($u[0]['name'] ?? '')) ?: (string)$uid) . "\n<code>$uid</code> · " . count($have) . " از $all دسترسی\n\nروی هر گزینه بزنید تا روشن / خاموش شود؛ «همه / هیچ‌کدام» کنار هر دسته، کل آن دسته را عوض می‌کند.", ov_kb($rows)];
}

/* ------------------------------------------------------------------ web panel (mini app) */

/** Owner, or an admin with the «پنل وب» permission. */
function ov_webpanel_ok($uid = null)
{
    global $from_id, $admin, $userInfo;
    $uid = $uid ?? $from_id;
    if ($uid == $admin) return true;
    if ($uid == $from_id) $isAdm = !empty($userInfo['isAdmin']);
    else { $r = ov_q("SELECT isAdmin FROM users WHERE userid=?", 's', (string)$uid); $isAdm = !empty($r[0]['isAdmin']); }
    return $isAdm && ov_perm2('webpanel', $uid);
}
function ov_webpanel_url() { return overal_conf('base_url') . 'panel/'; }
function ov_webpanel_app_url() { return overal_conf('base_url') . 'panel/tg.php?t=' . OVERAL_TENANT_ID; }
/** A button that opens the panel inside Telegram (needs https), else sends a one-time login link. */
function ov_webpanel_button($label)
{
    $u = ov_webpanel_app_url();
    return strpos($u, 'https://') === 0 ? ['text' => $label, 'web_app' => ['url' => $u]] : ['text' => $label, 'callback_data' => 'overalWebPanel'];
}

/* ------------------------------------------------------------------ small helpers */

function ov_layout_url() { global $botUrl; return $botUrl . 'settings/layoutapp.php'; }

function ov_trow($label, $value, $cb = 'overalch', $cbv = null) { return [['text' => (string)$value === '' ? ' ' : (string)$value, 'callback_data' => $cbv ?? $cb], ['text' => $label, 'callback_data' => $cb]]; }
function ov_cfg2($key, $def = null) { $c = ov_json_setting('OV_CFG2'); return $c[$key] ?? $def; }
function ov_cfg2_put($key, $val) { $c = ov_json_setting('OV_CFG2'); $c[$key] = $val; ov_setting_put('OV_CFG2', json_encode($c, JSON_UNESCAPED_UNICODE)); }
function ov_server_extra($sid) { $x = ov_json_setting('SERVER_EXTRA'); return (array)($x[(string)$sid] ?? []); }
function ov_server_extra_put($sid, array $v) { $x = ov_json_setting('SERVER_EXTRA'); $x[(string)$sid] = $v; ov_setting_put('SERVER_EXTRA', json_encode($x, JSON_UNESCAPED_UNICODE)); }
function ov_bv($k, $d) { global $buttonValues; return trim((string)($buttonValues[$k] ?? $d)); }
function ov_mv($k, $d) { global $mainValues; return (string)($mainValues[$k] ?? $d); }

/* ------------------------------------------------------------------ bot report */

function ov_report_view()
{
    $now = time(); $today = strtotime('today');
    $c = function ($sql, $t = '', ...$a) { return (int)ov_count($sql, $t, ...$a); };
    $users = $c("SELECT COUNT(*) FROM users");
    $buyers = $c("SELECT COUNT(DISTINCT userid) FROM orders_list WHERE amount > 0");
    $inactive = $c("SELECT COUNT(*) FROM users u WHERE NOT EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=u.userid)");
    $banned = $c("SELECT COUNT(*) FROM users WHERE step='banned'");
    $testers = $c("SELECT COUNT(DISTINCT userid) FROM orders_list WHERE amount = 0");
    $agents = $c("SELECT COUNT(*) FROM users WHERE is_agent=1");
    $orders = $c("SELECT COUNT(*) FROM orders_list");
    $srv = $c("SELECT COUNT(*) FROM server_config");
    $cats = $c("SELECT COUNT(*) FROM server_categories WHERE active=1");
    $plans = $c("SELECT COUNT(*) FROM server_plans");
    $sum = function ($from) use ($c) {
        return $c("SELECT COALESCE(SUM(amount),0) FROM orders_list WHERE CAST(date AS SIGNED) >= ?", 'i', $from)
             + $c("SELECT COALESCE(SUM(amount),0) FROM increase_order WHERE CAST(date AS SIGNED) >= ?", 'i', $from);
    };
    $j = explode('-', jdate('Y-n-j', $now));
    $g = jalali_to_gregorian((int)$j[0], (int)$j[1], 1);
    $monthStart = strtotime("{$g[0]}-{$g[1]}-{$g[2]}");
    $rows = [
        ov_trow('تعداد کل کاربران', number_format($users)),
        ov_trow('تعداد خریداران', number_format($buyers)),
        ov_trow('تعداد غیرفعالان', number_format($inactive)),
        ov_trow('تعداد مسدودشدگان', number_format($banned)),
        ov_trow('تعداد تست‌کنندگان', number_format($testers)),
        ov_trow('تعداد نمایندگان', number_format($agents)),
        ov_trow('کل محصولات خریداری شده', number_format($orders)),
        ov_trow('تعداد سرورها', number_format($srv)),
        ov_trow('تعداد دسته ها', number_format($cats)),
        ov_trow('تعداد پلن ها', number_format($plans)),
        ov_trow('درآمد کل', number_format($sum(0)) . ' تومان'),
        ov_trow('درآمد امروز', number_format($sum($today)) . ' تومان'),
        ov_trow('درآمد هفته', number_format($sum($now - 7 * 86400)) . ' تومان'),
        ov_trow('درآمد ماه', number_format($sum($monthStart)) . ' تومان'),
        [['text' => '⬇️ گرفتن خروجی ⬇️', 'callback_data' => 'overalch']],
        [['text' => 'سفارشات', 'callback_data' => 'ovBRxO'], ['text' => 'اطلاعات کاربران', 'callback_data' => 'ovBRxU']],
        ov_back('managePanel'),
    ];
    return [ov_mv('robot_analytics', '📉 آمار ربات'), ov_kb($rows)];
}

/* ------------------------------------------------------------------ x-ui stats as a table */

function ov_xui_table()
{
    $srv = ov_q("SELECT c.id, c.type, i.title, i.flag FROM server_config c LEFT JOIN server_info i ON i.id=c.id ORDER BY c.id");
    $rows = [];
    $nowMs = time() * 1000;
    foreach ($srv as $s) {
        $rows[] = [['text' => trim(($s['flag'] ?? '') . ' ' . ($s['title'] ?: '#' . $s['id'])), 'callback_data' => 'overalch']];
        if ($s['type'] === 'marzban') {
            $sys = ov_marzban_system((int)$s['id']);
            if (!$sys) { $rows[] = [['text' => '⚠️ در دسترس نیست', 'callback_data' => 'overalch']]; continue; }
            $rows[] = ov_trow('کلاینت ها', number_format($sys['total_user'] ?? 0));
            $rows[] = ov_trow('فعال', number_format($sys['users_active'] ?? 0));
            $rows[] = ov_trow('آنلاین ها', number_format($sys['online_users'] ?? 0));
            continue;
        }
        $j = getJson((int)$s['id']);
        if (empty($j->success) || !is_array($j->obj)) { $rows[] = [['text' => '⚠️ در دسترس نیست', 'callback_data' => 'overalch']]; continue; }
        $inb = count($j->obj); $cl = 0; $off = 0; $exp = 0;
        foreach ($j->obj as $row) {
            $stats = $row->clientStats ?? [];
            if ($stats) foreach ($stats as $c) { $cl++; if (empty($c->enable)) $off++; if (!empty($c->expiryTime) && $c->expiryTime > 0 && $c->expiryTime < $nowMs) $exp++; }
            else { $cl++; if (empty($row->enable)) $off++; if (!empty($row->expiryTime) && $row->expiryTime > 0 && $row->expiryTime < $nowMs) $exp++; }
        }
        $online = 0;
        [$code, $b] = xui_call((int)$s['id'], 'POST', !empty(xui_state((int)$s['id'])['v3']) ? '/panel/api/clients/onlines' : '/panel/api/inbounds/onlines');
        $oj = json_decode((string)$b, true);
        if (!empty($oj['success'])) $online = count((array)($oj['obj'] ?? []));
        $rows[] = ov_trow('اینباند ها', number_format($inb));
        $rows[] = ov_trow('کلاینت ها', number_format($cl));
        $rows[] = ov_trow('غیر فعال', number_format($off));
        $rows[] = ov_trow('منقضی', number_format($exp));
        $rows[] = ov_trow('آنلاین ها', number_format($online));
    }
    if (!$srv) $rows[] = [['text' => 'سروری یافت نشد', 'callback_data' => 'overalch']];
    $rows[] = ov_back('managePanel');
    return ["آمار پنل ها", ov_kb($rows)];
}

/* ------------------------------------------------------------------ broadcast targets */

const OV_TARGETS = ['all' => 'همه کاربران', 'agents' => 'نمایندگان', 'nobuy30' => '30 روز نخریده', 'noconf' => 'بدون کانفیگ ها', 'left' => 'لفت داده از کانال', 'expired' => 'کاربران منقضی'];

function ov_target_keys($id, $forward)
{
    $rows = [
        [['text' => $forward ? ov_bv('forward_to_agents', 'فروارد به نمایندگان') : ov_bv('send_to_agents', 'پیام به نمایندگان'), 'callback_data' => "ovTg{$id}_agents"], ['text' => 'همه کاربران', 'callback_data' => "ovTg{$id}_all"]],
        [['text' => '30 روز نخریده', 'callback_data' => "ovTg{$id}_nobuy30"], ['text' => 'بدون کانفیگ ها', 'callback_data' => "ovTg{$id}_noconf"]],
        [['text' => 'لفت داده از کانال', 'callback_data' => "ovTg{$id}_left"]],
        [['text' => 'کاربران منقضی', 'callback_data' => "ovTg{$id}_expired"]],
        [['text' => '➖➖➖', 'callback_data' => 'overalch']],
    ];
    foreach (ov_q("SELECT id, title, flag FROM server_info ORDER BY id") as $s) $rows[] = [['text' => trim($s['flag'] . ' ' . $s['title']), 'callback_data' => "ovTg{$id}_srv{$s['id']}"]];
    $rows[] = [['text' => ov_bv('back_button', 'برگشت'), 'callback_data' => "noDontSend2all$id"]];
    return ov_kb($rows);
}
/** v56: start the broadcast sender now (in the background) instead of waiting for the next cron minute. */
function ov_bcast_kick()
{
    if (!defined('OVERAL_TENANT_ID')) return false;
    $php = PHP_BINDIR . '/php'; if (!is_executable($php)) $php = '/usr/bin/php';
    if (!function_exists('exec') || in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true) || !is_executable($php)) return false;
    $ini = ''; if (($v = ini_get('mysqli.default_socket')) !== false && $v !== '') $ini = ' -d ' . escapeshellarg("mysqli.default_socket=$v");
    $env = getenv('OVERAL_CONFIG') ? 'OVERAL_CONFIG=' . escapeshellarg(getenv('OVERAL_CONFIG')) . ' ' : '';
    exec($env . 'nohup ' . escapeshellarg($php) . $ini . ' ' . escapeshellarg(realpath(__DIR__ . '/../core/cron_job.php')) . ' ' . (int)OVERAL_TENANT_ID . ' settings/messageoveral.php > /dev/null 2>&1 &', $o, $code);
    return $code === 0;
}

function ov_send_meta($id = null)
{
    $m = ov_json_setting('SEND_META');
    return $id === null ? $m : (array)($m[(string)$id] ?? []);
}
function ov_send_meta_put($id, array $v)
{
    $m = ov_json_setting('SEND_META');
    foreach (array_keys($m) as $k) if ((int)$k < (int)$id - 50) unset($m[$k]);
    $m[(string)$id] = $v;
    ov_setting_put('SEND_META', json_encode($m));
}
/** WHERE part of the users query for a broadcast target */
function ov_target_where($t)
{
    $now = time();
    switch (true) {
        case $t === 'agents': return "is_agent=1";
        case $t === 'active': return "EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid AND o.status=1 AND (o.expire_date=0 OR o.expire_date > $now))";
        case $t === 'buyers': return "EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid AND o.amount>0)";
        case $t === 'nobuy30': return "NOT EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid AND o.amount>0 AND CAST(o.date AS SIGNED) > " . ($now - 30 * 86400) . ")";
        case $t === 'noconf': return "NOT EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid)";
        case $t === 'expired': return "EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid) AND NOT EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid AND o.status=1 AND o.expire_date > $now)";
        case (bool)preg_match('/^srv(\d+)$/', $t, $m): return "EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid AND o.server_id=" . (int)$m[1] . ")";
    }
    return "1=1";
}
function ov_target_label($t)
{
    if (isset(OV_TARGETS[$t])) return OV_TARGETS[$t];
    if (preg_match('/^srv(\d+)$/', $t, $m)) { $s = ov_q("SELECT title FROM server_info WHERE id=?", 'i', (int)$m[1]); return 'کاربران سرور ' . ($s[0]['title'] ?? $m[1]); }
    return 'همه کاربران';
}
/** users left the lock channels? (for target «left») */
function ov_user_left_channel($uid)
{
    foreach (ov_lock_channels() as $ch) {
        $r = bot('getChatMember', ['chat_id' => $ch, 'user_id' => $uid]);
        $st = $r->result->status ?? '';
        if (in_array($st, ['left', 'kicked'], true)) return true;
    }
    return false;
}
function ov_lock_channels()
{
    global $botState;
    $list = array_values(array_filter((array)json_decode((string)ov_setting('LOCK_CHANNELS', '[]'), true)));
    $one = trim((string)($botState['lockChannel'] ?? ''));
    if ($one !== '' && $one !== '@your_channel' && !in_array($one, $list, true)) array_unshift($list, $one);
    return $list;
}

/* ------------------------------------------------------------------ messages section */

function ov_msg_view()
{
    $rows = [
        [['text' => ov_bv('forward_to_all', '📨 فوارد پیام همگانی'), 'callback_data' => 'forwardToAll'], ['text' => ov_bv('message_to_all', '📨 ارسال پیام همگانی'), 'callback_data' => 'message2All']],
        [['text' => 'برداشتن پین همگانی', 'callback_data' => 'ovUnpinAll'], ['text' => '📌 پین کردن همگانی', 'callback_data' => 'ovPinAll']],
        [['text' => 'لغو همگانی', 'callback_data' => 'ovCancelAll']],
        ov_back('managePanel'),
    ];
    return [ov_mv('messages_section', "قسمت ارسال پیام\n\nبرای ارسال پیام یکی از گزینه ها رو انتخاب کنید:"), ov_kb($rows)];
}

/* ------------------------------------------------------------------ main menu buttons (custom answers) */

function ov_mainbtn_view()
{
    $rows = [];
    foreach (ov_q("SELECT id, type FROM setting WHERE type LIKE '%MAIN_BUTTONS%' ORDER BY id") as $r) {
        $name = str_replace('MAIN_BUTTONS', '', $r['type']);
        $rows[] = [['text' => '❌', 'callback_data' => 'ovMbDel' . $r['id']], ['text' => 'تغییر نام', 'callback_data' => 'ovMbRen' . $r['id']],
                   ['text' => 'ویرایش پاسخ', 'callback_data' => 'ovMbAns' . $r['id']], ['text' => $name, 'callback_data' => 'ovMbShow' . $r['id']]];
    }
    if (!$rows) $rows[] = [['text' => 'دکمه ای یافت نشد ❕', 'callback_data' => 'overalch']];
    $rows[] = [['text' => '➕ افزودن دکمه جدید', 'callback_data' => 'addNewMainButton']];
    $rows[] = ov_back('managePanel');
    return [ov_mv('main_keys_manage', 'مدیریت دکمه های صفحه اصلی') . "\n\nروی نامِ هر دکمه بزنید تا پاسخش را ببینید. «ویرایش پاسخ» متنی را عوض می‌کند که با زدن دکمه نمایش داده می‌شود.", ov_kb($rows)];
}

/* ------------------------------------------------------------------ discounts */

function ov_discount_view()
{
    $rows = [];
    foreach (ov_q("SELECT * FROM discounts ORDER BY id DESC LIMIT 30") as $d) {
        $amt = $d['type'] === 'percent' ? $d['amount'] . '%' : number_format($d['amount']) . ' ت';
        $rows[] = [['text' => '🎁 ' . $d['hash_id'] . ' · ' . $amt, 'callback_data' => 'ovDcV' . $d['id']]];
    }
    if (!$rows) $rows[] = [['text' => 'کد تخفیفی یافت نشد', 'callback_data' => 'overalch']];
    $rows[] = [['text' => 'تخفیف سرور', 'callback_data' => 'ovDcSrv'], ['text' => 'افزودن کد تخفیف', 'callback_data' => 'addDiscountCode']];
    $rows[] = [['text' => 'تخفیف اولین خرید', 'callback_data' => 'ovDcFirst'], ['text' => 'کمپین‌های تخفیف خودکار', 'callback_data' => 'ovDcCamp']];
    $rows[] = [['text' => ov_cfg2('agentDiscountCode', 1) ? '✅ روشن' : '❌ خاموش', 'callback_data' => 'ovDcAg'], ['text' => 'کد تخفیف برای نمایندگان', 'callback_data' => 'ovDcAg']];
    $rows[] = ov_back('managePanel');
    return ["🎁 مدیریت کد های تخفیف ( برای دریافت کد تخفیف روی اسم کد کلیک کنید تا آن را تحویل بگیرید )", ov_kb($rows)];
}
function ov_discount_one($id)
{
    $d = ov_q("SELECT * FROM discounts WHERE id=?", 'i', (int)$id);
    if (!$d) return ov_discount_view();
    $d = $d[0];
    $used = count(array_filter(explode(',', (string)$d['used_by'])));
    $rows = [
        ov_trow('کد تخفیف', $d['hash_id']),
        ov_trow('مقدار تخفیف', $d['type'] === 'percent' ? $d['amount'] . '%' : number_format($d['amount']) . ' تومان'),
        ov_trow('تعداد استفاده باقیمانده', $d['expire_count'] == -1 ? 'نامحدود' : number_format($d['expire_count'])),
        ov_trow('تاریخ ختم', $d['expire_date'] ? jdate('Y/m/d H:i', (int)$d['expire_date']) : 'نامحدود'),
        ov_trow('استفاده هر یوزر', $d['can_use']),
        ov_trow('استفاده شده', number_format($used)),
        [['text' => '❌ حذف کد', 'callback_data' => 'delDiscount' . $d['id']]],
        ov_back('discount_codes'),
    ];
    return ["🎁 کد تخفیف:\n<code>" . htmlspecialchars($d['hash_id']) . "</code>", ov_kb($rows)];
}

/* ------------------------------------------------------------------ bot settings menu */

function ov_botsettings_view()
{
    global $from_id, $admin;
    $rows = [
        [['text' => '🚦 وضعیت دکمه ها', 'callback_data' => 'ovFlags'], ['text' => ov_bv('channels_setting', '📯 تنظیمات کانال'), 'callback_data' => 'ovChan']],
        [['text' => ov_bv('admins_list', '👨‍💼 افزودن و مدیریت ادمین ها'), 'callback_data' => 'adminsList'], ['text' => '⏰ تنظیمات کرونجاب', 'callback_data' => 'ovCron']],
        [['text' => '🛗 تنظیمات زیر مجموعه', 'callback_data' => 'inviteSetting']],
        [['text' => '🔘 ویرایش متن دکمه ها', 'callback_data' => 'ovBtnTxt'], ['text' => '🔘 ویرایش متن استارت', 'callback_data' => 'ovStartTxt']],
        [['text' => 'لوگو پنل وب کاربران', 'callback_data' => 'ovLogo'], ['text' => 'آموزش اتصال', 'callback_data' => 'ovtGuide']],
        [['text' => 'آپلود بک گراند QRCODE', 'callback_data' => 'ovtQr']],
        [['text' => '📲 تنظیمات اکانت خودکار', 'callback_data' => 'ovAutoAcc'], ['text' => '🫱 تنظیمات دیوایس ها', 'callback_data' => 'ovDev']],
        [['text' => '🔌 تنظیمات پروکسی', 'callback_data' => 'ovtProxy']],
        [['text' => 'متن پیام های ربات', 'callback_data' => 'ovJsonM'], ['text' => 'متن دکمه های ربات', 'callback_data' => 'ovJsonB']],
        [['text' => 'تنظیمات اتمام اکانت', 'callback_data' => 'ovEndAcc']],
        ov_webpanel_ok() ? [ov_webpanel_button('🌐 پنل وب'), ['text' => '🔗 آدرس پنل وب', 'callback_data' => 'ovWebAddr']] : [],
        ov_back('managePanel'),
    ];
    if ($from_id != $admin) unset($rows[1][0]);
    $rows = array_values(array_map('array_values', array_filter($rows)));
    return ["قسمت تنظیمات ربات\n\nبرای تنظیم یکی از گزینه ها رو انتخاب کنید", ov_kb($rows)];
}

/* ------------------------------------------------------------------ channels */

const OV_CHAN_FIELDS = [
    'rewardChannel' => 'کانال گزارش درآمد', 'cardGroup' => 'گروه کارت به کارت', 'ticketGroup' => 'گروه تیکت ها', 'healthChannel' => 'کانال سلامت',
    'reportChannel' => 'کانال گزارش ها', 'backupChannel' => 'کانال بک آپ دیتابیس', 'testReportChannel' => 'کانال گزارش اکانت تست', 'endReportChannel' => 'کانال گزارش اتمام اکانت',
];
function ov_chan_get($k)
{
    global $botState;
    if ($k === 'rewardChannel') { $v = trim((string)($botState['rewardChannel'] ?? '')); return $v === '@your_channel' ? '' : $v; }
    return (string)ov_cfg2($k, '');
}
function ov_chan_view()
{
    $rows = [[['text' => '➕ کانال های قفلی ( جهت ثبت کلیک کنید )', 'callback_data' => 'ovChanLock']]];
    foreach (OV_CHAN_FIELDS as $k => $l) {
        $rows[] = ov_trow($l, ov_chan_get($k), 'ovChS_' . $k);
        if ($k === 'healthChannel') $rows[] = ov_trow('ارسال گزارش هر', (int)ov_cfg2('healthHours', 1) . ' ساعت', 'ovChH');
        if ($k === 'backupChannel') $rows[count($rows) - 1][0]['text'] = ov_chan_get($k) !== '' ? ov_chan_get($k) . ' · ' . (ov_cfg2('backupKind', 'bot') === 'bot' ? 'دیتا بیس ربات' : 'ربات + x-ui') : (ov_cfg2('backupKind', 'bot') === 'bot' ? 'دیتا بیس ربات' : 'ربات + x-ui');
    }
    $rows[] = ov_back('admG_cfg');
    return ["مدیریت کانال ها", ov_kb($rows)];
}
function ov_lock_view()
{
    $rows = [];
    foreach (ov_lock_channels() as $i => $c) $rows[] = [['text' => '❌', 'callback_data' => 'ovChLDel' . $i], ['text' => $c, 'callback_data' => 'overalch']];
    if (!$rows) $rows[] = [['text' => 'کانالی ثبت نشده', 'callback_data' => 'overalch']];
    $rows[] = [['text' => '➕ ' . ov_bv('add_new_lock_channel', 'افزودن کانال قفل'), 'callback_data' => 'ovChLAdd']];
    $rows[] = ov_back('ovChan');
    return ["🔒 کانال های قفلی\nکاربر باید عضو همه این کانال‌ها باشد تا بتواند از ربات استفاده کند.", ov_kb($rows)];
}

/* ------------------------------------------------------------------ cron times */

const OV_CRON_FIELDS = [
    'rewaredTime' => ['ارسال گزارش درآمد', 'ساعت', 'core', 3],
    'deleteInactiveHours' => ['حذف کانفیگ غیر فعال', 'ساعت بعد', 'cfg', 700],
    'wheelHours' => ['زمان گردونه شانس', 'ساعت', 'flag', 24],
    'cartToCartAutoAcceptTime' => ['زمان تأیید خودکار', 'دقیقه', 'core', 3],
    'autoAcceptMaxHours' => ['حداکثر عمر رسید تأیید خودکار', 'ساعت اخیر', 'cfg', 12],
    'switchLimitMinutes' => ['محدودیت تغییر لوکیشن', 'دقیقه', 'cfg', 30],
    'shortLinkMinutes' => ['زمان اعتبار لینک کوتاه', 'دقیقه', 'cfg', 10],
    'surveyMinutes' => ['زمان نظرسنجی اکانت تست', 'دقیقه', 'cfg', 10],
    'debtWarnHours' => ['زمان اخطار بدهی', 'ساعت قبل', 'cfg', 24],
    'debtDeleteHours' => ['زمان حذف اکانت بدهکار', 'ساعت بعد', 'cfg', 24],
    'oldInactiveDays' => ['حذف کانفیگ غیرفعال سرور', 'روز قبل', 'cfg', 30],
    'creditMinHours' => ['حداقل ساعت اعتبار خودکار', 'ساعت', 'cfg', 24],
    'creditMaxDays' => ['حداکثر روز اعتبار خودکار', 'روز', 'cfg', 5],
    'warnDays' => ['هشدار اتمام (روز مانده)', 'روز', 'exp', 1],
    'warnGB' => ['هشدار اتمام (حجم مانده)', 'گیگ', 'exp', 1],
    'autoRenewDays' => ['زمان تمدید خودکار', 'روز مانده', 'flag', 1],
    'creditMax' => ['حداکثر بدهی نماینده', 'تومان', 'cfg', 500000],
    'unlimitedGbEq' => ['قیمت حجم نامحدود (معادل گیگ)', 'گیگ', 'cfg', 200],
];
function ov_cron_get($k)
{
    global $botState;
    [, , $src, $def] = OV_CRON_FIELDS[$k];
    if ($src === 'core') return (float)($botState[$k] ?? $def);
    if ($src === 'flag') return ov_flag_num($k);
    if ($src === 'exp') return (float)ov_exp_cfg($k);
    if ($k === 'deleteInactiveHours') { $d = ov_cfg2($k, null); return $d === null ? (float)ov_exp_cfg('deleteDays') * 24 : (float)$d; }
    return (float)ov_cfg2($k, $def);
}
function ov_cron_put($k, $v)
{
    global $botState;
    [, , $src] = OV_CRON_FIELDS[$k];
    if ($src === 'core' || $src === 'flag') { setSettings($k, (string)$v); $botState[$k] = (string)$v; return; }
    if ($src === 'exp') { setSettings('exp_' . $k, (string)$v); $botState['exp_' . $k] = (string)$v; return; }
    ov_cfg2_put($k, $v);
    if ($k === 'deleteInactiveHours') { setSettings('exp_deleteDays', (string)round($v / 24, 3)); $botState['exp_deleteDays'] = (string)round($v / 24, 3); }
}
function ov_cron_view()
{
    $rows = [[['text' => 'عنوان', 'callback_data' => 'overalch'], ['text' => 'عنوان', 'callback_data' => 'overalch']]];
    foreach (OV_CRON_FIELDS as $k => [$l, $unit]) {
        $v = ov_cron_get($k);
        $txt = $k === 'oldInactiveDays' ? 'از ' . ($v >= 30 && fmod($v, 30) == 0 ? ($v / 30) . ' ماه' : $v . ' روز') . ' قبل' : ($v + 0) . ' ' . $unit;
        $rows[] = ov_trow($l, $txt, 'ovCrS_' . $k);
        if ($k === 'warnGB') $rows[] = ov_trow('خبر هشدار اتمام به مالک', ov_exp_cfg('warnOwner') ? '✅ روشن' : '❌ خاموش', 'ovCrWO');
    }
    $rows[] = ov_back('admG_cfg');
    return ['🔰هرکدوم از امکانات رو اگه تو ربات استفاده ای نداره ( خاموش ) کن !', ov_kb($rows)];
}

/* ------------------------------------------------------------------ admins */

function ov_admins2_view()
{
    $rows = [];
    foreach (ov_q("SELECT userid, name FROM users WHERE isAdmin=1 ORDER BY id") as $u)
        $rows[] = [['text' => '❌', 'callback_data' => 'admDelAsk' . $u['userid']], ['text' => $u['userid'], 'callback_data' => 'ovPmV' . $u['userid']], ['text' => trim((string)$u['name']) ?: '—', 'callback_data' => 'ovPmV' . $u['userid']]];
    if (!$rows) $rows[] = [['text' => 'ادمینی ثبت نشده', 'callback_data' => 'overalch']];
    $rows[] = [['text' => '➕ افزودن ادمین', 'callback_data' => 'addNewAdmin']];
    $rows[] = ov_back('admG_cfg');
    return [ov_mv('admin_list', '🙅‍♂️ لیست ادمین ها ( جهت مدیریت پیشرفته روی ادمین مورد نظر کلیک کنید )'), ov_kb($rows)];
}

/* ------------------------------------------------------------------ referral */

function ov_invite_view()
{
    global $botState;
    $amount = (string)ov_setting('INVITE_BANNER_AMOUNT', '0');
    $rows = [
        ov_trow('زیر مجموعه گیری', (($botState['inviteState'] ?? 'on') === 'on') ? 'روشن ✅' : 'خاموش ❌', 'ovInvT'),
        ov_trow('مقدار پورسانت', (float)ov_cfg2('porsantPercent', 0) . '%', 'ovInvP'),
        ov_trow('پاداش زیرمجموعه برای', ov_cfg2('porsantFor', 'each') === 'each' ? 'هر خرید' : 'اولین خرید', 'ovInvF'),
        [['text' => ov_bv('invite_banner', '❗️بنر دعوت'), 'callback_data' => 'inviteBanner']],
        ov_back('admG_cfg'),
    ];
    return [ov_mv('inviting_setting', '✅ تنظیمات بازاریابی'), ov_kb($rows)];
}

/* ------------------------------------------------------------------ menu button texts */

const OV_MENU_TEXT_KEYS = [
    'lucky_spin' => 'گردونه شانس', 'request_agency' => 'درخواست نمایندگی', 'agency_setting' => 'پنل همکاری', 'agent_one_buy' => 'خرید تکی', 'agent_much_buy' => 'خرید انبوه',
    'my_subscriptions' => 'کانفیگ های من', 'buy_subscriptions' => 'خرید کانفیگ', 'ready_plans' => 'کانفیگ آماده', 'test_account' => 'اکانت تست',
    'sharj' => 'شارژ کیف', 'invite_friends' => 'زیرمجموعه گیری', 'my_info' => 'اطلاعات من', 'individual_existence' => 'موجودی اختصاصی', 'shared_existence' => 'موجودی اشتراکی',
    'application_links' => 'آموزش اتصال', 'my_tickets' => 'تیکت ها', 'search_config' => 'جستجوی کانفیگ', 'mini_app' => 'دسترسی سریع (مینی اپ)',
];
function ov_btntxt_view()
{
    global $buttonValues;
    $rows = []; $pair = ['agent_one_buy' => 'agent_much_buy', 'individual_existence' => 'shared_existence'];
    $skip = array_flip(array_values($pair));
    foreach (OV_MENU_TEXT_KEYS as $k => $l) {
        if (isset($skip[$k])) continue;
        $b = fn($kk) => ['text' => OV_MENU_TEXT_KEYS[$kk] . ': ' . trim((string)($buttonValues[$kk] ?? ($kk === 'mini_app' ? 'دسترسی سریع ( مینی اپ )' : ''))), 'callback_data' => 'ovBtE_' . $kk];
        $rows[] = isset($pair[$k]) ? [$b($pair[$k]), $b($k)] : [$b($k)];
    }
    $rows[] = ov_back('admG_cfg');
    return ["مدیریت متن دکمه های ربات", ov_kb($rows)];
}

/* ------------------------------------------------------------------ connection guides & devices */

function ov_guides_view()
{
    $g = array_values(ov_json_setting('CONNECT_GUIDE'));
    $rows = [[['text' => 'حذف', 'callback_data' => 'overalch'], ['text' => 'وضعیت', 'callback_data' => 'overalch'], ['text' => 'عنوان', 'callback_data' => 'overalch']]];
    foreach ($g as $i => $d) $rows[] = [['text' => '❌', 'callback_data' => 'ovtGdel' . $i], ['text' => empty($d['off']) ? '🟢' : '🔴', 'callback_data' => 'ovGdT' . $i], ['text' => $d['name'], 'callback_data' => 'ovtGv' . $i]];
    $rows[] = [['text' => '➕ افزودن جدید', 'callback_data' => 'ovtGadd']];
    $rows[] = ov_back('admG_cfg');
    return ["مدیریت آموزش اتصال", ov_kb($rows)];
}
function ov_devices() { return array_values((array)json_decode((string)ov_setting('DEVICES', '[]'), true)); }
function ov_devices_view()
{
    $rows = [[['text' => 'حذف', 'callback_data' => 'overalch'], ['text' => 'اسم دیوایس', 'callback_data' => 'overalch']]];
    foreach (ov_devices() as $i => $d) $rows[] = [['text' => '❌', 'callback_data' => 'ovDevDel' . $i], ['text' => $d['name'], 'callback_data' => 'ovDevV' . $i]];
    $rows[] = [['text' => 'افزودن دیوایس جدید', 'callback_data' => 'ovDevAdd']];
    $rows[] = ov_back('admG_cfg');
    return ["برای دیدن مشخصات دیوایس روی اسم دیوایس ضربه بزنید", ov_kb($rows)];
}

/* ------------------------------------------------------------------ end of account (support config) & auto account */

function ov_endacc_view()
{
    $c = ov_json_setting('ENDACC');
    $rows = [
        ov_trow('کانفیگ پشتیبان', !empty($c['on']) ? '✅' : '❌', 'ovEaT'),
        ov_trow('حجم', ($c['mb'] ?? 0.1) . ' MB', 'ovEaS_mb'),
        ov_trow('روز', ($c['days'] ?? 1) . ' روز', 'ovEaS_days'),
        ov_trow('پلن', ov_plan_label($c['plan'] ?? 0), 'ovEaP'),
        ov_back('admG_cfg'),
    ];
    return ["تنظیمات اتمام اکانت", ov_kb($rows)];
}
function ov_autoacc_view()
{
    $c = ov_json_setting('AUTOACC');
    $rows = [
        ov_trow('وضعیت', !empty($c['on']) ? 'روشن ✅' : 'خاموش ❌', 'ovAaT'),
        ov_trow('زمان ارسال', 'هر ' . ($c['hours'] ?? 0) . ' ساعت', 'ovAaS_hours'),
        ov_trow('حجم کانفیگ', ($c['mb'] ?? 0) . ' مگابایت', 'ovAaS_mb'),
        ov_trow('مدت کانفیگ', ($c['dur'] ?? 0) . ' ساعت', 'ovAaS_dur'),
        ov_trow('کانال', $c['channel'] ?? '', 'ovAaS_channel'),
        ov_trow('پلن', ov_plan_label($c['plan'] ?? 0), 'ovAaP'),
        ov_back('admG_cfg'),
    ];
    return ["تنظیمات ارسال خودکار اکانت به کانال", ov_kb($rows)];
}
function ov_plan_label($pid)
{
    if (!$pid) return '-';
    $p = ov_q("SELECT p.title, i.title st FROM server_plans p LEFT JOIN server_info i ON i.id=p.server_id WHERE p.id=?", 'i', (int)$pid);
    return $p ? trim($p[0]['st'] . ' ' . $p[0]['title']) : '-';
}
function ov_plan_picker($cbPrefix, $back)
{
    $rows = [];
    foreach (ov_q("SELECT p.id, p.title, i.title st FROM server_plans p LEFT JOIN server_info i ON i.id=p.server_id WHERE p.active=1 ORDER BY p.server_id, p.id LIMIT 60") as $p)
        $rows[] = [['text' => trim($p['st'] . ' · ' . $p['title']), 'callback_data' => $cbPrefix . $p['id']]];
    if (!$rows) $rows[] = [['text' => 'پلنی یافت نشد', 'callback_data' => 'overalch']];
    $rows[] = ov_back($back);
    return ["لطفا یکی از پلن ها را انتخاب کنید 👇", ov_kb($rows)];
}

/* ------------------------------------------------------------------ JSON texts */

function ov_json_texts($kind)
{
    global $mainValues, $buttonValues;
    return $kind === 'M' ? $mainValues : $buttonValues;
}

/* ------------------------------------------------------------------ the handler */

function ov_admin2_handle()
{
    global $from_id, $admin, $userInfo, $message_id, $update, $botState, $buttonValues, $mainValues, $cancelKey, $removeKeyboard, $connection;
    $data = (string)($GLOBALS['data'] ?? '');
    $text = isset($update->callback_query) ? null : ($GLOBALS['text'] ?? null);
    $step = (string)($userInfo['step'] ?? '');
    $cancel = isset($text) && $text === ($buttonValues['cancel'] ?? '');

    // permissions
    if ($data !== '' && ($p = ov_perm_of_callback($data)) !== null && !ov_perm2($p)) { alert('⛔️ به این بخش دسترسی ندارید'); exit; }

    ov_fin_handle();
    $data = (string)($GLOBALS['data'] ?? '');

    /* reports */
    if ($data === 'botReports') { [$t, $k] = ov_report_view(); ov_show($t, $k); exit; }
    if ($data === 'ovBRxU' || $data === 'ovBRxO') { $GLOBALS['data'] = 'ovtExport' . substr($data, -1); return; }
    if ($data === 'ovtSrv') { alert('⏳ در حال دریافت از سرورها…'); [$t, $k] = ov_xui_table(); ov_show($t, $k); exit; }

    /* gift: who gets it */
    if (preg_match('/^giftToServer(\d+)$/', $data, $m)) {
        $sid = (int)$m[1];
        $s = ov_q("SELECT i.title, c.type FROM server_info i JOIN server_config c ON c.id=i.id WHERE i.id=?", 'i', $sid);
        $ok = $s && ($s[0]['type'] === 'marzban' ? (bool)ov_marzban_system($sid) : !empty(getJson($sid)->success));
        if (!$ok) { alert(ov_mv('no_connection_to_server', '❌ اتصال به سرور برقرار نیست'), true); exit; }
        ov_show("✅ اتصال به «" . htmlspecialchars($s[0]['title']) . "» برقرار شد\n🎁 هدیه دادن به چه کاربرانی؟", ov_kb([
            [['text' => '✅ فقط کاربران فعال', 'callback_data' => "ovGiftM{$sid}_active"], ['text' => '👥 همه کاربران', 'callback_data' => "ovGiftM{$sid}_all"]],
            ov_back('giftVolumeAndDay'),
        ]));
        exit;
    }
    if (preg_match('/^ovGiftM(\d+)_(all|active)$/', $data, $m)) {
        $meta = ov_meta($from_id); $meta['giftmode'] = $m[2]; ov_meta_put($from_id, $meta);
        delMessage();
        sendMessage("لطفا مدت زمان هدیه را به روز وارد کنید\nبرای اضافه نشدن زمان 0 را وارد کنید", $cancelKey);
        setUser('giftServerDay' . $m[1]);
        exit;
    }

    /* servers */
    if ($data === 'ovNewServer') {
        ov_show("نوع پنل سرور جدید را انتخاب کنید:", ov_kb([[['text' => 'SmileXray', 'callback_data' => 'addNewOverPanel'], ['text' => 'مرزبان', 'callback_data' => 'addNewMarzbanPanel'], ['text' => 'پاسارگاد', 'callback_data' => 'addNewPasarguardPanel']], [['text' => '3x-ui / x-ui', 'callback_data' => 'addNewServer']], ov_back('serversSetting')]));
        exit;
    }
    if (preg_match('/^ovSx_(agent_only|customer_only|renew)_(\d+)$/', $data, $m)) {
        $x = ov_server_extra($m[2]);
        $cur = $m[1] === 'renew' ? ($x['renew'] ?? 1) : ($x[$m[1]] ?? 0);
        $x[$m[1]] = $cur ? 0 : 1;
        if ($m[1] === 'agent_only' && $x[$m[1]]) $x['customer_only'] = 0;
        if ($m[1] === 'customer_only' && $x[$m[1]]) $x['agent_only'] = 0;
        ov_server_extra_put($m[2], $x);
        editKeys(getServerConfigKeys($m[2], 0));
        exit;
    }
    if (preg_match('/^ovSx(Tok|Sub)(\d+)$/', $data, $m)) {
        setUser('ovSx' . $m[1] . $m[2]); delMessage();
        sendMessage($m[1] === 'Tok' ? "🔑 توکن API پنل را بفرستید (از تنظیمات پنل 3x-ui ← API Token).\nبرای حذف 0 بفرستید." : "🌐 آدرس Subscription پنل را بفرستید (مثل sub.example.com:2096).\nبرای حذف 0 بفرستید.", $cancelKey);
        exit;
    }
    if (preg_match('/^ovSx(Tok|Sub)(\d+)$/', $step, $m) && !$cancel && isset($text)) {
        $v = trim($text); $x = ov_server_extra($m[2]);
        if ($v === '0') $v = '';
        elseif ($m[1] === 'Tok' && !preg_match('/^[A-Za-z0-9._\-]{16,600}$/', $v)) { sendMessage('⚠️ توکن درست نیست.'); exit; }
        elseif ($m[1] === 'Sub' && !preg_match('~^(https?://)?[A-Za-z0-9.\-]+(:\d+)?(/\S*)?$~', $v)) { sendMessage('⚠️ آدرس درست نیست.'); exit; }
        $x[$m[1] === 'Tok' ? 'token' : 'sub'] = $v; ov_server_extra_put($m[2], $x);
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        sendMessage("☑️ مدیریت سرور ها:", getServerConfigKeys($m[2], 0));
        exit;
    }
    if (preg_match('/^ovSbkDl(\d+)$/', $data, $m)) {
        alert('⏳ در حال دریافت بک آپ…');
        [$code, $body] = xui_call((int)$m[1], 'GET', '/server/getDb');
        if ($code !== 200 || strlen((string)$body) < 100 || substr((string)$body, 0, 15) !== 'SQLite format 3') { sendMessage(ov_mv('problem_occured_in_download_backup', 'مشکلی در دانلود فایل پیش آمده است')); exit; }
        $f = OVERAL_DATA . '/xui-' . (int)$m[1] . '.db'; file_put_contents($f, $body);
        ov_send_file($from_id, $f, "📤 بک آپ پنل — " . jdate('Y/m/d H:i'), 'x-ui-' . jdate('Y-m-d') . '.db');
        @unlink($f);
        exit;
    }
    if (preg_match('/^ovSbkUp(\d+)$/', $data, $m)) {
        setUser('ovSbkUp' . $m[1]); delMessage();
        sendMessage(ov_mv('send_backup_file', 'لطفا فایل بک آپ را بفرستید') . "\n⚠️ دیتابیس فعلی پنل با این فایل جایگزین می‌شود.", $cancelKey);
        exit;
    }
    if (preg_match('/^ovSbkUp(\d+)$/', $step, $m) && !$cancel && isset($update->message)) {
        $doc = $update->message->document ?? null;
        if (!$doc) { sendMessage(ov_mv('not_supported_backup_file', 'فایل وارد پشتیبانی نمی شود')); exit; }
        global $botToken;
        $f = bot('getFile', ['file_id' => $doc->file_id]);
        $raw = !empty($f->ok) ? (string)@file_get_contents(OVERAL_TG . "/file/bot{$botToken}/" . $f->result->file_path) : '';
        if (substr($raw, 0, 15) !== 'SQLite format 3') { sendMessage(ov_mv('not_supported_backup_file', 'فایل وارد پشتیبانی نمی شود، لطفا فایل بک آپ پنل را بفرستید')); exit; }
        $tmp = OVERAL_DATA . '/up-' . (int)$m[1] . '.db'; file_put_contents($tmp, $raw);
        $r = ov_xui_upload_db((int)$m[1], $tmp);
        @unlink($tmp);
        setUser();
        sendMessage($r === true ? ov_mv('backup_uploaded', 'بک آپ با موفقیت آپلود شد') : str_replace('PROBLEM', (string)$r, ov_mv('problem_occured_in_upload_backup', 'مشکلی در آپلود بک آپ رخ داده است: PROBLEM')), $removeKeyboard);
        exit;
    }
    if ($data === 'ovNewPlan') {
        ov_show("نوع پلن جدید را انتخاب کنید:", ov_kb([
            [['text' => 'پلن اختصاصی و اشتراکی', 'callback_data' => 'addNewPlan']],
            [['text' => 'پلن مرزبان', 'callback_data' => 'addNewMarzbanPlan'], ['text' => 'پلن رهگذر', 'callback_data' => 'addNewRahgozarPlan']],
            ov_back('backplan'),
        ]));
        exit;
    }

    /* messages */
    if ($data === 'admG_msg') { setUser(); [$t, $k] = ov_msg_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovTg(\d+)_(all|agents|nobuy30|noconf|left|expired|srv\d+)$/', $data, $m)) {
        $row = ov_q("SELECT * FROM send_list WHERE id=?", 'i', (int)$m[1]);
        if (!$row) { alert('این پیام دیگر در صف نیست'); exit; }
        $meta = ov_send_meta($m[1]); $meta['t'] = $m[2]; ov_send_meta_put($m[1], $meta);
        $n = (int)ov_count("SELECT COUNT(*) FROM users WHERE " . ov_target_where($m[2]));
        $meta['pm'] = (int)$message_id; $meta['n'] = $n; ov_send_meta_put($m[1], $meta);   // v56: this message shows the progress
        ov_q("UPDATE send_list SET state=1 WHERE id=?", 'i', (int)$m[1]);
        editText($message_id, "📤 <b>ارسال شروع شد…</b>\n👥 گیرنده‌ها: " . ov_target_label($m[2]) . ($m[2] === 'left' ? '' : ' (' . number_format($n) . ' نفر)') . (!empty($meta['pin']) ? "\n📌 بعد از ارسال پین می‌شود" : '') . "\n\nپیشرفت ارسال همین‌جا نشان داده می‌شود.",
            json_encode(['inline_keyboard' => [[['text' => '⏸ مکث', 'callback_data' => 'ovBcP' . (int)$m[1]], ['text' => '⏹ توقف', 'callback_data' => 'ovBcS' . (int)$m[1]]]]]), 'HTML');
        ov_bcast_kick();
        exit;
    }
    // v56: pause / continue / stop from the live progress message
    if (preg_match('/^ovBc(P|R|S|SDo)(\d+)$/', $data, $m)) {
        $id = (int)$m[2]; $row = ov_q("SELECT * FROM send_list WHERE id=?", 'i', $id)[0] ?? null;
        if (!$row) { alert('این ارسال تمام شده یا لغو شده است', true); exit; }
        $meta = ov_send_meta($id); $fa = fn($x) => number_format((int)$x);
        if ($m[1] === 'P') { ov_q("UPDATE send_list SET state=2 WHERE id=?", 'i', $id); alert('⏸ ارسال متوقف موقت شد'); 
            editText($message_id, "⏸ <b>ارسال متوقف موقت شد</b>\n👥 " . $fa($meta['done'] ?? $row['offset']) . " از " . $fa($meta['n'] ?? 0) . " نفر فرستاده شده.", json_encode(['inline_keyboard' => [[['text' => '▶️ ادامه', 'callback_data' => 'ovBcR' . $id], ['text' => '⏹ توقف', 'callback_data' => 'ovBcS' . $id]]]]), 'HTML'); exit; }
        if ($m[1] === 'R') { ov_q("UPDATE send_list SET state=1 WHERE id=?", 'i', $id); alert('▶️ ادامه ارسال'); ov_bcast_kick(); exit; }
        if ($m[1] === 'S') { editKeys(json_encode(['inline_keyboard' => [[['text' => '✅ بله، متوقف شود', 'callback_data' => 'ovBcSDo' . $id], ['text' => '↩️ نه، ادامه', 'callback_data' => 'ovBcR' . $id]]]])); exit; }
        ov_q("DELETE FROM send_list WHERE id=?", 'i', $id);
        editText($message_id, "⏹ <b>ارسال متوقف شد</b>\n👥 تا این لحظه برای " . $fa($meta['done'] ?? $row['offset']) . " نفر از " . $fa($meta['n'] ?? 0) . " نفر فرستاده شد.\n✅ رسید: " . $fa($meta['ok'] ?? 0), null, 'HTML');
        exit;
    }
    if ($data === 'ovPinAll') {
        if (ov_q("SELECT id FROM send_list WHERE state=1")) { alert('یک ارسال همگانی در صف است؛ صبر کنید یا لغو کنید', true); exit; }
        setUser('ovPinAll'); delMessage();
        sendMessage(ov_mv('forward_your_message', 'لطفا پیام مورد نظر خود را به ربات فروارد کنید'), $cancelKey);
        exit;
    }
    if ($step === 'ovPinAll' && !$cancel && isset($update->message)) {
        $msg = $update->message;
        ov_q("INSERT INTO send_list (type, message_id, chat_id) VALUES ('copyall', ?, ?)", 'ii', (int)$msg->message_id, (int)$msg->chat->id);
        $id = (int)ov_q("SELECT MAX(id) m FROM send_list")[0]['m'];
        ov_send_meta_put($id, ['pin' => 1]);
        setUser();
        sendMessage(ov_mv('send_to_all_saved', '⏳ مرسی از پیامت ...'), $removeKeyboard);
        sendMessage("لطفا یکی از سرور های زیر را انتخاب کنید", ov_target_keys($id, false));
        exit;
    }
    if ($data === 'ovUnpinAll') {
        ov_q("INSERT INTO send_list (type, text, state) VALUES ('unpinall', '', 1)");
        alert('برداشتن پین همگانی در صف قرار گرفت', true);
        exit;
    }
    if ($data === 'ovCancelAll') {
        if (!ov_q("SELECT id FROM send_list WHERE state=1")) { alert('هیچ ارسال همگانی در حال انجام نیست', true); exit; }
        ov_show("آیا از لغو پیام همگانی مطمئن هستی ؟", ov_kb([[['text' => '❌ نخیر', 'callback_data' => 'admG_msg'], ['text' => '✅ آره', 'callback_data' => 'ovCancelAllDo']]]));
        exit;
    }
    if ($data === 'ovCancelAllDo') {
        $r = ov_q("SELECT * FROM send_list WHERE state=1");
        foreach ($r as $x) ov_q("DELETE FROM send_list WHERE id=?", 'i', (int)$x['id']);
        $sent = array_sum(array_map(fn($x) => (int)$x['offset'], $r));
        ov_show(ov_mv('send_to_all_canceled', 'ارسال پیام همگانی لغو شد') . ($r ? "\nتا این لحظه برای " . number_format($sent) . " نفر ارسال شده بود." : ''), ov_kb([ov_back('admG_msg')]));
        exit;
    }

    /* main menu custom buttons */
    if ($data === 'mainMenuButtons') { setUser(); [$t, $k] = ov_mainbtn_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovMb(Show|Del|DelDo|Ans|Ren)(\d+)$/', $data, $m)) {
        $r = ov_q("SELECT * FROM setting WHERE id=? AND type LIKE '%MAIN_BUTTONS%'", 'i', (int)$m[2]);
        if (!$r) { alert('پیدا نشد'); exit; }
        $name = str_replace('MAIN_BUTTONS', '', $r[0]['type']);
        if ($m[1] === 'Show') { alert(mb_substr($name . ":\n" . $r[0]['value'], 0, 190), true); exit; }
        if ($m[1] === 'Del') { ov_show("دکمه «" . htmlspecialchars($name) . "» حذف شود؟", ov_kb([[['text' => '❌ نخیر', 'callback_data' => 'mainMenuButtons'], ['text' => '✅ آره', 'callback_data' => 'ovMbDelDo' . $m[2]]]])); exit; }
        if ($m[1] === 'DelDo') { ov_q("DELETE FROM setting WHERE id=?", 'i', (int)$m[2]); alert(ov_mv('deleted_successfully', 'با موفقیت حذف شد')); [$t, $k] = ov_mainbtn_view(); ov_show($t, $k); exit; }
        setUser('ovMb' . $m[1] . $m[2]); delMessage();
        sendMessage($m[1] === 'Ans' ? ov_mv('send_button_answer', 'لطفا پاسخ دکمه را وارد کنید') . "\n\nپاسخ فعلی:\n" . $r[0]['value'] : ov_mv('send_button_name', 'لطفا اسم دکمه را وارد کنید'), $cancelKey);
        exit;
    }
    if (preg_match('/^ovMb(Ans|Ren)(\d+)$/', $step, $m) && !$cancel && isset($text)) {
        $v = trim($text);
        if ($v === '') { sendMessage(ov_mv('send_only_text', 'لطفا فقط متن بفرستید')); exit; }
        if ($m[1] === 'Ans') ov_q("UPDATE setting SET value=? WHERE id=?", 'si', $v, (int)$m[2]);
        else {
            if (ov_q("SELECT 1 x FROM setting WHERE type=?", 's', 'MAIN_BUTTONS' . $v)) { sendMessage('⚠️ دکمه‌ای با این اسم هست.'); exit; }
            ov_q("UPDATE setting SET type=? WHERE id=?", 'si', 'MAIN_BUTTONS' . mb_substr($v, 0, 60), (int)$m[2]);
        }
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_mainbtn_view(); sendMessage($t, $k);
        exit;
    }

    /* discounts */
    if ($data === 'discount_codes') { setUser(); [$t, $k] = ov_discount_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovDcV(\d+)$/', $data, $m)) { [$t, $k] = ov_discount_one($m[1]); ov_show($t, $k); exit; }
    if ($data === 'ovDcAg') { ov_cfg2_put('agentDiscountCode', ov_cfg2('agentDiscountCode', 1) ? 0 : 1); [$t, $k] = ov_discount_view(); ov_show($t, $k); exit; }
    if ($data === 'ovDcFirst' || $data === 'ovDcSrv' || preg_match('/^ovDcSrv(\d+)$/', $data, $m)) {
        if ($data === 'ovDcSrv') {
            $sd = ov_json_setting('SERVER_DISCOUNT'); $rows = [];
            foreach (ov_q("SELECT id, title, flag FROM server_info ORDER BY id") as $s) $rows[] = ov_trow(trim($s['flag'] . ' ' . $s['title']), (float)($sd[$s['id']] ?? 0) . '%', 'ovDcSrv' . $s['id']);
            $rows[] = ov_back('discount_codes');
            ov_show("تخفیف سرور\nهمه پلن‌های هر سرور با این درصد تخفیف فروخته می‌شوند (0 = بدون تخفیف).", ov_kb($rows));
            exit;
        }
        setUser($data === 'ovDcFirst' ? 'ovDcFirst' : 'ovDcSrvS' . $m[1]); delMessage();
        sendMessage($data === 'ovDcFirst' ? "درصد تخفیف اولین خرید را بفرستید (0 = خاموش).\nفعلی: " . (float)ov_cfg2('firstBuyPercent', 0) . "%\nکاربر جدید یک کد تخفیف شخصی با این درصد می‌گیرد." : "درصد تخفیف این سرور را بفرستید (0 = بدون تخفیف):", $cancelKey);
        exit;
    }
    if (($step === 'ovDcFirst' || preg_match('/^ovDcSrvS(\d+)$/', $step, $m)) && !$cancel && isset($text)) {
        $v = ov_en_num($text);
        if (!is_numeric($v) || $v < 0 || $v > 100) { sendMessage('⚠️ عددی بین 0 تا 100 بفرستید.'); exit; }
        if ($step === 'ovDcFirst') ov_cfg2_put('firstBuyPercent', (float)$v);
        else { $sd = ov_json_setting('SERVER_DISCOUNT'); $sd[$m[1]] = (float)$v; ov_setting_put('SERVER_DISCOUNT', json_encode($sd)); }
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_discount_view(); sendMessage($t, $k);
        exit;
    }
    if ($data === 'ovDcCamp') {
        $c = ov_json_setting('CAMPAIGN');
        $on = !empty($c['percent']) && ($c['end'] ?? 0) > time();
        ov_show("کمپین‌های تخفیف خودکار\nدر این بازه همه خریدها خودکار تخفیف می‌گیرند.\n\nوضعیت: " . ($on ? "🟢 {$c['percent']}% تا " . jdate('Y/m/d H:i', (int)$c['end']) : '⚪️ کمپین فعالی نیست'),
            ov_kb(array_merge([[['text' => '➕ کمپین جدید', 'callback_data' => 'ovDcCampNew']]], $on ? [[['text' => '⏹ پایان کمپین', 'callback_data' => 'ovDcCampEnd']]] : [], [ov_back('discount_codes')])));
        exit;
    }
    if ($data === 'ovDcCampEnd') { ov_setting_put('CAMPAIGN', '{}'); alert('کمپین تمام شد'); [$t, $k] = ov_discount_view(); ov_show($t, $k); exit; }
    if ($data === 'ovDcCampNew') { setUser('ovDcCamp'); delMessage(); sendMessage("درصد تخفیف و مدت کمپین را این‌طور بفرستید:\n<code>20-3</code>\n(۲۰ درصد تخفیف به مدت ۳ روز)", $cancelKey, 'HTML'); exit; }
    if ($step === 'ovDcCamp' && !$cancel && isset($text)) {
        if (!preg_match('/^(\d{1,2}(?:\.\d+)?)\s*-\s*(\d{1,3})$/', ov_en_num($text), $mm) || $mm[1] <= 0) { sendMessage('⚠️ به شکل 20-3 بفرستید.'); exit; }
        ov_setting_put('CAMPAIGN', json_encode(['percent' => (float)$mm[1], 'start' => time(), 'end' => time() + (int)$mm[2] * 86400]));
        setUser(); sendMessage("✅ کمپین {$mm[1]}% تا " . jdate('Y/m/d H:i', time() + (int)$mm[2] * 86400) . " فعال شد.", $removeKeyboard);
        [$t, $k] = ov_discount_view(); sendMessage($t, $k);
        exit;
    }

    /* bot settings menu */
    if ($data === 'admG_cfg') { setUser(); [$t, $k] = ov_botsettings_view(); ov_show($t, $k); exit; }

    /* channels */
    if ($data === 'ovChan') { setUser(); [$t, $k] = ov_chan_view(); ov_show($t, $k); exit; }
    if ($data === 'ovChanLock') { setUser(); [$t, $k] = ov_lock_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovChLDel(\d+)$/', $data, $m)) {
        $list = ov_lock_channels(); $del = $list[(int)$m[1]] ?? null;
        if ($del !== null) {
            if ($del === trim((string)($botState['lockChannel'] ?? ''))) { setSettings('lockChannel', ''); $botState['lockChannel'] = ''; }
            ov_setting_put('LOCK_CHANNELS', json_encode(array_values(array_diff(array_values((array)json_decode((string)ov_setting('LOCK_CHANNELS', '[]'), true)), [$del]))));
        }
        [$t, $k] = ov_lock_view(); ov_show($t, $k); exit;
    }
    if ($data === 'ovChLAdd' || preg_match('/^ovChS_(\w+)$/', $data, $m)) {
        setUser($data === 'ovChLAdd' ? 'ovChLAdd' : 'ovChS_' . $m[1]); delMessage();
        sendMessage(ov_mv('make_robot_admin_channel', "لطفا ربات رو در کانال ادمین کن و آیدی عددی یا نام کاربری کانال رو بفرست\nبرای حذف متن /empty رو بفرستید"), $cancelKey);
        exit;
    }
    if (($step === 'ovChLAdd' || preg_match('/^ovChS_(\w+)$/', $step, $m)) && !$cancel && isset($text)) {
        $v = trim($text);
        if ($v !== '/empty') {
            if (!preg_match('/^(@[A-Za-z0-9_]{4,}|-100\d{5,}|-\d{5,})$/', $v)) { sendMessage(ov_mv('not_correct_text', 'متن وارد شده معتبر نمی باشد')); exit; }
            $me = bot('getMe'); $cm = bot('getChatMember', ['chat_id' => $v, 'user_id' => $me->result->id ?? 0]);
            if (!in_array($cm->result->status ?? '', ['administrator', 'creator'], true)) { sendMessage(ov_mv('the_bot_in_not_admin', '😡|ربات هنوز ادمین کانال نیست')); exit; }
        }
        if ($step === 'ovChLAdd') {
            if ($v === '/empty') { setUser(); [$t, $k] = ov_lock_view(); sendMessage($t, $k); exit; }
            $list = array_values((array)json_decode((string)ov_setting('LOCK_CHANNELS', '[]'), true));
            if (in_array($v, ov_lock_channels(), true)) { sendMessage(ov_mv('channel_already_exist', 'این کانال از قبل ثبت است')); exit; }
            $list[] = $v; ov_setting_put('LOCK_CHANNELS', json_encode($list));
            setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
            [$t, $k] = ov_lock_view(); sendMessage($t, $k);
            exit;
        }
        $f = $m[1]; $v = $v === '/empty' ? '' : $v;
        if ($f === 'rewardChannel') { setSettings('rewardChannel', $v); $botState['rewardChannel'] = $v; }
        elseif (isset(OV_CHAN_FIELDS[$f])) ov_cfg2_put($f, $v);
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_chan_view(); sendMessage($t, $k);
        exit;
    }
    if ($data === 'ovChH') {
        $opts = [1, 2, 3, 6, 12, 24]; $cur = (int)ov_cfg2('healthHours', 1); $i = array_search($cur, $opts);
        ov_cfg2_put('healthHours', $opts[($i === false ? 0 : $i + 1) % count($opts)]);
        [$t, $k] = ov_chan_view(); ov_show($t, $k); exit;
    }

    /* cron times */
    if ($data === 'ovCron') { setUser(); [$t, $k] = ov_cron_view(); ov_show($t, $k); exit; }
    if ($data === 'ovCrWO') { $v = ov_exp_cfg('warnOwner') ? '0' : '1'; setSettings('exp_warnOwner', $v); $botState['exp_warnOwner'] = $v; [$t, $k] = ov_cron_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovCrS_(\w+)$/', $data, $m) && isset(OV_CRON_FIELDS[$m[1]])) {
        setUser('ovCrS_' . $m[1]); delMessage();
        [$l, $u] = OV_CRON_FIELDS[$m[1]];
        sendMessage("لطفا مقدار «{$l}» را وارد کنید ({$u}):\nمقدار فعلی: " . (ov_cron_get($m[1]) + 0), $cancelKey);
        exit;
    }
    if (preg_match('/^ovCrS_(\w+)$/', $step, $m) && isset(OV_CRON_FIELDS[$m[1]]) && !$cancel && isset($text)) {
        $v = ov_en_num($text);
        if (!is_numeric($v) || $v < 0 || $v > 100000) { sendMessage(ov_mv('incorrect_number', 'مقدار وارد شده معتبر نیست')); exit; }
        ov_cron_put($m[1], $v + 0);
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_cron_view(); sendMessage($t, $k);
        exit;
    }

    /* admins & permissions */
    if ($data === 'adminsList') { setUser(); [$t, $k] = ov_admins2_view(); ov_show($t, $k); exit; }
    if (preg_match('/^(?:ovPmV|admView)(\d+)$/', $data, $m)) { [$t, $k] = ov_perms2_view($m[1]); ov_show($t, $k); exit; }
    if (preg_match('/^ovPm(\d+)_(\w+)$/', $data, $m) && isset(ov_perm_flat()[$m[2]])) {
        if ($from_id != $admin) { alert('فقط مالک ربات دسترسی‌ها را تغییر می‌دهد'); exit; }
        ov_setting_put('ADMIN_PERMS', json_encode(ov_perm_toggle(ov_json_setting('ADMIN_PERMS'), $m[1], $m[2])));
        [$t, $k] = ov_perms2_view($m[1]); ov_show($t, $k); exit;
    }
    if (preg_match('/^ovPmG(\d+)_(\w+)_([01])$/', $data, $m)) {
        if ($from_id != $admin) { alert('فقط مالک ربات دسترسی‌ها را تغییر می‌دهد'); exit; }
        ov_setting_put('ADMIN_PERMS', json_encode(ov_perm_toggle(ov_json_setting('ADMIN_PERMS'), $m[1], null, $m[2], $m[3] === '1')));
        [$t, $k] = ov_perms2_view($m[1]); ov_show($t, $k); exit;
    }

    /* referral */
    if ($data === 'inviteSetting') { setUser(); [$t, $k] = ov_invite_view(); ov_show($t, $k); exit; }
    if ($data === 'ovInvT') { $v = (($botState['inviteState'] ?? 'on') === 'on') ? 'off' : 'on'; setSettings('inviteState', $v); $botState['inviteState'] = $v; [$t, $k] = ov_invite_view(); ov_show($t, $k); exit; }
    if ($data === 'ovInvF') { ov_cfg2_put('porsantFor', ov_cfg2('porsantFor', 'each') === 'each' ? 'first' : 'each'); [$t, $k] = ov_invite_view(); ov_show($t, $k); exit; }
    if ($data === 'ovInvP') { setUser('ovInvP'); delMessage(); sendMessage(ov_mv('send_porsant_amount', 'لطفا مبلغ پورسانت رو به درصد وارد کن'), $cancelKey); exit; }
    if ($step === 'ovInvP' && !$cancel && isset($text)) {
        $v = ov_en_num($text);
        if (!is_numeric($v) || $v < 0 || $v > 100) { sendMessage('⚠️ عددی بین 0 تا 100 بفرستید.'); exit; }
        ov_cfg2_put('porsantPercent', $v + 0);
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_invite_view(); sendMessage($t, $k);
        exit;
    }

    /* start text & welcome */
    if ($data === 'ovStartTxt') {
        setUser();
        ov_show("متن استارت فعلی:\n" . ovWelcomeHtml(), ov_kb([[['text' => '✏️ ویرایش', 'callback_data' => 'ovStartE']], [['text' => '🖼 پیام خوش‌آمد (اولین استارت)', 'callback_data' => 'ovWelcome']], ov_back('admG_cfg')]));
        exit;
    }
    if ($data === 'ovStartE') { setUser('ovStartE'); delMessage(); sendMessage("متن جدید استارت را بفرستید:", $cancelKey); exit; }
    if ($step === 'ovStartE' && !$cancel && isset($text)) {
        $d = json_decode((string)ov_setting('START_MSG', '{}'), true) ?: [];
        $d['text'] = ov_entities_html($text, $update->message->entities ?? []);
        ov_setting_put('START_MSG', json_encode($d, JSON_UNESCAPED_UNICODE));
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        exit;
    }
    if ($data === 'ovWelcome') {
        $w = json_decode((string)ov_setting('WELCOME_MSG', '{}'), true) ?: [];
        ov_show("🖼 پیام خوش‌آمد (اولین استارت)\nفقط بار اول که کاربر ربات را استارت می‌کند فرستاده می‌شود.\n\nوضعیت: " . (!empty($w['text']) || !empty($w['photo']) ? '🟢 تنظیم شده' : '⚪️ تنظیم نشده'),
            ov_kb([[['text' => 'حذف', 'callback_data' => 'ovWelcomeDel'], ['text' => 'ویرایش', 'callback_data' => 'ovWelcomeE']], ov_back('ovStartTxt')]));
        exit;
    }
    if ($data === 'ovWelcomeDel') { ov_setting_put('WELCOME_MSG', '{}'); alert(ov_mv('deleted_successfully', 'با موفقیت حذف شد')); exit; }
    if ($data === 'ovWelcomeE') { setUser('ovWelcomeE'); delMessage(); sendMessage("متن یا عکس (با کپشن) پیام خوش‌آمد را بفرستید:", $cancelKey); exit; }
    if ($step === 'ovWelcomeE' && !$cancel && isset($update->message)) {
        $msg = $update->message; $w = [];
        if (!empty($msg->photo)) { $w['photo'] = end($msg->photo)->file_id; $w['text'] = ov_entities_html($msg->caption ?? '', $msg->caption_entities ?? []); }
        elseif (isset($msg->text)) $w['text'] = ov_entities_html($msg->text, $msg->entities ?? []);
        else { sendMessage('⚠️ فقط متن یا عکس.'); exit; }
        ov_setting_put('WELCOME_MSG', json_encode($w, JSON_UNESCAPED_UNICODE));
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        exit;
    }

    /* menu button texts */
    if ($data === 'ovBtnTxt') { setUser(); [$t, $k] = ov_btntxt_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovBtE_(\w+)$/', $data, $m) && isset(OV_MENU_TEXT_KEYS[$m[1]])) { setUser('ovBtE_' . $m[1]); delMessage(); sendMessage("متن جدید دکمه «" . OV_MENU_TEXT_KEYS[$m[1]] . "» را بفرستید:", $cancelKey); exit; }
    if (preg_match('/^ovBtE_(\w+)$/', $step, $m) && isset(OV_MENU_TEXT_KEYS[$m[1]]) && !$cancel && isset($text)) {
        ov_text_override('buttons', $m[1], mb_substr(trim($text), 0, 60));
        $buttonValues[$m[1]] = mb_substr(trim($text), 0, 60);
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_btntxt_view(); sendMessage($t, $k);
        exit;
    }

    /* connection guides */
    if ($data === 'ovtGuide') { setUser(); [$t, $k] = ov_guides_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovGdT(\d+)$/', $data, $m)) {
        $g = array_values(ov_json_setting('CONNECT_GUIDE'));
        if (isset($g[$m[1]])) { $g[$m[1]]['off'] = empty($g[$m[1]]['off']) ? 1 : 0; ov_setting_put('CONNECT_GUIDE', json_encode($g, JSON_UNESCAPED_UNICODE)); }
        [$t, $k] = ov_guides_view(); ov_show($t, $k); exit;
    }

    /* devices */
    if ($data === 'ovDev') { setUser(); [$t, $k] = ov_devices_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovDevV(\d+)$/', $data, $m)) {
        $d = ov_devices()[(int)$m[1]] ?? null; if (!$d) exit;
        ov_show("📱 <b>" . htmlspecialchars($d['name']) . "</b>\n━━━━━━━━━━━━━━\n" . ($d['text'] ?: '—'), ov_kb([[['text' => '✏️ ویرایش متن', 'callback_data' => 'ovDevT' . $m[1]], ['text' => '✏️ تغییر اسم', 'callback_data' => 'ovDevN' . $m[1]]], ov_back('ovDev')]));
        exit;
    }
    if (preg_match('/^ovDevDel(\d+)$/', $data, $m)) { $l = ov_devices(); array_splice($l, (int)$m[1], 1); ov_setting_put('DEVICES', json_encode($l, JSON_UNESCAPED_UNICODE)); [$t, $k] = ov_devices_view(); ov_show($t, $k); exit; }
    if ($data === 'ovDevAdd' || preg_match('/^ovDev(T|N)(\d+)$/', $data, $m)) {
        setUser($data === 'ovDevAdd' ? 'ovDevAdd' : 'ovDev' . $m[1] . $m[2]); delMessage();
        sendMessage(($data === 'ovDevAdd' || $m[1] === 'N') ? "لطفا اسم دیوایس را وارد کنید" : "متن مشخصات این دیوایس را بفرستید (برنامه پیشنهادی، لینک دانلود و آموزش):", $cancelKey);
        exit;
    }
    if (($step === 'ovDevAdd' || preg_match('/^ovDev(T|N)(\d+)$/', $step, $m)) && !$cancel && isset($text)) {
        $l = ov_devices();
        if ($step === 'ovDevAdd') { $l[] = ['name' => mb_substr(trim($text), 0, 40), 'text' => '']; $i = count($l) - 1; ov_setting_put('DEVICES', json_encode($l, JSON_UNESCAPED_UNICODE)); setUser('ovDevT' . $i); sendMessage("متن مشخصات این دیوایس را بفرستید (برنامه پیشنهادی، لینک دانلود و آموزش):"); exit; }
        if (!isset($l[(int)$m[2]])) { setUser(); exit; }
        if ($m[1] === 'N') $l[(int)$m[2]]['name'] = mb_substr(trim($text), 0, 40);
        else $l[(int)$m[2]]['text'] = mb_substr(ov_entities_html($text, $update->message->entities ?? []), 0, 3500);
        ov_setting_put('DEVICES', json_encode($l, JSON_UNESCAPED_UNICODE));
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_devices_view(); sendMessage($t, $k);
        exit;
    }

    /* logo of the users' web pages */
    if ($data === 'ovLogo') {
        setUser('ovLogo'); delMessage();
        $tpl = __DIR__ . '/../assets/brand/logo-template.png';
        $cap = "لطفا لوگوی پنل وب کاربران را با فرمت png (ترجیحاً پس‌زمینه شفاف) و ابعاد فایل نمونه، به صورت فایل بفرستید" . (is_file(OVERAL_DATA . '/logo.png') ? "\n\nبرای برگرداندن لوگوی پیش‌فرض 0 بفرستید." : '');
        if (is_file($tpl)) ov_send_file($from_id, $tpl, $cap, 'template.png'); else sendMessage($cap);
        sendMessage('⏳ منتظر فایل…', $cancelKey);
        exit;
    }
    if ($step === 'ovLogo' && !$cancel && isset($update->message)) {
        if (isset($text) && trim($text) === '0') { @unlink(OVERAL_DATA . '/logo.png'); setUser(); sendMessage('♻️ لوگوی پیش‌فرض برگشت.', $removeKeyboard); exit; }
        $fid = $update->message->document->file_id ?? (!empty($update->message->photo) ? end($update->message->photo)->file_id : null);
        if (!$fid) { sendMessage(ov_mv('send_file_only', 'لطفا فقط فایل ارسال کنید')); exit; }
        global $botToken;
        $f = bot('getFile', ['file_id' => $fid]);
        $raw = !empty($f->ok) ? @file_get_contents(OVERAL_TG . "/file/bot{$botToken}/" . $f->result->file_path) : false;
        $img = $raw ? @imagecreatefromstring($raw) : false;
        if (!$img) { sendMessage('❌ عکس قابل خواندن نیست؛ دوباره بفرستید.'); exit; }
        $w = imagesx($img); $h = imagesy($img); $side = 512; $sc = min($side / $w, $side / $h);
        $dst = imagecreatetruecolor($side, $side); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $img, (int)(($side - $w * $sc) / 2), (int)(($side - $h * $sc) / 2), 0, 0, (int)($w * $sc), (int)($h * $sc), $w, $h);
        imagepng($dst, OVERAL_DATA . '/logo.png');
        setUser(); sendMessage('✅ لوگو ذخیره شد و در صفحه اشتراک و مینی اپ کاربران نمایش داده می‌شود.', $removeKeyboard);
        ov_send_file($from_id, OVERAL_DATA . '/logo.png', 'پیش‌نمایش لوگو', 'logo.png');
        exit;
    }

    /* JSON texts */
    if ($data === 'ovJsonM' || $data === 'ovJsonB') {
        $k = substr($data, -1); $f = OVERAL_DATA . '/texts-' . $k . '.json';
        file_put_contents($f, json_encode(ov_json_texts($k), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        ov_send_file($from_id, $f, 'فایل متن های ربات', $k === 'M' ? 'BotMainValues.json' : 'BotButtonValues.json');
        @unlink($f);
        sendMessage("برای تغییر، فایل را ویرایش کنید و «ویرایش» را بزنید.", ov_kb([[['text' => ov_bv('edit', 'ویرایش'), 'callback_data' => 'ovJsonE' . $k]], ov_back('admG_cfg')]));
        exit;
    }
    if (preg_match('/^ovJsonE(M|B)$/', $data, $m)) { setUser('ovJsonE' . $m[1]); delMessage(); sendMessage("فایل JSON ویرایش‌شده را بفرستید:", $cancelKey); exit; }
    if (preg_match('/^ovJsonE(M|B)$/', $step, $m) && !$cancel && isset($update->message)) {
        $doc = $update->message->document ?? null;
        if (!$doc) { sendMessage(ov_mv('send_file_only', 'لطفا فقط فایل ارسال کنید')); exit; }
        if (($doc->file_size ?? 0) > 1048576) { sendMessage('⚠️ فایل خیلی بزرگ است.'); exit; }
        global $botToken;
        $f = bot('getFile', ['file_id' => $doc->file_id]);
        $raw = !empty($f->ok) ? (string)@file_get_contents(OVERAL_TG . "/file/bot{$botToken}/" . $f->result->file_path) : '';
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $j = json_decode($raw, true);
        if (!is_array($j)) { sendMessage("❌ فایل JSON سالم نیست: " . json_last_error_msg() . "\nچیزی تغییر نکرد."); exit; }
        $base = ov_json_texts($m[1]); $ok = 0; $bad = []; $lost = [];
        foreach ($j as $k => $v) {
            if (!is_string($k) || !is_string($v) || !array_key_exists($k, $base)) { $bad[] = $k; continue; }
            preg_match_all('/\b[A-Z][A-Z0-9_]*-?[A-Z0-9_]*[A-Z0-9]\b/', (string)$base[$k], $ph);
            foreach (array_unique($ph[0]) as $p) if (strlen($p) > 2 && strpos((string)$base[$k], $p) !== false && strpos($v, $p) === false && preg_match('/[A-Z]{3,}/', $p)) $lost[] = "$k: $p";
            if ($v !== $base[$k]) { ov_text_override($m[1] === 'M' ? 'main' : 'buttons', $k, $v); $ok++; }
        }
        setUser();
        sendMessage("✅ " . $ok . " متن تغییر کرد." . ($bad ? "\n⚠️ " . count($bad) . " کلید ناشناخته نادیده گرفته شد." : '') . ($lost ? "\nℹ️ این متغیرها در متن جدید نیستند (مقدار واقعی نمایش داده نمی‌شود):\n" . implode("\n", array_slice($lost, 0, 15)) : ''), $removeKeyboard);
        exit;
    }

    /* end of account (support config) */
    if ($data === 'ovEndAcc') { setUser(); [$t, $k] = ov_endacc_view(); ov_show($t, $k); exit; }
    if ($data === 'ovEaT') { $c = ov_json_setting('ENDACC'); $c['on'] = empty($c['on']) ? 1 : 0; ov_setting_put('ENDACC', json_encode($c)); [$t, $k] = ov_endacc_view(); ov_show($t, $k); exit; }
    if ($data === 'ovEaP') { [$t, $k] = ov_plan_picker('ovEaPs', 'ovEndAcc'); ov_show($t, $k); exit; }
    if (preg_match('/^ovEaPs(\d+)$/', $data, $m)) { $c = ov_json_setting('ENDACC'); $c['plan'] = (int)$m[1]; ov_setting_put('ENDACC', json_encode($c)); [$t, $k] = ov_endacc_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovEaS_(mb|days)$/', $data, $m)) { setUser('ovEaS_' . $m[1]); delMessage(); sendMessage($m[1] === 'mb' ? "حجم کانفیگ پشتیبان را به مگابایت وارد کنید (مثلاً 0.1 یا 50):" : "مدت کانفیگ پشتیبان را به روز وارد کنید:", $cancelKey); exit; }
    if (preg_match('/^ovEaS_(mb|days)$/', $step, $m) && !$cancel && isset($text)) {
        $v = ov_en_num($text); if (!is_numeric($v) || $v <= 0) { sendMessage(ov_mv('incorrect_number', 'مقدار وارد شده معتبر نیست')); exit; }
        $c = ov_json_setting('ENDACC'); $c[$m[1]] = $v + 0; ov_setting_put('ENDACC', json_encode($c));
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_endacc_view(); sendMessage($t, $k);
        exit;
    }

    /* auto account to channel */
    if ($data === 'ovAutoAcc') { setUser(); [$t, $k] = ov_autoacc_view(); ov_show($t, $k); exit; }
    if ($data === 'ovAaT') { $c = ov_json_setting('AUTOACC'); $c['on'] = empty($c['on']) ? 1 : 0; ov_setting_put('AUTOACC', json_encode($c)); [$t, $k] = ov_autoacc_view(); ov_show($t, $k); exit; }
    if ($data === 'ovAaP') { [$t, $k] = ov_plan_picker('ovAaPs', 'ovAutoAcc'); ov_show($t, $k); exit; }
    if (preg_match('/^ovAaPs(\d+)$/', $data, $m)) { $c = ov_json_setting('AUTOACC'); $c['plan'] = (int)$m[1]; ov_setting_put('AUTOACC', json_encode($c)); [$t, $k] = ov_autoacc_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovAaS_(hours|mb|dur|channel)$/', $data, $m)) {
        setUser('ovAaS_' . $m[1]); delMessage();
        sendMessage(['hours' => 'هر چند ساعت یک اکانت در کانال فرستاده شود؟', 'mb' => 'حجم هر اکانت به مگابایت:', 'dur' => 'مدت هر اکانت به ساعت:', 'channel' => ov_mv('make_robot_admin_channel', 'آیدی کانال را بفرستید')][$m[1]], $cancelKey);
        exit;
    }
    if (preg_match('/^ovAaS_(hours|mb|dur|channel)$/', $step, $m) && !$cancel && isset($text)) {
        $v = trim($text); $c = ov_json_setting('AUTOACC');
        if ($m[1] === 'channel') {
            if ($v === '/empty') $v = '';
            elseif (!preg_match('/^(@[A-Za-z0-9_]{4,}|-100\d{5,})$/', $v)) { sendMessage(ov_mv('not_correct_text', 'متن وارد شده معتبر نمی باشد')); exit; }
            else { $me = bot('getMe'); $cm = bot('getChatMember', ['chat_id' => $v, 'user_id' => $me->result->id ?? 0]); if (!in_array($cm->result->status ?? '', ['administrator', 'creator'], true)) { sendMessage(ov_mv('the_bot_in_not_admin', '😡|ربات هنوز ادمین کانال نیست')); exit; } }
            $c['channel'] = $v;
        } else { $v = ov_en_num($v); if (!is_numeric($v) || $v < 0) { sendMessage(ov_mv('incorrect_number', 'مقدار وارد شده معتبر نیست')); exit; } $c[$m[1]] = $v + 0; }
        ov_setting_put('AUTOACC', json_encode($c));
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_autoacc_view(); sendMessage($t, $k);
        exit;
    }

    /* layout mini app link (when the bot is not on https) */
    if ($data === 'ovLayout') { alert('برای باز شدن مینی اپ، آدرس ربات باید https باشد. چیدمان را از پنل وب ← ظاهر دکمه‌ها تغییر دهید.', true); exit; }
}

/** Text overrides (BOT_TEXTS setting: {main:{}, buttons:{}}) */
function ov_text_override($group, $key, $val)
{
    global $mainValues, $buttonValues;
    $t = json_decode((string)ov_setting('BOT_TEXTS', '{}'), true) ?: [];
    $t[$group][$key] = $val;
    ov_setting_put('BOT_TEXTS', json_encode($t, JSON_UNESCAPED_UNICODE));
    if ($group === 'main') $mainValues[$key] = $val; else $buttonValues[$key] = $val;
}

/** Restore an x-ui database (3x-ui: POST /server/importDB). true or error text */
function ov_xui_upload_db($sid, $file)
{
    if (!function_exists('xui_call')) return 'unsupported';
    [$code, $body] = xui_call($sid, 'POST', '/server/importDB', ['db' => new CURLFile($file, 'application/octet-stream', 'x-ui.db')]);
    $j = json_decode((string)$body, true);
    if ($code === 200 && !empty($j['success'])) return true;
    return $j['msg'] ?? ('HTTP ' . $code);
}
