<?php
/**
 * v50: moving bots between servers («انتقال ربات‌ها»), as background jobs.
 * For each bot: pack it on its server → unpack on the target (not answered there yet) → compare row counts →
 * point the webhook to the target → mark the old copy «moved» (old links follow the bot). The old copy stays 7 days for «برگشت».
 * Jobs: <data>/moves/jobs/<id>.json
 */
require_once __DIR__ . '/master.php';
require_once __DIR__ . '/nodes.php';

function mv_dir() { $d = rtrim(overal_conf('data_dir'), '/') . '/moves/jobs'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
function mv_get($id) { $f = mv_dir() . '/' . preg_replace('/[^a-f0-9]/', '', $id) . '.json'; return is_file($f) ? json_decode((string)file_get_contents($f), true) : null; }
function mv_save(array $j) { $j['upd'] = time(); file_put_contents(mv_dir() . '/' . $j['id'] . '.json.tmp', json_encode($j, JSON_UNESCAPED_UNICODE)); rename(mv_dir() . '/' . $j['id'] . '.json.tmp', mv_dir() . '/' . $j['id'] . '.json'); }
function mv_list($n = 20)
{
    $fs = glob(mv_dir() . '/*.json') ?: [];
    usort($fs, fn($a, $b) => filemtime($b) <=> filemtime($a));
    return array_values(array_filter(array_map(fn($f) => json_decode((string)file_get_contents($f), true), array_slice($fs, 0, $n))));
}
/** A bot already waiting in an unfinished job? */
function mv_busy($tid)
{
    foreach (mv_list(30) as $j) if (in_array($j['state'], ['queued', 'running'], true)) foreach ($j['items'] as $it) if ((int)$it['t'] === (int)$tid && !in_array($it['state'], ['done', 'failed', 'skipped', 'rolledback'], true)) return true;
    return false;
}

function mv_create(array $ids, $to, $by, $kind = 'move')
{
    $items = [];
    foreach ($ids as $tid) {
        $t = tenant_get((int)$tid);
        if (!$t || $t['status'] === 'deleted') continue;
        $items[] = ['t' => (int)$t['id'], 'name' => tenant_display_name($t), 'from' => (int)$t['node_id'], 'to' => (int)$to, 'state' => 'wait', 'msg' => '', 'steps' => []];
    }
    if (!$items) throw new RuntimeException('هیچ رباتی انتخاب نشده.');
    $j = ['id' => bin2hex(random_bytes(8)), 'kind' => $kind, 'to' => (int)$to, 'by' => $by, 'at' => time(), 'state' => 'queued', 'items' => $items];
    mv_save($j);
    return $j;
}
function mv_launch($id)
{
    $php = PHP_BINDIR . '/php';
    if (!is_executable($php)) $php = '/usr/bin/php';
    $ini = '';
    if (($v = ini_get('mysqli.default_socket')) !== false && $v !== '') $ini = ' -d ' . escapeshellarg("mysqli.default_socket=$v");
    if (function_exists('exec') && is_executable($php)) {
        exec('nohup ' . escapeshellarg($php) . $ini . ' ' . escapeshellarg(__DIR__ . '/move_worker.php') . ' ' . escapeshellarg($id) . ' >> ' . escapeshellarg(mv_dir() . '/' . $id . '.log') . ' 2>&1 &', $o, $c);
        if ($c === 0) return;
    }
    if (function_exists('fastcgi_finish_request')) { register_shutdown_function(function () use ($id) { ignore_user_abort(true); set_time_limit(0); mv_run($id); }); return; }
    set_time_limit(0); mv_run($id);
}

/** The worker: one bot after another. */
function mv_run($id)
{
    $j = mv_get($id);
    if (!$j || $j['state'] === 'done') return;
    $j['state'] = 'running'; mv_save($j);
    foreach ($j['items'] as $i => $it) {
        if ($it['state'] !== 'wait') continue;
        $step = function ($state, $msg = '') use (&$j, $i) { $j['items'][$i]['state'] = $state; $j['items'][$i]['msg'] = $msg; $j['items'][$i]['steps'][] = [$state, time()]; mv_save($j); };
        try {
            $res = mv_one($it, $step);
            $j['items'][$i] = array_merge($j['items'][$i], $res);
            $step($res['state'] ?? 'done', $res['msg'] ?? '');
        } catch (Throwable $e) {
            $step('failed', $e->getMessage());
            tenant_log($it['t'], 'move_failed', node_name($it['from']) . ' → ' . node_name($it['to']) . ': ' . $e->getMessage());
        }
        $j = mv_get($id) ?: $j;
    }
    $states = array_column($j['items'], 'state');
    $j['state'] = in_array('failed', $states, true) ? (count(array_unique($states)) > 1 ? 'partial' : 'failed') : 'done';
    $j['end'] = time();
    mv_save($j);
    node_alert('🚚 انتقال ربات‌ها تمام شد: ' . count(array_filter($states, fn($s) => $s === 'done' || $s === 'rolledback')) . ' موفق، ' . count(array_filter($states, fn($s) => $s === 'failed')) . ' ناموفق، به «' . node_name($j['to']) . '».');
}

/** Moves one bot. $step(state, message) reports progress. */
function mv_one(array $it, callable $step)
{
    $t = tenant_get($it['t']);
    if (!$t) throw new RuntimeException('ربات پیدا نشد.');
    $from = (int)$t['node_id']; $to = (int)$it['to'];
    if ($from === $to) return ['state' => 'skipped', 'msg' => 'همین حالا روی «' . node_name($to) . '» است.'];
    if ($to && !node_get($to)) throw new RuntimeException('سرور مقصد پیدا نشد.');
    if ($from && !node_get($from)) throw new RuntimeException('سرور فعلی ربات پیدا نشد.');

    $step('export', 'بسته‌بندی اطلاعات روی «' . node_name($from) . '»');
    $exp = node_exec($from, 'export', ['id' => $t['id']], 600);
    $src = (array)($exp['counts'] ?? []);

    $step('import', 'انتقال و بازگردانی روی «' . node_name($to) . '» (' . round(($exp['size'] ?? 0) / 1048576, 1) . ' MB)');
    $p = ['id' => $t['id'], 'row' => node_tenant_payload($t), 'url' => $exp['url']];
    if (!$from && !$to) throw new RuntimeException('مبدا و مقصد یکی است.');
    $revert = function () use ($t, $from, $to) { if (!$to) overal_q("UPDATE tenants SET node_id=?, moved_at=NULL WHERE id=?", 'ii', $from, $t['id']); };
    try { $imp = node_exec($to, 'import', $p, 900); } catch (Throwable $e) { $revert(); throw $e; }

    $step('verify', 'مقایسه تعداد کاربران، سفارش‌ها و پرداخت‌ها');
    $dst = node_exec($to, 'counts', ['id' => $t['id']], 60);
    $bad = [];
    foreach (['users', 'orders_list', 'pays', 'server_info', 'server_plans'] as $k) if ((int)($src[$k] ?? -1) !== (int)($dst[$k] ?? -2)) $bad[] = $k . ' ' . ($src[$k] ?? '?') . '≠' . ($dst[$k] ?? '?');
    if ($bad) {
        try { if ($to) node_exec($to, 'drop', ['id' => $t['id']]); } catch (Throwable $e) {}
        $revert();
        throw new RuntimeException('اطلاعات کامل منتقل نشد (' . implode('، ', $bad) . ')؛ ربات روی سرور قبلی ماند و چیزی عوض نشد.');
    }

    $step('switch', 'وصل کردن ربات به سرور جدید');
    try { node_exec($to, 'activate', ['id' => $t['id']], 60); } catch (Throwable $e) { $revert(); throw $e; }
    $toBase = $to ? rtrim(node_get($to)['base_url'], '/') . '/t/' . (int)$t['id'] . '/' : overal_conf('base_url') . 't/' . (int)$t['id'] . '/';
    if ($from) { try { node_exec($from, 'deactivate', ['id' => $t['id'], 'to' => $toBase], 30); } catch (Throwable $e) { /* the webhook already points to the new server */ } }
    overal_q("UPDATE tenants SET node_id=?, moved_at=NULL, moved_url='' WHERE id=?", 'ii', $to, $t['id']);
    if (!$from) overal_q("UPDATE tenants SET moved_url=? WHERE id=?", 'si', $toBase, $t['id']);
    tenant_log($t['id'], 'moved', node_name($from) . ' → ' . node_name($to) . ' · کاربران ' . ($src['users'] ?? '?') . ' · سفارش‌ها ' . ($src['orders_list'] ?? '?'));
    return ['state' => 'done', 'msg' => 'روی «' . node_name($to) . '» فعال شد · ' . ($src['users'] ?? 0) . ' کاربر · ' . ($src['orders_list'] ?? 0) . ' سفارش', 'src' => $src, 'dst' => $dst, 'done_at' => time(), 'old' => $from];
}

/** «برگشت»: moves the bot back with its newest data; if the new server is unreachable, wakes the old copy (data since the move is then lost). */
function mv_rollback($jobId, $tid, $by)
{
    $j = mv_get($jobId);
    if (!$j) throw new RuntimeException('این انتقال پیدا نشد.');
    $it = null; foreach ($j['items'] as $x) if ((int)$x['t'] === (int)$tid) $it = $x;
    if (!$it || $it['state'] !== 'done') throw new RuntimeException('فقط انتقال‌های موفق برگشت دارند.');
    if (!empty($it['cleaned'])) throw new RuntimeException('نسخه قبلی این ربات پاک شده؛ برای برگرداندن، یک انتقال جدید بسازید.');
    $t = tenant_get($tid);
    $old = (int)$it['old'];
    try {
        node_exec((int)$t['node_id'], 'counts', ['id' => $tid], 15);
        $nj = mv_create([$tid], $old, $by, 'rollback');
        mv_launch($nj['id']);
        return 'ربات با آخرین اطلاعاتش به «' . node_name($old) . '» برمی‌گردد.';
    } catch (Throwable $e) {
        // the new server is down: wake the old copy
        node_exec($old, 'activate', ['id' => $tid], 60);
        overal_q("UPDATE tenants SET node_id=?, moved_at=NULL, moved_url='' WHERE id=?", 'ii', $old, $tid);
        foreach ($j['items'] as $k => $x) if ((int)$x['t'] === (int)$tid) { $j['items'][$k]['state'] = 'rolledback'; $j['items'][$k]['msg'] = 'نسخه قبلی دوباره فعال شد (سرور جدید جواب نداد)'; }
        mv_save($j);
        tenant_log($tid, 'move_rollback', 'old copy on ' . node_name($old));
        return 'سرور جدید جواب نداد؛ نسخه قبلی روی «' . node_name($old) . '» دوباره فعال شد. اطلاعات بعد از انتقال روی آن نیست.';
    }
}
/** Removes the old copy of a moved bot (also done by cron 7 days after the move). */
function mv_cleanup($jobId, $tid)
{
    $j = mv_get($jobId);
    foreach ($j['items'] ?? [] as $k => $x) {
        if ((int)$x['t'] !== (int)$tid || $x['state'] !== 'done' || !empty($x['cleaned'])) continue;
        $t = tenant_get($tid);
        if ((int)$t['node_id'] === (int)$x['old']) throw new RuntimeException('ربات الان روی همان سرور است؛ چیزی پاک نشد.');
        if ((int)$x['old']) node_exec($x['old'], 'drop', ['id' => $tid], 120);
        else { tenant_db_drop($tid); rrmdir(rtrim(overal_conf('data_dir'), '/') . '/t' . (int)$tid); }
        $j['items'][$k]['cleaned'] = time();
        mv_save($j);
        tenant_log($tid, 'move_cleanup', node_name($x['old']));
    }
}
function mv_cron_cleanup()
{
    foreach (mv_list(60) as $j) foreach ($j['items'] as $x) if ($x['state'] === 'done' && empty($x['cleaned']) && (int)($x['done_at'] ?? time()) < time() - 7 * 86400) { try { mv_cleanup($j['id'], $x['t']); } catch (Throwable $e) {} }
}
