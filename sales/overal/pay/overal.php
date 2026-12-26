<?php
/** «OverPay»: phone → source card → holder → destination card + amount → waiting / approved / rejected. */
include '../baseInfo.php';
include '../config.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$hash = preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['hash_id'] ?? $_POST['hash_id'] ?? ''));
$pay = $hash !== '' ? ov_q("SELECT * FROM pays WHERE hash_id=?", 's', $hash) : [];
$pay = $pay[0] ?? null;
$on = function_exists('ov_gw_on') && ov_gw_on('overal');

function op_json($a) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
function op_state($pay) {
    $s = (string)$pay['state'];
    if (in_array($s, ['pending', 'send'], true)) return 'wait';
    if ($s === 'declined') return 'no';
    return 'ok';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
    if (!$pay) op_json(['ok' => false, 'msg' => 'این فاکتور پیدا نشد.']);
    $a = (string)($in['a'] ?? '');
    if ($a === 'st') { $o = ov_opay_get($hash); op_json(['ok' => true, 'st' => op_state($pay), 'hit' => !empty($o['hit']) && op_state($pay) === 'wait', 'reason' => $o['reason'] ?? '']); }
    // v51: «واریز کردم» on an invoice that is already approved is not an error — show the success page
    if (in_array($a, ['paid', 'confirm'], true) && op_state($pay) === 'ok') op_json(['ok' => true, 'st' => 'ok']);
    if (!in_array($pay['state'], ['pending', 'send'], true)) op_json(['ok' => false, 'st' => op_state($pay), 'msg' => 'این فاکتور قبلاً بررسی شده است.']);
    if ($a === 'confirm') {      // v51: the page showed «در حال بررسی» long enough; approve the payment the bank SMS matched
        $o = ov_opay_get($hash);
        if (empty($o['hit'])) op_json(['ok' => true, 'st' => 'wait']);
        if (empty($o['paid']) || time() - (int)$o['paid'] < 4) op_json(['ok' => true, 'st' => 'wait', 'hit' => true]);
        $ok = ov_opay_finish_hit($hash);
        op_json(['ok' => true, 'st' => $ok ? 'ok' : 'wait']);
    }
    if (!$on) op_json(['ok' => false, 'msg' => 'این درگاه فعلاً خاموش است.']);
    if ($a === 'info') {
        $phone = preg_replace('/\D/', '', ov_en_digits($in['phone'] ?? ''));
        $card = preg_replace('/\D/', '', ov_en_digits($in['card'] ?? ''));
        $holder = trim(mb_substr(strip_tags((string)($in['holder'] ?? '')), 0, 60));
        if (!preg_match('/^09\d{9}$/', $phone)) op_json(['ok' => false, 'msg' => 'شماره موبایل درست نیست.']);
        if (!ov_luhn($card)) op_json(['ok' => false, 'msg' => 'شماره کارت مبدا معتبر نیست.']);
        if (mb_strlen($holder) < 3) op_json(['ok' => false, 'msg' => 'نام صاحب کارت را کامل بنویسید.']);
        $o = ov_opay_get($hash);
        if (empty($o['dest'])) {
            // next card in turn, and a few random toman so the bank SMS points to this invoice only
            if (function_exists('ov_card_rotate')) ov_card_rotate();
            $pk = ov_json_setting('PAYMENT_KEYS');
            $o['dest'] = trim((string)($pk['bankAccount'] ?? '')); $o['destHolder'] = trim((string)($pk['holderName'] ?? ''));
            $cc = ov_gwc('card'); $oc = ov_gwc('overal');
            if (!empty($oc['rand']) || !empty($cc['rand']) || !empty($oc['sms'])) {
                $lo = (int)($oc['randMin'] ?? $cc['randMin'] ?? 50); $hi = max($lo, (int)($oc['randMax'] ?? $cc['randMax'] ?? 800));
                ov_q("UPDATE pays SET price = price + ? WHERE hash_id=? AND state='pending'", 'is', random_int($lo, $hi), $hash);
            }
            ov_pay_card($hash, ['num' => $o['dest'], 'holder' => $o['destHolder']]);
        }
        $o = array_merge($o, ['phone' => $phone, 'card' => $card, 'holder' => $holder, 'at' => time()]);
        ov_opay_put($hash, $o);
        $p2 = ov_q("SELECT price FROM pays WHERE hash_id=?", 's', $hash);
        opay_tx_save(OVERAL_TENANT_ID, $hash, ['user_id' => (int)$pay['user_id'], 'kind' => (string)$pay['type'], 'amount' => (int)$p2[0]['price'], 'phone' => $phone,
            'src_card' => $card, 'holder' => $holder, 'dest_card' => $o['dest'], 'dest_holder' => $o['destHolder']]);
        op_json(['ok' => true, 'dest' => $o['dest'], 'destHolder' => $o['destHolder'], 'bank' => ov_bank_of($o['dest']), 'price' => (int)$p2[0]['price'],
                 'from' => substr($card, 0, 4) . ' ' . substr($card, 4, 2) . '** **** ' . substr($card, 12), 'bankFrom' => ov_bank_of($card)]);
    }
    if ($a === 'paid') {
        $o = ov_opay_get($hash);
        if (empty($o['dest'])) op_json(['ok' => false, 'msg' => 'اول مراحل قبل را کامل کنید.']);
        if (empty($o['paid'])) {
            $o['paid'] = time(); ov_opay_put($hash, $o);
            ov_q("UPDATE pays SET state='send' WHERE hash_id=? AND state='pending'", 's', $hash);
            opay_tx_save(OVERAL_TENANT_ID, $hash, ['state' => 'pending', 'paid_at' => date('Y-m-d H:i:s')]);
            ov_opay_notify_owner($hash);
        }
        op_json(['ok' => true]);
    }
    op_json(['ok' => false, 'msg' => 'درخواست نامعتبر']);
}

