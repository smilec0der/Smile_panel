<?php
/**
 * v58: panel of an app reseller (own login). Creates app users on the servers the bot owner allowed,
 * pays from the reseller wallet (with credit), renews, removes unused users with a refund, manages
 * devices, own dedicated servers, brand shown in the app and reads the owner's notifications.
 */
include "../baseInfo.php";
include "../config.php";
if ($connection->connect_error) { http_response_code(500); exit('error'); }
$connection->set_charset("utf8mb4");
require_once __DIR__ . '/ov_app.php';
if (!app_allowed()) { http_response_code(404); exit('not found'); }
app_schema();

$https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_name('OVRS' . (int)OVERAL_TENANT_ID);
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store');

$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
function rs_num($n) { return strtr((string)$n, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']); }
function rs_money($n) { return rs_num(number_format((int)$n)); }
function rs_en($s) { return strtr((string)$s, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', ',' => '', '٬' => '']); }
function rs_int($k, $d = 0) { $v = preg_replace('/[^0-9\-]/', '', rs_en($_POST[$k] ?? '')); return $v === '' ? $d : (int)$v; }
function rs_str($k, $max = 190) { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }
function rs_date($ts) { return $ts ? rs_num(function_exists('jdate') ? jdate('Y/m/d', (int)$ts) : date('Y/m/d', (int)$ts)) : '—'; }
function rs_ago($ts) { $d = time() - (int)$ts; if (!$ts) return 'هرگز'; if ($d < 120) return 'همین الان'; if ($d < 3600) return rs_num(intdiv($d, 60)) . ' دقیقه پیش'; if ($d < 86400) return rs_num(intdiv($d, 3600)) . ' ساعت پیش'; return rs_num(intdiv($d, 86400)) . ' روز پیش'; }
function rs_flash($t, $m) { $_SESSION['rsf'][] = [$t, $m]; }
function rs_back($q = '') { header('Location: app_reseller.php' . ($q ? '?' . $q : '')); exit; }
if (empty($_SESSION['rcsrf'])) $_SESSION['rcsrf'] = bin2hex(random_bytes(16));
$csrf = '<input type="hidden" name="csrf" value="' . $_SESSION['rcsrf'] . '">';

/* ---------------------------------------------------------------- login */
if (($_GET['p'] ?? '') === 'out') { $_SESSION = []; session_destroy(); rs_back(); }
$me = !empty($_SESSION['rid']) ? app_reseller((int)$_SESSION['rid']) : null;
if (!$me) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $key = 'rsl_' . preg_replace('/[^0-9a-f.:]/', '', $_SERVER['REMOTE_ADDR'] ?? '');
        $tries = (int)app_setting($key, '0');
        $u = strtolower(rs_str('u', 64)); $r = app_q1("SELECT * FROM app_resellers WHERE username=?", 's', $u);
        if ($tries > 20) $err = 'تعداد تلاش زیاد است؛ کمی بعد امتحان کنید.';
        elseif (!$r || !password_verify((string)($_POST['pw'] ?? ''), $r['pass'])) { $err = 'نام کاربری یا رمز اشتباه است.'; app_setting_put($key, (string)($tries + 1)); }
        elseif (!(int)$r['active']) $err = 'حساب نمایندگی شما غیرفعال است.';
        else { session_regenerate_id(true); $_SESSION['rid'] = (int)$r['id']; app_q("UPDATE app_resellers SET last_login=? WHERE id=?", 'ii', time(), (int)$r['id']); app_setting_put($key, '0'); rs_back(); }
    }
    rs_head('ورود نمایندگان', null);
    echo '<main class="login"><div class="lg-card"><div class="logo big">' . rs_logo(null) . '</div><h1>پنل نمایندگان</h1><p class="mu">' . $e(app_brand_name()) . '</p>'
       . ($err ? '<div class="fl bad">' . $e($err) . '</div>' : '')
       . '<form method="post"><input name="u" dir="ltr" placeholder="نام کاربری" required autocomplete="username"><input name="pw" type="password" dir="ltr" placeholder="رمز عبور" required autocomplete="current-password"><button class="btn pri">ورود</button></form></div></main>';
    rs_foot(); exit;
}
if (!(int)$me['active']) { $_SESSION = []; session_destroy(); rs_back(); }

$rid = (int)$me['id'];
$pr = app_r_prices($me);
$brand = app_r_brand($me);
$allowed = app_r_plans_allowed($me);
$srvPlans = $allowed ? app_q("SELECT p.id, p.title, s.title stitle, s.flag FROM server_plans p LEFT JOIN server_info s ON s.id=p.server_id WHERE p.id IN (" . implode(',', $allowed) . ") ORDER BY p.server_id") : [];
$rplans = app_q("SELECT * FROM app_rplans WHERE reseller_id IN (0, ?) AND active=1 ORDER BY sort, id", 'i', $rid);
$block = app_r_block($me);

/* ---------------------------------------------------------------- actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['rcsrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('درخواست نامعتبر؛ صفحه را دوباره باز کنید.'); }
    $a = $_POST['a'] ?? ''; $ret = (string)($_POST['ret'] ?? '');
    try {
        $own = function ($accId) use ($rid) { $x = app_q1("SELECT a.*, o.remark, o.token, o.expire_date, o.server_id FROM app_accounts a LEFT JOIN orders_list o ON o.id=a.order_id WHERE a.id=? AND a.reseller_id=?", 'ii', (int)$accId, $rid); if (!$x) throw new RuntimeException('کاربر پیدا نشد.'); return $x; };
        if (in_array($a, ['create', 'extend', 'delete'], true) && $block) throw new RuntimeException($block);
        if ($a === 'create') {
            $cnt = (int)(app_q1("SELECT COUNT(*) n FROM app_accounts WHERE reseller_id=?", 'i', $rid)['n'] ?? 0);
            if ((int)$me['max_users'] && $cnt >= (int)$me['max_users']) throw new RuntimeException('به سقف ساخت کاربر (' . rs_num($me['max_users']) . ') رسیده‌اید.');
            $sp = rs_int('srv'); if (!in_array($sp, $allowed, true)) throw new RuntimeException('سرور را انتخاب کنید.');
            if (($_POST['kind'] ?? '') === 'plan') {
                if ($me['mode'] === 'custom') throw new RuntimeException('ساخت با پلن برای شما فعال نیست.');
                $pl = null; foreach ($rplans as $x) if ((int)$x['id'] === rs_int('plan')) $pl = $x;
                if (!$pl) throw new RuntimeException('پلن را انتخاب کنید.');
                [$gb, $days, $dev, $base, $title] = [(int)$pl['gb'], (int)$pl['days'], (int)$pl['devices'], (int)$pl['price'], $pl['title'] ?: ($pl['gb'] . 'GB')];
            } else {
                if ($me['mode'] === 'plans') throw new RuntimeException('ساخت دلخواه برای شما فعال نیست.');
                $gb = rs_int('gb'); $days = rs_int('days'); $dev = max(1, rs_int('dev', 1));
                if ($gb < 1 || $days < 1) throw new RuntimeException('حجم و مدت را درست وارد کنید.');
                $base = $gb * $pr['gb'] + $days * $pr['day']; $title = 'دلخواه';
            }
            if ((int)$me['max_gb'] && $gb > (int)$me['max_gb']) throw new RuntimeException('حداکثر حجم هر کاربر ' . rs_num($me['max_gb']) . ' گیگ است.');
            if ((int)$me['max_days'] && $days > (int)$me['max_days']) throw new RuntimeException('حداکثر مدت هر کاربر ' . rs_num($me['max_days']) . ' روز است.');
            if ((int)$me['max_dev'] && $dev > (int)$me['max_dev']) throw new RuntimeException('حداکثر دستگاه هر کاربر ' . rs_num($me['max_dev']) . ' است.');
            $user = strtolower(preg_replace('/[^A-Za-z0-9_\-]/', '', rs_str('user', 32))); $pass = rs_str('pass', 32);
            if ($user !== '' && (strlen($user) < 3 || app_q1("SELECT 1 x FROM app_accounts WHERE username=?", 's', $user))) throw new RuntimeException('این نام کاربری قابل استفاده نیست یا قبلاً گرفته شده.');
            $final = app_r_final($me, $base);
            if (!app_r_wallet($rid, -$final, 'ساخت کاربر ' . ($user ?: '') . ' (' . $title . ')')) throw new RuntimeException('موجودی کافی نیست (موجودی + سقف اعتبار).');
            $cfg = ov_make_config($sp, $gb, $days * 86400, 'r' . $rid, 'r' . $rid);
            if (!$cfg) { app_r_wallet($rid, $final, 'برگشت — ساخت کاربر ناموفق', true); throw new RuntimeException('ساخت کانفیگ روی سرور ناموفق بود؛ مبلغ برگشت داده شد.'); }
            $oid = (int)(app_q1("SELECT id FROM orders_list WHERE remark=? ORDER BY id DESC LIMIT 1", 's', $cfg['remark'])['id'] ?? 0);
            $acc = app_account_for_order($oid);
            app_q("UPDATE app_accounts SET reseller_id=?, paid=?, max_dev=?, gb=?, note=?" . ($user !== '' ? ", username='" . app_db()->real_escape_string($user) . "'" : '') . ($pass !== '' ? ", pass='" . app_db()->real_escape_string($pass) . "'" : '') . " WHERE id=?",
                'iiiisi', $rid, $final, $dev, $gb, rs_str('note', 190), (int)$acc['id']);
            rs_flash('ok', 'کاربر ساخته شد و ' . rs_money($final) . ' تومان از کیف پول کسر شد.');
            rs_back('p=user&id=' . (int)$acc['id']);
        } elseif ($a === 'extend') {
            if ($me['level'] === 'view') throw new RuntimeException('دسترسی ندارید.');
            $x = $own(rs_int('id'));
            if (($_POST['kind'] ?? '') === 'plan') {
                $pl = null; foreach ($rplans as $y) if ((int)$y['id'] === rs_int('plan')) $pl = $y;
                if (!$pl) throw new RuntimeException('پلن را انتخاب کنید.');
                [$gb, $days, $base] = [(int)$pl['gb'], (int)$pl['days'], (int)$pl['price']];
            } else {
                $gb = max(0, rs_int('gb')); $days = max(0, rs_int('days'));
                if (!$gb && !$days) throw new RuntimeException('حجم یا روز اضافه را وارد کنید.');
                $base = $gb * $pr['extra'] + $days * $pr['day'];
            }
            if ((int)$me['max_gb'] && (int)$x['gb'] + $gb > (int)$me['max_gb'] * 4) throw new RuntimeException('حجم این کاربر بیش از حد مجاز می‌شود.');
            $final = app_r_final($me, $base);
            if (!app_r_wallet($rid, -$final, 'تمدید ' . $x['username'])) throw new RuntimeException('موجودی کافی نیست.');
            if (!app_order_extend((int)$x['order_id'], $gb, $days)) { app_r_wallet($rid, $final, 'برگشت — تمدید ناموفق', true); throw new RuntimeException('تمدید روی سرور ناموفق بود؛ مبلغ برگشت داده شد.'); }
            app_q("UPDATE app_accounts SET paid=paid+?, gb=gb+?, status=1 WHERE id=?", 'iii', $final, $gb, (int)$x['id']);
            rs_flash('ok', 'تمدید شد؛ ' . rs_money($final) . ' تومان کسر شد.');
        } elseif ($a === 'delete') {
            if ($me['level'] !== 'full') throw new RuntimeException('سطح دسترسی شما اجازه حذف نمی‌دهد.');
            $x = $own(rs_int('id'));
            $u = app_order_usage(app_q1("SELECT * FROM orders_list WHERE id=?", 'i', (int)$x['order_id']) ?: []);
            if ($u === null) throw new RuntimeException('مصرف این کاربر خوانده نشد؛ کمی بعد دوباره امتحان کنید.');
            if ($u['used'] >= 1048576) throw new RuntimeException('فقط کاربری که کمتر از ۱ مگابایت مصرف کرده قابل حذف است.');
            app_order_delete((int)$x['order_id']);
            app_q("DELETE FROM app_devices WHERE account_id=?", 'i', (int)$x['id']); app_q("DELETE FROM app_accounts WHERE id=?", 'i', (int)$x['id']);
            if ((int)$x['paid'] > 0) app_r_wallet($rid, (int)$x['paid'], 'برگشت وجه — حذف ' . $x['username'], true);
            rs_flash('ok', 'کاربر حذف شد' . ((int)$x['paid'] > 0 ? ' و ' . rs_money($x['paid']) . ' تومان به کیف پول برگشت.' : '.'));
            rs_back('p=users');
        } elseif ($a === 'pass') {
            if ($me['level'] === 'view') throw new RuntimeException('دسترسی ندارید.');
            $x = $own(rs_int('id')); $np = rs_str('pass', 32) ?: app_rand(8);
            app_q("UPDATE app_accounts SET pass=? WHERE id=?", 'si', $np, (int)$x['id']); app_q("DELETE FROM app_devices WHERE account_id=? AND status<>'banned'", 'i', (int)$x['id']);
            rs_flash('ok', 'رمز جدید ثبت شد و دستگاه‌ها خارج شدند.');
        } elseif ($a === 'kick') {
            $x = $own(rs_int('id')); app_q("DELETE FROM app_devices WHERE id=? AND account_id=?", 'ii', rs_int('dev'), (int)$x['id']); rs_flash('ok', 'دستگاه خارج شد.');
        } elseif ($a === 'toggle') {
            if ($me['level'] === 'view') throw new RuntimeException('دسترسی ندارید.');
            $x = $own(rs_int('id')); app_q("UPDATE app_accounts SET status=1-status WHERE id=?", 'i', (int)$x['id']); rs_flash('ok', 'ذخیره شد.');
        } elseif ($a === 'srv') {
            $sid = rs_int('id'); $n = (int)(app_q1("SELECT COUNT(*) n FROM app_servers WHERE reseller_id=?", 'i', $rid)['n'] ?? 0);
            $name = rs_str('name', 120); $link = trim((string)($_POST['link'] ?? ''));
            if ($name === '' || !preg_match('#^(vless|vmess|trojan|ss|socks|hysteria2|hy2|tuic|wireguard)://#i', $link)) throw new RuntimeException('نام و لینک کانفیگ معتبر وارد کنید.');
            if ($sid) app_q("UPDATE app_servers SET name=?, country=?, link=? WHERE id=? AND reseller_id=?", 'sssii', $name, strtoupper(substr(preg_replace('/[^A-Za-z]/', '', rs_str('cc', 2)), 0, 2)), $link, $sid, $rid);
            else { if ($n >= (int)$me['max_servers']) throw new RuntimeException((int)$me['max_servers'] ? 'به سقف سرور (' . rs_num($me['max_servers']) . ') رسیده‌اید.' : 'ساخت سرور برای شما فعال نیست.');
                app_q("INSERT INTO app_servers (kind, name, country, link, mult, active, sort, reseller_id) VALUES ('paid',?,?,?,1,1,0,?)", 'sssi', $name, strtoupper(substr(preg_replace('/[^A-Za-z]/', '', rs_str('cc', 2)), 0, 2)), $link, $rid); }
            rs_flash('ok', 'سرور ذخیره شد.');
        } elseif ($a === 'srv_tgl') { app_q("UPDATE app_servers SET active=1-active WHERE id=? AND reseller_id=?", 'ii', rs_int('id'), $rid); rs_flash('ok', 'ذخیره شد.'); }
        elseif ($a === 'srv_del') { app_q("DELETE FROM app_servers WHERE id=? AND reseller_id=?", 'ii', rs_int('id'), $rid); rs_flash('ok', 'حذف شد.'); }
        elseif ($a === 'brand') {
            $url = function ($k) { $v = rs_str($k, 255); if ($v === '') return ''; if (!preg_match('#^(https?|tg)://#i', $v)) $v = 'https://' . $v; return $v; };
            $b = ['name' => rs_str('name', 40), 'support' => $url('support'), 'buy' => $url('buy'), 'tutorial' => $url('tutorial'), 'channel' => $url('channel'), 'phone' => rs_str('phone', 30), 'logo' => $brand['logo'] ?? ''];
            $f = $_FILES['logo'] ?? null;
            if ($f && $f['error'] === 0) {
                if ($f['size'] > 512000) throw new RuntimeException('لوگو باید کمتر از ۵۰۰ کیلوبایت باشد.');
                $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][@getimagesize($f['tmp_name'])['mime'] ?? ''] ?? '';
                if (!$ext) throw new RuntimeException('لوگو باید PNG، JPG یا WEBP باشد.');
                $nm = 'rl_' . bin2hex(random_bytes(5)) . '.' . $ext; move_uploaded_file($f['tmp_name'], app_files_dir() . '/' . $nm);
                if (!empty($b['logo'])) @unlink(app_files_dir() . '/' . basename($b['logo'])); $b['logo'] = $nm;
            }
            app_q("UPDATE app_resellers SET brand=? WHERE id=?", 'si', json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $rid);
            if (($p1 = (string)($_POST['np'] ?? '')) !== '') {
                if (!password_verify((string)($_POST['op'] ?? ''), $me['pass'])) throw new RuntimeException('رمز فعلی اشتباه است.');
                if (strlen($p1) < 6) throw new RuntimeException('رمز جدید حداقل ۶ حرف باشد.');
                app_q("UPDATE app_resellers SET pass=? WHERE id=?", 'si', password_hash($p1, PASSWORD_DEFAULT), $rid);
            }
            rs_flash('ok', 'ذخیره شد. کاربرانتان در اتصال بعدی برند شما را در برنامه می‌بینند.');
        }
    } catch (Throwable $ex) { rs_flash('bad', $ex->getMessage()); }
    rs_back($ret);
}

/* ---------------------------------------------------------------- pages */
$p = $_GET['p'] ?? 'dash';
$now = time();
$notes = app_q("SELECT * FROM app_rnotes WHERE reseller_id IN (0, ?) ORDER BY id DESC LIMIT 30", 'i', $rid);
$unread = count(array_filter($notes, fn($n) => (int)$n['id'] > (int)$me['note_seen']));
if ($p === 'notes' && $notes) app_q("UPDATE app_resellers SET note_seen=? WHERE id=?", 'ii', (int)$notes[0]['id'], $rid);

function rs_logo($me)
{
    $b = $me ? app_r_brand($me) : [];
    if (!empty($b['logo'])) return '<img src="app_dl.php?img=' . rawurlencode($b['logo']) . '" alt="">';
    $n = ($b['name'] ?? '') ?: app_brand_name();
    return htmlspecialchars(mb_substr($n, 0, 1));
}
function rs_head($title, $me, $p = '', $unread = 0)
{
    $c = app_cfg();
    $a = preg_match('/^#[0-9a-fA-F]{6}$/', $c['accent']) ? $c['accent'] : '#7C5CFF';
    $b = preg_match('/^#[0-9a-fA-F]{6}$/', $c['accent2']) ? $c['accent2'] : '#12D6C5';
    ?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= htmlspecialchars($title) ?></title><meta name="theme-color" content="#05061A">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;700;800;900&display=swap">
<style>
:root{--a:<?= $a ?>;--b:<?= $b ?>;--bg:#05061A;--card:rgba(255,255,255,.055);--line:rgba(255,255,255,.1);--tx:#EEF0FF;--mu:#8F95C2;--ok:#4DF5B4;--warn:#FFB547;--bad:#FF7A6B}
*{box-sizing:border-box}html,body{margin:0}body{background:var(--bg);color:var(--tx);font-family:Vazirmatn,system-ui,sans-serif;min-height:100vh;font-size:14px}
.aur{position:fixed;inset:0;pointer-events:none;overflow:hidden;z-index:0}.aur i{position:absolute;border-radius:50%;filter:blur(50px);animation:fl 18s ease-in-out infinite}
.aur i:nth-child(1){width:560px;height:440px;top:-180px;right:-180px;background:radial-gradient(closest-side,var(--a),transparent);opacity:.45}
.aur i:nth-child(2){width:480px;height:400px;bottom:-160px;left:-180px;background:radial-gradient(closest-side,var(--b),transparent);opacity:.25;animation-direction:reverse}
@keyframes fl{50%{transform:translate(40px,50px) scale(1.15)}}@keyframes br{50%{box-shadow:0 0 34px 2px var(--a)}}@keyframes edge{to{background-position:300% 0}}
@media (prefers-reduced-motion:reduce){*{animation:none!important}}
a{color:var(--b)}.mu{color:var(--mu)}.sm{font-size:12px}
.wrap{position:relative;z-index:1;max-width:1080px;margin:0 auto;padding:16px 16px 100px}
.top{display:flex;align-items:center;gap:12px;margin-bottom:16px}.top h1{margin:0;font-size:19px;flex:1}
.logo{width:44px;height:44px;border-radius:14px;display:grid;place-items:center;font-weight:900;font-size:20px;color:#fff;background:linear-gradient(135deg,var(--a),var(--b));overflow:hidden;flex:none;animation:br 3.2s ease-in-out infinite}
.logo img{width:100%;height:100%;object-fit:cover}.logo.big{width:78px;height:78px;border-radius:24px;font-size:34px;margin:0 auto 14px}
.card{background:var(--card);border:1px solid var(--line);border-radius:22px;padding:16px;backdrop-filter:blur(14px);margin-bottom:14px}
.card h2{margin:0 0 12px;font-size:16px}
.glow{position:relative;border:0;padding:1.3px;background:linear-gradient(90deg,var(--a),var(--b),var(--warn),var(--a));background-size:300% 100%;animation:edge 8s linear infinite}
.glow>.in{background:#0B0C24;border-radius:21px;padding:16px}
.kpis{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px}
.kpi{background:var(--card);border:1px solid var(--line);border-radius:18px;padding:14px}.kpi b{display:block;font-size:22px;font-weight:800}.kpi span{color:var(--mu);font-size:12px}
.kpi.ok b{color:var(--ok)}.kpi.warn b{color:var(--warn)}.kpi.bad b{color:var(--bad)}
input,select,textarea{width:100%;font:inherit;color:var(--tx);background:rgba(255,255,255,.06);border:1px solid var(--line);border-radius:14px;padding:12px 14px;outline:none}
input:focus,select:focus,textarea:focus{border-color:var(--a);box-shadow:0 0 0 3px color-mix(in srgb,var(--a) 25%,transparent)}
select option{background:#14162B}
label{display:flex;flex-direction:column;gap:6px;font-size:12.5px;color:var(--mu)}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px}.full{grid-column:1/-1}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;font:inherit;font-weight:700;border:1px solid var(--line);background:var(--card);color:var(--tx);border-radius:14px;padding:11px 16px;cursor:pointer;text-decoration:none}
.btn.pri{border:0;color:#fff;background:linear-gradient(135deg,var(--a),color-mix(in srgb,var(--a) 55%,var(--b)));box-shadow:0 10px 30px -12px var(--a)}
.btn.sm{padding:7px 12px;font-size:12.5px;border-radius:11px}.btn.bad{color:var(--bad)}
.row{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.item{display:flex;align-items:center;gap:12px;padding:12px;border:1px solid var(--line);border-radius:16px;margin-bottom:8px;text-decoration:none;color:var(--tx);background:rgba(255,255,255,.03)}
.item:hover{border-color:var(--a)}
.dot{width:8px;height:8px;border-radius:50%;background:var(--mu);flex:none}.dot.on{background:var(--ok);box-shadow:0 0 8px var(--ok)}
.tag{font-size:11px;padding:2px 8px;border-radius:99px;background:rgba(255,255,255,.07);color:var(--mu);white-space:nowrap}
.tag.ok{color:var(--ok);background:color-mix(in srgb,var(--ok) 14%,transparent)}.tag.warn{color:var(--warn);background:color-mix(in srgb,var(--warn) 14%,transparent)}.tag.bad{color:var(--bad);background:color-mix(in srgb,var(--bad) 14%,transparent)}
.fl{padding:12px 14px;border-radius:14px;margin-bottom:12px;font-weight:600}.fl.ok{background:color-mix(in srgb,var(--ok) 14%,transparent);color:var(--ok)}.fl.bad{background:color-mix(in srgb,var(--bad) 14%,transparent);color:var(--bad)}
.nav{position:fixed;bottom:12px;left:12px;right:12px;z-index:5;max-width:640px;margin:0 auto;display:grid;grid-template-columns:repeat(5,1fr);background:rgba(12,13,40,.82);backdrop-filter:blur(16px);border:1px solid var(--line);border-radius:22px;padding:8px 4px}
.nav a{display:flex;flex-direction:column;align-items:center;gap:3px;color:var(--mu);text-decoration:none;font-size:11px;position:relative}.nav a.on{color:var(--tx);font-weight:800}
.nav a.on svg{color:var(--a);filter:drop-shadow(0 0 6px var(--a))}.nav .bdg{position:absolute;top:-2px;left:calc(50% - 16px);background:var(--warn);color:#000;border-radius:99px;font-size:10px;padding:0 5px;font-weight:800}
.login{position:relative;z-index:1;min-height:100vh;display:grid;place-items:center;padding:16px}.lg-card{width:100%;max-width:380px;text-align:center}
.lg-card h1{margin:0}.lg-card form{display:grid;gap:10px;margin-top:20px}
.chart{display:flex;align-items:flex-end;gap:5px;height:110px}.chart i{flex:1;border-radius:6px 6px 2px 2px;background:linear-gradient(180deg,var(--a),color-mix(in srgb,var(--a) 25%,transparent));min-height:4px}
.price{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;text-align:center}.price div{background:rgba(255,255,255,.04);border-radius:14px;padding:10px}.price b{display:block;font-size:17px}
.seg{display:flex;gap:6px;background:rgba(255,255,255,.05);border-radius:14px;padding:4px}.seg label{flex:1;flex-direction:row;justify-content:center;padding:9px;border-radius:11px;cursor:pointer;color:var(--mu);font-weight:700}
.seg input{display:none}.seg label:has(input:checked){background:color-mix(in srgb,var(--a) 22%,transparent);color:var(--tx);box-shadow:inset 0 0 0 1px var(--a)}
.plans{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px}.plans label{border:1px solid var(--line);border-radius:16px;padding:12px;cursor:pointer;color:var(--tx)}
.plans input{display:none}.plans label:has(input:checked){border-color:var(--a);box-shadow:0 0 0 1px var(--a),0 0 24px -8px var(--a)}
code{direction:ltr;display:inline-block;background:rgba(255,255,255,.08);padding:3px 8px;border-radius:8px}
</style></head><body><div class="aur" aria-hidden="true"><i></i><i></i></div>
<?php if ($me): ?><nav class="nav" aria-label="منو">
<?php foreach (['dash' => ['خانه', '<path d="M3 12l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>'], 'users' => ['کاربران', '<circle cx="9" cy="7" r="4"/><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M22 21v-2a4 4 0 0 0-3-3.9"/>'],
    'new' => ['کاربر جدید', '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>'], 'servers' => ['سرورها', '<rect x="4" y="4" width="16" height="6" rx="1.5"/><rect x="4" y="14" width="16" height="6" rx="1.5"/>'],
    'more' => ['بیشتر', '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8M4.6 9a1.7 1.7 0 0 0-.3-1.8M12 2v3M12 19v3M2 12h3M19 12h3"/>']] as $k => [$l, $ic]): ?>
<a href="?p=<?= $k ?>" class="<?= $p === $k || ($k === 'more' && in_array($p, ['profile', 'notes', 'wallet'], true)) || ($k === 'users' && $p === 'user') ? 'on' : '' ?>"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><?= $ic ?></svg><?= $l ?><?php if ($k === 'more' && $unread): ?><span class="bdg"><?= rs_num($unread) ?></span><?php endif; ?></a>
<?php endforeach; ?></nav><?php endif;
}
function rs_foot() { echo '</body></html>'; }

rs_head('پنل نمایندگی', $me, $p, $unread);
echo '<div class="wrap"><div class="top"><span class="logo">' . rs_logo($me) . '</span><div style="flex:1"><h1>' . $e(($brand['name'] ?? '') ?: ($me['name'] ?: $me['username'])) . '</h1><span class="mu sm">پنل نمایندگی · ' . $e(app_brand_name()) . '</span></div>'
   . '<a class="btn sm" href="?p=out">خروج</a></div>';
foreach ($_SESSION['rsf'] ?? [] as [$t, $m]) if ($m !== $block) echo '<div class="fl ' . $e($t) . '">' . $e($m) . '</div>';
unset($_SESSION['rsf']);
if ($block) echo '<div class="fl bad">' . $e($block) . '</div>';

$cnt = fn($sql, $t = '', ...$a) => (int)(app_q1($sql, $t, ...$a)['n'] ?? 0);
$wallet = (int)$me['wallet'];
$dl = $wallet < 0 && (int)$me['settle_days'] && (int)$me['debt_since'] ? (int)$me['debt_since'] + (int)$me['settle_days'] * 86400 : 0;

if ($p === 'dash') {
    $tot = $cnt("SELECT COUNT(*) n FROM app_accounts WHERE reseller_id=?", 'i', $rid);
    $online = $cnt("SELECT COUNT(DISTINCT d.account_id) n FROM app_devices d JOIN app_accounts a ON a.id=d.account_id WHERE a.reseller_id=? AND d.last_seen>?", 'ii', $rid, $now - 180);
    $exp = $cnt("SELECT COUNT(*) n FROM app_accounts a LEFT JOIN orders_list o ON o.id=a.order_id WHERE a.reseller_id=? AND (o.id IS NULL OR o.expire_date<?)", 'ii', $rid, $now);
    $never = $cnt("SELECT COUNT(*) n FROM app_accounts WHERE reseller_id=? AND last_login=0", 'i', $rid);
    $offline = max(0, $tot - $online - $never);
    $gb = (int)(app_q1("SELECT COALESCE(SUM(gb),0) n FROM app_accounts WHERE reseller_id=?", 'i', $rid)['n'] ?? 0);
    $days = []; foreach (app_q("SELECT FLOOR(a.created/86400) d, COUNT(*) n FROM app_accounts a WHERE a.reseller_id=? AND a.created>? GROUP BY d", 'ii', $rid, $now - 14 * 86400) as $x) $days[(int)$x['d']] = (int)$x['n'];
    $mx = max(1, max($days ?: [1]));
    echo '<div class="card glow"><div class="in"><div class="row" style="justify-content:space-between"><div><span class="mu sm">' . ($wallet < 0 ? 'بدهی شما' : 'موجودی کیف پول') . '</span><div style="font-size:30px;font-weight:900;color:' . ($wallet < 0 ? 'var(--bad)' : 'var(--ok)') . '">' . rs_money(abs($wallet)) . ' <span class="sm mu">تومان</span></div>'
       . '<span class="mu sm">سقف اعتبار: ' . rs_money($me['credit']) . ' · قابل استفاده: ' . rs_money(max(0, $wallet + (int)$me['credit'])) . '</span>' . ($dl ? '<div class="tag ' . ($dl < $now ? 'bad' : 'warn') . '" style="margin-top:6px">مهلت تسویه: ' . rs_date($dl) . '</div>' : '') . '</div>'
       . '<a class="btn pri" href="?p=new">+ کاربر جدید</a></div></div></div>';
    echo '<div class="kpis">';
    foreach ([['کل کاربران', $tot . ((int)$me['max_users'] ? ' / ' . $me['max_users'] : ''), ''], ['آنلاین', $online, 'ok'], ['آفلاین', $offline, ''], ['هرگز وارد نشده', $never, 'warn'], ['منقضی', $exp, 'bad'], ['فعال', max(0, $tot - $exp), 'ok'], ['حجم فروخته‌شده', $gb . ' GB', '']] as [$l, $v, $t])
        echo '<div class="kpi ' . $t . '"><b>' . rs_num($v) . '</b><span>' . $l . '</span></div>';
    echo '</div><div class="card" style="margin-top:14px"><h2>کاربران ساخته‌شده در ۱۴ روز</h2><div class="chart">';
    for ($i = 13; $i >= 0; $i--) { $d = intdiv($now, 86400) - $i; $n = $days[$d] ?? 0; echo '<i style="height:' . max(4, round($n / $mx * 100)) . '%" title="' . rs_date($d * 86400) . ': ' . rs_num($n) . '"></i>'; }
    echo '</div></div>';
    if ($notes) { $n = $notes[0]; $k = APP_NOTE_KINDS[$n['kind']] ?? APP_NOTE_KINDS['info'];
        echo '<a class="card item" href="?p=notes" style="display:flex"><span style="font-size:22px">' . $k[1] . '</span><div style="flex:1"><b>' . $e($n['title']) . '</b><div class="mu sm">' . $e($k[0]) . ' · ' . rs_date($n['created']) . '</div></div>' . ($unread ? '<span class="tag warn">' . rs_num($unread) . ' جدید</span>' : '') . '</a>'; }
    echo '<div class="card"><h2>حساب شما</h2><div class="grid sm">'
       . '<div>نوع: <b>' . $e(APP_RLEVELS[$me['level']] ?? '') . '</b></div><div>روش ساخت: <b>' . $e(APP_RMODES[$me['mode']] ?? '') . '</b></div>'
       . '<div>تخفیف همکاری: <b>' . rs_num($pr['discount']) . '٪</b></div><div>اعتبار حساب: <b>' . ((int)$me['expires'] ? rs_date($me['expires']) : 'همیشه') . '</b></div>'
       . '<div>قیمت هر گیگ: <b>' . rs_money($pr['gb']) . '</b></div><div>قیمت هر روز: <b>' . rs_money($pr['day']) . '</b></div>'
       . '<div>حجم اضافه هر گیگ: <b>' . rs_money($pr['extra']) . '</b></div><div>کد نمایندگی: <b>' . rs_num($me['code']) . '</b></div></div></div>';
}

elseif ($p === 'users') {
    $q = trim((string)($_GET['q'] ?? '')); $f = $_GET['f'] ?? '';
    $w = 'a.reseller_id=?'; $t = 'i'; $args = [$rid];
    if ($q !== '') { $w .= ' AND (a.username LIKE ? OR a.note LIKE ? OR o.remark LIKE ?)'; $t .= 'sss'; $l = "%$q%"; array_push($args, $l, $l, $l); }
    if ($f === 'online') { $w .= ' AND EXISTS (SELECT 1 FROM app_devices d WHERE d.account_id=a.id AND d.last_seen>?)'; $t .= 'i'; $args[] = $now - 180; }
    if ($f === 'expired') { $w .= ' AND (o.id IS NULL OR o.expire_date<?)'; $t .= 'i'; $args[] = $now; }
    if ($f === 'never') $w .= ' AND a.last_login=0';
    $rows = app_q("SELECT a.*, o.expire_date, (SELECT MAX(last_seen) FROM app_devices d WHERE d.account_id=a.id) seen, (SELECT COUNT(*) FROM app_devices d WHERE d.account_id=a.id AND d.status='ok') devs
        FROM app_accounts a LEFT JOIN orders_list o ON o.id=a.order_id WHERE $w ORDER BY a.id DESC LIMIT 300", $t, ...$args);
    echo '<div class="card"><form class="row" method="get"><input type="hidden" name="p" value="users"><input name="q" value="' . $e($q) . '" placeholder="جستجوی نام کاربری یا یادداشت" style="flex:1;min-width:180px"><button class="btn">جستجو</button></form>'
       . '<div class="row" style="margin-top:10px">';
    foreach (['' => 'همه', 'online' => 'آنلاین', 'expired' => 'منقضی', 'never' => 'وارد نشده'] as $k => $l) echo '<a class="btn sm' . ($f === $k ? ' pri' : '') . '" href="?p=users&f=' . $k . '&q=' . urlencode($q) . '">' . $l . '</a>';
    echo '</div></div>';
    foreach ($rows as $x) {
        $on = $now - (int)$x['seen'] < 180; $ex = (int)$x['expire_date'];
        echo '<a class="item" href="?p=user&id=' . (int)$x['id'] . '"><span class="dot ' . ($on ? 'on' : '') . '"></span><div style="flex:1;min-width:0"><b dir="ltr">' . $e($x['username']) . '</b>' . ($x['note'] ? ' <span class="mu sm">' . $e($x['note']) . '</span>' : '')
           . '<div class="mu sm">' . rs_num($x['gb']) . ' گیگ · ' . rs_num($x['devs']) . ' دستگاه · ' . ($x['last_login'] ? 'آخرین بازدید ' . rs_ago($x['seen']) : 'هرگز وارد نشده') . '</div></div>'
           . (!(int)$x['status'] ? '<span class="tag bad">غیرفعال</span>' : ($ex && $ex < $now ? '<span class="tag bad">منقضی</span>' : '<span class="tag ok">' . rs_num(max(0, ceil(($ex - $now) / 86400))) . ' روز</span>')) . '</a>';
    }
    if (!$rows) echo '<p class="mu" style="text-align:center;padding:30px">کاربری نیست. <a href="?p=new">ساخت اولین کاربر</a></p>';
}

elseif ($p === 'new') {
    if (!$srvPlans) echo '<div class="fl bad">مدیر هنوز سروری برای ساخت کاربر به شما اختصاص نداده است.</div>';
    echo '<form method="post" class="card"><h2>کاربر جدید</h2>' . $csrf . '<input type="hidden" name="a" value="create"><input type="hidden" name="ret" value="p=new">';
    $canPlan = $me['mode'] !== 'custom' && $rplans; $canCustom = $me['mode'] !== 'plans';
    echo '<div class="seg" style="margin-bottom:14px">' . ($canPlan ? '<label><input type="radio" name="kind" value="plan" checked onchange="calc()"> پلن ثابت</label>' : '') . ($canCustom ? '<label><input type="radio" name="kind" value="custom" ' . (!$canPlan ? 'checked' : '') . ' onchange="calc()"> دلخواه</label>' : '') . '</div>';
    if ($canPlan) { echo '<div id="kPlan" class="plans" style="margin-bottom:14px">';
        foreach ($rplans as $i => $pl) echo '<label><input type="radio" name="plan" value="' . (int)$pl['id'] . '" data-price="' . (int)$pl['price'] . '" ' . ($i ? '' : 'checked') . ' onchange="calc()"><b>' . $e($pl['title'] ?: rs_num($pl['gb']) . ' گیگ') . '</b><div class="mu sm">' . rs_num($pl['gb']) . ' گیگ · ' . rs_num($pl['days']) . ' روز · ' . rs_num($pl['devices']) . ' دستگاه</div><div style="margin-top:6px;font-weight:800">' . rs_money($pl['price']) . ' ت</div></label>';
        echo '</div>'; }
    if ($canCustom) echo '<div id="kCustom" class="grid" style="margin-bottom:14px"><label>حجم (گیگ)' . ((int)$me['max_gb'] ? ' — حداکثر ' . rs_num($me['max_gb']) : '') . '<input name="gb" type="number" min="1" value="30" oninput="calc()"></label>'
        . '<label>مدت (روز)' . ((int)$me['max_days'] ? ' — حداکثر ' . rs_num($me['max_days']) : '') . '<input name="days" type="number" min="1" value="30" oninput="calc()"></label>'
        . '<label>دستگاه' . ((int)$me['max_dev'] ? ' — حداکثر ' . rs_num($me['max_dev']) : '') . '<input name="dev" type="number" min="1" value="1"></label></div>';
    echo '<div class="grid"><label>سرور<select name="srv" required>';
    foreach ($srvPlans as $s) echo '<option value="' . (int)$s['id'] . '">' . $e(trim(($s['flag'] ?? '') . ' ' . ($s['stitle'] ?: 'سرور')) . ' · ' . $s['title']) . '</option>';
    echo '</select></label><label>نام کاربری (خالی = خودکار)<input name="user" dir="ltr" pattern="[A-Za-z0-9_\-]{3,32}"></label><label>رمز (خالی = خودکار)<input name="pass" dir="ltr"></label><label>یادداشت<input name="note" maxlength="190" placeholder="مثلاً نام مشتری"></label></div>';
    echo '<div class="price" style="margin:16px 0"><div><span class="mu sm">قیمت پایه</span><b id="pB">—</b></div><div><span class="mu sm">تخفیف همکاری</span><b>' . rs_num($pr['discount']) . '٪</b></div><div><span class="mu sm">قابل پرداخت</span><b id="pF" style="color:var(--ok)">—</b></div></div>';
    echo '<button class="btn pri" style="width:100%" ' . ($block || !$srvPlans ? 'disabled' : '') . '>ساخت کاربر</button></form>';
    echo '<script>var PG=' . $pr['gb'] . ',PD=' . $pr['day'] . ',DC=' . $pr['discount'] . ';function fa(n){return Number(n).toLocaleString("fa-IR")}
function calc(){var f=document.forms[0],k=(f.kind&&f.kind.value)||"custom",b=0;var kp=document.getElementById("kPlan"),kc=document.getElementById("kCustom");if(kp)kp.style.display=k=="plan"?"":"none";if(kc)kc.style.display=k=="custom"?"":"none";
if(k=="plan"){var r=f.querySelector("input[name=plan]:checked");b=r?+r.dataset.price:0}else{b=(+f.gb.value||0)*PG+(+f.days.value||0)*PD}
document.getElementById("pB").textContent=fa(b);document.getElementById("pF").textContent=fa(Math.round(b*(100-DC)/100))+" ت"}calc()</script>';
}

elseif ($p === 'user') {
    $x = app_q1("SELECT a.*, o.remark, o.token, o.expire_date, o.server_id FROM app_accounts a LEFT JOIN orders_list o ON o.id=a.order_id WHERE a.id=? AND a.reseller_id=?", 'ii', (int)($_GET['id'] ?? 0), $rid);
    if (!$x) { echo '<div class="fl bad">کاربر پیدا نشد.</div>'; }
    else {
        $u = app_order_usage(app_q1("SELECT * FROM orders_list WHERE id=?", 'i', (int)$x['order_id']) ?: []); $devs = app_q("SELECT * FROM app_devices WHERE account_id=? ORDER BY is_main DESC, id", 'i', (int)$x['id']);
        $left = $u && $u['total'] ? max(0, $u['total'] - $u['used']) : 0; $ex = (int)$x['expire_date'];
        $ret = 'p=user&id=' . (int)$x['id'];
        echo '<div class="card glow"><div class="in"><div class="row" style="justify-content:space-between"><div><b dir="ltr" style="font-size:20px">' . $e($x['username']) . '</b><div class="mu sm">' . $e($x['note']) . '</div></div>'
           . (!(int)$x['status'] ? '<span class="tag bad">غیرفعال</span>' : ($ex < $now ? '<span class="tag bad">منقضی</span>' : '<span class="tag ok">فعال</span>')) . '</div>'
           . '<div class="kpis" style="margin-top:12px"><div class="kpi"><b dir="ltr">' . ($u ? ($u['total'] ? round($left / 1073741824, 2) . ' GB' : '∞') : '—') . '</b><span>حجم باقی‌مانده</span></div>'
           . '<div class="kpi"><b dir="ltr">' . ($u ? round($u['used'] / 1073741824, 2) . ' GB' : '—') . '</b><span>مصرف شده</span></div><div class="kpi"><b>' . rs_num(max(0, ceil(($ex - $now) / 86400))) . '</b><span>روز مانده (' . rs_date($ex) . ')</span></div>'
           . '<div class="kpi"><b>' . rs_money($x['paid']) . '</b><span>پرداختی (تومان)</span></div></div>'
           . '<div style="margin-top:12px" class="sm">نام کاربری: <code>' . $e($x['username']) . '</code> رمز: <code>' . $e($x['pass']) . '</code> <button class="btn sm" type="button" onclick="navigator.clipboard.writeText(\'نام کاربری: ' . $e($x['username']) . '\\nرمز: ' . $e($x['pass']) . '\\nدانلود برنامه: ' . $e(app_dl_url()) . '\');this.textContent=\'کپی شد\'">کپی برای مشتری</button></div></div></div>';
        echo '<div class="card"><h2>تمدید / حجم و زمان اضافه</h2><form method="post">' . $csrf . '<input type="hidden" name="a" value="extend"><input type="hidden" name="id" value="' . (int)$x['id'] . '"><input type="hidden" name="ret" value="' . $ret . '">';
        if ($rplans && $me['mode'] !== 'custom') { echo '<div class="seg" style="margin-bottom:10px"><label><input type="radio" name="kind" value="custom" checked> دلخواه</label><label><input type="radio" name="kind" value="plan"> با پلن</label></div><div class="plans" style="margin-bottom:10px">';
            foreach ($rplans as $i => $pl) echo '<label><input type="radio" name="plan" value="' . (int)$pl['id'] . '" ' . ($i ? '' : 'checked') . '><b>' . $e($pl['title'] ?: rs_num($pl['gb']) . ' گیگ') . '</b><div class="mu sm">' . rs_num($pl['gb']) . ' گیگ · ' . rs_num($pl['days']) . ' روز · ' . rs_money($pl['price']) . ' ت</div></label>';
            echo '</div>'; }
        echo '<div class="grid"><label>گیگ اضافه (هر گیگ ' . rs_money($pr['extra']) . ')<input name="gb" type="number" min="0" value="0"></label><label>روز اضافه (هر روز ' . rs_money($pr['day']) . ')<input name="days" type="number" min="0" value="0"></label></div>'
           . '<p class="mu sm">تخفیف همکاری ' . rs_num($pr['discount']) . '٪ از مبلغ کم می‌شود.</p><button class="btn pri" ' . ($block ? 'disabled' : '') . '>تمدید</button></form></div>';
        echo '<div class="card"><h2>دستگاه‌ها (' . rs_num(count($devs)) . ' از ' . rs_num(app_max_dev($x)) . ')</h2>';
        foreach ($devs as $d) echo '<div class="item"><span class="dot ' . ($now - (int)$d['last_seen'] < 180 ? 'on' : '') . '"></span><div style="flex:1"><b>' . $e($d['name'] ?: $d['model']) . '</b><div class="mu sm">' . ($d['platform'] === 'windows' ? 'ویندوز' : 'اندروید') . ' · ' . rs_ago($d['last_seen']) . ((int)$d['is_main'] ? ' · اصلی' : '') . '</div></div>'
           . '<form method="post">' . $csrf . '<input type="hidden" name="a" value="kick"><input type="hidden" name="id" value="' . (int)$x['id'] . '"><input type="hidden" name="dev" value="' . (int)$d['id'] . '"><input type="hidden" name="ret" value="' . $ret . '"><button class="btn sm">خروج</button></form></div>';
        if (!$devs) echo '<p class="mu sm">هنوز با این حساب وارد برنامه نشده‌اند.</p>';
        echo '</div><div class="card row"><form method="post">' . $csrf . '<input type="hidden" name="a" value="pass"><input type="hidden" name="id" value="' . (int)$x['id'] . '"><input type="hidden" name="ret" value="' . $ret . '"><button class="btn sm">رمز جدید</button></form>'
           . '<form method="post">' . $csrf . '<input type="hidden" name="a" value="toggle"><input type="hidden" name="id" value="' . (int)$x['id'] . '"><input type="hidden" name="ret" value="' . $ret . '"><button class="btn sm">' . ((int)$x['status'] ? 'غیرفعال کردن ورود' : 'فعال کردن ورود') . '</button></form>'
           . ($me['level'] === 'full' ? '<form method="post" onsubmit="return confirm(\'فقط کاربر بدون مصرف (کمتر از ۱ مگ) حذف می‌شود و مبلغش برمی‌گردد. ادامه؟\')">' . $csrf . '<input type="hidden" name="a" value="delete"><input type="hidden" name="id" value="' . (int)$x['id'] . '"><input type="hidden" name="ret" value="p=users"><button class="btn sm bad">حذف و برگشت وجه</button></form>' : '') . '</div>';
    }
}

elseif ($p === 'servers') {
    $own = app_q("SELECT * FROM app_servers WHERE reseller_id=? ORDER BY id", 'i', $rid);
    echo '<div class="card"><h2>سرورهای مجاز برای ساخت کاربر</h2>';
    foreach ($srvPlans as $s) echo '<div class="item"><span class="dot on"></span><b>' . $e(trim(($s['flag'] ?? '') . ' ' . ($s['stitle'] ?: 'سرور'))) . '</b><span class="mu sm">' . $e($s['title']) . '</span></div>';
    if (!$srvPlans) echo '<p class="mu">هنوز سروری اختصاص داده نشده.</p>';
    echo '</div><div class="card"><h2>سرورهای اختصاصی شما (' . rs_num(count($own)) . ' از ' . rs_num($me['max_servers']) . ')</h2><p class="mu sm">فقط کاربران خودتان در برنامه این سرورها را می‌بینند.</p>';
    foreach ($own as $s) echo '<div class="item"><span class="dot ' . ($s['active'] ? 'on' : '') . '"></span><div style="flex:1"><b>' . $e($s['name']) . '</b> <span class="tag">' . $e($s['country']) . '</span></div>'
       . '<form method="post">' . $csrf . '<input type="hidden" name="a" value="srv_tgl"><input type="hidden" name="id" value="' . (int)$s['id'] . '"><input type="hidden" name="ret" value="p=servers"><button class="btn sm">' . ($s['active'] ? 'خاموش' : 'روشن') . '</button></form>'
       . '<form method="post" onsubmit="return confirm(\'حذف شود؟\')">' . $csrf . '<input type="hidden" name="a" value="srv_del"><input type="hidden" name="id" value="' . (int)$s['id'] . '"><input type="hidden" name="ret" value="p=servers"><button class="btn sm bad">حذف</button></form></div>';
    if ((int)$me['max_servers'] > count($own)) echo '<form method="post" class="grid" style="margin-top:12px">' . $csrf . '<input type="hidden" name="a" value="srv"><input type="hidden" name="ret" value="p=servers"><label>نام<input name="name" required></label><label>کد کشور<input name="cc" maxlength="2" dir="ltr" placeholder="DE"></label><label class="full">لینک کانفیگ<textarea name="link" rows="2" dir="ltr" required></textarea></label><div class="full"><button class="btn pri">افزودن سرور</button></div></form>';
    echo '</div>';
}

elseif ($p === 'notes') {
    echo '<div class="card"><h2>اعلان‌های مدیریت</h2>';
    foreach ($notes as $n) { $k = APP_NOTE_KINDS[$n['kind']] ?? APP_NOTE_KINDS['info'];
        echo '<div class="item" style="align-items:flex-start"><span style="font-size:22px">' . $k[1] . '</span><div style="flex:1"><b>' . $e($n['title']) . '</b> <span class="tag ' . ($n['kind'] === 'urgent' ? 'bad' : ($n['kind'] === 'warn' ? 'warn' : ($n['kind'] === 'good' ? 'ok' : ''))) . '">' . $k[0] . '</span><div class="mu sm">' . rs_date($n['created']) . '</div>' . ($n['body'] ? '<p style="white-space:pre-line;margin:8px 0 0">' . $e($n['body']) . '</p>' : '') . '</div></div>'; }
    if (!$notes) echo '<p class="mu">اعلانی نیست.</p>';
    echo '</div>';
}

elseif ($p === 'wallet') {
    echo '<div class="card"><h2>تراکنش‌های کیف پول</h2>';
    foreach (app_q("SELECT * FROM app_rlog WHERE reseller_id=? ORDER BY id DESC LIMIT 100", 'i', $rid) as $l)
        echo '<div class="item"><div style="flex:1"><b>' . $e($l['reason']) . '</b><div class="mu sm">' . rs_date($l['created']) . ' · مانده: ' . rs_money($l['balance']) . '</div></div><b dir="ltr" style="color:' . ($l['amount'] < 0 ? 'var(--bad)' : 'var(--ok)') . '">' . rs_money($l['amount']) . '</b></div>';
    echo '</div>';
}

else { // more / profile
    echo '<div class="row" style="margin-bottom:14px"><a class="btn" href="?p=notes">🔔 اعلان‌ها' . ($unread ? ' (' . rs_num($unread) . ')' : '') . '</a><a class="btn" href="?p=wallet">💳 تراکنش‌ها</a></div>';
    echo '<form method="post" enctype="multipart/form-data" class="card"><h2>برند شما در برنامه</h2><p class="mu sm">کاربرانی که شما می‌سازید، بعد از ورود همین اسم، لوگو و لینک‌ها را در برنامه می‌بینند.</p>' . $csrf . '<input type="hidden" name="a" value="brand"><input type="hidden" name="ret" value="p=profile">'
       . '<div class="grid"><label>اسم نمایش<input name="name" maxlength="40" value="' . $e($brand['name'] ?? '') . '"></label><label>لوگو (PNG، تا ۵۰۰ کیلوبایت)<input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>'
       . '<label>لینک خرید / تمدید<input name="buy" dir="ltr" value="' . $e($brand['buy'] ?? '') . '"></label><label>پشتیبانی<input name="support" dir="ltr" value="' . $e($brand['support'] ?? '') . '"></label>'
       . '<label>آموزش<input name="tutorial" dir="ltr" value="' . $e($brand['tutorial'] ?? '') . '"></label><label>کانال<input name="channel" dir="ltr" value="' . $e($brand['channel'] ?? '') . '"></label><label>شماره تماس<input name="phone" dir="ltr" value="' . $e($brand['phone'] ?? '') . '"></label></div>'
       . '<h2 style="margin-top:18px">تغییر رمز پنل</h2><div class="grid"><label>رمز فعلی<input name="op" type="password" dir="ltr" autocomplete="current-password"></label><label>رمز جدید<input name="np" type="password" dir="ltr" autocomplete="new-password"></label></div>'
       . '<button class="btn pri" style="margin-top:14px">ذخیره</button></form>';
}
echo '</div>';
rs_foot();
