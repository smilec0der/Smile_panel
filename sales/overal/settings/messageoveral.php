<?php
/**
 * Broadcast sender (send_list). v56: as fast as Telegram allows — ~25 messages a second, many requests at once,
 * waits when Telegram says «retry after», runs for ~55 s per start (the bot starts it right away, cron every minute
 * keeps it going), one sender per bot at a time. The admin's «در حال ارسال» message is updated live with a progress bar,
 * pause / stop buttons and a final report.
 * Meta per send (setting SEND_META, by id): t audience, pin, quiet, b (old batch, ignored), pm (admin message id),
 * n (receivers), ok / fail / blocked / done, start, end.
 */
include_once '../baseInfo.php';
include_once '../config.php';
include_once 'jdf.php';

$rateLimit = $botState['rateLimit'] ?? 0;
if (time() > $rateLimit) {
    require_once __DIR__ . '/../core/gateways.php';
    $rate = ov_rates();
    if (!empty($rate['usd'])) $botState['USDRate'] = $rate['usd'];
    if (!empty($rate['trx'])) $botState['TRXRate'] = $rate['trx'];
    $botState['rateLimit'] = strtotime("+15 minutes");
    $stmt = $connection->prepare("SELECT * FROM `setting` WHERE `type` = 'BOT_STATES'");
    $stmt->execute(); $isExists = $stmt->get_result(); $stmt->close();
    $query = $isExists->num_rows > 0 ? "UPDATE `setting` SET `value` = ? WHERE `type` = 'BOT_STATES'" : "INSERT INTO `setting` (`type`, `value`) VALUES ('BOT_STATES', ?)";
    $newData = json_encode($botState);
    $stmt = $connection->prepare($query); $stmt->bind_param("s", $newData); $stmt->execute(); $stmt->close();
}

// one sender per bot: a second start (cron + the bot's own start) just leaves
$ovLock = fopen(OVERAL_DATA . '/bcast-send.lock', 'c');
if (!$ovLock || !flock($ovLock, LOCK_EX | LOCK_NB)) exit;

const OVB_RATE = 25;        // messages a second (Telegram: ~30 for one bot)
const OVB_BUDGET = 54;      // seconds per run; cron starts the next one

/** POST many Bot API calls at once. $calls = [[method, params], …] → [result|null, …] (same keys). */
function ovb_multi(array $calls)
{
    global $botToken;
    $mh = curl_multi_init(); $hs = [];
    $proxy = function_exists('ov_tg_proxy') ? ov_tg_proxy() : null;
    foreach ($calls as $k => [$m, $p]) {
        $ch = curl_init(OVERAL_TG . "/bot" . $botToken . "/" . $m);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(array_filter($p, fn($v) => $v !== null)),
            CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8]);
        if ($proxy) curl_setopt($ch, CURLOPT_PROXY, $proxy);
    sxTelegramCurl($ch);
        curl_multi_add_handle($mh, $ch); $hs[$k] = $ch;
    }
    do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1.0); } while ($run && $st === CURLM_OK);
    $out = [];
    foreach ($hs as $k => $ch) { $out[$k] = json_decode((string)curl_multi_getcontent($ch)); curl_multi_remove_handle($mh, $ch); curl_close($ch); }
    curl_multi_close($mh);
    return $out;
}

