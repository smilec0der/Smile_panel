<?php
/**
 * SmileXray v20: agent credit (buying on debt), agent prefix / suffix, x-ui own subscription links,
 * report channel for admin actions, deleting old disabled configs from the servers.
 */

/* ------------------------------------------------------------------ agent credit («اعتبار خودکار») */

function ov_credit_max($uid)
{
    $per = ov_json_setting('AGENT_CREDIT');
    return (int)($per[(string)$uid] ?? ov_cfg2('creditMax', 500000));
}
/** Can the user pay $price from a wallet holding $wallet? Agents may go into debt when «اعتبار خودکار» is on. */
function ov_wallet_ok($wallet, $price)
{
    global $userInfo, $from_id;
    if ($wallet >= $price) return true;
    // v52: partners on «خرید اعتباری با فاکتور» — the rest goes on this period's invoice
    if (function_exists('pp_user_on') && pp_user_on($userInfo)) {
        $why = pp_can_buy(array_merge($userInfo, ['wallet' => $wallet]), $price);
        if ($why === '') { $m = pp_meta($from_id); if (empty($m['ppSince'])) { $m['ppSince'] = time() - 6 * 3600; pp_meta_put($from_id, $m); } /* its pays row was made a little earlier */ return true; }
        sendMessage($why, json_encode(['inline_keyboard' => [[['text' => '🧾 فاکتور و تسویه', 'callback_data' => 'ovInv']]]]));
        return false;
    }
    if (!ov_flag('autoCreditState') || (int)($userInfo['is_agent'] ?? 0) !== 1) return false;
    $meta = ov_meta($from_id);
    if (!empty($meta['debtOff'])) return false;   // configs were switched off for an unpaid debt
    if ($wallet - $price < -ov_credit_max($from_id)) { sendMessage(ov_mv('you_have_reached_max_debit', 'شما به حداکثر مبلغ بدهی خود رسیده اید، لطفا هرچه سریعتر در جهت تسویه بدهی خود اقدام کنید')); return false; }
    return true;
}
function ov_debt_text($uid)
{
    $u = ov_q("SELECT wallet FROM users WHERE userid=?", 's', (string)$uid);
    $w = (int)($u[0]['wallet'] ?? 0);
    if ($w >= 0) return '';
    $m = ov_meta($uid); $due = (int)($m['debtDue'] ?? 0);
    return "💳 بدهی: " . number_format(-$w) . " تومان" . ($due ? " · مهلت تسویه: " . jdate('Y/m/d H:i', $due) : '');
}

