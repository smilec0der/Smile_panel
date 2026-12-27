<?php
/**
 * Bring previous data back into a bot database.
 *
 *  - source: another bot database (a deleted/expired bot) or an uploaded SmileXray backup (.zip / .sql)
 *  - mode "merge":   keep everything the bot has now and add what is missing (nothing is deleted,
 *                    users are matched by Telegram id, wallets are never doubled, settings stay)
 *  - mode "replace": the bot database becomes an exact copy of the source (settings included)
 *
 * Before any change the current data is saved to the bot's data folder.
 */
require_once __DIR__ . '/master.php';
require_once __DIR__ . '/backup.php';

/** Progress callback for background restores: rs_progress(stage, percent 0..100, detail). */
function rs_progress($stage, $pct = null, $detail = '')
{
    if (!empty($GLOBALS['RS_PROGRESS']) && is_callable($GLOBALS['RS_PROGRESS'])) ($GLOBALS['RS_PROGRESS'])($stage, $pct, $detail);
}

/** Bots whose data can be reused: deleted with database kept, or expired. */
function restore_sources($exceptId = 0)
{
    $out = [];
    foreach (overal_q("SELECT * FROM tenants WHERE id<>? AND (`status`='deleted' OR `status`='expired' OR expires_at < NOW()) ORDER BY id DESC", 'i', (int)$exceptId) ?: [] as $t) {
        $db = tenant_db_name($t['id']);
        $r = master_db()->query("SELECT (SELECT COUNT(*) FROM `{$db}`.`users`) u, (SELECT COUNT(*) FROM `{$db}`.`orders_list`) o");
        if (!$r) continue;               // database was removed
        $c = $r->fetch_assoc();
        $out[] = ['id' => (int)$t['id'], 'username' => $t['bot_username'], 'name' => $t['bot_name'] ?? '', 'title' => $t['title'],
                  'status' => $t['status'], 'users' => (int)$c['u'], 'orders' => (int)$c['o'], 'updated' => $t['updated_at']];
    }
    return $out;
}

