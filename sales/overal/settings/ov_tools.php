<?php
/**
 * Overal: extra management tools inside the bot (v13).
 *  - admin tools: channel post, top lists, reset all tests, orphan configs, server stats, export, agents draw
 *  - per-user controls: daily purchase limit, card-to-card visibility, phone verification, all configs on/off, admin
 *  - per-admin permissions, Telegram proxy, expiry warnings, connection guide (devices), QR background
 *  - Telegram Stars for wallet top-ups
 * Callbacks start with "ovt" (tools), "ovu" (user controls), "ovg" (guide, for everyone).
 */

/* ------------------------------------------------------------------ small helpers */

function ov_q($sql, $types = '', ...$args)
{
    global $connection;
    $st = $connection->prepare($sql);
    if (!$st) return [];
    if ($types !== '') $st->bind_param($types, ...$args);
    $st->execute();
    $r = $st->get_result();
    $out = $r ? $r->fetch_all(MYSQLI_ASSOC) : $st->affected_rows;
    $st->close();
    return $out;
}
function ov_setting($type, $default = null)
{
    $r = ov_q("SELECT `value` FROM `setting` WHERE `type` = ? LIMIT 1", 's', $type);
    return is_array($r) && $r ? $r[0]['value'] : $default;
}
function ov_setting_put($type, $value)
{
    $r = ov_q("SELECT COUNT(*) c FROM `setting` WHERE `type` = ?", 's', $type);
    if (($r[0]['c'] ?? 0) > 0) ov_q("UPDATE `setting` SET `value` = ? WHERE `type` = ?", 'ss', $value, $type);
    else ov_q("INSERT INTO `setting` (`type`, `value`) VALUES (?, ?)", 'ss', $type, $value);
}
function ov_json_setting($type) { return json_decode((string)ov_setting($type, '{}'), true) ?: []; }
function ov_kb(array $rows) { return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE); }
function ov_en_num($s) { return strtr(trim((string)$s), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٬'=>'',','=>'']); }
/** A purchase / renewal could not finish: say so in the chat (a toast is easy to miss) and keep it in the error log. */
function ov_buy_fail($msg)
{
    global $from_id;
    error_log('buy failed [' . $from_id . ']: ' . strip_tags((string)$msg));
    alert($msg, true);
    sendMessage($msg, null, 'HTML');
}
/** A wallet payment that could not finish goes back to «pending», so the user can press the button again. */
function ov_pay_unmark($hash)
{
    if ($hash === null || $hash === '') return;
    ov_q("UPDATE pays SET state='pending' WHERE hash_id=? AND state='paid_with_wallet'", 's', (string)$hash);
}
function ov_is_admin() { global $from_id, $admin, $userInfo; return $from_id == $admin || !empty($userInfo['isAdmin']); }
function ov_show($t, $k)
{
    global $message_id, $data;
    if (isset($data) && $data !== null && $data !== '') {
        $r = editText($message_id, $t, $k, 'HTML');
        if (!empty($r->ok) || strpos((string)($r->description ?? ''), 'not modified') !== false) return;
    }
    sendMessage($t, $k, 'HTML');
}
function ov_back($cb) { global $buttonValues; return [['text' => $buttonValues['back_button'], 'callback_data' => $cb]]; }

/** Send a file (CSV, …) with multipart upload. */
function ov_send_file($chat, $path, $caption = '', $name = null)
{
    global $botToken;
    $ch = curl_init(OVERAL_TG . "/bot{$botToken}/sendDocument");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_POSTFIELDS => ['chat_id' => $chat, 'caption' => $caption, 'parse_mode' => 'HTML', 'document' => new CURLFile($path, 'text/csv', $name ?: basename($path))]]);
    if ($p = ov_tg_proxy()) curl_setopt($ch, CURLOPT_PROXY, $p);
    sxTelegramCurl($ch);
    $r = json_decode((string)curl_exec($ch));
    curl_close($ch);
    return $r;
}

/* ------------------------------------------------------------------ settings used by other parts of the bot */

/** Proxy for the bot's calls to Telegram ("socks5://user:pass@host:port" or "http://host:port"), or ''. */
function ov_tg_proxy()
{
    global $botState;
    if(function_exists('sxTransport') && is_file(sxTransportFile()))return sxTransport()['proxy'];
    $p = trim((string)($botState['tgProxy'] ?? ''));
    return preg_match('~^(socks5h?|socks4|https?)://[^\s]+:\d+$~i', $p) ? $p : '';
}
/** Expiry warnings: days and GB left that trigger the warning, and days after which an ended service is removed (0 = never). */
function ov_exp_cfg($k)
{
    if ($k === 'deleteDays' && function_exists('ov_flag') && !ov_flag('autoDeleteState')) return 0;   // «حذف خودکار کانفیگ» off
    global $botState;
    $d = ['warnDays' => 1, 'warnGB' => 1, 'deleteDays' => 2, 'warnOwner' => 0];
    $v = $botState['exp_' . $k] ?? $d[$k];
    return is_numeric($v) ? (float)$v : $d[$k];
}
/** Per-user flags (daily purchase limit, card-to-card hidden). */
function ov_user_flags($uid)
{
    $all = ov_json_setting('USER_FLAGS');
    return $all[(string)$uid] ?? [];
}
function ov_user_flags_put($uid, array $f)
{
    $all = ov_json_setting('USER_FLAGS');
    $f = array_filter($f, function ($v) { return !empty($v); });
    if ($f) $all[(string)$uid] = $f; else unset($all[(string)$uid]);
    ov_setting_put('USER_FLAGS', json_encode($all));
}
/** Card-to-card button allowed for the current user? */
function ov_card_ok()
{
    global $botState, $from_id;
    return ($botState['cartToCartState'] ?? '') === 'on' && empty(ov_user_flags($from_id)['card_off']);
}
/** Daily purchase limit reached? Returns the limit when reached, else 0. */
function ov_daily_limit_hit($uid)
{
    $lim = (int)(ov_user_flags($uid)['limit'] ?? 0);
    if ($lim <= 0) return 0;
    $tz = 12600;
    $day0 = (int)(floor((time() + $tz) / 86400) * 86400 - $tz);
    $n = ov_q("SELECT COUNT(*) c FROM `orders_list` WHERE `userid` = ? AND CAST(`date` AS SIGNED) >= ?", 'si', $uid, $day0);
    return ($n[0]['c'] ?? 0) >= $lim ? $lim : 0;
}

/* ------------------------------------------------------------------ admin permissions */

const OV_PERMS = [
    'users'   => '👥 کاربران',
    'sell'    => '🛒 فروش و سرویس‌ها',
    'msg'     => '📣 پیام‌ها و تیکت‌ها',
    'agents'  => '🤝 نمایندگان',
    'tools'   => '🧰 ابزارها',
    'reports' => '📊 آمار و درآمد',
    'cfg'     => '⚙️ تنظیمات',
];
function ov_perm_ok($group, $uid = null)
{
    global $from_id, $admin;
    $uid = $uid ?? $from_id;
    if ($uid == $admin) return true;
    $p = ov_json_setting('ADMIN_PERMS');
    if (!isset($p[(string)$uid])) return true;          // no limits set = full access (as before)
    return in_array($group, (array)$p[(string)$uid], true);
}
function ov_perms_view($uid)
{
    $p = ov_json_setting('ADMIN_PERMS');
    $has = $p[(string)$uid] ?? array_keys(OV_PERMS);
    $rows = [];
    foreach (OV_PERMS as $k => $label) $rows[] = [['text' => (in_array($k, $has, true) ? '✅ ' : '⬜️ ') . $label, 'callback_data' => "ovtPerm{$uid}_$k"]];
    $rows[] = [['text' => '✅ همه', 'callback_data' => "ovtPerm{$uid}_all"], ['text' => '⬜️ هیچ‌کدام', 'callback_data' => "ovtPerm{$uid}_none"]];
    $rows[] = [['text' => '🔙 برگشت', 'callback_data' => 'admView' . $uid]];
    return ["🔐 <b>دسترسی‌های این ادمین</b>\n" . OV_LINE . "\nروی هر بخش بزنید تا دسترسی آن باز یا بسته شود. تغییرات فوراً اعمال می‌شود.\nلیست ادمین‌ها و پنل وب همیشه فقط برای مالک است.", ov_kb($rows)];
}

