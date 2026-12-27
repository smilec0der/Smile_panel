<?php
/**
 * v45: payment gateways — every gateway of the bot as a tile (switch + settings sheet), the shared card list,
 * «OverPay» with the phone guide (iPhone / Android) and the display order.
 */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/includ/settings.php';
require_once __DIR__ . '/../core/gateways.php';

const GW_ORDER_NAMES = ['wallet' => 'کیف پول', 'card' => 'کارت به کارت', 'overal' => 'OverPay', 'zarinpal' => 'زرین‌پال', 'nextpay' => 'نکست‌پی', 'zibal' => 'زیبال',
    'aqaye' => 'آقای پرداخت', 'nowpay' => 'NowPayments', 'weswap' => 'درگاه ارزی ریالی', 'tron' => 'ترون', 'stars' => 'استارز تلگرام',
    'paystar' => 'پی‌استار', 'vandar' => 'وندار', 'bitpay' => 'بیت‌پی', 'plisio' => 'Plisio', 'ton' => 'TON', 'pm' => 'پرفکت مانی'];
/* the bank of a card number (first 6 digits) */
const GW_BANKS = ['603799' => 'ملی', '589210' => 'سپه', '627648' => 'توسعه صادرات', '627961' => 'صنعت و معدن', '603770' => 'کشاورزی', '628023' => 'مسکن',
    '627760' => 'پست بانک', '502908' => 'توسعه تعاون', '627412' => 'اقتصاد نوین', '622106' => 'پارسیان', '639194' => 'پارسیان', '502229' => 'پاسارگاد', '639347' => 'پاسارگاد',
    '627488' => 'کارآفرین', '621986' => 'سامان', '639346' => 'سینا', '639607' => 'سرمایه', '636214' => 'آینده', '502806' => 'شهر', '502938' => 'دی',
    '603769' => 'صادرات', '610433' => 'ملت', '991975' => 'ملت', '627353' => 'تجارت', '585983' => 'تجارت', '589463' => 'رفاه', '505785' => 'ایران زمین',
    '505416' => 'گردشگری', '606373' => 'مهر ایران', '504172' => 'رسالت', '507677' => 'نور', '606256' => 'ملل', '505801' => 'کوثر', '628157' => 'توسعه'];

