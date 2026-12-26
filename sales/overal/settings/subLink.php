<?php
/**
 * Subscription link.
 *  - VPN apps (v2rayNG, Hiddify, Streisand, Shadowrocket, sing-box, ...) get the configs as a base64 list
 *    plus the usual subscription headers (usage, expiry, title, update interval).
 *  - A browser gets a page with the service details: remaining volume, days left, the subscription link
 *    and every config with copy / QR buttons, one-tap import into the apps and app downloads.
 * Works for 3x-ui (v3 and older API, every protocol) and Marzban. Nothing is changed on the panel.
 *   ?raw=1  force the app output     ?view=1  force the page     ?qr=sub|N  QR image (PNG)
 */
include "../baseInfo.php";
include "../config.php";
if ($connection->connect_error) { http_response_code(500); exit("error"); }
$connection->set_charset("utf8mb4");

$token = (string)($_GET['token'] ?? '');
if (!preg_match('/^[A-Za-z0-9._\-]{20,600}$/', $token)) sub_fail('لینک اشتراک نامعتبر است.');

if($dest=smile_link_by_token($token)){header('Cache-Control: no-store');if(($_GET['qr']??'')==='sub'){
    require_once __DIR__.'/../phpqrcode/qrlib.php';
    header('Content-Type: image/png');
    QRcode::png($dest,false,QR_ECLEVEL_M,7,2);
    exit;
}
header('Location: '.$dest,true,302);exit;}
$stmt = $connection->prepare("SELECT * FROM `orders_list` WHERE `token` = ? LIMIT 1");
$stmt->bind_param("s", $token);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$order) sub_fail('این اشتراک پیدا نشد. ممکن است حذف یا تمدید با لینک جدید شده باشد.');
// v60: device limit for subscription apps that send x-hwid (Happ, v2RayTun…)
if (function_exists('app_hwid_check') && ($hwMsg = app_hwid_check($order)) !== '') {
    header('Content-Type: text/plain; charset=utf-8'); header('x-hwid-max-devices-reached: true'); header('x-hwid-limit: true');
    header('profile-title: base64:' . base64_encode($hwMsg));
    echo base64_encode('vless://00000000-0000-0000-0000-000000000000@127.0.0.1:1?type=tcp&security=none#' . rawurlencode('⛔ ' . $hwMsg));
    exit;
}

$server_id  = (int)$order['server_id'];
$inbound_id = (int)$order['inbound_id'];
$uuid       = $order['uuid'] ?? '';
$remark     = sub_clean_remark($order['remark']);

$stmt = $connection->prepare("SELECT * FROM `server_config` WHERE id=?");
$stmt->bind_param("i", $server_id);
$stmt->execute();
$server = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();
$serverType = $server['type'] ?? '';

$stmt = $connection->prepare("SELECT * FROM `server_plans` WHERE `id`=?");
$stmt->bind_param("i", $order['fileid']);
$stmt->execute();
$plan = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

/* ---------- live state from the panel (read only) ---------- */
$st = ['found' => false, 'enable' => true, 'up' => 0, 'down' => 0, 'total' => 0, 'expire' => (int)$order['expire_date'], 'online' => 0, 'status' => ''];
$links = [];
$stored = json_decode((string)$order['link'], true);
$stored = is_array($stored) ? array_values(array_filter($stored, 'is_string')) : [];

if ($serverType === 'marzban') {
    $u = getMarzbanUser($server_id, $order['remark']);
    if (is_object($u) && isset($u->username)) {
        $st['found']  = true;
        $st['status'] = (string)($u->status ?? '');
        $st['enable'] = $st['status'] === 'active' || $st['status'] === 'on_hold';
        $st['down']   = (float)($u->used_traffic ?? 0);
        $st['total']  = (float)($u->data_limit ?? 0);
        $st['expire'] = (int)($u->expire ?? 0);
        $st['online'] = !empty($u->online_at) ? strtotime($u->online_at . (preg_match('/[zZ+]/', $u->online_at) ? '' : 'Z')) : 0;
        foreach ((array)($u->links ?? []) as $l) if (is_string($l) && $l !== '') $links[] = $l;
    }
    if (!$links) foreach ($stored as $l) if (!preg_match('~^https?://~', $l)) $links[] = $l;
} else {
    $rows = getJson($server_id)->obj ?? null;
    $port = 0; $netType = ''; $email = ''; $subId = '';
    if (is_array($rows)) {
        foreach ($rows as $row) {
            $set = json_decode($row->settings);
            $clients = $set->clients ?? [];
            if ($inbound_id == 0) {
                $c = $clients[0] ?? null;
                if (!$c || !(($c->id ?? null) == $uuid || ($c->password ?? null) == $uuid)) continue;
                $st['up'] = $row->up; $st['down'] = $row->down; $st['total'] = $row->total; $st['enable'] = (bool)$row->enable;
                if (!empty($row->expiryTime)) $st['expire'] = (int)floor($row->expiryTime / 1000);
                $email = $c->email ?? ''; $subId = $c->subId ?? "";
            } else {
                if ($row->id != $inbound_id) continue;
                foreach ($clients as $c) {
                    if (($c->id ?? null) == $uuid || ($c->password ?? null) == $uuid || ($c->email ?? null) === $order['remark']) { $email = $c->email ?? ''; $subId = $c->subId ?? ''; break; }
                }
                if ($email === '') continue;
                foreach ($row->clientStats ?? [] as $cs) {
                    if (($cs->email ?? '') !== $email) continue;
                    $st['up'] = $cs->up; $st['down'] = $cs->down; $st['total'] = $cs->total; $st['enable'] = (bool)$cs->enable;
                    if (!empty($cs->expiryTime) && $cs->expiryTime > 0) $st['expire'] = (int)floor($cs->expiryTime / 1000);
                    if (!empty($cs->lastOnline)) $st['online'] = (int)floor($cs->lastOnline / 1000);
                }
                if (isset($c->enable) && !$c->enable) $st['enable'] = false;
            }
            $st['found'] = true;
            $port = $row->port;
            $netType = json_decode($row->streamSettings)->network ?? '';
            break;
        }
    }
    if ($st['found']) {
        $protocol = $order['protocol'];
        $uniq = $uuid;
        // the stored link knows the uuid / protocol even for old orders
        if (isset($stored[0])) {
            if (strpos($stored[0], 'vmess://') === 0) { $li = json_decode(base64_decode(substr($stored[0], 8))); if (!empty($li->id)) $uniq = $li->id; }
            else { $li = parse_url($stored[0]); if (!empty($li['user'])) $uniq = rawurldecode($li['user']); if (!empty($li['scheme'])) $protocol = $li['scheme']; }
        }
        $gen = (array)getConnectionLink($server_id, $uniq, $protocol, $remark, $port, $netType, $inbound_id, $order['rahgozar'],
                                        $plan['custom_path'] ?? false, $plan['custom_port'] ?? 0, $plan['custom_sni'] ?? null);
        $links = array_values(array_filter($gen, function ($l) { return is_string($l) && preg_match('~^[a-z0-9+]+://.+~i', $l); }));
        // protocols the bot cannot build itself (shadowsocks, hysteria, wireguard, ...): ask 3x-ui v3
        if (!$links && $email !== '' && function_exists('xui_state') && !empty(xui_state($server_id)['v3'])) {
            [$code, $b] = xui_call($server_id, 'GET', '/panel/api/clients/links/' . rawurlencode($email));
            $j = json_decode($b, true);
            if (!empty($j['success']) && is_array($j['obj'])) $links = array_values(array_filter($j['obj'], 'is_string'));
        }
        if ($links && json_encode($links) !== json_encode($stored)) {
            $nl = json_encode($links);
            $stmt = $connection->prepare("UPDATE `orders_list` SET `link` = ? WHERE `id` = ?");
            $stmt->bind_param("si", $nl, $order['id']);
            $stmt->execute();
            $stmt->close();
        }
    }
    if (!$links) $links = $stored;
}

