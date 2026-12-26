<?php
/**
 * Overal: presentation helpers for the bot — the admin panel layout with its live summary,
 * grouped bot settings, the main-menu layout chosen in the web panel, and the config card.
 */

const OV_LINE = '━━━━━━━━━━━━━━';

/* ------------------------------------------------------------------ main menu layout */

/** Layout saved from the web panel: ['rows'=>[[cb,cb],[cb]], 'hidden'=>[cb], 'labels'=>[cb=>text]]. */
function ov_menu_layout()
{
    global $connection;
    static $l = null;
    if ($l !== null) return $l;
    $l = [];
    $r = @$connection->query("SELECT `value` FROM `setting` WHERE `type` = 'MENU_LAYOUT' LIMIT 1");
    if ($r && ($row = $r->fetch_assoc())) $l = json_decode($row['value'], true) ?: [];
    return $l;
}

/**
 * Put the available main-menu buttons into the owner's order.
 * $rows: the default rows (each a list of buttons). Buttons the layout does not mention keep
 * their default place after the arranged ones; hidden buttons are left out; labels are replaced.
 */
function ov_arrange_menu(array $rows)
{
    $layout = ov_menu_layout();
    $byCb = [];
    foreach ($rows as $row) foreach ((array)$row as $b) if (!empty($b['callback_data'])) $byCb[$b['callback_data']] = $b;
    $hidden = array_flip((array)($layout['hidden'] ?? []));
    $labels = (array)($layout['labels'] ?? []);
    $fix = function ($b) use ($labels) {
        $cb = $b['callback_data'];
        if (isset($labels[$cb]) && trim($labels[$cb]) !== '') $b['text'] = mb_substr(trim($labels[$cb]), 0, 60);
        return $b;
    };
    $out = []; $used = [];
    foreach ((array)($layout['rows'] ?? []) as $lrow) {
        $line = [];
        foreach ((array)$lrow as $cb) {
            if (!isset($byCb[$cb]) || isset($used[$cb])) continue;
            $used[$cb] = true;
            if (isset($hidden[$cb])) continue;
            $line[] = $fix($byCb[$cb]);
        }
        if ($line) $out[] = $line;
    }
    foreach ($rows as $row) {
        $line = [];
        foreach ((array)$row as $b) {
            $cb = $b['callback_data'] ?? null;
            if ($cb === null || isset($used[$cb])) continue;
            if (isset($hidden[$cb])) continue;
            $line[] = $fix($b);
        }
        if ($line) $out[] = $line;
    }
    return $out;
}

/* ------------------------------------------------------------------ small formatting */

function ov_money($n) { return number_format((float)$n) . ' تومان'; }

/** ▰▰▰▱▱▱ style bar for 0..1. */
function ov_bar($ratio, $len = 10)
{
    $ratio = max(0, min(1, (float)$ratio));
    $on = (int)round($ratio * $len);
    return str_repeat('▰', $on) . str_repeat('▱', $len - $on);
}

function ov_gb($bytes)
{
    $gb = $bytes / 1073741824;
    return ($gb >= 100 ? round($gb) : ($gb >= 10 ? round($gb, 1) : round($gb, 2))) . ' GB';
}

/** "12 روز" / "5 ساعت" / "منقضی شده" */
function ov_left_text($ts)
{
    if (!$ts) return 'نامحدود';
    $s = (int)$ts - time();
    if ($s <= 0) return 'منقضی شده';
    if ($s < 86400) return max(1, (int)floor($s / 3600)) . ' ساعت';
    return (int)floor($s / 86400) . ' روز';
}

/** Status dot for a service. */
function ov_state_dot($active, $expireTs, $ratioLeft = null)
{
    if (!$active || ($expireTs && $expireTs < time())) return '🔴';
    if (($expireTs && $expireTs - time() < 3 * 86400) || ($ratioLeft !== null && $ratioLeft < .15)) return '🟡';
    return '🟢';
}

/**
 * The config card shown above a service's buttons.
 * $c: remark, plan, found, active, buy, expire (timestamps), total, used (bytes; total 0 = unlimited),
 *     links (html), sub (html), extra (lines shown under the title, e.g. for admins).
 */
function ov_config_card(array $c)
{
    $exp = (int)($c['expire'] ?? 0);
    $total = (float)($c['total'] ?? 0);
    $used = max(0, (float)($c['used'] ?? 0));
    $ratioLeft = $total > 0 ? max(0, ($total - $used) / $total) : null;

    if (empty($c['found'])) $state = '⚠️ روی سرور پیدا نشد';
    else {
        $dot = ov_state_dot(!empty($c['active']), $exp, $ratioLeft);
        $state = $dot . ' ' . ($dot === '🔴' ? (!empty($c['active']) ? 'منقضی شده' : 'غیرفعال') : ($dot === '🟡' ? 'رو به اتمام' : 'فعال'));
    }

    $t = "📦 <b>" . htmlspecialchars((string)$c['remark']) . "</b>\n" . OV_LINE . "\n";
    foreach ((array)($c['extra'] ?? []) as $line) $t .= $line . "\n";
    $t .= "🔘 وضعیت: <b>$state</b>\n";
    if (!empty($c['plan'])) $t .= "🗂 پلن: " . htmlspecialchars((string)$c['plan']) . "\n";
    if (!empty($c['buy'])) $t .= "🗓 تاریخ خرید: " . jdate('Y/m/d', (int)$c['buy']) . "\n";
    $t .= "⏳ انقضا: " . ($exp ? jdate('Y/m/d H:i', $exp) . "  (" . ov_left_text($exp) . ")" : 'نامحدود') . "\n";
    if (!empty($c['found'])) {
        if ($total > 0) {
            $t .= "📊 حجم: " . ov_gb($used) . " از " . ov_gb($total) . "\n";
            $t .= "<code>" . ov_bar(1 - $ratioLeft) . "</code>  " . ov_gb(max(0, $total - $used)) . " مانده\n";
        } else {
            $t .= "📊 حجم: نامحدود · مصرف " . ov_gb($used) . "\n";
        }
    }
    $links = trim((string)($c['links'] ?? ''));
    $sub = trim((string)($c['sub'] ?? ''));
    if ($links !== '' || $sub !== '') $t .= OV_LINE . "\n";
    if ($links !== '') $t .= "🔗 <b>لینک اتصال</b> (برای کپی لمس کنید)\n$links\n";
    if ($sub !== '') $t .= ($links !== '' ? "\n" : '') . "🔄 <b>لینک سابسکریپشن</b>\n$sub\n";
    return $t;
}