/** The call that sends this broadcast to one user. */
function ovb_call($type, array $info, $uid, $keys)
{
    $text = (string)$info['text']; $fid = $info['file_id']; $cid = $info['chat_id']; $mid = $info['message_id'];
    switch ($type) {
        case 'copyall':   return ['copyMessage', ['chat_id' => $uid, 'from_chat_id' => $cid, 'message_id' => $mid]];
        case 'forwardall': return ['forwardMessage', ['chat_id' => $uid, 'from_chat_id' => $cid, 'message_id' => $mid]];
        case 'unpinall':  return ['unpinAllChatMessages', ['chat_id' => $uid]];
        case 'text':      return ['sendMessage', ['chat_id' => $uid, 'text' => $text, 'reply_markup' => $keys]];
        case 'music':     return ['sendAudio', ['chat_id' => $uid, 'audio' => $fid, 'caption' => $text, 'reply_markup' => $keys]];
        case 'video':     return ['sendVideo', ['chat_id' => $uid, 'video' => $fid, 'caption' => $text, 'reply_markup' => $keys]];
        case 'voice':     return ['sendVoice', ['chat_id' => $uid, 'voice' => $fid, 'caption' => $text, 'reply_markup' => $keys]];
        case 'photo':     return ['sendPhoto', ['chat_id' => $uid, 'photo' => $fid, 'caption' => $text, 'reply_markup' => $keys]];
        case 'webhtml':
            $wj = json_decode($text, true) ?: [];
            $wk = !empty($wj['btn_text']) && !empty($wj['btn_url']) ? json_encode(['inline_keyboard' => [[['text' => $wj['btn_text'], 'url' => $wj['btn_url']]]]]) : $keys;
            if (!empty($wj['trial_reset'])) {
                $trialUrl = tenant_bot_url(OVERAL_TENANT_ID).'settings/miniapp.php?tab=trial';
                $button = ['text'=>'دریافت تست رایگان', 'web_app'=>['url'=>$trialUrl]];
                $wk = json_encode(['inline_keyboard'=>[[$button]]], JSON_UNESCAPED_UNICODE);
            }
            if (!empty($wj['photo'])) return ['sendPhoto', ['chat_id' => $uid, 'photo' => $wj['photo'], 'caption' => $wj['html'] ?? '', 'parse_mode' => 'HTML', 'reply_markup' => $wk]];
            if (!empty($wj['video'])) return ['sendVideo', ['chat_id' => $uid, 'video' => $wj['video'], 'caption' => $wj['html'] ?? '', 'parse_mode' => 'HTML', 'reply_markup' => $wk]];
            return ['sendMessage', ['chat_id' => $uid, 'text' => $wj['html'] ?? '', 'parse_mode' => 'HTML', 'reply_markup' => $wk, 'disable_web_page_preview' => true]];
        default:          return ['sendDocument', ['chat_id' => $uid, 'document' => $fid, 'caption' => $text, 'reply_markup' => $keys]];
    }
}
function ovb_fa($n) { return strtr(number_format((int)$n), ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']); }
function ovb_dur($s) { $s = max(0, (int)$s); return $s < 60 ? ovb_fa($s) . ' ثانیه' : ovb_fa(intdiv($s, 60)) . ' دقیقه' . ($s % 60 ? ' و ' . ovb_fa($s % 60) . ' ثانیه' : ''); }
function ovb_title($type) { return ['unpinall' => 'برداشتن پین همگانی', 'forwardall' => 'فوروارد همگانی', 'copyall' => 'ارسال همگانی'][$type] ?? 'پیام همگانی'; }
/** The admin's live message: progress while sending, the report at the end. */
function ovb_status($sendId, $type, array $m, $state)
{
    global $admin;
    $n = max((int)($m['n'] ?? 0), (int)($m['done'] ?? 0));
    $done = (int)($m['done'] ?? 0); $ok = (int)($m['ok'] ?? 0); $bl = (int)($m['blocked'] ?? 0); $fail = max(0, (int)($m['fail'] ?? 0) - $bl);
    $el = time() - (int)($m['start'] ?? time());
    $pct = $n ? min(100, (int)floor($done / $n * 100)) : 0;
    $bar = str_repeat('▰', (int)round($pct / 10)) . str_repeat('▱', 10 - (int)round($pct / 10));
    if ($state === 'end') {
        $t = "✅ <b>" . ovb_title($type) . " تمام شد</b>\n\n📨 رسید به: <b>" . ovb_fa($ok) . "</b> نفر" . ($bl ? "\n🚫 ربات را بلاک کرده‌اند: " . ovb_fa($bl) . " نفر" : '') . ($fail ? "\n⚠️ نرسید (خطای دیگر): " . ovb_fa($fail) . " نفر" : '')
            . "\n👥 کل گیرنده‌ها: " . ovb_fa($done) . " نفر\n⏱ مدت ارسال: " . ovb_dur($el);
        $kb = null;
    } else {
        $speed = $el > 0 ? $done / $el : OVB_RATE;
        $t = ($state === 'pause' ? "⏸ <b>" . ovb_title($type) . " متوقف موقت شد</b>" : "📤 <b>در حال " . ovb_title($type) . "…</b>") . "\n\n$bar " . ovb_fa($pct) . "٪\n👥 " . ovb_fa($done) . " از " . ovb_fa($n) . " نفر"
            . "\n✅ رسید: " . ovb_fa($ok) . ($bl ? " · 🚫 بلاک: " . ovb_fa($bl) : '') . ($fail ? " · ⚠️ خطا: " . ovb_fa($fail) : '')
            . ($state === 'pause' ? '' : "\n⏱ زمان تقریبی باقی‌مانده: " . ovb_dur($speed > 0 ? ($n - $done) / max(1, $speed) : 0));
        $kb = json_encode(['inline_keyboard' => [[$state === 'pause' ? ['text' => '▶️ ادامه', 'callback_data' => 'ovBcR' . $sendId] : ['text' => '⏸ مکث', 'callback_data' => 'ovBcP' . $sendId], ['text' => '⏹ توقف', 'callback_data' => 'ovBcS' . $sendId]]]]);
    }
    if (!empty($m['quiet'])) return;
    if (!empty($m['pm'])) { $r = bot('editMessageText', ['chat_id' => $admin, 'message_id' => (int)$m['pm'], 'text' => $t, 'parse_mode' => 'HTML', 'reply_markup' => $kb]); if (!empty($r->ok) || stripos((string)($r->description ?? ''), 'not modified') !== false) return; }
    if ($state === 'end' || empty($m['pm'])) {
        $r = bot('sendMessage', ['chat_id' => $admin, 'text' => $t, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
        if ($state !== 'end' && !empty($r->result->message_id)) { $m['pm'] = (int)$r->result->message_id; ov_send_meta_put($sendId, $m); }
    }
}

$startedAt = time();
while (time() - $startedAt < OVB_BUDGET) {
    $stmt = $connection->prepare("SELECT * FROM `send_list` WHERE `state` = 1 ORDER BY id LIMIT 1");
    $stmt->execute(); $list = $stmt->get_result(); $stmt->close();
    if ($list->num_rows === 0) break;
    $info = $list->fetch_assoc();
    $sendId = (int)$info['id']; $offset = (int)$info['offset']; $type = $info['type'];
    $ovMeta = ov_send_meta($sendId);
    $ovTarget = $ovMeta['t'] ?? 'all';
    $ovWhere = function_exists('ov_target_where') ? ov_target_where($ovTarget) : '1=1';
    if($type==='webhtml' && !empty(json_decode($info['text'],true)['trial_reset']))
        $ovWhere="($ovWhere) AND userid>0 AND (step IS NULL OR step<>'banned')";
    if (empty($ovMeta['start'])) {
        $ovMeta['start'] = time();
        if (empty($ovMeta['n'])) $ovMeta['n'] = (int)($connection->query("SELECT COUNT(*) FROM `users` WHERE $ovWhere")->fetch_row()[0] ?? 0);
        ov_send_meta_put($sendId, $ovMeta);
        ovb_status($sendId, $type, $ovMeta, 'run');
    }
    $keys = json_encode(['inline_keyboard' => [[['text' => $buttonValues['start_bot'], 'callback_data' => "mainMenu"]]]]);
    if (function_exists('btn_decorate') && function_exists('btn_level') && in_array($type, ['text', 'music', 'video', 'voice', 'photo', 'document'], true)) {
        [$dk, $changed] = btn_decorate($keys, $connection, btn_level()); if ($changed) $keys = $dk;
    }
    $lastStatus = time();
    while (time() - $startedAt < OVB_BUDGET) {
        // paused or stopped from the buttons?
        $s = $connection->query("SELECT state FROM `send_list` WHERE id=$sendId")->fetch_row();
        if (!$s || (int)$s[0] !== 1) break 2;
        $stmt = $connection->prepare("SELECT `userid` FROM `users` WHERE $ovWhere ORDER BY `id` LIMIT " . OVB_RATE . " OFFSET ?");
        $stmt->bind_param("i", $offset); $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        if (!$rows) {   // finished
            $ovMeta = array_merge(ov_send_meta($sendId), array_intersect_key($ovMeta, array_flip(['ok', 'fail', 'blocked', 'done'])));
            $ovMeta['end'] = time(); ov_send_meta_put($sendId, $ovMeta);
            ovb_status($sendId, $type, $ovMeta, 'end');
            $connection->query("DELETE FROM `send_list` WHERE `id` = $sendId");
            continue 2;
        }
        $t0 = microtime(true);
        $calls = [];
        foreach ($rows as $i => $u) {
            if ($ovTarget === 'left' && !ov_user_left_channel($u['userid'])) continue;
            $calls[$i] = ovb_call($type, $info, $u['userid'], $keys);
        }
        $res = $calls ? ovb_multi($calls) : [];
        // Telegram asked to slow down: wait, then send those again
        $retry = 0; $again = [];
        foreach ($res as $i => $r) if (is_object($r) && empty($r->ok) && (int)($r->error_code ?? 0) === 429) { $retry = max($retry, (int)($r->parameters->retry_after ?? 3)); $again[$i] = $calls[$i]; }
        if ($again) { sleep(min(30, max(1, $retry))); foreach (ovb_multi($again) as $i => $r) $res[$i] = $r; }
        $pins = [];
        foreach ($res as $i => $r) {
            if (!empty($r->ok)) { $ovMeta['ok'] = (int)($ovMeta['ok'] ?? 0) + 1; if ((!empty($ovMeta['pin']) || ($type === 'webhtml' && !empty((json_decode((string)$info['text'], true) ?: [])['pin']))) && isset($r->result->message_id)) $pins[] = ['pinChatMessage', ['chat_id' => $calls[$i][1]['chat_id'], 'message_id' => $r->result->message_id, 'disable_notification' => true]]; }
            else { $ovMeta['fail'] = (int)($ovMeta['fail'] ?? 0) + 1; if (is_object($r) && (int)($r->error_code ?? 0) === 403) $ovMeta['blocked'] = (int)($ovMeta['blocked'] ?? 0) + 1; }
        }
        if ($pins) ovb_multi($pins);
        $offset += count($rows);
        $ovMeta['done'] = (int)($ovMeta['done'] ?? 0) + count($rows);
        $connection->query("UPDATE `send_list` SET `offset` = $offset WHERE `id` = $sendId");
        ov_send_meta_put($sendId, array_merge(ov_send_meta($sendId), array_intersect_key($ovMeta, array_flip(['ok', 'fail', 'blocked', 'done']))));
        if (time() - $lastStatus >= 4) { $lastStatus = time(); ovb_status($sendId, $type, ov_send_meta($sendId), 'run'); }
        // ~OVB_RATE a second (pins count too)
        $need = (count($calls) + count($pins)) / OVB_RATE;
        $spent = microtime(true) - $t0;
        if ($spent < $need) usleep((int)(($need - $spent) * 1e6));
    }
    if (time() - $startedAt >= OVB_BUDGET) { ovb_status($sendId, $type, ov_send_meta($sendId), 'run'); break; }
}
flock($ovLock, LOCK_UN);
