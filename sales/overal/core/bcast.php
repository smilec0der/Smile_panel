<?php
/**
 * v50: messages from the main panel through many bots at once.
 * - kind «users»: every chosen bot sends to its own users (its normal broadcast queue, settings/messageoveral.php, run by cron);
 * - kind «owners»: a message to each bot owner (through the owner's own bot) and/or a banner on top of their web panel.
 * bcast_jobs.progress = {tenant id: {n: node, s: send_list id, t: total users}}
 */
require_once __DIR__ . '/master.php';
require_once __DIR__ . '/nodes.php';

const BCAST_AUD = ['all' => 'همه کاربران', 'active' => 'کاربران با سرویس فعال', 'buyers' => 'همه خریدارها', 'noconf' => 'استارت زده ولی خرید نکرده',
    'expired' => 'سرویسشان تمام شده', 'nobuy30' => '۳۰ روز خرید نکرده', 'agents' => 'نمایندگان'];

function bcast_where($t)
{
    $now = time();
    switch ($t) {
        case 'active': return "EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid AND o.status=1 AND (o.expire_date=0 OR o.expire_date > $now))";
        case 'buyers': return "EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid AND o.amount>0)";
        case 'noconf': return "NOT EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid)";
        case 'expired': return "EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid) AND NOT EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid AND o.status=1 AND o.expire_date > $now)";
        case 'nobuy30': return "NOT EXISTS (SELECT 1 FROM orders_list o WHERE o.userid=users.userid AND o.amount>0 AND CAST(o.date AS SIGNED) > " . ($now - 30 * 86400) . ")";
        case 'agents': return "is_agent=1";
    }
    return '1=1';
}
function bcast_tdb($id)
{
    $db = new mysqli(overal_conf('db_host') ?: 'localhost', overal_conf('db_user'), overal_conf('db_pass'), tenant_db_name($id));
    if ($db->connect_error) return null;
    $db->set_charset('utf8mb4');
    return $db;
}
function bcast_meta_get($db)
{
    $r = $db->query("SELECT value FROM setting WHERE type='SEND_META'");
    return $r && ($x = $r->fetch_row()) ? (json_decode((string)$x[0], true) ?: []) : [];
}
function bcast_meta_put($db, array $m)
{
    $v = $db->real_escape_string(json_encode($m));
    if ($db->query("SELECT 1 FROM setting WHERE type='SEND_META'")->num_rows) $db->query("UPDATE setting SET value='$v' WHERE type='SEND_META'");
    else $db->query("INSERT INTO setting (type, value) VALUES ('SEND_META', '$v')");
}

/** Puts the job in each bot's broadcast queue on this server. Returns {tenant id: {s, t}}. */
function bcast_enqueue_local(array $ids, array $job)
{
    $out = [];
    $aud = isset(BCAST_AUD[$job['aud'] ?? '']) ? $job['aud'] : 'all';
    foreach ($ids as $id) {
        $id = (int)$id;
        $t = tenant_get($id);
        if (!$t || !empty($t['moved_at']) || !tenant_is_active($t)) { $out[$id] = ['err' => 'ربات فعال نیست']; continue; }
        $db = bcast_tdb($id);
        if (!$db) { $out[$id] = ['err' => 'دیتابیس']; continue; }
        if (($job['mode'] ?? 'html') === 'copy') {
            $cid = (int)$job['chat']; $mid = (int)$job['msg'];
            $db->query("INSERT INTO send_list (type, chat_id, message_id, state) VALUES ('copyall', $cid, $mid, 1)");
        } else {
            $txt = $db->real_escape_string(json_encode(['html' => (string)($job['html'] ?? ''), 'btn_text' => (string)($job['btn_text'] ?? ''), 'btn_url' => (string)($job['btn_url'] ?? ''),
                'pin' => !empty($job['pin']), 'photo' => (string)($job['photo'] ?? ''), 'video' => (string)($job['video'] ?? '')], JSON_UNESCAPED_UNICODE));
            $db->query("INSERT INTO send_list (type, text, state) VALUES ('webhtml', '$txt', 1)");
        }
        $sid = (int)$db->insert_id;
        $total = (int)($db->query("SELECT COUNT(*) FROM users WHERE " . bcast_where($aud))->fetch_row()[0] ?? 0);
        $m = bcast_meta_get($db);
        foreach (array_keys($m) as $k) if ((int)$k < $sid - 50) unset($m[$k]);
        $m[(string)$sid] = ['t' => $aud, 'pin' => ($job['mode'] ?? '') === 'copy' && !empty($job['pin']), 'quiet' => 1, 'b' => (int)($job['speed'] ?? 300), 'total' => $total, 'job' => (int)($job['id'] ?? 0)];
        bcast_meta_put($db, $m);
        $db->close();
        $out[$id] = ['s' => $sid, 't' => $total];
    }
    return $out;
}
/** {tenant id: send id} → {tenant id: {done, ok, fail, total, end}} */
function bcast_status_local(array $map)
{
    $out = [];
    foreach ($map as $id => $sid) {
        $db = bcast_tdb((int)$id); if (!$db) continue;
        $m = bcast_meta_get($db)[(string)(int)$sid] ?? [];
        $row = $db->query("SELECT `offset`, state FROM send_list WHERE id=" . (int)$sid)->fetch_assoc();
        $out[(int)$id] = ['done' => (int)($m['done'] ?? 0), 'ok' => (int)($m['ok'] ?? 0), 'fail' => (int)($m['fail'] ?? 0), 'total' => (int)($m['total'] ?? 0),
            'end' => !$row || !empty($m['end']), 'paused' => $row && (int)$row['state'] === 0];
        $db->close();
    }
    return $out;
}
/** Stops (removes from the queue), pauses or resumes. */
function bcast_stop_local(array $map, $how = 'stop')
{
    foreach ($map as $id => $sid) {
        $db = bcast_tdb((int)$id); if (!$db) continue;
        if ($how === 'pause') $db->query("UPDATE send_list SET state=0 WHERE id=" . (int)$sid);
        elseif ($how === 'resume') $db->query("UPDATE send_list SET state=1 WHERE id=" . (int)$sid);
        else { $db->query("DELETE FROM send_list WHERE id=" . (int)$sid); $m = bcast_meta_get($db); if (isset($m[(string)(int)$sid])) { $m[(string)(int)$sid]['end'] = time(); $m[(string)(int)$sid]['stopped'] = 1; bcast_meta_put($db, $m); } }
        $db->close();
    }
    return ['ok' => 1];
}

