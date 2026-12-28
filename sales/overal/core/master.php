<?php
/**
 * Overal SaaS core: master database, tenants, Telegram helpers.
 * Server config lives OUTSIDE the web root in /etc/overal/config.php.
 */

// scripts that must never run for an inactive bot
const OVERAL_LOCKED_SCRIPTS = ['bot.php', 'backupnutif.php', 'messageoveral.php', 'rewardReport.php', 'warnusers.php', 'gift2all.php', 'tronChecker.php'];
// scripts that may only be triggered by the central cron
const OVERAL_CRON_SCRIPTS   = ['backupnutif.php', 'messageoveral.php', 'rewardReport.php', 'warnusers.php', 'gift2all.php', 'tronChecker.php'];

function overal_conf($key = null)
{
    static $conf = null;
    if ($conf === null) {
        $file = getenv('OVERAL_CONFIG') ?: '/etc/overal/config.php';
        if (!is_readable($file)) {
            http_response_code(500);
            exit('Overal config not found');
        }
        $conf = require $file;
        $conf['base_url'] = rtrim($conf['base_url'], '/') . '/';
        $conf['tenant_db_prefix'] = $conf['tenant_db_prefix'] ?? 'ovt_';
        $conf['data_dir'] = rtrim($conf['data_dir'] ?? '/var/lib/overal', '/');
        date_default_timezone_set($conf['timezone'] ?? 'Asia/Tehran');
    }
    return $key === null ? $conf : ($conf[$key] ?? null);
}

function master_db()
{
    static $db = null;
    if ($db === null) {
        mysqli_report(MYSQLI_REPORT_OFF);
        $db = new mysqli(overal_conf('db_host') ?: 'localhost', overal_conf('db_user'), overal_conf('db_pass'), overal_conf('master_db'));
        if ($db->connect_error) {
            http_response_code(500);
            exit('master db error');
        }
        $db->set_charset('utf8mb4');
        // keep MySQL NOW() in the same timezone as PHP date()
        $db->query("SET time_zone = '" . date('P') . "'");
    }
    return $db;
}

function overal_q($sql, $types = '', ...$params)
{
    $stmt = master_db()->prepare($sql);
    if (!$stmt) return false;
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = $res ? $res->fetch_all(MYSQLI_ASSOC) : $stmt->affected_rows;
    $stmt->close();
    return $out;
}

function tenant_get($id)
{
    $rows = overal_q("SELECT * FROM tenants WHERE id=?", 'i', (int)$id);
    return $rows[0] ?? null;
}

/**
 * v50: what the bot's subscription plan allows (copied from the plan into tenants.features).
 * No features saved = everything allowed (except «app», which only a plan that includes it gives). Keys: mini, opay, app (1/0), max_servers, max_users (0 = no limit).
 */
const OV_FEATURES = ['mini' => 1, 'opay' => 1, 'max_servers' => 0, 'max_users' => 0, 'app' => 0];   // v57: app = own VPN app (off unless the plan has it)
function tenant_features($t = null)
{
    $t = $t ?? ($GLOBALS['__overalTenant'] ?? null);
    $f = $t ? json_decode((string)($t['features'] ?? ''), true) : null;
    return array_merge(OV_FEATURES, is_array($f) ? array_intersect_key($f, OV_FEATURES) : []);
}
function tenant_feature($key, $t = null) { return (int)(tenant_features($t)[$key] ?? 0); }

function tenant_is_active($t)
{
    // v50: a bot keeps working for the grace days after its expiry date (main panel → یادآوری و تعلیق)
    return $t && $t['status'] === 'active' && strtotime($t['expires_at']) + (function_exists('remind_grace_days') ? remind_grace_days() : 0) * 86400 > time();
}

function tenant_db_name($id)
{
    return overal_conf('tenant_db_prefix') . (int)$id;
}

function tenant_data_dir($id)
{
    $dir = overal_conf('data_dir') . '/t' . (int)$id;
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    // port counter used when creating configs (original settings/temp.txt)
    if (!file_exists("$dir/temp.txt")) @file_put_contents("$dir/temp.txt", '34000');
    return $dir;
}

function sx_public_sub_base($id)
{
    $base = tenant_bot_url($id);
    return (int)$id === 1 ? preg_replace('~^(https://[^/]+)/.*$~D', '$1/s/', $base) : $base.'s/';
}

