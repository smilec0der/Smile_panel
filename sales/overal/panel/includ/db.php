<?php
/**
 * Owner panel bootstrap (multi-tenant).
 * The bot is taken from the login session, never from the URL, so an owner
 * can only ever see their own bot's database.
 */
require_once __DIR__ . '/../../core/master.php';
require_once __DIR__ . '/../../core/i18n.php';
require_once __DIR__ . '/psession.php';
overal_error_log_setup();

$__script = basename($_SERVER['SCRIPT_FILENAME'] ?? '');

if ($__script === 'backupnutif.php') {
    // called by the central cron as /overal-bot/t/{id}/panel/backupnutif.php (cron key checked in baseInfo)
    require __DIR__ . '/../../baseInfo.php';
} else {
    $__tid = (int)($_SESSION['ovt'] ?? 0);
    $__t = $__tid ? tenant_get($__tid) : null;
    if (!$__t || !tenant_is_active($__t)) {
        if ($__script !== 'login.php') {
            $reason = $__t ? ($__t['status'] === 'suspended' ? 'suspended' : 'expired') : '';
            $_SESSION = [];
            session_destroy();
            header('Location: login.php' . ($reason ? '?e=' . $reason : ''));
            exit;
        }
        $__t = null;
    }
    if ($__t) {
        $GLOBALS['OVERAL_FORCE_TENANT'] = $__t;
        require __DIR__ . '/../../baseInfo.php';
    }
}

if (defined('OVERAL_TENANT_ID')) {
    define('OVERAL_TENANT', $GLOBALS['__overalTenant']);
    if (!isset($_SESSION['plang'])) $_SESSION['plang'] = OVERAL_TENANT['panel_lang'] ?? 'fa';
    if (!isset($_SESSION['ptheme'])) $_SESSION['ptheme'] = OVERAL_TENANT['panel_theme'] ?? '';
    $conn = new mysqli('localhost', $dbUserName, $dbPassword, $dbName);
    if ($conn->connect_error) {
        http_response_code(500);
        exit('Database connection failed');
    }
    $conn->set_charset('utf8mb4');
    // an admin who came in from Telegram loses the panel as soon as the permission is taken away
    if (!empty($_SESSION['tgu'])) {
        require_once __DIR__ . '/tgauth.php';
        if (!panel_tg_allowed($conn, $_SESSION['tgu'], OVERAL_TENANT['admin_id'])) {
            $_SESSION = [];
            session_destroy();
            header('Location: login.php?e=perm');
            exit;
        }
    }
}

ov_lang($_SESSION['plang'] ?? ($_COOKIE['ovlang'] ?? 'fa'));
require_once __DIR__ . '/../../core/theme.php';
ov_theme_init($_SESSION['ptheme'] ?? null);

function overal_days_left()
{
    $s = strtotime(OVERAL_TENANT['expires_at']) - time();
    return $s > 0 ? (int)ceil($s / 86400) : 0;
}

function e($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