/* ------------------------------------------------------------------ screens */

function ov_tops_view($kind = '')
{
    $titles = ['buy' => '💰 بیشترین مبلغ خرید', 'active' => '📦 بیشترین سرویس فعال', 'charge' => '➕ بیشترین مبلغ شارژ', 'wallet' => '👛 بیشترین موجودی کیف پول'];
    if (!isset($titles[$kind])) {
        $rows = [];
        foreach ($titles as $k => $t) $rows[] = [['text' => $t, 'callback_data' => 'ovtTop_' . $k]];
        $rows[] = ov_back('managePanel');
        return ["📊 <b>برترین‌ها</b>\n" . OV_LINE . "\nیکی از لیست‌ها را انتخاب کنید:", ov_kb($rows)];
    }
    $now = time();
    switch ($kind) {
        case 'buy': $r = ov_q("SELECT o.userid uid, MAX(u.name) name, SUM(o.amount) v FROM orders_list o LEFT JOIN users u ON u.userid=o.userid GROUP BY o.userid ORDER BY v DESC LIMIT 10"); break;
        case 'active': $r = ov_q("SELECT o.userid uid, MAX(u.name) name, COUNT(*) v FROM orders_list o LEFT JOIN users u ON u.userid=o.userid WHERE o.status=1 AND o.expire_date > ? GROUP BY o.userid ORDER BY v DESC LIMIT 10", 'i', $now); break;
        case 'charge': $r = ov_q("SELECT p.user_id uid, MAX(u.name) name, SUM(p.price) v FROM pays p LEFT JOIN users u ON u.userid=p.user_id WHERE p.type='INCREASE_WALLET' AND p.state IN ('approved','paid') GROUP BY p.user_id ORDER BY v DESC LIMIT 10"); break;
        default: $r = ov_q("SELECT userid uid, name, wallet v FROM users WHERE wallet > 0 ORDER BY wallet DESC LIMIT 10");
    }
    $medal = ['🥇', '🥈', '🥉'];
    $t = "<b>{$titles[$kind]}</b>\n" . OV_LINE . "\n";
    if (!$r) $t .= "هنوز داده‌ای نیست.";
    foreach ((array)$r as $i => $x) {
        $v = $kind === 'active' ? number_format($x['v']) . ' سرویس' : number_format($x['v']) . ' تومان';
        $t .= ($medal[$i] ?? ($i + 1) . '.') . ' ' . htmlspecialchars((string)($x['name'] ?: 'بدون نام')) . " — <b>$v</b>\n     🆔 <code>{$x['uid']}</code>\n";
    }
    return [$t, ov_kb([ov_back('ovtTop')])];
}

/** Inbound/client counts per server. */
function ov_server_stats()
{
    $srv = ov_q("SELECT c.id, c.type, i.title, i.flag FROM server_config c LEFT JOIN server_info i ON i.id=c.id ORDER BY c.id");
    $t = "🖥 <b>آمار سرورها</b>\n" . OV_LINE . "\n";
    $nowMs = time() * 1000;
    foreach ($srv as $s) {
        $name = trim(($s['flag'] ?? '') . ' ' . ($s['title'] ?: '#' . $s['id']));
        if ($s['type'] === 'marzban') {
            $sys = ov_marzban_system((int)$s['id']);
            $mzName = ov_is_pg((int)$s['id']) ? 'پاسارگاد' : 'مرزبان';
            if (!$sys) { $t .= "\n<b>$name</b> ($mzName)\n   ⚠️ در دسترس نیست\n"; continue; }
            $t .= "\n<b>$name</b> ($mzName)\n   👥 کاربران: " . number_format($sys['total_user'] ?? 0) . " · 🟢 فعال: " . number_format($sys['users_active'] ?? $sys['active_users'] ?? 0)
                . (isset($sys['online_users']) ? " · 📶 آنلاین: " . number_format($sys['online_users']) : '') . "\n";
            continue;
        }
        $j = getJson((int)$s['id']);
        if (empty($j->success) || !is_array($j->obj)) { $t .= "\n<b>$name</b>\n   ⚠️ در دسترس نیست\n"; continue; }
        $inb = count($j->obj); $cl = 0; $off = 0; $exp = 0;
        foreach ($j->obj as $row) {
            $stats = $row->clientStats ?? [];
            if ($stats) foreach ($stats as $c) { $cl++; if (empty($c->enable)) $off++; if (!empty($c->expiryTime) && $c->expiryTime > 0 && $c->expiryTime < $nowMs) $exp++; }
            else { $cl++; if (empty($row->enable)) $off++; if (!empty($row->expiryTime) && $row->expiryTime > 0 && $row->expiryTime < $nowMs) $exp++; }
        }
        $online = '—';
        [$code, $b] = xui_call((int)$s['id'], 'POST', !empty(xui_state((int)$s['id'])['v3']) ? '/panel/api/clients/onlines' : '/panel/api/inbounds/onlines');
        $oj = json_decode((string)$b, true);
        if (!empty($oj['success'])) $online = number_format(count((array)($oj['obj'] ?? [])));
        $t .= "\n<b>$name</b>\n   🔌 اینباندها: " . number_format($inb) . " · 👥 کلاینت‌ها: " . number_format($cl)
            . "\n   ⛔️ غیرفعال: " . number_format($off) . " · ⌛️ منقضی: " . number_format($exp) . " · 📶 آنلاین: $online\n";
    }
    if (!$srv) $t .= "سروری اضافه نشده است.";
    return [$t . OV_LINE . "\n🕐 " . jdate('H:i:s'), ov_kb([[['text' => '🔄 بروزرسانی', 'callback_data' => 'ovtSrv']], ov_back('managePanel')])];
}
function ov_marzban_system($sid)
{
    $cfg = ov_q("SELECT panel_url FROM server_config WHERE id=?", 'i', $sid);
    if (!$cfg) return null;
    $tok = getMarzbanToken($sid);
    if (empty($tok->access_token)) return null;
    $ch = curl_init(rtrim($cfg[0]['panel_url'], '/') . '/api/system');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $tok->access_token]]);
    $r = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    return is_array($r) ? $r : null;
}

/** Orders whose config no longer exists on its (reachable) x-ui server. */
function ov_find_orphans()
{
    $orders = ov_q("SELECT id, server_id, inbound_id, uuid, remark FROM orders_list");
    $byServer = [];
    foreach ($orders as $o) $byServer[(int)$o['server_id']][] = $o;
    $orphans = []; $skipped = [];
    foreach ($byServer as $sid => $list) {
        $cfg = ov_q("SELECT type FROM server_config WHERE id=?", 'i', $sid);
        if (!$cfg) { foreach ($list as $o) $orphans[] = (int)$o['id']; continue; }   // server was deleted
        if ($cfg[0]['type'] === 'marzban') { $skipped[] = $sid; continue; }
        $j = getJson($sid);
        if (empty($j->success) || !is_array($j->obj)) { $skipped[] = $sid; continue; }
        $keys = [];
        foreach ($j->obj as $row) {
            foreach ((json_decode($row->settings)->clients ?? []) as $c) {
                if (!empty($c->id)) $keys[$c->id] = 1;
                if (!empty($c->password)) $keys[$c->password] = 1;
                if (!empty($c->email)) $keys['e:' . $c->email] = 1;
            }
        }
        foreach ($list as $o) if (!isset($keys[(string)$o['uuid']]) && !isset($keys['e:' . $o['remark']])) $orphans[] = (int)$o['id'];
    }
    return [$orphans, $skipped];
}

