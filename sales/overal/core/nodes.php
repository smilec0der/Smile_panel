<?php
/**
 * v50: bots on several servers.
 *
 * The server you manage everything from is the «main» one (node 0). Every other server («node») runs its own copy of Overal
 * with its own database; it holds only the bots placed on it. The main panel talks to a node through node/api.php,
 * each request signed with that node's key (HMAC-SHA256 of "<time>.<body>").
 *
 * The main server keeps the list of every bot (tenants), its expiry and plan; a node gets a copy of the rows of its bots
 * (pushed by node_sync) and answers their Telegram updates. Bots have the same id everywhere, so their addresses
 * (…/t/<id>/) and database names only change by server.
 */
require_once __DIR__ . '/master.php';
require_once __DIR__ . '/opay_master.php';

/** Is this install a node that a main server manages? (config: node_key + master_url) */
function node_is_node() { return (string)overal_conf('node_key') !== '' && (string)overal_conf('master_url') !== ''; }

function node_get($id) { return $id ? (overal_q("SELECT * FROM nodes WHERE id=?", 'i', (int)$id)[0] ?? null) : null; }
function node_all() { return @overal_q("SELECT * FROM nodes ORDER BY id") ?: []; }
function node_info($n) { return json_decode((string)($n['info'] ?? ''), true) ?: []; }
function node_name($id) { if (!$id) return 'سرور اصلی'; $n = node_get($id); return $n ? $n['name'] : 'سرور #' . (int)$id; }
function node_key($n) { return overal_decrypt((string)$n['api_key_enc']); }

/** Signed call to a node. Returns the decoded answer; throws when the node cannot be reached or says no. */
function node_call($n, $action, array $p = [], $timeout = 60)
{
    $body = json_encode(['a' => $action, 'p' => $p], JSON_UNESCAPED_UNICODE);
    $ts = (string)time();
    $ch = curl_init(rtrim($n['base_url'], '/') . '/node/api.php');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Node-Time: ' . $ts, 'X-Node-Sig: ' . hash_hmac('sha256', $ts . '.' . $body, node_key($n))]]);
    $raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($raw === false || $raw === '') throw new RuntimeException('سرور «' . $n['name'] . '» جواب نداد' . ($err ? ' (' . $err . ')' : '') . '.');
    $j = json_decode($raw, true);
    if (!is_array($j)) throw new RuntimeException('جواب نامعتبر از سرور «' . $n['name'] . '» (HTTP ' . $code . ').');
    if (empty($j['ok'])) throw new RuntimeException('سرور «' . $n['name'] . '»: ' . ($j['error'] ?? 'خطای ناشناخته'));
    return $j['r'] ?? [];
}
/** Run an operation on a bot's server: here (node 0) or on a node. */
function node_exec($nodeId, $action, array $p = [], $timeout = 60)
{
    if (!(int)$nodeId) return node_op($action, $p);
    $n = node_get($nodeId);
    if (!$n) throw new RuntimeException('سرور #' . (int)$nodeId . ' پیدا نشد.');
    return node_call($n, $action, $p, $timeout);
}

/** Where a new bot goes: the chosen server, or (auto) the online server with the fewest bots that takes new bots. */
function node_pick($choice)
{
    if ($choice !== 'auto') return (int)$choice;
    $load = [0 => (int)(overal_q("SELECT COUNT(*) c FROM tenants WHERE node_id=0 AND `status`<>'deleted'")[0]['c'] ?? 0)];
    if (overal_setting('NODE_MAIN_NEW', '1') !== '1') unset($load[0]);
    foreach (node_all() as $n) {
        if (!(int)$n['accept_new'] || $n['status'] !== 'online') continue;
        $load[(int)$n['id']] = (int)(overal_q("SELECT COUNT(*) c FROM tenants WHERE node_id=? AND `status`<>'deleted'", 'i', $n['id'])[0]['c'] ?? 0);
    }
    if (!$load) return 0;
    asort($load);
    return (int)array_key_first($load);
}

/* ---------------------------------------------------------------- what a server can do for the main panel */

