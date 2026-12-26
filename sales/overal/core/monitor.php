<?php
/**
 * v50: «مانیتور ربات‌ها» — health of every bot on every server (webhook, pending updates, last error, activity),
 * checked every 5 minutes by cron; a wrong / missing webhook is fixed by itself (if «تعمیر خودکار» is on).
 * Result: overal_settings MONITOR = {at, bots: {id: {...}}}
 */
require_once __DIR__ . '/master.php';
require_once __DIR__ . '/nodes.php';

function monitor_cfg() { return array_merge(['autofix' => 1, 'alert' => 1], json_decode((string)overal_setting('MONITOR_CFG', ''), true) ?: []); }

/** state: ok | slow | down | token | hook */
function monitor_state(array $i)
{
    if (empty($i['ok'])) return stripos((string)$i['err'], 'unauthorized') !== false || stripos((string)$i['err'], 'not found') !== false ? 'token' : 'down';
    if ($i['url'] === '' || rtrim($i['url'], '/') !== rtrim($i['expect'], '/')) return 'hook';
    $recent = $i['last_error_at'] && $i['last_error_at'] > time() - 900;
    if ($recent && $i['pending'] >= 20) return 'down';
    if ($i['pending'] >= 5 || ($i['last_error_at'] && $i['last_error_at'] > time() - 3600)) return 'slow';
    return 'ok';
}

function monitor_collect($fix = null)
{
    $cfg = monitor_cfg();
    $fix = $fix ?? !empty($cfg['autofix']);
    $prev = json_decode((string)overal_setting('MONITOR', ''), true) ?: [];
    $bots = [];
    $ts = overal_q("SELECT id, node_id FROM tenants WHERE `status`='active' AND moved_at IS NULL") ?: [];
    $by = []; foreach ($ts as $t) $by[(int)$t['node_id']][] = (int)$t['id'];
    foreach ($by as $nid => $ids) {
        try { $r = node_exec($nid, 'webhook_info', ['ids' => $ids], 90); } catch (Throwable $e) { foreach ($ids as $i) $bots[$i] = ['ok' => false, 'err' => 'سرور جواب نداد', 'node_down' => 1, 'url' => '', 'expect' => '', 'pending' => 0, 'last_error' => '', 'last_error_at' => 0, 'seen' => 0, 'hits' => []]; continue; }
        foreach ($r as $tid => $i) $bots[(int)$tid] = $i;
    }
    $alerts = [];
    foreach ($bots as $tid => &$i) {
        $i['state'] = !empty($i['node_down']) ? 'down' : monitor_state($i);
        $i['n'] = 0; foreach ($ts as $t) if ((int)$t['id'] === $tid) $i['n'] = (int)$t['node_id'];
        if ($fix && $i['state'] === 'hook') {
            try { node_exec($i['n'], 'fix_webhook', ['id' => $tid], 30); $i['fixed'] = time(); $i['state'] = 'ok'; tenant_log($tid, 'webhook_autofix', $i['url'] ?: 'empty'); } catch (Throwable $e) {}
        }
        $was = $prev['bots'][$tid]['state'] ?? 'ok';
        if ($was !== $i['state'] && in_array($i['state'], ['down', 'token'], true)) {
            $t = tenant_get($tid);
            $alerts[] = ($i['state'] === 'token' ? '🔑 توکن ربات «' : '🔴 ربات «') . tenant_display_name($t) . '» ' . ($i['state'] === 'token' ? 'باطل شده (مالک ربات توکن را عوض یا ربات را حذف کرده).' : 'جواب نمی‌دهد: ' . ($i['last_error'] ?: $i['err']));
        }
    }
    unset($i);
    overal_setting_put('MONITOR', json_encode(['at' => time(), 'bots' => $bots], JSON_UNESCAPED_UNICODE));
    if ($alerts && !empty($cfg['alert'])) node_alert(implode("\n", array_slice($alerts, 0, 15)));
    return $bots;
}
function monitor_cron() { monitor_collect(); }

/** Recent PHP errors of this server, grouped. */
function monitor_errors($max = 12)
{
    $f = rtrim(overal_conf('data_dir'), '/') . '/php-errors.log';
    if (!is_file($f)) return [];
    $fp = fopen($f, 'r'); $size = filesize($f); fseek($fp, max(0, $size - 200000)); $tail = stream_get_contents($fp); fclose($fp);
    $groups = [];
    foreach (array_reverse(explode("\n", trim($tail))) as $line) {
        if (!preg_match('/^\[([^\]]+)\]\s+PHP\s+([A-Za-z ]+):\s+(.*)$/', $line, $m)) continue;
        $at = strtotime($m[1]); if ($at < time() - 86400) continue;
        $key = preg_replace('/\d+/', '#', mb_substr($m[3], 0, 160));
        if (!isset($groups[$key])) $groups[$key] = ['type' => trim($m[2]), 'msg' => $m[3], 'n' => 0, 'last' => $at];
        $groups[$key]['n']++;
    }
    return array_slice(array_values($groups), 0, $max);
}
