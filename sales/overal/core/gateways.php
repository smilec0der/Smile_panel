<?php
/**
 * Payment gateways of a bot: settings, live connection checks and exchange rates.
 * Settings live in the bot database (setting.PAYMENT_KEYS / setting.BOT_STATES),
 * the same place the bot reads them, so a change here applies to the bot at once.
 */
require_once __DIR__ . '/master.php';

const GW_DEFS = [
    'card'     => ['title' => 'کارت به کارت', 'states' => ['cartToCartState'], 'keys' => ['bankAccount', 'holderName']],
    'zarinpal' => ['title' => 'زرین‌پال', 'states' => ['zarinpal'], 'keys' => ['zarinpal']],
    'nextpay'  => ['title' => 'نکست‌پی', 'states' => ['nextpay'], 'keys' => ['nextpay']],
    'nowpay'   => ['title' => 'NowPayments', 'states' => ['nowPaymentWallet', 'nowPaymentOther'], 'keys' => ['nowpayment']],
    'tron'     => ['title' => 'ترون (TRX)', 'states' => ['tronWallet'], 'keys' => ['tronwallet']],
    'weswap'   => ['title' => 'درگاه ارزی ریالی', 'states' => ['weSwapState'], 'keys' => []],
    'zibal'    => ['title' => 'زیبال', 'states' => ['zibalState'], 'keys' => ['zibal']],
    'aqaye'    => ['title' => 'آقای پرداخت', 'states' => ['aqayeState'], 'keys' => ['aqayepardakht']],
];

/* v45: gateways added after the first panel (the bot code reads the same keys) — key => [label, placeholder] */
const GW_MORE = [
    'overal'  => ['title' => 'OverPay', 'states' => ['overalPayState'], 'keys' => []],
    'paystar' => ['title' => 'پی‌استار', 'states' => ['paystarState'], 'keys' => ['paystarKey' => ['کلید API', 'API key'], 'paystarId' => ['Gateway ID', 'gateway id']]],
    'vandar'  => ['title' => 'وندار', 'states' => ['vandarState'], 'keys' => ['vandar' => ['کلید API', 'API key']]],
    'bitpay'  => ['title' => 'بیت‌پی', 'states' => ['bitpayState'], 'keys' => ['bitpay' => ['کلید API', 'API key']]],
    'plisio'  => ['title' => 'Plisio', 'states' => ['plisioState'], 'keys' => ['plisio' => ['کد درگاه (Secret key)', 'secret key'], 'plisioCur' => ['ارز پایه درگاه (اختیاری)', 'USDT_TRX']]],
    'ton'     => ['title' => 'TON', 'states' => ['tonState'], 'keys' => ['tonwallet' => ['آدرس والت TON', 'UQ… / EQ…']]],
    'pm'      => ['title' => 'پرفکت مانی', 'states' => ['pmState'], 'keys' => ['pmAccount' => ['شماره اکانت', 'Account ID'], 'pmWallet' => ['شماره کیف پول', 'U12345678'], 'pmPass' => ['رمز اکانت', 'password']]],
    'stars'   => ['title' => 'استارز تلگرام', 'states' => ['starsState'], 'keys' => []],
];
/** Definition of any gateway (old or new). */
function gw_def($id) { return GW_DEFS[$id] ?? (GW_MORE[$id] ?? null); }
/** Every gateway id, in the order the bot lists them. */
function gw_ids() { return ['card', 'overal', 'zarinpal', 'nextpay', 'aqaye', 'zibal', 'nowpay', 'weswap', 'tron', 'stars', 'paystar', 'vandar', 'bitpay', 'plisio', 'ton', 'pm']; }

/** Placeholder values that shipped with the original bot. */
function gw_placeholder($v) { return $v === '' || (bool)preg_match('/^(aaaa|bbbb|cccc|6104)-\1-\1-\1$/', $v); }

function gw_http($url, $post = null, $headers = [], $timeout = 7)
{
    if ($mock = overal_conf('gw_mock')) $url = $mock . '?u=' . urlencode($url);   // test installations only
    $ch = curl_init($url);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTPHEADER => $headers, CURLOPT_USERAGENT => 'Overal/4 (+gateway-check)'];
    if ($post !== null) { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = $post; }
    curl_setopt_array($ch, $o);
    $t = microtime(true);
    $body = curl_exec($ch);
    $ms = (int)round((microtime(true) - $t) * 1000);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, is_string($body) ? $body : '', $ms, $err];
}