/** Load an uploaded backup into a temporary database. Returns its name (caller drops it). */
function restore_load_upload($tmpPath, $origName)
{
    $sql = null;
    if (preg_match('/\.zip$/i', $origName) || strncmp((string)file_get_contents($tmpPath, false, null, 0, 4), "PK\x03\x04", 4) === 0) {
        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true) throw new RuntimeException('فایل zip باز نشد.');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = $zip->getNameIndex($i);
            if (preg_match('/\.sql$/i', $n) && ($sql === null || basename($n) === 'bot-database.sql')) $sql = $zip->getFromIndex($i);
        }
        $zip->close();
        if ($sql === null) throw new RuntimeException('داخل فایل zip، فایل دیتابیس (.sql) پیدا نشد.');
    } else {
        $sql = file_get_contents($tmpPath);
    }
    if (!is_string($sql) || strlen($sql) < 20) throw new RuntimeException('فایل بکاپ خالی یا نامعتبر است.');
    if (substr($sql, 0, 2) === "\x1f\x8b") $sql = gzdecode($sql);

    // only plain table statements; nothing that could touch another database
    $clean = preg_replace('/^\s*(USE|CREATE\s+DATABASE|DROP\s+DATABASE|DELIMITER|LOCK\s+TABLES|UNLOCK\s+TABLES)\b[^\n]*$/mi', '', $sql);
    $clean = preg_replace('#/\*!\d+.*?\*/;?#s', '', $clean);
    if (preg_match('/`[^`\n]+`\s*\.\s*`/', $clean) || preg_match('/\b(overal_master|information_schema|performance_schema)\b/i', $clean)
        || preg_match('/^\s*(GRANT|REVOKE|CREATE\s+USER|SET\s+PASSWORD|LOAD\s+DATA|SELECT\s.+INTO\s+(OUT|DUMP)FILE)\b/mi', $clean)) {
        throw new RuntimeException('این فایل به دیتابیس دیگری اشاره می‌کند و قابل استفاده نیست.');
    }
    if (!preg_match('/CREATE TABLE/i', $clean) || !preg_match('/`?users`?/i', $clean)) throw new RuntimeException('این فایل، بکاپ ربات فروش نیست (جدول کاربران پیدا نشد).');
    // backups made on MariaDB (most WizWiz servers): a plain default on a TEXT/BLOB column is not allowed in MySQL 8;
    // written as an expression it is (8.0.13+), so `step` text NOT NULL DEFAULT 'none' keeps working
    $clean = preg_replace_callback("/^(\s*`[^`]+`\s+(?:tiny|medium|long)?(?:text|blob)\b[^,\n]*?\bDEFAULT\s+)('(?:[^'\\\\]|\\\\.|'')*')/im",
        function ($m) { return $m[1] . '(' . $m[2] . ')'; }, $clean);
    // a phpMyAdmin dump opens a transaction and may never close it: rows after the last table would be lost
    $clean .= "\nCOMMIT;\n";

    $name = overal_conf('tenant_db_prefix') . 'imp' . bin2hex(random_bytes(4));
    if (!master_db()->query("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) throw new RuntimeException('ساخت دیتابیس موقت ناموفق بود: ' . master_db()->error);
    $db = new mysqli(overal_conf('db_host') ?: 'localhost', overal_conf('db_user'), overal_conf('db_pass'), $name);
    $db->set_charset('utf8mb4');
    $ok = $db->multi_query($clean);
    $err = '';
    do {
        if ($r = $db->store_result()) $r->free();
        if ($db->errno) { $err = $db->error; break; }
        if (!$db->more_results()) break;
        // a statement further on failed: keep its message (it used to be lost, leaving only «ناموفق»)
        if (!$db->next_result()) { $err = $db->error ?: 'خطای ناشناخته در یکی از دستورهای فایل'; break; }
    } while (true);
    if (!$ok || $err) $err = $err ?: $db->error;
    $hasUsers = $db->query("SELECT 1 FROM `users` LIMIT 1") !== false;
    $db->close();
    if ($err || !$hasUsers) {
        master_db()->query("DROP DATABASE IF EXISTS `{$name}`");
        throw new RuntimeException('خواندن فایل بکاپ ناموفق بود' . ($err ? ': ' . $err : '.'));
    }
    return $name;
}

/* ---------- helpers ---------- */
function rs_cols($db, $table)
{
    static $cache = [];
    $k = "$db.$table";
    if (!isset($cache[$k])) {
        $cache[$k] = [];
        $r = master_db()->query("SHOW COLUMNS FROM `{$db}`.`{$table}`");
        while ($r && ($c = $r->fetch_assoc())) $cache[$k][] = $c['Field'];
    }
    return $cache[$k];
}
function rs_rows($db, $table, $order = 'id')
{
    $cols = rs_cols($db, $table);
    if (!$cols) return [];
    $r = master_db()->query("SELECT * FROM `{$db}`.`{$table}`" . (in_array($order, $cols, true) ? " ORDER BY `{$order}`" : ''));
    return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
}
/** Insert a row with the columns both databases share; returns the new id. */
function rs_insert($db, $table, $row, $keepId = false)
{
    // v91: columns other WizWiz versions name differently, and required columns the old bot did not have
    foreach (['link' => ['info', 'url'], 'url' => ['link'], 'title' => ['name']] as $want => $from)
        if (!array_key_exists($want, $row) && in_array($want, rs_cols($db, $table), true))
            foreach ($from as $f) if (isset($row[$f]) && $row[$f] !== '') { $row[$want] = $row[$f]; break; }
    foreach (rs_required($db, $table) as $c => $empty) if (!array_key_exists($c, $row)) $row[$c] = $empty;
    $cols = array_values(array_intersect(array_keys($row), rs_cols($db, $table)));
    if (!$keepId) $cols = array_values(array_diff($cols, ['id']));
    if (!$cols) return 0;
    $sql = "INSERT INTO `{$db}`.`{$table}` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
    $stmt = master_db()->prepare($sql);
    if (!$stmt) throw new RuntimeException("{$table}: " . master_db()->error);
    $vals = [];
    foreach ($cols as $c) $vals[] = $row[$c];
    $stmt->bind_param(str_repeat('s', count($vals)), ...$vals);
    if (!$stmt->execute()) {
        // v91: the old bot stored a value this column does not take (an enum without that choice, a shorter text):
        // make room for it once and try again, rather than stopping the whole restore
        $e = $stmt->error; $no = $stmt->errno; $stmt->close();
        static $tried = [];
        if (in_array($no, [1265, 1406, 1366], true) && preg_match("/column '([^']+)'/", $e, $cm) && empty($tried["$db.$table.{$cm[1]}"])
            && rs_widen($db, $table, $cm[1], $row[$cm[1]] ?? null)) {
            $tried["$db.$table.{$cm[1]}"] = 1;
            return rs_insert($db, $table, $row, $keepId);
        }
        // an old value MySQL is strict about (an empty number, a zero date): store it the lenient way, like the old server did
        if (in_array($no, [1265, 1366, 1292, 1048, 1364], true) && empty($tried["lenient.$table"])) {
            $tried["lenient.$table"] = 1;
            $mode = master_db()->query("SELECT @@SESSION.sql_mode")->fetch_row()[0] ?? '';
            master_db()->query("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
            try { return rs_insert($db, $table, $row, $keepId); }
            finally { master_db()->query("SET SESSION sql_mode = '" . master_db()->real_escape_string($mode) . "'"); unset($tried["lenient.$table"]); }
        }
        throw new RuntimeException("{$table}: " . $e);
    }
    $id = $stmt->insert_id;
    $stmt->close();
    return $id;
}
/** NOT NULL columns without a default (other than the id): their empty value, '' or 0 */
function rs_required($db, $table)
{
    static $cache = [];
    $k = "$db.$table";
    if (!isset($cache[$k])) {
        $cache[$k] = [];
        $r = master_db()->query("SHOW COLUMNS FROM `{$db}`.`{$table}`");
        while ($r && ($c = $r->fetch_assoc())) {
            if ($c['Null'] === 'NO' && $c['Default'] === null && stripos($c['Extra'], 'auto_increment') === false)
                $cache[$k][$c['Field']] = preg_match('/int|decimal|float|double|bit|year/i', $c['Type']) ? 0
                    : (preg_match('/^(enum|set)\(\'([^\']*)\'/i', $c['Type'], $em) ? $em[2] : (preg_match('/date|time/i', $c['Type']) ? '1970-01-01 00:00:00' : ''));
        }
    }
    return $cache[$k];
}
/** Let a column take $val: add it to an enum/set, or make a short text column longer. */
function rs_widen($db, $table, $col, $val)
{
    $m = master_db();
    $r = $m->query("SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='" . $m->real_escape_string($db) . "' AND TABLE_NAME='" . $m->real_escape_string($table) . "' AND COLUMN_NAME='" . $m->real_escape_string($col) . "' LIMIT 1");
    $c = $r ? $r->fetch_assoc() : null;
    if (!$c) return false;
    $type = $c['COLUMN_TYPE'];
    $null = $c['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL';
    $def = $c['COLUMN_DEFAULT'] !== null ? " DEFAULT '" . $m->real_escape_string($c['COLUMN_DEFAULT']) . "'" : '';
    if (preg_match('/^(enum|set)\((.*)\)$/i', $type, $tm)) {
        if ($val === null || $val === '') return false;
        $new = $tm[1] . '(' . $tm[2] . ",'" . $m->real_escape_string((string)$val) . "')";
    } elseif (preg_match('/^(var)?char\((\d+)\)$/i', $type, $tm)) {
        $len = max((int)$tm[2] * 2, mb_strlen((string)$val), 64);
        $new = $len > 4000 ? 'TEXT' : 'VARCHAR(' . $len . ')';
        if ($new === 'TEXT') $def = '';
    } else {
        return false;
    }
    return (bool)$m->query("ALTER TABLE `{$db}`.`{$table}` MODIFY `{$col}` {$new} {$null}{$def}");
}
function rs_norm($s) { return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)$s))); }
function rs_url($u) { return rtrim(mb_strtolower(trim((string)$u)), '/'); }

