<?php
/**
 * v55: «پاسارگاد» (PasarGuard) panels. PasarGuard is a Marzban fork, so these servers are stored as type 'marzban'
 * (every Marzban screen and flow keeps working) and listed in setting PG_SERVERS; the Marzban API helpers in config.php
 * ask ov_is_pg() and speak PasarGuard where it differs:
 *  - users get groups (group_ids) instead of inbounds / proxies; a plan's «نوع شبکه» lists the panel's groups
 *  - dates come back as ISO text (expire, online_at…) → turned into unix time here
 *  - the user answer has no `links` → read from {subscription_url}/links
 */

function ov_pg_db() { return $GLOBALS['connection'] ?? $GLOBALS['conn'] ?? null; }
function ov_pg_ids()
{
    static $ids = null;
    if ($ids !== null) return $ids;
    $db = ov_pg_db(); if (!$db) return [];
    $st = $db->prepare("SELECT value FROM setting WHERE type='PG_SERVERS'");
    if (!$st) return $ids = [];
    $st->execute(); $r = $st->get_result()->fetch_row(); $st->close();
    return $ids = array_map('intval', json_decode((string)($r[0] ?? '[]'), true) ?: []);
}
function ov_is_pg($sid) { return in_array((int)$sid, ov_pg_ids(), true); }
function ov_pg_set($sid, $on)
{
    $ids = array_values(array_unique(array_filter(ov_pg_ids(), fn($x) => $x !== (int)$sid)));
    if ($on) $ids[] = (int)$sid;
    $db = ov_pg_db(); $j = json_encode($ids);
    $st = $db->prepare("SELECT 1 FROM setting WHERE type='PG_SERVERS'"); $st->execute(); $has = (bool)$st->get_result()->fetch_row(); $st->close();
    $st = $db->prepare($has ? "UPDATE setting SET value=? WHERE type='PG_SERVERS'" : "INSERT INTO setting (value, type) VALUES (?, 'PG_SERVERS')");
    $st->bind_param('s', $j); $st->execute(); $st->close();
    $GLOBALS['__pgReset'] = true;
}
function ov_op_ids()
{
    static $ids = null;
    if ($ids !== null && empty($GLOBALS['__opReset'])) return $ids;
    $GLOBALS['__opReset'] = false;
    $db = ov_pg_db(); if (!$db) return [];
    $st = $db->prepare("SELECT value FROM setting WHERE type='OP_SERVERS'");
    if (!$st) return $ids = [];
    $st->execute(); $r = $st->get_result()->fetch_row(); $st->close();
    return $ids = array_map('intval', json_decode((string)($r[0] ?? '[]'), true) ?: []);
}
function ov_is_op($sid) { return in_array((int)$sid, ov_op_ids(), true); }
function ov_op_set($sid, $on)
{
    $ids = array_values(array_unique(array_filter(ov_op_ids(), fn($x) => $x !== (int)$sid)));
    if ($on) $ids[] = (int)$sid;
    $db = ov_pg_db(); if (!$db) return;
    $j = json_encode($ids);
    $st = $db->prepare("SELECT 1 FROM setting WHERE type='OP_SERVERS'");
    $st->execute(); $has = (bool)$st->get_result()->fetch_row(); $st->close();
    $sql = $has ? "UPDATE setting SET value=? WHERE type='OP_SERVERS'"
                : "INSERT INTO setting (value, type) VALUES (?, 'OP_SERVERS')";
    $st = $db->prepare($sql); $st->bind_param('s', $j); $st->execute(); $st->close();
    $GLOBALS['__opReset'] = true;
}
function ov_pg_server($sid)
{
    $db = ov_pg_db();
    $st = $db->prepare("SELECT * FROM server_config WHERE id=?"); $st->bind_param('i', $sid); $st->execute();
    $r = $st->get_result()->fetch_assoc(); $st->close();
    return $r;
}
function ov_pg_req($sid, $method, $path, $body = null, $raw = false)
{
    $s = ov_pg_server($sid); if (!$s) return null;
    $tok = getMarzbanToken($sid);
    if (empty($tok->access_token)) return null;
    $url = preg_match('#^https?://#', $path) ? $path : rtrim($s['panel_url'], '/') . $path;
    $ch = curl_init($url);
    $h = ['Accept: ' . ($raw ? '*/*' : 'application/json'), 'Authorization: Bearer ' . $tok->access_token];
    if ($body !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false]);
    $out = curl_exec($ch); curl_close($ch);
    return $raw ? (string)$out : json_decode((string)$out);
}
/** The panel's groups: [ {id, name, disabled} … ] */
function ov_pg_groups($sid)
{
    $r = ov_pg_req($sid, 'GET', '/api/groups?limit=500');
    $out = [];
    foreach ((array)($r->groups ?? []) as $g) $out[] = ['id' => (int)$g->id, 'name' => (string)$g->name, 'disabled' => !empty($g->is_disabled)];
    return $out;
}
/** Marzban-style «hosts» for the plan's network picker: each group is one choice (protocol 'group'). */
function ov_pg_hosts($sid)
{
    $in = [];
    foreach (ov_pg_groups($sid) as $g) if (!$g['disabled']) $in[] = (object)['tag' => $g['name'], 'protocol' => 'group'];
    return (object)['inbounds' => $in];
}
/** group ids for a plan (saved as inbounds.group = [names]); no choice saved = every enabled group. */
function ov_pg_plan_groups($sid, $planInfo)
{
    $names = (array)($planInfo['inbounds']['group'] ?? []);
    $ids = [];
    foreach (ov_pg_groups($sid) as $g) if (!$g['disabled'] && (!$names || in_array($g['name'], $names, true))) $ids[] = $g['id'];
    return $ids;
}
function ov_pg_ts($v)
{
    if ($v === null || $v === '' || $v === 0) return $v === null ? null : 0;
    if (is_numeric($v)) return (int)$v;
    $t = strtotime((string)$v); return $t ?: null;
}
/** Config links of a user (the answer of /api/user has none). */
function ov_pg_links($sid, $subUrl)
{
    if (!$subUrl) return [];
    $s = ov_pg_server($sid);
    $base = rtrim($s['panel_url'] ?? '', '/');
    $path = (string)parse_url($subUrl, PHP_URL_PATH);
    // the subscription domain first; if it is not reachable from here, the same path on the panel address
    $tries = preg_match('#^https?://#', $subUrl) ? [$subUrl, $base . $path] : [$base . '/' . ltrim($subUrl, '/')];
    $t = '';
    foreach (array_unique($tries) as $url) {
        $ch = curl_init(rtrim($url, '/') . '/links');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 10, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER => ['User-Agent: v2rayNG/1.8.0']]);
        $t = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code === 200 && $t !== '') break;
        $t = '';
    }
    if ($t !== '' && strpos($t, '://') === false && ($d = base64_decode($t, true))) $t = $d;
    return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $t)), fn($l) => strpos($l, '://') !== false));
}
/** Makes a PasarGuard user answer look like Marzban's (unix dates, links, inbounds/proxies). */
function ov_pg_norm($sid, $u, $links = true)
{
    if (!is_object($u) || !isset($u->username)) return $u;
    foreach (['expire', 'on_hold_timeout', 'online_at', 'created_at', 'edit_at', 'sub_updated_at'] as $k) if (property_exists($u, $k)) $u->{$k . '_raw'} = $u->$k;
    $u->expire = ov_pg_ts($u->expire ?? null) ?? 0;
    if (isset($u->on_hold_timeout)) $u->on_hold_timeout = ov_pg_ts($u->on_hold_timeout);
    if (!isset($u->inbounds)) $u->inbounds = (object)[];
    if (!isset($u->proxies)) $u->proxies = $u->proxy_settings ?? (object)[];
    if ($links && !isset($u->links)) $u->links = ov_pg_links($sid, $u->subscription_url ?? '');
    return $u;
}
/** PUT /api/user/{name} with only what changes (PasarGuard keeps omitted fields). */
function ov_pg_modify($sid, $remark, array $fields)
{
    $r = ov_pg_req($sid, 'PUT', '/api/user/' . rawurlencode($remark), array_filter($fields, fn($v) => $v !== null));
    if (!is_object($r)) return (object)['success' => false, 'msg' => 'پنل پاسارگاد جواب نداد'];
    if (isset($r->detail)) return (object)['success' => false, 'msg' => is_string($r->detail) ? $r->detail : json_encode($r->detail, JSON_UNESCAPED_UNICODE)];
    return (object)['success' => true];
}
