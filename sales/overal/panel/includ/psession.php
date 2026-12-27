<?php
// Owner panel session: its own cookie, never shared with the SmileXray admin panel.
// Inside Telegram (mini app) the panel may sit in an iframe (Telegram Web), so that session
// uses a second cookie that is allowed cross-site; every form still carries a CSRF token.
if (session_status() !== PHP_SESSION_ACTIVE) {
    $__https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $__tg = $__https && (defined('OV_PANEL_TG') || !empty($_COOKIE['OVTPANELW']));
    define('OV_PANEL_IN_TG', $__tg);
    session_name($__tg ? 'OVTPANELW' : 'OVTPANEL');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => (file_exists('/etc/smile-shop/basepath') ? '/'.trim(file_get_contents('/etc/smile-shop/basepath')).'/panel/' : '/overal-bot/panel/'),
        'secure'   => $__https,
        'httponly' => true,
        'samesite' => $__tg ? 'None' : 'Strict',
    ]);
    session_start();
}
if (defined('OV_PANEL_IN_TG') && OV_PANEL_IN_TG) {
    header("Content-Security-Policy: frame-ancestors 'self' https://web.telegram.org https://*.telegram.org");
} else {
    header('X-Frame-Options: DENY');
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
