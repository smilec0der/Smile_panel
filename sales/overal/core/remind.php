<?php
/**
 * v50: subscription reminders for bot owners, grace period and automatic lock («یادآوری و تعلیق» in the main panel).
 * Config: overal_settings REMIND = {days:[7,3,1], grace:0, msg_before, msg_grace, msg_locked, renew_url, backup:1}
 * tenants.warned keeps which reminders were sent for the current period (",7,3,g1,"), cleared on renew.
 */
require_once __DIR__ . '/master.php';

function remind_defaults()
{
    return ['days' => [7, 3, 1], 'grace' => 0, 'backup' => 1, 'renew_url' => '',
        'msg_before' => "⏰ {days} روز تا پایان اشتراک ربات «{bot}» باقی مانده است.\n📅 پایان: {date}\n\nبرای اینکه ربات قطع نشود، اشتراک را تمدید کنید.{support}",
        'msg_grace' => "⛔️ اشتراک ربات «{bot}» تمام شده است.\n⏳ ربات فقط {grace} روز دیگر کار می‌کند و بعد خودکار متوقف می‌شود.\n\nبرای تمدید همین حالا اقدام کنید.{support}",
        'msg_locked' => "⛔️ اشتراک ربات «{bot}» به پایان رسید و ربات غیرفعال شد.\n🔄 با تمدید اشتراک، ربات همان لحظه دوباره فعال می‌شود.{support}"];
}
function remind_cfg()
{
    static $c = null;
    if ($c === null) {
        $s = json_decode((string)overal_setting('REMIND', ''), true) ?: [];
        $c = array_merge(remind_defaults(), $s);
        $c['days'] = array_values(array_unique(array_filter(array_map('intval', (array)$c['days']), fn($d) => $d >= 0 && $d <= 60)));
        rsort($c['days']);
        $c['grace'] = max(0, min(30, (int)$c['grace']));
    }
    return $c;
}
/** Days a bot keeps working after its expiry date (the main server's setting; a node gets it with each bot row). */
function remind_grace_days()
{
    static $g = null;
    if ($g === null) {
        $s = overal_setting('REMIND', '');
        $g = $s !== '' && $s !== null ? (int)(json_decode((string)$s, true)['grace'] ?? 0) : (int)overal_setting('GRACE_DAYS', '0');
        $g = max(0, min(30, $g));
    }
    return $g;
}
function remind_text($tpl, $t, array $extra = [])
{
    if (!function_exists('jdate')) require_once __DIR__ . '/../settings/jdf.php';
    $support = overal_conf('support') ?: '';
    $plan = (int)($t['plan_id'] ?? 0) ? (overal_q("SELECT title FROM plans WHERE id=?", 'i', (int)$t['plan_id'])[0]['title'] ?? '') : '';
    return strtr($tpl, array_merge(['{bot}' => tenant_display_name($t), '{date}' => jdate('Y/m/d', strtotime($t['expires_at'])), '{plan}' => $plan,
        '{support}' => $support ? "\n\n👤 پشتیبانی: {$support}" : '', '{days}' => '', '{grace}' => (string)remind_cfg()['grace']], $extra));
}
function remind_send($t, $text)
{
    $c = remind_cfg();
    $p = ['chat_id' => $t['admin_id'], 'text' => $text];
    if (preg_match('~^https?://~', (string)$c['renew_url'])) $p['reply_markup'] = json_encode(['inline_keyboard' => [[['text' => '🔄 تمدید اشتراک', 'url' => $c['renew_url']]]]]);
    return tg($t['bot_token'], 'sendMessage', $p);
}

