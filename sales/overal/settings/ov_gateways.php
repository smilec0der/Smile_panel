<?php
/**
 * SmileXray v19: «تنظیمات درگاه» like the reference — list with ⚙️ مدیریت, a page per gateway
 * (state, keys, for buy / for wallet, cashback, minimum for cashback, display name),
 * card-to-card page with several cards, customers only, auto-accept and anti-block random amount.
 */

/* id => [title, BOT_STATES switches, PAYMENT_KEYS fields [key => label]] */
const OV_GW = [
    'card'     => ['کارت به کارت', ['cartToCartState'], []],
    'overal'   => ['OverPay', ['overalPayState'], []],
    'zarinpal' => ['زرین پال', ['zarinpal'], ['zarinpal' => '🔑 کد درگاه']],
    'nextpay'  => ['نکست پی', ['nextpay'], ['nextpay' => '🔑 کد درگاه']],
    'aqaye'    => ['آقای پرداخت', ['aqayeState'], ['aqayepardakht' => '📌 پین کد']],
    'zibal'    => ['زیبال', ['zibalState'], ['zibal' => '🔑 کد درگاه']],
    'nowpay'   => ['NowPayment', ['nowPaymentWallet', 'nowPaymentOther'], ['nowpayment' => '🔑 کد درگاه']],
    'weswap'   => ['وی سواپ', ['weSwapState'], []],
    'tron'     => ['ترون', ['tronWallet'], ['tronwallet' => '👛 آدرس والت']],
    'stars'    => ['استارز تلگرام', ['starsState'], []],
    'paystar'  => ['پی استار', ['paystarState'], ['paystarKey' => '🔑 کلید API', 'paystarId' => '🆔 Gateway ID']],
    'vandar'   => ['وندار', ['vandarState'], ['vandar' => '🔑 کلید API']],
    'bitpay'   => ['بیت پی', ['bitpayState'], ['bitpay' => '🔑 کلید API']],
    'plisio'   => ['Plisio', ['plisioState'], ['plisio' => '🔑 کد درگاه', 'plisioCur' => '💱 ارز پایه درگاه']],
    'ton'      => ['TON', ['tonState'], ['tonwallet' => '👛 آدرس والت']],
    'pm'       => ['پرفکت مانی', ['pmState'], ['pmAccount' => '🆔 شماره اکانت', 'pmWallet' => '👛 شماره کیف پول', 'pmPass' => '🔒 رمز اکانت']],
];
/* new gateways added to every payment keyboard: id => [kind, default button text] */
const OV_GW_NEW = ['overal' => ['url', '💳 OverPay'], 'paystar' => ['url', '💳 درگاه پی استار'], 'vandar' => ['url', '💳 درگاه وندار'], 'bitpay' => ['url', '💳 درگاه بیت پی'], 'plisio' => ['url', '🪙 درگاه Plisio'],
                   'ton' => ['cb', '💎 پرداخت با TON'], 'pm' => ['cb', '💵 پرفکت مانی (ووچر)']];
/* shown like the reference, not connected yet (no public API documentation) */
const OV_GW_SOON = ['وندا پرداخت', 'سیزپی', 'استارز افار', 'زیرگذر', 'TetraPay', 'ترونادو', 'NoaPay', 'Rialit', 'سواپینو', 'دونت کن'];

function ov_gwc($gw) { $c = ov_json_setting('GW_CFG'); return (array)($c[$gw] ?? []); }
function ov_gwc_put($gw, array $v) { $c = ov_json_setting('GW_CFG'); $c[$gw] = $v; ov_setting_put('GW_CFG', json_encode($c, JSON_UNESCAPED_UNICODE)); }
function ov_gw_on($gw)
{
    global $botState;
    if ($gw === 'overal' && !opay_allowed(OVERAL_TENANT_ID)) return false;   // switched off by the main admin
    foreach (OV_GW[$gw][1] as $s) if (($botState[$s] ?? 'off') === 'on') return true;
    return false;
}

function ov_gate_list()
{
    $rows = [];
    foreach (OV_GW as $id => [$title]) $rows[] = [['text' => ov_gw_on($id) ? '✅' : '❌', 'callback_data' => 'ovGateQ_' . $id], ['text' => $title, 'callback_data' => 'ovGateP_' . $id], ['text' => '⚙️ مدیریت', 'callback_data' => 'ovGateP_' . $id]];
    foreach (OV_GW_SOON as $t) $rows[] = [['text' => '🚫', 'callback_data' => 'ovGateSoon'], ['text' => $t, 'callback_data' => 'ovGateSoon'], ['text' => '🚫 غیرفعال', 'callback_data' => 'ovGateSoon']];
    $rows[] = ov_back('ovFin');
    return [ov_mv('gateWaysSetting', "قسمت تنظیمات درگاه:\n\nبرای تنظیم درگاه ها روی گزینه (⚙️ مدیریت) کلیک کنید") . "\n\nبرای روشن / خاموش کردن سریع، روی ✅ / ❌ همان درگاه بزنید.", ov_kb($rows)];
}
/** '' when a gateway can be switched on, otherwise what is missing. */
function ov_gw_missing($gw)
{
    if ($gw === 'overal' && !opay_allowed(OVERAL_TENANT_ID)) return 'این درگاه برای ربات شما توسط مدیریت SmileXray غیرفعال شده است.';
    if ($gw === 'card' || $gw === 'overal') return ov_cards() ? '' : 'اول از «⚙️ مدیریت» یک کارت مقصد ثبت کنید.';
    $keys = OV_GW[$gw][2];
    if (!$keys) return '';
    $pk = ov_json_setting('PAYMENT_KEYS');
    $need = $gw === 'pm' ? array_keys($keys) : [array_key_first($keys)];
    foreach ($need as $k) { $v = trim((string)($pk[$k] ?? '')); if ($v === '' || gw_placeholder_ok($v)) return 'اول از «⚙️ مدیریت» مقدار «' . trim(preg_replace('/^\S+\s/u', '', $keys[$k])) . '» را وارد کنید.'; }
    return '';
}