/* ------------------------------------------------------------------ admin panel */

function ov_count($sql, $types = '', ...$args)
{
    global $connection;
    $st = $connection->prepare($sql);
    if (!$st) return 0;
    if ($types !== '') $st->bind_param($types, ...$args);
    $st->execute();
    $r = $st->get_result();
    $row = $r ? $r->fetch_row() : null;
    $st->close();
    return (float)($row[0] ?? 0);
}

/** Text of the admin home screen with a live summary. */
function ov_admin_home_text()
{
    global $first_name;
    $today = strtotime('today');
    $users = ov_count("SELECT COUNT(*) FROM `users`");
    $newToday = ov_count("SELECT COUNT(*) FROM `users` WHERE CAST(`date` AS UNSIGNED) >= ?", 'i', $today);
    $salesN = ov_count("SELECT COUNT(*) FROM `orders_list` WHERE CAST(`date` AS UNSIGNED) >= ?", 'i', $today);
    $salesSum = ov_count("SELECT COALESCE(SUM(`amount`),0) FROM `orders_list` WHERE CAST(`date` AS UNSIGNED) >= ?", 'i', $today);
    $active = ov_count("SELECT COUNT(*) FROM `orders_list` WHERE `status` = 1 AND `expire_date` > ?", 'i', time());
    $tickets = ov_count("SELECT COUNT(*) FROM `chats` WHERE `state` != 2");
    $receipts = ov_count("SELECT COUNT(*) FROM `pays` WHERE `state` = 'have_sent'");

    $t = "🛠 <b>پنل مدیریت ربات</b>\n"
       . "سلام " . htmlspecialchars((string)$first_name) . "، خلاصه وضعیت ربات در این لحظه:\n"
       . OV_LINE . "\n"
       . "👥 کاربران: <b>" . number_format($users) . "</b>" . ($newToday > 0 ? "  ( امروز +" . number_format($newToday) . " )" : '') . "\n"
       . "🛍 فروش امروز: <b>" . number_format($salesN) . "</b> سفارش · <b>" . ov_money($salesSum) . "</b>\n"
       . "📦 سرویس‌های فعال: <b>" . number_format($active) . "</b>\n"
       . "🎫 تیکت‌های باز: <b>" . number_format($tickets) . "</b>" . ($tickets > 0 ? ' ⚠️' : '') . "\n"
       . "🧾 رسیدهای در انتظار: <b>" . number_format($receipts) . "</b>" . ($receipts > 0 ? ' ⚠️' : '') . "\n"
       . OV_LINE . "\n"
       . "🕐 " . jdate('Y/m/d - H:i') . "\n"
       . "بخش مورد نظر را انتخاب کنید 👇";
    return $t;
}

const OV_ADMIN_GROUPS = [
    'users'  => ['👥 کاربران', 'مدیریت کاربران، کیف پول و دسترسی‌ها'],
    'sell'   => ['🛒 فروش و سرویس‌ها', 'سرورها، دسته‌ها، پلن‌ها و کدهای تخفیف'],
    'msg'    => ['📣 پیام‌ها و تیکت‌ها', 'پاسخ به تیکت‌ها و ارسال پیام همگانی'],
    'agents' => ['🤝 نمایندگان', 'مدیریت نمایندگان، درخواست‌ها و قرعه‌کشی'],
    'tools'  => ['🧰 ابزارها', 'پست کانال، برترین‌ها، آمار سرورها، خروجی و پاک‌سازی'],
    'cfg'    => ['⚙️ تنظیمات', 'تنظیمات ربات، درگاه‌ها، دکمه‌ها و ادمین‌ها'],
];