function tenant_bot_url($id)
{
    // v50: a bot placed on another server lives at that server's address
    static $nodes = null;
    if ($nodes === null) {
        $nodes = [];
        $r = @master_db()->query("SELECT t.id, n.base_url FROM tenants t JOIN nodes n ON n.id=t.node_id WHERE t.node_id>0");
        if ($r) while ($x = $r->fetch_assoc()) $nodes[(int)$x['id']] = rtrim($x['base_url'], '/') . '/';
    }
    return ($nodes[(int)$id] ?? overal_conf('base_url')) . 't/' . (int)$id . '/';
}

/** v50: the bot answers from another server now (moved there, or placed there by the main server). */
function tenant_is_away($t) { return !empty($t['moved_at']) || (int)($t['node_id'] ?? 0) > 0; }
/** Its new address (…/t/<id>/), or '' when unknown. */
function tenant_moved_base($t)
{
    if ((int)($t['node_id'] ?? 0) > 0) return tenant_bot_url($t['id']);
    return (string)($t['moved_url'] ?? '');
}
/** Old links of a moved bot (subscription links in users' apps, payment callbacks, panel) keep working. */
function overal_follow_moved($t, $script)
{
    $base = tenant_moved_base($t);
    if ($base === '' || !preg_match('#/t/' . (int)$t['id'] . '/(.*)$#', (string)($_SERVER['REQUEST_URI'] ?? ''), $m)) { http_response_code(404); exit; }
    $to = $base . $m[1];
    if ($script === 'subLink.php' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        // VPN apps do not all follow redirects: answer with the new server's content
        $ch = curl_init($to);
        $hdr = [];
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$hdr) { $hdr[] = $h; return strlen($h); },
            CURLOPT_HTTPHEADER => array_filter(['User-Agent: ' . ($_SERVER['HTTP_USER_AGENT'] ?? 'overal'), isset($_SERVER['HTTP_ACCEPT']) ? 'Accept: ' . $_SERVER['HTTP_ACCEPT'] : null])]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($body !== false && $code) {
            http_response_code($code);
            foreach ($hdr as $h) if (preg_match('/^(content-type|subscription-userinfo|profile-title|profile-update-interval|support-url|profile-web-page-url|content-disposition|announce):/i', $h)) header(trim($h));
            echo $body;
            exit;
        }
    }
    header('Location: ' . $to, true, 302);
    exit;
}

function tenant_log($tenantId, $action, $details = '')
{
    overal_q("INSERT INTO activity_log (tenant_id, `action`, details) VALUES (?,?,?)", 'iss', (int)$tenantId, $action, mb_substr($details, 0, 500));
}

require_once __DIR__.'/telegram.php';
function tg($token, $method, $params = [], $timeout = 15)
{
    $api = rtrim(overal_conf('telegram_api') ?: 'https://api.telegram.org', '/');
    $ch = sxTelegramCurl(curl_init("{$api}/bot{$token}/{$method}"));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $params,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $res = json_decode((string)$raw, true);
    if (!is_array($res)) $res = ['ok' => false, 'description' => $err ?: 'no response from Telegram'];
    return $res;
}

function tenant_set_webhook($t, $dropPending = true)
{
    if(sxTransport()['mode']==='poll')return tg($t['bot_token'],'deleteWebhook',['drop_pending_updates'=>'false']);
    return tg($t['bot_token'], 'setWebhook', [
        'url' => tenant_bot_url($t['id']) . 'bot.php',
        'secret_token' => $t['webhook_secret'],
        'max_connections' => 40,
        'drop_pending_updates' => $dropPending ? 'true' : 'false',
    ]);
}

