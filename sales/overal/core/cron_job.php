<?php
/**
 * Runs one per-bot cron script from the command line: php cron_job.php <bot id> <script path>
 * (core/cron.php starts these instead of calling the scripts through the web server, so the
 * scheduled jobs never take php-fpm workers away from the bots' buttons).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
set_time_limit(110);
$tid = (int)($argv[1] ?? 0);
$rel = (string)($argv[2] ?? '');
$root = realpath(__DIR__ . '/..');
$file = realpath($root . '/' . $rel);
if (!$tid || !$file || strpos($file, $root . '/') !== 0 || substr($file, -4) !== '.php') { fwrite(STDERR, "bad job\n"); exit(1); }
require_once __DIR__ . '/master.php';
$t = tenant_get($tid);
if (!$t || $t['status'] !== 'active') exit(0);
// what the scripts would have seen as a web request from the central cron
$_GET['_t'] = $tid;
$_SERVER['SCRIPT_FILENAME'] = $file;
$_SERVER['SCRIPT_NAME'] = '/overal-bot/' . $rel;
$_SERVER['HTTP_X_OVERAL_CRON'] = (string)overal_conf('cron_key');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = (string)parse_url((string)overal_conf('base_url'), PHP_URL_HOST);
chdir(dirname($file));
require $file;