/** Cron: warnings, switching off and deleting configs of agents that did not settle their debt. */
function ov_debt_cron()
{
    global $admin;
    $now = time();
    $minH = (float)ov_cfg2('creditMinHours', 24); $maxD = (float)ov_cfg2('creditMaxDays', 5);
    $warnH = (float)ov_cfg2('debtWarnHours', 24); $delH = (float)ov_cfg2('debtDeleteHours', 24);
    // settled: turn configs back on
    foreach (ov_q("SELECT userid FROM ov_user_meta WHERE data LIKE '%debtSince%'") as $r) {
        $u = ov_q("SELECT wallet FROM users WHERE userid=?", 's', $r['userid']);
        if ((int)($u[0]['wallet'] ?? 0) >= 0) {
            $m = ov_meta($r['userid']);
            if (!empty($m['debtOff'])) { ov_user_configs_set($r['userid'], true); sendMessage("✅ بدهی شما تسویه شد و کانفیگ‌ها دوباره فعال شدند.", null, null, $r['userid']); }
            unset($m['debtSince'], $m['debtDue'], $m['debtWarned'], $m['debtOff'], $m['debtOffAt']); ov_meta_put($r['userid'], $m);
        }
    }
    foreach (ov_q("SELECT userid, name, wallet FROM users WHERE wallet < 0 AND is_agent = 1") as $u) {
        $uid = $u['userid'];
        if (function_exists('pp_user_on') && pp_user_on($u)) continue;   // v52: billed by invoices instead
        $m = ov_meta($uid); $debt = -(int)$u['wallet'];
        if (empty($m['debtSince'])) { $m['debtSince'] = $now; $m['debtDue'] = $now + (int)max($minH * 3600, $maxD * 86400); ov_meta_put($uid, $m); continue; }
        $due = (int)$m['debtDue'];
        $rep = ['NAME' => htmlspecialchars((string)$u['name']), 'USERID' => $uid, 'DEBIT' => number_format($debt), 'PAYTIME' => jdate('Y/m/d H:i', $due)];
        if (empty($m['debtWarned']) && $now >= $due - $warnH * 3600 && $now < $due) {
            $left = (string)max(1, round(($due - $now) / 3600));
            sendMessage(strtr(ov_mv('your_debit_time_neared', 'TIMELEFT ساعت به مهلت پرداخت بدهی شما مانده است (DEBIT تومان)'), $rep + ['TIMELEFT' => $left]), null, 'HTML', $uid);
            sendMessage(strtr(ov_mv('agent_debit_time_neared', 'نزدیک شدن مهلت بدهی USERID'), $rep + ['HOUR' => $left]), null, 'HTML', $admin);
            $m['debtWarned'] = $now; ov_meta_put($uid, $m);
        }
        if (empty($m['debtOff']) && $now >= $due) {
            ov_user_configs_set($uid, false);
            sendMessage(strtr(ov_mv('debited_account_disabled', 'اکانت هایی که بدهکار بودید غیر فعال شد (DEBIT تومان)'), $rep + ['HOUR' => (string)$delH]), null, 'HTML', $uid);
            sendMessage(strtr(ov_mv('agent_debit_debit_account_disabled', 'اکانت های بدهکار USERID غیر فعال شد'), $rep), null, 'HTML', $admin);
            $m['debtOff'] = 1; $m['debtOffAt'] = $now; ov_meta_put($uid, $m);
        } elseif (!empty($m['debtOff']) && empty($m['debtDel']) && $now >= (int)$m['debtOffAt'] + $delH * 3600) {
            $n = 0;
            foreach (ov_q("SELECT * FROM orders_list WHERE userid=? AND status=1", 's', $uid) as $o) { if (ov_delete_order($o)) $n++; }
            sendMessage(ov_mv('debited_account_deleted', 'اکانت هایی که بدهکار بودید، از سرور و ربات حذف شدند'), null, null, $uid);
            sendMessage(strtr(ov_mv('agent_debit_debit_account_deleted', 'اکانت های بدهکار USERID حذف شد'), $rep), null, 'HTML', $admin);
            $m['debtDel'] = $now; ov_meta_put($uid, $m);
        }
    }
}

/** Removes a config from its server and from the bot. */
function ov_delete_order(array $o)
{
    $cfg = ov_q("SELECT type FROM server_config WHERE id=?", 'i', (int)$o['server_id']);
    if (!$cfg) return false;
    if ($cfg[0]['type'] === 'marzban') $r = deleteMarzban($o['server_id'], $o['remark']);
    elseif ((int)$o['inbound_id'] > 0) $r = deleteClient($o['server_id'], $o['inbound_id'], $o['uuid'], 1);
    else $r = deleteInbound($o['server_id'], $o['uuid'], 1);
    if ($r === null) return false;
    ov_q("DELETE FROM orders_list WHERE id=?", 'i', (int)$o['id']);
    return true;
}

/* ------------------------------------------------------------------ agent prefix / suffix */

function ov_agent_affix($which)
{
    global $userInfo, $from_id;
    if (!function_exists('ov_flag') || !ov_flag('agentPrefixState') || (int)($userInfo['is_agent'] ?? 0) !== 1) return null;
    $v = (string)(ov_meta($from_id)[$which] ?? '');
    return $v === '' ? null : $v;
}

/* ------------------------------------------------------------------ x-ui own subscription link */

