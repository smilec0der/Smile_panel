<?php
/** v60: long app jobs started from the owner panel (bulk extra GB / days), run in the background by core/cron_job.php. */
include "../baseInfo.php";
include "../config.php";
$connection->set_charset("utf8mb4");
require_once __DIR__ . '/ov_app.php';
@set_time_limit(0);
$f = app_files_dir() . '/jobs.json';
$fp = fopen($f . '.lock', 'c'); if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) exit;
while (true) {
    $jobs = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    if (!$jobs) break;
    $job = array_shift($jobs); file_put_contents($f, json_encode($jobs));
    if (($job['type'] ?? '') !== 'bulk_ext') continue;
    $ok = 0; $bad = 0; $gb = (int)$job['gb']; $days = (int)$job['days'];
    foreach ((array)$job['ids'] as $x) {
        if (app_order_extend((int)$x[1], $gb, $days)) { $ok++; if ($gb) app_q("UPDATE app_accounts SET gb=gb+? WHERE id=?", 'ii', $gb, (int)$x[0]); } else $bad++;
    }
    $msg = "✅ افزودن گروهی تمام شد: " . $ok . " کاربر" . ($gb ? " +{$gb} گیگ" : '') . ($days ? " +{$days} روز" : '') . ($bad ? " — {$bad} کاربر روی سرور پیدا نشد" : '');
    app_setting_put('APP_JOB_LAST', json_encode(['msg' => $msg, 'at' => time()], JSON_UNESCAPED_UNICODE));
    app_tg($GLOBALS['admin'] ?? '', $msg);
}
flock($fp, LOCK_UN);