/** The row a node needs to run a bot, from the main list. */
function node_tenant_payload($t)
{
    $creds = function_exists('tenant_panel_creds') && !empty($t['panel_pass_enc']) ? overal_decrypt((string)$t['panel_pass_enc']) : '';
    $keep = ['id', 'title', 'bot_token', 'bot_id', 'bot_username', 'bot_name', 'admin_id', 'plan', 'status', 'suspend_reason', 'expires_at', 'webhook_secret',
        'note', 'panel_user', 'panel_lang', 'panel_theme', 'backup_on_expire', 'plan_id', 'features'];
    $row = array_intersect_key($t, array_flip($keep));
    $row['panel_pass'] = $creds;
    $row['opay'] = function_exists('opay_allowed') ? (int)opay_allowed((int)$t['id']) : 1;
    $row['grace'] = function_exists('remind_grace_days') ? remind_grace_days() : 0;
    return $row;
}

/** Copies a bot row sent by the main server into this server's list. */
function node_put_row(array $r)
{
    $id = (int)($r['id'] ?? 0);
    if ($id < 1 || empty($r['bot_token'])) throw new RuntimeException('bad tenant row');
    $cols = ['title', 'bot_token', 'bot_id', 'bot_username', 'bot_name', 'admin_id', 'plan', 'status', 'suspend_reason', 'expires_at', 'webhook_secret',
        'note', 'panel_user', 'panel_lang', 'panel_theme', 'backup_on_expire', 'plan_id', 'features'];
    $vals = []; foreach ($cols as $c) $vals[$c] = isset($r[$c]) ? (string)$r[$c] : null;
    if ($vals['features'] === null) $vals['features'] = '';
    $exists = (bool)overal_q("SELECT id FROM tenants WHERE id=?", 'i', $id);
    $set = []; $types = ''; $args = [];
    foreach ($vals as $c => $v) { if ($v === null) continue; $set[] = "`$c`=?"; $types .= 's'; $args[] = $v; }
    if ($exists) { $types .= 'i'; $args[] = $id; overal_q("UPDATE tenants SET " . implode(',', $set) . ", node_id=0 WHERE id=?", $types, ...$args); }
    else {
        // the same bot id must not be another bot's here
        overal_q("DELETE FROM tenants WHERE bot_id=? AND id<>?", 'ii', (int)$vals['bot_id'], $id);
        $names = array_keys(array_filter($vals, fn($v) => $v !== null));
        overal_q("INSERT INTO tenants (id, " . implode(',', array_map(fn($c) => "`$c`", $names)) . ", node_id, moved_at) VALUES (?" . str_repeat(',?', count($names)) . ", 0, NULL)",
            'i' . str_repeat('s', count($names)), $id, ...array_values(array_filter($vals, fn($v) => $v !== null)));
    }
    if (!empty($r['panel_pass'])) overal_q("UPDATE tenants SET panel_pass_enc=? WHERE id=?", 'si', overal_encrypt((string)$r['panel_pass']), $id);
    if (isset($r['opay']) && function_exists('opay_set_allowed')) opay_set_allowed($id, (bool)$r['opay']);
    if (isset($r['grace']) && (string)overal_setting('GRACE_DAYS', '0') !== (string)(int)$r['grace']) overal_setting_put('GRACE_DAYS', (string)(int)$r['grace']);
    return tenant_get($id);
}

/** Row counts that prove a copy is complete. */
function node_counts($id)
{
    $name = tenant_db_name($id);
    $out = [];
    foreach (['users', 'orders_list', 'pays', 'server_info', 'server_plans', 'setting'] as $tb) {
        $r = master_db()->query("SELECT COUNT(*) FROM `{$name}`.`{$tb}`");
        $out[$tb] = $r ? (int)$r->fetch_row()[0] : -1;
    }
    return $out;
}

