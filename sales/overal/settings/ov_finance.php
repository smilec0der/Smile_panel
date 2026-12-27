<?php
/** SmileXray v18: «بخش مالی» — charge / discharge everyone, top customers & agents by date range, top 15 buyers, incomplete payments. */

function ov_fin_view()
{
    $rows = [
        [['text' => '💸 افزایش اعتبار همگانی', 'callback_data' => 'ovFinAllInc'], ['text' => '💸 کاهش اعتبار همگانی', 'callback_data' => 'ovFinAllDec']],
        [['text' => ov_bv('gateways_settings', '💳 تنظیمات درگاه'), 'callback_data' => 'ovGate']],
        [['text' => 'بیشترین خرید نماینده', 'callback_data' => 'ovFinTopA'], ['text' => 'بیشترین خرید مشتری', 'callback_data' => 'ovFinTopC']],
        [['text' => 'برترین خریداران', 'callback_data' => 'ovFinTop15']],
        [['text' => 'پرداخت های ناقص', 'callback_data' => 'ovFinInc']],
        ov_back('managePanel'),
    ];
    return [ov_mv('finance_section_message', "قسمت مالی:\n\nبرای تنظیم یکی از گزینه ها رو انتخاب کنید:"), ov_kb($rows)];
}

/** Date picker: day / month / year with ▲▼ (Gregorian, like the reference). $ts = shown date, $ctx = what it is for. */
function ov_date_picker($ctx, $ts, $title)
{
    $d = (int)date('j', $ts); $mo = (int)date('n', $ts); $y = (int)date('Y', $ts);
    $cb = function ($part, $dir) use ($ctx, $ts) { return "ovDp{$ctx}_{$ts}_{$part}{$dir}"; };
    $rows = [
        [['text' => 'سال', 'callback_data' => 'overalch'], ['text' => 'ماه', 'callback_data' => 'overalch'], ['text' => 'روز', 'callback_data' => 'overalch']],
        [['text' => '🔼', 'callback_data' => $cb('y', 'u')], ['text' => '🔼', 'callback_data' => $cb('m', 'u')], ['text' => '🔼', 'callback_data' => $cb('d', 'u')]],
        [['text' => (string)$y, 'callback_data' => 'overalch'], ['text' => sprintf('%d - %s', $mo, date('M', $ts)), 'callback_data' => 'overalch'], ['text' => sprintf('%02d', $d), 'callback_data' => 'overalch']],
        [['text' => '🔽', 'callback_data' => $cb('y', 'd')], ['text' => '🔽', 'callback_data' => $cb('m', 'd')], ['text' => '🔽', 'callback_data' => $cb('d', 'd')]],
        [['text' => '✅ انتخاب', 'callback_data' => "ovDp{$ctx}_{$ts}_ok"]],
        ov_back('ovFin'),
    ];
    return [$title . "\n\n<blockquote>" . date('Y/m/d D', $ts) . "</blockquote>", ov_kb($rows)];
}

