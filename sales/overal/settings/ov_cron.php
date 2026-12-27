<?php
/**
 * SmileXray v14: every-minute jobs for the feature switches —
 * new-member report, text after purchase / after a test, test-ending notice, test survey.
 * Remembers where it stopped in data_dir/ov_cron.json, so nothing old is sent on the first run.
 */
include_once '../baseInfo.php';
include_once '../config.php';

// v51: SmileXray gateway payments matched by the bank SMS but not finished by the payment page
if (function_exists('ov_opay_cron_hits')) { try { ov_opay_cron_hits(); } catch (Throwable $e) { error_log('opay hits: ' . $e->getMessage()); } }

// v52: credit buying with invoices — issue on schedule, reminders, deadline
if (function_exists('pp_cron')) { try { pp_cron(); } catch (Throwable $e) { error_log('invoices: ' . $e->getMessage()); } }
if (function_exists('ov_air_cron')) { try { ov_air_cron(); } catch (Throwable $e) { error_log('ai receipt: ' . $e->getMessage()); } }   // v75
if (function_exists('app_reseller_cron')) { try { app_reseller_cron(); } catch (Throwable $e) { error_log('app resellers: ' . $e->getMessage()); } }   // v58

$stateFile = OVERAL_DATA . '/ov_cron.json';
$usageCache = [];
$st = json_decode((string)@file_get_contents($stateFile), true) ?: [];
$maxUser = (int)(ov_q("SELECT COALESCE(MAX(id),0) m FROM users")[0]['m'] ?? 0);
$maxOrder = (int)(ov_q("SELECT COALESCE(MAX(id),0) m FROM orders_list")[0]['m'] ?? 0);
if (!isset($st['user'])) { $st = ['user' => $maxUser, 'order' => $maxOrder, 'notice' => [], 'survey' => []]; file_put_contents($stateFile, json_encode($st)); exit; }

/* new members */
if ($maxUser > $st['user']) {
    if (ov_flag('newUserReport')) {
        foreach (ov_q("SELECT * FROM users WHERE id > ? ORDER BY id LIMIT 30", 'i', $st['user']) as $u) {
            $ref = $u['refered_by'] ? "\n👥 معرف: <code>" . (int)$u['refered_by'] . "</code>" : '';
            sendMessage("🆕 <b>عضو جدید</b>\n👤 <a href='tg://user?id={$u['userid']}'>" . htmlspecialchars((string)$u['name']) . "</a>"
                . ($u['username'] && trim($u['username']) !== 'ندارد' ? " @" . htmlspecialchars(trim($u['username'])) : '') . "\n🆔 <code>{$u['userid']}</code>$ref\n👥 کل کاربران: " . number_format($maxUser), null, 'HTML', $admin);
            $st['user'] = (int)$u['id'];
        }
    }
    $st['user'] = max($st['user'], $maxUser);
}

