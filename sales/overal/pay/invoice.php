<?php
/**
 * v53.1: a partner's statement on the web — the open invoice (or any past one with ?i=), every purchase grouped by day
 * with config names, volume and days, totals by kind, this period's purchases, all invoices, print / PDF with a QR,
 * and «پرداخت»: the web gateways right here, the rest (card to card, TON…) inside the bot.
 * Link: pay/invoice.php?u={userid}&k={signature}[&i={invoice}] (made by pp_link, sent in the bot).
 */
include '../baseInfo.php';
include '../config.php';
require_once __DIR__ . '/../settings/ov_miniui.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$uid = preg_replace('/\D/', '', (string)($_GET['u'] ?? ''));
$ok = $uid !== '' && hash_equals(pp_sig($uid), (string)($_GET['k'] ?? ''));
$u = $ok ? pp_user($uid) : null;
pp_schema();
$cfg = pp_cfg();
$botLink = 'https://t.me/' . ($GLOBALS['__overalTenant']['bot_username'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$u) { echo json_encode(['ok' => false, 'msg' => 'این لینک معتبر نیست.']); exit; }
    $iid = (int)($_GET['i'] ?? 0);
    $inv = $iid ? pp_q("SELECT * FROM ov_invoices WHERE id=? AND userid=?", 'is', $iid, $uid)[0] ?? null : pp_open($uid);
    if ($inv && $inv['state'] !== 'open') $inv = null;
    $mp = pp_make_pay($u, $inv);
    if (!$mp) { if ($inv) pp_mark_paid($inv, $u); echo json_encode(['ok' => true, 'paid' => true]); exit; }
    [$hash, $amount] = $mp;
    // the same payment buttons the bot shows for a wallet top-up; web ones open here, the others go to the bot
    $GLOBALS['userInfo'] = $u;
    $kb = json_decode(ov_gw_buttons(ov_pp_pay_keys($hash, $amount)), true)['inline_keyboard'] ?? [];
    $web = []; $inBot = [];
    foreach ($kb as $row) foreach ($row as $b) {
        if (!empty($b['url'])) $web[] = ['t' => preg_replace('/^\X\s*/u', '', $b['text']), 'i' => mb_substr($b['text'], 0, 1), 'u' => $b['url']];
        elseif (($b['callback_data'] ?? '') !== 'ovInv') $inBot[] = preg_replace('/^\X\s*/u', '', $b['text']);
    }
    echo json_encode(['ok' => true, 'amount' => $amount, 'web' => $web, 'inBot' => $inBot, 'bot' => $botLink . '?start=ovinvpay' . ($inv ? (int)$inv['id'] : '')], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------------- data ---------------- */
$view = null; $open = null; $hist = []; $period = [];
if ($u) {
    $open = pp_open($uid);
    $iid = (int)($_GET['i'] ?? 0);
    $view = $iid ? pp_q("SELECT * FROM ov_invoices WHERE id=? AND userid=? AND state IN ('open','paid')", 'is', $iid, $uid)[0] ?? null : $open;
    $hist = pp_q("SELECT * FROM ov_invoices WHERE userid=? AND state IN ('open','paid') ORDER BY id DESC LIMIT 24", 's', $uid);
    $since = (int)(pp_q("SELECT MAX(period_to) m FROM ov_invoices WHERE userid=? AND state IN ('open','paid','merged')", 's', $uid)[0]['m'] ?? 0) ?: (int)(pp_meta($uid)['ppSince'] ?? time());
    $period = pp_items($uid, $since, time() + 60);
}
$debt = $u ? max(0, -(int)$u['wallet']) : 0;
$left = $view ? pp_left($view, (int)$u['wallet']) : 0;
$paid = $view && $view['state'] === 'paid';
$late = $view && !$paid && $view['due_at'] < time() && $left > 0;
$items = $view ? (json_decode((string)$view['items'], true) ?: []) : [];
$mini = ov_mini_ui(ov_json_setting('MINI_UI'));
$shopName = $mini['name'] !== '' ? $mini['name'] : (string)($GLOBALS['__overalTenant']['bot_name'] ?? '');
$logo = $mini['logo'] !== '' ? '../settings/miniapp.php?img=' . rawurlencode($mini['logo']) : '';
$support = trim((string)($GLOBALS['botState']['supportUsername'] ?? '')) ?: '@' . ($GLOBALS['__overalTenant']['bot_username'] ?? '');
$fa = fn($s) => strtr((string)$s, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', '.' => '٫']);
$m = fn($n) => $fa(number_format((int)$n));
$d = fn($ts, $f = 'j F Y') => $ts ? $fa(jdate($f, (int)$ts, '', 'Asia/Tehran', 'en')) : '—';
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$gb = fn($v) => $v >= 1000 ? $fa(round($v / 1000, 1)) . ' ترابایت' : $fa(rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.')) . ' گیگ';
$self = 'invoice.php?u=' . rawurlencode($uid) . '&k=' . rawurlencode((string)($_GET['k'] ?? ''));

/** purchases grouped by day, newest day last (as on a statement) */
$byDay = function (array $items) {
    $g = [];
    foreach ($items as $it) { $k = jdate('Y/m/d', (int)$it['at'], '', 'Asia/Tehran', 'en'); $g[$k]['at'] = $g[$k]['at'] ?? (int)$it['at']; $g[$k]['items'][] = $it; $g[$k]['sum'] = ($g[$k]['sum'] ?? 0) + (int)$it['p']; }
    return $g;
};
$stats = function (array $items) {
    $s = ['n' => 0, 'cfg' => 0, 'vol' => 0, 'days' => [], 'kind' => []];
    foreach ($items as $it) {
        $s['n']++; $s['cfg'] += $it['k'] === 'خرید' ? (int)$it['n'] : 0; $s['vol'] += (float)($it['vol'] ?? 0);
        $s['days'][jdate('Y/m/d', (int)$it['at'], '', 'Asia/Tehran', 'en')] = 1;
        $s['kind'][$it['k']] = ($s['kind'][$it['k']] ?? 0) + (int)$it['p'];
    }
    arsort($s['kind']); $s['days'] = count($s['days']);
    return $s;
};
$KC = ['خرید' => 'k1', 'تمدید' => 'k2', 'افزایش حجم' => 'k3', 'افزایش زمان' => 'k4'];
$qr = '';
if ($view && is_file(__DIR__ . '/../phpqrcode/qrlib.php')) {
    try { if (!class_exists('QRcode')) require_once __DIR__ . '/../phpqrcode/qrlib.php';
        $tmp = tempnam(sys_get_temp_dir(), 'iq'); QRcode::png(pp_link($uid, (int)$view['id']), $tmp, QR_ECLEVEL_M, 4, 1);
        $qr = 'data:image/png;base64,' . base64_encode((string)file_get_contents($tmp)); @unlink($tmp); } catch (Throwable $ex) {}
}
$payAmount = $view && !$paid ? $left : (!$view ? $debt : 0);

function iv_rows(array $items, $byDay, $KC, $fa, $m, $d, $e, $gb)
{
    $out = '';
    foreach ($byDay($items) as $day) {
        $out .= '<div class="day"><div class="dh"><b>' . $d($day['at'], 'l j F') . '</b><span>' . $fa(count($day['items'])) . ' مورد · ' . $m($day['sum']) . ' تومان</span></div>';
        foreach ($day['items'] as $it) {
            $cfg = (array)($it['cfg'] ?? []);
            $chips = [];
            if (!empty($it['vol'])) $chips[] = $gb($it['vol']);
            if (!empty($it['days'])) $chips[] = $fa($it['days']) . ' روز';
            if ($it['n'] > 1) $chips[] = $fa($it['n']) . ' عدد';
            $out .= '<div class="row"><span class="tm">' . $d($it['at'], 'H:i') . '</span>'
                . '<div class="bd"><div class="l1"><span class="kd ' . ($KC[$it['k']] ?? 'k1') . '">' . $e($it['k']) . '</span><b>' . $e($fa($it['t'] ?: 'سرویس')) . '</b></div>'
                . ($chips ? '<div class="ch">' . implode('', array_map(fn($c) => '<i>' . $e($c) . '</i>', $chips)) . '</div>' : '')
                . ($cfg ? '<div class="cf">' . implode('', array_map(fn($c) => '<code>' . $e($c) . '</code>', array_slice($cfg, 0, 6))) . (count($cfg) > 6 ? '<span>+' . $fa(count($cfg) - 6) . '</span>' : '') . '</div>' : '')
                . '</div><span class="pr">' . $m($it['p']) . '</span></div>';
        }
        $out .= '</div>';
    }
    return $out;
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0c0b13">
<title><?= $view ? 'فاکتور ' . $fa($view['id']) : 'صورت‌حساب' ?> · <?= $e($shopName) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800;900&display=swap">
<style>
:root{--bg:#0c0b13;--paper:#15131f;--paper2:#1c1a28;--rule:rgba(255,255,255,.07);--rule2:rgba(255,255,255,.12);--ink:#efedf7;--mut:#9692ab;--mut2:#6e6a84;
  --a:<?= $e($mini['c1']) ?>;--b:<?= $e($mini['c2']) ?>;--ok:#3ddc97;--bad:#ff6b81;--warn:#ffc154}
*{box-sizing:border-box;margin:0;padding:0}
html{background:var(--bg)}
body{font:400 14px/1.6 Vazirmatn,Tahoma,sans-serif;color:var(--ink);min-height:100vh;padding:24px 16px 130px;font-feature-settings:"ss01";
  background:radial-gradient(900px 500px at 100% -20%,color-mix(in srgb,var(--a) 22%,transparent),transparent 65%),var(--bg)}
.wrap{max-width:720px;margin:0 auto}
a{color:inherit}
.num{font-variant-numeric:tabular-nums}
/* top bar */
.top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px}
.brand{display:flex;align-items:center;gap:11px;min-width:0}
.lg{width:42px;height:42px;border-radius:13px;flex:none;display:grid;place-items:center;font-weight:900;color:#fff;background:linear-gradient(135deg,var(--a),var(--b));overflow:hidden}
.lg img{width:100%;height:100%;object-fit:cover}
.brand b{display:block;font-size:15px}.brand span{display:block;font-size:12px;color:var(--mut);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.nav{display:flex;gap:4px;padding:4px;border-radius:12px;background:rgba(255,255,255,.04);border:1px solid var(--rule)}
.nav a{font-size:12px;padding:6px 11px;border-radius:9px;text-decoration:none;color:var(--mut);white-space:nowrap}
.nav a.on{background:rgba(255,255,255,.08);color:var(--ink)}
/* document */
.doc{background:var(--paper);border:1px solid var(--rule);border-radius:20px;overflow:hidden;box-shadow:0 40px 90px -40px rgba(0,0,0,.9)}
.doc>.stripe{height:4px;background:linear-gradient(90deg,var(--a),var(--b))}
.pad{padding:24px 24px}
.head{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:16px;align-items:start}
.head h1{font-size:13px;font-weight:600;color:var(--mut);letter-spacing:.2px}
.head .no{font-size:30px;font-weight:900;letter-spacing:-.5px;line-height:1.2}
.st{display:inline-flex;align-items:center;gap:7px;font-size:12px;font-weight:700;padding:6px 12px;border-radius:99px}
.st i{width:7px;height:7px;border-radius:50%;background:currentColor}
.st.open{color:var(--warn);background:rgba(255,193,84,.1)}.st.late{color:var(--bad);background:rgba(255,107,129,.12)}.st.late i{animation:bl 1.2s infinite}.st.paid{color:var(--ok);background:rgba(61,220,151,.1)}
@keyframes bl{50%{opacity:.2}}
.parties{display:grid;grid-template-columns:1fr 1fr;gap:1px;background:var(--rule);border-top:1px solid var(--rule);border-bottom:1px solid var(--rule)}
.parties>div{background:var(--paper);padding:14px 24px}
.lb{font-size:11px;color:var(--mut2);margin-bottom:3px}
.parties b{font-size:14px;display:block}.parties span{font-size:12px;color:var(--mut)}
.facts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1px;background:var(--rule);border-bottom:1px solid var(--rule)}
.facts>div{background:var(--paper);padding:12px 24px 12px 12px}.facts>div:first-child{padding-right:24px}
.facts b{font-size:13px;font-weight:600;display:block}
/* amount block */
.due{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:18px;align-items:end}
.big{font-size:44px;font-weight:900;letter-spacing:-1.4px;line-height:1}
.big small{font-size:14px;font-weight:500;color:var(--mut);letter-spacing:0;margin-inline-start:6px}
.due p{font-size:13px;color:var(--mut);margin-top:8px}
.clock{text-align:left;min-width:150px}.clock b{display:block;font-size:15px}.clock span{font-size:12px;color:var(--mut)}
.clock.late b{color:var(--bad)}
.track{height:5px;border-radius:5px;background:rgba(255,255,255,.06);margin-top:16px;overflow:hidden}.track i{display:block;height:100%;border-radius:5px;background:linear-gradient(90deg,var(--a),var(--b))}
.track.late i{background:var(--bad)}
.stamp{position:absolute;left:24px;top:22px;transform:rotate(-12deg);border:3px double var(--ok);color:var(--ok);border-radius:12px;padding:6px 16px;font-weight:900;font-size:17px;opacity:.9}
/* kpis */
.kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
.kpi{border:1px solid var(--rule);border-radius:14px;padding:12px}
.kpi b{display:block;font-size:19px;font-weight:800}.kpi span{font-size:11px;color:var(--mut)}
.mix{display:flex;height:8px;border-radius:8px;overflow:hidden;margin:14px 0 8px;background:rgba(255,255,255,.05)}
.mix i{display:block;height:100%}
.leg{display:flex;flex-wrap:wrap;gap:12px;font-size:12px;color:var(--mut)}.leg span:before{content:"";display:inline-block;width:9px;height:9px;border-radius:3px;margin-inline-end:6px;vertical-align:-1px;background:var(--c)}
.k1{--c:var(--a)}.k2{--c:var(--b)}.k3{--c:#f59e0b}.k4{--c:#f472b6}
/* ledger */
.sect{display:flex;justify-content:space-between;align-items:baseline;margin-bottom:10px}
.sect h2{font-size:15px}.sect span{font-size:12px;color:var(--mut)}
.day{margin-bottom:6px}
.dh{display:flex;justify-content:space-between;align-items:center;padding:9px 12px;border-radius:10px;background:var(--paper2);font-size:12px;position:sticky;top:0;z-index:1}
.dh b{font-size:13px}.dh span{color:var(--mut)}
.row{display:grid;grid-template-columns:46px minmax(0,1fr) auto;gap:12px;padding:12px 12px;border-bottom:1px solid var(--rule);align-items:start}
.day .row:last-child{border-bottom:0}
.tm{font-size:12px;color:var(--mut2);padding-top:2px;font-variant-numeric:tabular-nums}
.l1{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.l1 b{font-size:14px;font-weight:600}
.kd{font-size:11px;font-weight:600;padding:2px 8px;border-radius:6px;color:var(--c);background:color-mix(in srgb,var(--c) 14%,transparent)}
.ch{display:flex;gap:6px;margin-top:6px;flex-wrap:wrap}.ch i{font-style:normal;font-size:11px;color:var(--mut);padding:2px 8px;border-radius:99px;border:1px solid var(--rule2)}
.cf{display:flex;gap:6px;flex-wrap:wrap;margin-top:7px}
.cf code{font:500 11.5px ui-monospace,SFMono-Regular,Menlo,monospace;direction:ltr;padding:3px 8px;border-radius:7px;background:rgba(255,255,255,.05);color:#d6d3ea}
.cf span{font-size:11px;color:var(--mut)}
.pr{font-size:14px;font-weight:700;font-variant-numeric:tabular-nums;white-space:nowrap;padding-top:1px}
.none{padding:18px 12px;color:var(--mut);font-size:13px}
/* totals */
.tot{border-top:2px solid var(--rule2);margin-top:6px;padding-top:14px;display:grid;grid-template-columns:minmax(0,1fr) 260px;gap:20px;align-items:end}
.tot .t div{display:flex;justify-content:space-between;padding:5px 0;font-size:13px;color:var(--mut)}.tot .t b{color:var(--ink);font-variant-numeric:tabular-nums}
.tot .t .g{border-top:1px solid var(--rule);margin-top:6px;padding-top:11px;font-size:15px;color:var(--ink)}.tot .t .g b{font-size:19px;font-weight:900}
.tot .t .lf b{color:var(--warn)}
.qr{display:flex;gap:12px;align-items:center;font-size:11px;color:var(--mut)}.qr img{width:84px;height:84px;border-radius:10px;background:#fff;padding:5px}
.foot{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:14px 24px;border-top:1px solid var(--rule);font-size:12px;color:var(--mut2)}
/* side cards */
.card{margin-top:16px;background:rgba(255,255,255,.025);border:1px solid var(--rule);border-radius:18px;padding:18px}
.hl{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:12px;align-items:center;padding:12px 4px;border-bottom:1px solid var(--rule);text-decoration:none}
.hl:last-child{border-bottom:0}.hl .n{font-weight:800}.hl .w{font-size:12px;color:var(--mut)}.hl .a{font-weight:700;font-variant-numeric:tabular-nums}
.hl.cur .n{color:var(--b)}
.dot{width:9px;height:9px;border-radius:50%;background:var(--ok)}.dot.o{background:var(--warn)}.dot.l{background:var(--bad)}
.tools{display:flex;gap:8px;margin-top:14px}
.btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;border:0;border-radius:15px;padding:16px;font:800 16px Vazirmatn,sans-serif;color:#fff;cursor:pointer;text-decoration:none;
  background:linear-gradient(135deg,var(--a),color-mix(in srgb,var(--a) 50%,var(--b)));box-shadow:0 16px 40px -14px color-mix(in srgb,var(--a) 85%,transparent)}
.btn:focus-visible,.gw:focus-visible,.nav a:focus-visible{outline:2px solid var(--b);outline-offset:2px}
.btn:disabled{opacity:.6}.btn.gh{background:rgba(255,255,255,.05);box-shadow:none;font-weight:600;font-size:13px;padding:12px;border:1px solid var(--rule)}
.pay{position:fixed;bottom:0;left:0;right:0;padding:14px 16px calc(14px + env(safe-area-inset-bottom));background:linear-gradient(transparent,var(--bg) 40%);z-index:5}
.pay .in{max-width:720px;margin:0 auto}
.sheet{position:fixed;inset:0;z-index:10;display:none;align-items:flex-end;justify-content:center;background:rgba(5,4,10,.6);backdrop-filter:blur(6px)}
.sheet.on{display:flex}
.sheet .box{width:100%;max-width:560px;background:var(--paper);border:1px solid var(--rule);border-bottom:0;border-radius:24px 24px 0 0;padding:20px 18px calc(22px + env(safe-area-inset-bottom));animation:up .28s cubic-bezier(.2,.8,.2,1);max-height:88vh;overflow:auto}
@keyframes up{from{transform:translateY(40px);opacity:0}}
.sheet .gr{width:40px;height:4px;border-radius:4px;background:var(--rule2);margin:0 auto 14px}
.sheet h3{font-size:15px;color:var(--mut);font-weight:500}.sheet .sa{font-size:30px;font-weight:900;margin:2px 0 16px}
.gw{display:flex;align-items:center;gap:12px;padding:14px;border-radius:14px;background:var(--paper2);text-decoration:none;margin-bottom:8px;font-weight:600}
.gw i{font-style:normal;width:38px;height:38px;border-radius:11px;display:grid;place-items:center;background:rgba(255,255,255,.05);font-size:18px;flex:none}
.gw small{display:block;font-weight:400;color:var(--mut);font-size:12px}
.gw:after{content:"‹";margin-inline-start:auto;color:var(--mut);font-size:20px}
.note{font-size:12px;color:var(--mut);text-align:center;margin-top:10px}
.empty{text-align:center;padding:46px 20px}.empty .ic{font-size:44px;margin-bottom:8px}.empty h1{font-size:19px;margin-bottom:6px}.empty p{color:var(--mut);font-size:13px}
@media(max-width:640px){
  .pad{padding:20px 16px}.parties>div{padding:12px 16px}.facts{grid-template-columns:1fr 1fr}.facts>div,.facts>div:first-child{padding:11px 16px}
  .kpis{grid-template-columns:1fr 1fr}.big{font-size:36px}.due{grid-template-columns:1fr}.clock{text-align:right}
  .tot{grid-template-columns:1fr}.qr{display:none}.nav{display:none}.foot{padding:12px 16px}.row{grid-template-columns:38px minmax(0,1fr) auto;gap:10px;padding:11px 6px}.stamp{left:14px;top:14px;font-size:14px}
}
@media print{
  :root{--bg:#fff;--paper:#fff;--paper2:#f4f4f6;--rule:#e5e5ea;--rule2:#d4d4da;--ink:#111;--mut:#555;--mut2:#777}
  body{background:#fff;padding:0}.pay,.tools,.nav,.card,.sheet{display:none!important}.doc{box-shadow:none;border:0}.dh{position:static}.qr{display:flex!important}
  .cf code{background:#f1f1f4;color:#222}.row{break-inside:avoid}
}
@media(prefers-reduced-motion:reduce){*{animation:none!important}}
</style>
</head>
<body>
<div class="wrap">
  <div class="top">
    <div class="brand"><div class="lg"><?= $logo ? '<img src="' . $e($logo) . '" alt="">' : $e(mb_substr($shopName ?: 'O', 0, 1)) ?></div><div><b><?= $e($shopName) ?></b><span>صورت‌حساب همکاری<?= $u ? ' · ' . $e($u['name'] ?: '') : '' ?></span></div></div>
    <?php if ($u): ?><nav class="nav"><a href="#doc" class="on">فاکتور</a><a href="#now">دوره جاری</a><a href="#all">همه فاکتورها</a></nav><?php endif; ?>
  </div>

<?php if (!$u): ?>
  <div class="doc"><div class="stripe"></div><div class="empty"><div class="ic">🔒</div><h1>این لینک معتبر نیست</h1><p>لینک فاکتور را دوباره از داخل ربات باز کنید.</p></div></div>
<?php elseif ($view): $st = $stats($items); $sumItems = array_sum(array_column($items, 'p')); ?>
  <article class="doc" id="doc"><div class="stripe"></div>
    <div class="pad" style="position:relative">
      <div class="head"><div><h1>فاکتور تسویه</h1><div class="no num">#<?= $fa(str_pad((string)$view['id'], 4, '0', STR_PAD_LEFT)) ?></div></div>
        <span class="st <?= $paid ? 'paid' : ($late ? 'late' : 'open') ?>"><i></i><?= $paid ? 'تسویه شده' : ($late ? 'سررسید گذشته' : 'در انتظار پرداخت') ?></span></div>
    </div>
    <div class="parties"><div><div class="lb">فروشنده</div><b><?= $e($shopName) ?></b><span dir="ltr"><?= $e($support) ?></span></div>
      <div><div class="lb">همکار</div><b><?= $e($u['name'] ?: '—') ?></b><span class="num">آیدی <?= $fa($uid) ?></span></div></div>
    <div class="facts"><div><div class="lb">تاریخ صدور</div><b><?= $d($view['created_at']) ?></b></div><div><div class="lb">مهلت پرداخت</div><b><?= $d($view['due_at'], 'j F · H:i') ?></b></div>
      <div><div class="lb">از تاریخ</div><b><?= $d($view['period_from']) ?></b></div><div><div class="lb">تا تاریخ</div><b><?= $d($view['period_to']) ?></b></div></div>

    <div class="pad" style="position:relative">
      <?php if ($paid): ?><div class="stamp">پرداخت شد · <?= $d($view['paid_at'], 'j F') ?></div><?php endif; ?>
      <div class="due"><div><div class="lb"><?= $paid ? 'مبلغ پرداخت‌شده' : ($left < (int)$view['amount'] ? 'مانده قابل پرداخت' : 'مبلغ قابل پرداخت') ?></div>
          <div class="big num"><?= $m($paid ? $view['amount'] : $left) ?><small>تومان</small></div>
          <?php if (!$paid && $left < (int)$view['amount']): ?><p>از مبلغ <?= $m($view['amount']) ?> تومان، <?= $m((int)$view['amount'] - $left) ?> تومان پرداخت شده است.</p><?php endif; ?></div>
        <?php if (!$paid): ?><div class="clock <?= $late ? 'late' : '' ?>"><b id="cd" data-t="<?= (int)$view['due_at'] ?>"><?= $late ? 'مهلت تمام شده' : '' ?></b><span><?= $late ? 'خرید اعتباری تا تسویه بسته است' : 'تا پایان مهلت پرداخت' ?></span></div><?php endif; ?></div>
      <?php if (!$paid): $span = max(1, $view['due_at'] - $view['created_at']); $pct = max(2, min(100, round((time() - $view['created_at']) / $span * 100))); ?><div class="track <?= $late ? 'late' : '' ?>"><i style="width:<?= $pct ?>%"></i></div><?php endif; ?>
    </div>

    <div class="pad" style="padding-top:0">
      <div class="kpis"><div class="kpi"><b class="num"><?= $fa($st['n']) ?></b><span>خرید و تمدید</span></div><div class="kpi"><b class="num"><?= $fa($st['cfg']) ?></b><span>کانفیگ جدید</span></div>
        <div class="kpi"><b class="num"><?= $st['vol'] ? $gb($st['vol']) : '—' ?></b><span>حجم کل</span></div><div class="kpi"><b class="num"><?= $fa($st['days']) ?></b><span>روز خرید</span></div></div>
      <?php if (count($st['kind']) > 0 && $sumItems > 0): ?>
        <div class="mix"><?php foreach ($st['kind'] as $k => $v): ?><i class="<?= $KC[$k] ?? 'k1' ?>" style="width:<?= round($v / $sumItems * 100, 1) ?>%;background:var(--c)"></i><?php endforeach; ?></div>
        <div class="leg"><?php foreach ($st['kind'] as $k => $v): ?><span class="<?= $KC[$k] ?? 'k1' ?>"><?= $e($k) ?> <?= $m($v) ?></span><?php endforeach; ?></div>
      <?php endif; ?>
    </div>

    <div class="pad" style="padding-top:4px">
      <div class="sect"><h2>ریز خریدها</h2><span>به ترتیب روز</span></div>
      <?= $items ? iv_rows($items, $byDay, $KC, $fa, $m, $d, $e, $gb) : '<div class="none">این فاکتور مانده دوره‌های قبل است و خرید تازه‌ای ندارد.</div>' ?>
      <div class="tot">
        <div class="qr"><?php if ($qr): ?><img src="<?= $qr ?>" alt="QR"><div>برای دیدن این فاکتور<br>و پرداخت آنلاین اسکن کنید</div><?php endif; ?></div>
        <div class="t">
          <div><span>جمع خریدهای دوره</span><b><?= $m($sumItems) ?></b></div>
          <?php if ($sumItems !== (int)$view['amount']): ?><div><span><?= (int)$view['amount'] > $sumItems ? 'بدهی دوره‌های قبل' : 'کسر از موجودی' ?></span><b><?= $m(abs((int)$view['amount'] - $sumItems)) ?></b></div><?php endif; ?>
          <div class="g"><span>مبلغ فاکتور</span><b><?= $m($view['amount']) ?></b></div>
          <?php if (!$paid && $left < (int)$view['amount']): ?><div><span>پرداخت‌شده</span><b><?= $m((int)$view['amount'] - $left) ?></b></div><div class="lf"><span>مانده</span><b><?= $m($left) ?></b></div><?php endif; ?>
        </div>
      </div>
    </div>
    <div class="foot"><span>مبالغ به تومان · قیمت‌ها همان قیمت همکاری لحظه خرید است</span><span>صادر شده توسط <?= $e($shopName) ?></span></div>
  </article>
  <div class="tools"><button class="btn gh" onclick="print()">🖨 چاپ یا ذخیره PDF</button><a class="btn gh" href="<?= $e($botLink) ?>">بازگشت به ربات</a></div>
<?php else: ?>
  <div class="doc" id="doc"><div class="stripe"></div><div class="empty"><div class="ic">✨</div><h1>فاکتور بازی ندارید</h1>
    <p><?= $debt > 0 ? 'بدهی فعلی شما ' . $m($debt) . ' تومان است و در فاکتور بعدی می‌آید؛ اگر بخواهید همین الان هم می‌توانید تسویه کنید.' : 'همه فاکتورهای شما تسویه شده‌اند.' ?></p></div></div>
<?php endif; ?>

<?php if ($u): $ps = $stats($period); $lim = pp_limit($uid, $cfg); ?>
  <section class="card" id="now">
    <div class="sect"><h2>دوره جاری</h2><span>فاکتور بعدی: <?= $d(pp_next($cfg), 'l j F · H:i') ?></span></div>
    <div class="kpis" style="margin-bottom:14px"><div class="kpi"><b class="num"><?= $m($debt) ?></b><span>بدهی فعلی (تومان)</span></div><div class="kpi"><b class="num"><?= $lim > 0 ? $m($lim) : '∞' ?></b><span>سقف اعتبار</span></div>
      <div class="kpi"><b class="num"><?= $fa($ps['n']) ?></b><span>خرید از آخرین فاکتور</span></div><div class="kpi"><b class="num"><?= $lim > 0 ? $fa(min(100, round($debt / max(1, $lim) * 100))) . '٪' : '—' ?></b><span>مصرف اعتبار</span></div></div>
    <?= $period ? iv_rows($period, $byDay, $KC, $fa, $m, $d, $e, $gb) : '<div class="none">از آخرین فاکتور خریدی نداشته‌اید.</div>' ?>
  </section>
  <?php if ($hist): ?><section class="card" id="all"><div class="sect"><h2>همه فاکتورها</h2><span><?= $fa(count($hist)) ?> فاکتور</span></div>
    <?php foreach ($hist as $h): $hl = $h['state'] === 'open' ? pp_left($h, (int)$u['wallet']) : 0; $hlate = $h['state'] === 'open' && $h['due_at'] < time(); ?>
      <a class="hl<?= $view && (int)$view['id'] === (int)$h['id'] ? ' cur' : '' ?>" href="<?= $e($self . '&i=' . $h['id']) ?>"><span class="dot <?= $h['state'] === 'paid' ? '' : ($hlate ? 'l' : 'o') ?>"></span>
        <div><div class="n num">#<?= $fa(str_pad((string)$h['id'], 4, '0', STR_PAD_LEFT)) ?></div><div class="w"><?= $d($h['created_at'], 'j F Y') ?> · <?= $h['state'] === 'paid' ? 'تسویه ' . $d($h['paid_at'], 'j F') : ($hlate ? 'سررسید گذشته' : 'باز · مانده ' . $m($hl)) ?></div></div>
        <span class="a"><?= $m($h['amount']) ?></span></a>
    <?php endforeach; ?></section><?php endif; ?>
<?php endif; ?>
</div>

<?php if ($u && $payAmount > 0): ?>
<div class="pay"><div class="in"><button class="btn" id="payBtn">💳 پرداخت <?= $m($payAmount) ?> تومان</button></div></div>
<div class="sheet" id="sheet" onclick="if(event.target===this)this.classList.remove('on')"><div class="box" role="dialog" aria-label="روش پرداخت"><div class="gr"></div><h3>روش پرداخت را انتخاب کنید</h3><div class="sa num" id="sa"></div><div id="gws"></div>
  <p class="note">بعد از تأیید پرداخت، فاکتور خودکار تسویه می‌شود و در ربات به شما خبر می‌دهیم.</p></div></div>
<?php endif; ?>
<script>
(function(){
  var fa=function(s){return String(s).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d]})};
  var esc=function(s){return String(s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})};
  var cd=document.getElementById('cd');
  if(cd&&!cd.textContent){var t=+cd.dataset.t,tick=function(){var s=t-Math.floor(Date.now()/1000);if(s<=0){cd.textContent='مهلت تمام شده';return}var h=Math.floor(s/3600),m=Math.floor(s%3600/60);
    cd.textContent=fa(h>=24?Math.floor(h/24)+' روز و '+(h%24)+' ساعت':(h?h+' ساعت و ':'')+m+' دقیقه')};tick();setInterval(tick,30000)}
  document.querySelectorAll('.nav a').forEach(function(a){a.onclick=function(){document.querySelectorAll('.nav a').forEach(function(x){x.classList.toggle('on',x===a)})}});
  var b=document.getElementById('payBtn'),sh=document.getElementById('sheet');if(!b)return;
  document.addEventListener('keydown',function(e){if(e.key==='Escape')sh.classList.remove('on')});
  b.onclick=function(){b.disabled=true;var old=b.textContent;b.textContent='لحظه‌ای صبر کنید…';
    fetch(location.href,{method:'POST',credentials:'same-origin'}).then(function(r){return r.json()}).then(function(r){b.disabled=false;b.textContent=old;
      if(!r.ok){alert(r.msg||'خطا');return}if(r.paid){location.reload();return}
      document.getElementById('sa').textContent=fa(Number(r.amount).toLocaleString('en-US'))+' تومان';
      var h='';(r.web||[]).forEach(function(g){h+='<a class="gw" href="'+esc(g.u)+'"><i>'+esc(g.i)+'</i><span>'+esc(g.t)+'<small>پرداخت آنلاین در همین صفحه</small></span></a>'});
      h+='<a class="gw" href="'+esc(r.bot)+'"><i>🤖</i><span>پرداخت داخل ربات<small>'+esc((r.inBot&&r.inBot.length?r.inBot.slice(0,4).join('، '):'روش‌های پرداخت ربات'))+'</small></span></a>';
      document.getElementById('gws').innerHTML=h;sh.classList.add('on')}).catch(function(){b.disabled=false;b.textContent=old;alert('ارتباط برقرار نشد؛ دوباره امتحان کنید.')})};
})();
</script>
<!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body>
</html>