function ov_fin_top($kind, $from, $to)
{
    $agentCond = $kind === 'A' ? "u.is_agent=1" : "(u.is_agent IS NULL OR u.is_agent<>1)";
    $r = ov_q("SELECT o.userid uid, MAX(u.name) name, COUNT(*) n, SUM(o.amount) s FROM orders_list o LEFT JOIN users u ON u.userid=o.userid
               WHERE o.amount>0 AND CAST(o.date AS SIGNED) BETWEEN ? AND ? AND $agentCond GROUP BY o.userid ORDER BY s DESC LIMIT 10", 'ii', $from, $to);
    $rows = [[['text' => 'مقدار خرید', 'callback_data' => 'overalch'], ['text' => 'تعداد', 'callback_data' => 'overalch'], ['text' => 'اسم کاربر', 'callback_data' => 'overalch']]];
    foreach ($r as $x) $rows[] = [['text' => number_format($x['s']) . ' تومان', 'callback_data' => 'uP' . $x['uid']], ['text' => number_format($x['n']), 'callback_data' => 'uP' . $x['uid']], ['text' => trim((string)$x['name']) ?: $x['uid'], 'callback_data' => 'uP' . $x['uid']]];
    if (!$r) $rows[] = [['text' => 'در این بازه خریدی نیست', 'callback_data' => 'overalch']];
    $rows[] = ov_back('ovFin');
    return [($kind === 'A' ? 'بیشترین خرید نماینده' : 'بیشترین خرید مشتری') . "\nاز " . date('Y/m/d', $from) . " تا " . date('Y/m/d', $to) . "\nبرای رفتن به پروفایل روی هر کاربر بزنید.", ov_kb($rows)];
}

function ov_fin_handle()
{
    global $from_id, $admin, $userInfo, $message_id, $update, $buttonValues, $cancelKey, $removeKeyboard;
    $data = (string)($GLOBALS['data'] ?? '');
    $text = isset($update->callback_query) ? null : ($GLOBALS['text'] ?? null);
    $step = (string)($userInfo['step'] ?? '');
    $cancel = isset($text) && $text === ($buttonValues['cancel'] ?? '');

    if ($data === 'ovFin') { setUser(); [$t, $k] = ov_fin_view(); ov_show($t, $k); exit; }

    /* charge / discharge everyone */
    if ($data === 'ovFinAllInc' || $data === 'ovFinAllDec') {
        if (!ov_perm2('wallet')) { alert('⛔️ به این بخش دسترسی ندارید'); exit; }
        setUser($data); delMessage();
        sendMessage($data === 'ovFinAllInc' ? ov_mv('send_charge_all_amount', 'لطفا مبلغ افزایش کیف پول کاربران را به تومان وارد کنید') : ov_mv('send_discharge_all_amount', 'لطفا مبلغ کاهش کیف پول کاربران را به تومان وارد کنید'), $cancelKey);
        exit;
    }
    if (($step === 'ovFinAllInc' || $step === 'ovFinAllDec') && !$cancel && isset($text)) {
        $v = (int)str_replace([',', '٬'], '', ov_en_num($text));
        if ($v <= 0) { sendMessage(ov_mv('send_only_number', '🌝 | فقط عدد وارد کن')); exit; }
        setUser();
        $n = (int)ov_count("SELECT COUNT(*) FROM users");
        sendMessage('⏳', $removeKeyboard);
        sendMessage(number_format($v) . " تومان " . ($step === 'ovFinAllInc' ? 'به کیف پول' : 'از کیف پول') . " همه " . number_format($n) . " کاربر " . ($step === 'ovFinAllInc' ? 'اضافه' : 'کم') . " شود؟",
            ov_kb([[['text' => '❌ نخیر', 'callback_data' => 'ovFin'], ['text' => '✅ آره', 'callback_data' => ($step === 'ovFinAllInc' ? 'ovFinAllIncDo' : 'ovFinAllDecDo') . $v]]]));
        exit;
    }
    if (preg_match('/^ovFinAll(Inc|Dec)Do(\d+)$/', $data, $m)) {
        if (!ov_perm2('wallet')) exit;
        $v = (int)$m[2];
        if ($m[1] === 'Inc') {
            $n = ov_q("UPDATE users SET wallet = wallet + ?", 'i', $v);
            editText($message_id, ov_mv('wallets_charged_will_warned', '✅ اعتبار به کیف پول کاربران اضافه شد') . "\n👥 " . number_format((int)$n) . " کاربر",
                ov_kb([[['text' => '📩 اطلاع به کاربران', 'callback_data' => 'ovFinNotify' . $v]], ov_back('ovFin')]));
        } else {
            $n = ov_q("UPDATE users SET wallet = GREATEST(wallet - ?, 0) WHERE wallet > 0", 'i', $v);
            editText($message_id, ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد') . "\n👥 از کیف پول " . number_format((int)$n) . " کاربر کم شد.", ov_kb([ov_back('ovFin')]));
        }
        exit;
    }
    if (preg_match('/^ovFinNotify(\d+)$/', $data, $m)) {
        ov_q("INSERT INTO send_list (type, text, state) VALUES ('text', ?, 1)", 's', str_replace('AMOUNT', number_format((int)$m[1]), ov_mv('auto_wallet_message', 'به کیف پول شما مبلغ AMOUNT تومان برای استفاده از خدمات ما اضافه شد')));
        alert('پیام در صف ارسال همگانی قرار گرفت', true);
        exit;
    }

    /* tops with a date range */
    if ($data === 'ovFinTopC' || $data === 'ovFinTopA') {
        $ctx = substr($data, -1) . 's';
        [$t, $k] = ov_date_picker($ctx, strtotime('today'), 'لطفا تاریخ شروع را انتخاب کنید'); ov_show($t, $k); exit;
    }
    if (preg_match('/^ovDp(C|A)(s|e)(\d*)_(\d+)_(ok|[dmy][ud])$/', $data, $m)) {
        [$all, $kind, $phase, $from, $ts, $act] = $m; $ts = (int)$ts;
        if ($act === 'ok') {
            if ($phase === 's') { [$t, $k] = ov_date_picker($kind . 'e' . $ts, strtotime('today'), 'لطفا تاریخ پایان را انتخاب کنید'); ov_show($t, $k); exit; }
            $a = (int)$from; $b = $ts + 86399; if ($a > $b) [$a, $b] = [$ts, (int)$from + 86399];
            [$t, $k] = ov_fin_top($kind, $a, $b); ov_show($t, $k); exit;
        }
        $part = $act[0]; $dir = $act[1] === 'u' ? '+1' : '-1';
        $ts = strtotime($dir . ' ' . ['d' => 'day', 'm' => 'month', 'y' => 'year'][$part], $ts);
        [$t, $k] = ov_date_picker($kind . $phase . $from, $ts, $phase === 's' ? 'لطفا تاریخ شروع را انتخاب کنید' : 'لطفا تاریخ پایان را انتخاب کنید'); ov_show($t, $k); exit;
    }

    /* top 15 buyers */
    if ($data === 'ovFinTop15') {
        $r = ov_q("SELECT o.userid uid, MAX(u.name) name, SUM(o.amount) s FROM orders_list o LEFT JOIN users u ON u.userid=o.userid WHERE o.amount>0 GROUP BY o.userid ORDER BY s DESC LIMIT 15");
        $rows = [[['text' => 'مقدار خرید', 'callback_data' => 'overalch'], ['text' => 'اسم کاربر', 'callback_data' => 'overalch'], ['text' => 'آیدی عددی', 'callback_data' => 'overalch']]];
        foreach ($r as $x) $rows[] = [['text' => number_format($x['s']) . ' تومان', 'callback_data' => 'overalch'], ['text' => trim((string)$x['name']) ?: '—', 'callback_data' => 'uP' . $x['uid']], ['text' => $x['uid'], 'callback_data' => 'uP' . $x['uid']]];
        if (!$r) $rows[] = [['text' => 'خریداری نیست', 'callback_data' => 'overalch']];
        $rows[] = ov_back('ovFin');
        ov_show("لیست 15 خریدار برتر\nبرای رفتن به پروفایل روی آیدی یا اسم کاربر بزنید.", ov_kb($rows));
        exit;
    }

    /* incomplete payments (started but not paid in the last 24 hours, or receipts not checked yet) */
    if ($data === 'ovFinInc') {
        $types = ['BUY_SUB' => 'خرید', 'RENEW_ACCOUNT' => 'تمدید', 'INCREASE_WALLET' => 'شارژ', 'RENEW_SCONFIG' => 'تمدید'];
        $r = ov_q("SELECT p.*, u.name FROM pays p LEFT JOIN users u ON u.userid=p.user_id WHERE p.state IN ('pending','have_sent') AND p.request_date > ? ORDER BY p.id DESC LIMIT 30", 'i', time() - 86400);
        $rows = [];
        foreach ($r as $p) {
            $tl = $types[$p['type']] ?? (strpos($p['type'], 'INCREASE_') === 0 ? 'افزایش' : $p['type']);
            $rows[] = [['text' => jdate('H:i', (int)$p['request_date']), 'callback_data' => 'overalch'], ['text' => $tl . ($p['state'] === 'have_sent' ? ' 🧾' : ''), 'callback_data' => 'overalch'],
                       ['text' => number_format($p['price']), 'callback_data' => 'overalch'], ['text' => (string)$p['user_id'], 'url' => 'tg://user?id=' . $p['user_id']]];
        }
        $rows[] = ov_back('ovFin');
        ov_show("مدیریت پرداخت های ناقص\n\nبا لمس کردن آیدی عددی به پیوی کاربر منتقل میشوید" . ($r ? "\n🧾 = رسید فرستاده و منتظر بررسی" : ''), ov_kb($rows));
        exit;
    }
}
