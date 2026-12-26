<?php
/**
 * Central cron (run every minute by the system, as www-data):
 *   * * * * * www-data php /var/www/html/overal-bot/core/cron.php
 * 1) subscription expiry warnings and locking
 * 2) runs each active bot's own cron scripts (in parallel)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/master.php';

$lock = fopen(sys_get_temp_dir() . '/overal-cron.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) exit;   // previous run still going

$now = time();
$support = overal_conf('support') ?: '';
$supportLine = $support ? "\n👤 پشتیبانی: {$support}" : '';

// ---------- 1) expiry (v50: reminder days, grace period and messages set in «یادآوری و تعلیق») ----------
require_once __DIR__ . '/nodes.php';
require_once __DIR__ . '/remind.php';
if (!node_is_node()) remind_cron($now);

// ---------- 1b) remote servers: ping + alert on change ----------
require_once __DIR__ . '/sysinfo.php';
$alertToken = overal_conf('owner_bot_token');
$alertChat = overal_conf('owner_chat_id');
foreach (overal_q("SELECT * FROM servers WHERE active=1") ?: [] as $s) {
    $prev = $s['last_status'];
    [$st, $ms] = srv_check($s);
    if ($alertToken && $alertChat && $prev !== 'unknown' && $prev !== $st) {
        tg($alertToken, 'sendMessage', ['chat_id' => $alertChat, 'text' => $st === 'offline'
            ? "🔴 سرور «{$s['name']}» ({$s['host']}) از دسترس خارج شد."
            : "🟢 سرور «{$s['name']}» ({$s['host']}) دوباره آنلاین شد. پینگ: {$ms}ms"]);
    }
}

// ---------- 2) per-bot jobs ----------
$jobs = ['settings/messageoveral.php', 'settings/rewardReport.php', 'settings/warnusers.php', 'settings/gift2all.php', 'settings/ov_cron.php'];
if ((int)date('i', $now) % 3 === 0) $jobs[] = 'settings/tronChecker.php';
if ((int)date('i', $now) === 0) $jobs[] = 'panel/backupnutif.php';      // x-ui panel backups, hourly

// v50: only bots answered by this server; the main server also keeps its nodes in step and starts scheduled broadcasts
if (!node_is_node()) {
    try { node_cron(); } catch (Throwable $e) { fwrite(STDERR, date('c') . ' nodes: ' . $e->getMessage() . "\n"); }
    require_once __DIR__ . '/bcast.php';
    try { bcast_cron(); } catch (Throwable $e) { fwrite(STDERR, date('c') . ' bcast: ' . $e->getMessage() . "\n"); }
    if (date('H:i', $now) === '04:10') { require_once __DIR__ . '/moves.php'; try { mv_cron_cleanup(); } catch (Throwable $e) {} }
    if ((int)date('i', $now) % 5 === 0) { require_once __DIR__ . '/monitor.php'; try { monitor_cron(); } catch (Throwable $e) { fwrite(STDERR, date('c') . ' monitor: ' . $e->getMessage() . "\n"); } }
}
$active = overal_q("SELECT id FROM tenants WHERE `status`='active' AND expires_at > NOW() - INTERVAL " . remind_grace_days() . " DAY AND node_id=0 AND moved_at IS NULL") ?: [];
// one run at a time: if the previous minute's jobs are still running, skip this minute
$lock = fopen(rtrim((string)overal_conf('data_dir'), '/') . '/cron.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { fwrite(STDERR, date('c') . " previous run still busy, skipped\n"); exit(0); }

// Run every job as its own command-line PHP process (not through php-fpm), a few at a time,
// so slow x-ui panels never take the workers that answer the bots' buttons.
$php = PHP_BINDIR . '/php';
if (!is_executable($php)) $php = '/usr/bin/php';
$concurrency = (int)(overal_conf('cron_concurrency') ?: 4);
$queue = [];
foreach ($active as $t) foreach ($jobs as $j) $queue[] = [(int)$t['id'], $j];
$ini = '';
if (($sock = ini_get('mysqli.default_socket')) !== false && $sock !== '') $ini = ' -d ' . escapeshellarg('mysqli.default_socket=' . $sock);
$procs = [];
$deadline = $now + 58;                       // never overlap the next minute's run
while ($queue || $procs) {
    while ($queue && count($procs) < $concurrency && time() < $deadline) {
        [$tid, $job] = array_shift($queue);
        $cmd = escapeshellarg($php) . $ini . ' ' . escapeshellarg(__DIR__ . '/cron_job.php') . ' ' . $tid . ' ' . escapeshellarg($job);
        $p = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (is_resource($p)) { stream_set_blocking($pipes[2], false); $procs[] = ['p' => $p, 'err' => $pipes[2], 'job' => "t{$tid} {$job}", 'start' => time(), 'out' => '']; }
    }
    if (time() >= $deadline) $queue = [];
    foreach ($procs as $k => $pr) {
        $pr['out'] .= (string)stream_get_contents($pr['err']);
        $procs[$k] = $pr;
        $st = proc_get_status($pr['p']);
        if (!$st['running'] || time() - $pr['start'] > 110) {
            if ($st['running']) { proc_terminate($pr['p'], 9); fwrite(STDERR, date('c') . " killed (too slow) {$pr['job']}\n"); }
            elseif ($st['exitcode'] > 0) fwrite(STDERR, date('c') . " exit {$st['exitcode']} {$pr['job']} " . mb_substr(trim($pr['out']), 0, 300) . "\n");
            fclose($pr['err']);
            proc_close($pr['p']);
            unset($procs[$k]);
        }
    }
    if ($procs) usleep(200000);
}