function ov_gate_page($gw)
{
    global $botState;
    [$title, $states, $keys] = OV_GW[$gw];
    $c = ov_gwc($gw);
    $pk = ov_json_setting('PAYMENT_KEYS');
    $rows = [];
    if ($gw === 'card') $rows[] = [['text' => '➕ کارت‌ها (جهت ثبت کلیک کنید)', 'callback_data' => 'ovGateCards']];
    if ($gw === 'nowpay') {
        $rows[] = ov_trow('وضعیت درگاه (کیف‌پول)', (($botState['nowPaymentWallet'] ?? '') === 'on') ? '✅ روشن' : '❌ خاموش', 'ovGateS_nowPaymentWallet_nowpay');
        $rows[] = ov_trow('وضعیت درگاه (سایر)', (($botState['nowPaymentOther'] ?? '') === 'on') ? '✅ روشن' : '❌ خاموش', 'ovGateS_nowPaymentOther_nowpay');
    } else {
        $rows[] = ov_trow($gw === 'card' ? 'وضعیت کارت به کارت' : 'وضعیت درگاه', ov_gw_on($gw) ? '✅ روشن' : '❌ خاموش', 'ovGateS_' . $states[0] . '_' . $gw);
    }
    foreach ($keys as $k => $l) { $v = trim((string)($pk[$k] ?? '')); $rows[] = ov_trow($l, $v === '' || gw_placeholder_ok($v) ? ' ' : (mb_strlen($v) > 22 ? mb_substr($v, 0, 20) . '…' : $v), 'ovGateK_' . $gw . '_' . $k); }
    if ($gw === 'overal') return ov_opay_page();
    if ($gw === 'card') {
        $rows[] = ov_trow('فقط برای مشتریان', !empty($c['onlyCustomers']) ? '✅ فعال' : '❌ غیرفعال', 'ovGateT_onlyCustomers_card');
        $rows[] = ov_trow('تأیید خودکار', (($botState['cartToCartAutoAcceptState'] ?? '') === 'on') ? '✅ فعال' : '❌ غیرفعال', 'ovGateS_cartToCartAutoAcceptState_card');
        $type = $botState['cartToCartAutoAcceptType'] ?? '2';
        $rows[] = ov_trow('نوع تأیید', $type == '0' ? 'نمایندگان' : ($type == '1' ? 'کاربران' : 'همه'), 'ovGateAT');
        $rows[] = ov_trow('کیف پول', (($botState['walletState'] ?? 'on') === 'on') ? '✅ روشن' : '❌ خاموش', 'ovGateS_walletState_card');
        $rows[] = ov_trow('📛 مبلغ رندم ضدبلاک', !empty($c['rand']) ? '✅ مبلغ رندم: فعال' : '❌ غیرفعال', 'ovGateT_rand_card');
        $rows[] = [['text' => 'کمینه: ' . number_format((int)($c['randMin'] ?? 50)) . ' تومان', 'callback_data' => 'ovGateN_randMin_card'], ['text' => 'بازه مبلغ رندم', 'callback_data' => 'overalch']];
        $rows[] = [['text' => 'بیشینه: ' . number_format((int)($c['randMax'] ?? 800)) . ' تومان', 'callback_data' => 'ovGateN_randMax_card'], ['text' => ' ', 'callback_data' => 'overalch']];
    }
    $rows[] = ov_trow('برای خرید', ($c['buy'] ?? 1) ? '✅ فعال برای خرید' : '❌ غیرفعال برای خرید', 'ovGateT_buy_' . $gw);
    $rows[] = ov_trow('برای افزایش موجودی', ($c['wallet'] ?? 1) ? '✅ فعال برای شارژ کیف‌پول' : '❌ غیرفعال برای شارژ کیف‌پول', 'ovGateT_wallet_' . $gw);
    $rows[] = ov_trow('کش‌بک', !empty($c['cb']) ? '🎁 ' . ($c['cb'] + 0) . '%' : '🎁 تنظیم نشده', 'ovGateN_cb_' . $gw);
    $rows[] = ov_trow('حداقل شارژ کش‌بک', !empty($c['cbMin']) ? '💰 ' . number_format($c['cbMin']) . ' تومان' : '💰 تنظیم نشده', 'ovGateN_cbMin_' . $gw);
    $rows[] = [['text' => '✏️ نام درگاه: ' . ($c['name'] ?? ''), 'callback_data' => 'ovGateName_' . $gw]];
    $rows[] = ov_back('ovGate');
    return ["مدیریت درگاه ها:\n\nبرای تنظیم درگاه " . $title . " یکی از گزینه ها را انتخاب کنید", ov_kb($rows)];
}
function gw_placeholder_ok($v) { return (bool)preg_match('/^(aaaa|bbbb|cccc|6104)-\1-\1-\1$/', $v); }