/** Toman price of 1 USDT and 1 TRX (cached for 10 minutes, several sources). */
function ov_rates($force = false)
{
    $file = overal_conf('data_dir') . '/rates.json';
    $c = is_readable($file) ? json_decode((string)file_get_contents($file), true) : null;
    if (!$force && $c && ($c['at'] ?? 0) > time() - 600 && !empty($c['usd'])) return $c;
    $usd = 0; $trx = 0; $src = [];
    // Nobitex public market stats (prices in rial)
    [$code, $body] = gw_http('https://api.nobitex.ir/market/stats?srcCurrency=usdt,trx&dstCurrency=rls');
    $j = json_decode($body, true);
    if ($code === 200 && !empty($j['stats'])) {
        $usd = (float)($j['stats']['usdt-rls']['latest'] ?? 0) / 10;
        $trx = (float)($j['stats']['trx-rls']['latest'] ?? 0) / 10;
        if ($usd) $src[] = 'nobitex';
    }
    if (!$usd || !$trx) {
        [$code, $body] = gw_http('https://api.pooleno.ir/v1/currency/short-name/trx?type=buy');
        $j = json_decode($body, true);
        if (!empty($j['priceFiat'])) {
            $trx = $trx ?: (float)$j['priceFiat'] / 10;
            if (!$usd && !empty($j['priceUsdt'])) $usd = $trx / (float)$j['priceUsdt'];
            $src[] = 'pooleno';
        }
    }
    if (!$usd) {
        [$code, $body] = gw_http('https://api.tetherland.com/currencies');
        $j = json_decode($body, true);
        if (!empty($j['data']['currencies']['USDT']['price'])) { $usd = (float)$j['data']['currencies']['USDT']['price']; $src[] = 'tetherland'; }
    }
    if (!$usd && $c) return $c + ['stale' => true];       // keep the last good prices
    $out = ['usd' => round($usd), 'trx' => round($trx), 'src' => implode('+', $src), 'at' => time()];
    if ($usd) @file_put_contents($file, json_encode($out));
    return $out;
}