/** Create the tenant's own database and tables. Throws on failure. */
function tenant_db_init($id)
{
    $name = tenant_db_name($id);
    $db = master_db();
    if (!$db->query("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        throw new RuntimeException('CREATE DATABASE failed: ' . $db->error);
    }
    $connection = new mysqli(overal_conf('db_host') ?: 'localhost', overal_conf('db_user'), overal_conf('db_pass'), $name);
    if ($connection->connect_error) throw new RuntimeException('tenant db connect failed');
    $connection->set_charset('utf8mb4');
    require __DIR__ . '/schema.php';           // uses $connection
    $count = $connection->query("SHOW TABLES")->num_rows;
    $connection->close();
    if ($count < 15) throw new RuntimeException("schema incomplete ({$count} tables)");
    return $count;
}

/** Tables added after v3, created in every bot database (safe to run again). */
const TENANT_DB_EXTRA = [
    "CREATE TABLE IF NOT EXISTS `button_styles` (
      `bkey` varchar(64) NOT NULL,
      `emoji_id` varchar(40) NOT NULL DEFAULT '',
      `emoji_char` varchar(16) NOT NULL DEFAULT '',
      `style` varchar(10) NOT NULL DEFAULT '',
      PRIMARY KEY (`bkey`)
    ) DEFAULT CHARSET=utf8mb4",
];
const TENANT_DB_INDEXES = [
    ['users', 'ov_userid', '`userid`'],
    ['users', 'ov_refered', '`refered_by`'],
    ['orders_list', 'ov_userid', '`userid`'],
    ['orders_list', 'ov_status_exp', '`status`, `expire_date`'],
    ['orders_list', 'ov_remark', '`remark`'],
    ['pays', 'ov_user', '`user_id`'],
    ['pays', 'ov_hash', '`hash_id`(64)'],
    ['pays', 'ov_state', '`state`(16)'],
    ['chats', 'ov_user', '`user_id`'],
    ['chats_info', 'ov_chat', '`chat_id`'],
    ['server_plans', 'ov_cat', '`catid`, `server_id`'],
];
function tenant_db_upgrade($id)
{
    $db = master_db();
    $name = tenant_db_name($id);
    if (!$db->query("SELECT 1 FROM `{$name}`.`setting` LIMIT 1")) return false;
    foreach (TENANT_DB_EXTRA as $sql) $db->query(preg_replace('/CREATE TABLE IF NOT EXISTS `/', "CREATE TABLE IF NOT EXISTS `{$name}`.`", $sql, 1));
    // indexes for the columns the bot looks up on every click
    foreach (TENANT_DB_INDEXES as [$table, $index, $cols]) {
        $have = $db->query("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='{$name}' AND TABLE_NAME='{$table}' AND INDEX_NAME='{$index}' LIMIT 1");
        if ($have && $have->num_rows) continue;
        $exists = $db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA='{$name}' AND TABLE_NAME='{$table}' LIMIT 1");
        if (!$exists || !$exists->num_rows) continue;
        @$db->query("ALTER TABLE `{$name}`.`{$table}` ADD INDEX `{$index}` ({$cols})");
    }
    // v91: Reality servers (WizWiz forks and backups from them store security = 'reality')
    $t = $db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='{$name}' AND TABLE_NAME='server_config' AND COLUMN_NAME='security' LIMIT 1");
    $t = $t ? $t->fetch_row() : null;
    if ($t && stripos($t[0], 'enum(') === 0 && stripos($t[0], "'reality'") === false)
        @$db->query("ALTER TABLE `{$name}`.`server_config` MODIFY `security` enum('xtls','tls','none','reality') NOT NULL");
    return true;
}

/** Name to show for a bot: its Telegram display name, else @username. */
function tenant_display_name($t)
{
    $n = trim((string)($t['bot_name'] ?? ''));
    return $n !== '' ? $n : '@' . ($t['bot_username'] ?? '');
}
/** Read the bot's current name and username from Telegram and store them. */
function tenant_refresh_name($t)
{
    $me = tg($t['bot_token'], 'getMe');
    if (empty($me['ok'])) return false;
    $name = mb_substr(trim(($me['result']['first_name'] ?? '') . ' ' . ($me['result']['last_name'] ?? '')), 0, 128);
    overal_q("UPDATE tenants SET bot_name=?, bot_username=? WHERE id=?", 'ssi', $name, $me['result']['username'] ?? $t['bot_username'], $t['id']);
    return $name;
}

function tenant_db_drop($id)
{
    master_db()->query("DROP DATABASE IF EXISTS `" . tenant_db_name($id) . "`");
}

function rrmdir($dir)
{
    if (!is_dir($dir)) return;
    foreach (array_diff(scandir($dir), ['.', '..']) as $f) {
        $p = "$dir/$f";
        is_dir($p) ? rrmdir($p) : @unlink($p);
    }
    @rmdir($dir);
}

/**
 * Answer an update for a bot whose subscription is not active, using the
 * webhook-response shortcut (no extra API call), then stop.
 */