$o = $pay ? ov_opay_get($hash) : [];
[$title, $svc] = $pay ? ov_pay_label($pay) : ['', ''];

// v49: «در حال انتقال به درگاه پرداخت» — a short hand-off screen (10 s, or the button) before the payment page, like the other gateways
if ($pay && $on && !isset($_GET['go']) && in_array($pay['state'], ['pending', 'send'], true) && empty($o['phone'])) {
    $go = 'overal.php?hash_id=' . rawurlencode($hash) . '&go=1';
    $shop = (string)($GLOBALS['__overalTenant']['bot_name'] ?? '');
    $amt = (int)$pay['price'];
    $fa = function ($n) { return strtr((string)$n, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬']); };
    header('Cache-Control: no-store'); ?>
<!doctype html>
<html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#08080f">
<title>در حال انتقال به درگاه پرداخت</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;700;800&display=swap">
<style>
:root{--ink:#08080f;--text:#f2f1fa;--dim:#8a88a3;--line:rgba(255,255,255,.08);--vio:#7b5cff;--vio2:#a48bff;--ok:#3ddc97;color-scheme:dark}
*{box-sizing:border-box}html,body{height:100%}
body{margin:0;background:var(--ink);color:var(--text);font-family:"Vazirmatn",Tahoma,sans-serif;display:grid;place-items:center;padding:24px 16px;overflow:hidden}
.aur{position:fixed;inset:-20%;filter:blur(70px);pointer-events:none}
.aur i{position:absolute;border-radius:50%}
.aur i:nth-child(1){width:50vmax;height:50vmax;left:15%;top:-15%;background:radial-gradient(circle,rgba(123,92,255,.42),transparent 65%);animation:dr 16s ease-in-out infinite alternate}
.aur i:nth-child(2){width:40vmax;height:40vmax;right:-10%;bottom:-10%;background:radial-gradient(circle,rgba(200,80,255,.22),transparent 65%);animation:dr 20s ease-in-out -5s infinite alternate-reverse}
@keyframes dr{to{transform:translate(6vmax,5vmax) scale(1.12)}}
.box{position:relative;width:100%;max-width:400px;text-align:center;padding:34px 24px 24px;border-radius:30px;background:linear-gradient(180deg,rgba(22,22,34,.9),rgba(14,14,22,.96));border:1px solid var(--line);box-shadow:0 40px 90px -40px #000}
.lk{display:flex;align-items:center;justify-content:center;gap:8px;font-size:12px;color:var(--dim);margin-bottom:22px}
.lk svg{width:14px;height:14px;stroke:var(--ok);fill:none;stroke-width:2}
.dial{position:relative;width:150px;height:150px;margin:0 auto 22px}
.dial svg{width:100%;height:100%;transform:rotate(-90deg)}
.dial .t{stroke-dasharray:440;stroke-dashoffset:0;transition:stroke-dashoffset 1s linear}
.dial b{position:absolute;inset:0;display:grid;place-items:center;font-size:44px;font-weight:800}
.dial b small{display:block;font-size:12px;font-weight:500;color:var(--dim);margin-top:-30px}
h1{font-size:20px;margin:0 0 8px;font-weight:800}
.dots:after{content:"";animation:d 1.4s steps(4) infinite}
@keyframes d{0%{content:""}25%{content:"."}50%{content:".."}75%{content:"..."}}
p{color:var(--dim);font-size:13.5px;line-height:2;margin:0 0 20px}
.rows{border:1px solid var(--line);border-radius:18px;padding:6px 16px;margin-bottom:22px;text-align:right}
.rows div{display:flex;justify-content:space-between;padding:9px 0;font-size:13.5px}.rows div+div{border-top:1px solid var(--line)}
.rows span{color:var(--dim)}.rows b{font-weight:700}
.go{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;height:56px;border-radius:18px;border:0;cursor:pointer;color:#fff;font:800 16px "Vazirmatn",Tahoma,sans-serif;text-decoration:none;
  background:linear-gradient(120deg,#7b5cff,#a48bff 50%,#7b5cff);background-size:200% 100%;animation:fl 3s ease infinite;box-shadow:0 18px 40px -16px rgba(123,92,255,.9)}
@keyframes fl{50%{background-position:100% 0}}
.go svg{width:20px;height:20px;stroke:#fff;fill:none;stroke-width:2.2}
.ft{margin-top:16px;font-size:11.5px;color:#5b5a73}
@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
</style></head><body><div class="aur"><i></i><i></i></div>
<main class="box">
  <div class="lk"><svg viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2.5"/><path d="M8 11V8a4 4 0 1 1 8 0v3"/></svg>اتصال امن · OverPay</div>
  <div class="dial"><svg viewBox="0 0 160 160"><defs><linearGradient id="g" x1="0" x2="1"><stop offset="0" stop-color="#7b5cff"/><stop offset="1" stop-color="#c9b8ff"/></linearGradient></defs>
    <circle cx="80" cy="80" r="70" fill="none" stroke="rgba(255,255,255,.07)" stroke-width="8"/><circle class="t" id="t" cx="80" cy="80" r="70" fill="none" stroke="url(#g)" stroke-width="8" stroke-linecap="round"/></svg>
    <b><span id="n"><?= $fa(10) ?></span></b></div>
  <h1 class="dots">در حال انتقال به درگاه پرداخت</h1>
  <p>تا چند ثانیه دیگه به صفحه پرداخت منتقل می‌شی. اگه نمی‌خوای صبر کنی، دکمه پایین رو بزن.</p>
  <div class="rows"><?php if ($shop !== ''): ?><div><span>پذیرنده</span><b><?= htmlspecialchars($shop) ?></b></div><?php endif; ?>
    <div><span>مبلغ</span><b><?= $fa(number_format($amt)) ?> تومان</b></div><div><span>به ریال</span><b><?= $fa(number_format($amt * 10)) ?> ریال</b></div>
    <div><span>کد پرداخت</span><b dir="ltr"><?= htmlspecialchars($hash) ?></b></div></div>
  <a class="go" id="go" href="<?= htmlspecialchars($go) ?>"><svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l-6 6 6 6"/></svg>انتقال به درگاه پرداخت</a>
  <div class="ft">پرداخت کارت به کارت با تأیید خودکار</div>
</main>
<script>(function(){var s=10,n=document.getElementById('n'),t=document.getElementById('t'),u=document.getElementById('go').href,f=function(x){return String(x).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d];});};
var iv=setInterval(function(){s--;n.textContent=f(Math.max(0,s));t.style.strokeDashoffset=String(440*(1-s/10));if(s<=0){clearInterval(iv);location.replace(u);}},1000);})();</script>
<!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body></html>
<?php exit; }
$boot = [
    'hash' => $hash, 'found' => (bool)$pay, 'on' => $on, 'price' => (int)($pay['price'] ?? 0), 'title' => $title, 'svc' => $svc,
    'st' => $pay ? op_state($pay) : 'none', 'paid' => !empty($o['paid']), 'reason' => $o['reason'] ?? '',
    'dest' => $o['dest'] ?? '', 'destHolder' => $o['destHolder'] ?? '', 'bank' => ov_bank_of($o['dest'] ?? ''),
    'from' => !empty($o['card']) ? substr($o['card'], 0, 4) . ' ' . substr($o['card'], 4, 2) . '** **** ' . substr($o['card'], 12) : '', 'holder' => $o['holder'] ?? '',
    'sms' => !empty(ov_gwc('overal')['sms']), 'bot' => 'https://t.me/' . ($GLOBALS['__overalTenant']['bot_username'] ?? ''),
    'shop' => $GLOBALS['__overalTenant']['bot_name'] ?? '', 'trk' => $pay ? substr(preg_replace('/\D/', '', md5($hash)), 0, 10) : '',
];
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#08080f">
<title>OverPay</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;700;800&family=JetBrains+Mono:wght@400;500;700&display=swap">
<style>
[hidden]{display:none!important}
.note{display:flex;gap:10px;align-items:flex-start;padding:13px 14px;border-radius:16px;font-size:13px;line-height:1.9;margin:0 0 16px}
.note svg{flex:0 0 18px;width:18px;height:18px;margin-top:3px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round}
.note.warn{background:rgba(245,180,91,.08);border:1px solid rgba(245,180,91,.32);color:#f7c987}
.note.info{background:rgba(123,92,255,.08);border:1px solid rgba(123,92,255,.3);color:#c7b8ff}
.note b{color:#fff;font-weight:700}
.ring.no{border-color:rgba(255,107,138,.5);background:radial-gradient(circle,rgba(255,107,138,.18),rgba(255,107,138,.03) 70%);box-shadow:0 0 50px -10px rgba(255,107,138,.5)}
.ring.no svg{stroke:var(--bad)}
.ring.no::after{background:#ffc2cf;box-shadow:0 0 14px 3px rgba(255,107,138,.9)}
.rows .noc{color:var(--bad);font-weight:700}

/* layout: one quiet glass card on near-black; each step opens with a glowing ring icon, details sit in hairline rows (after the gateway screenshot) */
:root{
  --ink:#08080f; --card:#101019; --card2:#15151f; --line:rgba(255,255,255,.07); --line2:rgba(255,255,255,.12);
  --text:#f2f1fa; --dim:#8a88a3; --faint:#5b5a73; --vio:#7b5cff; --vio2:#a48bff; --ok:#3ddc97; --warn:#f5b45b; --bad:#ff6b8a;
  --f-body:"Vazirmatn",Tahoma,sans-serif; --f-num:"JetBrains Mono",ui-monospace,monospace;
  color-scheme:dark;
}
*{box-sizing:border-box}
html,body{height:100%}
body{margin:0;background:var(--ink);color:var(--text);font-family:var(--f-body);direction:rtl;
  padding-left:max(16px,env(safe-area-inset-left,0px));padding-right:max(16px,env(safe-area-inset-right,0px));padding-block:36px;
  display:flex;justify-content:center;align-items:flex-start;min-height:100%;overflow-x:hidden}
body::before{content:"";position:fixed;inset:0;pointer-events:none;z-index:0;
  background-image:linear-gradient(rgba(255,255,255,.028) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.028) 1px,transparent 1px);background-size:44px 44px;
  mask-image:radial-gradient(70% 55% at 50% 30%,#000,transparent 80%)}
.aur{position:fixed;inset:-20%;pointer-events:none;z-index:0;filter:blur(60px);opacity:.9}
.aur i{position:absolute;border-radius:50%;mix-blend-mode:screen}
.aur i:nth-child(1){width:46vmax;height:46vmax;left:20%;top:-12%;background:radial-gradient(circle,rgba(123,92,255,.42),transparent 65%);animation:drift 18s ease-in-out infinite alternate}
.aur i:nth-child(2){width:38vmax;height:38vmax;right:-6%;top:30%;background:radial-gradient(circle,rgba(70,60,255,.30),transparent 65%);animation:drift 22s ease-in-out -6s infinite alternate-reverse}
.aur i:nth-child(3){width:34vmax;height:34vmax;left:-8%;bottom:-10%;background:radial-gradient(circle,rgba(200,80,255,.22),transparent 65%);animation:drift 26s ease-in-out -3s infinite alternate}
@keyframes drift{to{transform:translate(6vmax,5vmax) scale(1.15)}}
.wrap{position:relative;z-index:1;width:100%;max-width:420px}
.card{position:relative;border-radius:30px;padding:30px 24px 24px;background:linear-gradient(180deg,rgba(22,22,34,.92),rgba(14,14,22,.96));
  border:1px solid var(--line);box-shadow:0 40px 90px -40px rgba(0,0,0,.9),inset 0 1px 0 rgba(255,255,255,.04)}
@property --a{syntax:"<angle>";inherits:false;initial-value:0deg}
.card::before{content:"";position:absolute;inset:-1px;border-radius:31px;padding:1px;pointer-events:none;
  background:conic-gradient(from var(--a),transparent 0 62%,rgba(164,139,255,.9) 74%,rgba(255,255,255,.9) 78%,rgba(123,92,255,.6) 84%,transparent 92%);
  -webkit-mask:linear-gradient(#000 0 0) content-box,linear-gradient(#000 0 0);-webkit-mask-composite:xor;mask-composite:exclude;animation:rot 6s linear infinite}
@keyframes rot{to{--a:360deg}}
.eyebrow{display:flex;align-items:center;justify-content:center;gap:10px;font:500 12px var(--f-num);letter-spacing:4px;color:var(--faint);direction:ltr;margin:0 0 26px}
.eyebrow i{width:7px;height:7px;border-radius:50%;background:var(--vio);box-shadow:0 0 12px var(--vio);animation:pulse 2.4s ease-in-out infinite}
@keyframes pulse{50%{opacity:.35}}
.ring{width:104px;height:104px;margin:0 auto 22px;border-radius:50%;display:grid;place-items:center;position:relative;
  background:radial-gradient(circle at 50% 50%,rgba(123,92,255,.20),rgba(123,92,255,.04) 70%);border:1px solid rgba(123,92,255,.45);
  box-shadow:0 0 50px -10px rgba(123,92,255,.55),inset 0 0 24px rgba(123,92,255,.15)}
.ring::before{content:"";position:absolute;inset:-9px;border-radius:50%;border:1px dashed rgba(123,92,255,.22);animation:sp 24s linear infinite}
.ring::after{content:"";position:absolute;width:8px;height:8px;border-radius:50%;background:#c9b8ff;box-shadow:0 0 14px 3px rgba(164,139,255,.9);
  top:50%;left:50%;margin:-4px;animation:orbit 3.2s linear infinite}
@keyframes orbit{from{transform:rotate(0) translateX(61px)}to{transform:rotate(360deg) translateX(61px)}}
.ring.ok::after{background:#bff5dc;box-shadow:0 0 14px 3px rgba(61,220,151,.9)}
.ring svg{width:38px;height:38px;stroke:var(--vio2);fill:none;stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round}
.ring .spin{width:38px;height:38px;border-radius:50%;border:2.5px solid rgba(123,92,255,.18);border-top-color:var(--vio2);border-left-color:var(--vio2);animation:sp 1s linear infinite}
@keyframes sp{to{transform:rotate(360deg)}}
.ring.ok{border-color:rgba(61,220,151,.5);background:radial-gradient(circle,rgba(61,220,151,.18),rgba(61,220,151,.03) 70%);box-shadow:0 0 50px -10px rgba(61,220,151,.5)}
.ring.ok svg{stroke:var(--ok)}
h1{font-size:21px;font-weight:700;text-align:center;margin:0 0 10px;text-wrap:balance}
.sub{color:var(--dim);font-size:14px;line-height:1.95;text-align:center;margin:0 auto 22px;max-width:34ch}
.sep{display:flex;align-items:center;gap:12px;color:var(--faint);font-size:12px;margin:4px 0 2px}
.sep::before,.sep::after{content:"";flex:1;height:1px;background:linear-gradient(90deg,transparent,var(--line2),transparent)}
.rows{margin:0 0 20px}
.rows div{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:15px 2px;border-bottom:1px solid var(--line);font-size:14.5px}
.rows span{color:var(--dim)}
.rows b{font-weight:500}
.rows .num{font-family:var(--f-num);direction:ltr;letter-spacing:.5px}
.rows .vio{color:var(--vio2);font-weight:700}
.rows .okc{color:var(--ok);font-weight:700}
.tick{stroke-dasharray:24;stroke-dashoffset:24}
.step.on .tick{animation:draw .6s .25s ease forwards}
@keyframes draw{to{stroke-dashoffset:0}}
.wait{display:flex;align-items:center;justify-content:center;gap:8px;color:var(--dim);font-size:12.5px;margin:14px 0 0}
.wait i{width:6px;height:6px;border-radius:50%;background:var(--vio2);animation:pulse 1.2s ease-in-out infinite}
.rows .big{font:700 18px var(--f-num)}
.rows .big em{font:400 12px var(--f-body);color:var(--dim);font-style:normal;margin-right:4px}
label{display:block;font-size:12.5px;color:var(--dim);margin:0 0 9px}
.field{position:relative}
input{width:100%;height:58px;border-radius:18px;border:1px solid var(--line2);background:#0b0b13;color:var(--text);font:500 19px var(--f-num);padding:0 18px;letter-spacing:1.5px;direction:ltr;text-align:left;transition:border-color .2s,box-shadow .2s}
input.fa{font:500 16px var(--f-body);direction:rtl;text-align:right;letter-spacing:0}
input::placeholder{color:#3d3c52}
input:focus{outline:none;border-color:rgba(123,92,255,.7);box-shadow:0 0 0 5px rgba(123,92,255,.12)}
.bank{position:absolute;right:16px;top:50%;transform:translateY(-50%);font:500 12.5px var(--f-body);color:var(--vio2)}
.err{color:var(--bad);font-size:12.5px;min-height:22px;margin-top:9px}
.btn{width:100%;height:58px;border-radius:18px;font:600 16px var(--f-body);cursor:pointer;transition:transform .15s,background .2s,border-color .2s;margin-top:6px}
.btn.main{border:0;color:#fff;background:linear-gradient(180deg,#8a6dff,#6a4cf0);box-shadow:0 18px 40px -18px rgba(123,92,255,.95),inset 0 1px 0 rgba(255,255,255,.25)}
.btn.out{background:transparent;color:var(--text);border:1px solid var(--line2);font-weight:400}
.btn.out:hover{border-color:rgba(123,92,255,.5)}
.btn:active{transform:scale(.985)}
.btn:focus-visible,.cp:focus-visible{outline:2px solid var(--vio2);outline-offset:3px}
.step{display:none}.step.on{display:block;animation:in .4s cubic-bezier(.2,.7,.2,1) both}
@keyframes in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
.dots{display:flex;justify-content:center;gap:7px;margin:22px 0 0}
.dots i{width:6px;height:6px;border-radius:6px;background:rgba(255,255,255,.1);transition:width .3s,background .3s}
.dots i.on{width:22px;background:var(--vio)}
/* destination card */
.tilt{perspective:900px}
.bcard{transform-style:preserve-3d;transition:transform .25s ease-out;will-change:transform}
.bcard .holo{position:absolute;inset:0;border-radius:22px;pointer-events:none;mix-blend-mode:color-dodge;opacity:.35;
  background:radial-gradient(circle at var(--mx,70%) var(--my,20%),rgba(255,255,255,.55),transparent 40%),conic-gradient(from 120deg at var(--mx,70%) var(--my,20%),#7b5cff,#36e3ff,#ff5ec4,#7b5cff)}
.bcard{position:relative;aspect-ratio:1.586;max-width:100%;border-radius:22px;padding:20px 22px;margin:0 0 14px;overflow:hidden;color:#fff;
  background:radial-gradient(90% 120% at 100% 0%,rgba(164,139,255,.45),transparent 60%),radial-gradient(80% 90% at 0% 100%,rgba(70,40,190,.75),transparent 70%),#1b1340;
  border:1px solid rgba(164,139,255,.35);box-shadow:0 26px 50px -24px rgba(123,92,255,.9)}
.bcard::before{content:"";position:absolute;inset:0;background-image:radial-gradient(rgba(255,255,255,.12) 1px,transparent 1.2px);background-size:14px 14px;opacity:.35;mask-image:linear-gradient(135deg,#000,transparent 60%)}
.bcard::after{content:"";position:absolute;inset:0;background:linear-gradient(115deg,transparent 35%,rgba(255,255,255,.14) 48%,transparent 60%);transform:translateX(-130%);animation:shine 4.5s ease-in-out 1.2s infinite}
@keyframes shine{to{transform:translateX(130%)}}
.bc-top{position:relative;display:flex;justify-content:space-between;align-items:center;font-size:13.5px;font-weight:700}
.chip{width:42px;height:31px;border-radius:7px;background:linear-gradient(135deg,#f3d98a,#a87c2b);position:relative}
.chip::before{content:"";position:absolute;inset:8px 0;border-block:1px solid rgba(0,0,0,.25)}
.bc-num{position:relative;font:700 clamp(15px,4.6vw,21px) var(--f-num);letter-spacing:1.6px;white-space:nowrap;direction:ltr;text-align:center;margin:24px 0 16px}
.bc-foot{position:relative;display:flex;justify-content:space-between;align-items:flex-end;font-size:11.5px;color:rgba(255,255,255,.75)}
.bc-foot b{display:block;font-size:15px;color:#fff;margin-top:3px}
.bc-foot .mark{font:500 11px var(--f-num);letter-spacing:3px}
.cps{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0 0 6px}
.cps .cp[data-copy=card]{grid-column:1/-1}
.cp{height:48px;border-radius:15px;border:1px solid var(--line2);background:rgba(255,255,255,.025);color:var(--text);font:500 13.5px var(--f-body);cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px}
.cp svg{width:16px;height:16px;stroke:currentColor;fill:none;stroke-width:1.8}
.cp.done{border-color:rgba(61,220,151,.55);color:var(--ok)}
.timer{text-align:center;font-size:13px;color:var(--warn);margin:4px 0 0}
.timer b{font:600 14px var(--f-num)}
.lock{display:flex;justify-content:center;align-items:center;gap:7px;color:var(--faint);font-size:12px;margin-top:18px}
.lock svg{width:13px;height:13px;stroke:currentColor;fill:none;stroke-width:1.8}

@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
</style>
</head>
<body>
<div class="aur" aria-hidden="true"><i></i><i></i><i></i></div>
<main class="wrap">
  <section class="card" aria-live="polite">
    <div class="eyebrow">OVERAL PAYMENT <i></i></div>

    <div class="step" data-s="0">
      <div class="ring no"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/></svg></div>
      <h1 id="xTitle">فاکتور پیدا نشد</h1>
      <p class="sub" id="xSub">این لینک پرداخت معتبر نیست یا منقضی شده. از داخل ربات دوباره روی دکمه پرداخت بزنید.</p>
      <a class="btn out" style="display:grid;place-items:center;text-decoration:none" href="<?= htmlspecialchars($boot['bot']) ?>">بازگشت به ربات</a>
    </div>

    <div class="step" data-s="1">
      <div class="ring"><svg viewBox="0 0 24 24"><rect x="6" y="2.5" width="12" height="19" rx="3"/><path d="M10.5 18.5h3"/></svg></div>
      <h1>شماره موبایلت رو وارد کن</h1>
      <p class="sub">برای پیگیری پرداخت و اعلام نتیجه؛ شماره‌ای که همیشه در دسترسته.</p>
      <div class="sep">جزئیات سفارش</div>
      <div class="rows"><div><span id="oTitle">سرویس</span><b id="oSvc">—</b></div><div><span>مبلغ</span><b class="big js-amt">0<em>تومان</em></b></div></div>
      <label for="phone">شماره موبایل</label>
      <input id="phone" inputmode="tel" autocomplete="tel" placeholder="09xx xxx xxxx" maxlength="13">
      <div class="err" id="e1"></div>
      <button class="btn main" id="b1">ادامه</button>
    </div>

    <div class="step" data-s="2">
      <div class="ring"><svg viewBox="0 0 24 24"><rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="M2.5 10h19M6.5 15h4"/></svg></div>
      <h1>شماره کارت مبدا</h1>
      <p class="sub">کارتی که ازش واریز می‌کنی؛ فقط برای تطبیق پرداخت استفاده می‌شه.</p>
      <label for="src">۱۶ رقم کارت</label>
      <div class="field"><input id="src" inputmode="numeric" autocomplete="cc-number" placeholder="6037 9900 0000 0000" maxlength="19"><span class="bank" id="srcBank"></span></div>
      <div class="err" id="e2"></div>
      <button class="btn main" id="b2">ادامه</button>
      <button class="btn out" data-back="1">بازگشت</button>
    </div>

    <div class="step" data-s="3">
      <div class="ring"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg></div>
      <h1>نام صاحب کارت مبدا</h1>
      <p class="sub">همون اسمی که کارت یا حساب به نامشه.</p>
      <label for="holder">نام و نام خانوادگی</label>
      <input id="holder" class="fa" autocomplete="cc-name" placeholder="مثلاً علی رضایی">
      <div class="err" id="e3"></div>
      <button class="btn main" id="b3">نمایش کارت مقصد</button>
      <button class="btn out" data-back="2">بازگشت</button>
    </div>

    <div class="step" data-s="4">
      <h1>مبلغ رو به این کارت واریز کن</h1>
      <p class="sub">دقیقاً همین مبلغ رو واریز کن تا پرداختت سریع تأیید بشه.</p>
      <div class="tilt"><div class="bcard" id="bcard" aria-label="کارت مقصد"><span class="holo"></span>
        <div class="bc-top"><span id="dBank">کارت مقصد</span><div class="chip"></div></div>
        <div class="bc-num" id="dNum">—</div>
        <div class="bc-foot"><div>به نام<b id="dName">—</b></div><span class="mark">OVERAL</span></div>
      </div></div>
      <div class="cps">
        <button class="cp" data-copy="card"><svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg>کپی شماره کارت</button>
        <button class="cp" data-copy="amount"><svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg>کپی مبلغ به تومان</button>
        <button class="cp" data-copy="rial"><svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg>کپی مبلغ به ریال</button>
      </div>
      <div class="rows">
        <div><span>مبلغ قابل واریز</span><b class="big js-amt">0<em>تومان</em></b></div>
        <div><span>از کارت</span><b class="num" id="fromCard">—</b></div>
        <div><span>صاحب کارت مبدا</span><b id="fromName">—</b></div>
      </div>
      <div class="note warn" role="note"><svg viewBox="0 0 24 24"><path d="M12 3 2 20h20L12 3z"/><path d="M12 10v4M12 17h.01"/></svg>
        <div>مبلغ رو <b>دقیقاً همین عدد</b> واریز کن، حتی رقم‌های آخرش. اگه مبلغ واریزی دقیق نباشه، پرداخت <b>تأیید نمی‌شه و رد می‌شه</b>.</div></div>
      <div class="err" id="e4"></div>
      <button class="btn main" id="b4">واریز کردم</button>
      <p class="timer">مهلت واریز <b id="tm">15:00</b></p>
    </div>

    <div class="step" data-s="5">
      <div class="ring"><div class="spin"></div></div>
      <h1>در حال بررسی واریز</h1>
      <p class="sub">لطفاً این صفحه رو نبند؛ به محض تأیید، سرویست از طریق ربات ارسال می‌شه.</p>
      <div class="sep">جزئیات تراکنش</div>
      <div class="rows">
        <div><span>کد پیگیری</span><b class="num js-trk">—</b></div>
        <div><span>درگاه</span><b>OverPay</b></div>
        <div><span>مبلغ</span><b class="num js-amt2">0</b></div>
        <div><span>وضعیت</span><b class="vio">در انتظار تأیید</b></div>
      </div>
      <div class="note info" role="note"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 8h.01M11 12h1v5h1"/></svg>
        <div>اگه پرداختت <b>تا ۳۰ دقیقه</b> تأیید نشد، از داخل ربات با <b>پشتیبانی</b> در تماس باش و کد پیگیری بالا رو بفرست تا بررسی بشه.</div></div>
      <a class="btn out" style="display:grid;place-items:center;text-decoration:none" href="<?= htmlspecialchars($boot['bot']) ?>">ارتباط با پشتیبانی / بازگشت به ربات</a>
      <p class="wait" id="waitTxt"><i></i>در حال بررسی…</p>
    </div>

    <div class="step" data-s="6">
      <div class="ring ok"><svg viewBox="0 0 24 24"><path class="tick" d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
      <h1>پرداخت تأیید شد</h1>
      <p class="sub">سرویست همین الان در ربات برات ارسال شد.</p>
      <div class="sep">جزئیات تراکنش</div>
      <div class="rows">
        <div><span>کد پیگیری</span><b class="num js-trk">—</b></div>
        <div><span>درگاه</span><b>OverPay</b></div>
        <div><span>مبلغ</span><b class="num js-amt2">0</b></div>
        <div><span>وضعیت</span><b class="okc">موفق</b></div>
      </div>
      <a class="btn main" style="display:grid;place-items:center;text-decoration:none" href="<?= htmlspecialchars($boot['bot']) ?>">بازگشت به ربات</a>
      <p class="wait" id="okBack" style="text-align:center">انتقال به ربات تا ۵ ثانیه دیگر…</p>
    </div>

    <div class="step" data-s="7">
      <div class="ring no"><svg viewBox="0 0 24 24"><path d="M7 7l10 10M17 7L7 17"/></svg></div>
      <h1>پرداخت تأیید نشد</h1>
      <p class="sub" id="noWhy">اگر فکر می‌کنید اشتباهی رخ داده، با پشتیبانی در تماس باشید.</p>
      <div class="note info" role="note"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 8h.01M11 12h1v5h1"/></svg>
        <div>اگه واقعاً واریز کردی، از داخل ربات با <b>پشتیبانی</b> تماس بگیر و کد پیگیری و تصویر فیش رو بفرست تا بررسی بشه.</div></div>
      <div class="sep">جزئیات تراکنش</div>
      <div class="rows">
        <div><span>کد پیگیری</span><b class="num js-trk">—</b></div>
        <div><span>مبلغ</span><b class="num js-amt2">0</b></div>
        <div><span>وضعیت</span><b class="noc">رد شد</b></div>
      </div>
      <a class="btn out" style="display:grid;place-items:center;text-decoration:none" href="<?= htmlspecialchars($boot['bot']) ?>">بازگشت به ربات</a>
    </div>

    <div class="dots" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
    <div class="lock"><svg viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>اطلاعات کارت فقط برای تطبیق واریز ذخیره می‌شود</div>
  </section>
</main>
<script>
var BOOT = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
(function(){
  var B=BOOT, $=function(id){return document.getElementById(id)};
  var BIN=<?= json_encode(OV_BANK_BIN, JSON_UNESCAPED_UNICODE) ?>;
  var en=function(s){return String(s).replace(/[۰-۹]/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)}).replace(/[٠-٩]/g,function(d){return '٠١٢٣٤٥٦٧٨٩'.indexOf(d)})};
  var digits=function(s){return en(s).replace(/\D/g,'')};
  var luhn=function(n){var s=0;for(var i=0;i<16;i++){var d=+n[i];if(i%2===0){d*=2;if(d>9)d-=9}s+=d}return s%10===0};
  var group=function(n){return String(n).replace(/\D/g,'').replace(/(\d{4})(?=\d)/g,'$1 ')};
  var money=function(v){return Number(v).toLocaleString('en-US')};
  var timer=null, poll=null;
  function api(a,extra){var b=Object.assign({a:a,hash_id:B.hash},extra||{});
    return fetch(location.pathname+'?hash_id='+encodeURIComponent(B.hash),{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(b),credentials:'same-origin'}).then(function(r){return r.json()})}
  function setAmt(p){B.price=p;document.querySelectorAll('.js-amt').forEach(function(e){e.firstChild.nodeValue=money(p)});document.querySelectorAll('.js-amt2').forEach(function(e){e.textContent=money(p)})}
  function go(n){document.querySelectorAll('.step').forEach(function(s){s.classList.toggle('on',+s.dataset.s===n)});
    document.querySelectorAll('.dots i').forEach(function(d,i){d.classList.toggle('on',n>0&&i===Math.min(n,5)-1)});
    document.querySelector('.dots').hidden=(n===0||n>5);
    var f=document.querySelector('.step.on input');if(f)setTimeout(function(){f.focus()},60);
    if(n===4){startTimer();startWatch()} if(n===5)startPoll(); else stopPoll(); if(n===6&&B.bot)goBot()}
  function startTimer(){clearInterval(timer);var t=15*60;timer=setInterval(function(){t--;if(t<0){clearInterval(timer);$('tm').textContent='تمام شد';return}
    $('tm').textContent=String(Math.floor(t/60)).padStart(2,'0')+':'+String(t%60).padStart(2,'0')},1000)}
  function stopPoll(){clearInterval(poll);poll=null}
  /* v51: the deposit can be found before (or without) «واریز کردم»: step 4 watches for it and moves on by itself;
     step 5 stays on screen at least 5 seconds, then asks for the approval and the buyer is sent back to the bot */
  var watch=null,inFive=0,confirming=false,HOLD=5000;
  function result(r){if(r.st==='ok'){go(6);return true}if(r.st==='no'){if(r.reason)$('noWhy').textContent='دلیل: '+r.reason;go(7);return true}return false}
  function tryConfirm(){if(confirming)return;var left=HOLD-(Date.now()-inFive);if(left>0){setTimeout(tryConfirm,left+50);return}
    confirming=true;$('waitTxt').lastChild.nodeValue='واریز پیدا شد؛ در حال تأیید…';
    api('confirm').then(function(r){confirming=false;if(!result(r)&&r.hit)setTimeout(tryConfirm,1500)}).catch(function(){confirming=false;setTimeout(tryConfirm,2500)})}
  function startWatch(){if(watch)return;watch=setInterval(function(){if(!document.querySelector('.step.on[data-s="4"]')){clearInterval(watch);watch=null;return}
    api('st').then(function(r){if(result(r))return;if(r.hit){clearInterval(watch);watch=null;api('paid').then(function(){clearInterval(timer);go(5)})}}).catch(function(){})},4000)}
  function startPoll(){if(poll)return;inFive=Date.now();$('waitTxt').lastChild.nodeValue=B.sms?'در حال تطبیق با پیامک بانک…':'در انتظار تأیید پشتیبانی…';
    var tick=function(){api('st').then(function(r){if(result(r))return;if(r.hit)tryConfirm()}).catch(function(){})};
    setTimeout(tick,1500);poll=setInterval(tick,3000)}
  var back=null;
  function goBot(){if(back)return;var n=5,el=$('okBack');back=setInterval(function(){n--;if(el)el.textContent='انتقال به ربات تا '+'۰۱۲۳۴۵۶۷۸۹'[Math.max(0,n)]+' ثانیه دیگر…';
    if(n<=0){clearInterval(back);location.href=B.bot}},1000)}
  function showDest(r){$('dNum').textContent=group(r.dest);$('dName').textContent=r.destHolder||'—';$('dBank').textContent=r.bank||'کارت مقصد';
    if(r.from)$('fromCard').textContent=r.from;if(r.holder)$('fromName').textContent=r.holder;if(r.price)setAmt(r.price)}
  function busy(b,on){b.disabled=on;b.style.opacity=on?.6:1}

  $('oTitle').textContent=B.title||'سرویس';$('oSvc').textContent=B.svc||B.shop||'—';setAmt(B.price);
  document.querySelectorAll('.js-trk').forEach(function(e){e.textContent=B.trk});

  $('phone').addEventListener('input',function(){var d=digits(this.value).slice(0,11);this.value=d.replace(/^(\d{4})(\d{0,3})(\d{0,4}).*/,function(m,a,b,c){return [a,b,c].filter(Boolean).join(' ')})});
  $('b1').onclick=function(){if(!/^09\d{9}$/.test(digits($('phone').value))){$('e1').textContent='شماره باید ۱۱ رقم باشد و با ۰۹ شروع شود.';return}$('e1').textContent='';go(2)};
  $('src').addEventListener('input',function(){var d=digits(this.value).slice(0,16);this.value=group(d);$('srcBank').textContent=d.length>=6?(BIN[d.slice(0,6)]||''):''});
  $('b2').onclick=function(){var d=digits($('src').value);if(d.length!==16){$('e2').textContent='شماره کارت ۱۶ رقم است.';return}if(!luhn(d)){$('e2').textContent='این شماره کارت معتبر نیست؛ دوباره چک کن.';return}$('e2').textContent='';go(3)};
  $('b3').onclick=function(){var v=$('holder').value.trim(),b=this;if(v.length<3||/\d/.test(v)){$('e3').textContent='نام صاحب کارت را کامل بنویس.';return}$('e3').textContent='';busy(b,true);
    api('info',{phone:digits($('phone').value),card:digits($('src').value),holder:v}).then(function(r){busy(b,false);if(!r.ok){$('e3').textContent=r.msg||'خطا';return}r.holder=v;showDest(r);go(4)})
      .catch(function(){busy(b,false);$('e3').textContent='ارتباط برقرار نشد؛ دوباره امتحان کن.'})};
  document.querySelectorAll('[data-back]').forEach(function(b){b.onclick=function(){go(+b.dataset.back)}});
  document.querySelectorAll('.cp').forEach(function(b){b.onclick=function(){var v=b.dataset.copy==='card'?digits($('dNum').textContent):b.dataset.copy==='rial'?String(B.price*10):String(B.price),old=b.innerHTML;
    var done=function(){b.classList.add('done');b.textContent='✓ کپی شد';setTimeout(function(){b.classList.remove('done');b.innerHTML=old},1600)};
    try{navigator.clipboard.writeText(v).then(done,done)}catch(e){done()}}});
  $('b4').onclick=function(){var b=this;busy(b,true);api('paid').then(function(r){busy(b,false);if(!r.ok){if(!result(r))$('e4').textContent=r.msg||'خطا';return}clearInterval(timer);go(5)}).catch(function(){busy(b,false);$('e4').textContent='ارتباط برقرار نشد؛ دوباره امتحان کن.'})};
  var bc=$('bcard');
  bc.parentNode.addEventListener('pointermove',function(e){var r=bc.getBoundingClientRect(),x=(e.clientX-r.left)/r.width,y=(e.clientY-r.top)/r.height;
    bc.style.transform='rotateY('+((x-.5)*16)+'deg) rotateX('+((.5-y)*12)+'deg)';bc.style.setProperty('--mx',(x*100)+'%');bc.style.setProperty('--my',(y*100)+'%')});
  bc.parentNode.addEventListener('pointerleave',function(){bc.style.transform=''});
  document.addEventListener('keydown',function(e){if(e.key==='Enter'){var b=document.querySelector('.step.on .btn.main');if(b&&b.tagName==='BUTTON')b.click()}});

  if(!B.found){go(0)}
  else if(B.st==='ok'){go(6)}
  else if(B.st==='no'){if(B.reason)$('noWhy').textContent='دلیل: '+B.reason;go(7)}
  else if(!B.on){$('xTitle').textContent='این درگاه فعلاً خاموش است';$('xSub').textContent='از داخل ربات روش پرداخت دیگری انتخاب کنید.';go(0)}
  else if(B.paid){showDest(B);go(5)}
  else if(B.dest){showDest(B);go(4)}
  else go(1);
})();
</script>
</body>
</html>
