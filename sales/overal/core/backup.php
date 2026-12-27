<?php
/**
 * Backups of one bot: its own database (SQL) and its x-ui panels.
 */
require_once __DIR__ . '/master.php';

/** Full SQL dump of a bot database (structure + data). */
function backup_bot_sql($tenantId)
{
    $name = tenant_db_name($tenantId);
    $db = new mysqli(overal_conf('db_host') ?: 'localhost', overal_conf('db_user'), overal_conf('db_pass'), $name);
    if ($db->connect_error) throw new RuntimeException('اتصال به دیتابیس ربات ناموفق بود.');
    $db->set_charset('utf8mb4');
    $t = tenant_get($tenantId);
    $out = "-- SmileXray bot backup\n-- bot: @" . ($t['bot_username'] ?? '') . " (#{$tenantId})\n-- date: " . date('Y-m-d H:i:s') . "\n\n"
         . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
    $tables = $db->query("SHOW TABLES");
    while ($row = $tables->fetch_row()) {
        $table = $row[0];
        $create = $db->query("SHOW CREATE TABLE `{$table}`")->fetch_row()[1];
        $out .= "DROP TABLE IF EXISTS `{$table}`;\n{$create};\n";
        $res = $db->query("SELECT * FROM `{$table}`", MYSQLI_USE_RESULT);
        $batch = [];
        while ($r = $res->fetch_assoc()) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : "'" . $db->real_escape_string($v) . "'", $r);
            $batch[] = '(' . implode(',', $vals) . ')';
            if (count($batch) >= 200) {
                $out .= "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n";
                $batch = [];
            }
        }
        $res->free();
        if ($batch) $out .= "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n";
        $out .= "\n";
    }
    $out .= "SET FOREIGN_KEY_CHECKS=1;\n";
    $db->close();
    return $out;
}

/** Log in to an x-ui panel and download its database file (3x-ui / Alireza: /server/getDb). */
function backup_xui_api($panelUrl, $user, $pass)
{
    require_once __DIR__ . '/xui_login.php';
    $l = xui_test_login($panelUrl, $user, $pass, 'sanaei');
    if (!$l['ok']) return [null, 'ورود به پنل ناموفق بود'];
    $jar = $l['jar'];
    $data = null; $code = 0;
    // 3x-ui v3 moved it under /panel/api
    foreach ($l['v3'] ? ['/panel/api/server/getDb', '/server/getDb'] : ['/server/getDb', '/panel/api/server/getDb'] as $p) {
        $ch = curl_init(rtrim($panelUrl, '/') . $p);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
            CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
        $data = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code === 200 && is_string($data) && strncmp($data, 'SQLite format 3', 15) === 0) break;
    }
    @unlink($jar);
    if ($code !== 200 || !is_string($data) || strncmp($data, 'SQLite format 3', 15) !== 0) return [null, 'این پنل دانلود دیتابیس را پشتیبانی نمی‌کند'];
    return [$data, null];
}

/** Download a file over SSH/SFTP (fallback for panels without the download API). */
function backup_xui_ssh($host, $port, $user, $pass, $remote)
{
    if (!function_exists('ssh2_connect')) return [null, 'افزونه php-ssh2 نصب نیست'];
    $c = @ssh2_connect($host, (int)$port ?: 22);
    if (!$c || !@ssh2_auth_password($c, $user, $pass)) return [null, 'اتصال SSH ناموفق بود'];
    $sftp = @ssh2_sftp($c);
    $data = $sftp ? @file_get_contents('ssh2.sftp://' . intval($sftp) . $remote) : false;
    return $data === false ? [null, 'فایل روی سرور پیدا نشد'] : [$data, null];
}

/** x-ui database files of every panel the bot owner connected. Returns [files[name=>data], errors[]]. */
function backup_bot_xui($tenantId)
{
    $db = new mysqli(overal_conf('db_host') ?: 'localhost', overal_conf('db_user'), overal_conf('db_pass'), tenant_db_name($tenantId));
    if ($db->connect_error) throw new RuntimeException('اتصال به دیتابیس ربات ناموفق بود.');
    $db->set_charset('utf8mb4');
    $files = []; $errors = [];
    $slug = fn($s) => trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$s), '-') ?: 'panel';

    $q = $db->query("SELECT c.id, c.panel_url, c.username, c.password, c.type, i.title FROM server_config c LEFT JOIN server_info i ON i.id=c.id");
    while ($q && ($r = $q->fetch_assoc())) {
        if (($r['type'] ?? '') === 'marzban') { $errors[] = "{$r['title']}: پنل مرزبان (بکاپ از طریق SSH بخش بکاپ پنل)"; continue; }
        [$data, $err] = backup_xui_api($r['panel_url'], $r['username'], $r['password']);
        if ($data !== null) $files["x-ui-{$r['id']}-" . $slug(parse_url($r['panel_url'], PHP_URL_HOST)) . '.db'] = $data;
        else $errors[] = "{$r['title']} ({$r['panel_url']}): {$err}";
    }
    // SSH targets the owner configured in the panel's backup page
    $q = $db->query("SELECT * FROM servers WHERE status=1");
    while ($q && ($r = $q->fetch_assoc())) {
        [$data, $err] = backup_xui_ssh($r['ip'], $r['port'], $r['username'], $r['password'], $r['panel']);
        if ($data !== null) $files["ssh-{$r['id']}-" . $slug($r['name']) . '-' . basename($r['panel'])] = $data;
        else $errors[] = "{$r['name']} (SSH {$r['ip']}): {$err}";
    }
    $db->close();
    return [$files, $errors];
}