/** Save the bot's current database next to its data before a restore. */
function restore_snapshot($tenantId)
{
    $dir = tenant_data_dir($tenantId) . '/restore-points';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $file = $dir . '/before-restore-' . date('Y-m-d_H-i-s') . '.sql.gz';
    file_put_contents($file, gzencode(backup_bot_sql($tenantId), 6));
    $all = glob($dir . '/*.sql.gz') ?: [];
    sort($all);
    while (count($all) > 5) @unlink(array_shift($all));
    return $file;
}

/**
 * Restore from database $src into the bot $tenantId.
 * Returns ['added' => [table => n], 'skipped' => [table => n], 'snapshot' => path].
 */
function restore_run($tenantId, $src, $mode = 'merge')
{
    $dst = tenant_db_name($tenantId);
    if ($src === $dst) throw new RuntimeException('مبدا و مقصد یکی است.');
    if (!rs_cols($src, 'users')) throw new RuntimeException('دیتابیس مبدا پیدا نشد.');
    if (!rs_cols($dst, 'users')) tenant_db_init($tenantId);
    tenant_db_upgrade($tenantId);
    rs_progress('snapshot', null, '');
    $snapshot = restore_snapshot($tenantId);
    rs_progress('copy', 0, '');
    $added = []; $skipped = [];
    $inc = function (&$arr, $k, $n = 1) { $arr[$k] = ($arr[$k] ?? 0) + $n; };

    if ($mode === 'replace') {
        $r = master_db()->query("SHOW TABLES FROM `{$dst}`");
        $tables = [];
        while ($r && ($row = $r->fetch_row())) $tables[] = $row[0];
        foreach ($tables as $ti => $table) {
            rs_progress('copy', (int)round($ti / max(1, count($tables)) * 100), $table);
            if (!rs_cols($src, $table)) continue;           // table the old bot did not have: leave as is
            master_db()->query("DELETE FROM `{$dst}`.`{$table}`");
            $n = 0;
            foreach (rs_rows($src, $table) as $x) { rs_insert($dst, $table, $x, true); $n++; }
            if ($n) $added[$table] = $n;
        }
        return ['added' => $added, 'skipped' => [], 'snapshot' => $snapshot];
    }

    /* ----- merge ----- */
    rs_progress('copy', 5, 'سرورها');
    // servers (server_info + server_config share the id), matched by panel address
    $srvMap = [];
    $have = [];
    foreach (rs_rows($dst, 'server_config') as $c) $have[rs_url($c['panel_url'])] = (int)$c['id'];
    $srcCfg = [];
    foreach (rs_rows($src, 'server_config') as $c) $srcCfg[(int)$c['id']] = $c;
    foreach (rs_rows($src, 'server_info') as $s) {
        $oid = (int)$s['id'];
        $cfg = $srcCfg[$oid] ?? null;
        $key = $cfg ? rs_url($cfg['panel_url']) : '';
        if ($key !== '' && isset($have[$key])) { $srvMap[$oid] = $have[$key]; $inc($skipped, 'servers'); continue; }
        $nid = rs_insert($dst, 'server_info', $s);
        if ($cfg) { master_db()->query("DELETE FROM `{$dst}`.`server_config` WHERE id=" . (int)$nid); $cfg['id'] = $nid; rs_insert($dst, 'server_config', $cfg, true); }
        $srvMap[$oid] = $nid;
        if ($key !== '') $have[$key] = $nid;
        $inc($added, 'servers');
    }
    $mapSrv = fn($v) => ((int)$v && isset($srvMap[(int)$v])) ? $srvMap[(int)$v] : $v;

    // categories, matched by title (parents first)
    $catMap = [];
    $have = [];
    foreach (rs_rows($dst, 'server_categories') as $c) $have[rs_norm($c['title']) . '|' . (int)$c['parent']] = (int)$c['id'];
    $cats = rs_rows($src, 'server_categories');
    usort($cats, fn($a, $b) => ((int)$a['parent'] <=> (int)$b['parent']) ?: ((int)$a['id'] <=> (int)$b['id']));
    foreach ($cats as $c) {
        $oid = (int)$c['id'];
        $c['parent'] = (int)$c['parent'] ? ($catMap[(int)$c['parent']] ?? $c['parent']) : 0;
        $c['server_id'] = (string)$mapSrv($c['server_id']);
        $key = rs_norm($c['title']) . '|' . (int)$c['parent'];
        if (isset($have[$key])) { $catMap[$oid] = $have[$key]; $inc($skipped, 'categories'); continue; }
        $catMap[$oid] = $have[$key] = rs_insert($dst, 'server_categories', $c);
        $inc($added, 'categories');
    }

    // plans, matched by title + server + category + days + volume + price
    $planMap = [];
    $pkey = fn($p) => implode('|', [rs_norm($p['title']), (int)$p['server_id'], (int)$p['catid'], (float)$p['days'], (float)$p['volume'], (int)$p['price']]);
    $have = [];
    foreach (rs_rows($dst, 'server_plans') as $p) $have[$pkey($p)] = (int)$p['id'];
    foreach (rs_rows($src, 'server_plans') as $p) {
        $oid = (int)$p['id'];
        $p['server_id'] = $mapSrv($p['server_id']);
        $p['catid'] = $catMap[(int)$p['catid']] ?? $p['catid'];
        $k = $pkey($p);
        if (isset($have[$k])) { $planMap[$oid] = $have[$k]; $inc($skipped, 'plans'); continue; }
        $planMap[$oid] = $have[$k] = rs_insert($dst, 'server_plans', $p);
        $inc($added, 'plans');
    }

    rs_progress('copy', 30, 'کاربران');
    // users, matched by Telegram id; existing users (and their wallets) are left untouched
    $have = [];
    $r = master_db()->query("SELECT userid FROM `{$dst}`.`users`");
    while ($r && ($u = $r->fetch_row())) $have[(string)$u[0]] = true;
    foreach (rs_rows($src, 'users') as $u) {
        if (isset($have[(string)$u['userid']])) { $inc($skipped, 'users'); continue; }
        $u['step'] = $u['step'] === 'banned' ? 'banned' : 'none';
        rs_insert($dst, 'users', $u);
        $have[(string)$u['userid']] = true;
        $inc($added, 'users');
    }

    rs_progress('copy', 50, 'کانفیگ‌ها');
    // configs / orders, matched by uuid + remark
    $okey = fn($o) => rs_norm($o['uuid']) . '|' . rs_norm($o['remark']) . '|' . (string)$o['userid'];
    $have = [];
    foreach (rs_rows($dst, 'orders_list') as $o) $have[$okey($o)] = true;
    foreach (rs_rows($src, 'orders_list') as $o) {
        if (isset($have[$okey($o)])) { $inc($skipped, 'orders'); continue; }
        $o['server_id'] = $mapSrv($o['server_id']);
        $o['fileid'] = $planMap[(int)$o['fileid']] ?? $o['fileid'];
        rs_insert($dst, 'orders_list', $o);
        $have[$okey($o)] = true;
        $inc($added, 'orders');
    }

    rs_progress('copy', 70, 'پرداخت‌ها و کدهای تخفیف');
    // payments and discount codes, matched by their hash
    foreach (['pays' => 'payments', 'discounts' => 'discounts'] as $table => $label) {
        $have = [];
        foreach (rs_rows($dst, $table) as $x) $have[(string)$x['hash_id']] = true;
        foreach (rs_rows($src, $table) as $x) {
            if (isset($have[(string)$x['hash_id']])) { $inc($skipped, $label); continue; }
            if ($table === 'pays' && isset($x['plan_id']) && in_array($x['type'] ?? '', ['BUY_SUB'], true)) $x['plan_id'] = $planMap[(int)$x['plan_id']] ?? $x['plan_id'];
            rs_insert($dst, $table, $x);
            $have[(string)$x['hash_id']] = true;
            $inc($added, $label);
        }
    }

    rs_progress('copy', 85, 'تیکت‌ها');
    // tickets with their messages
    $have = [];
    foreach (rs_rows($dst, 'chats') as $c) $have[$c['user_id'] . '|' . $c['create_date'] . '|' . rs_norm($c['title'])] = true;
    $msgs = [];
    foreach (rs_rows($src, 'chats_info') as $m) $msgs[(int)$m['chat_id']][] = $m;
    foreach (rs_rows($src, 'chats') as $c) {
        $k = $c['user_id'] . '|' . $c['create_date'] . '|' . rs_norm($c['title']);
        if (isset($have[$k])) { $inc($skipped, 'tickets'); continue; }
        $nid = rs_insert($dst, 'chats', $c);
        foreach ($msgs[(int)$c['id']] ?? [] as $m) { $m['chat_id'] = $nid; rs_insert($dst, 'chats_info', $m); }
        $have[$k] = true;
        $inc($added, 'tickets');
    }

    // extra volume / time packages, matched by size + price
    foreach (['increase_plan' => 'volume packs', 'increase_day' => 'time packs'] as $table => $label) {
        $have = [];
        foreach (rs_rows($dst, $table) as $x) $have[(float)$x['volume'] . '|' . (int)$x['price']] = true;
        foreach (rs_rows($src, $table) as $x) {
            $k = (float)$x['volume'] . '|' . (int)$x['price'];
            if (isset($have[$k])) { $inc($skipped, $label); continue; }
            rs_insert($dst, $table, $x);
            $have[$k] = true;
            $inc($added, $label);
        }
    }
    // purchases of extra volume/time
    $have = [];
    foreach (rs_rows($dst, 'increase_order') as $x) $have[$x['userid'] . '|' . rs_norm($x['remark']) . '|' . $x['date']] = true;
    foreach (rs_rows($src, 'increase_order') as $x) {
        $k = $x['userid'] . '|' . rs_norm($x['remark']) . '|' . $x['date'];
        if (isset($have[$k])) continue;
        $x['server_id'] = $mapSrv($x['server_id']);
        rs_insert($dst, 'increase_order', $x);
        $have[$k] = true;
    }
    rs_progress('copy', 95, 'سایر موارد');
    // apps, blocked users, SSH backup servers
    foreach ([['needed_sofwares', fn($x) => rs_url($x['link']), 'apps'],
              ['black_list', fn($x) => (string)$x['info'], 'blocked'],
              ['servers', fn($x) => $x['ip'] . '|' . $x['panel'], 'backup servers']] as [$table, $kf, $label]) {
        $have = [];
        foreach (rs_rows($dst, $table) as $x) $have[$kf($x)] = true;
        foreach (rs_rows($src, $table) as $x) {
            if (isset($have[$kf($x)])) { $inc($skipped, $label); continue; }
            rs_insert($dst, $table, $x);
            $have[$kf($x)] = true;
            $inc($added, $label);
        }
    }
    return ['added' => $added, 'skipped' => $skipped, 'snapshot' => $snapshot];
}