/* text after a purchase / after a test */
if ($maxOrder > $st['order']) {
    foreach (ov_q("SELECT * FROM orders_list WHERE id > ? ORDER BY id LIMIT 50", 'i', $st['order']) as $o) {
        $st['order'] = (int)$o['id'];
        if (preg_match('/-(sup|free)-\d+/', (string)$o['remark']) || !ctype_digit((string)$o['userid']) || (string)$o['userid'] === '0') continue;   // made by the bot itself
        $isTest = (int)$o['amount'] === 0;
        $u = ov_q("SELECT * FROM users WHERE userid=?", 's', (string)$o['userid']); $u = $u[0] ?? [];
        if ($isTest) ov_report_to('testReportChannel', str_replace(['FULLNAME', 'USERNAME', 'USERID'], [htmlspecialchars((string)($u['name'] ?? '')), htmlspecialchars(trim((string)($u['username'] ?? ''))), $o['userid']], ov_mv('free_trial_used', "📢 | کاربر زیر اکانت تست رو گرفت :\nآیدی عددی: <code>USERID</code>")));
        // referral percent
        $pp = (float)ov_cfg2('porsantPercent', 0);
        if (!$isTest && $pp > 0 && !empty($u['refered_by']) && (($botState['inviteState'] ?? 'on') === 'on')) {
            $first = (int)ov_count("SELECT COUNT(*) FROM orders_list WHERE userid=? AND amount>0 AND id<=?", 'si', (string)$o['userid'], (int)$o['id']) === 1;
            if (ov_cfg2('porsantFor', 'each') === 'each' || $first) {
                $amt = (int)floor((int)$o['amount'] * $pp / 100);
                if ($amt > 0) {
                    ov_q("UPDATE users SET wallet = wallet + ? WHERE userid=?", 'is', $amt, (string)$u['refered_by']);
                    $rm = ov_meta($u['refered_by']); $rm['porsant'] = (int)($rm['porsant'] ?? 0) + $amt; ov_meta_put($u['refered_by'], $rm);
                    sendMessage(str_replace('AMOUNT', number_format($amt), ov_mv('your_invited_user_bought', 'تبریک یکی از زیر مجموعه های شما خرید انجام داد شما مبلغ AMOUNT تومان جایزه دریافت کردید')), null, null, $u['refered_by']);
                }
            }
        }
        // links after the purchase
        if (!$isTest && $o['token'] && (ov_flag('sendLinkAfterBuy') || ov_flag('volumeWebState'))) {
            $lines = [];
            if (ov_flag('sendLinkAfterBuy')) $lines[] = "🔗 لینک ساب سرویس <b>" . htmlspecialchars($o['remark']) . "</b>:\n<code>" . ov_short($botUrl . 'settings/subLink.php?token=' . $o['token']) . "</code>";
            if (ov_flag('volumeWebState')) $lines[] = "📊 مصرف حجم و زمان باقی‌مانده را همیشه از این صفحه ببینید:\n" . $botUrl . 'settings/subLink.php?token=' . rawurlencode($o['token']) . '&view=1';
            sendMessage(implode("\n\n", $lines), null, 'HTML', $o['userid']);
        }
        $flag = $isTest ? 'autoTextTest' : 'autoTextBuy';
        $msg = trim((string)($botState[$isTest ? 'autoTextTestMsg' : 'autoTextBuyMsg'] ?? ''));
        if (ov_flag($flag) && $msg !== '') sendMessage($msg, null, 'HTML', $o['userid']);
        if (ov_flag('deviceAskState') && ($dk = ov_device_keys())) sendMessage(ov_mv('select_your_desired_device', 'دیوایس مورد نظر خود را انتخاب کنید'), $dk, null, $o['userid']);
    }
}