/* v44: the admin home shows categories; every old button lives in one of them (same callbacks, same permissions) */
const OV_ADMIN_CATS = [
    'shop'   => ['🛍 فروشگاه', 'پلن‌ها، دسته‌ها، تخفیف‌ها و کانفیگ‌های آماده', [
        [['plans', 'مدیریت پلن ها 🗂', 'backplan'], ['cats', 'مدیریت دسته ها 📁', 'categoriesSetting']],
        [['discounts', 'مدیریت تخفیف ها 🎁', 'discount_codes'], ['ready', 'کانفیگ‌های آماده ⚡️', 'ovRA']],
        [['gift', 'هدیه حجم و زمان 🎯', 'giftVolumeAndDay']],
    ]],
    'srv'    => ['🖥 سرورها', 'سرورها، آمار پنل‌ها و ساخت اکانت', [
        [['servers', 'مدیریت و تنظیمات سرورها 🚦', 'serversSetting']],
        [['stats', 'آمار xui 📊', 'ovtSrv'], ['create', 'ایجاد اکانت انبوه ⌨️', 'createMultipleAccounts']],
        [['servers', 'حذف کانفیگ یتیم 🗑', 'ovtOrphan']],
    ]],
    'users'  => ['👥 کاربران', 'مدیریت کاربران، جستجوی کانفیگ و پیام خصوصی', [
        [['userinfo', 'مدیریت کاربر به صورت حرفه ای 🔮', 'userReports']],
        [['userinfo', 'جستجوی کانفیگ کاربر 🔍', 'searchUsersConfig'], ['broadcast', 'پیام خصوصی 📞', 'messageToSpeceficUser']],
        [['testreset', 'ریست کردن اکانت تست ♻️', 'ovtResetAsk']],
    ]],
    'agents' => ['🤝 نمایندگان', 'نمایندگان، درخواست‌های ردشده و قرعه‌کشی', [
        [['agents', 'مدیریت نمایندگان 👨‍💼', 'agentsList']],
        [['agents', 'رد نماینده ❌', 'rejectedAgentList'], ['draw', 'قرعه کشی نماینده گان 🎲', 'ovtDraw']],
    ]],
    'msg'    => ['📣 پیام و پشتیبانی', 'تیکت‌ها، پیام همگانی و پست کانال', [
        [['tickets', 'تیکت ها 📪', 'ticketsList']],
        [['broadcast', 'بخش پیام ها 📏', 'admG_msg'], ['post', 'ساخت پست کانال 📝', 'ovtPost']],
    ]],
    'stats'  => ['📊 آمار و گزارش', 'آمار ربات، برترین‌ها و خروجی', [
        [['stats', 'آمار کلی ربات 📉', 'botReports']],
        [['top', 'برترین ها 🏆', 'ovtTop'], ['export', 'گرفتن خروجی 📤', 'ovtExport']],
    ]],
    'cfg'    => ['⚙️ تنظیمات', 'تنظیمات ربات، دکمه‌ها و چیدمان', [
        [['settings', 'تنظیمات ربات ⚙️', 'admG_cfg']],
        [['buttons', 'مدیریت دکمه ها 🕹', 'mainMenuButtons'], ['buttons', 'چیدمان کلیدهای اصلی 🧩', 'ovLayout']],
    ]],
];
/** v46: the admin home is the single list it was before v44 (the categories above stay for old «ovCat_» buttons). */
const OV_ADMIN_HOME = [
    [['webpanel', 'آدرس پنل وب', 'ovWebAddr']],
    [['webpanel', 'پنل وب', 'overalWebPanel']],
    [['stats', 'آمار کلی ربات 📉', 'botReports'], ['broadcast', 'پیام خصوصی 📞', 'messageToSpeceficUser']],
    [['stats', 'آمار xui 📊', 'ovtSrv']],
    [['userinfo', 'مدیریت کاربر به صورت حرفه ای 🔮', 'userReports']],
    [['create', 'ایجاد اکانت انبوه ⌨️', 'createMultipleAccounts'], ['gift', 'هدیه حجم و زمان 🎯', 'giftVolumeAndDay']],
    [['userinfo', 'جستجوی کانفیگ کاربر 🔍', 'searchUsersConfig']],
    [['servers', 'مدیریت و تنظیمات سرورها 🚦', 'serversSetting']],
    [['cats', 'مدیریت دسته ها 📁', 'categoriesSetting']],
    [['plans', 'مدیریت پلن ها 🗂', 'backplan']],
    [['broadcast', 'بخش پیام ها 📏', 'admG_msg']],
    [['post', 'ساخت پست کانال 📝', 'ovtPost']],
    [['discounts', 'مدیریت تخفیف ها 🎁', 'discount_codes'], ['buttons', 'مدیریت دکمه ها 🕹', 'mainMenuButtons']],
    [['settings', 'تنظیمات ربات ⚙️', 'admG_cfg'], ['payments', 'بخش مالی 💰', 'ovFin']],
    [['tickets', 'تیکت ها 📪', 'ticketsList']],
    [['agents', 'مدیریت نمایندگان 👨‍💼', 'agentsList'], ['agents', 'رد نماینده ❌', 'rejectedAgentList']],
    [['draw', 'قرعه کشی نماینده گان 🎲', 'ovtDraw']],
    [['buttons', 'چیدمان کلیدهای اصلی 🧩', 'ovLayout']],
    [['testreset', 'ریست کردن اکانت تست ♻️', 'ovtResetAsk']],
    [['top', 'برترین ها 🏆', 'ovtTop']],
    [['servers', 'حذف کانفیگ یتیم 🗑', 'ovtOrphan']],
    [['ready', 'کانفیگ‌های آماده ⚡️', 'ovRA'], ['export', 'گرفتن خروجی 📤', 'ovtExport']],
];

/** One admin button, or null when this admin may not see it. */
function ov_admin_btn($perm, $label, $cb)
{
    global $from_id, $admin;
    if ($perm === 'owner' ? $from_id != $admin : ($perm === 'webpanel' ? (!function_exists('ov_webpanel_ok') || !ov_webpanel_ok()) : (function_exists('ov_perm2') && !ov_perm2($perm)))) return null;
    if ($cb === 'overalWebPanel' && function_exists('ov_webpanel_button')) return ov_webpanel_button($label);
    if ($cb === 'ovLayout' && function_exists('ov_layout_url') && strpos(ov_layout_url(), 'https://') === 0) return ['text' => $label, 'web_app' => ['url' => ov_layout_url()]];
    if ($cb === 'ticketsList') { $n = (int)ov_count("SELECT COUNT(*) FROM `chats` WHERE `state` != 2"); if ($n > 0) $label .= " ($n)"; }
    return ['text' => $label, 'callback_data' => $cb];
}
/** Buttons of a category the admin may see (rows). */
function ov_admin_cat_rows($k)
{
    $rows = [];
    foreach (OV_ADMIN_CATS[$k][2] ?? [] as $line) {
        $row = [];
        foreach ($line as [$perm, $label, $cb]) if ($b = ov_admin_btn($perm, $label, $cb)) $row[] = $b;
        if ($row) $rows[] = $row;
    }
    return $rows;
}