/** Packs one bot (database + files) into a zip, for moving it. Returns the file path. */
function node_export_local($id)
{
    require_once __DIR__ . '/backup.php';
    if (!class_exists('ZipArchive')) throw new RuntimeException('افزونه php-zip روی این سرور نصب نیست.');
    $dir = rtrim(overal_conf('data_dir'), '/') . '/moves';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    foreach (glob($dir . '/*.zip') ?: [] as $old) if (filemtime($old) < time() - 86400) @unlink($old);
    $tok = bin2hex(random_bytes(16));
    $file = "$dir/$tok.zip";
    $z = new ZipArchive();
    if ($z->open($file, ZipArchive::CREATE) !== true) throw new RuntimeException('ساخت فایل انتقال ممکن نشد.');
    $z->addFromString('db.sql', backup_bot_sql($id));
    $t = tenant_get($id);
    $z->addFromString('meta.json', json_encode(['id' => (int)$id, 'counts' => node_counts($id), 'at' => time(), 'bot' => $t['bot_username'] ?? ''], JSON_UNESCAPED_UNICODE));
    $base = rtrim(overal_conf('data_dir'), '/') . '/t' . (int)$id;
    if (is_dir($base)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile() && $f->getSize() < 200 * 1048576) $z->addFile($f->getPathname(), 'files/' . substr($f->getPathname(), strlen($base) + 1));
    }
    $z->close();
    return [$tok, $file];
}

/** Unpacks a moved bot here: database replaced, files copied. The bot is not answered here until «activate». */
function node_import_local($id, $zipFile)
{
    $z = new ZipArchive();
    if ($z->open($zipFile) !== true) throw new RuntimeException('فایل انتقال خراب است.');
    $meta = json_decode((string)$z->getFromName('meta.json'), true) ?: [];
    if ((int)($meta['id'] ?? 0) !== (int)$id) { $z->close(); throw new RuntimeException('این فایل مال ربات دیگری است.'); }
    $sql = (string)$z->getFromName('db.sql');
    if (!preg_match('/CREATE TABLE/i', $sql)) { $z->close(); throw new RuntimeException('دیتابیس داخل فایل انتقال خالی است.'); }
    $name = tenant_db_name($id);
    $m = master_db();
    if (!$m->query("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) throw new RuntimeException('ساخت دیتابیس: ' . $m->error);
    $db = new mysqli(overal_conf('db_host') ?: 'localhost', overal_conf('db_user'), overal_conf('db_pass'), $name);
    if ($db->connect_error) throw new RuntimeException('اتصال به دیتابیس ربات ناموفق بود.');
    $db->set_charset('utf8mb4');
    if (!$db->multi_query($sql)) throw new RuntimeException('بازگردانی دیتابیس: ' . $db->error);
    do { if ($r = $db->store_result()) $r->free(); } while ($db->more_results() && $db->next_result());
    if ($db->errno) throw new RuntimeException('بازگردانی دیتابیس: ' . $db->error);
    $db->close();
    $base = rtrim(overal_conf('data_dir'), '/') . '/t' . (int)$id;
    if (!is_dir($base)) @mkdir($base, 0750, true);
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = $z->getNameIndex($i);
        if (strpos($n, 'files/') !== 0 || substr($n, -1) === '/' || strpos($n, '..') !== false) continue;
        $dest = $base . '/' . substr($n, 6);
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0750, true);
        file_put_contents($dest, $z->getFromIndex($i));
    }
    $z->close();
    if (function_exists('tenant_db_upgrade')) tenant_db_upgrade($id);
    return ['counts' => node_counts($id), 'src' => $meta['counts'] ?? []];
}

/** Downloads a file another server prepared (node/dl.php). */
function node_fetch($url, $dest)
{
    $fp = fopen($dest, 'w');
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_FILE => $fp, CURLOPT_TIMEOUT => 900, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false]);
    $ok = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch); fclose($fp);
    if (!$ok || $code !== 200 || filesize($dest) < 100) { @unlink($dest); throw new RuntimeException('دریافت فایل انتقال ناموفق بود' . ($err ? ': ' . $err : ' (HTTP ' . $code . ')') . '.'); }
}