/* ------------------------------------------------------------------ cards */

function ov_cards()
{
    $l = array_values((array)json_decode((string)ov_setting('CARDS', '[]'), true));
    if (!$l) { $pk = ov_json_setting('PAYMENT_KEYS'); $n = trim((string)($pk['bankAccount'] ?? '')); if ($n !== '' && !gw_placeholder_ok($n)) $l = [['num' => $n, 'holder' => (string)($pk['holderName'] ?? '')]]; }
    return $l;
}
function ov_cards_view()
{
    $l = ov_cards();
    $t = ov_mv('saved_cart_list', 'لیست کارت های ثبت شده') . "\n";
    $rows = [];
    foreach ($l as $i => $c) {
        $bank = ov_bank_of($c['num']);
        $t .= "\n" . ($i + 1) . ". <code>" . htmlspecialchars($c['num']) . "</code>" . ($bank ? " · $bank" : '') . "\n    👤 " . htmlspecialchars($c['holder'] ?: '—');
        $rows[] = [['text' => '💳 ' . $c['num'] . ' ✏️', 'callback_data' => 'ovCardN' . $i]];
        $rows[] = [['text' => '👤 ' . ($c['holder'] ?: 'نام دارنده') . ' ✏️', 'callback_data' => 'ovCardH' . $i], ['text' => '🗑 حذف', 'callback_data' => 'ovCardDel' . $i]];
    }
    if (!$l) $t .= "\nهنوز کارتی ثبت نشده.";
    $t .= "\n\nبرای ویرایش، روی شماره کارت یا نام دارنده بزنید." . (count($l) > 1 ? "\nچند کارت به نوبت به کاربران نمایش داده می‌شوند." : '');
    $rows[] = [['text' => '➕ افزودن کارت جدید', 'callback_data' => 'ovCardAdd']];
    $rows[] = ov_back(ov_setting('CARDS_BACK', 'card') === 'overal' ? 'ovGateP_overal' : 'ovGateP_card');
    return [$t, ov_kb($rows)];
}
/** Saves the card list; the first card is also the one the old card messages show. */
function ov_cards_save(array $l)
{
    $l = array_values($l);
    ov_setting_put('CARDS', json_encode($l, JSON_UNESCAPED_UNICODE));
    $pk = ov_json_setting('PAYMENT_KEYS');
    $pk['bankAccount'] = $l[0]['num'] ?? ''; $pk['holderName'] = $l[0]['holder'] ?? '';
    ov_setting_put('PAYMENT_KEYS', json_encode($pk, JSON_UNESCAPED_UNICODE));
}
/** 16-digit card (with dashes) or IR… sheba from what the admin typed; null when it is not one. */
function ov_card_num_parse($v)
{
    $v = ov_en_num(trim((string)$v));
    $d = preg_replace('/\D/', '', $v);
    if (strlen($d) === 16) return implode('-', str_split($d, 4));
    $sh = strtoupper(preg_replace('/[\s-]/', '', $v));
    if (preg_match('/^IR\d{24}$/', $sh)) return $sh;
    return null;
}
/** Next card in turn: written into PAYMENT_KEYS so the old card messages show it. */
function ov_card_rotate()
{
    $l = ov_cards();
    if (count($l) < 2) return;
    $i = ((int)ov_cfg2('cardTurn', -1) + 1) % count($l);
    ov_cfg2_put('cardTurn', $i);
    $pk = ov_json_setting('PAYMENT_KEYS'); $pk['bankAccount'] = $l[$i]['num']; $pk['holderName'] = $l[$i]['holder'];
    ov_setting_put('PAYMENT_KEYS', json_encode($pk, JSON_UNESCAPED_UNICODE));
}

/* ------------------------------------------------------------------ cashback, buttons per gateway */