/**
 * Build a backup archive. $what: db | xui | full. Returns [path, filename, errors].
 * The caller must delete the temp file.
 */
function backup_bot_zip($tenantId, $what = 'full')
{
    $t = tenant_get($tenantId);
    if (!$t) throw new RuntimeException('ربات پیدا نشد.');
    $stamp = date('Y-m-d_H-i');
    $base = 'overal-' . preg_replace('/[^A-Za-z0-9_]/', '', $t['bot_username']) . "-{$what}-{$stamp}";
    $path = tempnam(sys_get_temp_dir(), 'ovb');
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('ساخت فایل zip ناموفق بود.');
    $errors = [];
    if ($what === 'db' || $what === 'full') {
        $zip->addFromString("{$base}/bot-database.sql", backup_bot_sql($tenantId));
        // v60: images of the bot's own app (logos, ads); the app installers are left out
        foreach (glob(tenant_data_dir($tenantId) . '/app/*.{png,jpg,jpeg,webp}', GLOB_BRACE) ?: [] as $f) $zip->addFile($f, "{$base}/app-files/" . basename($f));
    }
    if ($what === 'xui' || $what === 'full') {
        [$files, $errors] = backup_bot_xui($tenantId);
        foreach ($files as $name => $data) $zip->addFromString("{$base}/x-ui/{$name}", $data);
        if (!$files) $zip->addFromString("{$base}/x-ui/README.txt", "No x-ui panel backup could be taken.\n");
    }
    $info = "Bot: @{$t['bot_username']}\nOwner (admin id): {$t['admin_id']}\nExpires: {$t['expires_at']}\nCreated: " . date('Y-m-d H:i:s') . "\n";
    if ($errors) $info .= "\nNotes:\n- " . implode("\n- ", $errors) . "\n";
    $zip->addFromString("{$base}/info.txt", $info);
    $zip->close();
    return [$path, "{$base}.zip", $errors];
}

/** Send a full backup to the bot owner through their own bot. */
function backup_send_to_owner($tenantId, $caption)
{
    $t = tenant_get($tenantId);
    [$path, $name] = backup_bot_zip($tenantId, 'full');
    $api = rtrim(overal_conf('telegram_api') ?: 'https://api.telegram.org', '/');
    $ch = curl_init("{$api}/bot{$t['bot_token']}/sendDocument");
    sxTelegramCurl($ch);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['chat_id' => $t['admin_id'], 'caption' => $caption, 'document' => new CURLFile($path, 'application/zip', $name)]]);
    $res = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    @unlink($path);
    return !empty($res['ok']);
}

/* ---------------------------------------------------------------- v66: backup of the bot's own app
 * One zip: app.json (settings, every app_ table, and the config name of each account so it can be tied to the
 * right order on another bot) + app-files/ (logo, ad images and videos). Installers are left out (rebuilt from the panel). */
const APP_BACKUP_TABLES = ['app_accounts', 'app_devices', 'app_news', 'app_faq', 'app_ads', 'app_iads', 'app_servers', 'app_resellers', 'app_rplans',
    'app_rnotes', 'app_rlog', 'app_chat', 'app_hwid', 'app_renew', 'app_reports'];