/** Is a config enabled on its panel? null = unknown. */
function ov_config_enabled($o)
{
    static $lists = [];
    $sid = (int)$o['server_id'];
    $cfg = ov_q("SELECT type FROM server_config WHERE id=?", 'i', $sid);
    if (!$cfg) return null;
    if ($cfg[0]['type'] === 'marzban') { $u = getMarzbanUser($sid, $o['remark']); return isset($u->status) ? $u->status === 'active' : null; }
    if (!isset($lists[$sid])) { $j = getJson($sid); $lists[$sid] = !empty($j->success) && is_array($j->obj) ? $j->obj : []; }
    foreach ($lists[$sid] as $row) {
        $clients = json_decode($row->settings)->clients ?? [];
        if ((int)$o['inbound_id'] === 0) {
            $c = $clients[0] ?? null;
            if ($c && (($c->id ?? null) == $o['uuid'] || ($c->password ?? null) == $o['uuid'])) return (bool)$row->enable;
        } elseif ($row->id == $o['inbound_id']) {
            foreach ($clients as $c) if (($c->id ?? null) == $o['uuid'] || ($c->password ?? null) == $o['uuid']) return !isset($c->enable) || (bool)$c->enable;
        }
    }
    return null;
}
/** Turn all of a user's configs on or off. Returns [changed, failed]. */
function ov_user_configs_set($uid, $on)
{
    $done = 0; $fail = 0;
    foreach (ov_q("SELECT * FROM orders_list WHERE userid=?", 's', $uid) as $o) {
        $cur = ov_config_enabled($o);
        if ($cur === null) { $fail++; continue; }
        if ($cur === (bool)$on) continue;
        $cfg = ov_q("SELECT type FROM server_config WHERE id=?", 'i', $o['server_id']);
        if ((int)$o['inbound_id'] === 0) $r = ($cfg[0]['type'] ?? '') === 'marzban' ? changeMarzbanState($o['server_id'], $o['remark']) : changeInboundState($o['server_id'], $o['uuid']);
        else $r = changeClientState($o['server_id'], $o['inbound_id'], $o['uuid']);
        if (!empty($r->success)) $done++; else $fail++;
    }
    return [$done, $fail];
}

function ov_post_preview()
{
    global $userInfo;
    $p = json_decode((string)$userInfo['temp'], true) ?: [];
    return $p;
}
function ov_post_keys($p, $channel)
{
    $kb = $p['rows'] ?? [];
    if (!empty($p['btn_text']) && !empty($p['btn_url'])) $kb[] = [['text' => $p['btn_text'], 'url' => $p['btn_url']]];
    return $kb;
}
function ov_post_send($p, $chat)
{
    $kb = ov_post_keys($p, $chat);
    $extra = $kb ? ['reply_markup' => ov_kb($kb)] : [];
    if (!empty($p['photo'])) return bot('sendPhoto', ['chat_id' => $chat, 'photo' => $p['photo'], 'caption' => $p['text'] ?? '', 'parse_mode' => 'HTML'] + $extra);
    return bot('sendMessage', ['chat_id' => $chat, 'text' => $p['text'] ?? '', 'parse_mode' => 'HTML', 'disable_web_page_preview' => true] + $extra);
}

function ov_proxy_view()
{
    global $botState;
    $p = ov_tg_proxy();
    $t = "🔌 <b>پروکسی اتصال ربات به تلگرام</b>\n" . OV_LINE . "\n"
       . "اگر سرور ربات به تلگرام دسترسی مستقیم ندارد (مثلاً سرور ایران)، ربات پیام‌هایش را از این پروکسی می‌فرستد.\n\n"
       . "وضعیت: " . ($p ? "🟢 روشن\n<code>" . htmlspecialchars(preg_replace('~//[^@/]*@~', '//***@', $p)) . "</code>" : "⚪️ خاموش (اتصال مستقیم)");
    $rows = [[['text' => '✏️ تنظیم پروکسی', 'callback_data' => 'ovtProxySet']]];
    if ($p) $rows[] = [['text' => '🗑 حذف پروکسی', 'callback_data' => 'ovtProxyDel']];
    $rows[] = ov_back('admG_cfg');
    return [$t, ov_kb($rows)];
}
function ov_expiry_view()
{
    $d = ov_exp_cfg('warnDays'); $g = ov_exp_cfg('warnGB'); $x = ov_exp_cfg('deleteDays');
    $t = "⏳ <b>تنظیمات اتمام سرویس</b>\n" . OV_LINE . "\n"
       . "🔔 هشدار وقتی کمتر از <b>" . $d . " روز</b> یا <b>" . $g . " گیگ</b> از سرویس مانده باشد.\n"
       . "🗑 سرویس تمام‌شده " . ($x > 0 ? "<b>" . $x . " روز</b> بعد از اتمام حذف می‌شود." : "<b>هیچ‌وقت</b> خودکار حذف نمی‌شود.") . "\n" . OV_LINE . "\nبا دکمه‌ها کم و زیاد کنید:";
    $row = function ($label, $k, $v, $step, $unit) {
        return [['text' => '➖', 'callback_data' => "ovtExp_{$k}_-$step"], ['text' => "$label: $v $unit", 'callback_data' => 'overalch'], ['text' => '➕', 'callback_data' => "ovtExp_{$k}_$step"]];
    };
    return [$t, ov_kb([$row('هشدار روز', 'warnDays', $d, 1, 'روز'), $row('هشدار حجم', 'warnGB', $g, 0.5, 'گیگ'), $row('حذف بعد از', 'deleteDays', $x, 1, 'روز'), ov_back('admG_cfg')])];
}
function ov_guide_admin_view()
{
    $g = ov_json_setting('CONNECT_GUIDE');
    $rows = [];
    foreach (array_values($g) as $i => $d) $rows[] = [['text' => '📱 ' . $d['name'], 'callback_data' => 'ovtGv' . $i], ['text' => '🗑', 'callback_data' => 'ovtGdel' . $i]];
    $rows[] = [['text' => '➕ افزودن دیوایس', 'callback_data' => 'ovtGadd']];
    $rows[] = ov_back('admG_cfg');
    $t = "📱 <b>آموزش اتصال و دیوایس‌ها</b>\n" . OV_LINE . "\nکاربر با دکمه «آموزش و نرم‌افزارها» اول دستگاه خود را انتخاب می‌کند و متن آموزش و لینک دانلود همان دستگاه را می‌بیند.\n\n"
       . ($g ? count($g) . " دیوایس تعریف شده." : "هنوز دیوایسی تعریف نشده (فقط لیست نرم‌افزارها نمایش داده می‌شود).");
    return [$t, ov_kb($rows)];
}
function ov_guide_user_view()
{
    global $buttonValues;
    $g = array_values(ov_json_setting('CONNECT_GUIDE'));
    $rows = []; $pair = [];
    foreach ($g as $i => $d) { if (!empty($d['off'])) continue; $pair[] = ['text' => '📱 ' . $d['name'], 'callback_data' => 'ovgDev' . $i]; if (count($pair) === 2) { $rows[] = $pair; $pair = []; } }
    if ($pair) $rows[] = $pair;
    $pair = [];
    foreach (ov_q("SELECT title, link FROM needed_sofwares WHERE status=1 ORDER BY id") as $s) { $pair[] = ['text' => '⬇️ ' . $s['title'], 'url' => $s['link']]; if (count($pair) === 2) { $rows[] = $pair; $pair = []; } }
    if ($pair) $rows[] = $pair;
    $rows[] = [['text' => $buttonValues['back_to_main'], 'callback_data' => 'mainMenu']];
    $t = "📲 <b>آموزش اتصال و نرم‌افزارها</b>\n" . OV_LINE . "\n" . ($g ? "دستگاه خود را انتخاب کنید تا آموزش قدم‌به‌قدم اتصال را ببینید 👇" : "برنامه مناسب دستگاه خود را از دکمه‌های زیر دانلود کنید 👇");
    return [$t, ov_kb($rows)];
}
function ov_qr_view()
{
    $own = OVERAL_DATA . '/qr_bg.jpg';
    $t = "🖼 <b>پس‌زمینه QR کد</b>\n" . OV_LINE . "\nQR کانفیگ‌ها وسط این عکس چاپ می‌شود.\nوضعیت: " . (is_file($own) ? "🟢 عکس اختصاصی شما" : "⚪️ پیش‌فرض") . "\n\nبرای تغییر، «ارسال عکس جدید» را بزنید و یک عکس مربعی بفرستید.";
    $rows = [[['text' => '📤 ارسال عکس جدید', 'callback_data' => 'ovtQrSet']]];
    if (is_file($own)) $rows[] = [['text' => '♻️ برگرداندن پیش‌فرض', 'callback_data' => 'ovtQrDel']];
    $rows[] = ov_back('admG_cfg');
    return [$t, ov_kb($rows)];
}
function ov_stars_view()
{
    global $botState;
    $on = ($botState['starsState'] ?? '') === 'on';
    $rate = (int)($botState['starsRate'] ?? 0);
    $t = "⭐️ <b>پرداخت با استارز تلگرام</b>\n" . OV_LINE . "\nکاربر کیف پول خود را با استارز تلگرام شارژ می‌کند؛ بدون درگاه و API جدا.\n\n"
       . "وضعیت: " . ($on ? '🟢 روشن' : '⚪️ خاموش') . "\n💱 ارزش هر استار: " . ($rate > 0 ? number_format($rate) . ' تومان' : '⚠️ تنظیم نشده') . "\n\n"
       . "استارزهای دریافتی در حساب ربات شما در تلگرام جمع می‌شود (BotFather ← Balance).";
    return [$t, ov_kb([[['text' => ($on ? '🟢 روشن' : '⚪️ خاموش'), 'callback_data' => 'ovtStarsT'], ['text' => '💱 تغییر ارزش استار', 'callback_data' => 'ovtStarsR']], ov_back('gateWays_Channels')])];
}