function gw_order_full() {
    $o = json_decode((string)setting_get('GATEWAY_ORDER', '[]'), true);
    $o = is_array($o) ? array_values(array_intersect($o, array_keys(GW_ORDER_NAMES))) : [];
    foreach (array_keys(GW_ORDER_NAMES) as $g) if (!in_array($g, $o, true)) $o[] = $g;
    return $o;
}
function en_num_keep($s) { return strtr((string)$s, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']); }
function gw_luhn($n) { if (!preg_match('/^\d{16}$/', $n)) return false; $s = 0; for ($i = 0; $i < 16; $i++) { $d = (int)$n[$i]; if ($i % 2 === 0) { $d *= 2; if ($d > 9) $d -= 9; } $s += $d; } return $s % 10 === 0; }
function gw_cards() {
    $l = array_values((array)json_decode((string)setting_get('CARDS', '[]'), true));
    if (!$l) { $k = setting_json('PAYMENT_KEYS'); $n = trim((string)($k['bankAccount'] ?? '')); if (!gw_placeholder($n)) $l = [['num' => $n, 'holder' => (string)($k['holderName'] ?? '')]]; }
    return $l;
}
/** Saves the card list; the first card is the one the old card-to-card messages show. */
function gw_cards_save(array $l) {
    $l = array_values($l);
    setting_set('CARDS', json_encode($l, JSON_UNESCAPED_UNICODE));
    $k = setting_json('PAYMENT_KEYS'); $k['bankAccount'] = $l[0]['num'] ?? ''; $k['holderName'] = $l[0]['holder'] ?? '';
    setting_json_save('PAYMENT_KEYS', $k);
}
function gw_card_num($v) {
    $v = en_num_keep(trim((string)$v));
    $d = preg_replace('/\D/', '', $v);
    if (strlen($d) === 16) { if (!gw_luhn($d)) throw new RuntimeException('این شماره کارت معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.'); return implode('-', str_split($d, 4)); }
    $sh = strtoupper(preg_replace('/[\s-]/', '', $v));
    if (preg_match('/^IR\d{24}$/', $sh)) return $sh;
    throw new RuntimeException('شماره کارت باید ۱۶ رقم باشد (یا شماره شبا با IR).');
}
function gw_bank($num) { return GW_BANKS[substr(preg_replace('/\D/', '', (string)$num), 0, 6)] ?? ''; }
/** '' when the gateway can be switched on, otherwise what is missing. */
function gw_missing($id, $keys, $states) {
    if ($id === 'overal' && !opay_allowed(OVERAL_TENANT_ID)) return 'این درگاه برای ربات شما توسط مدیریت SmileXray غیرفعال شده است.';
    if ($id === 'card' || $id === 'overal') return gw_cards() ? '' : 'اول یک کارت مقصد در بخش «کارت‌های مقصد» ثبت کنید.';
    if ($id === 'weswap') return gw_placeholder(trim((string)($keys['nowpayment'] ?? ''))) ? 'این درگاه به کلید API نوپیمنتس نیاز دارد.' : '';
    if ($id === 'stars') return (int)($states['starsRate'] ?? 0) > 0 ? '' : 'اول ارزش هر استار را در تنظیمات این درگاه وارد کنید.';
    $need = ['zarinpal' => ['zarinpal'], 'nextpay' => ['nextpay'], 'nowpay' => ['nowpayment'], 'tron' => ['tronwallet'], 'zibal' => ['zibal'], 'aqaye' => ['aqayepardakht']][$id]
        ?? array_values(array_diff(array_keys(GW_MORE[$id]['keys'] ?? []), $id === 'pm' ? [] : ['plisioCur', 'paystarId', 'pmWallet', 'pmPass']));
    foreach ($need as $k) if (gw_placeholder(trim((string)($keys[$k] ?? '')))) return 'اول اطلاعات درگاه را در «تنظیمات» آن وارد کنید.';
    return '';
}
function gw_cfg_all() { return setting_json('GW_CFG'); }
function gw_cfg_save($id, array $c) { $all = gw_cfg_all(); $all[$id] = $c; setting_json_save('GW_CFG', $all); }
function gw_sms_key() {
    $all = gw_cfg_all(); $c = (array)($all['overal'] ?? []);
    if (empty($c['smsKey'])) { $c['smsKey'] = bin2hex(random_bytes(16)); gw_cfg_save('overal', $c); }
    return $c['smsKey'];
}

handle_post(function ($a) {
    $keys = setting_json('PAYMENT_KEYS');
    $states = setting_json('BOT_STATES');
    $cfgAll = gw_cfg_all();
    $drop = function () { @unlink(tenant_data_dir(OVERAL_TENANT_ID) . '/gateways.json'); };

    if ($a === 'gwup' || $a === 'gwdown') {
        $o = gw_order_full(); $i = array_search(post_str('id', 20), $o, true);
        $j = $a === 'gwup' ? $i - 1 : $i + 1;
        if ($i !== false && isset($o[$j])) { [$o[$i], $o[$j]] = [$o[$j], $o[$i]]; setting_set('GATEWAY_ORDER', json_encode($o)); }
        back('#order');
    }
    if ($a === 'gwreset') { setting_set('GATEWAY_ORDER', '[]'); flash('ok', 'ترتیب پیش‌فرض برگشت.'); back('#order'); }

    /* switch on the tile */
    if ($a === 'quick') {
        $id = post_str('id', 20); $def = gw_def($id);
        if (!$def) throw new RuntimeException('درگاه نامعتبر است.');
        $on = false; foreach ($def['states'] as $s) $on = $on || (($states[$s] ?? 'off') === 'on');
        if (!$on && ($miss = gw_missing($id, $keys, $states)) !== '') throw new RuntimeException($def['title'] . ' روشن نشد: ' . $miss);
        foreach ($def['states'] as $s) $states[$s] = $on ? 'off' : 'on';
        bot_states_save($states); $drop();
        flash('ok', $def['title'] . ($on ? ' خاموش شد.' : ' روشن شد.'));
        back('#gw-' . $id);
    }

    /* cards */
    if ($a === 'card_add' || $a === 'card_edit') {
        $l = gw_cards();
        $num = gw_card_num($_POST['num'] ?? '');
        $holder = trim(mb_substr((string)($_POST['holder'] ?? ''), 0, 60));
        if ($holder === '') throw new RuntimeException('نام دارنده کارت را بنویسید.');
        $i = $a === 'card_edit' ? (int)($_POST['i'] ?? -1) : -1;
        foreach ($l as $j => $c) if ($c['num'] === $num && $j !== $i) throw new RuntimeException('این کارت قبلاً ثبت شده است.');
        if ($a === 'card_edit') { if (!isset($l[$i])) throw new RuntimeException('کارت پیدا نشد.'); $l[$i] = ['num' => $num, 'holder' => $holder]; }
        else $l[] = ['num' => $num, 'holder' => $holder];
        gw_cards_save($l); $drop();
        flash('ok', $a === 'card_add' ? 'کارت اضافه شد.' : 'کارت ذخیره شد.');
        back('#cards');
    }
    if ($a === 'card_del') {
        $l = gw_cards(); $i = (int)($_POST['id'] ?? -1);
        if (isset($l[$i])) { array_splice($l, $i, 1); gw_cards_save($l); $drop(); flash('ok', 'کارت حذف شد.'); }
        back('#cards');
    }

    /* «OverPay» */
    if ($a === 'op_save') {
        $c = (array)($cfgAll['overal'] ?? []);
        foreach (['sms', 'rand', 'buy', 'wallet'] as $k) $c[$k] = !empty($_POST[$k]) ? 1 : 0;
        $lo = post_int('randMin', 50); $hi = post_int('randMax', 800);
        if ($lo < 0 || $hi < 1 || $hi < $lo) throw new RuntimeException('بازه مبلغ رندم درست نیست (بیشینه باید از کمینه بزرگ‌تر باشد).');
        $c['randMin'] = $lo; $c['randMax'] = $hi;
        gw_cfg_save('overal', $c);
        flash('ok', 'تنظیمات OverPay ذخیره شد.');
        back('#overal-pay');
    }
    if ($a === 'op_key') {
        $c = (array)($cfgAll['overal'] ?? []); $c['smsKey'] = bin2hex(random_bytes(16)); gw_cfg_save('overal', $c);
        flash('warn', 'آدرس پیامک جدید ساخته شد؛ آدرس قبلی دیگر کار نمی‌کند. آن را در برنامه گوشی عوض کنید.');
        back('#overal-pay');
    }

    if ($a !== 'save') return;
    $id = $_POST['gw'] ?? '';
    $def = gw_def($id);
    if (!$def) throw new RuntimeException('درگاه نامعتبر است.');
    $val = fn($k, $max = 120) => trim(mb_substr(en_num_keep($_POST[$k] ?? ''), 0, $max));
    switch ($id) {
        case 'zarinpal':
            $m = strtolower($val('zarinpal', 36));
            if ($m !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $m)) throw new RuntimeException('کد مرچنت زرین‌پال ۳۶ کاراکتر است؛ مثل xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx');
            $keys['zarinpal'] = $m; break;
        case 'nextpay':
            $k = $val('nextpay', 64);
            if ($k !== '' && !preg_match('/^[A-Za-z0-9-]{20,64}$/', $k)) throw new RuntimeException('کلید API نکست‌پی درست نیست.');
            $keys['nextpay'] = $k; break;
        case 'nowpay':
            $k = strtoupper($val('nowpayment', 64));
            if ($k !== '' && !preg_match('/^[A-Z0-9-]{20,64}$/', $k)) throw new RuntimeException('کلید API نوپیمنتس درست نیست.');
            $keys['nowpayment'] = $k;
            foreach ($def['states'] as $s) $states[$s] = !empty($_POST['st'][$s]) ? 'on' : 'off';
            break;
        case 'zibal':
            $k = $val('zibal', 64);
            if ($k !== '' && !preg_match('/^[A-Za-z0-9_-]{4,64}$/', $k)) throw new RuntimeException('کد مرچنت زیبال درست نیست.');
            $keys['zibal'] = $k; break;
        case 'aqaye':
            $k = $val('aqayepardakht', 64);
            if ($k !== '' && !preg_match('/^[A-Za-z0-9_-]{4,64}$/', $k)) throw new RuntimeException('پین آقای پرداخت درست نیست.');
            $keys['aqayepardakht'] = $k; break;
        case 'tron':
            $w = $val('tronwallet', 40);
            if ($w !== '' && !preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $w)) throw new RuntimeException('آدرس والت ترون باید با T شروع شود و ۳۴ کاراکتر باشد.');
            $keys['tronwallet'] = $w; break;
        case 'stars':
            $r = post_int('starsRate', 0); if ($r < 0) $r = 0;
            $states['starsRate'] = (string)$r; break;
        case 'card':
            $states['cartToCartAutoAcceptState'] = !empty($_POST['autoAccept']) ? 'on' : 'off';
            $states['cartToCartAutoAcceptType'] = (string)max(0, min(2, post_int('autoType', 2)));
            $states['walletState'] = !empty($_POST['walletState']) ? 'on' : 'off';
            break;
        default:
            foreach (GW_MORE[$id]['keys'] ?? [] as $k => $l) $keys[$k] = $val($k, 200);
    }
    // options every gateway has (the bot reads GW_CFG)
    $c = (array)($cfgAll[$id] ?? []);
    $c['buy'] = !empty($_POST['o_buy']) ? 1 : 0;
    $c['wallet'] = !empty($_POST['o_wallet']) ? 1 : 0;
    $cb = post_num('o_cb', 0); $cbMin = post_int('o_cbMin', 0);
    if ($cb < 0 || $cb > 100) throw new RuntimeException('درصد کش‌بک باید بین ۰ تا ۱۰۰ باشد.');
    if ($cb > 0) $c['cb'] = $cb; else unset($c['cb']);
    if ($cbMin > 0) $c['cbMin'] = $cbMin; else unset($c['cbMin']);
    $name = post_str('o_name', 60); if ($name !== '') $c['name'] = $name; else unset($c['name']);
    if ($id === 'card') {
        $c['onlyCustomers'] = !empty($_POST['onlyCustomers']) ? 1 : 0;
        $c['rand'] = !empty($_POST['rand']) ? 1 : 0;
        $lo = post_int('randMin', 50); $hi = post_int('randMax', 800);
        if ($hi < $lo) throw new RuntimeException('بیشینه مبلغ رندم باید از کمینه بزرگ‌تر باشد.');
        $c['randMin'] = $lo; $c['randMax'] = $hi;
    }
    $cfgAll[$id] = $c;
    // a gateway left on without its details only confuses customers
    $on = false; foreach ($def['states'] as $s) $on = $on || (($states[$s] ?? 'off') === 'on');
    if ($on && ($miss = gw_missing($id, $keys, $states)) !== '') { foreach ($def['states'] as $s) $states[$s] = 'off'; flash('warn', $def['title'] . ' خاموش شد: ' . $miss); }
    setting_json_save('PAYMENT_KEYS', $keys);
    bot_states_save($states);
    setting_json_save('GW_CFG', $cfgAll);
    $drop();
    flash('ok', $def['title'] . ' ذخیره شد.');
    back('#gw-' . $id);
});