function backup_app_zip($tenantId)
{
    $t = tenant_get($tenantId);
    if (!$t) throw new RuntimeException('ربات پیدا نشد.');
    $db = new mysqli(overal_conf('db_host') ?: 'localhost', overal_conf('db_user'), overal_conf('db_pass'), tenant_db_name($tenantId));
    if ($db->connect_error) throw new RuntimeException('اتصال به دیتابیس ربات ناموفق بود.');
    $db->set_charset('utf8mb4');
    $rows = function ($sql) use ($db) { $r = $db->query($sql); $o = []; if ($r) while ($x = $r->fetch_assoc()) $o[] = $x; return $o; };
    $cfgRow = $rows("SELECT value FROM setting WHERE type='APP_CFG'");
    $out = ['v' => 2, 'bot' => $t['bot_username'], 'at' => time(), 'cfg' => json_decode((string)($cfgRow[0]['value'] ?? '{}'), true) ?: [], 'tables' => [], 'remarks' => []];
    foreach (APP_BACKUP_TABLES as $tb) if ($db->query("SHOW TABLES LIKE '$tb'")->num_rows) $out['tables'][$tb] = $rows("SELECT * FROM `$tb`");
    foreach ($rows("SELECT a.id, o.remark FROM app_accounts a JOIN orders_list o ON o.id=a.order_id") as $r) $out['remarks'][$r['id']] = $r['remark'];
    $db->close();
    $stamp = date('Y-m-d_H-i');
    $base = 'overal-app-' . preg_replace('/[^A-Za-z0-9_]/', '', $t['bot_username']) . "-{$stamp}";
    $path = tempnam(sys_get_temp_dir(), 'ova');
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('ساخت فایل zip ناموفق بود.');
    $zip->addFromString('app.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    foreach (glob(tenant_data_dir($tenantId) . '/app/*.{png,jpg,jpeg,webp,mp4,webm,gif}', GLOB_BRACE) ?: [] as $f) $zip->addFile($f, 'app-files/' . basename($f));
    $zip->addFromString('README.txt', "SmileXray app backup of @{$t['bot_username']} — " . date('Y-m-d H:i') . "\nRestore it from the bot panel: «برنامه اختصاصی ← ساخت و انتشار ← پشتیبان».\n");
    $zip->close();
    return [$path, "{$base}.zip"];
}

/**
 * Restore an app backup into the current bot ($conn / q() context of the bot panel). Accounts are tied to the
 * order with the same config name on this bot; ones whose config does not exist here are kept but turned off.
 * Returns [accounts, re-linked, without order].
 */
function backup_app_restore($file)
{
    $raw = null;
    $zip = new ZipArchive();
    if ($zip->open($file) === true) { $raw = $zip->getFromName('app.json'); }
    else { $raw = (string)@file_get_contents($file); $zip = null; }   // the older .json backups
    $j = json_decode((string)$raw, true);
    if (!in_array((int)($j['v'] ?? 0), [1, 2], true) || !is_array($j['tables'] ?? null)) throw new RuntimeException('این فایل پشتیبان برنامه نیست.');
    app_schema();
    $cols = function ($tb) { $o = []; foreach (q("SHOW COLUMNS FROM `$tb`") as $c) $o[$c['Field']] = 1; return $o; };
    foreach ($j['tables'] as $tb => $rows) {
        if (!preg_match('/^app_[a-z]+$/', $tb) || !q("SHOW TABLES LIKE '$tb'")) continue;
        $have = $cols($tb);
        q("DELETE FROM `$tb`");
        foreach ($rows as $r) {
            $r = array_intersect_key($r, $have); if (!$r) continue;
            $sql = "INSERT INTO `$tb` (`" . implode('`,`', array_keys($r)) . "`) VALUES (" . implode(',', array_fill(0, count($r), '?')) . ")";
            q($sql, str_repeat('s', count($r)), ...array_map(fn($v) => $v === null ? null : (string)$v, array_values($r)));
        }
    }
    // tie each account to this bot's order of the same config
    $relinked = 0; $lost = 0; $n = 0;
    foreach ($j['remarks'] ?? [] as $aid => $remark) {
        $n++;
        $o = q1("SELECT id, userid FROM orders_list WHERE remark=? ORDER BY id DESC LIMIT 1", 's', (string)$remark);
        if ($o) { q("UPDATE app_accounts SET order_id=?, userid=? WHERE id=?", 'isi', (int)$o['id'], (string)$o['userid'], (int)$aid); $relinked++; }
        else { q("UPDATE app_accounts SET status=0, note=CONCAT('کانفیگ «', ?, '» در این ربات نیست') WHERE id=? AND reseller_id=0", 'si', (string)$remark, (int)$aid); $lost++; }
    }
    if ($zip) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^app-files/([a-z]+_[a-z0-9]+\.(png|jpe?g|webp|mp4|webm|gif))$#', $name, $m)) file_put_contents(app_files_dir() . '/' . $m[1], $zip->getFromIndex($i));
        }
        $zip->close();
    } else {
        foreach ($j['files'] ?? [] as $fn => $b) if (preg_match('/^[a-z]+_[a-z0-9]+\.(png|jpe?g|webp)$/', $fn)) file_put_contents(app_files_dir() . '/' . $fn, base64_decode($b));
    }
    if (is_array($j['cfg'] ?? null)) {   // keep this bot's own build / domain settings
        $keep = array_intersect_key(app_cfg(), array_flip(['apk_url', 'exe_url', 'latest_version', 'min_version', 'enc_key', 'pkg']));
        // a bot set up again from scratch (e.g. after losing the server) has none of these yet: then the backup's
        // values win, above all the key the apps already on people's phones were built with
        $keep = array_filter($keep, function ($v) { return $v !== '' && $v !== null && $v !== 0 && $v !== '0'; });
        app_cfg_put($keep + $j['cfg']);
    }
    return [$n ?: count($j['tables']['app_accounts'] ?? []), $relinked, $lost];
}

/** Send the app backup to the bot owner through their own bot. */
function backup_app_send_to_owner($tenantId, $caption)
{
    $t = tenant_get($tenantId);
    [$path, $name] = backup_app_zip($tenantId);
    $api = rtrim(overal_conf('telegram_api') ?: 'https://api.telegram.org', '/');
    $ch = curl_init("{$api}/bot{$t['bot_token']}/sendDocument");
    sxTelegramCurl($ch);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['chat_id' => $t['admin_id'], 'caption' => $caption, 'document' => new CURLFile($path, 'application/zip', $name)]]);
    $res = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    @unlink($path);
    return !empty($res['ok']);
}