function ov_cashback($uid, $amount, $gw)
{
    $c = ov_gwc($gw);
    $pct = (float)($c['cb'] ?? 0);
    if ($pct <= 0 || $amount < (int)($c['cbMin'] ?? 0)) return;
    $add = (int)floor($amount * $pct / 100);
    if ($add <= 0) return;
    ov_q("UPDATE users SET wallet = wallet + ? WHERE userid=?", 'is', $add, (string)$uid);
    sendMessage(str_replace(['AMOUNT', 'LIMIT'], [number_format($add), number_format((int)($c['cbMin'] ?? 0))], ov_mv('cash_back_amount_received', 'مبلغ AMOUNT تومان به دلیل شارژ کیف پول بالای LIMIT تومان به کیف پول شما اضافه شد')), null, null, $uid);
}
/** Hide gateways switched off for buying / for the wallet, apply display names, card for customers only. */
function ov_gw_buttons($markup)
{
    if (!is_string($markup) || !preg_match('~pay/\?|WithCartToCart|WithWallet|TronWallet|WeSwap|Stars|ovPay~', $markup)) return $markup;
    $cfg = ov_json_setting('GW_CFG');
    $km = json_decode($markup, true);
    if (!isset($km['inline_keyboard'])) return $markup;
    $wallet = strpos($markup, 'increaseWalletWithCartToCart') !== false;
    if (!$wallet && preg_match('~hash_id=([A-Za-z0-9]+)|payWith(?:TronWallet|WeSwap|Stars)([A-Za-z0-9]+)~', $markup, $hm)) {
        $h = $hm[1] ?: $hm[2]; $p = ov_q("SELECT type FROM pays WHERE hash_id=?", 's', $h); $wallet = ($p[0]['type'] ?? '') === 'INCREASE_WALLET';
    }
    $agent = (int)($GLOBALS['userInfo']['is_agent'] ?? 0) === 1;
    // v52: a partner on credit buying with «فقط دکمه اعتباری» sees only «دریافت اعتباری»
    $ppOnly = !$wallet && function_exists('pp_user_on') && !empty($GLOBALS['userInfo']) && pp_user_on($GLOBALS['userInfo']) && !empty(pp_cfg()['only']);
    // add the gateways that have no button in the old code
    $hash = null;
    if (preg_match('~hash_id=([A-Za-z0-9]+)~', $markup, $hm)) $hash = $hm[1];
    elseif (preg_match('~"(?:increaseWalletWithCartToCart|payWithCartToCart|payWithWallet|payWithTronWallet|payWithWeSwap)([A-Za-z0-9]{6,})"~', $markup, $hm)) $hash = $hm[1];
    if ($hash && !$ppOnly && strpos($markup, 'ovPayTon') === false) {
        global $botUrl;
        $add = [];
        foreach (OV_GW_NEW as $g => [$kind, $label]) {
            if (!ov_gw_on($g)) continue;
            if ($g === 'overal') { $add[] = [['text' => $label, 'url' => opay_page_url(OVERAL_TENANT_ID, $hash)]]; continue; }
            $add[] = [$kind === 'url' ? ['text' => $label, 'url' => $botUrl . "pay/?$g&hash_id=$hash"] : ['text' => $label, 'callback_data' => ($g === 'ton' ? 'ovPayTon' : 'ovPayPm') . $hash]];
        }
        if ($add) array_splice($km['inline_keyboard'], max(0, count($km['inline_keyboard']) - 1), 0, $add);
    }
    foreach ($km['inline_keyboard'] as $i => $row) {
        $out = [];
        foreach ((array)$row as $b) {
            $g = is_array($b) ? ov_gw_of($b) : null;
            if ($g !== null && $g !== 'wallet' && $ppOnly) continue;
            if ($g !== null && $g !== 'wallet') {
                $c = (array)($cfg[$g] ?? []);
                if ($wallet && !($c['wallet'] ?? 1)) continue;
                if (!$wallet && !($c['buy'] ?? 1)) continue;
                if ($g === 'card' && $agent && !empty($c['onlyCustomers'])) continue;
                if (!empty($c['name'])) $b['text'] = $c['name'];
            }
            $out[] = $b;
        }
        $km['inline_keyboard'][$i] = $out;
    }
    $km['inline_keyboard'] = array_values(array_filter($km['inline_keyboard']));
    return json_encode($km, JSON_UNESCAPED_UNICODE);
}

/* ------------------------------------------------------------------ handler */