/* test accounts: "ending soon" notice and survey */
if (ov_flag('testNoticeState') || ov_flag('testSurveyState')) {
    $now = time();
    $tests = ov_q("SELECT * FROM orders_list WHERE amount = 0 AND CAST(date AS SIGNED) > ? ORDER BY id DESC LIMIT 300", 'i', $now - 14 * 86400);
    $mb = ov_flag_num('testNoticeMB'); $hours = ov_flag_num('testNoticeHours');
    $buy = json_encode(['inline_keyboard' => [[['text' => '🛒 خرید سرویس', 'callback_data' => 'buySubscription']]]]);
    $usageCache = [];
    foreach ($tests as $o) {
        $oid = (int)$o['id'];
        if (ov_flag('testNoticeState') && empty($st['notice'][$oid])) {
            $send = $hours > 0 && (int)$o['date'] + $hours * 3600 <= $now;
            if (!$send && $mb > 0) {
                $used = ov_order_used($o, $usageCache);
                $send = $used !== null && $used >= $mb * 1048576;
            }
            if ($send) {
                sendMessage("⏳ <b>اکانت تست شما رو به اتمام است</b>\nاز سرویس ما راضی بودید؟ همین حالا سرویس اصلی را بخرید و بدون قطعی ادامه دهید 👇", $buy, 'HTML', $o['userid']);
                $st['notice'][$oid] = $now;
            }
        }
        if (ov_flag('testSurveyState') && empty($st['survey'][$oid]) && (int)$o['expire_date'] > 0 && (int)$o['expire_date'] <= $now) {
            $k = []; for ($i = 5; $i >= 1; $i--) $k[] = ['text' => str_repeat('⭐️', $i), 'callback_data' => "ovSurvey{$oid}_$i"];
            sendMessage("📝 اکانت تست شما تمام شد.\nبه کیفیت سرویس از ۱ تا ۵ چه امتیازی می‌دهید؟", json_encode(['inline_keyboard' => array_chunk($k, 1)]), null, $o['userid']);
            $st['survey'][$oid] = $now;
        }
    }
    // keep the memory small
    foreach (['notice', 'survey'] as $k) if (count($st[$k]) > 1000) $st[$k] = array_slice($st[$k], -800, null, true);
}
/* auto-renew from the wallet */
if (ov_flag('autoRenewState')) {
    $now = time(); $before = (int)(ov_flag_num('autoRenewDays') * 86400);
    ov_schema();
    foreach (ov_q("SELECT userid, data FROM ov_user_meta WHERE data LIKE '%\"ar\"%'") as $mrow) {
        $meta = json_decode((string)$mrow['data'], true) ?: [];
        $ids = array_map('intval', $meta['ar'] ?? []);
        if (!$ids) continue;
        $changed = false;
        foreach ($ids as $oid) {
            $o = ov_q("SELECT * FROM orders_list WHERE id=? AND userid=? AND status=1", 'is', $oid, (string)$mrow['userid']);
            if (!$o) { $meta['ar'] = array_values(array_diff($meta['ar'], [$oid])); $changed = true; continue; }
            $o = $o[0];
            $exp = (int)$o['expire_date'];
            if ($exp - $now > $before || $exp < $now - 3 * 86400) continue;   // not yet, or ended long ago
            [$ok, $res] = ov_autorenew_order($o);
            if ($ok) {
                sendMessage("🔁 <b>تمدید خودکار انجام شد</b>\nسرویس <code>" . htmlspecialchars($o['remark']) . "</code> تمدید شد و " . number_format($res) . " تومان از کیف پول کم شد.", null, 'HTML', $o['userid']);
                sendMessage("🔁 تمدید خودکار\n👤 <code>{$o['userid']}</code> · " . htmlspecialchars($o['remark']) . " · " . number_format($res) . " تومان", null, 'HTML', $admin);
                unset($meta['arw'][$oid]); $changed = true;
            } elseif ($res === 'wallet' && (int)($meta['arw'][$oid] ?? 0) !== $exp) {
                sendMessage("⚠️ <b>تمدید خودکار انجام نشد</b>\nموجودی کیف پول برای تمدید سرویس <code>" . htmlspecialchars($o['remark']) . "</code> کافی نیست. کیف پول را شارژ کنید تا سرویس قطع نشود.", json_encode(['inline_keyboard' => [[['text' => '💳 شارژ کیف پول', 'callback_data' => 'increaseMyWallet']]]]), 'HTML', $o['userid']);
                $meta['arw'][$oid] = $exp; $changed = true;
            }
        }
        if ($changed) ov_meta_put($mrow['userid'], $meta);
    }
}

/* test account: «have you connected?» some minutes after it was given (test_account_not_used) */
if (ov_flag('testSurveyState')) {
    $after = (int)ov_cfg2('surveyMinutes', 10) * 60;
    $now = time();
    foreach (ov_q("SELECT * FROM orders_list WHERE amount = 0 AND CAST(date AS SIGNED) BETWEEN ? AND ? ORDER BY id DESC LIMIT 100", 'ii', $now - 86400, $now - $after) as $o) {
        if (!empty($st['conn'][$o['id']]) || preg_match('/-(sup|free)-\d+/', (string)$o['remark'])) continue;
        $st['conn'][$o['id']] = $now;
        $used = ov_order_used($o, $usageCache);
        $txt = $used === 0.0 || $used === null ? str_replace('MINUTE', (string)round(($now - (int)$o['date']) / 60), ov_mv('test_account_not_used', "MINUTE دقیقه از اکانت تستت میگذره")) : ov_mv('have_connected_to_config', 'از یک تا پنج ستاره چه امتیازی بهش میدی ؟');
        $kb = $used ? [] : [[['text' => ov_bv('have_connected', 'وصل شدم'), 'callback_data' => 'ovConnY' . $o['id']], ['text' => ov_bv('wont_connect', 'وصل نمیشه'), 'callback_data' => 'ovConnN' . $o['id']]]];
        if ($used) { for ($i = 5; $i >= 1; $i--) $kb[] = [['text' => str_repeat('⭐️', $i), 'callback_data' => "ovSurvey{$o['id']}_$i"]]; }
        sendMessage($txt, json_encode(['inline_keyboard' => $kb]), 'HTML', $o['userid']);
    }
    if (count($st['conn'] ?? []) > 1000) $st['conn'] = array_slice($st['conn'], -800, null, true);
}