$keys = setting_json('PAYMENT_KEYS');
$states = setting_json('BOT_STATES');
$cfgAll = gw_cfg_all();
$kv = fn($k) => gw_placeholder(trim((string)($keys[$k] ?? ''))) ? '' : (string)$keys[$k];
$isOn = function ($id) use ($states) { foreach (gw_def($id)['states'] as $s) if (($states[$s] ?? 'off') === 'on') return true; return false; };
$rates = ov_rates();
$cards = gw_cards();
$opAllowed = opay_allowed(OVERAL_TENANT_ID);

$TONE = [
  'card' => ['<rect x="2" y="5" width="20" height="14" rx="2.5"/><path d="M2 10h20M6 15h5"/>', '#2dd4bf', 'مشتری کارت به کارت می‌کند و رسید را می‌فرستد؛ شما در ربات تأیید می‌کنید.'],
  'overal' => ['<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M11 18.5h2M9 7h6M9 10.5h6"/>', '#7b5cff', 'صفحه پرداخت اختصاصی با مبلغ دقیق؛ تأیید دستی یا خودکار با پیامک بانک.'],
  'zarinpal' => ['<path d="M12 3 3 8v8l9 5 9-5V8z"/><path d="M8 10.5h8L8 15h8"/>', '#facc15', 'پرداخت آنلاین با همه کارت‌های شتاب و تأیید خودکار.'],
  'nextpay' => ['<circle cx="12" cy="12" r="9"/><path d="M9 8l6 4-6 4z"/>', '#60a5fa', 'درگاه پرداخت آنلاین ریالی با تأیید خودکار.'],
  'aqaye' => ['<circle cx="12" cy="8" r="3.5"/><path d="M5 20c1-4 4-6 7-6s6 2 7 6"/>', '#f97316', 'درگاه آنلاین آقای پرداخت با تأیید خودکار.'],
  'zibal' => ['<path d="M5 6h14L5 18h14"/>', '#38bdf8', 'درگاه آنلاین زیبال با تأیید خودکار.'],
  'nowpay' => ['<circle cx="12" cy="12" r="9"/><path d="M14.5 9.5c-.4-1-1.4-1.5-2.5-1.5-1.5 0-2.5.8-2.5 1.8 0 2.4 5 1.2 5 3.7 0 1-1 1.9-2.5 1.9-1.2 0-2.2-.6-2.6-1.6M12 6.5V8M12 16v1.5"/>', '#a78bfa', 'پرداخت با ارز دیجیتال (USDT، TRX، BTC …).'],
  'weswap' => ['<path d="M4 8h13l-3-3M20 16H7l3 3"/>', '#34d399', 'مشتری با کارت ریالی ترون می‌خرد و پرداخت می‌کند (کلید NowPayments لازم است).'],
  'tron' => ['<path d="M3 4l18 4-9 13z"/><path d="M3 4l9 17M21 8 9.5 9.5 3 4"/>', '#fb7185', 'مشتری ترون را به والت شما می‌فرستد؛ ربات تراکنش را خودکار بررسی می‌کند.'],
  'stars' => ['<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>', '#fbbf24', 'پرداخت با استارز داخل خود تلگرام.'],
  'paystar' => ['<path d="M12 2v20M2 12h20"/><circle cx="12" cy="12" r="4"/>', '#22d3ee', 'درگاه آنلاین پی‌استار.'],
  'vandar' => ['<path d="M4 5l8 14 8-14"/>', '#4ade80', 'درگاه آنلاین وندار.'],
  'bitpay' => ['<path d="M8 4h6a4 4 0 0 1 0 8H8zM8 12h7a4 4 0 0 1 0 8H8zM8 4v16"/>', '#f472b6', 'درگاه آنلاین بیت‌پی.'],
  'plisio' => ['<circle cx="12" cy="12" r="9"/><path d="M9 16V8h4a2.5 2.5 0 0 1 0 5H9"/>', '#818cf8', 'پرداخت ارز دیجیتال با Plisio.'],
  'ton' => ['<path d="M5 5h14l-7 15z"/><path d="M12 5v15"/>', '#0ea5e9', 'مشتری TON می‌فرستد و هش تراکنش را در ربات می‌دهد.'],
  'pm' => ['<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>', '#ef4444', 'مشتری ووچر پرفکت مانی را در ربات وارد می‌کند.'],
];
$stateLabels = ['nowPaymentWallet' => 'برای شارژ کیف پول', 'nowPaymentOther' => 'برای خرید و تمدید'];