$used   = (float)$st['up'] + (float)$st['down'];
$total  = (float)$st['total'];
$expire = (int)$st['expire'];
$left   = $total > 0 ? max(0, $total - $used) : 0;
$days   = $expire > 0 ? ($expire - time()) / 86400 : null;

if (!$st['enable'] && $st['status'] === 'limited') $state = ['limited', 'حجم تمام شده'];
elseif (!$st['enable'] && $st['status'] === 'expired') $state = ['expired', 'منقضی شده'];
elseif ($expire > 0 && $expire < time()) $state = ['expired', 'منقضی شده'];
elseif ($total > 0 && $used >= $total) $state = ['limited', 'حجم تمام شده'];
elseif (!$st['enable']) $state = ['off', 'غیرفعال'];
elseif ($st['status'] === 'on_hold') $state = ['hold', 'در انتظار اولین اتصال'];
elseif (!$st['found']) $state = ['unknown', 'اطلاعات سرور در دسترس نیست'];
else $state = ['on', 'فعال'];

$tenant   = $GLOBALS['__overalTenant'];
$botUser  = (string)($tenant['bot_username'] ?? '');
$botName  = trim((string)($tenant['bot_name'] ?? '')) ?: ($botUser !== '' ? '@' . $botUser : 'Overal');
$botLink  = $botUser !== '' ? 'https://t.me/' . $botUser : '';
$scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$subUrl   = $botUrl . 'settings/subLink.php?token=' . $token;
$niceName = $remark . ' · ' . $botName;

/* ---------- QR image ---------- */
if (isset($_GET['qr'])) {
    $q = (string)$_GET['qr'];
    $txt = $q === 'sub' ? $subUrl : ($links[(int)$q] ?? '');
    if ($txt === '' || !ctype_digit($q) && $q !== 'sub') { http_response_code(404); exit; }
    include_once __DIR__ . '/../phpqrcode/qrlib.php';
    header('Cache-Control: private, max-age=300');
    QRcode::png($txt, false, ($_GET['ecc'] ?? '') === 'h' ? QR_ECLEVEL_H : QR_ECLEVEL_M, 7, 2);   // «h» leaves room for the shop logo in the mini app
    exit;
}

/* ---------- app output ---------- */
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
$isApp = isset($_GET['raw'])
      || preg_match('~v2ray|hiddify|streisand|shadowrocket|clash|mihomo|stash|sing-?box|nekobox|nekoray|v2box|happ|foxray|quantumult|surge|loon|karing|v2raytun|throne|okhttp|dart|go-http-client|curl|wget|python|axios~i', $ua)
      || stripos($accept, 'text/html') === false;
if (isset($_GET['view'])) $isApp = false;

if ($isApp) {
    $label = $remark;
    if ($total > 0) $label .= ' | ' . sub_size($left, false) . ' مانده';
    if ($days !== null) $label .= ' | ' . max(0, (int)ceil($days)) . ' روز';
    $out = [];
    foreach ($links as $i => $l) $out[] = sub_rename($l, count($links) > 1 ? $label . ' #' . ($i + 1) : $label);
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $remark) . '"');
    header('subscription-userinfo: upload=' . (int)$st['up'] . '; download=' . (int)$st['down'] . '; total=' . (int)$total . '; expire=' . max(0, $expire));
    header('profile-title: base64:' . base64_encode(stripos($ua, 'happ') !== false ? mb_substr($botName, 0, 25) : $niceName));
    header('profile-update-interval: 12');
    header('profile-web-page-url: ' . $subUrl . '&view=1');
    if ($botLink) header('support-url: ' . $botLink);
    // v84: Happ shows the subscription with the shop's notice and counts its devices with the owner's Provider ID
    $hp = [];
    $hr = $connection->query("SELECT `value` FROM `setting` WHERE `type` = 'HAPP' LIMIT 1");
    if ($hr && ($row = $hr->fetch_assoc())) $hp = json_decode((string)$row['value'], true) ?: [];
    $ann = trim((string)($hp['announce'] ?? ''));
    if ($ann !== '') header('announce: base64:' . base64_encode(mb_substr($ann, 0, 200)));
    $pid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($hp['provider'] ?? ''));
    if ($pid !== '') header('providerid: ' . $pid);
    echo base64_encode(implode("\n", $out));
    exit;
}

/* ---------- page ---------- */
$theme = explode('.', (string)($tenant['panel_theme'] ?? ''))[0];
require_once __DIR__ . '/../core/theme.php';
[, $acc1, $acc2] = OV_THEMES[$theme] ?? OV_THEMES['teal'];
if ($theme === 'mono') { $acc1 = '#cbd5e1'; $acc2 = '#94a3b8'; }

// viewer choices: language and appearance (cookies, set by the settings menu)
$lang = $_GET['lang'] ?? ($_COOKIE['sublang'] ?? 'fa');
$lang = $lang === 'en' ? 'en' : 'fa';
$mode = $_COOKIE['submode'] ?? 'auto';
if (!in_array($mode, ['dark', 'light', 'auto'], true)) $mode = 'auto';
$GLOBALS['SUB_LANG'] = $lang;
$fa = $lang === 'fa';

$pct  = $total > 0 ? min(100, $used / $total * 100) : 0;
$ring = $total > 0 ? max(0, 100 - $pct) : 100;
$warn = ($total > 0 && $ring < 15) || ($days !== null && $days > 0 && $days < 3);
$stateEn = ['on' => 'Active', 'off' => 'Disabled', 'expired' => 'Expired', 'limited' => 'Out of data', 'hold' => 'Waiting for first use', 'unknown' => 'Server unreachable'];
$stateTxt = $fa ? $state[1] : $stateEn[$state[0]];
$sid = !empty($subId) ? $subId : substr($token, 0, 16);

$apps = [];
$res = $connection->query("SELECT title, link FROM needed_sofwares WHERE status = 1 ORDER BY id");
if ($res) while ($r = $res->fetch_assoc()) if (preg_match('~^https?://~', $r['link'])) $apps[] = $r;

