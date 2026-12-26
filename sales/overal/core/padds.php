<?php
/**
 * v71: «تبلیغات سراسری» — ads the platform owner puts into EVERY app built by the bot owners (always on; owners cannot turn them off).
 *  - full-screen after connecting (picture / video, countdown, skip) → merged into each app's «iads» list
 *  - banner on the home / account page                                 → merged into each app's «ads» list
 *  - one-line notice at the top of the home page                        → replaces the owner's notice while it runs
 * They ride on what the apps already understand, so apps already installed show them too (no new build needed).
 * Ids reach the app as «p{id}», so shows / clicks / skips are counted here, per ad and per bot.
 */
require_once __DIR__ . '/master.php';

const PAD_KINDS = ['iad' => 'تمام‌صفحه بعد از اتصال', 'banner' => 'بنر صفحه اصلی', 'notice' => 'اطلاعیه بالای صفحه'];
const PAD_TARGETS = ['all' => 'همه', 'sub' => 'مشترک‌ها', 'guest' => 'مهمان‌ها', 'anon' => 'کانفیگ شخصی'];
const PAD_OS = ['all' => 'اندروید و ویندوز', 'android' => 'فقط اندروید', 'windows' => 'فقط ویندوز'];
const PAD_FREQ = ['each' => 'هر بار اتصال', 'day' => 'روزی یک بار', 'hours' => 'هر چند ساعت'];