/* SmileXray pay */
$opCfg = (array)($cfgAll['overal'] ?? []);
$opCard = (array)($cfgAll['card'] ?? []);
$opSms = (array)json_decode((string)setting_get('OPAY_SMS', '[]'), true);
$opStatus = opay_status($opCfg, count($cards), $isOn('overal') && $opAllowed, $opAllowed, (int)($opSms[0]['at'] ?? 0));
$smsUrl = opay_base(OVERAL_TENANT_ID) . 'sms.php?key=' . gw_sms_key();
$guide = [];
foreach (['ios', 'and'] as $os) foreach (opay_phone_steps($os, $smsUrl) as [$pic, $txt]) $guide[$os][] = ['pic' => '../assets/guide/' . $pic . '.png', 'html' => '<p>' . implode('</p><p>', array_map('nl2br', explode("\n\n", str_replace('در ربات بزنید', 'بزنید', $txt)))) . '</p>'];

page_head('درگاه‌های پرداخت');
?>
<main class="wrap">
<section class="card gw-top">
  <div class="gw-live">
    <span class="live wait" id="gwAll"><i></i><span>در حال بررسی درگاه‌ها…</span></span>
    <small class="muted" id="gwAt"></small>
  </div>
  <div class="gw-rates">
    <div><span class="muted small">قیمت تتر</span><b><?= $rates['usd'] ? money($rates['usd']) : '—' ?></b><small class="muted">تومان</small></div>
    <div><span class="muted small">قیمت ترون</span><b><?= $rates['trx'] ? money($rates['trx']) : '—' ?></b><small class="muted">تومان</small></div>
  </div>
  <button class="btn primary" type="button" onclick="gwTest('',this)"><?= svg(ICONS['refresh'], 16) ?> تست همه درگاه‌ها</button>
</section>

<nav class="gw-jump">
  <a href="#gws"><?= svg(ICONS['card'], 16) ?> درگاه‌ها</a>
  <a href="#cards"><?= svg(ICONS['wallet'], 16) ?> کارت‌های مقصد <em><?= fa_num(count($cards)) ?></em></a>
  <a href="#overal-pay"><?= svg(ICONS['phone'], 16) ?> OverPay</a>
  <a href="#order"><?= svg(ICONS['sliders'], 16) ?> ترتیب نمایش</a>
</nav>

<section class="card" id="gws">
  <?= card_h('درگاه‌ها', 'کلید هر درگاه آن را فوراً روشن / خاموش می‌کند؛ کلیدها، کش‌بک و نام دکمه در «تنظیمات» هستند.') ?>
  <div class="gwt-grid">
  <?php foreach (gw_ids() as $id): $def = gw_def($id); [$ico, $tone, $desc] = $TONE[$id]; $on = $isOn($id); $locked = $id === 'overal' && !$opAllowed; ?>
    <article class="gwt<?= $on ? ' on' : '' ?><?= $locked ? ' locked' : '' ?>" id="gw-<?= $id ?>" style="--gw:<?= $tone ?>">
      <div class="gwt-top">
        <i class="gw-ico"><?= svg($ico, 21) ?></i>
        <div class="gwt-name"><b><?= $def['title'] ?></b></div>
        <form method="post" class="gwt-sw"><?= csrf_field() ?><input type="hidden" name="action" value="quick"><input type="hidden" name="id" value="<?= $id ?>">
          <label class="switch" title="روشن / خاموش"><input type="checkbox" <?= $on ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?> onchange="this.form.submit()"><i></i></label></form>
      </div>
      <span class="live wait gwt-live" data-gw="<?= $id ?>"><i></i><span>در حال بررسی…</span></span>
      <p class="muted small gwt-desc"><?= $desc ?></p>
      <div class="gwt-foot">
        <?php if ($id === 'overal'): ?>
          <a class="btn ghost sm" href="#overal-pay"><?= svg(ICONS['gear'], 15) ?> تنظیمات و اتصال گوشی</a>
        <?php else: ?>
          <button class="btn ghost sm" type="button" onclick="openDlg('dlg-<?= $id ?>')"><?= svg(ICONS['gear'], 15) ?> تنظیمات</button>
        <?php endif; ?>
        <button class="btn ghost sm icon-only" type="button" title="تست اتصال" aria-label="تست اتصال" onclick="gwTest('<?= $id ?>',this)"><?= svg(ICONS['refresh'], 15) ?></button>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