function ov_gate_handle()
{
    global $botState, $userInfo, $update, $buttonValues, $cancelKey, $removeKeyboard, $from_id;
    $data = (string)($GLOBALS['data'] ?? '');
    $text = isset($update->callback_query) ? null : ($GLOBALS['text'] ?? null);
    $step = (string)($userInfo['step'] ?? '');
    $cancel = isset($text) && $text === ($buttonValues['cancel'] ?? '');

    // users: card turn and anti-block random amount when a card payment starts
    if (preg_match('/^(?:payWithCartToCart|increaseWalletWithCartToCart|payCustomWithCartToCart)(\w+)$/', $data, $m)) {
        ov_card_rotate();
        $c = ov_gwc('card');
        if (!empty($c['rand'])) {
            $p = ov_q("SELECT id, price FROM pays WHERE hash_id=? AND state='pending'", 's', $m[1]);
            $done = ov_json_setting('RAND_DONE');
            if ($p && empty($done[$m[1]])) {
                $lo = (int)($c['randMin'] ?? 50); $hi = max($lo, (int)($c['randMax'] ?? 800));
                $add = random_int($lo, $hi);
                ov_q("UPDATE pays SET price = price + ? WHERE id=?", 'ii', $add, (int)$p[0]['id']);
                $exact = (int)$p[0]['price'] + $add;
                $done[$m[1]] = time(); if (count($done) > 300) $done = array_slice($done, -200, null, true);
                ov_setting_put('RAND_DONE', json_encode($done));
            }
        }
        return;
    }
    /* TON and Perfect Money (checked inside the bot) */
    if (preg_match('/^ovPay(Ton|Pm)(\w+)$/', $data, $m)) {
        $p = ov_q("SELECT * FROM pays WHERE hash_id=? AND state='pending'", 's', $m[2]);
        if (!$p) { alert(ov_mv('link_has_expired', 'این لینک پرداخت منقضی شده است'), true); exit; }
        $p = $p[0]; $pk = ov_json_setting('PAYMENT_KEYS');
        if ($m[1] === 'Ton') {
            $rate = ov_ton_rate();
            if ($rate <= 0 || empty($pk['tonwallet'])) { alert('این درگاه فعلاً در دسترس نیست', true); exit; }
            $ton = round($p['price'] / $rate, 3);
            setUser('ovTonTx' . $m[2]); delMessage();
            sendMessage(str_replace(['AMOUNT', 'TON-WALLET'], [(string)$ton, htmlspecialchars($pk['tonwallet'])], ov_mv('pay_with_ton_wallet', "مبلغ AMOUNT تان رو به والت زیر ارسال کن و تکسید آیدی رو بفرست:\n<code>TON-WALLET</code>")), $cancelKey, 'HTML');
        } else {
            $usd = ov_usd_rate();
            if ($usd <= 0 || empty($pk['pmAccount'])) { alert('این درگاه فعلاً در دسترس نیست', true); exit; }
            setUser('ovPmNum' . $m[2]); delMessage();
            sendMessage(str_replace(['TOMAN', 'USDT'], [number_format($p['price']), (string)round($p['price'] / $usd, 2)], ov_mv('send_perfect_money_voucher_number', 'هزینه این فاکتور شما TOMAN تومان معادل USDT دلار میشود، لطفا کد ووچر پرفکت مانی این پرداخت را ارسال کنید')), $cancelKey);
        }
        exit;
    }
    if (preg_match('/^ovTonTx(\w+)$/', $step, $m) && !$cancel && isset($text)) {
        $tx = trim($text);
        $used = ov_json_setting('TON_USED');
        if (isset($used[$tx])) { sendMessage(ov_mv('used_tax_id', 'این تکسید آیدی قبلا استفاده شده است')); exit; }
        $p = ov_q("SELECT * FROM pays WHERE hash_id=? AND state='pending'", 's', $m[1]);
        if (!$p) { setUser(); sendMessage(ov_mv('link_has_expired', 'این لینک پرداخت منقضی شده است'), $removeKeyboard); exit; }
        $need = $p[0]['price'] / max(1, ov_ton_rate());
        $got = ov_ton_check($tx);
        if ($got === null) { sendMessage(ov_mv('incorrect_tax_id', 'تکسید آیدی وارد شده نامعتبر است')); exit; }
        if ($got < $need * 0.97) { sendMessage(ov_mv('partially_paied', 'شما هزینه کمتری پرداخت کردید، لطفا به پشتیبانی پیام بدهید')); exit; }
        $used[$tx] = time(); ov_setting_put('TON_USED', json_encode($used));
        setUser(); sendMessage(ov_mv('payment_done', 'پرداخت انجام شد') . ' ✅', $removeKeyboard);
        ov_complete_pay($m[1], 'ton');
        exit;
    }
    if (preg_match('/^ovPm(Num|Code)(\w+?)(?:_(\d+))?$/', $step, $m) && !$cancel && isset($text)) {
        $v = preg_replace('/\D/', '', ov_en_num($text));
        if ($v === '') { sendMessage(ov_mv('send_only_number', '🌝 | فقط عدد وارد کن')); exit; }
        if ($m[1] === 'Num') { setUser('ovPmCode' . $m[2] . '_' . $v); sendMessage(ov_mv('send_prefect_money_voucher_code', 'لطفا کد فعالسازی این ووچر را وارد کنید')); exit; }
        $p = ov_q("SELECT * FROM pays WHERE hash_id=? AND state='pending'", 's', $m[2]);
        if (!$p) { setUser(); sendMessage(ov_mv('link_has_expired', 'این لینک پرداخت منقضی شده است'), $removeKeyboard); exit; }
        $r = ov_pm_activate($m[3], $v);
        if (!is_float($r)) { setUser(); sendMessage($r, $removeKeyboard); exit; }
        $toman = $r * ov_usd_rate();
        setUser();
        if ($toman < $p[0]['price'] * 0.97) {
            ov_q("UPDATE users SET wallet = wallet + ? WHERE userid=?", 'is', (int)$toman, (string)$from_id);
            sendMessage("⚠️ مبلغ ووچر ($r دلار) کمتر از فاکتور بود؛ " . number_format((int)$toman) . " تومان به کیف پول شما اضافه شد.", $removeKeyboard);
            exit;
        }
        sendMessage(ov_mv('payment_done', 'پرداخت انجام شد') . ' ✅', $removeKeyboard);
        ov_complete_pay($m[2], 'pm');
        exit;
    }

    if (!ov_is_admin()) return;
    if (preg_match('/^ov(Gate|Card)/', $data) && !ov_perm2('gateways')) { alert('⛔️ به این بخش دسترسی ندارید'); exit; }
    if ($data === 'ovGate') { setUser(); [$t, $k] = ov_gate_list(); ov_show($t, $k); exit; }
    if ($data === 'ovGateSoon') { alert('این درگاه هنوز وصل نشده است. اگر مستندات API آن را دارید برای پشتیبانی بفرستید.', true); exit; }
    if (preg_match('/^ovGateP_(\w+)$/', $data, $m) && isset(OV_GW[$m[1]])) { setUser(); if ($m[1] === 'stars') { $GLOBALS['data'] = 'ovtStars'; return; } [$t, $k] = ov_gate_page($m[1]); ov_show($t, $k); exit; }
    if (preg_match('/^ovGateQ_(\w+)$/', $data, $m) && isset(OV_GW[$m[1]])) {
        $gw = $m[1]; $title = OV_GW[$gw][0];
        if (ov_gw_on($gw)) { foreach (OV_GW[$gw][1] as $s) { setSettings($s, 'off'); $botState[$s] = 'off'; } alert("❌ $title خاموش شد"); }
        elseif (($miss = ov_gw_missing($gw)) !== '') { alert("⚠️ $title روشن نشد\n\n$miss", true); exit; }
        else { foreach (OV_GW[$gw][1] as $s) { setSettings($s, 'on'); $botState[$s] = 'on'; } alert("✅ $title روشن شد"); }
        [$t, $k] = ov_gate_list(); ov_show($t, $k); exit;
    }
    if ($data === 'ovGateM_overal') { setUser(); [$t, $k] = ov_opay_more(); ov_show($t, $k); exit; }
    if ($data === 'ovGateR_overal') {
        setUser('ovGateR_overal'); delMessage();
        $c = ov_gwc('overal'); $cc = ov_gwc('card');
        sendMessage("🎲 بازه مبلغ رندم را به تومان بفرستید؛ کمینه و بیشینه با یک خط تیره:\n<code>50-800</code>\n\nالان: " . number_format((int)($c['randMin'] ?? $cc['randMin'] ?? 50)) . ' تا ' . number_format((int)($c['randMax'] ?? $cc['randMax'] ?? 800)) . ' تومان', $cancelKey, 'HTML');
        exit;
    }
    if ($step === 'ovGateR_overal' && !$cancel && isset($text)) {
        if (!preg_match('/^\s*(\d+)\s*(?:-|تا|_|\s)\s*(\d+)\s*$/u', ov_en_num($text), $r) || (int)$r[2] < (int)$r[1] || (int)$r[2] < 1) { sendMessage("⚠️ مثل این بفرستید: <code>50-800</code> (بیشینه بزرگ‌تر از کمینه)", null, 'HTML'); exit; }
        $c = ov_gwc('overal'); $c['randMin'] = (int)$r[1]; $c['randMax'] = (int)$r[2]; ov_gwc_put('overal', $c);
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_gate_page('overal'); sendMessage($t, $k, 'HTML');
        exit;
    }
    if (preg_match('/^ovGateS_(\w+?)_(\w+)$/', $data, $m) && isset(OV_GW[$m[2]])) {
        $v = (($botState[$m[1]] ?? ($m[1] === 'walletState' ? 'on' : 'off')) === 'on') ? 'off' : 'on';
        setSettings($m[1], $v); $botState[$m[1]] = $v;
        [$t, $k] = ov_gate_page($m[2]); ov_show($t, $k); exit;
    }
    if (preg_match('/^ovGateT_(\w+?)_(\w+)$/', $data, $m) && isset(OV_GW[$m[2]])) {
        $c = ov_gwc($m[2]); $def = in_array($m[1], ['buy', 'wallet'], true) ? 1 : 0;
        $c[$m[1]] = ($c[$m[1]] ?? $def) ? 0 : 1; ov_gwc_put($m[2], $c);
        [$t, $k] = ov_gate_page($m[2]); ov_show($t, $k); exit;
    }
    if (preg_match('/^ovGate(N|K|Name)_(\w+?)(?:_(\w+))?$/', $data, $m)) {
        setUser($data); delMessage();
        $p = $m[1] === 'N' ? ['cb' => 'درصد کش‌بک را وارد کنید (0 = خاموش)', 'cbMin' => ov_mv('enter_cashback_min', 'لطفا حداقل مقدار شارژ کیف پول برای واریز کش بک را وارد کنید'), 'randMin' => 'کمینه مبلغ رندم (تومان):', 'randMax' => 'بیشینه مبلغ رندم (تومان):'][$m[2]] ?? 'مقدار را وارد کنید'
           : ($m[1] === 'K' ? 'مقدار جدید «' . (OV_GW[$m[2]][2][$m[3]] ?? $m[3]) . '» را بفرستید:' : 'نام نمایشی درگاه را بفرستید (روی دکمه پرداخت دیده می‌شود). برای نام پیش‌فرض 0 بفرستید:');
        sendMessage($p, $cancelKey);
        exit;
    }
    if (preg_match('/^ovGate(N|K|Name)_(\w+?)(?:_(\w+))?$/', $step, $m) && !$cancel && isset($text)) {
        $v = trim($text);
        if ($m[1] === 'N') {
            $n = ov_en_num($v); if (!is_numeric($n) || $n < 0) { sendMessage(ov_mv('send_only_number', '🌝 | فقط عدد وارد کن')); exit; }
            $gw = $m[3]; $c = ov_gwc($gw); $c[$m[2]] = $n + 0; ov_gwc_put($gw, $c);
        } elseif ($m[1] === 'K') {
            $gw = $m[2]; $pk = ov_json_setting('PAYMENT_KEYS'); $pk[$m[3]] = $v; ov_setting_put('PAYMENT_KEYS', json_encode($pk, JSON_UNESCAPED_UNICODE));
        } else {
            $gw = $m[2]; $c = ov_gwc($gw); if ($v === '0') unset($c['name']); else $c['name'] = mb_substr($v, 0, 60); ov_gwc_put($gw, $c);
        }
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        if ($gw === 'overal' && ($m[1] === 'Name' || in_array($m[2], ['cb', 'cbMin'], true))) { [$t, $k] = ov_opay_more(); sendMessage($t, $k, "HTML"); }
        elseif (isset(OV_GW[$gw])) { [$t, $k] = ov_gate_page($gw); sendMessage($t, $k, "HTML"); }
        exit;
    }
    if ($data === 'ovGateAT') { $v = (string)(((int)($botState['cartToCartAutoAcceptType'] ?? 2) + 1) % 3); setSettings('cartToCartAutoAcceptType', $v); $botState['cartToCartAutoAcceptType'] = $v; [$t, $k] = ov_gate_page('card'); ov_show($t, $k); exit; }
    if (preg_match('/^ovGateCards(?:_(overal))?$/', $data, $cm)) { ov_setting_put('CARDS_BACK', !empty($cm[1]) ? 'overal' : 'card'); setUser(); [$t, $k] = ov_cards_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovCardDel(\d+)$/', $data, $m)) {
        $l = ov_cards(); $c = $l[(int)$m[1]] ?? null;
        if (!$c) { [$t, $k] = ov_cards_view(); ov_show($t, $k); exit; }
        ov_show("🗑 این کارت حذف شود؟\n\n<code>" . htmlspecialchars($c['num']) . "</code>\n👤 " . htmlspecialchars($c['holder'] ?: '—'),
            ov_kb([[['text' => '✅ بله، حذف شود', 'callback_data' => 'ovCardDelY' . $m[1]], ['text' => '✖️ نه', 'callback_data' => 'ovGateCardsV']]]));
        exit;
    }
    if (preg_match('/^ovCardDelY(\d+)$/', $data, $m)) { $l = ov_cards(); if (isset($l[(int)$m[1]])) { array_splice($l, (int)$m[1], 1); ov_cards_save($l); alert('🗑 کارت حذف شد'); } [$t, $k] = ov_cards_view(); ov_show($t, $k); exit; }
    if ($data === 'ovGateCardsV') { setUser(); [$t, $k] = ov_cards_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovCard([NH])(\d+)$/', $data, $m)) {
        $c = ov_cards()[(int)$m[2]] ?? null;
        if (!$c) { [$t, $k] = ov_cards_view(); ov_show($t, $k); exit; }
        setUser('ovCard' . $m[1] . $m[2]); delMessage();
        sendMessage($m[1] === 'N' ? "💳 شماره کارت جدید را بفرستید (۱۶ رقم):\nالان: <code>" . htmlspecialchars($c['num']) . "</code>"
                                  : "👤 نام دارنده کارت را بفرستید:\nالان: " . htmlspecialchars($c['holder'] ?: '—'), $cancelKey, 'HTML');
        exit;
    }
    if ($data === 'ovCardAdd') { setUser('ovCardAdd'); delMessage(); sendMessage("💳 <b>افزودن کارت</b> (مرحله ۱ از ۲)\n\nشماره کارت ۱۶ رقمی را بفرستید، مثلاً:\n<code>6037 9912 3456 7893</code>", $cancelKey, 'HTML'); exit; }
    if (preg_match('/^ovCard(N|H|Add|AddH)(\d*)(?:_(.+))?$/', $step, $m) && !$cancel && isset($text)) {
        $l = ov_cards();
        if ($m[1] === 'H' || $m[1] === 'AddH') {
            $h = trim($text);
            if ($h === '' || mb_strlen($h) > 60) { sendMessage('⚠️ نام دارنده را درست بفرستید (حداکثر ۶۰ حرف).'); exit; }
            if ($m[1] === 'H') { if (isset($l[(int)$m[2]])) $l[(int)$m[2]]['holder'] = $h; }
            else $l[] = ['num' => $m[3], 'holder' => $h];
        } else {
            // «شماره - نام» in one message still works
            $pp = array_map('trim', preg_split('/\s+[-|]\s+|\s*\|\s*/u', trim($text), 2));
            $num = ov_card_num_parse($pp[0] ?? '');
            if ($num === null) { sendMessage('⚠️ شماره کارت باید ۱۶ رقم باشد (یا شبا با IR). دوباره بفرستید.'); exit; }
            if (strlen(str_replace('-', '', $num)) === 16 && function_exists('ov_luhn') && !ov_luhn(str_replace('-', '', $num))) { sendMessage('⚠️ این شماره کارت معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.'); exit; }
            foreach ($l as $i => $c) if ($c['num'] === $num && !($m[1] === 'N' && $i === (int)$m[2])) { sendMessage('⚠️ این کارت قبلاً ثبت شده است.'); exit; }
            if ($m[1] === 'N') { if (isset($l[(int)$m[2]])) $l[(int)$m[2]]['num'] = $num; }
            elseif (!empty($pp[1])) $l[] = ['num' => $num, 'holder' => mb_substr($pp[1], 0, 60)];
            else { setUser('ovCardAddH_' . $num); sendMessage("👤 <b>افزودن کارت</b> (مرحله ۲ از ۲)\n\nکارت: <code>$num</code>" . (ov_bank_of($num) ? ' · ' . ov_bank_of($num) : '') . "\nحالا نام دارنده کارت را بفرستید:", $cancelKey, 'HTML'); exit; }
        }
        ov_cards_save($l);
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        [$t, $k] = ov_cards_view(); sendMessage($t, $k, 'HTML');
        exit;
    }
}