$u  = rawurlencode($subUrl);
$nm = rawurlencode($niceName);
$import = [
    'android' => [
        ['v2rayNG', 'v2rayng://install-sub?url=' . $u . '&name=' . $nm, 'https://github.com/2dust/v2rayNG/releases/latest'],
        ['Hiddify', 'hiddify://import/' . $subUrl . '#' . $nm, 'https://github.com/hiddify/hiddify-app/releases/latest'],
        ['V2Box', 'v2box://install-sub?url=' . $u . '&name=' . $nm, 'https://play.google.com/store/apps/details?id=dev.hexasoftware.v2box'],
        ['Happ', 'happ://add/' . $subUrl, 'https://play.google.com/store/apps/details?id=com.happproxy'],
    ],
    'ios' => [
        ['Happ', 'happ://add/' . $subUrl, 'https://apps.apple.com/app/happ-proxy-utility/id6504287215'],
        ['Streisand', 'streisand://import/' . $subUrl . '#' . $nm, 'https://apps.apple.com/app/streisand/id6450534064'],
        ['V2Box', 'v2box://install-sub?url=' . $u . '&name=' . $nm, 'https://apps.apple.com/app/v2box-v2ray-client/id6446814690'],
        ['Hiddify', 'hiddify://import/' . $subUrl . '#' . $nm, 'https://apps.apple.com/app/hiddify-proxy-vpn/id6596777532'],
        ['Shadowrocket', 'sub://' . base64_encode($subUrl) . '#' . $nm, 'https://apps.apple.com/app/shadowrocket/id932747118'],
    ],
    'windows' => [
        ['Hiddify', 'hiddify://import/' . $subUrl . '#' . $nm, 'https://github.com/hiddify/hiddify-app/releases/latest'],
        ['v2rayN', '', 'https://github.com/2dust/v2rayN/releases/latest'],
        ['Happ', 'happ://add/' . $subUrl, 'https://github.com/Happ-proxy/happ-desktop/releases/latest'],
    ],
    'mac' => [
        ['Hiddify', 'hiddify://import/' . $subUrl . '#' . $nm, 'https://github.com/hiddify/hiddify-app/releases/latest'],
        ['V2Box', 'v2box://install-sub?url=' . $u . '&name=' . $nm, 'https://apps.apple.com/app/v2box-v2ray-client/id6446814690'],
        ['Happ', 'happ://add/' . $subUrl, 'https://apps.apple.com/app/happ-proxy-utility/id6504287215'],
    ],
];
$osNames = ['android' => ['اندروید', 'Android'], 'ios' => ['آیفون', 'iOS'], 'windows' => ['ویندوز', 'Windows'], 'mac' => ['مک', 'macOS']];
$osIcon = [
    'android' => '<path d="M7 10v6a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1v-6zM4.5 10.5v4M19.5 10.5v4M9.5 17v3M14.5 17v3M7.3 8.5a4.8 4.8 0 0 1 9.4 0zM8.5 4.5 9.6 6M15.5 4.5 14.4 6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
    'ios' => '<path d="M16.4 12.6c0-2 1.6-2.9 1.7-3a3.7 3.7 0 0 0-2.9-1.6c-1.2-.1-2.4.7-3 .7s-1.6-.7-2.6-.7a3.9 3.9 0 0 0-3.3 2c-1.4 2.4-.4 6 1 8 .7 1 1.5 2 2.5 2s1.4-.6 2.6-.6 1.5.6 2.6.6 1.7-1 2.4-2a8 8 0 0 0 1.1-2.2 3.4 3.4 0 0 1-2.1-3.2zM14.5 6.4A3.4 3.4 0 0 0 15.3 4a3.5 3.5 0 0 0-2.3 1.2 3.2 3.2 0 0 0-.8 2.3 2.9 2.9 0 0 0 2.3-1.1z" fill="currentColor"/>',
    'windows' => '<path d="M4 5.5 10.5 4.6v6.6H4zM11.6 4.4 20 3.2v8H11.6zM4 12.3h6.5v6.6L4 18zM11.6 12.3H20v8.1l-8.4-1.2z" fill="currentColor"/>',
    'mac' => '<rect x="3.5" y="4.5" width="17" height="11.5" rx="1.8" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M2.5 19.5h19" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>',
];
$os = preg_match('~iphone|ipad|ipod~i', $ua) ? 'ios' : (preg_match('~android~i', $ua) ? 'android' : (preg_match('~mac os~i', $ua) ? 'mac' : (preg_match('~windows~i', $ua) ? 'windows' : 'android')));
$quick = $import[$os][0];