function pad_dir() { $d = rtrim(overal_conf('data_dir'), '/') . '/padds'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
function pad_url($file) { return rtrim(overal_conf('base_url'), '/') . '/node/pad.php?f=' . rawurlencode($file); }

function pad_schema()
{
    static $done = false; if ($done) return; $done = true;
    $flag = pad_dir() . '/.schema2'; if (is_file($flag)) return;
    $db = master_db();
    $db->query("CREATE TABLE IF NOT EXISTS `platform_ads` (`id` int NOT NULL AUTO_INCREMENT, `kind` varchar(8) NOT NULL DEFAULT 'iad', `title` varchar(120) NOT NULL DEFAULT '',
        `text` varchar(300) NOT NULL DEFAULT '', `media` varchar(20) NOT NULL DEFAULT 'image', `file` varchar(120) NOT NULL DEFAULT '', `url` varchar(255) NOT NULL DEFAULT '', `btn` varchar(40) NOT NULL DEFAULT '',
        `place` varchar(10) NOT NULL DEFAULT 'home', `duration` int NOT NULL DEFAULT 10, `skip_after` int NOT NULL DEFAULT 5, `starts` int NOT NULL DEFAULT 0, `ends` int NOT NULL DEFAULT 0,
        `days` int NOT NULL DEFAULT 127, `h_from` int NOT NULL DEFAULT 0, `h_to` int NOT NULL DEFAULT 24, `freq` varchar(8) NOT NULL DEFAULT 'day', `freq_h` int NOT NULL DEFAULT 6,
        `target` varchar(10) NOT NULL DEFAULT 'all', `os` varchar(10) NOT NULL DEFAULT 'all', `bots` text, `active` tinyint NOT NULL DEFAULT 1, `created` int NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4");
    $db->query("CREATE TABLE IF NOT EXISTS `platform_ad_stats` (`ad` int NOT NULL, `tenant` int NOT NULL, `day` int NOT NULL, `shows` int NOT NULL DEFAULT 0, `clicks` int NOT NULL DEFAULT 0,
        `skips` int NOT NULL DEFAULT 0, PRIMARY KEY (`ad`, `tenant`, `day`), KEY `t` (`tenant`)) DEFAULT CHARSET=utf8mb4");
    @file_put_contents($flag, '1');
}

/** the running ads for one bot (cached a minute; every app asks every 3 minutes) */
function pad_active($tenantId)
{
    static $all = null;
    if ($all === null) {
        $cache = pad_dir() . '/.active.json';
        if (is_file($cache) && filemtime($cache) > time() - 60) $all = json_decode((string)@file_get_contents($cache), true);
        if (!is_array($all)) {
            $all = pad_rows();
            // a bot server (node) gets the list pushed from the main server
            $pushed = json_decode((string)@file_get_contents(pad_dir() . '/.pushed.json'), true);
            if (is_array($pushed)) foreach ($pushed as $r) if (is_array($r) && ((int)($r['ends'] ?? 0) === 0 || (int)($r['ends'] ?? 0) > time())) $all[] = $r;
            @file_put_contents($cache, json_encode($all, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }
    return array_values(array_filter($all, function ($r) use ($tenantId) {
        $b = trim((string)($r['bots'] ?? ''));
        return $b === '' || in_array((string)$tenantId, explode(',', $b), true);
    }));
}
function pad_rows()
{
    try {
        pad_schema();
        $rows = overal_q("SELECT * FROM platform_ads WHERE active=1 AND (ends=0 OR ends>?) ORDER BY id DESC LIMIT 30", 'i', time()) ?: [];
    } catch (Throwable $e) { $rows = []; }
    foreach ($rows as &$r) { $r['src'] = $r['file'] !== '' ? pad_url($r['file']) : ''; unset($r['created']); } unset($r);
    return $rows;
}
function pad_clear_cache() { @unlink(pad_dir() . '/.active.json'); }
/** after every change: the bot servers (nodes) get the same list, so their apps show the ads too */
function pad_push_nodes()
{
    pad_clear_cache();
    if (!function_exists('node_all')) @include_once __DIR__ . '/nodes.php';
    if (!function_exists('node_all')) return;
    $rows = pad_rows();
    foreach (node_all() as $n) { try { node_call($n, 'padds', ['rows' => $rows], 15); } catch (Throwable $e) {} }
}

/** for app_api «cfg»: full-screen ads in the shape the app already reads */
function pad_iads($tenantId)
{
    $out = [];
    foreach (pad_active($tenantId) as $r) {
        if ($r['kind'] !== 'iad' || $r['file'] === '') continue;
        $out[] = ['id' => 'p' . $r['id'], 'kind' => $r['media'], 'file' => 'pad_' . $r['file'], 'url' => $r['url'], 'btn' => $r['btn'], 'duration' => (int)$r['duration'],
            'skip_after' => (int)$r['skip_after'], 'starts' => (int)$r['starts'], 'ends' => (int)$r['ends'], 'days' => (int)$r['days'], 'h_from' => (int)$r['h_from'], 'h_to' => (int)$r['h_to'],
            'freq' => $r['freq'], 'freq_h' => (int)$r['freq_h'], 'target' => $r['target'], 'reseller_id' => 0, 'os' => $r['os'],
            'prio' => 1000,   // always before the bot owner's own ads
            'src' => $r['src'] ?? pad_url($r['file'])];
    }
    return $out;
}
function pad_banners($tenantId, $os)
{
    $out = [];
    foreach (pad_active($tenantId) as $r) {
        if ($r['kind'] !== 'banner' || ($r['os'] !== 'all' && $r['os'] !== $os)) continue;
        $out[] = ['id' => 'p' . $r['id'], 'title' => $r['title'], 'text' => $r['text'], 'image' => (string)($r['src'] ?? ''), 'link' => $r['url'], 'place' => $r['place']];
    }
    return $out;
}
function pad_notice($tenantId, $os)
{
    foreach (pad_active($tenantId) as $r) {
        $h = (int)date('G');
        if ($r['kind'] === 'notice' && ($r['os'] === 'all' || $r['os'] === $os) && ($r['h_from'] < $r['h_to'] ? ($h >= $r['h_from'] && $h < $r['h_to']) : ($h >= $r['h_from'] || $h < $r['h_to']))) return (string)$r['text'];
    }
    return '';
}
/** shown / clicked / skipped, per ad, per bot, per day */
function pad_event($id, $tenantId, $ev)
{
    $col = ['show' => 'shows', 'view' => 'shows', 'click' => 'clicks', 'skip' => 'skips'][$ev] ?? '';
    if ($col === '' || $id <= 0) return;
    try {
        pad_schema();
        overal_q("INSERT INTO platform_ad_stats (ad, tenant, day, $col) VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE $col=$col+1", 'iii', $id, (int)$tenantId, (int)date('Ymd'));
    } catch (Throwable $e) {}
}

/** totals per ad (and per bot) over the last [days] days, from this server */
function pad_stats_local($days = 30)
{
    try {
        pad_schema();
        return overal_q("SELECT ad, tenant, SUM(shows) shows, SUM(clicks) clicks, SUM(skips) skips FROM platform_ad_stats WHERE day>=? GROUP BY ad, tenant", 'i', (int)date('Ymd', time() - $days * 86400)) ?: [];
    } catch (Throwable $e) { return []; }
}
/** shows and clicks per day (for the chart) */
function pad_daily_local($days = 14)
{
    try {
        pad_schema();
        return overal_q("SELECT day, SUM(shows) shows, SUM(clicks) clicks FROM platform_ad_stats WHERE day>=? GROUP BY day", 'i', (int)date('Ymd', time() - $days * 86400)) ?: [];
    } catch (Throwable $e) { return []; }
}
/** the same from every bot server added together */
function pad_stats_all($days = 30)
{
    $rows = pad_stats_local($days);
    if (!function_exists('node_all')) @include_once __DIR__ . '/nodes.php';
    if (function_exists('node_all')) foreach (node_all() as $n) {
        try { $r = node_call($n, 'padstats', ['days' => $days], 10); if (is_array($r['rows'] ?? null)) $rows = array_merge($rows, $r['rows']);
              if (is_array($r['daily'] ?? null)) $GLOBALS['__padDaily'] = array_merge($GLOBALS['__padDaily'] ?? [], $r['daily']); } catch (Throwable $e) {}
    }
    return $rows;
}
/** the chart of the last 14 days, all bot servers together (call after pad_stats_all) */
function pad_daily_all()
{
    $out = [];
    for ($i = 13; $i >= 0; $i--) $out[(int)date('Ymd', time() - $i * 86400)] = ['shows' => 0, 'clicks' => 0];
    foreach (array_merge(pad_daily_local(14), $GLOBALS['__padDaily'] ?? []) as $r) {
        $d = (int)$r['day']; if (!isset($out[$d])) continue;
        $out[$d]['shows'] += (int)$r['shows']; $out[$d]['clicks'] += (int)$r['clicks'];
    }
    return $out;
}