/* ------------------------------------------------------------------ early: Telegram Stars payments (before anything else) */

function ov_tools_early()
{
    global $update, $botState;
    if (isset($update->pre_checkout_query)) {
        $q = $update->pre_checkout_query;
        $ok = false; $err = 'این پرداخت دیگر معتبر نیست؛ دوباره از ربات شروع کنید.';
        if (preg_match('/^ovw_(\w+)$/', (string)$q->invoice_payload, $m)) {
            $p = ov_q("SELECT * FROM pays WHERE hash_id=? AND state='pending' AND user_id=?", 'ss', $m[1], (string)$q->from->id);
            $rate = (int)($botState['starsRate'] ?? 0);
            if ($p && $rate > 0 && (int)$q->total_amount === (int)ceil($p[0]['price'] / $rate)) $ok = true;
        }
        bot('answerPreCheckoutQuery', ['pre_checkout_query_id' => $q->id, 'ok' => $ok ? 'true' : 'false'] + ($ok ? [] : ['error_message' => $err]));
        exit;
    }
    if (isset($update->message->successful_payment)) {
        $sp = $update->message->successful_payment;
        $uid = (string)$update->message->from->id;
        if (preg_match('/^ovw_(\w+)$/', (string)$sp->invoice_payload, $m)) {
            $p = ov_q("SELECT * FROM pays WHERE hash_id=? AND state='pending' AND user_id=?", 'ss', $m[1], $uid);
            if ($p) {
                $price = (int)$p[0]['price'];
                ov_q("UPDATE pays SET state='paid', payid=? WHERE id=?", 'si', (string)$sp->telegram_payment_charge_id, $p[0]['id']);
                ov_q("UPDATE users SET wallet = wallet + ? WHERE userid=?", 'is', $price, $uid);
                $w = ov_q("SELECT wallet FROM users WHERE userid=?", 's', $uid);
                sendMessage("✅ <b>کیف پول شما شارژ شد</b>\n➕ " . number_format($price) . " تومان\n👛 موجودی: " . number_format($w[0]['wallet'] ?? 0) . " تومان", null, 'HTML', $uid);
                global $admin;
                sendMessage("⭐️ شارژ کیف پول با استارز\n👤 <code>$uid</code>\n💰 " . number_format($price) . " تومان (" . (int)$sp->total_amount . " استار)", null, 'HTML', $admin);
            }
        }
        exit;
    }
}

/* ------------------------------------------------------------------ main handler */