/* ------------------------------------------------------------------ TON / Perfect Money helpers */

function ov_ton_rate()
{
    $f = OVERAL_DATA . '/ton_rate.json';
    $c = is_readable($f) ? json_decode((string)file_get_contents($f), true) : null;
    if ($c && ($c['at'] ?? 0) > time() - 600 && !empty($c['p'])) return (float)$c['p'];
    $j = json_decode((string)@file_get_contents('https://api.nobitex.ir/market/stats?srcCurrency=ton&dstCurrency=rls', false, stream_context_create(['http' => ['timeout' => 6]])), true);
    $p = (float)($j['stats']['ton-rls']['latest'] ?? 0) / 10;
    if ($p > 0) @file_put_contents($f, json_encode(['p' => $p, 'at' => time()]));
    return $p ?: (float)($c['p'] ?? 0);
}
/** TON received by our wallet in a transaction (hash hex or base64), or null. */
function ov_ton_check($tx)
{
    $pk = ov_json_setting('PAYMENT_KEYS');
    $w = trim((string)($pk['tonwallet'] ?? ''));
    if ($w === '') return null;
    $want = preg_match('/^[0-9a-fA-F]{64}$/', $tx) ? base64_encode(hex2bin($tx)) : $tx;
    $j = json_decode((string)@file_get_contents('https://toncenter.com/api/v2/getTransactions?limit=50&address=' . rawurlencode($w), false, stream_context_create(['http' => ['timeout' => 10]])), true);
    foreach ((array)($j['result'] ?? []) as $t) {
        $h = (string)($t['transaction_id']['hash'] ?? '');
        if ($h === $want || rtrim(strtr($h, '+/', '-_'), '=') === rtrim(strtr($want, '+/', '-_'), '=')) return ((float)($t['in_msg']['value'] ?? 0)) / 1e9;
    }
    return null;
}
/** Activates a Perfect Money e-voucher into our account; returns the USD amount or an error text. */
function ov_pm_activate($num, $code)
{
    $pk = ov_json_setting('PAYMENT_KEYS');
    $u = 'https://perfectmoney.com/acct/ev_activate.asp?' . http_build_query(['AccountID' => (string)($pk['pmAccount'] ?? ''), 'PassPhrase' => (string)($pk['pmPass'] ?? ''),
        'Payee_Account' => (string)($pk['pmWallet'] ?? ''), 'ev_number' => $num, 'ev_code' => $code]);
    $h = (string)@file_get_contents($u, false, stream_context_create(['http' => ['timeout' => 20]]));
    if ($h === '') return ov_mv('error_on_handling_perfect_money_voucher', 'خطایی در بررسی ووچر پیش آمده، لطفا به مدیریت اطلاع بده');
    if (preg_match("~name='VOUCHER_AMOUNT'[^>]*value='([0-9.]+)'~i", $h, $m)) return (float)$m[1];
    if (preg_match("~name='ERROR'[^>]*value='([^']*)'~i", $h, $m)) {
        if (stripos($m[1], 'code') !== false) return ov_mv('invalid_ev_code_error', 'کد فعال سازی ووچر وارد شده اشتباه می باشد');
        if (stripos($m[1], 'number') !== false) return ov_mv('invalid_ev_number_error', 'کد ووچر وارد شده اشتباه می باشد');
        return ov_mv('invalid_ev_number_or_code_error', 'کد ووچر و یا کد فعال سازی ووچری که وارد کردید اشتباه می باشد');
    }
    return ov_mv('error_on_handling_perfect_money_voucher', 'خطایی در بررسی ووچر پیش آمده، لطفا به مدیریت اطلاع بده');
}
/** Finishes a paid invoice with the same code the web gateways use (pay/back.php). */
function ov_complete_pay($hash, $gate)
{
    global $botUrl, $botToken;
    $u = $botUrl . 'pay/back.php?ovint=1&hash_id=' . rawurlencode($hash) . '&gate=' . $gate . '&sig=' . hash_hmac('sha256', $hash . '|' . $gate, $botToken);
    $ch = curl_init($u);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false]);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $r !== false && $code > 0 && $code < 500;
}