function overal_locked_reply($t)
{
    $update = json_decode(file_get_contents('php://input'), true) ?: [];
    $msg = $update['message'] ?? null;
    $cb = $update['callback_query'] ?? null;
    $from = $msg['from']['id'] ?? ($cb['from']['id'] ?? 0);
    $chat = $msg['chat']['id'] ?? ($cb['message']['chat']['id'] ?? 0);
    if (!$chat || ($msg && ($msg['chat']['type'] ?? '') !== 'private')) exit;

    $support = overal_conf('support') ?: '';
    if ((string)$from === (string)$t['admin_id']) {
        $text = $t['status'] === 'suspended'
            ? "⛔️ ربات شما توسط مدیریت غیرفعال شده است." . (!empty($t['suspend_reason']) ? "\n\n📝 دلیل: {$t['suspend_reason']}" : '')
            : "⛔️ اشتراک ربات شما به پایان رسیده است.\n\n🔄 برای تمدید اشتراک و فعال‌سازی دوباره، با پشتیبانی در ارتباط باشید.";
        if ($support) $text .= "\n\n👤 پشتیبانی: {$support}";
    } elseif ($msg && isset($msg['text']) && strpos($msg['text'], '/start') === 0) {
        $text = "⏳ ربات موقتاً در دسترس نیست. لطفاً بعداً دوباره تلاش کنید.";
    } else {
        exit;
    }
    header('Content-Type: application/json');
    echo json_encode(['method' => 'sendMessage', 'chat_id' => $chat, 'text' => $text]);
    exit;
}

/**
 * Resolve which bot this request belongs to and enforce security.
 * Returns the tenant row. Exits on any failure.
 */