/** Human readable result, e.g. «۱۲۰ کاربر، ۳۴ سفارش اضافه شد · ۱۵ مورد تکراری رد شد». */
function restore_summary($res, $mode)
{
    $fa = ['users' => 'کاربر', 'orders' => 'کانفیگ', 'payments' => 'پرداخت', 'servers' => 'سرور', 'categories' => 'دسته', 'plans' => 'پلن',
           'discounts' => 'کد تخفیف', 'tickets' => 'تیکت', 'volume packs' => 'بسته حجم', 'time packs' => 'بسته زمان', 'apps' => 'نرم‌افزار',
           'blocked' => 'کاربر مسدود', 'backup servers' => 'سرور بکاپ', 'orders_list' => 'کانفیگ', 'pays' => 'پرداخت',
           'server_info' => 'سرور', 'server_plans' => 'پلن', 'server_categories' => 'دسته', 'chats' => 'تیکت', 'setting' => 'تنظیم'];
    $num = fn($n) => strtr((string)$n, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
    if ($mode === 'replace') $fa['servers'] = 'سرور بکاپ';
    $parts = [];
    foreach ($res['added'] as $k => $n) if (isset($fa[$k]) && $n) $parts[] = $num($n) . ' ' . $fa[$k];
    $txt = $parts ? implode('، ', array_slice($parts, 0, 8)) . ($mode === 'replace' ? ' جایگزین شد' : ' اضافه شد') : 'مورد جدیدی برای اضافه کردن نبود';
    $sk = array_sum($res['skipped']);
    if ($sk) $txt .= ' · ' . $num($sk) . ' مورد تکراری رد شد';
    return $txt;
}