$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$L = function ($f, $en) use ($fa) { return $fa ? $f : $en; };
$N = function ($s) use ($fa) { return $fa ? sub_fa($s) : (string)$s; };
$SZ = function ($b) use ($fa) { return $fa ? sub_fa(sub_size($b)) : sub_size($b, false); };
$DT = function ($ts) use ($fa) { return $fa ? sub_fa(jdate('Y/m/d', $ts)) . ' · ' . sub_fa(date('H:i', $ts)) : date('Y-m-d · H:i', $ts); };
$AGO = function ($ts) use ($fa) {
    if ($fa) return sub_ago($ts);
    $d = time() - (int)$ts;
    return $d < 120 ? 'just now' : ($d < 3600 ? floor($d / 60) . ' min ago' : ($d < 86400 ? floor($d / 3600) . ' h ago' : floor($d / 86400) . ' days ago'));
};
$self = 'subLink.php?token=' . rawurlencode($token);
$C = round(2 * M_PI * 54, 2);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
?><!doctype html>
<html lang="<?= $lang ?>" dir="<?= $fa ? 'rtl' : 'ltr' ?>" data-pref="<?= $mode ?>" data-mode="<?= $mode === 'light' ? 'light' : 'dark' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#070a12">
<title><?= $e($remark) ?> · <?= $e($botName) ?></title>
<script>(function(d){var q=matchMedia("(prefers-color-scheme: light)");function f(){if(d.dataset.pref==="auto")d.dataset.mode=q.matches?"light":"dark"}f();q.addEventListener&&q.addEventListener("change",f)})(document.documentElement)</script>
<style>
@font-face{font-family:IRANSans;src:url(../assets/IRANSans.ttf) format("truetype");font-display:swap}
:root{--a1:<?= $acc1 ?>;--a2:<?= $acc2 ?>;--ok:#34d399;--bad:#fb7185;--wa:#fbbf24;
  --bg:#070a12;--glass:rgba(22,28,44,.62);--glass2:rgba(255,255,255,.035);--line:rgba(255,255,255,.08);--line2:rgba(255,255,255,.14);
  --tx:#eef2fa;--mu:#8e9ab2;--qrbg:#fff;--shadow:0 20px 60px -20px rgba(0,0,0,.65);color-scheme:dark}
[data-mode=light]{--bg:#eef1f7;--glass:rgba(255,255,255,.72);--glass2:rgba(15,23,42,.03);--line:rgba(15,23,42,.08);--line2:rgba(15,23,42,.14);
  --tx:#121826;--mu:#5b6880;--shadow:0 20px 50px -24px rgba(30,41,59,.35);color-scheme:light}
*{box-sizing:border-box;margin:0;padding:0}
html{-webkit-text-size-adjust:100%;background:var(--bg)}
body{overflow-x:hidden;font-family:IRANSans,Tahoma,system-ui,sans-serif;color:var(--tx);line-height:1.7;min-height:100vh;background:var(--bg);overflow-x:hidden}
[lang=en] body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,IRANSans,sans-serif}
a{color:inherit;text-decoration:none}
button{font:inherit;color:inherit;background:none;border:0;cursor:pointer}
:focus-visible{outline:2px solid var(--a1);outline-offset:2px;border-radius:10px}
.num,.mono{font-variant-numeric:tabular-nums}
.mono{font-family:ui-monospace,"SF Mono",Consolas,monospace}

/* aurora behind everything */
.sky{position:fixed;inset:0;z-index:-1;overflow:hidden;pointer-events:none}
.sky i{position:absolute;border-radius:50%;filter:blur(70px);opacity:.55}
.sky i:nth-child(1){width:520px;height:520px;background:var(--a1);top:-220px;inset-inline-end:-140px;animation:drift 18s ease-in-out infinite alternate}
.sky i:nth-child(2){width:440px;height:440px;background:var(--a2);top:30%;inset-inline-start:-220px;opacity:.32;animation:drift 22s ease-in-out infinite alternate-reverse}
.sky i:nth-child(3){width:380px;height:380px;background:var(--a1);bottom:-240px;inset-inline-end:10%;opacity:.22;animation:drift 26s ease-in-out infinite alternate}
[data-mode=light] .sky i{opacity:.28}
.sky:after{content:"";position:absolute;inset:0;background-image:linear-gradient(var(--line) 1px,transparent 1px),linear-gradient(90deg,var(--line) 1px,transparent 1px);background-size:44px 44px;
  mask-image:radial-gradient(ellipse at 50% 0,#000 0,transparent 70%);-webkit-mask-image:radial-gradient(ellipse at 50% 0,#000 0,transparent 70%);opacity:.5}
@keyframes drift{to{transform:translate(60px,40px) scale(1.12)}}

.wrap{max-width:1040px;margin:0 auto;padding:16px 16px 48px}
.glass{background:var(--glass);border:1px solid var(--line);border-radius:24px;backdrop-filter:blur(18px) saturate(140%);-webkit-backdrop-filter:blur(18px) saturate(140%);box-shadow:var(--shadow)}

/* top bar */
.top{display:flex;align-items:center;gap:10px;padding:10px 12px;margin-bottom:16px;border-radius:18px}
.brand{display:flex;align-items:center;gap:10px;min-width:0;flex:1}
.logo{width:38px;height:38px;border-radius:12px;flex:0 0 auto;display:grid;place-items:center;color:#06090f;background:linear-gradient(135deg,var(--a1),var(--a2));box-shadow:0 6px 20px -6px var(--a1)}
.brand b{font-size:15px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.brand small{display:block;color:var(--mu);font-size:11.5px;line-height:1.2}
.chip{font-size:12px;padding:4px 10px;border-radius:99px;border:1px solid var(--line2);background:var(--glass2);color:var(--mu);direction:ltr;white-space:nowrap;max-width:170px;overflow:hidden;text-overflow:ellipsis}
.gear{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;border:1px solid var(--line2);background:var(--glass2);transition:transform .4s}
.gear[aria-expanded=true]{transform:rotate(90deg)}
.menu{position:absolute;top:58px;inset-inline-end:0;width:240px;padding:14px;z-index:5;display:none}
.menu.on{display:block}
.menu b{display:block;font-size:12px;color:var(--mu);margin:2px 2px 6px}
.seg{display:flex;gap:4px;padding:4px;border-radius:12px;background:var(--glass2);border:1px solid var(--line);margin-bottom:12px}
.seg:last-child{margin:0}
.seg button{flex:1;height:32px;border-radius:9px;font-size:12.5px;color:var(--mu)}
.seg button.on{background:linear-gradient(135deg,var(--a1),var(--a2));color:#06090f;font-weight:700}
.topwrap{position:relative}

/* hero */
.hero{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:16px}
.hero>*,.cfg,.app,.spec{min-width:0}
.card{padding:20px}
.who{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:6px}
.who small{color:var(--mu);font-size:12.5px;display:block}
.who h1{font-size:21px;line-height:1.35;word-break:break-word;unicode-bidi:plaintext}
.pill{display:inline-flex;align-items:center;gap:7px;font-size:12.5px;padding:5px 12px;border-radius:99px;white-space:nowrap;border:1px solid var(--line2);background:var(--glass2)}
.pill i{width:8px;height:8px;border-radius:50%;background:var(--mu)}
.s-on{color:var(--ok);border-color:color-mix(in srgb,var(--ok) 40%,transparent);background:color-mix(in srgb,var(--ok) 10%,transparent)}
.s-on i{background:var(--ok);animation:pulse 2s infinite}
.s-expired,.s-limited,.s-off{color:var(--bad);border-color:color-mix(in srgb,var(--bad) 40%,transparent);background:color-mix(in srgb,var(--bad) 10%,transparent)}
.s-expired i,.s-limited i,.s-off i{background:var(--bad)}
.s-hold{color:var(--wa)}.s-hold i{background:var(--wa)}
@keyframes pulse{0%{box-shadow:0 0 0 0 color-mix(in srgb,var(--ok) 60%,transparent)}100%{box-shadow:0 0 0 9px transparent}}
.meter{display:grid;grid-template-columns:auto 1fr;gap:22px;align-items:center;margin-top:12px}
.ring{position:relative;width:176px;height:176px}
.ring svg{transform:rotate(-90deg);display:block;overflow:visible}
.ring .tr{stroke:var(--line2)}
.ring .fg{stroke:url(#g);stroke-linecap:round;transition:stroke-dashoffset 1.4s cubic-bezier(.2,.8,.2,1);filter:drop-shadow(0 0 10px color-mix(in srgb,var(--a1) 55%,transparent))}
.warn .ring .fg{stroke:var(--wa);filter:drop-shadow(0 0 10px color-mix(in srgb,var(--wa) 55%,transparent))}
.ring .in{position:absolute;inset:0;display:grid;place-content:center;text-align:center}
.ring .in b{font-size:36px;line-height:1;letter-spacing:-1px}
.ring .in span{font-size:12.5px;color:var(--mu);margin-top:6px}
.cd small{display:block;color:var(--mu);font-size:12.5px;margin-bottom:8px}
.cd-row{display:grid;grid-template-columns:repeat(4,1fr);gap:6px}
.cd-row div{text-align:center;padding:10px 2px 8px;border-radius:14px;background:var(--glass2);border:1px solid var(--line)}
.cd-row b{display:block;font-size:22px;line-height:1.1}
.cd-row span{font-size:11px;color:var(--mu)}
.cd-end{padding:12px;border-radius:14px;background:var(--glass2);border:1px solid var(--line);font-size:14px}
.use{margin-top:18px}
.use-h{display:flex;justify-content:space-between;font-size:12.5px;color:var(--mu);margin-bottom:7px}
.use-h b{color:var(--tx);font-weight:600}
.bar{height:8px;border-radius:9px;background:var(--line2);overflow:hidden}
.bar i{display:block;height:100%;width:0;border-radius:9px;background:linear-gradient(90deg,var(--a2),var(--a1));transition:width 1.4s cubic-bezier(.2,.8,.2,1);box-shadow:0 0 12px var(--a1)}
[dir=rtl] .bar i{background:linear-gradient(270deg,var(--a2),var(--a1))}

.mini{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:16px}
.mini div{padding:10px 12px;border-radius:14px;background:var(--glass2);border:1px solid var(--line);min-width:0}
.mini svg{color:var(--a1);vertical-align:-3px}
.mini span{font-size:11.5px;color:var(--mu);margin-inline-start:5px}
.mini b{display:block;font-size:13.5px;font-weight:600;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.qrcard{display:flex;flex-direction:column;align-items:center;text-align:center}
.qrcard .lbl{font-size:12.5px;padding:4px 14px;border-radius:99px;border:1px solid var(--line2);background:var(--glass2);color:var(--mu);margin-bottom:12px}
.qrbox{position:relative;padding:3px;border-radius:22px;background:conic-gradient(from var(--ang,0deg),var(--a1),var(--a2),transparent 40%,var(--a1));animation:spin 6s linear infinite}
@property --ang{syntax:"<angle>";inherits:false;initial-value:0deg}
@keyframes spin{to{--ang:360deg}}
.qrbox img{display:block;width:220px;height:220px;border-radius:19px;background:var(--qrbg);padding:12px;image-rendering:pixelated}
.qrcard p{font-size:12.5px;color:var(--mu);margin:12px 0}
.link{display:flex;align-items:center;gap:6px;width:100%;padding:5px;border-radius:14px;border:1px solid var(--line);background:var(--glass2)}
.link code{flex:1;min-width:0;font-size:12px;direction:ltr;text-align:left;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--mu);padding:0 8px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;height:40px;padding:0 15px;border-radius:12px;font-size:13.5px;white-space:nowrap;transition:transform .12s,filter .2s,background .2s}
.btn:active{transform:scale(.95)}
.btn-a{background:linear-gradient(135deg,var(--a1),var(--a2));color:#06090f;font-weight:700;box-shadow:0 8px 22px -10px var(--a1)}
.btn-a:hover{filter:brightness(1.08)}
.btn-g{border:1px solid var(--line2);background:var(--glass2)}
.btn-g:hover{background:var(--line)}
.btn-i{width:40px;padding:0}
.btn-w{width:100%;margin-top:8px;height:46px;border-radius:14px;font-size:14.5px}

/* details */
h2{display:flex;align-items:center;gap:10px;font-size:16px;margin:30px 4px 12px}
h2:after{content:"";flex:1;height:1px;background:linear-gradient(to left,transparent,var(--line2))}
[dir=rtl] h2:after{background:linear-gradient(to right,transparent,var(--line2))}
h2 small{font-size:12px;color:var(--mu);font-weight:400;order:2}
.specs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));overflow:hidden}
.spec{padding:14px 18px;border-bottom:1px solid var(--line);border-inline-start:1px solid var(--line);display:flex;align-items:center;gap:12px;min-width:0}
.spec:nth-child(3n+1){border-inline-start:0}
.spec:nth-last-child(-n+3){border-bottom:0}
.spec .ic{width:36px;height:36px;border-radius:11px;flex:0 0 auto;display:grid;place-items:center;color:var(--a1);background:color-mix(in srgb,var(--a1) 13%,transparent)}
.spec span{display:block;font-size:12px;color:var(--mu);line-height:1.3}
.spec b{display:block;font-size:14.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

/* configs */
.cfgs{display:grid;gap:14px}
.cfg{position:relative;padding:22px 16px 14px;margin-top:10px}
.cfg .nm{position:absolute;top:-12px;inset-inline-start:16px;max-width:calc(100% - 32px);font-size:12px;padding:3px 12px;border-radius:99px;background:linear-gradient(135deg,var(--a1),var(--a2));color:#06090f;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;unicode-bidi:plaintext}
.tags{display:flex;flex-wrap:wrap;gap:5px;margin-bottom:10px;direction:ltr}
.tag{font:600 10.5px/1 ui-monospace,Consolas,monospace;padding:5px 8px;border-radius:7px;background:var(--glass2);border:1px solid var(--line2);color:var(--mu);text-transform:uppercase;letter-spacing:.3px}
.tag.p{color:var(--a1);border-color:color-mix(in srgb,var(--a1) 45%,transparent)}
.raw{direction:ltr;text-align:left;font-size:12px;line-height:1.75;color:var(--mu);word-break:break-all;padding:12px 14px;border-radius:14px;background:var(--glass2);border:1px solid var(--line);max-height:5.6em;overflow:hidden;position:relative;transition:max-height .35s}
.raw.open{max-height:60em}
.raw:not(.open):after{content:"";position:absolute;inset:auto 0 0;height:2.2em;background:linear-gradient(transparent,var(--glass))}
.acts{display:flex;gap:8px;margin-top:10px}
.acts .btn{flex:1}
.acts .btn-i{flex:0 0 40px}
.empty{padding:22px;color:var(--mu);font-size:13.5px;text-align:center}

/* apps */
.tabs{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-bottom:12px}
.tabs button{display:flex;align-items:center;justify-content:center;gap:7px;height:44px;border-radius:14px;font-size:13.5px;color:var(--mu);border:1px solid var(--line);background:var(--glass)}
.tabs button[aria-selected=true]{color:#06090f;font-weight:700;background:linear-gradient(135deg,var(--a1),var(--a2));border-color:transparent;box-shadow:0 8px 22px -10px var(--a1)}
.apps{display:none;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.apps.on{display:grid}
.app{display:flex;align-items:center;gap:12px;padding:14px}
.app .ai{width:44px;height:44px;border-radius:14px;flex:0 0 auto;display:grid;place-items:center;font-weight:800;font-size:18px;color:#06090f;background:linear-gradient(135deg,var(--a1),var(--a2));direction:ltr}
.app .an{flex:1;min-width:0}
.app .an b{display:block;font-size:14.5px;direction:ltr;text-align:start}
.app .an small{display:block;color:var(--mu);font-size:11.5px;line-height:1.5}
.app .aa{display:flex;gap:6px}
.shop{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}

.foot{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:30px}
.foot .btn{height:52px;border-radius:16px;font-size:15px}
.note{color:var(--mu);font-size:12px;text-align:center;margin-top:16px}
.toast{position:fixed;bottom:24px;left:50%;transform:translate(-50%,24px);opacity:0;padding:10px 20px;border-radius:14px;font-size:13.5px;transition:.25s;pointer-events:none;z-index:20;color:#06090f;font-weight:700;background:linear-gradient(135deg,var(--a1),var(--a2))}
.toast.on{opacity:1;transform:translate(-50%,0)}
dialog{margin:auto;border:1px solid var(--line2);background:var(--glass);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);color:var(--tx);border-radius:24px;padding:18px;width:min(340px,92vw);text-align:center}
dialog::backdrop{background:rgba(3,5,10,.65);backdrop-filter:blur(4px)}
dialog img{width:100%;aspect-ratio:1;border-radius:16px;background:#fff;padding:10px;display:block;image-rendering:pixelated}
dialog p{font-size:13px;color:var(--mu);margin:10px 0 12px;word-break:break-word;unicode-bidi:plaintext}

.reveal{animation:rise .7s cubic-bezier(.2,.8,.2,1) both}
@keyframes rise{from{opacity:0;transform:translateY(14px)}}
@media (max-width:860px){.hero{grid-template-columns:minmax(0,1fr)}.specs{grid-template-columns:repeat(2,minmax(0,1fr))}
  .spec:nth-child(3n+1){border-inline-start:1px solid var(--line)}.spec:nth-child(2n+1){border-inline-start:0}
  .spec:nth-last-child(-n+3){border-bottom:1px solid var(--line)}.spec:nth-last-child(-n+2){border-bottom:0}}
@media (max-width:560px){.meter{grid-template-columns:1fr;justify-items:center}.cd{width:100%}.apps.on,.shop{grid-template-columns:minmax(0,1fr)}
  .tabs button span{display:none}.chip{display:none}.ring{width:190px;height:190px}}
@media (max-width:380px){.specs{grid-template-columns:minmax(0,1fr)}.spec{border-inline-start:0!important;border-bottom:1px solid var(--line)!important}.spec:last-child{border-bottom:0!important}}
@media (prefers-reduced-motion:reduce){*,*:before,*:after{animation:none!important;transition:none!important}}
</style>
</head>
<body>
<div class="sky" aria-hidden="true"><i></i><i></i><i></i></div>
<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
<linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="<?= $acc1 ?>"/><stop offset="1" stop-color="<?= $acc2 ?>"/></linearGradient>
<symbol id="i-copy" viewBox="0 0 24 24"><rect x="9" y="9" width="11" height="11" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M5 15V6a2 2 0 0 1 2-2h8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
<symbol id="i-qr" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="3.5" width="6" height="6" rx="1"/><rect x="14.5" y="3.5" width="6" height="6" rx="1"/><rect x="3.5" y="14.5" width="6" height="6" rx="1"/></g><path d="M14 14h3v3h-3zM18 18h2.5v2.5H18zM14 19h2v1.5h-2zM18.5 14H20v2.5h-1.5z" fill="currentColor"/></symbol>
<symbol id="i-dl" viewBox="0 0 24 24"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 19h14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
<symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></symbol>
<symbol id="i-eye" viewBox="0 0 24 24"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="1.8"/></symbol>
<symbol id="i-tg" viewBox="0 0 24 24"><path fill="currentColor" d="M21.9 4.6 18.7 19.7c-.2 1.1-.9 1.3-1.8.8l-4.9-3.6-2.4 2.3c-.3.3-.5.5-1 .5l.4-5 9.1-8.2c.4-.4-.1-.6-.6-.2L6.3 13.4 1.5 11.9c-1-.3-1.1-1 .2-1.5L20.5 3.2c.9-.3 1.6.2 1.4 1.4z"/></symbol>
<symbol id="s-id" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="3" y="5" width="18" height="14" rx="3"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.6-1.4 1.7-2 3-2s2.4.6 3 2M14.5 10h3.5M14.5 13.5h2.5"/></g></symbol>
<symbol id="s-st" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.3 7.5 9.5 4.3-1.2 7.5-4.9 7.5-9.5V6z"/><path d="m8.8 12.2 2.2 2.2 4.4-4.6"/></g></symbol>
<symbol id="s-dn" viewBox="0 0 24 24"><path d="M12 4v13m0 0-5-5m5 5 5-5M5 20h14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
<symbol id="s-up" viewBox="0 0 24 24"><path d="M12 20V7m0 0-5 5m5-5 5 5M5 4h14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
<symbol id="s-us" viewBox="0 0 24 24"><path d="M4 19V11M10 19V5M16 19v-6M22 19H2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
<symbol id="s-db" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.8"><ellipse cx="12" cy="6" rx="7.5" ry="3"/><path d="M4.5 6v12c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3V6M4.5 12c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3"/></g></symbol>
<symbol id="s-bt" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="3" y="7" width="16" height="10" rx="2.5"/><path d="M22 11v2M6.5 10.5v3M9.5 10.5v3"/></g></symbol>
<symbol id="s-on" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M5 12.5a10 10 0 0 1 14 0M8 15.5a6 6 0 0 1 8 0"/><circle cx="12" cy="18.5" r="1" fill="currentColor"/><path d="M2 9.5a14 14 0 0 1 20 0"/></g></symbol>
<symbol id="s-cal" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="3.5" y="5" width="17" height="15.5" rx="3"/><path d="M3.5 10h17M8 3v4M16 3v4"/></g></symbol>
</defs></svg>

<main class="wrap">
  <div class="topwrap">
    <header class="top glass">
      <div class="brand"><span class="logo"><svg width="20" height="20"><use href="#s-st"/></svg></span>
        <div style="min-width:0"><small><?= $L('اطلاعات اشتراک', 'Subscription info') ?></small><b><?= $e($botName) ?></b></div></div>
      <span class="chip mono" title="<?= $e($sid) ?>"><?= $e($sid) ?></span>
      <button class="gear" id="gear" aria-expanded="false" aria-controls="menu" aria-label="<?= $L('تنظیمات نمایش', 'Display settings') ?>">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg></button>
    </header>
    <div class="menu glass" id="menu">
      <b><?= $L('حالت نمایش', 'Appearance') ?></b>
      <div class="seg"><?php foreach (['dark' => ['تیره', 'Dark'], 'light' => ['روشن', 'Light'], 'auto' => ['خودکار', 'Auto']] as $k => $v): ?><button class="<?= $mode === $k ? 'on' : '' ?>" data-mode="<?= $k ?>"><?= $L($v[0], $v[1]) ?></button><?php endforeach; ?></div>
      <b><?= $L('زبان', 'Language') ?></b>
      <div class="seg"><button class="<?= $fa ? 'on' : '' ?>" data-lang="fa">فارسی</button><button class="<?= $fa ? '' : 'on' ?>" data-lang="en">English</button></div>
    </div>
  </div>

  <section class="hero">
    <div class="glass card reveal<?= $warn ? ' warn' : '' ?>">
      <div class="who"><div style="min-width:0"><small><?= $L('اشتراک شما', 'Your subscription') ?></small><h1><?= $e($remark) ?></h1></div>
        <span class="pill s-<?= $state[0] ?>"><i></i><?= $e($stateTxt) ?></span></div>
      <div class="meter">
        <div class="ring" role="img" aria-label="<?= $total > 0 ? $L('حجم باقی‌مانده ', 'Remaining ') . $e($SZ($left)) : $L('حجم نامحدود', 'Unlimited data') ?>">
          <svg viewBox="0 0 128 128" width="100%" height="100%"><circle class="tr" cx="64" cy="64" r="54" fill="none" stroke-width="11"/>
            <circle class="fg" cx="64" cy="64" r="54" fill="none" stroke-width="11" stroke-dasharray="<?= $C ?>" stroke-dashoffset="<?= $C ?>" data-to="<?= round($C * (1 - $ring / 100), 2) ?>"/></svg>
          <div class="in"><?php if ($total > 0): ?><b class="num"><?= $N(sub_num($left)) ?></b><span><?= $fa ? sub_unit($left) . ' ' . 'باقی‌مانده' : ((float)$left >= 1073741824 ? 'GB' : 'MB') . ' left' ?></span><?php else: ?><b>∞</b><span><?= $L('حجم نامحدود', 'Unlimited') ?></span><?php endif; ?></div>
        </div>
        <div class="cd">
          <small><?= $L('زمان باقی‌مانده', 'Time left') ?></small>
          <?php if ($expire > 0 && $expire > time()): ?>
          <div class="cd-row num" id="cd" data-end="<?= $expire ?>" data-fa="<?= $fa ? 1 : 0 ?>">
            <div><b data-u="d">–</b><span><?= $L('روز', 'days') ?></span></div><div><b data-u="h">–</b><span><?= $L('ساعت', 'hours') ?></span></div>
            <div><b data-u="m">–</b><span><?= $L('دقیقه', 'min') ?></span></div><div><b data-u="s">–</b><span><?= $L('ثانیه', 'sec') ?></span></div></div>
          <?php else: ?><div class="cd-end"><?= $expire > 0 ? $L('مدت اشتراک تمام شده است', 'This subscription has ended') : $L('بدون محدودیت زمانی', 'No time limit') ?></div><?php endif; ?>
        </div>
      </div>
      <div class="use">
        <div class="use-h"><span><?= $L('مصرف شده', 'Used') ?> <b class="num"><?= $SZ($used) ?></b></span><span><?= $total > 0 ? $L('از', 'of') . ' <b class="num">' . $SZ($total) . '</b>' : $L('نامحدود', 'Unlimited') ?></span></div>
        <div class="bar"><i data-w="<?= round($total > 0 ? $pct : 0, 1) ?>"></i></div>
      </div>
      <div class="mini">
        <div><svg width="16" height="16"><use href="#s-dn"/></svg><span><?= $L('دانلود', 'Down') ?></span><b class="num"><?= $SZ($st['down']) ?></b></div>
        <div><svg width="16" height="16"><use href="#s-up"/></svg><span><?= $L('آپلود', 'Up') ?></span><b class="num"><?= $SZ($st['up']) ?></b></div>
        <div><svg width="16" height="16"><use href="#s-cal"/></svg><span><?= $L('پایان', 'Ends') ?></span><b class="num"><?= $expire > 0 ? ($fa ? sub_fa(jdate('Y/m/d', $expire)) : date('Y-m-d', $expire)) : '∞' ?></b></div>
      </div>
    </div>

    <div class="glass card qrcard reveal" style="animation-delay:.08s">
      <span class="lbl"><?= $L('اسکن کنید یا لینک را کپی کنید', 'Scan or copy the link') ?></span>
      <div class="qrbox"><img src="<?= $e($self) ?>&amp;view=1&amp;qr=sub" alt="<?= $L('کیوآر کد لینک اشتراک', 'Subscription QR code') ?>" width="220" height="220"></div>
      <p><?= $L('با برنامه VPN خود اسکن کنید؛ همه کانفیگ‌ها خودکار اضافه و به‌روز می‌شوند.', 'Scan it in your VPN app; every config is added and kept up to date.') ?></p>
      <div class="link"><code><?= $e($subUrl) ?></code><button class="btn btn-a" onclick="cp(<?= $e(json_encode($subUrl)) ?>)"><svg width="16" height="16"><use href="#i-copy"/></svg><?= $L('کپی', 'Copy') ?></button></div>
      <?php if ($quick[1]): ?><a class="btn btn-g btn-w" href="<?= $e($quick[1]) ?>"><svg width="17" height="17"><use href="#i-plus"/></svg><?= $L('افزودن به ', 'Add to ') . $e($quick[0]) ?></a><?php endif; ?>
    </div>
  </section>

  <h2><?= $L('مشخصات سرویس', 'Service details') ?></h2>
  <section class="glass specs reveal" style="animation-delay:.14s">
    <?php
    $specs = [
        ['s-id', $L('شناسه اشتراک', 'Subscription ID'), '<span class="mono" dir="ltr">' . $e($sid) . '</span>'],
        ['s-st', $L('وضعیت', 'Status'), '<span style="color:var(' . ($state[0] === 'on' ? '--ok' : (in_array($state[0], ['hold', 'unknown'], true) ? '--wa' : '--bad')) . ')">' . $e($stateTxt) . '</span>'],
        ['s-dn', $L('دانلود', 'Downloaded'), '<span class="num">' . $SZ($st['down']) . '</span>'],
        ['s-up', $L('آپلود', 'Uploaded'), '<span class="num">' . $SZ($st['up']) . '</span>'],
        ['s-us', $L('مصرف کل', 'Usage'), '<span class="num">' . $SZ($used) . ($total > 0 ? ' <small style="color:var(--mu)">(' . $N((string)round($pct)) . '%)</small>' : '') . '</span>'],
        ['s-db', $L('حجم کل', 'Total quota'), $total > 0 ? '<span class="num">' . $SZ($total) . '</span>' : $L('نامحدود', 'Unlimited')],
        ['s-bt', $L('باقی‌مانده', 'Remaining'), $total > 0 ? '<span class="num">' . $SZ($left) . '</span>' : $L('نامحدود', 'Unlimited')],
        ['s-on', $L('آخرین اتصال', 'Last online'), $st['online'] > 0 ? $e($AGO($st['online'])) : '—'],
        ['s-cal', $L('تاریخ انقضا', 'Expiry'), $expire > 0 ? '<span class="num">' . $DT($expire) . '</span>' : $L('نامحدود', 'Never')],
    ];
    foreach ($specs as [$ic, $k, $v]): ?>
    <div class="spec"><span class="ic"><svg width="19" height="19"><use href="#<?= $ic ?>"/></svg></span><div style="min-width:0"><span><?= $k ?></span><b><?= $v ?></b></div></div>
    <?php endforeach; ?>
  </section>

  <h2><?= $L('کانفیگ‌ها', 'Configs') ?> <small><?= $N((string)count($links)) ?> <?= $L('مورد', 'total') ?></small></h2>
  <section class="cfgs">
    <?php if (!$links): ?><div class="glass empty"><?= $L('کانفیگی برای نمایش نیست. اگر اشتراک تازه تمدید شده، چند دقیقه بعد دوباره باز کنید.', 'No configs to show yet. If you just renewed, open this page again in a few minutes.') ?></div><?php endif; ?>
    <?php foreach ($links as $i => $l): $t = sub_tags($l); $cn = sub_link_name($l) ?: ($remark . (count($links) > 1 ? ' #' . ($i + 1) : '')); ?>
    <article class="glass cfg reveal" style="animation-delay:<?= min(0.5, 0.2 + $i * 0.05) ?>s">
      <span class="nm"><?= $e($cn) ?></span>
      <div class="tags"><?php foreach ($t['tags'] as $j => $tg): ?><span class="tag<?= $j === 0 ? ' p' : '' ?>"><?= $e($tg) ?></span><?php endforeach; ?><?php if ($t['addr']): ?><span class="tag"><?= $e($t['addr']) ?></span><?php endif; ?></div>
      <div class="raw mono" id="raw<?= $i ?>"><?= $e($l) ?></div>
      <div class="acts">
        <button class="btn btn-a" onclick="cp(<?= $e(json_encode($l)) ?>)"><svg width="16" height="16"><use href="#i-copy"/></svg><?= $L('کپی کانفیگ', 'Copy config') ?></button>
        <button class="btn btn-g btn-i" onclick="qr(<?= $i ?>,<?= $e(json_encode($cn)) ?>)" aria-label="<?= $L('کیوآر کد', 'QR code') ?>"><svg width="18" height="18"><use href="#i-qr"/></svg></button>
        <button class="btn btn-g btn-i" onclick="this.parentNode.previousElementSibling.classList.toggle('open')" aria-label="<?= $L('نمایش کامل', 'Show all') ?>"><svg width="18" height="18"><use href="#i-eye"/></svg></button>
      </div>
    </article>
    <?php endforeach; ?>
    <?php if (count($links) > 1): ?><button class="btn btn-g btn-w" onclick="cp(<?= $e(json_encode(implode("\n", $links))) ?>)"><svg width="16" height="16"><use href="#i-copy"/></svg><?= $L('کپی همه کانفیگ‌ها', 'Copy all configs') ?></button><?php endif; ?>
  </section>

  <h2><?= $L('نصب و افزودن با یک لمس', 'Install and add in one tap') ?></h2>
  <div class="tabs" role="tablist">
    <?php foreach ($osNames as $k => $n): ?><button role="tab" aria-selected="<?= $k === $os ? 'true' : 'false' ?>" data-os="<?= $k ?>" aria-label="<?= $L($n[0], $n[1]) ?>"><svg width="19" height="19" viewBox="0 0 24 24"><?= $osIcon[$k] ?></svg><span><?= $L($n[0], $n[1]) ?></span></button><?php endforeach; ?>
  </div>
  <?php foreach ($import as $k => $list): ?>
  <div class="apps<?= $k === $os ? ' on' : '' ?>" data-os="<?= $k ?>" role="tabpanel">
    <?php foreach ($list as [$name, $deep, $dl]): ?>
    <div class="glass app"><span class="ai"><?= $e(mb_substr($name, 0, 1)) ?></span>
      <div class="an"><b><?= $e($name) ?></b><small><?= $deep ? $L('نصب کنید، بعد «افزودن» را بزنید', 'Install it, then tap Add') : $L('لینک را کپی و در برنامه وارد کنید', 'Copy the link into the app') ?></small></div>
      <div class="aa"><a class="btn btn-g btn-i" href="<?= $e($dl) ?>" target="_blank" rel="noopener" aria-label="<?= $L('دانلود ', 'Download ') . $e($name) ?>"><svg width="18" height="18"><use href="#i-dl"/></svg></a>
      <?php if ($deep): ?><a class="btn btn-a" href="<?= $e($deep) ?>"><?= $L('افزودن', 'Add') ?></a><?php else: ?><button class="btn btn-a" onclick="cp(<?= $e(json_encode($subUrl)) ?>)"><?= $L('کپی', 'Copy') ?></button><?php endif; ?></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>

  <?php if ($apps): ?>
  <h2><?= $L('برنامه‌های پیشنهادی ما', 'Our recommended apps') ?></h2>
  <div class="shop">
    <?php foreach ($apps as $a): ?>
    <a class="glass app" href="<?= $e($a['link']) ?>" target="_blank" rel="noopener"><span class="ai"><svg width="20" height="20"><use href="#i-dl"/></svg></span>
      <div class="an"><b style="direction:auto"><?= $e($a['title']) ?></b><small dir="ltr" style="text-align:start"><?= $e(parse_url($a['link'], PHP_URL_HOST)) ?></small></div></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($botLink): ?>
  <div class="foot">
    <a class="btn btn-a" href="<?= $e($botLink) ?>" target="_blank" rel="noopener"><svg width="19" height="19"><use href="#i-tg"/></svg><?= $L('تمدید و خرید', 'Renew or buy') ?></a>
    <a class="btn btn-g glass" href="<?= $e($botLink) ?>" target="_blank" rel="noopener"><svg width="19" height="19"><use href="#i-tg"/></svg><?= $L('پشتیبانی', 'Support') ?></a>
  </div>
  <?php endif; ?>
  <p class="note"><?= $L('این لینک را به کسی ندهید؛ هرکس آن را داشته باشد از حجم شما استفاده می‌کند.', 'Keep this link private: anyone who has it uses your data.') ?></p>
</main>

<dialog id="qd"><img id="qi" alt=""><p id="qt"></p><button class="btn btn-g" style="width:100%" onclick="qd.close()"><?= $L('بستن', 'Close') ?></button></dialog>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>
var Q=<?= json_encode($self) ?>,FA=<?= $fa ? 'true' : 'false' ?>;
function fa(n){n=String(n);return FA?n.replace(/\d/g,function(d){return"۰۱۲۳۴۵۶۷۸۹"[d]}):n}
function toast(m){var t=document.getElementById('toast');t.textContent=m;t.classList.add('on');clearTimeout(t._h);t._h=setTimeout(function(){t.classList.remove('on')},1700)}
function cp(s){function ok(){toast(FA?'کپی شد ✓':'Copied ✓')}
  if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(s).then(ok,fb)}else fb();
  function fb(){var a=document.createElement('textarea');a.value=s;a.style.position='fixed';a.style.opacity='0';document.body.appendChild(a);a.select();try{document.execCommand('copy');ok()}catch(e){toast(FA?'کپی نشد؛ دستی انتخاب کنید':'Copy failed, select it by hand')}a.remove()}}
var qd=document.getElementById('qd');
function qr(k,t){var i=document.getElementById('qi');i.src=Q+'&view=1&qr='+k;i.alt='QR';document.getElementById('qt').textContent=t;qd.showModal?qd.showModal():qd.setAttribute('open','')}
qd.addEventListener('click',function(e){if(e.target===qd)qd.close()});
document.querySelectorAll('.tabs button').forEach(function(b){b.onclick=function(){
  document.querySelectorAll('.tabs button').forEach(function(x){x.setAttribute('aria-selected',x===b)});
  document.querySelectorAll('.apps').forEach(function(p){p.classList.toggle('on',p.dataset.os===b.dataset.os)})}});
// settings menu
var gear=document.getElementById('gear'),menu=document.getElementById('menu');
gear.onclick=function(e){e.stopPropagation();var o=menu.classList.toggle('on');gear.setAttribute('aria-expanded',o)};
document.addEventListener('click',function(e){if(!menu.contains(e.target)){menu.classList.remove('on');gear.setAttribute('aria-expanded',false)}});
function ck(k,v){document.cookie=k+'='+v+';path=/;max-age=31536000;samesite=lax'}
menu.querySelectorAll('[data-mode]').forEach(function(b){b.onclick=function(){var m=b.dataset.mode,d=document.documentElement;ck('submode',m);d.dataset.pref=m;
  d.dataset.mode=m==='auto'?(matchMedia('(prefers-color-scheme: light)').matches?'light':'dark'):m;
  menu.querySelectorAll('[data-mode]').forEach(function(x){x.classList.toggle('on',x===b)})}});
menu.querySelectorAll('[data-lang]').forEach(function(b){b.onclick=function(){ck('sublang',b.dataset.lang);var u=new URL(location.href);u.searchParams.delete('lang');location.href=u}});
// ring, bar, countdown
requestAnimationFrame(function(){setTimeout(function(){var c=document.querySelector('.ring .fg');c.style.strokeDashoffset=c.dataset.to;
  var b=document.querySelector('.bar i');if(b)b.style.width=b.dataset.w+'%'},80)});
var cd=document.getElementById('cd');
if(cd){var end=+cd.dataset.end*1000,u={};cd.querySelectorAll('[data-u]').forEach(function(x){u[x.dataset.u]=x});
  (function tick(){var s=Math.max(0,Math.floor((end-Date.now())/1000));
    u.d.textContent=fa(Math.floor(s/86400));u.h.textContent=fa(('0'+Math.floor(s%86400/3600)).slice(-2));
    u.m.textContent=fa(('0'+Math.floor(s%3600/60)).slice(-2));u.s.textContent=fa(('0'+s%60).slice(-2));
    if(s>0)setTimeout(tick,1000)})()}
</script>
<!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body>
</html>
<?php
exit;

/* ---------- helpers ---------- */
function sub_fail($msg)
{
    http_response_code(404);
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html') === false) { header('Content-Type: text/plain; charset=utf-8'); exit(''); }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>اشتراک پیدا نشد</title>'
       . '<style>@font-face{font-family:IRANSans;src:url(../assets/IRANSans.ttf)}body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:IRANSans,Tahoma,sans-serif;background:#0b0f17;color:#e8edf6;padding:16px}'
       . 'div{max-width:360px;text-align:center;background:#151c2b;border:1px solid #232c3f;border-radius:20px;padding:28px 22px}b{display:block;font-size:17px;margin-bottom:8px}p{color:#8b97ad;font-size:14px;line-height:1.8}'
       . '@media (prefers-color-scheme:light){body{background:#eef2f7;color:#141a26}div{background:#fff;border-color:#dfe5ee}}</style></head>'
       . '<body><div><b>اشتراک پیدا نشد</b><p>' . htmlspecialchars($msg) . '</p></div></body></html>';
    exit;
}
function sub_clean_remark($r)
{
    $r = preg_replace('/\s*\(📊.*?\|📆.*?\)\s*/u', '', (string)$r);
    return trim($r) !== '' ? trim($r) : (string)$r;
}
function sub_fa($s) { return strtr((string)$s, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', '.' => '٫']); }
function sub_num($b)
{
    $b = (float)$b;
    if ($b >= 1073741824) { $v = $b / 1073741824; return $v >= 100 ? (string)round($v) : rtrim(rtrim(number_format($v, $v >= 10 ? 1 : 2, '.', ''), '0'), '.'); }
    return (string)round($b / 1048576);
}
function sub_unit($b) { return (float)$b >= 1073741824 ? 'گیگ' : 'مگ'; }
function sub_size($b, $fa = true) { return sub_num($b) . ' ' . ($fa ? sub_unit($b) . 'ابایت' : ((float)$b >= 1073741824 ? 'GB' : 'MB')); }
function sub_ago($ts)
{
    $d = time() - (int)$ts;
    if ($d < 120) return 'همین الان';
    if ($d < 3600) return sub_fa((string)floor($d / 60)) . ' دقیقه پیش';
    if ($d < 86400) return sub_fa((string)floor($d / 3600)) . ' ساعت پیش';
    return sub_fa((string)floor($d / 86400)) . ' روز پیش';
}
/** Put a display name on a config (the part after #, or "ps" for vmess). */
function sub_rename($link, $name)
{
    if (stripos($link, 'vmess://') === 0) {
        $j = json_decode(base64_decode(substr($link, 8)), true);
        if (is_array($j)) { $j['ps'] = $name; return 'vmess://' . base64_encode(json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); }
        return $link;
    }
    if (preg_match('~^https?://~i', $link)) return $link;
    return preg_replace('/#.*$/s', '', $link) . '#' . rawurlencode($name);
}
/** Protocol / transport / security badges and the address for a config. */
function sub_tags($link)
{
    $scheme = strtolower((string)strtok($link, ':'));
    $names = ['vless' => 'VLESS', 'vmess' => 'VMess', 'trojan' => 'Trojan', 'ss' => 'Shadowsocks', 'hysteria2' => 'Hysteria2', 'hy2' => 'Hysteria2',
              'hysteria' => 'Hysteria', 'tuic' => 'TUIC', 'wireguard' => 'WireGuard', 'wg' => 'WireGuard', 'socks' => 'SOCKS', 'http' => 'HTTP', 'https' => 'HTTPS'];
    $tags = [$names[$scheme] ?? strtoupper($scheme)];
    $addr = '';
    if ($scheme === 'vmess') {
        $j = json_decode(base64_decode(substr($link, 8)), true) ?: [];
        if (!empty($j['net'])) $tags[] = $j['net'];
        if (!empty($j['tls']) && $j['tls'] !== 'none') $tags[] = $j['tls'];
        $addr = ($j['add'] ?? '') . ':' . ($j['port'] ?? '');
    } else {
        $p = parse_url($link) ?: [];
        parse_str($p['query'] ?? '', $q);
        if (!empty($q['type']) && $q['type'] !== 'tcp' || (!empty($q['type']) && !empty($q['headerType']) && $q['headerType'] !== 'none')) $tags[] = $q['type'] . (!empty($q['headerType']) && $q['headerType'] !== 'none' ? '+' . $q['headerType'] : '');
        elseif (!empty($q['type'])) $tags[] = 'tcp';
        $sec = $q['security'] ?? '';
        if ($sec !== '' && $sec !== 'none') $tags[] = $sec;
        if (!empty($q['flow'])) $tags[] = 'vision';
        if ($scheme === 'ss' && empty($p['host']) && preg_match('~@([^:/?#]+):(\d+)~', base64_decode(preg_replace('/[#?].*$/', '', substr($link, 5))) ?: '', $m)) $addr = $m[1] . ':' . $m[2];
        else $addr = ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
    }
    return ['tags' => $tags, 'addr' => $addr !== ':' ? $addr : ''];
}
/** The name a config carries after # (or "ps" for vmess). */
function sub_link_name($link)
{
    if (stripos($link, 'vmess://') === 0) { $j = json_decode(base64_decode(substr($link, 8)), true); return trim((string)($j['ps'] ?? '')); }
    $p = strpos($link, '#');
    return $p === false ? '' : trim(rawurldecode(substr($link, $p + 1)));
}
