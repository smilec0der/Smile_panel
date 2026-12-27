<?php
/**
 * Restores that run in the background, so a big backup never hits the web server timeout.
 * The panel creates a job (source + mode), a CLI worker runs it and writes its progress to
 * data_dir/jobs/{id}.json; the panel polls that file and shows the steps.
 */
require_once __DIR__ . '/restore.php';

const RJ_STEPS = ['upload', 'load', 'snapshot', 'copy', 'finish'];

function rj_dir()
{
    $d = rtrim((string)overal_conf('data_dir'), '/') . '/jobs';
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}
function rj_valid_id($id) { return is_string($id) && preg_match('/^[a-f0-9]{16}$/', $id); }
function rj_path($id) { return rj_dir() . '/' . $id . '.json'; }

function rj_get($id)
{
    if (!rj_valid_id($id)) return null;
    $j = json_decode((string)@file_get_contents(rj_path($id)), true);
    return is_array($j) ? $j : null;
}
function rj_save(array $job)
{
    $job['updated'] = time();
    $tmp = rj_path($job['id']) . '.tmp';
    file_put_contents($tmp, json_encode($job, JSON_UNESCAPED_UNICODE));
    rename($tmp, rj_path($job['id']));
    return $job;
}

/** The job currently linked to a bot (running, or finished in the last 10 minutes). */
function rj_current($tenantId)
{
    $id = trim((string)@file_get_contents(rj_dir() . '/t' . (int)$tenantId . '.current'));
    $j = $id ? rj_get($id) : null;
    if (!$j) return null;
    if (in_array($j['state'], ['queued', 'running'], true) && $j['updated'] < time() - 900) {   // worker died
        $j['state'] = 'error'; $j['error'] = 'بازگردانی متوقف شد (پردازش پس‌زمینه پاسخ نداد). دوباره امتحان کنید.';
        rj_save($j);
    }
    if (!in_array($j['state'], ['queued', 'running'], true) && $j['updated'] < time() - 600) return null;
    return $j;
}

/**
 * Create a job. $src: ['kind' => 'file', 'file' => uploaded tmp path, 'name' => original name] or ['kind' => 'bot', 'tenant' => id].
 * $opts: mode merge|replace, notify bool, origin restore|create.
 */
function rj_create($tenantId, array $src, array $opts)
{
    $cur = rj_current($tenantId);
    if ($cur && in_array($cur['state'], ['queued', 'running'], true)) throw new RuntimeException('یک بازگردانی دیگر برای این ربات در حال اجراست؛ صبر کنید تا تمام شود.');
    $id = bin2hex(random_bytes(8));
    $job = ['id' => $id, 'tenant' => (int)$tenantId, 'mode' => $opts['mode'] === 'replace' ? 'replace' : 'merge', 'notify' => !empty($opts['notify']),
            'origin' => $opts['origin'] ?? 'restore', 'state' => 'queued', 'step' => 'load', 'pct' => 0, 'detail' => '', 'error' => '',
            'summary' => '', 'created' => time(), 'kind' => $src['kind']];
    if ($src['kind'] === 'file') {
        $dest = rj_dir() . '/' . $id . '.upload';
        if (!(is_uploaded_file($src['file']) ? move_uploaded_file($src['file'], $dest) : rename($src['file'], $dest))) throw new RuntimeException('ذخیره فایل بکاپ روی سرور ممکن نشد.');
        $job['file'] = $dest; $job['label'] = basename((string)$src['name']); $job['size'] = filesize($dest);
    } else {
        $s = tenant_get((int)$src['tenant']);
        if (!$s || (int)$s['id'] === (int)$tenantId) throw new RuntimeException('ربات قبلی را از لیست انتخاب کنید.');
        $job['src_tenant'] = (int)$s['id']; $job['label'] = '@' . $s['bot_username']; $job['src_status'] = $s['status'];
    }
    rj_save($job);
    file_put_contents(rj_dir() . '/t' . (int)$tenantId . '.current', $id);
    return $job;
}

