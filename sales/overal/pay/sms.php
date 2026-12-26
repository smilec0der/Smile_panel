<?php
/**
 * Bank SMS in (from the owner's phone: SMS Forwarder, MacroDroid, iPhone Shortcuts …).
 * GET or POST; the text may come as JSON {text|message|msg|body|content|sms}, as a form field with one of those names, or as the raw body.
 */
include '../baseInfo.php';
include '../config.php';
header('Content-Type: application/json; charset=utf-8');

$key = (string)($_GET['key'] ?? $_POST['key'] ?? '');
$c = ov_gwc('overal');
if (empty($c['smsKey']) || !hash_equals((string)$c['smsKey'], $key)) { http_response_code(403); echo '{"ok":false,"error":"bad key"}'; exit; }
if ((int)($c['pingAt'] ?? 0) < time() - 30) { $c['pingAt'] = time(); ov_gwc_put('overal', $c); }   // «🧪 تست اتصال» in the bot
if (!opay_allowed(OVERAL_TENANT_ID)) { echo '{"ok":false,"error":"gateway is off for this bot"}'; exit; }
if (empty($c['sms'])) { echo '{"ok":false,"error":"sms approval is off"}'; exit; }

$raw = (string)file_get_contents('php://input');
$j = json_decode($raw, true);
$pick = function ($src) {
    if (!is_array($src)) return '';
    foreach (['text', 'message', 'msg', 'body', 'content', 'sms', 'Message', 'Text', 'smsBody'] as $k) if (!empty($src[$k]) && is_string($src[$k])) return $src[$k];
    foreach ($src as $v) if (is_array($v) && ($t = (function ($a) { foreach (['text', 'message', 'msg', 'body', 'content'] as $k) if (!empty($a[$k]) && is_string($a[$k])) return $a[$k]; return ''; })($v)) !== '') return $t;
    return '';
};
$text = $pick($j) ?: $pick($_POST) ?: $pick($_GET);
if ($text === '' && $raw !== '' && !$j) $text = $raw;
$from = '';
foreach (['from', 'sender', 'phone', 'number', 'address'] as $k) { $from = (string)(($j[$k] ?? null) ?: ($_POST[$k] ?? '') ?: ($_GET[$k] ?? '')); if ($from !== '') break; }
if (trim($text) === '') { echo '{"ok":false,"error":"no text"}'; exit; }

echo json_encode(['ok' => true, 'result' => ov_sms_handle(mb_substr($text, 0, 1000), $from)], JSON_UNESCAPED_UNICODE);
