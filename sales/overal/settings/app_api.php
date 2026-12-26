<?php
/**
 * v57: API of the bot's own VPN app (Android / Windows).
 * POST or GET, ?a=action, the device's session token in the X-App-Token header (or &t=).
 * Answers JSON: {"ok":true,...} or {"ok":false,"error":"code","msg":"پیام فارسی"}.
 */
include "../baseInfo.php";
include "../config.php";
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');
if ($connection->connect_error) app_out(false, 'db', 'سرور موقتاً در دسترس نیست.');
$connection->set_charset("utf8mb4");
require_once __DIR__ . '/ov_app.php';

if (!app_allowed()) app_out(false, 'disabled', 'برنامه اختصاصی در اشتراک این مجموعه فعال نیست.');
app_schema();
$cfg = app_cfg();
if (!(int)$cfg['on']) app_out(false, 'off', 'برنامه موقتاً غیرفعال است.');

$in = $_POST ?: (json_decode((string)file_get_contents('php://input'), true) ?: []);
$in = array_merge($_GET, is_array($in) ? $in : []);
$a = (string)($in['a'] ?? '');
$ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
$now = time();

function app_out($ok, $err = '', $msg = '', array $extra = [])
{
    echo json_encode(array_merge(['ok' => (bool)$ok], $ok ? [] : ['error' => $err, 'msg' => $msg], $extra), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function app_in($k, $max = 120) { global $in; return mb_substr(trim((string)($in[$k] ?? '')), 0, $max); }
function app_dev_fields()
{
    return [preg_replace('/[^A-Za-z0-9_\-:.]/', '', app_in('device', 80)), app_in('name', 100), app_in('model', 100),
        in_array(app_in('platform', 10), ['android', 'windows', 'ios', 'macos', 'linux'], true) ? app_in('platform', 10) : 'android', app_in('ver', 20)];
}
/** the device of the session token (null = not logged in) */
function app_session($need = true)
{
    global $in, $now, $ip;
    $tk = (string)($_SERVER['HTTP_X_APP_TOKEN'] ?? $in['t'] ?? '');
    $d = preg_match('/^[a-f0-9]{40}$/', $tk) ? app_q1("SELECT * FROM app_devices WHERE token=?", 's', $tk) : null;
    if (!$d) { if ($need) app_out(false, 'auth', 'دوباره وارد شوید.'); return null; }
    if ($d['status'] === 'banned') app_out(false, 'banned', 'این دستگاه توسط پشتیبانی از حساب خارج شده است.');
    if ($d['status'] === 'pending') app_out(false, 'pending', 'این دستگاه منتظر تأیید دستگاه اصلی یا پشتیبانی است.', ['device' => (int)$d['id']]);
    $acc = null;
    if (!(int)$d['guest']) {
        $acc = app_q1("SELECT * FROM app_accounts WHERE id=?", 'i', (int)$d['account_id']);
        if (!$acc) { app_q("DELETE FROM app_devices WHERE id=?", 'i', (int)$d['id']); app_out(false, 'auth', 'حساب شما حذف شده است.'); }
        if ((int)$acc['status'] !== 1) app_out(false, 'disabled_acc', 'حساب شما غیرفعال شده است. با پشتیبانی تماس بگیرید.');
    }
    if ($now - (int)$d['last_seen'] > 50) {
        app_q("UPDATE app_devices SET last_seen=?, ip=? WHERE id=?", 'isi', $now, $ip, (int)$d['id']);
        app_q("INSERT IGNORE INTO app_online (hour, device) VALUES (?, ?)", 'ii', intdiv($now, 3600), (int)$d['id']);
    }
    return [$d, $acc];
}
function app_new_device($accId, $guest, $status, $isMain)
{
    global $now, $ip;
    [$did, $name, $model, $plat, $ver] = app_dev_fields();
    $tk = bin2hex(random_bytes(20));
    app_q("INSERT INTO app_devices (account_id, device_id, name, model, platform, app_ver, osver, token, is_main, status, guest, ip, created, last_seen) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
        'isssssssisisii', $accId, $did, $name ?: $model, $model, $plat, $ver, mb_substr(app_in('os', 40), 0, 40), $tk, $isMain ? 1 : 0, $status, $guest ? 1 : 0, $ip, $now, $now);
    $id = (int)$GLOBALS['app_insert_id'];
    app_q("INSERT IGNORE INTO app_online (hour, device) VALUES (?, ?)", 'ii', intdiv($now, 3600), $id);
    return [$tk, $id];
}
function app_login_device($acc)
{
    global $cfg;
    [$did] = app_dev_fields();
    if ($did === '') app_out(false, 'device', 'شناسه دستگاه نامعتبر است.');
    if (app_q1("SELECT 1 x FROM app_devices WHERE account_id=? AND device_id=? AND status='banned'", 'is', (int)$acc['id'], $did))
        app_out(false, 'banned', 'این دستگاه توسط پشتیبانی از این حساب خارج شده و دیگر نمی‌تواند وارد شود.');
    // same phone logging in again keeps its place (and whether it is the main one)
    $old = app_q1("SELECT * FROM app_devices WHERE account_id=? AND device_id=? AND status<>'banned'", 'is', (int)$acc['id'], $did);
    if ($old) app_q("DELETE FROM app_devices WHERE id=?", 'i', (int)$old['id']);
    $count = (int)(app_q1("SELECT COUNT(*) n FROM app_devices WHERE account_id=? AND status IN ('ok','pending')", 'i', (int)$acc['id'])['n'] ?? 0);
    $max = app_max_dev($acc);
    if ($count >= $max) {
        $list = app_q("SELECT id, name, model, platform, is_main, last_seen FROM app_devices WHERE account_id=? AND status='ok' ORDER BY is_main DESC, id", 'i', (int)$acc['id']);
        app_out(false, 'full', "ظرفیت این حساب {$max} دستگاه است و پر شده. از دستگاه اصلی یکی از دستگاه‌ها را خارج کنید یا از پشتیبانی بخواهید.", ['devices' => $list]);
    }
    $isMain = $old ? (int)$old['is_main'] : ($count === 0 ? 1 : 0);
    $status = (!$isMain && (int)$cfg['dev_approve']) ? 'pending' : 'ok';
    [$tk, $id] = app_new_device((int)$acc['id'], false, $status, $isMain);
    app_q("UPDATE app_accounts SET last_login=? WHERE id=?", 'ii', time(), (int)$acc['id']);
    if ($status === 'pending') app_out(true, '', '', ['token' => $tk, 'pending' => true, 'msg' => 'دستگاه ثبت شد و منتظر تأیید دستگاه اصلی یا پشتیبانی است.']);
    app_out(true, '', '', ['token' => $tk, 'main' => (bool)$isMain]);
}
function app_guest_hit($kind, $key, $limit)
{
    if ($limit <= 0 || $key === '') return true;
    $day = (int)date('Ymd');
    $r = app_q1("SELECT n FROM app_guest_log WHERE day=? AND kind=? AND k=?", 'iss', $day, $kind, $key);
    if ($r && (int)$r['n'] >= $limit) return false;
    app_q("INSERT INTO app_guest_log (day, kind, k, n) VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE n=n+1", 'iss', $day, $kind, $key);
    return true;
}
function app_branding()
{
    global $cfg;
    $L = app_look($cfg, strtolower($_SERVER['HTTP_X_APP_OS'] ?? '') === 'windows' ? 'windows' : 'android');
    return [
        'name' => app_brand_name(), 'short' => $cfg['short'] !== '' ? $cfg['short'] : mb_substr(app_brand_name(), 0, 1), 'slogan' => $cfg['slogan'], 'logo' => app_logo_url(), 'logo_bg' => (int)$cfg['logo_tidy'] ? app_logo_bg() : '',
        'accent' => $L['accent'], 'accent2' => $L['accent2'], 'theme' => $L['theme'], 'effect' => $L['effect'], 'bg' => $L['bg'], 'glow' => (int)$L['glow'],
        'preset' => $L['preset'], 'base' => APP_PRESETS[$L['preset']][3] ?? '', 'mode' => $L['mode'], 'card' => $L['card'], 'blur' => (int)$L['blur'],
        'button' => $L['button'], 'frame' => $L['frame'], 'loader' => $L['loader'], 'nav' => $cfg['nav'],
        'browser' => (int)$cfg['browser_on'] === 1, 'browser_links' => app_browser_links(), 'browser_block' => app_browser_block($cfg), 'flags' => (string)($cfg['flags'] ?? 'image'),
        'lang' => $cfg['lang'], 'support' => $cfg['support_url'], 'tutorial' => $cfg['tutorial_url'], 'channel' => $cfg['channel_url'],
        'buy' => $cfg['buy_url'] !== '' ? $cfg['buy_url'] : (($GLOBALS['__overalTenant']['bot_username'] ?? '') !== '' ? 'https://t.me/' . $GLOBALS['__overalTenant']['bot_username'] : ''),
        'buy_inside' => (int)$cfg['site_hidden'] === 1, 'notice' => (function_exists('pad_notice') ? pad_notice(app_tid(), app_os()) : '') ?: $cfg['notice'],
        'guest' => (int)$cfg['guest_on'] === 1, 'guest_minutes' => (int)$cfg['guest_minutes'], 'auto_switch' => (int)$cfg['auto_switch'] === 1,
        'min_version' => (int)$cfg['min_version'], 'latest_version' => (int)$cfg['latest_version'], 'download' => app_dl_url(),
        'update_notes' => (string)($cfg['rel_notes'] ?? ''), 'update_force' => (int)($cfg['rel_force'] ?? 0), 'update_files' => app_update_files(),
        'bot' => ($GLOBALS['__overalTenant']['bot_username'] ?? '') !== '' ? 'https://t.me/' . $GLOBALS['__overalTenant']['bot_username'] : '',
    ];
}
function app_servers_list($kind, $rid = 0)
{
    $out = [];
    foreach (app_q("SELECT id, name, country, link, mult, tag FROM app_servers WHERE kind=? AND active=1 AND reseller_id IN (0, ?) ORDER BY reseller_id, sort, id", 'si', $kind, (int)$rid) as $s) {
        $links = preg_split('/\r?\n/', trim((string)$s['link']));
        foreach ($links as $i => $l) if (($l = trim($l)) !== '') $out[] = ['id' => 's' . $s['id'] . '-' . $i, 'name' => $s['name'], 'country' => strtoupper($s['country']), 'link' => $l, 'mult' => (float)$s['mult'], 'tag' => (string)($s['tag'] ?? '')];
    }
    return $out;
}
function app_ads_list()
{
    $now = time(); $out = [];
    foreach (app_q("SELECT id, title, text, image, link, place FROM app_ads WHERE active=1 AND (starts=0 OR starts<=?) AND (ends=0 OR ends>=?) ORDER BY id DESC", 'ii', $now, $now) as $r) {
        $r['image'] = $r['image'] !== '' ? (preg_match('#^https?://#', $r['image']) ? $r['image'] : app_bot_url() . 'settings/app_dl.php?img=' . rawurlencode($r['image'])) : '';
        $out[] = $r;
    }
    return $out;
}

/** v66: shortcuts of the in-app browser, one «title | address» per line in the panel */
function app_browser_links()
{
    global $cfg; $out = [];
    foreach (preg_split('/\r?\n/', (string)$cfg['browser_links']) as $l) {
        $p = array_map('trim', explode('|', $l, 2)); if (count($p) < 2) continue;
        if (!preg_match('#^https?://#i', $p[1])) $p[1] = 'https://' . $p[1];
        if ($p[0] !== '' && filter_var($p[1], FILTER_VALIDATE_URL)) $out[] = ['title' => mb_substr($p[0], 0, 30), 'url' => $p[1]];
    }
    return array_slice($out, 0, 12);
}
/** v66: full-screen ads after connecting — the app checks day, hour, who and how often by itself */
require_once __DIR__ . '/../core/padds.php';
function app_tid() { return (int)($GLOBALS['__overalTenant']['id'] ?? 0); }
function app_os() { return strtolower($_SERVER['HTTP_X_APP_OS'] ?? '') === 'windows' ? 'windows' : 'android'; }
function app_iads_list()
{
    $now = time(); $out = [];
    foreach (app_q("SELECT id, kind, file, url, btn, duration, skip_after, starts, ends, days, h_from, h_to, freq, freq_h, target, reseller_id, os, prio FROM app_iads
                    WHERE active=1 AND file<>'' AND (ends=0 OR ends>?) ORDER BY prio DESC, id DESC LIMIT 20", 'i', $now) as $r) {
        foreach (['id', 'duration', 'skip_after', 'starts', 'ends', 'days', 'h_from', 'h_to', 'freq_h', 'reseller_id', 'prio'] as $k) $r[$k] = (int)$r[$k];
        $r['src'] = app_bot_url() . 'settings/app_dl.php?img=' . rawurlencode($r['file']);
        $out[] = $r;
    }
    return $out;
}

switch ($a) {

case 'beat':    // v66: presence every minute while the app is open — logged-in devices, guests and people using only their own configs
    $conn = (int)app_in('conn', 2) === 1 ? 1 : 0; $srv = mb_substr(app_in('srv', 80), 0, 80);
    $since = $conn ? min($now, max(0, (int)app_in('since', 12))) : 0;
    $osv = mb_substr(app_in('os', 40), 0, 40);
    $sess = app_session(false);
    if ($sess) {
        [$d] = $sess;
        [, $dn, $dm, , $dv] = app_dev_fields();
        // where it is: looked up again only when the IP changes
        [$cc, $city] = ($d['ip'] !== $ip || ($d['cc'] ?? '') === '') ? app_geo($ip) : [$d['cc'], $d['city']];
        app_q("UPDATE app_devices SET last_seen=?, ip=?, connected=?, server=?, since=?, osver=IF(?='', osver, ?), app_ver=IF(?='', app_ver, ?), model=IF(?='', model, ?), cc=?, city=? WHERE id=?",
            'isisissssssssi', $now, $ip, $conn, $srv, $since, $osv, $osv, $dv, $dv, $dm, $dm, $cc, $city, (int)$d['id']);
        app_q("INSERT IGNORE INTO app_online (hour, device) VALUES (?, ?)", 'ii', intdiv($now, 3600), (int)$d['id']);
        app_out(true, '', '', ['ok' => 1]);
    }
    [$did, $name, $model, $plat, $ver] = app_dev_fields();
    if ($did === '') app_out(false, 'device', '');
    $k = substr(hash('sha256', 'ovanon|' . $did), 0, 40);
    $old = app_q1("SELECT ip, cc, city FROM app_anon WHERE did=?", 's', $k);
    [$cc, $city] = (!$old || $old['ip'] !== $ip || $old['cc'] === '') ? app_geo($ip) : [$old['cc'], $old['city']];
    app_q("INSERT INTO app_anon (did, platform, name, model, ver, osver, connected, server, since, ip, cc, city, first, last_seen) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
           ON DUPLICATE KEY UPDATE platform=VALUES(platform), name=VALUES(name), model=VALUES(model), ver=VALUES(ver), osver=VALUES(osver), connected=VALUES(connected), server=VALUES(server),
           since=VALUES(since), ip=VALUES(ip), cc=VALUES(cc), city=VALUES(city), last_seen=VALUES(last_seen)",
        'ssssssisisssii', $k, $plat, mb_substr($name, 0, 100), mb_substr($model, 0, 100), $ver, $osv, $conn, $srv, $since, $ip, $cc, $city, $now, $now);
    app_q("INSERT IGNORE INTO app_online (hour, device) VALUES (?, ?)", 'ii', intdiv($now, 3600), -(int)(crc32($k) & 0x7fffffff));
    app_out(true, '', '', ['ok' => 1]);

case 'renew':      // v66: start the bot's renewal of this account's config (or press one of its buttons)
case 'renew_cb':
    [$d, $acc] = app_session();
    if (!$acc || (int)($acc['reseller_id'] ?? 0)) app_out(false, 'perm', 'تمدید این حساب با نماینده شماست.');
    if (!app_renew_on()) app_out(false, 'renew_off', 'تمدید از داخل برنامه فعال نیست؛ از ربات تمدید کنید.');
    $o = app_q1("SELECT id, userid FROM orders_list WHERE id=?", 'i', (int)$acc['order_id']);
    if (!$o) app_out(false, 'no_service', 'سرویس این حساب حذف شده است.');
    $uid = (string)$o['userid'];
    $meta = ov_meta($uid);
    if ($a === 'renew') $cb = 'renewAccount' . (int)$o['id'];
    else { $cb = app_in('cb', 64); if (!in_array($cb, (array)($meta['appCb'] ?? []), true)) app_out(false, 'stale', 'این گزینه دیگر معتبر نیست؛ دوباره «تمدید» را بزنید.'); }
    if ($a === 'renew') ov_q("UPDATE users SET step='none' WHERE userid=?", 's', $uid);
    $t0 = time();
    $log = app_bot_dispatch($uid, $cb);
    if ($log === null) app_out(false, 'bot', 'ربات پاسخ نداد؛ چند لحظه بعد دوباره امتحان کنید.');
    [$msgs, $cbs] = app_bot_view($log, app_in('ui', 2) === '2');
    $meta = ov_meta($uid); $meta['appCb'] = array_slice(array_values(array_unique($cbs)), 0, 40); ov_meta_put($uid, $meta);
    $p = app_q1("SELECT hash_id, price, type, state FROM pays WHERE user_id=? AND request_date >= ? ORDER BY id DESC LIMIT 1", 'si', $uid, $t0 - 3);
    if ($p && !app_q1("SELECT id FROM app_renew WHERE ref=?", 's', $p['hash_id']))
        app_q("INSERT INTO app_renew (account_id, order_id, amount, status, ref, created) VALUES (?,?,?,?,?,?)", 'iiissi', (int)$acc['id'], (int)$o['id'], (int)$p['price'], 'new', $p['hash_id'], $now);
    app_out(true, '', '', ['messages' => $msgs, 'pay' => $p ? ['hash' => $p['hash_id'], 'price' => (int)$p['price'], 'state' => $p['state'],
        'url' => function_exists('ov_gw_on') && ov_gw_on('overal') ? $botUrl . 'pay/overal.php?hash_id=' . rawurlencode($p['hash_id']) : ''] : null]);

case 'buy_catalog':   // v75: buy a new service inside the app (the bot's own flow and gateways)
    [$d, $acc] = app_session();
    if (!$acc || (int)($acc['reseller_id'] ?? 0)) app_out(false, 'perm', 'خرید از این حساب با نماینده شماست.');
    if (!app_renew_on() || ($botState['sellState'] ?? 'on') !== 'on') app_out(false, 'buy_off', 'خرید از داخل برنامه فعال نیست؛ از ربات خرید کنید.');
    $servers = [];
    foreach (ov_q("SELECT * FROM server_info WHERE active=1 AND state=1 ORDER BY id") as $sv) {
        $plans = [];
        foreach (ov_q("SELECT * FROM server_plans WHERE server_id=? AND active=1 AND price>0 ORDER BY price", 'i', (int)$sv['id']) as $p) {
            $price = (int)$p['price'];
            $final = (int)ov_auto_discount($price, (int)$sv['id'], (int)$p['id']);
            $of = function_exists('ov_offer_for') ? ov_offer_for((int)$p['id']) : null;
            $plans[] = ['id' => (int)$p['id'], 'cat' => (int)$p['catid'], 'title' => (string)$p['title'], 'vol' => (float)$p['volume'], 'days' => (float)$p['days'], 'ip' => (int)$p['limitip'],
                'price' => $final, 'old' => $final < $price ? $price : 0, 'pct' => $final < $price ? (int)round(($price - $final) / $price * 100) : 0,
                'amazing' => $of && $of['kind'] === 'amazing', 'ends' => $of ? (int)$of['ends'] : 0, 'left' => $of && (int)$of['qty'] > 0 ? (int)$of['qty'] - (int)$of['sold'] : -1,
                'full' => (int)$p['inbound_id'] > 0 && (int)$p['acount'] <= 0];
        }
        if ($plans) $servers[] = ['id' => (int)$sv['id'], 'title' => (string)$sv['title'], 'flag' => (string)$sv['flag'], 'full' => (int)$sv['ucount'] <= 0, 'plans' => $plans];
    }
    app_out(true, '', '', ['servers' => $servers, 'now' => $now]);

case 'buy':
    [$d, $acc] = app_session();
    if (!$acc || (int)($acc['reseller_id'] ?? 0)) app_out(false, 'perm', 'خرید از این حساب با نماینده شماست.');
    if (!app_renew_on() || ($botState['sellState'] ?? 'on') !== 'on') app_out(false, 'buy_off', 'خرید از داخل برنامه فعال نیست؛ از ربات خرید کنید.');
    $o = app_q1("SELECT userid FROM orders_list WHERE id=?", 'i', (int)$acc['order_id']);
    if (!$o) app_out(false, 'no_service', 'سرویس این حساب حذف شده است.');
    $pl = app_q1("SELECT id, catid FROM server_plans WHERE id=? AND active=1 AND price>0", 'i', (int)app_in('plan', 10));
    if (!$pl) app_out(false, 'plan', 'این پلن دیگر فروخته نمی‌شود.');
    $uid = (string)$o['userid'];
    ov_q("UPDATE users SET step='none' WHERE userid=?", 's', $uid);
    $t0 = time();
    $log = app_bot_dispatch($uid, 'selectPlan' . (int)$pl['id'] . '_' . (int)$pl['catid'] . '_none');
    if ($log === null) app_out(false, 'bot', 'ربات پاسخ نداد؛ چند لحظه بعد دوباره امتحان کنید.');
    [$msgs, $cbs] = app_bot_view($log, true);
    $meta = ov_meta($uid); $meta['appCb'] = array_slice(array_values(array_unique($cbs)), 0, 40); ov_meta_put($uid, $meta);
    $p = app_q1("SELECT hash_id, price, type, state FROM pays WHERE user_id=? AND request_date >= ? ORDER BY id DESC LIMIT 1", 'si', $uid, $t0 - 3);
    if ($p && !app_q1("SELECT id FROM app_renew WHERE ref=?", 's', $p['hash_id']))
        app_q("INSERT INTO app_renew (account_id, order_id, amount, status, ref, created) VALUES (?,?,?,?,?,?)", 'iiissi', (int)$acc['id'], 0, (int)$p['price'], 'new', $p['hash_id'], $now);
    app_out(true, '', '', ['messages' => $msgs, 'pay' => $p ? ['hash' => $p['hash_id'], 'price' => (int)$p['price'], 'state' => $p['state'],
        'url' => function_exists('ov_gw_on') && ov_gw_on('overal') ? $botUrl . 'pay/overal.php?hash_id=' . rawurlencode($p['hash_id']) : ''] : null]);

case 'receipt':   // v75: card-to-card receipt photo from the app → the bot's own receipt flow (and the AI check)
    [$d, $acc] = app_session();
    $o = $acc ? app_q1("SELECT userid FROM orders_list WHERE id=?", 'i', (int)$acc['order_id']) : null;
    if (!$o) app_out(false, 'no_service', 'سرویس این حساب حذف شده است.');
    $uid = (string)$o['userid'];
    $hash = app_in('hash', 64);
    $u = app_q1("SELECT step FROM users WHERE userid=?", 's', $uid);
    if (!$u || $hash === '' || !preg_match('/WithCartToCart' . preg_quote($hash, '/') . '$/', (string)$u['step'])) app_out(false, 'stale', 'اول روش «کارت به کارت» را انتخاب کنید.');
    $img = base64_decode((string)($in['img'] ?? ''), true);
    if (!$img || strlen($img) > 6 * 1048576 || !@getimagesizefromstring($img)) app_out(false, 'img', 'عکس رسید خوانده نشد؛ یک عکس دیگر انتخاب کنید.');
    if (!app_guest_hit('receipt', $uid, 12)) app_out(false, 'rate', 'چند لحظه بعد دوباره امتحان کنید.');
    // Telegram needs a file id: the photo goes to the owner's chat for a moment, then the bot gets it as the user's message
    $tmp = tempnam(sys_get_temp_dir(), 'rc'); file_put_contents($tmp, $img);
    $r = bot('sendPhoto', ['chat_id' => $admin, 'photo' => new CURLFile($tmp, 'image/jpeg', 'receipt.jpg'), 'disable_notification' => true]);
    @unlink($tmp);
    $fid = is_object($r) && !empty($r->ok) ? (string)(end($r->result->photo)->file_id ?? '') : '';
    if ($fid === '') app_out(false, 'tg', 'ارسال رسید انجام نشد؛ دوباره امتحان کنید.');
    bot('deleteMessage', ['chat_id' => $admin, 'message_id' => (int)$r->result->message_id]);
    $log = app_bot_dispatch($uid, '', $fid);
    $p = app_q1("SELECT state FROM pays WHERE user_id=? AND hash_id=?", 'ss', $uid, $hash);
    app_out(true, '', '', ['sent' => $p && in_array($p['state'], ['have_sent', 'paid', 'approved'], true), 'state' => (string)($p['state'] ?? '')]);

case 'renew_state':
    [$d, $acc] = app_session();
    $o = $acc ? app_q1("SELECT userid FROM orders_list WHERE id=?", 'i', (int)$acc['order_id']) : null;
    $p = $o ? app_q1("SELECT state FROM pays WHERE user_id=? AND hash_id=?", 'ss', (string)$o['userid'], app_in('hash', 64)) : null;
    if (!$p) app_out(false, 'nopay', '');
    $paid = in_array($p['state'], ['paid', 'paid_with_wallet', 'approved'], true);
    if ($paid) app_q("UPDATE app_renew SET status='done', done=? WHERE ref=? AND status<>'done'", 'is', $now, app_in('hash', 64));
    app_out(true, '', '', ['paid' => $paid, 'declined' => $p['state'] === 'declined']);

case 'iad_ev':  // v66: shown / skipped / clicked
    if (preg_match('/^p(\d+)$/', app_in('id', 12), $pm)) {   // v71: an ad of the platform owner
        if (app_guest_hit('pad' . app_in('ev', 8), $ip . ':' . $pm[1], 60)) pad_event((int)$pm[1], app_tid(), app_in('ev', 8));
        app_out(true, '', '', []);
    }
    $col = ['show' => 'shows', 'skip' => 'skips', 'click' => 'clicks'][app_in('ev', 8)] ?? '';
    if ($col !== '' && app_guest_hit('iad' . $col, $ip . ':' . (int)app_in('id', 10), 60)) app_q("UPDATE app_iads SET $col=$col+1 WHERE id=?", 'i', (int)app_in('id', 10));
    app_out(true, '', '', []);

case 'cfg':     // branding and options (no login needed)
    // v71: the platform owner's ads go first and cannot be switched off by the bot owner
    app_out(true, '', '', ['brand' => app_branding(), 'ads' => array_merge(pad_banners(app_tid(), app_os()), app_ads_list()), 'iads' => array_merge(pad_iads(app_tid()), app_iads_list()), 'news_last' => (int)(app_q1("SELECT MAX(id) n FROM app_news WHERE active=1")['n'] ?? 0),
        'server_time' => $now]);

case 'login':
    // v66: forgiving input — Persian digits, stray spaces, and the leading «-» of names made from a config remark
    $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $u = strtolower(preg_replace('/\s+/u', '', str_replace($fa, $en, app_in('user', 64))));
    $p = trim(str_replace($fa, $en, app_in('pass', 64)));
    if (!app_guest_hit('login', $ip, 40)) app_out(false, 'rate', 'تعداد تلاش‌ها زیاد است؛ کمی بعد دوباره امتحان کنید.');
    $acc = null;
    if ($u !== '') foreach (array_unique([$u, '-' . ltrim($u, '-'), ltrim($u, '-')]) as $try) if ($acc = app_q1("SELECT * FROM app_accounts WHERE username=?", 's', $try)) break;
    if (!$acc || !hash_equals((string)$acc['pass'], $p)) app_out(false, 'wrong', 'نام کاربری یا رمز عبور اشتباه است.');
    if ((int)$acc['status'] !== 1) app_out(false, 'disabled_acc', 'این حساب غیرفعال شده است.');
    app_login_device($acc);

case 'code_login':   // 8-letter code / QR shown on a logged-in device
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', app_in('code', 20)));
    if (!app_guest_hit('code', $ip, 30)) app_out(false, 'rate', 'تعداد تلاش‌ها زیاد است.');
    $c = strlen($code) === 8 ? app_q1("SELECT * FROM app_codes WHERE code=?", 's', $code) : null;
    if (!$c || (int)$c['expires'] < $now || (int)$c['used_by']) app_out(false, 'code', 'کد نامعتبر یا منقضی است. یک کد جدید بسازید.');
    $acc = app_q1("SELECT * FROM app_accounts WHERE id=?", 'i', (int)$c['account_id']);
    if (!$acc || (int)$acc['status'] !== 1) app_out(false, 'code', 'این حساب در دسترس نیست.');
    app_q("UPDATE app_codes SET used_by=1 WHERE code=?", 's', $code);
    app_login_device($acc);

case 'guest':
    if (!(int)$cfg['guest_on']) app_out(false, 'guest_off', 'ورود مهمان فعال نیست.');
    [$did] = app_dev_fields();
    if ($did === '') app_out(false, 'device', 'شناسه دستگاه نامعتبر است.');
    if ((int)$cfg['guest_emu'] && (int)app_in('emu', 2)) app_out(false, 'emu', 'ورود مهمان روی شبیه‌ساز ممکن نیست.');
    $old = app_q1("SELECT * FROM app_devices WHERE guest=1 AND device_id=? ORDER BY id DESC LIMIT 1", 's', $did);
    if ($old && (int)$old['guest_until'] > $now) app_out(true, '', '', ['token' => $old['token'], 'until' => (int)$old['guest_until']]);
    $net = preg_match('/^(\d+\.\d+\.\d+)\.\d+$/', $ip, $m) ? $m[1] : $ip;
    if (!app_guest_hit('dev', $did, (int)$cfg['guest_per_day'])) app_out(false, 'guest_used', 'سهم مهمان امروز این دستگاه تمام شده است. برای استفاده نامحدود اشتراک بخرید.');
    if (!app_guest_hit('ip', $ip, (int)$cfg['guest_ip_day']) || !app_guest_hit('net', $net, (int)$cfg['guest_net_day']))
        app_out(false, 'guest_used', 'سهم مهمان امروز این شبکه تمام شده است. برای استفاده نامحدود اشتراک بخرید.');
    [$tk, $id] = app_new_device(0, true, 'ok', false);
    $until = $now + max(1, (int)$cfg['guest_minutes']) * 60;
    app_q("UPDATE app_devices SET guest_until=? WHERE id=?", 'ii', $until, $id);
    app_out(true, '', '', ['token' => $tk, 'until' => $until]);

case 'me':      // account, subscription and servers
    [$d, $acc] = app_session();
    if ((int)$d['guest']) {
        if ((int)$d['guest_until'] < $now) app_out(false, 'guest_end', 'زمان مهمان تمام شد. برای ادامه اشتراک بخرید.');
        app_out(true, '', '', ['guest' => true, 'until' => (int)$d['guest_until'], 'servers' => app_servers_list('free'), 'device' => ['id' => (int)$d['id'], 'main' => false]]);
    }
    $o = app_q1("SELECT * FROM orders_list WHERE id=?", 'i', (int)$acc['order_id']);
    if (!$o) app_out(false, 'no_service', 'سرویس این حساب حذف شده است.');
    $sub = $o['token'] ? app_bot_url() . 'settings/subLink.php?token=' . rawurlencode($o['token']) . '&raw=1' : '';
    $plan = app_q1("SELECT title, volume, days FROM server_plans WHERE id=?", 'i', (int)$o['fileid']);
    // v60: encrypted links only for builds that carry the key (made after it was switched on)
    $useEnc = (int)$cfg['enc'] === 1 && ($_SERVER['HTTP_X_APP_ENC'] ?? '') === '1';   // the build carries the key
    // v58: users of a reseller see the reseller's own name, logo and links
    $rb = null;
    if ((int)($acc['reseller_id'] ?? 0) && ($rs = app_reseller((int)$acc['reseller_id']))) {
        $b = app_r_brand($rs);
        $rb = array_filter(['name' => $b['name'] ?? '', 'logo' => !empty($b['logo']) ? app_bot_url() . 'settings/app_dl.php?img=' . rawurlencode($b['logo']) : '',
            'support' => $b['support'] ?? '', 'buy' => $b['buy'] ?? '', 'tutorial' => $b['tutorial'] ?? '', 'channel' => $b['channel'] ?? '', 'code' => (string)($rs['code'] ?: $rs['id'])], fn($v) => $v !== '');
    }
    app_out(true, '', '', [
        'brand' => $rb,
        'guest' => false,
        'account' => ['user' => $acc['username'], 'remark' => $o['remark'], 'plan' => $plan['title'] ?? '', 'expire' => (int)$o['expire_date'], 'max_dev' => app_max_dev($acc), 'service' => (int)$o['id'], 'rid' => (int)($acc['reseller_id'] ?? 0)],
        'renew' => app_renew_on() && !(int)($acc['reseller_id'] ?? 0),
        'sub' => $useEnc ? '' : $sub, 'enc' => $useEnc, 'chat' => (int)$cfg['chat_on'] === 1,
        'unread' => (int)(app_q1("SELECT COUNT(*) n FROM app_chat WHERE account_id=? AND admin=1 AND seen=0", 'i', (int)$acc['id'])['n'] ?? 0),
        'servers' => app_servers_list('paid', (int)($acc['reseller_id'] ?? 0)),
        'device' => ['id' => (int)$d['id'], 'main' => (bool)(int)$d['is_main']],
    ]);

case 'configs':     // v60: the subscription, encrypted with this build's key (links never travel in clear text)
    [$d, $acc] = app_session();
    if (!$acc) app_out(false, 'perm', '');
    $o = app_q1("SELECT * FROM orders_list WHERE id=?", 'i', (int)$acc['order_id']);
    if (!$o || !$o['token']) app_out(false, 'no_service', 'سرویس این حساب حذف شده است.');
    $info = []; $body = '';
    $ch = curl_init(app_bot_url() . 'settings/subLink.php?token=' . rawurlencode($o['token']) . '&raw=1');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => ['User-Agent: OveralApp'], CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$info) {
        if (stripos($h, 'subscription-userinfo:') === 0) foreach (explode(';', substr($h, 22)) as $p) { $kv = explode('=', trim($p)); if (count($kv) === 2) $info[trim($kv[0])] = (int)$kv[1]; }
        return strlen($h);
    }]);
    $body = (string)curl_exec($ch); curl_close($ch);
    app_out(true, '', '', ['data' => app_encrypt(json_encode(['body' => $body, 'info' => $info], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))]);

case 'chat':        // v60: in-app support — messages after ?since=
    [$d, $acc] = app_session();
    if (!$acc || !(int)$cfg['chat_on']) app_out(false, 'perm', 'پشتیبانی آنلاین فعال نیست.');
    $rows = app_q("SELECT id, admin, text, created FROM app_chat WHERE account_id=? AND id>? ORDER BY id LIMIT 200", 'ii', (int)$acc['id'], (int)app_in('since', 12));
    app_q("UPDATE app_chat SET seen=1 WHERE account_id=? AND admin=1 AND seen=0", 'i', (int)$acc['id']);
    app_out(true, '', '', ['messages' => $rows, 'canned' => []]);

case 'chat_send':
    [$d, $acc] = app_session();
    if (!$acc || !(int)$cfg['chat_on']) app_out(false, 'perm', 'پشتیبانی آنلاین فعال نیست.');
    $text = trim(mb_substr((string)($in['text'] ?? ''), 0, 2000));
    if ($text === '') app_out(false, 'empty', '');
    if (!app_guest_hit('chat', (string)$acc['id'], 60)) app_out(false, 'rate', 'پیام‌های زیادی فرستادید؛ کمی صبر کنید.');
    app_q("INSERT INTO app_chat (account_id, admin, text, created) VALUES (?,0,?,?)", 'isi', (int)$acc['id'], $text, $now);
    $id = (int)$GLOBALS['app_insert_id'];
    if (!app_q1("SELECT 1 x FROM app_chat WHERE account_id=? AND admin=0 AND id<>? AND created>?", 'iii', (int)$acc['id'], $id, $now - 600)) app_chat_notify_owner($acc, $text);
    app_out(true, '', '', ['id' => $id]);

case 'devices':
    [$d, $acc] = app_session();
    if (!$acc) app_out(true, '', '', ['devices' => []]);
    $list = app_q("SELECT id, name, model, platform, is_main, status, last_seen, used, created FROM app_devices WHERE account_id=? AND status IN ('ok','pending') ORDER BY is_main DESC, id", 'i', (int)$acc['id']);
    foreach ($list as &$x) { $x['me'] = (int)$x['id'] === (int)$d['id']; $x['online'] = $now - (int)$x['last_seen'] < 180; }
    app_out(true, '', '', ['devices' => $list, 'max' => app_max_dev($acc), 'main' => (bool)(int)$d['is_main']]);

case 'kick':    // only the main device may remove others; nobody may remove the main one
case 'approve':
    [$d, $acc] = app_session();
    if (!$acc) app_out(false, 'perm', 'دسترسی ندارید.');
    $id = (int)app_in('id', 12);
    $t = app_q1("SELECT * FROM app_devices WHERE id=? AND account_id=?", 'ii', $id, (int)$acc['id']);
    if (!$t) app_out(false, 'nf', 'دستگاه پیدا نشد.');
    if ($a === 'kick' && $id === (int)$d['id']) { app_q("DELETE FROM app_devices WHERE id=?", 'i', $id); app_out(true); }
    if (!(int)$d['is_main'] && (int)$cfg['dev_protect']) app_out(false, 'perm', 'فقط دستگاه اصلی می‌تواند دستگاه‌های دیگر را مدیریت کند.');
    if ((int)$t['is_main']) app_out(false, 'perm', 'دستگاه اصلی را نمی‌توان خارج کرد.');
    if ($a === 'approve') app_q("UPDATE app_devices SET status='ok' WHERE id=?", 'i', $id);
    else app_q("DELETE FROM app_devices WHERE id=?", 'i', $id);
    app_out(true);

case 'code_new':    // QR / 8-letter code for logging in another device (valid 5 minutes)
    [$d, $acc] = app_session();
    if (!$acc) app_out(false, 'perm', 'مهمان نمی‌تواند دستگاه اضافه کند.');
    app_q("DELETE FROM app_codes WHERE expires<?", 'i', $now);
    $code = strtoupper(app_rand(8, 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'));
    app_q("INSERT INTO app_codes (code, account_id, created, expires) VALUES (?,?,?,?)", 'siii', $code, (int)$acc['id'], $now, $now + 300);
    $free = app_max_dev($acc) - (int)(app_q1("SELECT COUNT(*) n FROM app_devices WHERE account_id=? AND status IN ('ok','pending')", 'i', (int)$acc['id'])['n'] ?? 0);
    app_out(true, '', '', ['code' => $code, 'expires' => $now + 300, 'free' => max(0, $free), 'qr' => 'ovapp:' . $code]);

case 'logout':
    [$d] = app_session(false) ?: [null];
    if ($d) app_q("DELETE FROM app_devices WHERE id=?", 'i', (int)$d['id']);
    app_out(true);

case 'news':
    app_out(true, '', '', ['news' => app_q("SELECT id, title, body, important, created FROM app_news WHERE active=1 ORDER BY id DESC LIMIT 50")]);

case 'faq':
    app_out(true, '', '', ['faq' => app_q("SELECT id, q, a FROM app_faq WHERE active=1 ORDER BY sort, id")]);

case 'report':      // usage of a finished connection, or a server that failed
    [$d] = app_session();
    $kind = app_in('kind', 12);
    if (!in_array($kind, ['usage', 'error', 'location'], true)) app_out(false, 'kind', '');
    $server = app_in('server', 160); $val = max(0, (int)app_in('value', 20));
    if (!app_guest_hit('rep', (string)$d['id'], 300)) app_out(true);
    app_q("INSERT INTO app_reports (device, server, kind, value, msg, created) VALUES (?,?,?,?,?,?)", 'issisi', (int)$d['id'], $server, $kind, $val, app_in('msg', 255), $now);
    if ($kind === 'usage') app_q("UPDATE app_devices SET used=used+?, server=? WHERE id=?", 'isi', $val, $server, (int)$d['id']);
    if ($kind === 'error' && preg_match('/^s(\d+)-/', $server, $m)) {
        // a server many different devices report as broken in the last 30 minutes is switched off on its own
        $n = (int)(app_q1("SELECT COUNT(DISTINCT device) n FROM app_reports WHERE kind='error' AND server LIKE ? AND created>?", 'si', 's' . $m[1] . '-%', $now - 1800)['n'] ?? 0);
        if ((int)$cfg['report_off'] > 0 && $n >= (int)$cfg['report_off']) app_q("UPDATE app_servers SET active=0, fails=? WHERE id=?", 'ii', $n, (int)$m[1]);
    }
    app_out(true);

case 'ad':
    if (preg_match('/^p(\d+)$/', app_in('id', 12), $pm)) {   // v71: a banner of the platform owner
        if (app_guest_hit('pad' . app_in('ev', 6), $ip . ':' . $pm[1], 60)) pad_event((int)$pm[1], app_tid(), app_in('ev', 6) === 'click' ? 'click' : 'view');
        app_out(true);
    }
    $id = (int)app_in('id', 12); $f = app_in('ev', 6) === 'click' ? 'clicks' : 'views';
    app_q("UPDATE app_ads SET `$f`=`$f`+1 WHERE id=?", 'i', $id);
    app_out(true);

default:
    app_out(false, 'action', 'درخواست نامعتبر است.');
}
