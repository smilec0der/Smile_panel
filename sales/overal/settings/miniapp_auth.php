<?php
/** Checks Telegram WebApp initData (HMAC with the bot token). Returns the user array or null. */
if (!function_exists('ov_webapp_user')) {
function ov_webapp_user($init, $token)
{
    parse_str($init, $p);
    $hash = (string)($p['hash'] ?? '');
    if ($hash === '' || empty($p['user'])) return null;
    unset($p['hash']);
    ksort($p);
    $check = [];
    foreach ($p as $k => $v) $check[] = $k . '=' . $v;
    $secret = hash_hmac('sha256', $token, 'WebAppData', true);
    if (!hash_equals(hash_hmac('sha256', implode("\n", $check), $secret), $hash)) return null;
    if ((int)($p['auth_date'] ?? 0) < time() - 86400) return null;
    $u = json_decode((string)$p['user'], true);
    return is_array($u) && !empty($u['id']) ? $u : null;
}
}