/** Last time a bot got a Telegram update (written by the webhook, at most once a minute). */
function node_last_seen($id) { $f = rtrim(overal_conf('data_dir'), '/') . '/t' . (int)$id . '/last_update'; return is_file($f) ? filemtime($f) : 0; }
/** Updates per hour for the last 24 hours (oldest first). Old hour files are removed. */
function node_hits($id)
{
    $d = rtrim(overal_conf('data_dir'), '/') . '/t' . (int)$id . '/hits';
    $out = [];
    for ($i = 23; $i >= 0; $i--) { $f = $d . '/' . date('YmdH', time() - $i * 3600); $out[] = is_file($f) ? (int)filesize($f) : 0; }
    if (is_dir($d) && mt_rand(1, 20) === 1) foreach (glob($d . '/*') ?: [] as $f) if (filemtime($f) < time() - 2 * 86400) @unlink($f);
    return $out;
}

/** Operations of this server (the same code answers the main panel locally and node/api.php remotely). */
function node_op($a, array $p)
{
    $id = (int)($p['id'] ?? 0);
    switch ($a) {
        case 'status':
            require_once __DIR__ . '/sysinfo.php';
            $mem = sys_meminfo(); $dt = @disk_total_space('/') ?: 1; $df = @disk_free_space('/') ?: 0;
            $ts = overal_q("SELECT id, status, expires_at, moved_at FROM tenants WHERE `status`<>'deleted'") ?: [];
            $live = array_filter($ts, fn($t) => empty($t['moved_at']));
            return ['ver' => trim((string)@file_get_contents(__DIR__ . '/../VERSION')), 'cpu' => round((sys_cpu_usage(200)['total'] ?? 0)), 'cores' => (int)trim((string)@shell_exec('nproc 2>/dev/null')) ?: 1,
                'mem' => $mem['total'] ? round(100 * $mem['used'] / $mem['total']) : 0, 'mem_mb' => round(($mem['total'] ?? 0) / 1048576), 'disk' => round(100 * ($dt - $df) / $dt),
                'disk_free_gb' => round($df / 1073741824, 1), 'bots' => count($live), 'php' => PHP_VERSION, 'at' => time()];
        case 'tenants':
            $out = [];
            foreach (overal_q("SELECT id, moved_at FROM tenants WHERE `status`<>'deleted'") ?: [] as $t) {
                if (!empty($t['moved_at'])) continue;
                $name = tenant_db_name($t['id']);
                $r = master_db()->query("SELECT (SELECT COUNT(*) FROM `{$name}`.`users`) u, (SELECT COUNT(*) FROM `{$name}`.`orders_list`) o,
                    (SELECT COALESCE(SUM(price),0) FROM `{$name}`.`pays` WHERE state IN ('paid','paid_with_wallet','approved') AND request_date > " . (int)strtotime('today') . ") s");
                $row = $r ? $r->fetch_assoc() : ['u' => '-', 'o' => '-', 's' => 0];
                $row['seen'] = node_last_seen($t['id']);
                $out[(int)$t['id']] = $row;
            }
            return $out;
        case 'put':
            $t = node_put_row((array)($p['row'] ?? []));
            $created = false;
            if (!empty($p['init']) && !master_db()->query("SELECT 1 FROM `" . tenant_db_name($t['id']) . "`.`setting` LIMIT 1")) { tenant_db_init($t['id']); $created = true; }
            if (!empty($p['init'])) tenant_data_dir($t['id']);
            $wh = null;
            if (!empty($p['webhook'])) { overal_q("UPDATE tenants SET moved_at=NULL, moved_url='' WHERE id=?", 'i', $t['id']); $wh = tenant_set_webhook(tenant_get($t['id']), !empty($p['drop'])); }
            return ['created' => $created, 'webhook' => $wh];
        case 'export':
            if (!tenant_get($id)) throw new RuntimeException('این ربات روی این سرور نیست.');
            [$tok, $file] = node_export_local($id);
            return ['url' => rtrim(overal_conf('base_url'), '/') . '/node/dl.php?f=' . $tok, 'size' => filesize($file), 'counts' => node_counts($id)];
        case 'import':
            $row = (array)($p['row'] ?? []);
            if ((int)($row['id'] ?? 0) !== $id) throw new RuntimeException('bad row');
            $tmp = rtrim(overal_conf('data_dir'), '/') . '/moves'; if (!is_dir($tmp)) @mkdir($tmp, 0750, true);
            $f = $tmp . '/in-' . $id . '-' . bin2hex(random_bytes(4)) . '.zip';
            if (!empty($p['file']) && is_file($p['file'])) copy($p['file'], $f); else node_fetch((string)$p['url'], $f);
            $was = tenant_get($id);
            node_put_row($row);
            overal_q("UPDATE tenants SET moved_at=NOW() WHERE id=?", 'i', $id);      // not answered here until «activate»
            try { $res = node_import_local($id, $f); } catch (Throwable $e) { if (!$was) overal_q("DELETE FROM tenants WHERE id=?", 'i', $id); @unlink($f); throw $e; }
            @unlink($f);
            return $res;
        case 'counts':
            return node_counts($id);
        case 'activate':
            $t = tenant_get($id);
            if (!$t) throw new RuntimeException('این ربات روی این سرور نیست.');
            overal_q("UPDATE tenants SET moved_at=NULL, moved_url='', node_id=0 WHERE id=?", 'i', $id);
            $wh = tenant_set_webhook(tenant_get($id), false);
            if (empty($wh['ok'])) { overal_q("UPDATE tenants SET moved_at=NOW() WHERE id=?", 'i', $id); throw new RuntimeException('وبهوک ست نشد: ' . ($wh['description'] ?? '')); }
            return ['webhook' => true];
        case 'deactivate':
            // the bot now answers from another server; its copy here stays (for «برگشت») but is not used, and old links follow it
            overal_q("UPDATE tenants SET moved_at=NOW(), moved_url=? WHERE id=?", 'si', (string)($p['to'] ?? ''), $id);
            return ['ok' => 1];
        case 'drop':
            $t = tenant_get($id);
            if ($t && empty($t['moved_at']) && empty($p['force'])) throw new RuntimeException('این ربات روی این سرور فعال است؛ حذف نشد.');
            tenant_db_drop($id);
            rrmdir(rtrim(overal_conf('data_dir'), '/') . '/t' . $id);
            overal_q("DELETE FROM tenants WHERE id=?", 'i', $id);
            return ['ok' => 1];
        case 'login':
            return ['url' => overal_panel_login_link($id)];
        case 'webhook_info':
            $out = [];
            foreach ((array)($p['ids'] ?? []) as $tid) {
                $t = tenant_get((int)$tid); if (!$t || !empty($t['moved_at'])) continue;
                $i = tg($t['bot_token'], 'getWebhookInfo', [], 8);
                $out[(int)$tid] = ['ok' => !empty($i['ok']), 'err' => $i['description'] ?? '', 'url' => $i['result']['url'] ?? '', 'pending' => (int)($i['result']['pending_update_count'] ?? 0),
                    'last_error' => $i['result']['last_error_message'] ?? '', 'last_error_at' => (int)($i['result']['last_error_date'] ?? 0), 'seen' => node_last_seen($tid), 'hits' => node_hits($tid),
                    'expect' => tenant_bot_url($tid) . 'bot.php'];
            }
            return $out;
        case 'fix_webhook':
            $t = tenant_get($id); if (!$t) throw new RuntimeException('این ربات روی این سرور نیست.');
            return tenant_set_webhook($t, false);
        case 'bcast':
            require_once __DIR__ . '/bcast.php';
            return bcast_enqueue_local((array)($p['ids'] ?? []), (array)($p['job'] ?? []));
        case 'bstatus':
            require_once __DIR__ . '/bcast.php';
            return bcast_status_local((array)($p['map'] ?? []));
        case 'bstop':
            require_once __DIR__ . '/bcast.php';
            return bcast_stop_local((array)($p['map'] ?? []), (string)($p['how'] ?? 'stop'));
        case 'umsg':           // v50: a message to one user, sent by the bot they use
            $t = tenant_get($id); if (!$t || !empty($t['moved_at'])) throw new RuntimeException('این ربات روی این سرور نیست.');
            return tg($t['bot_token'], 'sendMessage', ['chat_id' => (string)($p['uid'] ?? ''), 'text' => mb_substr((string)($p['text'] ?? ''), 0, 4000), 'parse_mode' => 'HTML'], 15);
        case 'usearch':
            require_once __DIR__ . '/bcast.php';
            return usearch_local((string)($p['q'] ?? ''));
        case 'padds':   // v71: the platform owner's app ads, kept as a file for this server's apps
            require_once __DIR__ . '/padds.php';
            @file_put_contents(pad_dir() . '/.pushed.json', json_encode(array_values((array)($p['rows'] ?? [])), JSON_UNESCAPED_UNICODE), LOCK_EX);
            pad_clear_cache();
            return ['ok' => true];
        case 'padstats':
            require_once __DIR__ . '/padds.php';
            return ['rows' => pad_stats_local((int)($p['days'] ?? 30)), 'daily' => pad_daily_local(14)];
        case 'banner':
            overal_setting_put('OWNER_BANNER', json_encode((array)($p['banner'] ?? []), JSON_UNESCAPED_UNICODE));
            return ['ok' => 1];
        case 'update':
            require_once __DIR__ . '/updater.php';
            $dir = upd_dir(); $dest = $dir . '/upload.zip';
            node_fetch((string)$p['url'], $dest);
            $chk = upd_check_zip($dest);
            if (!empty($chk['error'])) throw new RuntimeException($chk['error']);
            $out = @shell_exec('sudo -n /usr/local/sbin/overal-ctl update 2>&1');
            return ['started' => true, 'out' => trim((string)$out)];
    }
    throw new RuntimeException('unknown action ' . $a);
}

/* ---------------------------------------------------------------- keeping nodes in step (main server cron) */

/** Pushes a bot's row to its node (expiry, status, plan …). */
function node_sync_tenant($id)
{
    $t = tenant_get($id);
    if (!$t || !(int)$t['node_id']) return;
    $n = node_get($t['node_id']);
    if (!$n) return;
    node_call($n, 'put', ['row' => node_tenant_payload($t)], 20);
}

/** Every minute on the main server: ping nodes, push changed bot rows, refresh numbers. */
function node_cron()
{
    foreach (node_all() as $n) {
        $prev = $n['status'];
        try {
            $st = node_call($n, 'status', [], 12);
            $info = node_info($n);
            $info['status'] = $st;
            $since = $n['synced_at'] ?: '2000-01-01';
            foreach (overal_q("SELECT * FROM tenants WHERE node_id=? AND updated_at >= ?", 'is', $n['id'], $since) ?: [] as $t) {
                try { node_call($n, 'put', ['row' => node_tenant_payload($t)], 20); } catch (Throwable $e) { tenant_log($t['id'], 'node_sync_failed', $e->getMessage()); }
            }
            if ((int)date('i') % 5 === 0 || empty($info['tenants'])) { try { $info['tenants'] = node_call($n, 'tenants', [], 30); } catch (Throwable $e) {} }
            overal_q("UPDATE nodes SET `status`='online', last_seen=NOW(), synced_at=NOW(), info=? WHERE id=?", 'si', json_encode($info, JSON_UNESCAPED_UNICODE), $n['id']);
            if ($prev === 'offline') node_alert("🟢 سرور ربات‌ها «{$n['name']}» دوباره در دسترس است.");
        } catch (Throwable $e) {
            overal_q("UPDATE nodes SET `status`='offline' WHERE id=?", 'i', $n['id']);
            if ($prev === 'online') node_alert("🔴 سرور ربات‌ها «{$n['name']}» جواب نمی‌دهد.\n" . $e->getMessage());
        }
    }
}
function node_alert($text)
{
    $tok = overal_conf('owner_bot_token'); $chat = overal_conf('owner_chat_id');
    if ($tok && $chat) tg($tok, 'sendMessage', ['chat_id' => $chat, 'text' => $text]);
}

