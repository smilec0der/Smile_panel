<?php
/** v50: background worker of «انتقال ربات‌ها» (started by core/moves.php mv_launch). */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/moves.php';
set_time_limit(0);
ignore_user_abort(true);
$id = (string)($argv[1] ?? '');
if (!preg_match('/^[a-f0-9]{16}$/', $id)) exit(1);
mv_run($id);