function ov_xui_sub($token)
{
    if (!ov_flag('xuiSubState')) return null;
    $o = ov_q("SELECT * FROM orders_list WHERE token=? LIMIT 1", 's', (string)$token);
    if (!$o) return null;
    $o = $o[0];
    $x = ov_server_extra($o['server_id']);
    if (empty($x['sub'])) return null;
    $j = getJson((int)$o['server_id']);
    if (empty($j->success) || !is_array($j->obj)) return null;
    foreach ($j->obj as $row) {
        foreach ((array)(json_decode($row->settings)->clients ?? []) as $c) {
            if ((($c->id ?? null) == $o['uuid'] || ($c->password ?? null) == $o['uuid']) && !empty($c->subId)) {
                $base = preg_match('~^https?://~', $x['sub']) ? rtrim($x['sub'], '/') : 'https://' . rtrim($x['sub'], '/');
                if (!preg_match('~/[A-Za-z0-9_-]+$~', parse_url($base, PHP_URL_PATH) ?? '')) $base .= '/sub';
                return $base . '/' . $c->subId;
            }
        }
    }
    return null;
}

/* ------------------------------------------------------------------ admin actions to the report channel */

function ov_admin_log()
{
    global $from_id, $userInfo, $update, $first_name;
    if (!ov_is_admin() || trim((string)ov_cfg2('reportChannel', '')) === '') return;
    $data = (string)($GLOBALS['data'] ?? '');
    $step = (string)($userInfo['step'] ?? '');
    $text = isset($update->callback_query) ? null : ($GLOBALS['text'] ?? null);
    $who = "👮 <a href='tg://user?id=$from_id'>" . htmlspecialchars((string)$first_name) . "</a> (<code>$from_id</code>)";
    $act = null;
    if (preg_match('/^u(Ban|Unban|AgOn|AgOff|Test)(\d+)$/', $data, $m)) $act = ['Ban' => '🚫 مسدود کرد', 'Unban' => '✅ آزاد کرد', 'AgOn' => '🤝 نماینده کرد', 'AgOff' => '🤝 نمایندگی را برداشت', 'Test' => '🎁 اکانت تست را ریست کرد'][$m[1]] . " کاربر <code>{$m[2]}</code>";
    elseif (preg_match('/^(approvePayment|decline\w*Payment)(\w+)$/', $data, $m)) $act = ($m[1] === 'approvePayment' ? '✅ پرداخت را تأیید کرد' : '❌ پرداخت را رد کرد') . " <code>{$m[2]}</code>";
    elseif (preg_match('/^delUserConfig(\d+)$/', $data, $m)) $act = "🗑 کانفیگ #{$m[1]} را حذف کرد";
    elseif (preg_match('/^ovFinAll(Inc|Dec)Do(\d+)$/', $data, $m)) $act = ($m[1] === 'Inc' ? '💸 به کیف پول همه اضافه کرد: ' : '💸 از کیف پول همه کم کرد: ') . number_format((int)$m[2]) . ' تومان';
    elseif (isset($text) && preg_match('/^(increase|decrease)WalletUser(\d+)$/', $step, $m) && is_numeric(ov_en_num($text))) $act = ($m[1] === 'increase' ? '➕ به کیف پول' : '➖ از کیف پول') . " <code>{$m[2]}</code> مبلغ " . number_format((int)ov_en_num($text)) . " تومان";
    if ($act) ov_report_to('reportChannel', "📝 <b>گزارش ادمین</b>\n$who\n$act\n🕐 " . jdate('Y/m/d H:i'));
}

/* ------------------------------------------------------------------ handler (users) */