function overal_resolve_tenant()
{
    if (isset($GLOBALS['OVERAL_FORCE_TENANT'])) {        // admin panel / cli
        return $GLOBALS['OVERAL_FORCE_TENANT'];
    }
    $id = (int)($_GET['_t'] ?? 0);
    $t = $id ? tenant_get($id) : null;
    if (!$t || $t['status'] === 'deleted') {
        http_response_code(404);
        exit;
    }
    $script = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
    if (tenant_is_away($t)) {
        if ($script === 'bot.php') { http_response_code(200); exit; }   // its webhook points to the new server; late updates are dropped here
        overal_follow_moved($t, $script);
    }

    if ($script === 'bot.php') {
        $secret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
        if (!hash_equals($t['webhook_secret'], $secret)) {
            http_response_code(403);
            exit;
        }
        define('OVERAL_WEBHOOK_VERIFIED', true);
        // v50: activity for «مانیتور ربات‌ها» (one byte per update in a file of the hour)
        $hd = rtrim((string)overal_conf('data_dir'), '/') . '/t' . (int)$t['id'];
        if (is_dir($hd)) {
            $lf = $hd . '/last_update';
            if (!is_file($lf) || filemtime($lf) < time() - 60) @touch($lf);
            if (!is_dir($hd . '/hits')) @mkdir($hd . '/hits', 0750);
            @file_put_contents($hd . '/hits/' . date('YmdH'), '1', FILE_APPEND);
        }
    }
    if (in_array($script, OVERAL_CRON_SCRIPTS, true)) {
        $key = $_SERVER['HTTP_X_OVERAL_CRON'] ?? '';
        if (!hash_equals((string)overal_conf('cron_key'), $key)) {
            http_response_code(403);
            exit;
        }
    }
    if (!tenant_is_active($t) && in_array($script, OVERAL_LOCKED_SCRIPTS, true)) {
        if ($script === 'bot.php') overal_locked_reply($t);
        exit;
    }
    // v86: the bot's app, mini app and subscription links stop with the bot (otherwise an unpaid bot keeps selling)
    if (!tenant_is_active($t)) {
        $msg = $t['status'] === 'suspended' ? 'این سرویس توسط مدیریت غیرفعال شده است.' : 'اشتراک این مجموعه به پایان رسیده است. برای ادامه با پشتیبانی همین مجموعه تماس بگیرید.';
        if ($script === 'app_api.php') {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(['ok' => false, 'error' => 'expired', 'msg' => $msg], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (in_array($script, ['subLink.php', 'smileSub.php', 'miniapp.php', 'miniapp_auth.php', 'app_dl.php', 'app_reseller.php', 'import.php'], true)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            echo $msg;
            exit;
        }
    }
    return $t;
}

/** One-time, 10-minute login link for a bot owner's web panel. */
function overal_panel_login_link($tenantId)
{
    $token = bin2hex(random_bytes(24));
    overal_q("DELETE FROM panel_tokens WHERE expires_at < NOW() OR used=1");
    overal_q("INSERT INTO panel_tokens (token_hash, tenant_id, expires_at) VALUES (?,?,?)", 'sis',
        hash('sha256', $token), (int)$tenantId, date('Y-m-d H:i:s', time() + 600));
    return overal_conf('base_url') . 'panel/login.php?k=' . $token;
}

/** Consume a login token; returns tenant id or 0. */
function overal_panel_consume($token)
{
    if (!preg_match('/^[a-f0-9]{48}$/', (string)$token)) return 0;
    $hash = hash('sha256', $token);
    $row = overal_q("SELECT * FROM panel_tokens WHERE token_hash=? AND used=0 AND expires_at > NOW()", 's', $hash)[0] ?? null;
    if (!$row) return 0;
    overal_q("UPDATE panel_tokens SET used=1 WHERE token_hash=?", 's', $hash);
    return (int)$row['tenant_id'];
}

/* ---------- reversible secrets (owner panel passwords) ---------- */
function overal_secret_key() { return hash('sha256', overal_conf('cron_key') . '|overal-secrets', true); }
function overal_encrypt($plain)
{
    $iv = random_bytes(12);
    $ct = openssl_encrypt((string)$plain, 'aes-256-gcm', overal_secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}
function overal_decrypt($enc)
{
    if (!$enc) return '';
    $raw = base64_decode($enc);
    return (string)openssl_decrypt(substr($raw, 28), 'aes-256-gcm', overal_secret_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
}

/* ---------- owner panel credentials ---------- */
function overal_random_pass($len = 10)
{
    $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) $out .= $chars[random_int(0, strlen($chars) - 1)];
    return $out;
}
/** Make sure a bot has panel login details; returns [username, password]. */
function tenant_panel_creds($id, $regenerate = false)
{
    $t = tenant_get($id);
    if (!$t) return ['', ''];
    $user = $t['panel_user'] ?? '';
    $pass = overal_decrypt($t['panel_pass_enc'] ?? '');
    if ($user === '') {
        $base = strtolower(preg_replace('/[^a-z0-9_]/i', '', $t['bot_username'])) ?: 'bot' . $id;
        $user = $base;
        for ($n = 2; overal_q("SELECT id FROM tenants WHERE panel_user=? AND id<>?", 'si', $user, $id); $n++) $user = $base . $n;
    }
    if ($pass === '' || $regenerate) $pass = overal_random_pass();
    if($regenerate || empty($t['panel_user']) || empty($t['panel_pass_enc']))overal_q("UPDATE tenants SET panel_user=?, panel_pass_enc=? WHERE id=?", 'ssi', $user, overal_encrypt($pass), $id);
    return [$user, $pass];
}
function sxUpdateLogin($id,$name,$pass){
    $name=strtolower(trim($name));
    if($name===''||mb_strlen($name)>64||preg_match('/[[:cntrl:]]/u',$name))throw new RuntimeException('نام کاربری باید بین ۱ تا ۶۴ کاراکتر باشد.');
    if($pass==='')throw new RuntimeException('رمز را وارد کنید.');
    $encoded=overal_encrypt($pass);
    if(strlen($encoded)>65535||!hash_equals($pass,overal_decrypt($encoded)))throw new RuntimeException('ذخیره رمز ممکن نیست.');
    if(overal_q("SELECT id FROM tenants WHERE panel_user=? AND id<>?",'si',$name,$id))throw new RuntimeException('نام کاربری تکراری است.');
    if(overal_q("UPDATE tenants SET panel_user=?,panel_pass_enc=? WHERE id=?",'ssi',$name,$encoded,$id)!==1)throw new RuntimeException('تغییر اطلاعات ورود انجام نشد.');
}
function overal_panel_url() { return overal_conf('base_url') . 'panel/'; }
/** v50: the owner panel of a bot is on the server that runs the bot. */
function tenant_panel_url($t)
{
    if ((int)($t['node_id'] ?? 0) > 0) { $n = overal_q("SELECT base_url FROM nodes WHERE id=?", 'i', (int)$t['node_id']); if ($n) return rtrim($n[0]['base_url'], '/') . '/panel/'; }
    return overal_panel_url();
}

// load config early so the timezone is set before any date() call
overal_conf();

/* ---------- errors: never shown to users, serious ones written to {data_dir}/php-errors.log ---------- */
function overal_error_log_setup()
{
    $f = rtrim((string)overal_conf('data_dir'), '/') . '/php-errors.log';
    if (is_file($f) && @filesize($f) > 5 * 1048576) @rename($f, $f . '.1');
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', $f);
    error_reporting(E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR);
}
overal_error_log_setup();
require_once __DIR__ . '/opay_master.php';
require_once __DIR__ . '/perms.php';
require_once __DIR__ . '/remind.php';