</section>

<?php foreach (gw_ids() as $id): if ($id === 'overal') continue; $def = gw_def($id); $c = (array)($cfgAll[$id] ?? []); ?>
<dialog class="sheet mini" id="dlg-<?= $id ?>">
  <form method="post" class="mini-body" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="gw" value="<?= $id ?>">
    <h3><?= $def['title'] ?></h3>
    <div class="grid">
    <?php if ($id === 'card'): ?>
      <p class="hint full">کارت‌ها در بخش <a href="#cards" onclick="this.closest('dialog').close()">کارت‌های مقصد</a> ثبت می‌شوند؛ چند کارت به نوبت به مشتری‌ها نشان داده می‌شود.</p>
      <label class="switch-row full"><span><b>تأیید خودکار رسید</b><small>بعد از زمانی که در تنظیمات ربات گذاشته‌اید</small></span><span class="switch"><input type="checkbox" name="autoAccept" value="1" <?= ($states['cartToCartAutoAcceptState'] ?? '') === 'on' ? 'checked' : '' ?>><i></i></span></label>
      <label class="full">تأیید خودکار برای<select name="autoType"><?php foreach (['2' => 'همه', '1' => 'فقط کاربران', '0' => 'فقط نمایندگان'] as $v => $l): ?><option value="<?= $v ?>" <?= (string)($states['cartToCartAutoAcceptType'] ?? '2') === (string)$v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      <label class="switch-row full"><span><b>فقط برای مشتریان</b><small>نمایندگان این درگاه را نمی‌بینند</small></span><span class="switch"><input type="checkbox" name="onlyCustomers" value="1" <?= !empty($c['onlyCustomers']) ? 'checked' : '' ?>><i></i></span></label>
      <label class="switch-row full"><span><b>کیف پول</b><small>دکمه شارژ کیف پول در ربات</small></span><span class="switch"><input type="checkbox" name="walletState" value="1" <?= ($states['walletState'] ?? 'on') === 'on' ? 'checked' : '' ?>><i></i></span></label>
      <label class="switch-row full"><span><b>مبلغ رندم ضدبلاک</b><small>چند تومان به هر فاکتور اضافه می‌شود تا واریزها با هم قاطی نشوند</small></span><span class="switch"><input type="checkbox" name="rand" value="1" <?= !empty($c['rand']) ? 'checked' : '' ?>><i></i></span></label>
      <label>کمینه (تومان)<input name="randMin" inputmode="numeric" dir="ltr" value="<?= (int)($c['randMin'] ?? 50) ?>"></label>
      <label>بیشینه (تومان)<input name="randMax" inputmode="numeric" dir="ltr" value="<?= (int)($c['randMax'] ?? 800) ?>"></label>
    <?php elseif ($id === 'nowpay'): ?>
      <?php foreach ($def['states'] as $s): ?><label class="switch-row full"><span><b><?= $stateLabels[$s] ?></b></span><span class="switch"><input type="checkbox" name="st[<?= $s ?>]" value="1" <?= ($states[$s] ?? 'off') === 'on' ? 'checked' : '' ?>><i></i></span></label><?php endforeach; ?>
      <label class="full">کلید API<input name="nowpayment" value="<?= h($kv('nowpayment')) ?>" dir="ltr" class="mono" placeholder="XXXXXXX-XXXXXXX-XXXXXXX-XXXXXXX"></label>
    <?php elseif ($id === 'weswap'): ?>
      <p class="hint full">کلید API این درگاه همان کلید NowPayments است و قیمت ترون خودکار به‌روز می‌شود.</p>
    <?php elseif ($id === 'stars'): ?>
      <label class="full">ارزش هر استار (تومان)<input name="starsRate" inputmode="numeric" dir="ltr" value="<?= (int)($states['starsRate'] ?? 0) ?: '' ?>" placeholder="مثلاً 1800"></label>
    <?php elseif (isset(GW_MORE[$id])): foreach (GW_MORE[$id]['keys'] as $k => [$label, $ph]): ?>
      <label class="full"><?= $label ?><input name="<?= $k ?>" value="<?= h($kv($k)) ?>" dir="ltr" class="mono" placeholder="<?= h($ph) ?>" <?= $k === 'pmPass' ? 'type="password"' : '' ?>></label>
    <?php endforeach; else:
      $f = ['zarinpal' => ['zarinpal', 'کد مرچنت', 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx'], 'nextpay' => ['nextpay', 'کلید API', 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx'],
            'zibal' => ['zibal', 'کد مرچنت', 'مثلاً 64c2…'], 'aqaye' => ['aqayepardakht', 'پین درگاه', 'PIN'], 'tron' => ['tronwallet', 'آدرس والت ترون', 'T…']][$id]; ?>
      <label class="full"><?= $f[1] ?><input name="<?= $f[0] ?>" value="<?= h($kv($f[0])) ?>" dir="ltr" class="mono" placeholder="<?= h($f[2]) ?>"></label>
    <?php endif; ?>
      <div class="form-sec">کجا نشان داده شود</div>
      <label class="switch-row"><span><b>برای خرید و تمدید</b></span><span class="switch"><input type="checkbox" name="o_buy" value="1" <?= ($c['buy'] ?? 1) ? 'checked' : '' ?>><i></i></span></label>
      <label class="switch-row"><span><b>برای شارژ کیف پول</b></span><span class="switch"><input type="checkbox" name="o_wallet" value="1" <?= ($c['wallet'] ?? 1) ? 'checked' : '' ?>><i></i></span></label>
      <div class="form-sec">کش‌بک و نام دکمه</div>
      <label>کش‌بک شارژ کیف پول (٪)<input name="o_cb" inputmode="decimal" dir="ltr" value="<?= !empty($c['cb']) ? h($c['cb'] + 0) : '' ?>" placeholder="0"></label>
      <label>حداقل شارژ برای کش‌بک (تومان)<input name="o_cbMin" inputmode="numeric" dir="ltr" value="<?= !empty($c['cbMin']) ? (int)$c['cbMin'] : '' ?>" placeholder="0"></label>
      <label class="full">نام روی دکمه پرداخت (خالی = پیش‌فرض)<input name="o_name" value="<?= h($c['name'] ?? '') ?>" maxlength="60" placeholder="مثلاً 💳 پرداخت آنلاین"></label>
    </div>
    <div class="btn-row"><button class="btn primary">ذخیره</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<?php endforeach; ?>

