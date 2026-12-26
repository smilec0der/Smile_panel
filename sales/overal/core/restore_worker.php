<?php
/** Background restore worker: php restore_worker.php <job id> (started by the admin panel). */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
set_time_limit(0);
ini_set('memory_limit', '1024M');
require_once __DIR__ . '/restore_jobs.php';
$id = $argv[1] ?? '';
if (!rj_valid_id($id)) { fwrite(STDERR, "bad job id\n"); exit(1); }
rj_run($id);