/* ---------- live checks: [tone ok|warn|bad|off, text, latency ms] ---------- */
function gw_check($id, $keys, $states)
{
    $on = false;
    foreach (gw_def($id)['states'] as $s) $on = $on || (($states[$s] ?? 'off') === 'on');
    $k = fn($n) => trim((string)($keys[$n] ?? ''));
    if ($id === 'overal' && function_exists('opay_allowed') && defined('OVERAL_TENANT_ID') && !opay_allowed(OVERAL_TENANT_ID)) return ['off', 'توسط مدیریت SmileXray غیرفعال شده', null];
    if (!$on) return ['off', 'خاموش', null];

    if (isset(GW_MORE[$id])) {
        if ($id === 'overal') return $k('bankAccount') !== '' && !gw_placeholder($k('bankAccount')) ? ['ok', 'آماده؛ صفحه پرداخت فعال است', null] : ['warn', 'کارت مقصد ثبت نشده', null];
        if ($id === 'stars') return (int)($states['starsRate'] ?? 0) > 0 ? ['ok', 'ارزش هر استار: ' . number_format((int)$states['starsRate']) . ' تومان', null] : ['warn', 'ارزش هر استار تنظیم نشده', null];
        foreach (GW_MORE[$id]['keys'] as $kk => $l) if ($kk !== 'plisioCur' && $k($kk) === '') return ['warn', $l[0] . ' وارد نشده', null];
        return ['ok', 'اطلاعات وارد شده؛ با یک پرداخت آزمایشی امتحان کنید', null];
    }
    switch ($id) {
        case 'card':
            $num = preg_replace('/\D/', '', $k('bankAccount'));
            if (gw_placeholder($k('bankAccount')) || !in_array(strlen($num), [16, 24, 26], true)) return ['warn', 'شماره کارت وارد نشده یا ناقص است', null];
            if ($k('holderName') === '' || $k('holderName') === 'ویزویز') return ['warn', 'نام صاحب حساب را وارد کنید', null];
            return ['ok', 'آماده دریافت رسید', null];

        case 'zarinpal':
            if (gw_placeholder($k('zarinpal'))) return ['warn', 'کد مرچنت وارد نشده', null];
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $k('zarinpal'))) return ['warn', 'فرمت کد مرچنت درست نیست (۳۶ کاراکتر)', null];
            [$code, $body, $ms, $err] = gw_http('https://payment.zarinpal.com/pg/v4/payment/request.json',
                json_encode(['merchant_id' => $k('zarinpal'), 'amount' => 10000, 'callback_url' => overal_conf('base_url'), 'description' => 'SmileXray connection test']),
                ['Content-Type: application/json', 'Accept: application/json']);
            if (!$code) return ['bad', 'سرور زرین‌پال در دسترس نیست', null];
            $j = json_decode($body, true);
            if ((int)($j['data']['code'] ?? 0) === 100) return ['ok', 'متصل', $ms];
            $ec = $j['errors']['code'] ?? null;
            return ['warn', 'زرین‌پال کد مرچنت را قبول نکرد' . ($ec !== null ? " ({$ec})" : ''), $ms];

        case 'nextpay':
            if (gw_placeholder($k('nextpay'))) return ['warn', 'کلید API وارد نشده', null];
            [$code, $body, $ms] = gw_http('https://nextpay.org/nx/gateway/token',
                http_build_query(['api_key' => $k('nextpay'), 'amount' => 1000, 'order_id' => 'overal-test-' . time(), 'currency' => 'IRT', 'callback_uri' => overal_conf('base_url')]));
            if (!$code) return ['bad', 'سرور نکست‌پی در دسترس نیست', null];
            $j = json_decode($body, true);
            if ((string)($j['code'] ?? '') === '-1') return ['ok', 'متصل', $ms];
            return ['warn', 'نکست‌پی کلید را قبول نکرد' . (isset($j['code']) ? " ({$j['code']})" : ''), $ms];

        case 'zibal':
            if (gw_placeholder($k('zibal'))) return ['warn', 'کد مرچنت وارد نشده', null];
            [$code, $body, $ms] = gw_http('https://gateway.zibal.ir/v1/request',
                json_encode(['merchant' => $k('zibal'), 'amount' => 10000, 'callbackUrl' => overal_conf('base_url'), 'orderId' => 'overal-test-' . time()]), ['Content-Type: application/json']);
            if (!$code) return ['bad', 'سرور زیبال در دسترس نیست', null];
            $j = json_decode($body, true);
            if ((int)($j['result'] ?? 0) === 100) return ['ok', 'متصل', $ms];
            return ['warn', 'زیبال کد مرچنت را قبول نکرد' . (isset($j['result']) ? " ({$j['result']})" : ''), $ms];

        case 'aqaye':
            if (gw_placeholder($k('aqayepardakht'))) return ['warn', 'پین درگاه وارد نشده', null];
            [$code, $body, $ms] = gw_http('https://panel.aqayepardakht.ir/api/v2/create',
                json_encode(['pin' => $k('aqayepardakht'), 'amount' => 1000, 'callback' => overal_conf('base_url'), 'invoice_id' => 'overal-test-' . time()]), ['Content-Type: application/json']);
            if (!$code) return ['bad', 'سرور آقای پرداخت در دسترس نیست', null];
            $j = json_decode($body, true);
            if (($j['status'] ?? '') === 'success') return ['ok', 'متصل', $ms];
            return ['warn', 'آقای پرداخت پین را قبول نکرد' . (isset($j['code']) ? " ({$j['code']})" : ''), $ms];

        case 'nowpay':
        case 'weswap':
            if (gw_placeholder($k('nowpayment'))) return ['warn', $id === 'weswap' ? 'این درگاه به کلید API نوپیمنتس نیاز دارد' : 'کلید API وارد نشده', null];
            [$code, $body, $ms] = gw_http('https://api.nowpayments.io/v1/status');
            if ($code !== 200) return ['bad', 'سرویس NowPayments در دسترس نیست', null];
            [$code2, , $ms2] = gw_http('https://api.nowpayments.io/v1/merchant/coins', null, ['x-api-key: ' . $k('nowpayment')]);
            if ($code2 === 401 || $code2 === 403) return ['warn', 'کلید API نوپیمنتس نامعتبر است', $ms2];
            if ($code2 !== 200) return ['bad', 'پاسخ نامعتبر از NowPayments', $ms2];
            if ($id === 'weswap') {
                [$c3, , $ms3] = gw_http('https://changeto.technology/', null, [], 6);
                if (!$c3) return ['bad', 'صفحه پرداخت ریالی در دسترس نیست', null];
                $r = ov_rates();
                if (empty($r['trx'])) return ['warn', 'قیمت ترون دریافت نشد', $ms3];
                return ['ok', 'متصل', max($ms2, $ms3)];
            }
            return ['ok', 'متصل', $ms2];

        case 'tron':
            $w = $k('tronwallet');
            if ($w === '') return ['warn', 'آدرس والت وارد نشده', null];
            if (!preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $w)) return ['warn', 'آدرس والت ترون درست نیست', null];
            [$code, , $ms] = gw_http('https://apilist.tronscan.org/api/account?address=' . urlencode($w));
            if ($code !== 200) return ['bad', 'سرویس بررسی تراکنش ترون در دسترس نیست', null];
            $r = ov_rates();
            if (empty($r['trx'])) return ['warn', 'قیمت ترون دریافت نشد', $ms];
            return ['ok', 'متصل', $ms];
    }
    return ['off', '', null];
}

/** Status of every gateway of a bot, cached for 2 minutes unless $force. */
function gw_status_all($tenantId, $keys, $states, $force = false, $only = '')
{
    $file = tenant_data_dir($tenantId) . '/gateways.json';
    $sig = md5(json_encode([$keys, array_intersect_key($states, array_flip(array_merge(['starsRate'], ...array_column(array_merge(GW_DEFS, GW_MORE), 'states'))))]));
    $c = is_readable($file) ? json_decode((string)file_get_contents($file), true) : null;
    if (!$force && $c && ($c['sig'] ?? '') === $sig && ($c['at'] ?? 0) > time() - 120) return $c;
    $out = ['sig' => $sig, 'at' => time(), 'items' => []];
    $ids = gw_ids();
    if ($only !== '' && gw_def($only) && $c && ($c['sig'] ?? '') === $sig) { $out['items'] = $c['items']; $ids = [$only]; }
    foreach ($ids as $id) {
        [$tone, $text, $ms] = gw_check($id, $keys, $states);
        $out['items'][$id] = ['tone' => $tone, 'text' => $text, 'ms' => $ms];
    }
    @file_put_contents($file, json_encode($out, JSON_UNESCAPED_UNICODE));
    return $out;
}