<section class="card mt" id="cards">
  <div class="card-hrow"><?= card_h('کارت‌های مقصد', 'برای «کارت به کارت» و «OverPay». اگر چند کارت ثبت کنید، به نوبت به مشتری‌ها نشان داده می‌شوند.') ?>
    <button class="btn primary sm" type="button" onclick="cardDlg(-1)"><?= svg(ICONS['plus'], 15) ?> افزودن کارت</button></div>
  <?php if (!$cards): ?>
    <div class="empty-card slim"><div class="empty-ico"><?= svg(ICONS['card'], 24) ?></div><p>هنوز کارتی ثبت نشده. برای روشن کردن درگاه‌های کارت به کارت، یک کارت اضافه کنید.</p></div>
  <?php else: ?>
  <div class="bcards">
  <?php foreach ($cards as $i => $c): $bank = gw_bank($c['num']); ?>
    <div class="bcard">
      <div class="bcard-top"><span class="bcard-bank"><?= $bank !== '' ? 'بانک ' . h($bank) : 'کارت' ?></span><?php if ($i === 0 && count($cards) > 1): ?><span class="pill-badge on">نوبت اول</span><?php endif; ?></div>
      <b class="bcard-num mono"><?= h($c['num']) ?></b>
      <span class="bcard-holder"><?= h($c['holder'] ?: '—') ?></span>
      <div class="bcard-acts">
        <button class="ibtn" type="button" title="کپی شماره" aria-label="کپی شماره" onclick="copyText(this,<?= h(json_encode(str_replace('-', '', $c['num']))) ?>)"><?= svg(ICONS['copy'], 16) ?></button>
        <button class="ibtn" type="button" title="ویرایش" aria-label="ویرایش" onclick="cardDlg(<?= $i ?>)"><?= svg(ICONS['edit'], 16) ?></button>
        <?= icon_btn('card_del', $i, 'trash', 'حذف کارت', 'danger', 'کارت ' . $c['num'] . ' حذف شود؟') ?>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
<dialog class="sheet mini" id="dlgCard">
  <form method="post" class="mini-body" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="card_add"><input type="hidden" name="i" value="-1">
    <h3>کارت مقصد</h3>
    <div class="grid">
      <label class="full">شماره کارت (۱۶ رقم) یا شبا<input name="num" required dir="ltr" class="mono" inputmode="numeric" placeholder="6037-9912-3456-7893" oninput="fmtCard(this)"><small class="muted" id="cardBank"></small></label>
      <label class="full">نام دارنده کارت<input name="holder" required maxlength="60" placeholder="مثلاً علی رضایی"></label>
    </div>
    <div class="btn-row"><button class="btn primary">ذخیره کارت</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>

