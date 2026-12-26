<?php
/** The photo of the welcome message (for the panel preview). */
$GLOBALS['OV_NO_TRANSLATE'] = true;
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/includ/settings.php';
session_write_close();
$m = setting_json('START_MSG')['media'] ?? null;
$dir = realpath(tenant_data_dir(OVERAL_TENANT_ID) . '/welcome');
$file = $m && !empty($m['file']) ? realpath($m['file']) : false;
if (!$file || !$dir || strpos($file, $dir . '/') !== 0 || ($m['type'] ?? '') !== 'photo') { http_response_code(404); exit; }
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($file);