function ov_admin_home_keys()
{
    ov_admin_cat_mem('');                 // the home is on screen: «برگشت» from here comes back here
    $rows = [];
    foreach (OV_ADMIN_HOME as $line) {
        $row = [];
        foreach ($line as $it) {
            if (is_array($it)) { if ($b = ov_admin_btn($it[0], $it[1], $it[2])) $row[] = $b; continue; }
            if (!ov_admin_cat_rows($it)) continue;                       // nothing inside for this admin
            $label = OV_ADMIN_CATS[$it][0];
            if ($it === 'msg') { $n = (int)ov_count("SELECT COUNT(*) FROM `chats` WHERE `state` != 2"); if ($n > 0) $label .= " ($n)"; }
            $row[] = ['text' => $label, 'callback_data' => 'ovCat_' . $it];
        }
        if ($row) $rows[] = $row;
    }
    $rows[] = [['text' => 'برگرد به منوی اصلی ↩️', 'callback_data' => 'mainMenu']];
    return json_encode(['inline_keyboard' => $rows]);
}
/** A category page: [text, keyboard] or null. */
function ov_admin_cat($k)
{
    if (!isset(OV_ADMIN_CATS[$k])) return null;
    $rows = ov_admin_cat_rows($k);
    $rows[] = [['text' => '🔙 برگشت به مدیریت', 'callback_data' => 'ovCatHome']];
    [$title, $sub] = OV_ADMIN_CATS[$k];
    return ["<b>$title</b>\n$sub\n" . OV_LINE . "\nیکی از گزینه‌ها را انتخاب کنید 👇", json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE)];
}
/** The category the admin last opened (inner «برگشت» buttons go back there), '' for the home. */
function ov_admin_cat_mem($set = null)
{
    global $from_id;
    $m = ov_meta($from_id);
    if ($set === null) return (isset(OV_ADMIN_CATS[$m['admCat'] ?? '']) && (int)($m['admCatAt'] ?? 0) > time() - 3600) ? $m['admCat'] : '';
    if ($set === '') { if (empty($m['admCat'])) return ''; unset($m['admCat'], $m['admCatAt']); }
    else { $m['admCat'] = $set; $m['admCatAt'] = time(); }
    ov_meta_put($from_id, $m);
    return $set;
}

function ov_admin_group($k)
{
    global $from_id, $admin, $buttonValues;
    $b = function ($key, $cb) use ($buttonValues) { return ['text' => trim($buttonValues[$key] ?? $key), 'callback_data' => $cb]; };
    switch ($k) {
        case 'users':
            $rows = [
                [$b('user_reports', 'userReports'), $b('message_to_user', 'messageToSpeceficUser')],
                [$b('increase_wallet', 'increaseUserWallet'), $b('decrease_wallet', 'decreaseUserWallet')],
                [$b('ban_user', 'banUser'), $b('unban_user', 'unbanUser')],
                [$b('search_admin_config', 'searchUsersConfig'), $b('gift_volume_day', 'giftVolumeAndDay')],
            ];
            break;
        case 'sell':
            $rows = [
                [$b('server_settings', 'serversSetting')],
                [$b('categories_settings', 'categoriesSetting'), $b('plan_settings', 'backplan')],
                [$b('discount_settings', 'discount_codes'), $b('create_account', 'createMultipleAccounts')],
                [['text' => '⚡️ کانفیگ‌های آماده', 'callback_data' => 'ovRA']],
            ];
            break;
        case 'msg':
            $rows = [
                [$b('tickets_list', 'ticketsList')],
                [$b('message_to_all', 'message2All'), $b('forward_to_all', 'forwardToAll')],
                [$b('message_to_user', 'messageToSpeceficUser')],
            ];
            break;
        case 'agents':
            $rows = [
                [$b('agent_list', 'agentsList')],
                [['text' => '🚫 درخواست‌های ردشده', 'callback_data' => 'rejectedAgentList'], ['text' => '🎲 قرعه‌کشی نمایندگان', 'callback_data' => 'ovtDraw']],
            ];
            break;
        case 'tools':
            $rows = [
                [['text' => '📝 ساخت پست کانال', 'callback_data' => 'ovtPost'], ['text' => '🏆 برترین‌ها', 'callback_data' => 'ovtTop']],
                [['text' => '🖥 آمار سرورها', 'callback_data' => 'ovtSrv'], ['text' => '📤 گرفتن خروجی', 'callback_data' => 'ovtExport']],
                [['text' => '♻️ ریست اکانت تست همه', 'callback_data' => 'ovtResetAsk'], ['text' => '🧹 حذف کانفیگ یتیم', 'callback_data' => 'ovtOrphan']],
            ];
            break;
        case 'cfg':
            $rows = [
                [$b('bot_settings', 'botSettings'), $b('gateways_settings', 'gateWays_Channels')],
                [['text' => '🎛 وضعیت دکمه‌ها و قابلیت‌ها', 'callback_data' => 'ovFlags']],
                [$b('main_button_settings', 'mainMenuButtons'), ['text' => '⭐️ استارز تلگرام', 'callback_data' => 'ovtStars']],
                [['text' => '⏳ تنظیمات اتمام سرویس', 'callback_data' => 'ovtExpiry'], ['text' => '🔌 پروکسی تلگرام', 'callback_data' => 'ovtProxy']],
                [['text' => '📱 آموزش اتصال و دیوایس‌ها', 'callback_data' => 'ovtGuide'], ['text' => '🖼 پس‌زمینه QR', 'callback_data' => 'ovtQr']],
            ];
            if ($from_id == $admin) $rows[] = [$b('admins_list', 'adminsList')];
            break;
        default:
            return null;
    }
    $rows[] = [['text' => $buttonValues['back_button'], 'callback_data' => 'managePanel']];
    [$title, $sub] = OV_ADMIN_GROUPS[$k];
    return ["<b>$title</b>\n$sub\n" . OV_LINE . "\nیکی از گزینه‌ها را انتخاب کنید 👇", json_encode(['inline_keyboard' => $rows])];
}

/* ------------------------------------------------------------------ admins list */