function ov_tools_handle()
{
    global $from_id, $admin, $userInfo, $message_id, $update, $botState, $buttonValues, $mainValues, $cancelKey, $removeKeyboard, $connection;
    $text = isset($update->callback_query) ? null : ($GLOBALS['text'] ?? null);   // a button press is not a typed answer
    $data = (string)($GLOBALS['data'] ?? '');   // local copy: never create the global (bot.php checks isset($data))
    $step = (string)($userInfo['step'] ?? '');
    $cancel = isset($text) && $text === ($buttonValues['cancel'] ?? '');

    ov_features_handle();   // settings/ov_features.php (switches and the features behind them)
    $data = (string)($GLOBALS['data'] ?? $data);

    /* ---- for everyone: connection guide ---- */
    if ($data === 'reciveApplications') { [$t, $k] = ov_guide_user_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovgDev(\d+)$/', $data, $m)) {
        $g = array_values(ov_json_setting('CONNECT_GUIDE'));
        $d = $g[(int)$m[1]] ?? null;
        if (!$d) { alert('این آموزش حذف شده است'); exit; }
        $rows = [];
        if (!empty($d['link'])) $rows[] = [['text' => '⬇️ ' . ($d['link_title'] ?: 'دانلود برنامه'), 'url' => $d['link']]];
        $rows[] = [['text' => '🔙 برگشت', 'callback_data' => 'reciveApplications']];
        ov_show("📱 <b>" . htmlspecialchars($d['name']) . "</b>\n" . OV_LINE . "\n" . ($d['text'] !== '' ? $d['text'] : 'آموزشی ثبت نشده.'), ov_kb($rows));
        exit;
    }
    /* ---- Telegram Stars: pay a pending wallet top-up ---- */
    if (preg_match('/^payWithStars(\w+)$/', $data, $m)) {
        $rate = (int)($botState['starsRate'] ?? 0);
        $p = ov_q("SELECT * FROM pays WHERE hash_id=? AND state='pending' AND user_id=?", 'ss', $m[1], (string)$from_id);
        if (($botState['starsState'] ?? '') !== 'on' || $rate <= 0 || !$p) { alert('این روش پرداخت در دسترس نیست'); exit; }
        $stars = (int)ceil($p[0]['price'] / $rate);
        $r = bot('sendInvoice', ['chat_id' => $from_id, 'title' => 'شارژ کیف پول', 'description' => 'شارژ ' . number_format($p[0]['price']) . ' تومان کیف پول', 'payload' => 'ovw_' . $m[1],
            'currency' => 'XTR', 'prices' => json_encode([['label' => 'شارژ کیف پول', 'amount' => $stars]])]);
        if (empty($r->ok)) alert('ساخت صورتحساب ممکن نشد'); else alert("⭐️ $stars استار");
        exit;
    }

    if (!ov_is_admin()) return;

    /* ---- permission gate for the groups ---- */
    if ($data !== '' && function_exists('ov_perm_of_callback') && ($p = ov_perm_of_callback($data)) !== null && !ov_perm2($p)) { alert('⛔️ به این بخش دسترسی ندارید'); exit; }

    /* ---- tools group ---- */
    if ($data === 'ovtTop' || preg_match('/^ovtTop_(\w+)$/', $data, $m)) { [$t, $k] = ov_tops_view($m[1] ?? ''); ov_show($t, $k); exit; }
    if ($data === 'ovtSrv') { alert('⏳ در حال دریافت از سرورها…'); [$t, $k] = ov_server_stats(); ov_show($t, $k); exit; }
    if ($data === 'ovtResetAsk') {
        $n = ov_q("SELECT COUNT(*) c FROM users WHERE freetrial IS NOT NULL AND freetrial <> ''")[0]['c'] ?? 0;
        ov_show("♻️ <b>ریست اکانت تست</b>\n" . OV_LINE . "\n" . number_format($n) . " کاربر قبلاً اکانت تست گرفته‌اند.\nبعد از ریست، همه می‌توانند دوباره تست رایگان بگیرند. ادامه می‌دهید؟",
            ov_kb([[['text' => '✅ بله، ریست شود', 'callback_data' => 'ovtResetDo'], ['text' => '✖️ انصراف', 'callback_data' => 'managePanel']]]));
        exit;
    }
    if ($data === 'ovtResetDo') {
        $n = ov_q("UPDATE users SET freetrial = NULL WHERE freetrial IS NOT NULL");
        alert('✅ انجام شد');
        ov_show("✅ اکانت تست " . number_format((int)$n) . " کاربر ریست شد.", ov_kb([ov_back('managePanel')]));
        exit;
    }
    if ($data === 'ovtOrphan') {
        alert('⏳ در حال بررسی سرورها…');
        [$ids, $skip] = ov_find_orphans();
        @file_put_contents(OVERAL_DATA . '/orphans.json', json_encode($ids));
        $t = "🧹 <b>کانفیگ‌های یتیم</b>\n" . OV_LINE . "\nسفارش‌هایی که در ربات ثبت‌اند ولی کانفیگ آن‌ها روی سرور پیدا نشد (حذف شده یا سرورشان پاک شده).\n\n"
           . "🔎 پیدا شده: <b>" . number_format(count($ids)) . "</b>"
           . ($skip ? "\n⚠️ " . count($skip) . " سرور بررسی نشد (مرزبان یا در دسترس نبود)." : '');
        $rows = $ids ? [[['text' => '🗑 حذف ' . count($ids) . ' سفارش از ربات', 'callback_data' => 'ovtOrphanDo']]] : [];
        $rows[] = ov_back('managePanel');
        ov_show($t, ov_kb($rows));
        exit;
    }
    if ($data === 'ovtOrphanDo') {
        $ids = json_decode((string)@file_get_contents(OVERAL_DATA . '/orphans.json'), true) ?: [];
        $n = 0;
        foreach ($ids as $id) $n += (int)ov_q("DELETE FROM orders_list WHERE id=?", 'i', (int)$id);
        @unlink(OVERAL_DATA . '/orphans.json');
        alert('✅ پاک شد');
        ov_show("✅ " . number_format($n) . " سفارش یتیم از ربات حذف شد.", ov_kb([ov_back('managePanel')]));
        exit;
    }
    if (preg_match('/^ovtExport(U|O|)$/', $data, $exm)) {
        alert('⏳ در حال ساخت فایل…');
        $dir = OVERAL_DATA . '/export'; @mkdir($dir, 0770, true);
        $f1 = "$dir/users.csv"; $fh = fopen($f1, 'w'); fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['userid', 'name', 'username', 'phone', 'wallet', 'joined', 'agent', 'banned', 'orders', 'spent']);
        foreach (ov_q("SELECT u.*, (SELECT COUNT(*) FROM orders_list o WHERE o.userid=u.userid) n, (SELECT COALESCE(SUM(amount),0) FROM orders_list o WHERE o.userid=u.userid) s FROM users u ORDER BY u.id") as $u)
            fputcsv($fh, [$u['userid'], $u['name'], $u['username'], $u['phone'], $u['wallet'], is_numeric($u['date']) ? jdate('Y/m/d', (int)$u['date']) : '', $u['is_agent'] ? 1 : 0, $u['step'] === 'banned' ? 1 : 0, $u['n'], $u['s']]);
        fclose($fh);
        $f2 = "$dir/orders.csv"; $fh = fopen($f2, 'w'); fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['id', 'userid', 'remark', 'server_id', 'protocol', 'amount', 'bought', 'expires', 'active']);
        foreach (ov_q("SELECT * FROM orders_list ORDER BY id") as $o)
            fputcsv($fh, [$o['id'], $o['userid'], $o['remark'], $o['server_id'], $o['protocol'], $o['amount'], is_numeric($o['date']) ? jdate('Y/m/d H:i', (int)$o['date']) : '', $o['expire_date'] ? jdate('Y/m/d H:i', (int)$o['expire_date']) : '', $o['status']]);
        fclose($fh);
        $stamp = jdate('Y-m-d');
        if ($exm[1] !== 'O') ov_send_file($from_id, $f1, "👥 لیست کاربران — " . jdate('Y/m/d H:i'), "users-$stamp.csv");
        if ($exm[1] !== 'U') ov_send_file($from_id, $f2, "📦 لیست سفارش‌ها — " . jdate('Y/m/d H:i'), "orders-$stamp.csv");
        @unlink($f1); @unlink($f2);
        exit;
    }
    /* ---- channel post (several link buttons, side by side or in new rows, with colours) ---- */
    if ($data === 'ovtPost') {
        delMessage();
        setUser('ovtPost');
        ov_q("UPDATE users SET temp='' WHERE userid=?", 's', (string)$from_id);
        sendMessage("متن یا عکس پست را بفرست (عکس می‌تواند کپشن داشته باشد).", $cancelKey);
        exit;
    }
    if ($step === 'ovtPost' && !$cancel && isset($update->message)) {
        $msg = $update->message;
        $p = ov_post_preview();
        $rows = $p['rows'] ?? [];
        $p = ['rows' => $rows];
        if (!empty($msg->photo)) { $p['photo'] = end($msg->photo)->file_id; $p['text'] = ov_entities_html($msg->caption ?? '', $msg->caption_entities ?? []); }
        elseif (isset($msg->text)) $p['text'] = ov_entities_html($msg->text, $msg->entities ?? []);
        else { sendMessage('⚠️ فقط متن یا عکس بفرستید.'); exit; }
        ov_q("UPDATE users SET temp=? WHERE userid=?", 'ss', json_encode($p, JSON_UNESCAPED_UNICODE), (string)$from_id);
        setUser('ovtPostReady');
        sendMessage('دریافت شد.', $removeKeyboard);
        ov_post_send($p, $from_id);
        ov_post_menu($p);
        exit;
    }
    if (preg_match('/^ovtPostB(New|Side)$/', $data, $m)) {
        $p = ov_post_preview(); $p['pending'] = ['mode' => $m[1]];
        ov_q("UPDATE users SET temp=? WHERE userid=?", 'ss', json_encode($p, JSON_UNESCAPED_UNICODE), (string)$from_id);
        setUser('ovtPostBName'); delMessage();
        sendMessage("اسم دکمه را بفرست.", $cancelKey);
        exit;
    }
    if ($step === 'ovtPostBName' && !$cancel && isset($text)) {
        $p = ov_post_preview(); $p['pending']['text'] = mb_substr(trim($text), 0, 60);
        ov_q("UPDATE users SET temp=? WHERE userid=?", 'ss', json_encode($p, JSON_UNESCAPED_UNICODE), (string)$from_id);
        setUser('ovtPostBUrl');
        sendMessage("لینک دکمه را بفرست (مثلاً https://t.me/mychannel یا @mychannel).");
        exit;
    }
    if ($step === 'ovtPostBUrl' && !$cancel && isset($text)) {
        $u = trim($text);
        if (preg_match('/^@([A-Za-z0-9_]{4,})$/', $u, $mm)) $u = 'https://t.me/' . $mm[1];
        elseif (preg_match('~^t\.me/~i', $u)) $u = 'https://' . $u;
        if (!preg_match('~^(https?|tg)://\S+$~i', $u)) { sendMessage("لینک معتبر نیست؛ با https:// یا t.me/ یا @ بفرست."); exit; }
        $p = ov_post_preview(); $p['pending']['url'] = $u;
        ov_q("UPDATE users SET temp=? WHERE userid=?", 'ss', json_encode($p, JSON_UNESCAPED_UNICODE), (string)$from_id);
        setUser('ovtPostReady');
        sendMessage("لینک ثبت شد.", $removeKeyboard);
        sendMessage("رنگ دکمه را انتخاب کن:", ov_kb([
            [['text' => 'بدون رنگ', 'callback_data' => 'ovtPostC_'], ['text' => 'آبی', 'callback_data' => 'ovtPostC_primary', 'style' => 'primary']],
            [['text' => 'سبز', 'callback_data' => 'ovtPostC_success', 'style' => 'success'], ['text' => 'قرمز', 'callback_data' => 'ovtPostC_danger', 'style' => 'danger']],
        ]));
        exit;
    }
    if (preg_match('/^ovtPostC_(primary|success|danger|)$/', $data, $m)) {
        $p = ov_post_preview(); $pd = $p['pending'] ?? null;
        if (!$pd || empty($pd['url'])) { alert('دوباره دکمه را بسازید'); exit; }
        $btn = ['text' => $pd['text'], 'url' => $pd['url']];
        if ($m[1] !== '') $btn['style'] = $m[1];
        $rows = $p['rows'] ?? [];
        if (($pd['mode'] ?? 'New') === 'Side' && $rows && count($rows[count($rows) - 1]) < 4) $rows[count($rows) - 1][] = $btn; else $rows[] = [$btn];
        $p['rows'] = $rows; unset($p['pending']);
        ov_q("UPDATE users SET temp=? WHERE userid=?", 'ss', json_encode($p, JSON_UNESCAPED_UNICODE), (string)$from_id);
        delMessage();
        ov_post_send($p, $from_id);
        ov_post_menu($p);
        exit;
    }
    if ($data === 'ovtPostBDel') {
        $p = ov_post_preview(); $rows = $p['rows'] ?? [];
        if (!$rows) { alert('دکمه‌ای نیست'); exit; }
        array_pop($rows[count($rows) - 1]);
        if (!$rows[count($rows) - 1]) array_pop($rows);
        $p['rows'] = $rows;
        ov_q("UPDATE users SET temp=? WHERE userid=?", 'ss', json_encode($p, JSON_UNESCAPED_UNICODE), (string)$from_id);
        delMessage();
        ov_post_send($p, $from_id);
        ov_post_menu($p);
        exit;
    }
    if ($data === 'ovtPostText') { setUser('ovtPost'); delMessage(); sendMessage("متن یا عکس جدید پست را بفرست.", $cancelKey); exit; }
    if ($data === 'ovtPostCh') { setUser('ovtPostCh'); delMessage(); sendMessage("آیدی کانال را بفرست (مثل @mychannel یا -100…).\nربات باید در کانال ادمین باشد.", $cancelKey); exit; }
    if ($step === 'ovtPostCh' && !$cancel && isset($text)) {
        $ch = trim($text);
        if (!preg_match('/^(@[A-Za-z0-9_]{4,}|-100\d{5,})$/', $ch)) { sendMessage('⚠️ آیدی کانال را به شکل @mychannel یا -100… بفرستید.'); exit; }
        setSettings('postChannel', $ch);
        $botState['postChannel'] = $ch;
        setUser('ovtPostReady');
        sendMessage("✅ کانال ذخیره شد.", $removeKeyboard);
        ov_post_menu();
        exit;
    }
    if ($data === 'ovtPostSend') {
        $p = ov_post_preview();
        $ch = ov_post_channel();
        if (empty($p['text']) && empty($p['photo'])) { alert('پستی برای ارسال نیست'); exit; }
        if ($ch === '') { alert('اول کانال را تعیین کنید'); exit; }
        $r = ov_post_send($p, $ch);
        if (!empty($r->ok)) {
            setUser(); ov_q("UPDATE users SET temp='' WHERE userid=?", 's', (string)$from_id);
            editText($message_id, "✅ پست در کانال <code>" . htmlspecialchars($ch) . "</code> منتشر شد.", ov_kb([[['text' => '📝 پست جدید', 'callback_data' => 'ovtPost']], ov_back('managePanel')]), 'HTML');
        } else {
            alert('❌ ارسال نشد: ' . mb_substr((string)($r->description ?? ''), 0, 120), true);
        }
        exit;
    }
    if ($data === 'ovtPostCancel') { setUser(); ov_q("UPDATE users SET temp='' WHERE userid=?", 's', (string)$from_id); delMessage(); [$t, $k] = [ov_admin_home_text(), ov_admin_home_keys()]; sendMessage($t, $k, 'HTML'); exit; }
    /* ---- agents draw ---- */
    if ($data === 'ovtDraw') {
        $w = ov_q("SELECT userid, name FROM users WHERE is_agent=1 ORDER BY RAND() LIMIT 1");
        if (!$w) { alert('نماینده‌ای برای قرعه‌کشی نیست'); exit; }
        $w = $w[0];
        ov_show("🎲 <b>قرعه‌کشی نمایندگان</b>\n" . OV_LINE . "\n🎉 برنده: <b><a href='tg://user?id={$w['userid']}'>" . htmlspecialchars((string)$w['name']) . "</a></b>\n🆔 <code>{$w['userid']}</code>",
            ov_kb([[['text' => '📩 ارسال پیام تبریک', 'callback_data' => 'ovtDrawMsg' . $w['userid']], ['text' => '🎲 قرعه دوباره', 'callback_data' => 'ovtDraw']], ov_back('managePanel')]));
        exit;
    }
    if (preg_match('/^ovtDrawMsg(\d+)$/', $data, $m)) {
        sendMessage("🎉 تبریک! شما برنده قرعه‌کشی نمایندگان شدید.\nبه‌زودی با شما تماس می‌گیریم.", null, null, $m[1]);
        alert('✅ پیام تبریک ارسال شد');
        exit;
    }
    /* ---- per-user controls (from the user profile) ---- */
    if (preg_match('/^ovu(Lim|CardOn|CardOff|Card|Phone|Off|On|OffDo|OnDo|Adm)(\d+)$/', $data, $m) || preg_match('/^ovuLim(\d+)$/', $step, $sm)) {
        if (isset($sm[1]) && !$cancel && isset($text) && !isset($m[1])) {
            $n = (int)ov_en_num($text);
            if (!preg_match('/^\d{1,3}$/', ov_en_num($text))) { sendMessage('⚠️ یک عدد بفرستید (0 = نامحدود).'); exit; }
            $f = ov_user_flags($sm[1]); $f['limit'] = $n; ov_user_flags_put($sm[1], $f);
            setUser();
            sendMessage($n ? "✅ سقف خرید روزانه: $n سفارش" : '✅ سقف خرید روزانه برداشته شد', $removeKeyboard);
            [$t, $k] = ov_user_profile($sm[1]); sendMessage($t, $k, 'HTML');
            exit;
        }
        if (!isset($m[1])) return;
        $uid = $m[2];
        switch ($m[1]) {
            case 'Lim':
                setUser('ovuLim' . $uid); delMessage();
                sendMessage("⏱ <b>سقف خرید روزانه</b>\nاین کاربر در هر روز حداکثر چند سفارش ثبت کند؟\n0 بفرستید تا نامحدود شود.", $cancelKey, 'HTML');
                exit;
            case 'Card':
                $f = ov_user_flags($uid); $f['card_off'] = empty($f['card_off']) ? 1 : 0; ov_user_flags_put($uid, $f);
                alert(!empty($f['card_off']) ? '💳 کارت‌به‌کارت برای این کاربر مخفی شد' : '💳 کارت‌به‌کارت برای این کاربر نمایش داده می‌شود');
                break;
            case 'CardOn': case 'CardOff':
                $f = ov_user_flags($uid); $want = $m[1] === 'CardOff' ? 1 : 0;
                if ((int)!empty($f['card_off']) === $want) { alert($want ? 'شماره کارت از قبل غیرفعال بود' : 'شماره کارت از قبل فعال بود'); exit; }
                $f['card_off'] = $want; ov_user_flags_put($uid, $f);
                alert($want ? 'شماره کارت با موفقیت غیر فعال شد' : 'شماره کارت با موفقیت فعال شد');
                break;
            case 'Phone':
                $u = ov_user_row($uid);
                if ($u && trim((string)$u['phone']) !== '') { alert('شماره از قبل تأیید شده است'); exit; }
                ov_q("UPDATE users SET phone='تایید دستی' WHERE userid=?", 's', $uid);
                alert('شماره با موفقیت تأیید شد');
                break;
            case 'Off': case 'On':
                ov_show(($m[1] === 'Off' ? '⏸ همه کانفیگ‌های این کاربر غیرفعال شود؟' : '▶️ همه کانفیگ‌های این کاربر فعال شود؟') . "\nروی سرورها اعمال می‌شود و ممکن است چند ثانیه طول بکشد.",
                    ov_kb([[['text' => '✅ بله', 'callback_data' => 'ovu' . $m[1] . 'Do' . $uid], ['text' => '✖️ انصراف', 'callback_data' => 'uP' . $uid]]]));
                exit;
            case 'OffDo': case 'OnDo':
                alert('⏳ در حال اعمال روی سرورها…');
                [$done, $fail] = ov_user_configs_set($uid, $m[1] === 'OnDo');
                sendMessage(($m[1] === 'OnDo' ? '▶️ فعال شد: ' : '⏸ غیرفعال شد: ') . $done . ' کانفیگ' . ($fail ? "\n⚠️ $fail کانفیگ روی سرور پیدا نشد یا سرور در دسترس نبود." : ''));
                break;
            case 'Adm':
                if ($from_id != $admin) { alert('فقط مالک ربات'); exit; }
                $u = ov_user_row($uid);
                ov_q("UPDATE users SET isAdmin=? WHERE userid=?", 'is', empty($u['isAdmin']) ? 1 : 0, $uid);
                alert(empty($u['isAdmin']) ? '🛡 ادمین شد' : 'ادمین برداشته شد');
                break;
        }
        [$t, $k] = ov_user_profile($uid);
        ov_show($t, $k);
        exit;
    }
    /* ---- admin permissions (owner) ---- */
    if (preg_match('/^ovtPerms(\d+)$/', $data, $m) && $from_id == $admin) { [$t, $k] = ov_perms_view($m[1]); ov_show($t, $k); exit; }
    if (preg_match('/^ovtPerm(\d+)_(\w+)$/', $data, $m) && $from_id == $admin) {
        $p = ov_json_setting('ADMIN_PERMS');
        $cur = $p[$m[1]] ?? array_keys(OV_PERMS);
        if ($m[2] === 'all') $cur = array_keys(OV_PERMS);
        elseif ($m[2] === 'none') $cur = [];
        elseif (isset(OV_PERMS[$m[2]])) $cur = in_array($m[2], $cur, true) ? array_values(array_diff($cur, [$m[2]])) : array_merge($cur, [$m[2]]);
        if (count($cur) === count(OV_PERMS)) unset($p[$m[1]]); else $p[$m[1]] = array_values($cur);
        ov_setting_put('ADMIN_PERMS', json_encode($p));
        [$t, $k] = ov_perms_view($m[1]); ov_show($t, $k);
        exit;
    }
    /* ---- settings ---- */
    if ($data === 'ovtProxy') { [$t, $k] = ov_proxy_view(); ov_show($t, $k); exit; }
    if ($data === 'ovtProxyDel') { setSettings('tgProxy', ''); $botState['tgProxy'] = ''; alert('حذف شد'); [$t, $k] = ov_proxy_view(); ov_show($t, $k); exit; }
    if ($data === 'ovtProxySet') { setUser('ovtProxySet'); delMessage(); sendMessage("🔌 آدرس پروکسی را بفرستید:\n<code>socks5://user:pass@1.2.3.4:1080</code>\nیا\n<code>http://1.2.3.4:8080</code>", $cancelKey, 'HTML'); exit; }
    if ($step === 'ovtProxySet' && !$cancel && isset($text)) {
        $p = trim($text);
        if (!preg_match('~^(socks5h?|socks4|https?)://[^\s]+:\d+$~i', $p)) { sendMessage('⚠️ قالب درست نیست. مثال: socks5://1.2.3.4:1080'); exit; }
        global $botToken;
        $ch = curl_init(OVERAL_TG . "/bot{$botToken}/getMe");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_PROXY => $p]);
        $ok = !empty(json_decode((string)curl_exec($ch))->ok);
        $err = curl_error($ch); curl_close($ch);
        if (!$ok) { sendMessage("❌ از این پروکسی به تلگرام وصل نشد" . ($err ? ":\n<code>" . htmlspecialchars($err) . "</code>" : '') . "\nپروکسی دیگری بفرستید یا لغو کنید.", null, 'HTML'); exit; }
        setSettings('tgProxy', $p); $botState['tgProxy'] = $p;
        setUser();
        sendMessage('✅ پروکسی تست شد و ذخیره شد.', $removeKeyboard);
        [$t, $k] = ov_proxy_view(); sendMessage($t, $k, 'HTML');
        exit;
    }
    if ($data === 'ovtExpiry') { [$t, $k] = ov_expiry_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovtExp_(warnDays|warnGB|deleteDays)_(-?[\d.]+)$/', $data, $m)) {
        $lim = ['warnDays' => [0, 30], 'warnGB' => [0, 50], 'deleteDays' => [0, 60]][$m[1]];
        $v = max($lim[0], min($lim[1], ov_exp_cfg($m[1]) + (float)$m[2]));
        setSettings('exp_' . $m[1], (string)$v); $botState['exp_' . $m[1]] = (string)$v;
        [$t, $k] = ov_expiry_view(); ov_show($t, $k);
        exit;
    }
    if ($data === 'ovtGuide') { [$t, $k] = ov_guide_admin_view(); ov_show($t, $k); exit; }
    if (preg_match('/^ovtGdel(\d+)$/', $data, $m)) {
        $g = array_values(ov_json_setting('CONNECT_GUIDE')); array_splice($g, (int)$m[1], 1);
        ov_setting_put('CONNECT_GUIDE', json_encode($g, JSON_UNESCAPED_UNICODE));
        alert('حذف شد'); [$t, $k] = ov_guide_admin_view(); ov_show($t, $k); exit;
    }
    if (preg_match('/^ovtGv(\d+)$/', $data, $m)) {
        $d = array_values(ov_json_setting('CONNECT_GUIDE'))[(int)$m[1]] ?? null;
        if (!$d) exit;
        ov_show("📱 <b>" . htmlspecialchars($d['name']) . "</b>\n" . OV_LINE . "\n" . ($d['text'] ?: '—') . "\n\n🔗 " . ($d['link'] ?: '—'), ov_kb([ov_back('ovtGuide')]));
        exit;
    }
    if ($data === 'ovtGadd') { setUser('ovtGname'); delMessage(); sendMessage("📱 نام دستگاه را بفرستید (مثلاً اندروید، آیفون، ویندوز):", $cancelKey); exit; }
    if ($step === 'ovtGname' && !$cancel && isset($text)) {
        ov_q("UPDATE users SET temp=? WHERE userid=?", 'ss', json_encode(['name' => mb_substr(trim($text), 0, 40)], JSON_UNESCAPED_UNICODE), (string)$from_id);
        setUser('ovtGtext');
        sendMessage("📝 متن آموزش اتصال این دستگاه را بفرستید (قدم‌به‌قدم).\nقالب‌بندی تلگرام حفظ می‌شود.");
        exit;
    }
    if ($step === 'ovtGtext' && !$cancel && isset($text)) {
        $d = json_decode((string)$userInfo['temp'], true) ?: [];
        $d['text'] = ov_entities_html($text, $update->message->entities ?? []);
        ov_q("UPDATE users SET temp=? WHERE userid=?", 'ss', json_encode($d, JSON_UNESCAPED_UNICODE), (string)$from_id);
        setUser('ovtGlink');
        sendMessage("🔗 لینک دانلود برنامه را بفرستید.\nاگر لینک ندارد، فقط عدد 0 را بفرستید.");
        exit;
    }
    if ($step === 'ovtGlink' && !$cancel && isset($text)) {
        $d = json_decode((string)$userInfo['temp'], true) ?: [];
        $l = trim($text);
        if ($l !== '0' && !preg_match('~^https?://~i', $l)) { sendMessage('⚠️ لینک باید با https:// شروع شود (یا 0 بفرستید).'); exit; }
        $d['link'] = $l === '0' ? '' : $l; $d['link_title'] = 'دانلود برنامه';
        $g = array_values(ov_json_setting('CONNECT_GUIDE')); $g[] = $d;
        ov_setting_put('CONNECT_GUIDE', json_encode($g, JSON_UNESCAPED_UNICODE));
        setUser(); ov_q("UPDATE users SET temp='' WHERE userid=?", 's', (string)$from_id);
        sendMessage('✅ دیوایس اضافه شد.', $removeKeyboard);
        [$t, $k] = ov_guide_admin_view(); sendMessage($t, $k, 'HTML');
        exit;
    }
    if ($data === 'ovtQr') { [$t, $k] = ov_qr_view(); ov_show($t, $k); exit; }
    if ($data === 'ovtQrDel') { @unlink(OVERAL_DATA . '/qr_bg.jpg'); alert('پیش‌فرض برگشت'); [$t, $k] = ov_qr_view(); ov_show($t, $k); exit; }
    if ($data === 'ovtQrSet') { setUser('ovtQrSet'); delMessage(); sendMessage('🖼 عکس جدید را بفرستید (مربعی، به‌صورت عکس نه فایل).', $cancelKey); exit; }
    if ($step === 'ovtQrSet' && !$cancel && isset($update->message)) {
        if (empty($update->message->photo)) { sendMessage('⚠️ یک عکس بفرستید.'); exit; }
        $f = bot('getFile', ['file_id' => end($update->message->photo)->file_id]);
        global $botToken;
        $raw = !empty($f->ok) ? @sxTelegramGet(OVERAL_TG . "/file/bot{$botToken}/" . $f->result->file_path) : false;
        $src = $raw ? @imagecreatefromstring($raw) : false;
        if (!$src) { sendMessage('❌ دریافت عکس ممکن نشد؛ دوباره بفرستید.'); exit; }
        $w = imagesx($src); $h = imagesy($src); $side = min($w, $h);
        $dst = imagecreatetruecolor(1200, 1200);
        imagecopyresampled($dst, $src, 0, 0, (int)(($w - $side) / 2), (int)(($h - $side) / 2), 1200, 1200, $side, $side);
        imagejpeg($dst, OVERAL_DATA . '/qr_bg.jpg', 90);
        setUser();
        sendMessage('✅ پس‌زمینه QR ذخیره شد.', $removeKeyboard);
        [$t, $k] = ov_qr_view(); sendMessage($t, $k, 'HTML');
        exit;
    }
    if ($data === 'ovtStars') { [$t, $k] = ov_stars_view(); ov_show($t, $k); exit; }
    if ($data === 'ovtStarsT') {
        if (($botState['starsState'] ?? '') !== 'on' && (int)($botState['starsRate'] ?? 0) <= 0) { alert('اول ارزش هر استار را تنظیم کنید'); exit; }
        $v = ($botState['starsState'] ?? '') === 'on' ? 'off' : 'on'; setSettings('starsState', $v); $botState['starsState'] = $v;
        [$t, $k] = ov_stars_view(); ov_show($t, $k); exit;
    }
    if ($data === 'ovtStarsR') { setUser('ovtStarsR'); delMessage(); sendMessage("💱 ارزش هر استار تلگرام را به تومان بفرستید (مثلاً 1500):", $cancelKey); exit; }
    if ($step === 'ovtStarsR' && !$cancel && isset($text)) {
        $v = (int)ov_en_num($text);
        if ($v <= 0) { sendMessage('⚠️ یک عدد بزرگ‌تر از صفر بفرستید.'); exit; }
        setSettings('starsRate', (string)$v); $botState['starsRate'] = (string)$v;
        setUser(); sendMessage('✅ ذخیره شد.', $removeKeyboard);
        [$t, $k] = ov_stars_view(); sendMessage($t, $k, 'HTML');
        exit;
    }
}