/** Start the worker in the background; runs it in this request only when that is impossible. */
function rj_launch($id)
{
    $php = PHP_BINDIR . '/php';
    if (!is_executable($php)) $php = '/usr/bin/php';
    $can = function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true) && is_executable($php);
    if ($can) {
        $ini = '';
        foreach (['mysqli.default_socket'] as $k) if (($v = ini_get($k)) !== false && $v !== '') $ini .= ' -d ' . escapeshellarg("$k=$v");
        $cmd = 'nohup ' . escapeshellarg($php) . $ini . ' ' . escapeshellarg(__DIR__ . '/restore_worker.php') . ' ' . escapeshellarg($id)
             . ' >> ' . escapeshellarg(rj_dir() . '/' . $id . '.log') . ' 2>&1 &';
        exec($cmd, $o, $code);
        if ($code === 0) return true;
    }
    // fallback: finish the HTTP answer first when possible, then work
    if (function_exists('fastcgi_finish_request')) {
        register_shutdown_function(function () use ($id) { ignore_user_abort(true); set_time_limit(0); rj_run($id); });
        return true;
    }
    set_time_limit(0);
    rj_run($id);
    return true;
}

/** Do the work of a job (called by the worker). */
function rj_run($id)
{
    $job = rj_get($id);
    if (!$job || $job['state'] !== 'queued') return;
    $job['state'] = 'running'; $job['step'] = 'load'; $job['started'] = time();
    $job = rj_save($job);
    $GLOBALS['RS_PROGRESS'] = function ($stage, $pct, $detail) use (&$job) {
        $job['step'] = $stage;
        if ($pct !== null) $job['pct'] = $pct;
        $job['detail'] = $detail;
        $job = rj_save($job);
    };
    $srcDb = null; $temp = false;
    try {
        $t = tenant_get($job['tenant']);
        if (!$t || $t['status'] === 'deleted') throw new RuntimeException('ربات مقصد پیدا نشد.');
        if ($job['kind'] === 'file') {
            $job['detail'] = $job['label']; $job = rj_save($job);
            $srcDb = restore_load_upload($job['file'], $job['label']);
            $temp = true;
        } else {
            $srcDb = tenant_db_name($job['src_tenant']);
        }
        $res = restore_run($job['tenant'], $srcDb, $job['mode']);
        $job['step'] = 'finish'; $job['pct'] = 100; $job['detail'] = ''; $job = rj_save($job);

        if ($temp) master_db()->query("DROP DATABASE IF EXISTS `{$srcDb}`");
        // a deleted bot whose data was moved into another bot leaves the list
        if (!empty($job['src_tenant']) && ($job['src_status'] ?? '') === 'deleted') {
            tenant_db_drop($job['src_tenant']);
            rrmdir(overal_conf('data_dir') . '/t' . (int)$job['src_tenant']);
            overal_q("DELETE FROM tenants WHERE id=?", 'i', $job['src_tenant']);
        }
        $summary = restore_summary($res, $job['mode']);
        tenant_log($job['tenant'], 'restore', "{$job['mode']} from {$job['label']}: {$summary}");
        if ($job['notify']) {
            tg($t['bot_token'], 'sendMessage', ['chat_id' => $t['admin_id'], 'text' =>
                "♻️ اطلاعات قبلی ربات شما توسط مدیریت SmileXray بازگردانی شد.\n\n" . ($job['mode'] === 'merge' ? "🔗 روش: ادغام با اطلاعات فعلی (چیزی پاک نشد)" : "🔁 روش: جایگزینی کامل") . "\n📊 {$summary}"]);
        }
        $job['state'] = 'done'; $job['summary'] = $summary; $job['added'] = $res['added']; $job['skipped'] = $res['skipped'];
    } catch (Throwable $e) {
        if ($temp && $srcDb) master_db()->query("DROP DATABASE IF EXISTS `{$srcDb}`");
        tenant_log($job['tenant'], 'restore_fail', mb_substr($e->getMessage(), 0, 300));
        $job['state'] = 'error'; $job['error'] = $e->getMessage();
    }
    unset($GLOBALS['RS_PROGRESS']);
    if (!empty($job['file'])) @unlink($job['file']);
    $job['finished'] = time();
    rj_save($job);
    // old job files
    foreach (glob(rj_dir() . '/*.{json,log}', GLOB_BRACE) ?: [] as $f) if (filemtime($f) < time() - 7 * 86400) @unlink($f);
}

/** What the panel needs to draw the progress. */
function rj_public(array $j)
{
    return ['id' => $j['id'], 'tenant' => $j['tenant'], 'state' => $j['state'], 'step' => $j['step'], 'pct' => (int)$j['pct'], 'detail' => $j['detail'],
            'error' => $j['error'], 'summary' => $j['summary'], 'label' => $j['label'] ?? '', 'mode' => $j['mode'], 'kind' => $j['kind'],
            'size' => $j['size'] ?? 0, 'elapsed' => max(0, (($j['finished'] ?? 0) ?: time()) - ($j['started'] ?? $j['created']))];
}