/* end of a service: report channel + support config (تنظیمات اتمام اکانت) */
$ea = ov_json_setting('ENDACC');
$endCh = trim((string)ov_cfg2('endReportChannel', ''));
if (!empty($ea['on']) || $endCh !== '') {
    $now = time();
    foreach (ov_q("SELECT * FROM orders_list WHERE status = 1 AND amount > 0 AND expire_date BETWEEN ? AND ? ORDER BY id LIMIT 30", 'ii', $now - 3 * 86400, $now) as $o) {
        if (!empty($st['end'][$o['id']])) continue;
        $st['end'][$o['id']] = $now;
        if ($endCh !== '') sendMessage("⌛️ <b>اتمام سرویس</b>\n👤 <code>{$o['userid']}</code> · " . htmlspecialchars($o['remark']), null, 'HTML', $endCh);
        if (!empty($ea['on']) && !empty($ea['plan'])) {
            $c = ov_make_config((int)$ea['plan'], ((float)($ea['mb'] ?? 0.1)) / 1024, (int)(((float)($ea['days'] ?? 1)) * 86400), 'sup', $o['userid']);
            if ($c) sendMessage("🆘 <b>کانفیگ پشتیبان</b>\nسرویس <code>" . htmlspecialchars($o['remark']) . "</code> تمام شد. با این کانفیگ کوچک می‌توانید به تلگرام و ربات وصل شوید و سرویس را تمدید کنید:\n\n<code>" . htmlspecialchars($c['link']) . "</code>", json_encode(['inline_keyboard' => [[['text' => ov_bv('renew_config', '♻ تمدید سرویس'), 'callback_data' => 'renewAccount' . $o['id']]]]]), 'HTML', $o['userid']);
        }
    }
    if (count($st['end'] ?? []) > 2000) $st['end'] = array_slice($st['end'], -1500, null, true);
}

/* free config to a channel every N hours (تنظیمات اکانت خودکار) */
$aa = ov_json_setting('AUTOACC');
if (!empty($aa['on']) && !empty($aa['plan']) && !empty($aa['channel']) && (float)($aa['hours'] ?? 0) > 0 && (float)($aa['mb'] ?? 0) > 0) {
    if (time() - (int)($st['autoacc'] ?? 0) >= (float)$aa['hours'] * 3600) {
        $st['autoacc'] = time();
        $c = ov_make_config((int)$aa['plan'], (float)$aa['mb'] / 1024, (int)(max(1, (float)($aa['dur'] ?? 24)) * 3600), 'free', '0');
        if ($c) {
            $me = bot('getMe');
            $txt = str_replace(['VOLUME', 'DURATION', 'CONFIGLINK', 'SUBLINK'], [(string)($aa['mb'] + 0), (string)(($aa['dur'] ?? 24) + 0), htmlspecialchars($c['link']), htmlspecialchars($c['sub'])], ov_mv('auto_account_sending_message', "🤩 کانفیگ رایگان 🤩\n<code>CONFIGLINK</code>"));
            sendMessage($txt, json_encode(['inline_keyboard' => [[['text' => '🛒 خرید سرویس', 'url' => 'https://t.me/' . ($me->result->username ?? '')]]]]), 'HTML', $aa['channel']);
        } else sendMessage("⚠️ ساخت کانفیگ رایگان برای کانال انجام نشد؛ سرور یا پلن انتخاب‌شده را بررسی کنید.", null, null, $admin);
    }
}