function ov_admins_view()
{
    global $connection, $buttonValues;
    $r = $connection->query("SELECT * FROM `users` WHERE `isAdmin` = 1 ORDER BY `id`");
    $rows = []; $lines = [];
    $i = 0;
    while ($r && ($u = $r->fetch_assoc())) {
        $i++;
        $name = trim((string)$u['name']) !== '' ? $u['name'] : 'بدون نام';
        $lines[] = "$i. <b>" . htmlspecialchars($name) . "</b>" . ($u['username'] ? '  @' . htmlspecialchars($u['username']) : '') . "\n     🆔 <code>{$u['userid']}</code>";
        $rows[] = [['text' => "👤 $name", 'callback_data' => 'admView' . $u['userid']]];
    }
    $t = "👮 <b>ادمین‌های ربات</b>\n" . OV_LINE . "\n";
    $t .= $lines ? implode("\n\n", $lines) . "\n" . OV_LINE . "\nبرای مشاهده جزئیات یا حذف، روی نام ادمین بزنید."
                 : "هنوز ادمینی اضافه نکرده‌اید.\nادمین‌ها به همه بخش‌های مدیریت (به‌جز لیست ادمین‌ها و پنل وب) دسترسی دارند.";
    $rows[] = [['text' => '➕ افزودن ادمین جدید', 'callback_data' => 'addNewAdmin']];
    $rows[] = [['text' => $buttonValues['back_button'], 'callback_data' => 'admG_cfg']];
    return [$t, json_encode(['inline_keyboard' => $rows])];
}

function ov_admin_detail($uid, $confirm = false)
{
    global $connection;
    $st = $connection->prepare("SELECT * FROM `users` WHERE `userid` = ? AND `isAdmin` = 1");
    $st->bind_param('s', $uid);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$u) return null;
    $since = is_numeric($u['date']) ? jdate('Y/m/d', (int)$u['date']) : '—';
    $t = "👤 <b>" . htmlspecialchars((string)($u['name'] ?: 'بدون نام')) . "</b>\n" . OV_LINE . "\n"
       . "🆔 آیدی عددی: <code>{$u['userid']}</code>\n"
       . "🔖 یوزرنیم: " . ($u['username'] ? '@' . htmlspecialchars($u['username']) : '—') . "\n"
       . "📅 عضویت در ربات: $since\n"
       . "🛡 نقش: ادمین";
    if ($confirm) {
        $t .= "\n" . OV_LINE . "\n⚠️ <b>این ادمین حذف شود؟</b>\nدسترسی او به پنل مدیریت ربات فوراً قطع می‌شود.";
        $keys = [[['text' => '✅ بله، حذف شود', 'callback_data' => 'delAdmin' . $u['userid']], ['text' => '✖️ انصراف', 'callback_data' => 'admView' . $u['userid']]]];
    } else {
        $keys = [
            [['text' => '💬 ارسال پیام', 'url' => 'tg://user?id=' . $u['userid']], ['text' => '🔐 دسترسی‌ها', 'callback_data' => 'ovtPerms' . $u['userid']]],
            [['text' => '🗑 حذف از ادمین‌ها', 'callback_data' => 'admDelAsk' . $u['userid']]],
            [['text' => '🔙 برگشت به لیست', 'callback_data' => 'adminsList']],
        ];
    }
    return [$t, json_encode(['inline_keyboard' => $keys])];
}

/* ------------------------------------------------------------------ grouped bot settings */

/** Settings pages: key => [title, [ [stateField, label], ... ] ] (stateField toggles via changeBot…). */
const OV_SETTING_GROUPS = [
    'sell'  => ['🛒 فروش و خرید', [
        ['botState', 'وضعیت ربات'], ['sellState', 'فروش'], ['testAccount', 'اکانت تست'], ['plandelkhahState', 'پلن دلخواه'],
        ['sharedExistence', 'نمایش موجودی اشتراکی'], ['individualExistence', 'نمایش موجودی اختصاصی'],
    ]],
    'svc'   => ['📦 سرویس کاربران', [
        ['renewAccountState', 'تمدید سرویس'], ['increaseTimeState', 'افزایش زمان'], ['increaseVolumeState', 'افزایش حجم'],
        ['switchLocationState', 'تغییر لوکیشن'], ['changeProtocolState', 'تغییر پروتکل'], ['searchState', 'مشخصات کانفیگ'],
    ]],
    'links' => ['🔗 لینک و QR', [
        ['configLinkState', 'نمایش لینک کانفیگ'], ['subLinkState', 'لینک ساب و مشخصات وب'], ['renewConfigLinkState', 'دریافت لینک جدید'],
        ['updateConfigLinkState', 'بروزرسانی لینک'], ['qrConfigState', 'QR کانفیگ'], ['qrSubState', 'QR ساب'],
    ]],
    'users' => ['👤 ثبت‌نام و نمایندگی', [
        ['requirePhone', 'تأیید شماره تلفن'], ['requireIranPhone', 'فقط شماره ایران'], ['agencyState', 'نمایندگی'],
    ]],
    'pay'   => ['💳 پرداخت', [
        ['cartToCartAutoAcceptState', 'تأیید خودکار کارت به کارت'],
    ]],
];

/** Which settings page a state field lives on. */
function ov_setting_group_of($field)
{
    foreach (OV_SETTING_GROUPS as $g => [, $items]) foreach ($items as [$f]) if ($f === $field) return $g;
    return null;
}

function ov_on($botState, $f)
{
    // these two are "on" unless switched off
    if ($f === 'configLinkState') return ($botState[$f] ?? '') !== 'off';
    return ($botState[$f] ?? '') === 'on';
}