function ov_extra_handle()
{
    global $from_id, $userInfo, $update, $buttonValues, $cancelKey, $removeKeyboard;
    $data = (string)($GLOBALS['data'] ?? '');
    $text = isset($update->callback_query) ? null : ($GLOBALS['text'] ?? null);
    $step = (string)($userInfo['step'] ?? '');
    $cancel = isset($text) && $text === ($buttonValues['cancel'] ?? '');
    ov_admin_log();

    // agent prefix / suffix
    if ($data === 'ovAgPfx' && ov_flag('agentPrefixState') && (int)($userInfo['is_agent'] ?? 0) === 1) {
        $m = ov_meta($from_id);
        ov_show("🏷 <b>پیشوند و پسوند کانفیگ‌های شما</b>\nروی نام کانفیگ‌هایی که می‌سازید اضافه می‌شود.\n\nپیشوند: <code>" . htmlspecialchars($m['prefix'] ?? '—') . "</code>\nپسوند: <code>" . htmlspecialchars($m['suffix'] ?? '—') . "</code>",
            ov_kb([[['text' => ov_bv('config_postfix', 'پسوند کانفیگ'), 'callback_data' => 'ovAgPfxS_suffix'], ['text' => ov_bv('config_prefix', 'پیشوند کانفیگ'), 'callback_data' => 'ovAgPfxS_prefix']], [['text' => $buttonValues['back_button'], 'callback_data' => 'agencySettings']]]));
        exit;
    }
    if (preg_match('/^ovAgPfxS_(prefix|suffix)$/', $data, $mm)) { setUser('ovAgPfxS_' . $mm[1]); delMessage(); sendMessage("مقدار جدید را بفرستید (حروف انگلیسی، عدد، - و _ ، حداکثر ۱۲). برای حذف 0 بفرستید.", $cancelKey); exit; }
    if (preg_match('/^ovAgPfxS_(prefix|suffix)$/', $step, $mm) && !$cancel && isset($text)) {
        $v = trim($text);
        if ($v !== '0' && !preg_match('/^[A-Za-z0-9_-]{1,12}$/', $v)) { sendMessage('⚠️ فقط حروف انگلیسی، عدد، - و _ (حداکثر ۱۲).'); exit; }
        $m = ov_meta($from_id); if ($v === '0') unset($m[$mm[1]]); else $m[$mm[1]] = $v; ov_meta_put($from_id, $m);
        setUser(); sendMessage(ov_mv('saved_successfuly', '✅|با موفقیت ذخیره شد'), $removeKeyboard);
        exit;
    }
}

/** Adds the agent prefix button to the agency panel keyboard. */
function ov_agent_panel_keys($markup, $text = '')
{
    if (!is_string($markup) || (strpos($markup, '"agentOneBuy"') === false && mb_strpos((string)$text, 'پنل نمایندگی') === false) || !ov_flag('agentPrefixState') || (int)($GLOBALS['userInfo']['is_agent'] ?? 0) !== 1) return $markup;
    $km = json_decode($markup, true);
    if (!isset($km['inline_keyboard'])) return $markup;
    array_splice($km['inline_keyboard'], max(0, count($km['inline_keyboard']) - 1), 0, [[['text' => '🏷 ' . ov_bv('config_prefix', 'پیشوند کانفیگ') . ' / ' . ov_bv('config_postfix', 'پسوند کانفیگ'), 'callback_data' => 'ovAgPfx']]]);
    return json_encode($km, JSON_UNESCAPED_UNICODE);
}

/* ------------------------------------------------------------------ cron: old disabled configs on the servers */

function ov_old_inactive_cron(array &$st)
{
    if (!ov_flag('delOldInactiveState') || time() - (int)($st['oldInactive'] ?? 0) < 86400) return;
    $st['oldInactive'] = time();
    $limitMs = (time() - (int)ov_cfg2('oldInactiveDays', 30) * 86400) * 1000;
    $n = 0;
    foreach (ov_q("SELECT id FROM server_config WHERE type <> 'marzban'") as $s) {
        $j = getJson((int)$s['id']);
        if (empty($j->success) || !is_array($j->obj)) continue;
        foreach ($j->obj as $row) {
            foreach ((array)($row->clientStats ?? []) as $cs) {
                if (!empty($cs->enable) || empty($cs->expiryTime) || $cs->expiryTime <= 0 || $cs->expiryTime > $limitMs) continue;
                $o = ov_q("SELECT * FROM orders_list WHERE server_id=? AND inbound_id=? AND remark=?", 'iis', (int)$s['id'], (int)$row->id, (string)$cs->email);
                if ($o && ov_delete_order($o[0])) $n++;
                if ($n >= 200) break 3;
            }
        }
    }
    if ($n) sendMessage("🧹 $n کانفیگ غیرفعال قدیمی از سرورها حذف شد.", null, null, $GLOBALS['admin']);
}