/* agent debts and old disabled configs */
if (ov_flag('autoCreditState')) ov_debt_cron();
ov_old_inactive_cron($st);

/* backup to the backup channel once a day */
$bc = trim((string)ov_cfg2('backupChannel', ''));
if ($bc !== '' && time() - (int)($st['backup'] ?? 0) >= 86400) {
    $st['backup'] = time();
    try {
        require_once __DIR__ . '/../core/backup.php';
        [$bpath, $bname] = backup_bot_zip(OVERAL_TENANT_ID, ov_cfg2('backupKind', 'bot') === 'bot' ? 'bot' : 'full');
        ov_send_file($bc, $bpath, "🗂 بک آپ دیتابیس — " . jdate('Y/m/d H:i'), $bname);
        @unlink($bpath);
    } catch (Throwable $e) { sendMessage("⚠️ ارسال بک آپ به کانال انجام نشد: " . $e->getMessage(), null, null, $admin); }
}

/* v66: daily backup of the bot's own app to the owner */
if (function_exists('app_enabled') && app_enabled() && !empty(app_cfg()['bk_daily']) && time() - (int)($st['appbk'] ?? 0) >= 86400) {
    $st['appbk'] = time();
    try {
        require_once __DIR__ . '/../core/backup.php';
        [$apath, $aname] = backup_app_zip(OVERAL_TENANT_ID);
        ov_send_file($admin, $apath, "📱 بکاپ روزانه اپلیکیشن — " . jdate('Y/m/d H:i'), $aname);
        @unlink($apath);
    } catch (Throwable $e) {}
}

/* server health to the health channel every N hours */
$hc = trim((string)ov_cfg2('healthChannel', ''));
if ($hc !== '' && time() - (int)($st['health'] ?? 0) >= max(1, (int)ov_cfg2('healthHours', 1)) * 3600) {
    $st['health'] = time();
    $lines = [];
    foreach (ov_q("SELECT c.id, c.type, i.title, i.flag FROM server_config c LEFT JOIN server_info i ON i.id=c.id ORDER BY c.id") as $s) {
        $ok = $s['type'] === 'marzban' ? (bool)ov_marzban_system((int)$s['id']) : !empty(getJson((int)$s['id'])->success);
        $lines[] = ($ok ? '🟢 ' : '🔴 ') . trim($s['flag'] . ' ' . $s['title']);
    }
    if ($lines) sendMessage("🩺 <b>وضعیت سرورها</b>\n" . implode("\n", $lines) . "\n🕐 " . jdate('Y/m/d H:i'), null, 'HTML', $hc);
}

file_put_contents($stateFile, json_encode($st));

/** Bytes used by a config (x-ui), null when unknown. */
function ov_order_used($o, &$cache)
{
    $sid = (int)$o['server_id'];
    if (!array_key_exists($sid, $cache)) { $j = getJson($sid); $cache[$sid] = !empty($j->success) && is_array($j->obj) ? $j->obj : null; }
    if (!$cache[$sid]) return null;
    foreach ($cache[$sid] as $row) {
        $clients = json_decode($row->settings)->clients ?? [];
        if ((int)$o['inbound_id'] === 0) {
            $c = $clients[0] ?? null;
            if ($c && (($c->id ?? null) == $o['uuid'] || ($c->password ?? null) == $o['uuid'])) return (float)$row->up + (float)$row->down;
        } elseif ($row->id == $o['inbound_id']) {
            foreach ($clients as $c) {
                if (($c->id ?? null) != $o['uuid'] && ($c->password ?? null) != $o['uuid']) continue;
                foreach ($row->clientStats ?? [] as $cs) if (($cs->email ?? '') === ($c->email ?? '')) return (float)$cs->up + (float)$cs->down;
            }
        }
    }
    return null;
}