/** All bot settings on one page: section titles, then [state | name] rows that switch with one tap. */
function ov_settings_home()
{
    global $botState, $buttonValues;
    $on = '✅ روشن'; $off = '❌ خاموش';
    $rows = [];
    $total = 0; $onN = 0;
    foreach (OV_SETTING_GROUPS as $g => [$title, $items]) {
        $rows[] = [['text' => "━━━  $title  ━━━", 'callback_data' => 'overalch']];
        foreach ($items as [$f, $label]) {
            $isOn = ov_on($botState, $f);
            $total++; if ($isOn) $onN++;
            $rows[] = [['text' => $isOn ? $on : $off, 'callback_data' => 'changeBot' . $f], ['text' => $label, 'callback_data' => 'overalch']];
        }
        if ($g === 'users' && ($botState['agencyState'] ?? '') === 'on') {
            $rows[] = [['text' => (($botState['agencyPlanDiscount'] ?? '') === 'on' ? 'روی پلن' : 'روی سرور'), 'callback_data' => 'changeBotagencyPlanDiscount'], ['text' => 'نوع تخفیف نمایندگی', 'callback_data' => 'overalch']];
        }
        if ($g === 'pay' && ($botState['cartToCartAutoAcceptState'] ?? '') === 'on') {
            $type = $botState['cartToCartAutoAcceptType'] ?? '0';
            $rows[] = [['text' => ($type == '0' ? 'نمایندگان' : ($type == '1' ? 'کاربران' : 'همه')), 'callback_data' => 'changeBotcartToCartAutoAcceptType'], ['text' => 'تأیید خودکار برای', 'callback_data' => 'overalch']];
            $rows[] = [['text' => ($botState['cartToCartAutoAcceptTime'] ?? '10') . ' دقیقه', 'callback_data' => 'editcartToCartAutoAcceptTime'], ['text' => 'زمان تأیید خودکار', 'callback_data' => 'overalch']];
        }
    }
    switch ($botState['remark'] ?? '') {
        case 'digits': $remark = 'عدد تصادفی ۵ رقمی'; break;
        case 'manual': $remark = 'انتخاب کاربر'; break;
        default: $remark = 'آیدی + عدد تصادفی';
    }
    $rows[] = [['text' => '━━━  🧩 سایر  ━━━', 'callback_data' => 'overalch']];
    $rows[] = [['text' => $remark, 'callback_data' => 'changeConfigRemarkType'], ['text' => 'نام کانفیگ‌ها', 'callback_data' => 'overalch']];
    $rows[] = [['text' => (($botState['updateConnectionState'] ?? '') === 'robot' ? 'از روی ربات' : 'از روی سایت'), 'callback_data' => 'changeUpdateConfigLinkState'], ['text' => 'روش آپدیت کانفیگ', 'callback_data' => 'overalch']];
    $rows[] = [['text' => 'هر ' . ($botState['rewaredTime'] ?? 0) . ' ساعت', 'callback_data' => 'editRewaredTime'], ['text' => 'گزارش درآمد', 'callback_data' => 'overalch']];
    $rows[] = [['text' => '🎗 بنر بازاریابی و زیرمجموعه‌گیری', 'callback_data' => 'inviteSetting']];
    $rows[] = [['text' => $buttonValues['back_button'], 'callback_data' => 'admG_cfg']];
    $state = ($botState['botState'] ?? '') === 'on' ? '🟢 روشن' : '🔴 خاموش';
    $sell = ($botState['sellState'] ?? '') === 'on' ? '🟢 فعال' : '🔴 بسته';
    $t = "⚙️ <b>تنظیمات ربات</b>\n" . OV_LINE . "\n🤖 ربات: <b>$state</b>   🛍 فروش: <b>$sell</b>\n✅ " . $onN . " از " . $total . " امکان روشن است\n" . OV_LINE . "\nبرای روشن یا خاموش کردن، روی وضعیت کنار هر گزینه بزنید.";
    return [$t, json_encode(['inline_keyboard' => $rows])];
}

function ov_settings_page($g) { return ov_settings_home(); }

/** Settings that are not on/off switches. */
function ov_settings_more()
{
    global $botState;
    switch ($botState['remark'] ?? '') {
        case 'digits': $remark = 'عدد تصادفی ۵ رقمی'; break;
        case 'manual': $remark = 'انتخاب توسط کاربر'; break;
        default: $remark = 'آیدی + عدد تصادفی';
    }
    $upd = ($botState['updateConnectionState'] ?? '') === 'robot' ? 'از روی ربات' : 'از روی سایت';
    $rows = [
        [['text' => '🎗 بنر بازاریابی و زیرمجموعه‌گیری', 'callback_data' => 'inviteSetting']],
        [['text' => '🏷 نام کانفیگ‌ها: ' . $remark, 'callback_data' => 'changeConfigRemarkType']],
        [['text' => '🔄 روش آپدیت کانفیگ: ' . $upd, 'callback_data' => 'changeUpdateConfigLinkState']],
        [['text' => '📈 گزارش درآمد هر ' . ($botState['rewaredTime'] ?? 0) . ' ساعت', 'callback_data' => 'editRewaredTime']],
        [['text' => '🔙 برگشت به تنظیمات', 'callback_data' => 'botSettings']],
    ];
    return ["🧩 <b>سایر تنظیمات</b>\n" . OV_LINE . "\nروی هر گزینه بزنید تا تغییر کند.", json_encode(['inline_keyboard' => $rows])];
}

/* ------------------------------------------------------------------ user profile (admin) */