<section class="card mt op" id="overal-pay">
  <div class="op-head">
    <i class="gw-ico" style="--gw:#7b5cff"><?= svg($TONE['overal'][0], 24) ?></i>
    <div><h2>OverPay</h2><p class="muted small">صفحه پرداخت اختصاصی با کارت مقصد و مبلغ دقیق؛ پیامک بانک می‌تواند پرداخت را خودکار تأیید کند.</p></div>
  </div>
  <?php if (!$opAllowed): ?><div class="flash warn">این درگاه برای ربات شما توسط مدیریت SmileXray غیرفعال شده است.</div><?php endif; ?>
  <ul class="op-status">
  <?php foreach ($opStatus as [$st, $label]): ?><li class="<?= $st ?>"><i></i><?= h($label) ?></li><?php endforeach; ?>
  </ul>

  <div class="op-cols">
    <form method="post" class="op-box">
      <?= csrf_field() ?><input type="hidden" name="action" value="op_save">
      <h3><?= svg(ICONS['sliders'], 17) ?> تنظیمات</h3>
      <div class="op-tgls">
        <label class="switch-row"><span><b>تأیید خودکار با پیامک</b><small>پیامک واریز بانک، پرداخت را تأیید می‌کند</small></span><span class="switch"><input type="checkbox" name="sms" value="1" <?= !empty($opCfg['sms']) ? 'checked' : '' ?>><i></i></span></label>
        <label class="switch-row"><span><b>مبلغ رندم ضدبلاک</b><small>با تأیید پیامکی همیشه روشن است</small></span><span class="switch"><input type="checkbox" name="rand" value="1" <?= !empty($opCfg['rand']) || !empty($opCfg['sms']) ? 'checked' : '' ?>><i></i></span></label>
        <label class="switch-row"><span><b>برای خرید و تمدید</b></span><span class="switch"><input type="checkbox" name="buy" value="1" <?= ($opCfg['buy'] ?? 1) ? 'checked' : '' ?>><i></i></span></label>
        <label class="switch-row"><span><b>برای شارژ کیف پول</b></span><span class="switch"><input type="checkbox" name="wallet" value="1" <?= ($opCfg['wallet'] ?? 1) ? 'checked' : '' ?>><i></i></span></label>
      </div>
      <div class="op-range">
        <label>کمینه رندم (تومان)<input name="randMin" inputmode="numeric" dir="ltr" value="<?= (int)($opCfg['randMin'] ?? $opCard['randMin'] ?? 50) ?>"></label>
        <label>بیشینه رندم (تومان)<input name="randMax" inputmode="numeric" dir="ltr" value="<?= (int)($opCfg['randMax'] ?? $opCard['randMax'] ?? 800) ?>"></label>
      </div>
      <div class="btn-row"><button class="btn primary">ذخیره تنظیمات</button></div>
    </form>

    <div class="op-box">
      <h3><?= svg(ICONS['key'], 17) ?> آدرس پیامک (محرمانه)</h3>
      <p class="muted small">برنامه گوشی هر پیامک بانک را به این آدرس می‌فرستد. آن را به کسی ندهید.</p>
      <div class="op-url"><code dir="ltr" id="smsUrl" class="blur" onclick="this.classList.toggle('blur')" title="برای دیدن بزنید"><?= h($smsUrl) ?></code>
        <button class="ibtn acc" type="button" title="کپی آدرس" aria-label="کپی آدرس" onclick="copyText(this,document.getElementById('smsUrl').textContent)"><?= svg(ICONS['copy'], 16) ?></button></div>
      <div class="btn-row">
        <button class="btn primary" type="button" onclick="opTest(this)"><?= svg(ICONS['bolt'], 16) ?> تست اتصال گوشی</button>
        <form method="post" data-confirm="آدرس جدید ساخته شود؟ آدرس فعلی از کار می‌افتد و باید آن را در برنامه گوشی عوض کنید."><?= csrf_field() ?><input type="hidden" name="action" value="op_key"><button class="btn ghost danger-t" type="submit"><?= svg(ICONS['refresh'], 15) ?> آدرس جدید</button></form>
      </div>
      <div class="op-test" id="opTest" hidden></div>
    </div>
  </div>

  <div class="op-guide" id="phone">
    <h3><?= svg(ICONS['phone'], 17) ?> اتصال گوشی — قدم‌به‌قدم</h3>
    <div class="seg op-os" role="tablist">
      <button type="button" class="on" data-os="ios" onclick="gdOs('ios')">🍏 آیفون</button>
      <button type="button" data-os="and" onclick="gdOs('and')">🤖 اندروید</button>
    </div>
    <div class="gd">
      <div class="gd-pic"><img id="gdImg" alt="" width="540" height="960"></div>
      <div class="gd-side">
        <div class="gd-txt" id="gdTxt"></div>
        <div class="gd-dots" id="gdDots"></div>
        <div class="gd-nav">
          <button class="btn ghost" type="button" id="gdPrev" onclick="gdGo(-1)"><?= svg('<path d="m9 6 6 6-6 6"/>', 16) ?> قبلی</button>
          <span class="muted small" id="gdNum"></span>
          <button class="btn primary" type="button" id="gdNext" onclick="gdGo(1)">بعدی <?= svg('<path d="m15 6-6 6 6 6"/>', 16) ?></button>
        </div>
      </div>
    </div>
  </div>

  <div class="op-cols">
    <details class="op-box acc">
      <summary><h3><?= svg(ICONS['text'], 17) ?> راهنمای کامل راه‌اندازی</h3></summary>
      <ol class="op-steps">
      <?php foreach (opay_guide_steps() as [$title, $body]): ?><li><b><?= h($title) ?></b><p class="muted small"><?= nl2br(h($body)) ?></p></li><?php endforeach; ?>
      </ol>
      <div class="op-tips"><b>نکته‌ها</b><ul class="muted small"><?php foreach (opay_guide_tips() as $tip): ?><li><?= h($tip) ?></li><?php endforeach; ?></ul></div>
    </details>
    <div class="op-box">
      <h3><?= svg(ICONS['chat'], 17) ?> آخرین پیامک‌های دریافتی</h3>
      <?php if (!$opSms): ?><p class="muted small">هنوز پیامکی نرسیده. گوشی را با راهنمای بالا وصل کنید.</p><?php else: ?>
      <ul class="op-sms">
      <?php foreach (array_slice($opSms, 0, 8) as $x): $res = (string)($x['res'] ?? ''); $tone = strpos($res, 'approved') === 0 ? 'ok' : (strpos($res, 'no match') === 0 || strpos($res, 'several') === 0 ? 'warn' : 'off'); ?>
        <li class="<?= $tone ?>"><div><span class="pill-badge <?= $tone === 'ok' ? 'on' : ($tone === 'warn' ? 'warn' : '') ?>"><?= h(['ok' => 'تأیید شد', 'warn' => 'پرداختی پیدا نشد', 'off' => 'واریز نبود'][$tone]) ?></span><small class="muted"><?= jd((int)$x['at'], 'm/d H:i') ?></small></div>
          <p dir="auto"><?= h(mb_substr((string)$x['text'], 0, 140)) ?></p></li>
      <?php endforeach; ?>
      </ul><?php endif; ?>
    </div>
  </div>
</section>

<section class="card mt" id="order">
  <?= card_h('ترتیب نمایش درگاه‌ها', 'درگاه‌های روشن به همین ترتیب به مشتری نشان داده می‌شوند.') ?>
  <div class="list-rows ord-rows">
  <?php $ord = gw_order_full(); foreach ($ord as $n => $g): $gOn = $g === 'wallet' ? (($states['walletState'] ?? 'on') === 'on') : (gw_def($g) ? $isOn($g) : false); ?>
    <div class="lrow<?= $gOn ? '' : ' dim' ?>"><b><span class="ord-n"><?= fa_num($n + 1) ?></span> <?= GW_ORDER_NAMES[$g] ?></b>
      <div class="iacts"><?php if (!$gOn): ?><span class="pill-badge">خاموش</span><?php endif; ?>
      <?php if ($n > 0) echo icon_btn('gwup', $g, 'up', 'بالاتر'); ?>
      <?php if ($n < count($ord) - 1) echo icon_btn('gwdown', $g, 'down', 'پایین‌تر'); ?></div></div>
  <?php endforeach; ?>
  </div>
  <div class="btn-row mt"><form method="post" data-confirm="ترتیب درگاه‌ها به حالت پیش‌فرض برگردد؟"><?= csrf_field() ?><input type="hidden" name="action" value="gwreset"><button class="btn ghost sm">ترتیب پیش‌فرض</button></form></div>