function ov_post_channel()
{
    global $botState;
    $ch = trim((string)($botState['postChannel'] ?? ''));
    if ($ch === '') $ch = trim((string)($botState['lockChannel'] ?? ''));
    return $ch === '@your_channel' ? '' : $ch;
}
function ov_post_menu($p = null)
{
    $ch = ov_post_channel();
    $p = $p ?? ov_post_preview();
    $n = 0; foreach ($p['rows'] ?? [] as $r) $n += count($r);
    $rows = [];
    if ($n) {
        $rows[] = [['text' => 'دکمه در ردیف جدید', 'callback_data' => 'ovtPostBNew'], ['text' => 'دکمه کنار دکمهٔ آخر', 'callback_data' => 'ovtPostBSide']];
        $rows[] = [['text' => 'حذف آخرین دکمه', 'callback_data' => 'ovtPostBDel'], ['text' => 'تغییر متن یا عکس', 'callback_data' => 'ovtPostText']];
    } else {
        $rows[] = [['text' => 'افزودن دکمه', 'callback_data' => 'ovtPostBNew']];
        $rows[] = [['text' => 'تغییر متن یا عکس', 'callback_data' => 'ovtPostText']];
    }
    $rows[] = [['text' => 'کانال: ' . ($ch !== '' ? $ch : 'تعیین نشده'), 'callback_data' => 'ovtPostCh']];
    $rows[] = [['text' => 'ارسال به کانال', 'callback_data' => 'ovtPostSend', 'style' => 'success']];
    $rows[] = [['text' => 'لغو', 'callback_data' => 'ovtPostCancel']];
    sendMessage("پست کانال\nپیش‌نمایش بالاست. تعداد دکمه‌ها: $n", ov_kb($rows));
}
function ov_entities_html($text, $entities)
{
    $text = (string)$text;
    if (!$entities) return htmlspecialchars($text);
    $u16 = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
    $open = []; $close = [];
    foreach ($entities as $e) {
        $o = (int)$e->offset; $l = (int)$e->length;
        $tags = ['bold' => ['<b>', '</b>'], 'italic' => ['<i>', '</i>'], 'underline' => ['<u>', '</u>'], 'strikethrough' => ['<s>', '</s>'], 'code' => ['<code>', '</code>'],
                 'pre' => ['<pre>', '</pre>'], 'spoiler' => ['<tg-spoiler>', '</tg-spoiler>'], 'blockquote' => ['<blockquote>', '</blockquote>']];
        if ($e->type === 'text_link') $t = ['<a href="' . htmlspecialchars($e->url) . '">', '</a>'];
        elseif ($e->type === 'custom_emoji') $t = ['<tg-emoji emoji-id="' . htmlspecialchars($e->custom_emoji_id) . '">', '</tg-emoji>'];
        elseif (isset($tags[$e->type])) $t = $tags[$e->type];
        else continue;
        $open[$o][] = $t[0];
        $close[$o + $l] = array_merge([$t[1]], $close[$o + $l] ?? []);
    }
    $out = '';
    $n = strlen($u16) / 2;
    for ($i = 0; $i <= $n; $i++) {
        if (isset($close[$i])) $out .= implode('', $close[$i]);
        if (isset($open[$i])) $out .= implode('', $open[$i]);
        if ($i < $n) {
            $unit = substr($u16, $i * 2, 2);
            $code = unpack('v', $unit)[1];
            if ($code >= 0xD800 && $code <= 0xDBFF) { $unit .= substr($u16, ($i + 1) * 2, 2); $i++; }
            $out .= htmlspecialchars(mb_convert_encoding($unit, 'UTF-8', 'UTF-16LE'));
        }
    }
    return $out;
}