function remind_cron($now)
{
    $c = remind_cfg();
    foreach (overal_q("SELECT * FROM tenants WHERE `status`='active'") ?: [] as $t) {
        $exp = strtotime($t['expires_at']);
        $left = $exp - $now;
        $warned = array_filter(explode(',', (string)$t['warned']), 'strlen');
        $mark = function ($k) use (&$warned, $t) { $warned[] = $k; overal_q("UPDATE tenants SET warned=? WHERE id=?", 'si', ',' . implode(',', array_unique($warned)) . ',', $t['id']); };
        // v66: three days before the end, the owner gets a backup of their app (accounts, servers, resellers, looks)
        if ($left > 0 && $left <= 3 * 86400 && !in_array('appbk', $warned, true) && tenant_feature('app', $t) && !(int)$t['node_id']) {
            require_once __DIR__ . '/backup.php';
            try { backup_app_send_to_owner($t['id'], "📱 بکاپ اپلیکیشن اختصاصی شما (حساب‌ها، دستگاه‌ها، سرورها، نماینده‌ها و ظاهر).\nاشتراک ربات رو به پایان است؛ این فایل را نگه دارید. بعد از تمدید یا روی ربات جدید، از پنل ← برنامه اختصاصی ← ساخت و انتشار ← پشتیبان برمی‌گردد."); tenant_log($t['id'], 'backup_sent', 'app before expire'); }
            catch (Throwable $e) { tenant_log($t['id'], 'backup_failed', 'app: ' . $e->getMessage()); }
            $mark('appbk');
        }
        if ($left > 0) {
            foreach ($c['days'] as $d) {
                if ($d === 0 || $left > $d * 86400) continue;
                if (in_array((string)$d, $warned, true)) break;
                $r = remind_send($t, remind_text($c['msg_before'], $t, ['{days}' => (string)max(1, (int)ceil($left / 86400))]));
                foreach ($c['days'] as $d2) if ($d2 >= $d) $warned[] = (string)$d2;
                $mark((string)$d);
                tenant_log($t['id'], 'remind', "d={$d}" . (empty($r['ok']) ? ' (نرسید)' : ''));
                break;
            }
            continue;
        }
        $graceEnd = $exp + $c['grace'] * 86400;
        if ($now < $graceEnd) {
            $k = 'g' . (int)floor(($now - $exp) / 86400);
            if (!in_array($k, $warned, true)) {
                $r = remind_send($t, remind_text($c['msg_grace'], $t, ['{grace}' => (string)max(1, (int)ceil(($graceEnd - $now) / 86400))]));
                $mark($k);
                tenant_log($t['id'], 'remind', "grace {$k}" . (empty($r['ok']) ? ' (نرسید)' : ''));
            }
            continue;
        }
        // grace is over: lock (and send the owner a full backup, as before)
        if (!empty($t['backup_on_expire']) && !empty($c['backup']) && !(int)$t['node_id']) {
            require_once __DIR__ . '/backup.php';
            try { backup_send_to_owner($t['id'], "🗂 بکاپ کامل ربات شما (دیتابیس ربات و پنل x-ui) در لحظه پایان اشتراک.\nاین فایل را نگه دارید."); tenant_log($t['id'], 'backup_sent', 'on expire'); }
            catch (Throwable $e) { tenant_log($t['id'], 'backup_failed', $e->getMessage()); }
            if (tenant_feature('app', $t)) { try { backup_app_send_to_owner($t['id'], "📱 بکاپ اپلیکیشن اختصاصی شما در لحظه پایان اشتراک."); } catch (Throwable $e) {} }
        }
        overal_q("UPDATE tenants SET `status`='expired' WHERE id=?", 'i', $t['id']);
        remind_send($t, remind_text($c['msg_locked'], $t));
        tenant_log($t['id'], 'expired');
    }
}

/** Numbers for the page: reminders of the last 7 days and how many renewed after one. */
function remind_stats()
{
    $sent = overal_q("SELECT tenant_id, MIN(created_at) at FROM activity_log WHERE `action`='remind' AND created_at > NOW() - INTERVAL 7 DAY GROUP BY tenant_id") ?: [];
    $renewed = 0;
    foreach ($sent as $r) if (overal_q("SELECT 1 FROM orders WHERE tenant_id=? AND kind='extend' AND created_at >= ? LIMIT 1", 'is', $r['tenant_id'], $r['at'])) $renewed++;
    $g = remind_cfg()['grace'];
    $inGrace = (int)(overal_q("SELECT COUNT(*) c FROM tenants WHERE `status`='active' AND expires_at < NOW() AND expires_at > NOW() - INTERVAL ? DAY", 'i', $g)[0]['c'] ?? 0);
    $locked = (int)(overal_q("SELECT COUNT(*) c FROM activity_log WHERE `action`='expired' AND created_at > NOW() - INTERVAL 7 DAY")[0]['c'] ?? 0);
    $total = (int)(overal_q("SELECT COUNT(*) c FROM activity_log WHERE `action`='remind' AND created_at > NOW() - INTERVAL 7 DAY")[0]['c'] ?? 0);
    return ['sent' => $total, 'bots' => count($sent), 'renewed' => $renewed, 'grace' => $inGrace, 'locked' => $locked];
}