/** Bots chosen in the form: {mode: all|pick|plan|node, ids, plans, nodes} */
function bcast_resolve(array $tg)
{
    $all = overal_q("SELECT id, node_id, plan_id FROM tenants WHERE `status`='active'") ?: [];
    $mode = $tg['mode'] ?? 'all';
    $ids = array_map('intval', (array)($tg['ids'] ?? [])); $plans = array_map('intval', (array)($tg['plans'] ?? [])); $nodes = array_map('intval', (array)($tg['nodes'] ?? []));
    return array_values(array_filter($all, function ($t) use ($mode, $ids, $plans, $nodes) {
        if ($mode === 'pick') return in_array((int)$t['id'], $ids, true);
        if ($mode === 'plan') return in_array((int)$t['plan_id'], $plans, true);
        if ($mode === 'node') return in_array((int)$t['node_id'], $nodes, true);
        return true;
    }));
}

/** Starts a job now (users: queues on every server; owners: sends right away). */
function bcast_start($jobId)
{
    $j = overal_q("SELECT * FROM bcast_jobs WHERE id=?", 'i', (int)$jobId)[0] ?? null;
    if (!$j || !in_array($j['state'], ['scheduled'], true)) return;
    overal_q("UPDATE bcast_jobs SET `state`='running' WHERE id=?", 'i', $j['id']);
    $p = json_decode($j['payload'], true) ?: []; $p['id'] = (int)$j['id'];
    $ts = bcast_resolve(json_decode($j['targets'], true) ?: []);
    $prog = [];
    if ($j['kind'] === 'owners') {
        $html = (string)($p['html'] ?? '');
        if (!empty($p['tg'])) foreach ($ts as $x) {
            $t = tenant_get($x['id']);
            $r = tg($t['bot_token'], 'sendMessage', ['chat_id' => $t['admin_id'], 'text' => "📣 <b>اطلاعیه " . h_b(overal_conf('brand') ?: 'SmileXray') . "</b>\n\n" . $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true'], 10);
            $prog[(int)$x['id']] = ['ok' => !empty($r['ok']) ? 1 : 0, 'err' => $r['description'] ?? ''];
            usleep(60000);
        }
        if (!empty($p['banner'])) {
            $b = ['text' => strip_tags($html, '<b><i><a>'), 'until' => time() + max(1, (int)($p['banner_days'] ?? 1)) * 86400, 'tone' => (string)($p['tone'] ?? 'info'), 'ids' => array_map(fn($x) => (int)$x['id'], $ts), 'job' => (int)$j['id']];
            overal_setting_put('OWNER_BANNER', json_encode($b, JSON_UNESCAPED_UNICODE));
            foreach (node_all() as $n) { try { node_call($n, 'banner', ['banner' => $b], 15); } catch (Throwable $e) {} }
        }
        overal_q("UPDATE bcast_jobs SET `state`='done', progress=? WHERE id=?", 'si', json_encode($prog), $j['id']);
        return;
    }
    $by = [];
    foreach ($ts as $x) $by[(int)$x['node_id']][] = (int)$x['id'];
    foreach ($by as $nid => $ids) {
        try { $r = $nid ? node_call(node_get($nid), 'bcast', ['ids' => $ids, 'job' => $p], 120) : bcast_enqueue_local($ids, $p); }
        catch (Throwable $e) { $r = array_fill_keys($ids, ['err' => $e->getMessage()]); }
        foreach ($r as $tid => $v) $prog[(int)$tid] = ['n' => $nid] + (array)$v;
    }
    overal_q("UPDATE bcast_jobs SET progress=? WHERE id=?", 'si', json_encode($prog), $j['id']);
}
function h_b($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** Live numbers of a running job (asks every server). */
function bcast_refresh($jobId)
{
    $j = overal_q("SELECT * FROM bcast_jobs WHERE id=?", 'i', (int)$jobId)[0] ?? null;
    if (!$j || $j['kind'] !== 'users') return $j;
    $prog = json_decode((string)$j['progress'], true) ?: [];
    $by = [];
    foreach ($prog as $tid => $v) if (!empty($v['s']) && empty($v['end'])) $by[(int)($v['n'] ?? 0)][(int)$tid] = (int)$v['s'];
    foreach ($by as $nid => $map) {
        try { $st = $nid ? node_call(node_get($nid), 'bstatus', ['map' => $map], 30) : bcast_status_local($map); }
        catch (Throwable $e) { continue; }
        foreach ($st as $tid => $v) $prog[(int)$tid] = array_merge($prog[(int)$tid] ?? [], (array)$v);
    }
    $open = array_filter($prog, fn($v) => !empty($v['s']) && empty($v['end']));
    $state = $j['state'] === 'running' && !$open ? 'done' : $j['state'];
    overal_q("UPDATE bcast_jobs SET progress=?, `state`=? WHERE id=?", 'ssi', json_encode($prog), $state, $j['id']);
    $j['progress'] = json_encode($prog); $j['state'] = $state;
    return $j;
}
/** Stop / pause / resume a running job everywhere. */
function bcast_control($jobId, $how)
{
    $j = overal_q("SELECT * FROM bcast_jobs WHERE id=?", 'i', (int)$jobId)[0] ?? null;
    if (!$j) return;
    if ($j['state'] === 'scheduled' && $how === 'stop') { overal_q("UPDATE bcast_jobs SET `state`='stopped' WHERE id=?", 'i', $j['id']); return; }
    $prog = json_decode((string)$j['progress'], true) ?: [];
    $by = [];
    foreach ($prog as $tid => $v) if (!empty($v['s']) && empty($v['end'])) $by[(int)($v['n'] ?? 0)][(int)$tid] = (int)$v['s'];
    foreach ($by as $nid => $map) { try { $nid ? node_call(node_get($nid), $how === 'stop' ? 'bstop' : 'bstop', ['map' => $map, 'how' => $how], 30) : bcast_stop_local($map, $how); } catch (Throwable $e) {} }
    overal_q("UPDATE bcast_jobs SET `state`=? WHERE id=?", 'si', $how === 'stop' ? 'stopped' : ($how === 'pause' ? 'paused' : 'running'), $j['id']);
}

/** Cron (main server): start scheduled jobs that are due, refresh running ones. */
function bcast_cron()
{
    foreach (overal_q("SELECT id FROM bcast_jobs WHERE `state`='scheduled' AND send_at <= NOW() ORDER BY id LIMIT 5") ?: [] as $j) bcast_start($j['id']);
    foreach (overal_q("SELECT id FROM bcast_jobs WHERE `state`='running' AND kind='users' ORDER BY id LIMIT 10") ?: [] as $j) bcast_refresh($j['id']);
}

/** A Telegram user in the bots of this server: id, @username or name. */
function usearch_local($q)
{
    $q = trim($q);
    if ($q === '') return [];
    $out = [];
    foreach (overal_q("SELECT id FROM tenants WHERE `status`<>'deleted' AND moved_at IS NULL AND node_id=0") ?: [] as $t) {
        $db = bcast_tdb($t['id']); if (!$db) continue;
        $e = $db->real_escape_string(ltrim($q, '@'));
        $w = ctype_digit($q) ? "userid='$e'" : "(username LIKE '%$e%' OR name LIKE '%$e%')";
        $r = $db->query("SELECT userid, name, username, wallet, date FROM users WHERE $w LIMIT 5");
        if ($r) while ($u = $r->fetch_assoc()) {
            $uid = $db->real_escape_string($u['userid']);
            $o = $db->query("SELECT COUNT(*) c, SUM(status=1 AND (expire_date=0 OR expire_date>" . time() . ")) a FROM orders_list WHERE userid='$uid'")->fetch_assoc();
            $p = $db->query("SELECT COALESCE(SUM(price),0) s FROM pays WHERE user_id='$uid' AND state IN ('paid','paid_with_wallet','approved')")->fetch_row();
            $out[] = ['t' => (int)$t['id'], 'uid' => $u['userid'], 'name' => $u['name'], 'un' => $u['username'], 'wallet' => (int)$u['wallet'], 'joined' => (int)$u['date'],
                'orders' => (int)$o['c'], 'active' => (int)$o['a'], 'paid' => (int)($p[0] ?? 0)];
        }
        $db->close();
        if (count($out) > 60) break;
    }
    return $out;
}
