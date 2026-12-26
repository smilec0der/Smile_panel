<?php
/**
 * v45: one list of admin permissions for the bot and the owner web panel, grouped like the admin menu.
 * ADMIN_PERMS (tenant setting) = {userid: [keys…, "_v2"]}; no entry = every permission.
 * Lists saved before v45 have no "_v2": the new keys are given to whoever had their parent key.
 */
const OV_PERM_GROUPS = [
    'shop'   => ['🛍 فروشگاه', ['plans' => 'پلن‌ها', 'cats' => 'دسته‌بندی‌ها', 'discounts' => 'کدهای تخفیف', 'ready' => 'کانفیگ‌های آماده', 'gift' => 'هدیه حجم و زمان', 'software' => 'نرم‌افزارها و آموزش اتصال']],
    'srv'    => ['🖥 سرورها', ['servers' => 'سرورها و کانفیگ‌های یتیم', 'create' => 'ایجاد اکانت (تکی و انبوه)']],
    'users'  => ['👥 کاربران', ['userinfo' => 'اطلاعات و جستجوی کاربر', 'orders' => 'سفارش‌ها', 'wallet' => 'افزایش و کاهش موجودی', 'banned' => 'مسدود کردن کاربر', 'testreset' => 'ریست اکانت تست']],
    'agents' => ['🤝 نمایندگان', ['agents' => 'مدیریت نمایندگان', 'draw' => 'قرعه‌کشی نمایندگان']],
    'msg'    => ['📣 پیام و پشتیبانی', ['tickets' => 'تیکت‌ها', 'broadcast' => 'پیام همگانی و خصوصی', 'post' => 'ساخت پست کانال']],
    'stats'  => ['📊 آمار و گزارش', ['stats' => 'آمار ربات و سرورها', 'top' => 'برترین‌ها', 'export' => 'گرفتن خروجی']],
    'money'  => ['💰 مالی', ['payments' => 'پرداخت‌ها و بخش مالی', 'gateways' => 'درگاه‌ها، کارت‌ها و کانال‌ها']],
    'cfg'    => ['⚙️ تنظیمات', ['settings' => 'تنظیمات ربات', 'buttons' => 'دکمه‌ها و چیدمان', 'texts' => 'متن‌ها و پیام خوشامد', 'backup' => 'بکاپ', 'admins' => 'مدیریت ادمین‌ها']],
    'web'    => ['🌐 پنل وب', ['webpanel' => 'ورود به پنل وب', 'app' => 'اپلیکیشن اختصاصی']],
];
/** new key => the older key that used to cover it */
const OV_PERM_PARENT = ['ready' => 'plans', 'gift' => 'broadcast', 'software' => 'settings', 'orders' => 'userinfo', 'testreset' => 'settings',
    'draw' => 'agents', 'post' => 'broadcast', 'top' => 'stats', 'export' => 'stats', 'texts' => 'settings', 'backup' => 'settings'];
/** group permissions of v13 */
const OV_PERM_LEGACY = [
    'users' => ['userinfo', 'wallet', 'banned'], 'sell' => ['servers', 'cats', 'plans', 'discounts', 'create'], 'msg' => ['tickets', 'broadcast'],
    'agents' => ['agents'], 'tools' => ['broadcast'], 'reports' => ['stats', 'payments'], 'cfg' => ['settings', 'gateways', 'buttons', 'admins'],
];

/** key => label of every permission */
function ov_perm_flat()
{
    static $f = null;
    if ($f === null) { $f = []; foreach (OV_PERM_GROUPS as [, $items]) $f += $items; }
    return $f;
}
/** The keys an admin has, from the saved ADMIN_PERMS map. */
function ov_perm_resolve(array $all, $uid)
{
    $flat = ov_perm_flat();
    if (!isset($all[(string)$uid])) return array_keys($flat);
    $saved = (array)$all[(string)$uid];
    $out = [];
    foreach ($saved as $k) {
        if (isset($flat[$k])) $out[] = $k;
        elseif (isset(OV_PERM_LEGACY[$k])) $out = array_merge($out, OV_PERM_LEGACY[$k]);
    }
    if (!in_array('_v2', $saved, true)) foreach (OV_PERM_PARENT as $new => $old) if (in_array($old, $out, true)) $out[] = $new;
    return array_values(array_unique($out));
}
/** Writes one admin's keys into the map (every key = no entry). */
function ov_perm_store(array $all, $uid, array $keys)
{
    $flat = ov_perm_flat();
    $keys = array_values(array_unique(array_intersect($keys, array_keys($flat))));
    if (count($keys) === count($flat)) unset($all[(string)$uid]);
    else { $keys[] = '_v2'; $all[(string)$uid] = $keys; }
    return $all;
}
/** Toggles one key, or a whole group ($on true / false). */
function ov_perm_toggle(array $all, $uid, $key = null, $group = null, $on = null)
{
    $cur = ov_perm_resolve($all, $uid);
    if ($group !== null && isset(OV_PERM_GROUPS[$group])) {
        $g = array_keys(OV_PERM_GROUPS[$group][1]);
        $cur = $on ? array_merge($cur, $g) : array_diff($cur, $g);
    } elseif ($key !== null && isset(ov_perm_flat()[$key])) {
        $cur = in_array($key, $cur, true) ? array_diff($cur, [$key]) : array_merge($cur, [$key]);
    }
    return ov_perm_store($all, $uid, $cur);
}

/** Owner web panel: page => permission ('' = everyone who may open the panel). */
const OV_PANEL_PAGE_PERM = [
    'index.php' => '', 'exit.php' => '', 'api.php' => '',
    'users.php' => 'userinfo', 'user.php' => 'userinfo', 'orders.php' => 'orders', 'servers.php' => 'servers', 'agents.php' => 'agents', 'invoices.php' => 'agents',
    'tickets.php' => 'tickets', 'reports.php' => 'stats', 'stats.php' => 'stats', 'finance.php' => 'payments', 'admins.php' => 'admins',
    'category.php' => 'cats', 'plans.php' => 'plans', 'singleplans.php' => 'plans', 'multipleplans.php' => 'plans', 'rahgozar.php' => 'plans',
    'volume.php' => 'plans', 'add-volume.php' => 'plans', 'pays.php' => 'payments', 'gateways.php' => 'gateways', 'discount.php' => 'discounts', 'offers.php' => 'discounts', 'aireceipt.php' => 'gateways',
    'gift.php' => 'gift', 'ready.php' => 'ready', 'software.php' => 'software', 'guide.php' => 'software',
    'broadcast.php' => 'broadcast', 'botsettings.php' => 'settings', 'flags.php' => 'settings', 'texts.php' => 'texts',
    'welcome.php' => 'texts', 'welcome_media.php' => 'texts', 'buttons.php' => 'buttons', 'emoji.php' => 'buttons', 'miniui.php' => 'buttons', 'minitheme.php' => 'buttons',
    'backup.php' => 'backup', 'backupnutif.php' => 'backup', 'settings.php' => 'owner',
    'app.php' => 'app', 'app_brand.php' => 'app', 'app_users.php' => 'app', 'app_content.php' => 'app', 'app_servers.php' => 'app', 'app_build.php' => 'app', 'app_resellers.php' => 'app', 'app_support.php' => 'app',
];
/** api.php actions => permission */
const OV_PANEL_API_PERM = ['gw_status' => 'gateways', 'opay_test' => 'gateways', 'reality_read' => 'servers', 'emoji' => 'buttons'];