/** Find a user by numeric id, @username, a forwarded message or a config name. */
function ov_user_find($text, $update = null)
{
    global $connection;
    $fw = $update->message->forward_from->id ?? null;
    if ($fw) return (string)$fw;
    $t = trim(strtr((string)$text, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']));
    if ($t === '') return null;
    if (preg_match('/^\d{4,15}$/', $t)) {
        $st = $connection->prepare("SELECT userid FROM `users` WHERE `userid` = ? LIMIT 1");
        $st->bind_param('s', $t);
    } elseif (preg_match('/^@?([A-Za-z][A-Za-z0-9_]{3,31})$/', $t, $m)) {
        $st = $connection->prepare("SELECT userid FROM `users` WHERE `username` = ? LIMIT 1");
        $u = $m[1];
        $st->bind_param('s', $u);
    } else {
        $st = $connection->prepare("SELECT userid FROM `orders_list` WHERE `remark` = ? OR `uuid` = ? LIMIT 1");
        $st->bind_param('ss', $t, $t);
    }
    $st->execute();
    $r = $st->get_result()->fetch_row();
    $st->close();
    if ($r) return (string)$r[0];
    if (!preg_match('/^[\d@]/', $t)) {          // part of a config name
        $like = '%' . $t . '%';
        $st = $connection->prepare("SELECT userid FROM `orders_list` WHERE `remark` LIKE ? ORDER BY id DESC LIMIT 1");
        $st->bind_param('s', $like);
        $st->execute();
        $r = $st->get_result()->fetch_row();
        $st->close();
        if ($r) return (string)$r[0];
    }
    return null;
}

function ov_user_row($uid)
{
    global $connection;
    $st = $connection->prepare("SELECT * FROM `users` WHERE `userid` = ?");
    $st->bind_param('s', $uid);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    return $u ?: null;
}

/** Profile card + management buttons. */
function ov_user_profile($uid)
{
    global $admin, $buttonValues, $mainValues;
    $u = ov_user_row($uid);
    if (!$u) return null;
    $now = time();
    $name = trim((string)$u['name']) !== '' ? $u['name'] : 'بدون نام';
    $orders = ov_count("SELECT COUNT(*) FROM `orders_list` WHERE `userid` = ?", 's', $uid);
    $paidSum = ov_count("SELECT COALESCE(SUM(`price`),0) FROM `pays` WHERE `user_id` = ? AND `state` IN ('paid','approved','paid_with_wallet')", 's', $uid);
    $active = ov_count("SELECT COUNT(*) FROM `orders_list` WHERE `userid` = ? AND `status` = 1 AND `expire_date` > ?", 'si', $uid, $now);
    $tests = ov_count("SELECT COUNT(*) FROM `orders_list` WHERE `userid` = ? AND `amount` = 0", 's', $uid);
    $invited = ov_count("SELECT COUNT(*) FROM `users` WHERE `refered_by` = ?", 's', $uid);
    $banned = $u['step'] === 'banned';
    $isAgent = (int)$u['is_agent'] === 1;
    $seen = function_exists('ov_last_seen') ? ov_last_seen($uid) : 0;
    $porsant = function_exists('ov_meta') ? (int)(ov_meta($uid)['porsant'] ?? 0) : 0;
    $ref = $u['refered_by'] ? '<code>' . (int)$u['refered_by'] . '</code>' : 'ندارد';
    $tpl = (string)($mainValues['user_details_report'] ?? '');
    $t = strtr($tpl, [
        'ACCOUNT-STATE' => $banned ? '🔴 مسدود' : '🟢 آزاد',
        'FULLNAME' => "<a href='tg://user?id={$u['userid']}'>" . htmlspecialchars($name) . "</a>" . ($u['username'] && trim($u['username']) !== 'ندارد' ? ' (@' . htmlspecialchars(trim($u['username'])) . ')' : ''),
        'USERID' => (string)$u['userid'],
        'JOINED-DATE' => is_numeric($u['date']) ? jdate('Y/m/d H:i', (int)$u['date']) : '—',
        'ACCOUNT-TYPE' => $isAgent ? 'نماینده' : ((int)$u['isAdmin'] === 1 ? 'ادمین' : 'عادی'),
        'INVITED-BY' => $ref,
        'PHONE-NUMBER' => $u['phone'] ? htmlspecialchars($u['phone']) : 'ثبت نشده',
        'TEST-ACCOUNT-LIMIT' => number_format($tests) . ($u['freetrial'] ? ' (استفاده کرده)' : ''),
        'INVITE-COUNTS' => number_format($invited),
        'ACTIVECONFIGS' => number_format($active),
        'WALLET' => ov_money($u['wallet']),
        'LAST-USED-DATE' => $seen ? jdate('Y/m/d H:i', $seen) : '—',
        'TOTAL-BUY-COUNT' => number_format($orders),
        'TOTAL-PAYS-AMOUNT' => ov_money($paidSum),
        'INVITE-PORSANT' => ov_money($porsant),
        'DATE' => jdate('Y/m/d'),
        'TIME' => jdate('H:i:s'),
    ]);
    $isOwner = (string)$uid === (string)$admin;
    $fl = function_exists('ov_user_flags') ? ov_user_flags($uid) : [];
    $bv = function ($k, $d) use ($buttonValues) { return trim((string)($buttonValues[$k] ?? $d)); };
    $k = [
        [['text' => $bv('decrease_wallet', '💸 کاهش موجودی'), 'callback_data' => 'uWm' . $uid], ['text' => $bv('increase_wallet', '💵 افزایش موجودی'), 'callback_data' => 'uWp' . $uid]],
    ];
    if (!$isOwner) {
        $k[] = [['text' => $bv('unban_user', '✅ آزاد کردن کاربر'), 'callback_data' => 'uUnban' . $uid], ['text' => $bv('ban_user', '❌ مسدود کردن کاربر'), 'callback_data' => 'uBanAsk' . $uid]];
        $k[] = [['text' => $bv('remove_agent', 'حذف نماینده'), 'callback_data' => 'uAgOffAsk' . $uid], ['text' => $bv('add_agent', 'افزودن نماینده'), 'callback_data' => 'uAgOn' . $uid]];
    }
    $k[] = [['text' => $bv('user_configs', '🫃 کانفیگ های کاربر 🫃') . ' (' . number_format($orders) . ')', 'callback_data' => 'uS' . $uid . '_1'], ['text' => $bv('verify_user_phone', 'تأیید شماره تماس'), 'callback_data' => 'ovuPhone' . $uid]];
    $k[] = [['text' => $bv('active_all_acounts', 'فعال ساختن همه اکانت ها'), 'callback_data' => 'ovuOn' . $uid], ['text' => $bv('deactive_all_accounts', 'غیر فعال کردن همه اکانت ها'), 'callback_data' => 'ovuOff' . $uid]];
    $k[] = [['text' => !empty($fl['limit']) ? (int)$fl['limit'] . ' سفارش' : 'نامحدود', 'callback_data' => 'ovuLim' . $uid], ['text' => 'سقف خرید روزانه', 'callback_data' => 'ovuLim' . $uid]];
    $k[] = [['text' => $bv('active_cart_visibility', 'فعال سازی شماره کارت') . (empty($fl['card_off']) ? ' ✅' : ''), 'callback_data' => 'ovuCardOn' . $uid],
            ['text' => $bv('deactive_cart_visibility', 'غیر فعال سازی شماره کارت') . (!empty($fl['card_off']) ? ' ✅' : ''), 'callback_data' => 'ovuCardOff' . $uid]];
    $k[] = [['text' => $bv('user_payments_list', 'مشاهده پرداختی های کاربر'), 'callback_data' => 'uPay' . $uid]];
    $x = [['text' => '✉️ ارسال پیام', 'callback_data' => 'sendMessageToUser' . $uid], ['text' => '🎁 ریست اکانت تست', 'callback_data' => 'uTest' . $uid]];
    if (!$isOwner && $GLOBALS['from_id'] == $admin) $x[] = ['text' => ((int)$u['isAdmin'] === 1 ? '🛡 برداشتن ادمین' : '🛡 ادمین کردن'), 'callback_data' => 'ovuAdm' . $uid];
    $k[] = $x;
    $k[] = [['text' => $buttonValues['back_button'], 'callback_data' => 'managePanel']];
    return [$t, json_encode(['inline_keyboard' => $k])];
}

/** Services of a user, 8 per page. */
function ov_user_services($uid, $page = 1)
{
    global $connection;
    $page = max(1, (int)$page);
    $per = 8;
    $total = (int)ov_count("SELECT COUNT(*) FROM `orders_list` WHERE `userid` = ?", 's', $uid);
    $pages = max(1, (int)ceil($total / $per));
    $page = min($page, $pages);
    $off = ($page - 1) * $per;
    $st = $connection->prepare("SELECT o.*, p.title ptitle FROM `orders_list` o LEFT JOIN `server_plans` p ON p.id = o.fileid WHERE o.userid = ? ORDER BY o.id DESC LIMIT ?, ?");
    $st->bind_param('sii', $uid, $off, $per);
    $st->execute();
    $res = $st->get_result();
    $st->close();
    $k = [];
    while ($o = $res->fetch_assoc()) {
        $exp = (int)$o['expire_date'];
        $dot = ov_state_dot((int)$o['status'] === 1, $exp);
        $k[] = [['text' => "$dot {$o['remark']}  ·  " . ov_left_text($exp) . ($o['agent_bought'] ? ' · 🤝' : ''), 'callback_data' => 'userOrderDetails' . $o['id'] . '_0']];
    }
    $nav = [];
    if ($page > 1) $nav[] = ['text' => '◀️ قبلی', 'callback_data' => 'uS' . $uid . '_' . ($page - 1)];
    if ($pages > 1) $nav[] = ['text' => "$page / $pages", 'callback_data' => 'overalch'];
    if ($page < $pages) $nav[] = ['text' => 'بعدی ▶️', 'callback_data' => 'uS' . $uid . '_' . ($page + 1)];
    if ($nav) $k[] = $nav;
    $k[] = [['text' => '🔙 برگشت به پروفایل', 'callback_data' => 'uP' . $uid]];
    $u = ov_user_row($uid);
    $t = "📦 <b>سرویس‌های " . htmlspecialchars((string)($u['name'] ?? $uid)) . "</b>\n" . OV_LINE . "\n"
       . ($total ? "🟢 فعال   🟡 رو به اتمام   🔴 منقضی/غیرفعال\nبرای جزئیات و مدیریت (فعال/غیرفعال، تمدید، حذف و…) روی سرویس بزنید." : "این کاربر هنوز سرویسی ندارد.");
    return [$t, json_encode(['inline_keyboard' => $k])];
}

/** Last payments of a user. */
function ov_user_payments($uid)
{
    global $connection;
    $st = $connection->prepare("SELECT * FROM `pays` WHERE `user_id` = ? ORDER BY id DESC LIMIT 15");
    $st->bind_param('s', $uid);
    $st->execute();
    $res = $st->get_result();
    $st->close();
    $states = ['paid' => '✅', 'approved' => '✅', 'paid_with_wallet' => '👛', 'have_sent' => '🕓', 'pending' => '⏳', 'declined' => '❌'];
    $type = function ($t) {
        if ($t === 'BUY_SUB') return 'خرید';
        if (strpos((string)$t, 'RENEW') === 0) return 'تمدید';
        if ($t === 'INCREASE_WALLET') return 'شارژ کیف پول';
        if (stripos((string)$t, 'DAY') !== false) return 'افزایش زمان';
        if (stripos((string)$t, 'VOLUME') !== false) return 'افزایش حجم';
        return $t ?: 'پرداخت';
    };
    $lines = [];
    while ($p = $res->fetch_assoc()) {
        $lines[] = ($states[$p['state']] ?? '•') . ' <b>' . number_format($p['price']) . '</b> تومان · ' . $type($p['type']) . ' · ' . jdate('Y/m/d H:i', (int)$p['request_date']);
    }
    $u = ov_user_row($uid);
    $t = "🧾 <b>پرداخت‌های " . htmlspecialchars((string)($u['name'] ?? $uid)) . "</b>\n" . OV_LINE . "\n"
       . ($lines ? implode("\n", $lines) . "\n" . OV_LINE . "\n✅ پرداخت‌شده  👛 از کیف پول  🕓 در انتظار بررسی  ⏳ پرداخت‌نشده  ❌ رد شده" : "پرداختی ثبت نشده است.");
    return [$t, json_encode(['inline_keyboard' => [[['text' => '🔙 برگشت به پروفایل', 'callback_data' => 'uP' . $uid]]]])];
}