</section>
<p class="muted small" style="margin-top:14px">تغییرات این صفحه بلافاصله در ربات اعمال می‌شود. وضعیت درگاه‌ها هر ۳۰ ثانیه به‌روز می‌شود.</p>
</main>
<script>
var CARDS=<?= json_encode($cards, JSON_UNESCAPED_UNICODE) ?>, BANKS=<?= json_encode(GW_BANKS, JSON_UNESCAPED_UNICODE) ?>, GD=<?= json_encode($guide, JSON_UNESCAPED_UNICODE) ?>;
function fmtCard(i){var d=fa2en(i.value).replace(/\D/g,'');if(/^ir/i.test(i.value))return;if(d.length<=16)i.value=d.replace(/(\d{4})(?=\d)/g,'$1-');var b=document.getElementById('cardBank');if(b){var n=BANKS[d.slice(0,6)];b.textContent=n?T('بانک')+' '+n:'';}}
function cardDlg(i){var d=document.getElementById('dlgCard'),f=d.querySelector('form'),c=CARDS[i]||{num:'',holder:''};
  f.elements.action.value=i<0?'card_add':'card_edit';f.elements.i.value=i;f.elements.num.value=c.num;f.elements.holder.value=c.holder;fmtCard(f.elements.num);
  d.querySelector('h3').textContent=i<0?T('افزودن کارت مقصد'):T('ویرایش کارت');d.showModal();f.elements.num.focus();}
var GW_TXT={ok:'متصل',warn:'نیاز به بررسی',bad:'قطع',off:'خاموش'};
function gwPaint(r){if(!r||!r.items)return;var worst='off',rank={off:0,ok:1,warn:2,bad:3},n=0;
  Object.keys(r.items).forEach(function(id){var it=r.items[id],el=document.querySelector('[data-gw="'+id+'"]');if(!el)return;
    el.className='live gwt-live '+it.tone;el.querySelector('span').textContent=it.text;
    var ms=el.querySelector('em')||el.appendChild(document.createElement('em'));ms.dir='ltr';ms.textContent=it.ms?it.ms+' ms':'';
    if(it.tone!=='off'){n++;if(rank[it.tone]>rank[worst])worst=it.tone;}});
  var all=document.getElementById('gwAll');all.className='live '+(n?worst:'off');
  all.querySelector('span').textContent=n?(worst==='ok'?T('همه درگاه‌های روشن متصل هستند'):worst==='warn'?T('بعضی درگاه‌ها نیاز به بررسی دارند'):T('بعضی درگاه‌ها قطع هستند')):T('هیچ درگاهی روشن نیست');
  var at=new Date(r.at*1000);document.getElementById('gwAt').textContent=T('آخرین بررسی')+' '+at.toLocaleTimeString(document.documentElement.lang==='fa'?'fa-IR':'en-GB');}
function gwLoad(force,id){return api('gw_status',{force:!!force,id:id||''}).then(gwPaint).catch(function(){});}
function gwTest(id,b){b.disabled=true;
  document.querySelectorAll(id?'[data-gw="'+id+'"]':'[data-gw]').forEach(function(e){e.className='live gwt-live wait';});
  gwLoad(true,id).finally(function(){b.disabled=false;});}
gwLoad(false);setInterval(function(){if(!document.hidden)gwLoad(false);},30000);
/* phone guide */
var gdS={os:'ios',i:0};
function gdOs(os){gdS={os:os,i:0};document.querySelectorAll('.op-os button').forEach(function(b){b.classList.toggle('on',b.dataset.os===os);});gdShow();}
function gdGo(d){var l=GD[gdS.os].length;gdS.i=Math.max(0,Math.min(l-1,gdS.i+d));gdShow();}
function gdShow(){var l=GD[gdS.os],s=l[gdS.i],img=document.getElementById('gdImg');
  img.classList.remove('in');img.onload=function(){img.classList.add('in');};img.src=s.pic;
  document.getElementById('gdTxt').innerHTML=s.html;document.getElementById('gdNum').textContent=T('مرحله')+' '+(gdS.i+1).toLocaleString('fa-IR')+' '+T('از')+' '+l.length.toLocaleString('fa-IR');
  var dots=document.getElementById('gdDots');dots.innerHTML='';l.forEach(function(_,k){var b=document.createElement('button');b.type='button';b.className=k===gdS.i?'on':'';b.setAttribute('aria-label',T('مرحله')+' '+(k+1));b.onclick=function(){gdS.i=k;gdShow();};dots.appendChild(b);});
  document.getElementById('gdPrev').disabled=gdS.i===0;var nx=document.getElementById('gdNext');nx.disabled=gdS.i===l.length-1;
  l.forEach(function(x,k){if(Math.abs(k-gdS.i)===1){var p=new Image();p.src=x.pic;}});}
gdShow();
document.addEventListener('keydown',function(e){var g=document.getElementById('phone').getBoundingClientRect();if(g.top>innerHeight||g.bottom<0||/input|textarea|select/i.test((document.activeElement||{}).tagName||''))return;
  var rtl=document.dir!=='ltr';if(e.key==='ArrowLeft')gdGo(rtl?1:-1);if(e.key==='ArrowRight')gdGo(rtl?-1:1);});
function opTest(b){b.disabled=true;var box=document.getElementById('opTest');box.hidden=false;box.className='op-test wait';box.textContent=T('در حال بررسی…');
  api('opay_test',{}).then(function(r){box.className='op-test '+(r.tone||'off');box.innerHTML=r.html||'';}).catch(function(){box.className='op-test bad';box.textContent=T('بررسی ممکن نشد');}).finally(function(){b.disabled=false;});}
</script>
<?php page_foot();
