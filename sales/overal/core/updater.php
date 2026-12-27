<?php
/**
 * Project updates from the admin panel.
 * The panel uploads the package; the root helper (overal-ctl update) checks it and runs the
 * installer outside php-fpm. Status and log are written by root to /var/log/overal-update.
 */
require_once __DIR__ . '/sysinfo.php';

const UPD_LOG_DIR = '/var/log/overal-update';

function upd_dir()
{
    $d = rtrim((string)overal_conf('data_dir'), '/') . '/updates';
    if (!is_dir($d)) @mkdir($d, 0770, true);
    return $d;
}

function upd_current_version() { return trim((string)@file_get_contents(__DIR__ . '/../VERSION')) ?: '?'; }

/** Can the installed root helper run updates? (installations older than v7 cannot) */
function upd_ctl_ready()
{
    $c = @file_get_contents(OVERAL_CTL);
    return is_string($c) && strpos($c, 'update)') !== false;
}

/**
 * Check an uploaded zip. Returns [ok, message, version].
 * It must be an SmileXray package (overal/bot.php, overal/core/master.php, overal/install-overal.sh).
 */
function upd_check_zip($path)
{
    if (!class_exists('ZipArchive')) return [true, '', '?'];          // the root helper checks it again
    $z = new ZipArchive();
    if ($z->open($path) !== true) return [false, 'این فایل zip سالم نیست.', null];
    $need = ['overal/bot.php', 'overal/core/master.php', 'overal/install-overal.sh'];
    foreach ($need as $n) if ($z->locateName($n) === false) { $z->close(); return [false, 'این فایل، بسته آپدیت SmileXray نیست (فایل‌های اصلی پروژه داخلش پیدا نشد).', null]; }
    $ver = preg_replace('/\D/', '', (string)$z->getFromName('overal/VERSION')) ?: '?';
    $z->close();
    return [true, '', $ver];
}

/** Status of the last update: state idle|running|done, exit code, version, started/finished time. */
function upd_status()
{
    $raw = trim((string)@file_get_contents(UPD_LOG_DIR . '/status'));
    if ($raw === '') return ['state' => 'idle'];
    $p = explode(' ', $raw);
    if ($p[0] === 'running') return ['state' => 'running', 'version' => ltrim($p[1] ?? '', 'v'), 'started' => (int)($p[2] ?? 0)];
    if ($p[0] === 'done') return ['state' => 'done', 'code' => (int)($p[1] ?? 1), 'version' => ltrim($p[2] ?? '', 'v'), 'finished' => (int)($p[3] ?? 0)];
    return ['state' => 'idle'];
}

/** Last lines of the installer log, without colour codes. */
function upd_log_tail($lines = 80)
{
    $f = UPD_LOG_DIR . '/update.log';
    if (!is_readable($f)) return '';
    $size = filesize($f);
    $h = fopen($f, 'r');
    if ($size > 65536) fseek($h, -65536, SEEK_END);
    $txt = stream_get_contents($h);
    fclose($h);
    $txt = preg_replace('/\x1b\[[0-9;]*[A-Za-z]|\x1b\(B|\r/', '', (string)$txt);
    $arr = explode("\n", rtrim($txt));
    return implode("\n", array_slice($arr, -$lines));
}

/** Installer milestones, in order, matched against its log. */
const UPD_STEPS = [
    ['Packages ready', 'نصب و بررسی پیش‌نیازها'],
    ['Code installed', 'جایگزینی کد پروژه (نسخه قبلی بکاپ می‌شود)'],
    ['Server control helper installed', 'نصب ابزار کنترل سرور'],
    ['migrations done', 'به‌روزرسانی دیتابیس'],
    ['Web server and SSL ready', 'وب‌سرور و SSL'],
    ['Central cron set', 'زمان‌بندی‌ها (کران)'],
    ['ready =====', 'پایان و بررسی سلامت'],
];

function upd_progress($log)
{
    $done = 0;
    foreach (UPD_STEPS as $i => [$mark]) {
        if (preg_match('/' . preg_quote($mark, '/') . '/', $log)) $done = $i + 1;
    }
    return $done;
}

/** Bring one bot up to date: database tables, Telegram webhook (pending messages kept), name. */
function upd_refresh_bot($t)
{
    $steps = [];
    $steps['db'] = tenant_db_upgrade($t['id']) ? true : 'دیتابیس ربات در دسترس نیست';
    $wh = tenant_set_webhook($t, false);
    $steps['webhook'] = !empty($wh['ok']) ? true : ($wh['description'] ?? 'خطا');
    if (!empty($wh['ok'])) {
        tenant_refresh_name($t);
        $info = tg($t['bot_token'], 'getWebhookInfo');
        $last = $info['result']['last_error_message'] ?? '';
        $steps['check'] = $last === '' || ($info['result']['last_error_date'] ?? 0) < time() - 600 ? true : $last;
    } else {
        $steps['check'] = 'وبهوک تنظیم نشد';
    }
    $ok = !in_array(false, array_map(function ($v) { return $v === true; }, $steps), true);
    return [$ok, $steps];
}
