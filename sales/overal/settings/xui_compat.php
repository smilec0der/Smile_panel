<?php
/**
 * Overal: one HTTP layer for x-ui / 3x-ui panels.
 *
 *  - logs in once and reuses the session (cached for 20 minutes), instead of a new login per click
 *  - 3x-ui v3 (2026): login and every POST need a CSRF token; the old /panel/inbound/* routes are
 *    gone, inbound lists return settings as objects, and clients are managed by /panel/api/clients/*.
 *    The bot's existing code keeps calling the old routes; they are translated here.
 *  - short timeouts; a panel that does not answer is marked offline for 60 s so no button waits on it,
 *    and the bot admin gets one alert.
 */

const XUI_CONNECT_TIMEOUT = 8;
const XUI_TIMEOUT = 22;
const XUI_OFFLINE_SECONDS = 60;

function xui_server($sid)
{
    global $connection;
    static $cache = [];
    $sid = (int)$sid;
    if (!isset($cache[$sid])) {
        $st = $connection->prepare("SELECT * FROM server_config WHERE id=?");
        $st->bind_param('i', $sid);
        $st->execute();
        $cache[$sid] = $st->get_result()->fetch_assoc() ?: null;
        $st->close();
    }
    return $cache[$sid];
}

function xui_state_file($sid)
{
    $dir = (defined('OVERAL_DATA') ? OVERAL_DATA : sys_get_temp_dir()) . '/xui';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    return $dir . '/' . (int)$sid . '.json';
}
function xui_state($sid)
{
    $d = json_decode((string)@file_get_contents(xui_state_file($sid)), true);
    return is_array($d) ? $d : [];
}
function xui_state_save($sid, array $d)
{
    @file_put_contents(xui_state_file($sid), json_encode($d), LOCK_EX);
}

/** Is this panel marked offline right now? */
function xui_is_offline($sid)
{
    $s = xui_state($sid);
    return ($s['offline_until'] ?? 0) > time();
}
function xui_transition($sid,$fn){
    $lock=fopen(xui_state_file($sid).'.lock','c');
    if(!$lock)return;
    try{if(flock($lock,LOCK_EX))$fn();}finally{fclose($lock);}
}
function xui_notify($title,$sid,$suffix){
    global $admin,$botToken;
    if(empty($admin))return false;
    $srv=xui_server($sid);
    $name=htmlspecialchars((string)($srv['panel_url']??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $params=['chat_id'=>$admin,'parse_mode'=>'HTML','text'=>"$title\n━━━━━━━━━━━━━━\nپنل <code>$name</code> $suffix"];
    if(function_exists('overal_bot_call'))return !empty(overal_bot_call('sendMessage',$params)->ok);
    if(function_exists('tg')&&!empty($botToken))return !empty(tg($botToken,'sendMessage',$params)['ok']);
    return false;
}
function xui_mark_offline($sid, $why)
{
    xui_transition($sid,function()use($sid,$why){
        $s=xui_state($sid);
        $s['offline_until']=time()+XUI_OFFLINE_SECONDS;
        unset($s['cookie'],$s['csrf']);
        $s['since']??=time();
        if(($s['alerted']??0)<time()-1800 && xui_notify('⚠️ <b>سرور در دسترس نیست</b>',$sid,
            'پاسخ نمی‌دهد ('.htmlspecialchars($why).'). اتصال به‌صورت خودکار بررسی می‌شود.'))$s['alerted']=time();
        xui_state_save($sid,$s);
    });
}
function xui_mark_online($sid)
{
    if(empty(xui_state($sid)['offline_until']))return;
    xui_transition($sid,function()use($sid){
        $s=xui_state($sid);
        if(empty($s['offline_until']))return;
        $since=$s['since']??$s['alerted']??time();
        if(!empty($s['alerted'])&&!xui_notify('✅ <b>اتصال سرور برقرار شد</b>',$sid,
            'دوباره در دسترس است. مدت قطعی حدود '.max(1,ceil((time()-$since)/60)).' دقیقه بود.')){
            $s['offline_until']=1;
        }else unset($s['offline_until'],$s['alerted'],$s['since']);
        xui_state_save($sid,$s);
    });
}
function sxProbeRecoveries(){
    $start=time();
    foreach(glob(dirname(xui_state_file(0)).'/*.json')?:[] as $file){
        $sid=(int)basename($file,'.json');
        $until=xui_state($sid)['offline_until']??0;
        if(!$until||$until>time()||!$sid)continue;
        if((xui_server($sid)['username']??'')==='smile-token'){
            xui_call($sid,'GET','/panel/api/inbounds/list');
        }
        if(time()-$start>25)break;
    }
}

/** One HTTP request to the panel. Returns [httpCode, body, setCookies, curlErrno]. */
function xui_http($sid, $method, $path, $body = null, array $headers = [], $cookie = '')
{
    static $ch = null;
    $srv = xui_server($sid);
    if (($srv['username']??'')==='smile-token') {
        if (!str_starts_with($srv['panel_url'],'https://') || !preg_match('/^[a-f0-9]{64}$/D',$srv['password']) ||
            !str_starts_with($path,'/panel/api/inbounds/') || str_contains(rawurldecode($path),'..'))return [403,'',[],0];
        $path='/panel/smile/v1/manage'.substr($path,strlen('/panel/api'));
        $headers[]='Authorization: Bearer '.$srv['password'];
        $cookie='';
        if($method==='GET')$body=null;
    }
    $url = rtrim(trim((string)$srv['panel_url']), '/') . '/' . ltrim((string)$path, '/');
    if ($ch === null) $ch = curl_init();
    else curl_reset($ch);
    $h = array_merge(['Accept: application/json, text/plain, */*', 'X-Requested-With: XMLHttpRequest'], $headers);
    if ($cookie !== '') $h[] = 'Cookie: ' . $cookie;
    curl_setopt_array($ch, [
        CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => XUI_CONNECT_TIMEOUT, CURLOPT_TIMEOUT => XUI_TIMEOUT, CURLOPT_ENCODING => '',
        CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_HTTPHEADER => $h,
        CURLOPT_CUSTOMREQUEST => $method,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($body) ? http_build_query($body) : $body);
    elseif ($method === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, '');
    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    if ($raw === false) return [0, '', [], $errno];
    $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $head = substr($raw, 0, $hs);
    preg_match_all('/^Set-Cookie:\s*([^=;\s]+)=([^;\r\n]*)/mi', $head, $m, PREG_SET_ORDER);
    $cookies = [];
    foreach ($m as $c) $cookies[$c[1]] = $c[2];
    return [(int)curl_getinfo($ch, CURLINFO_HTTP_CODE), substr($raw, $hs), $cookies, 0];
}

function xui_cookie_str(array $c) { $o = []; foreach ($c as $k => $v) $o[] = "$k=$v"; return implode('; ', $o); }

/**
 * Logged-in session for a panel: ['ok', 'cookie', 'csrf', 'v3', 'msg'].
 * Cached on disk so most clicks need no login at all.
 */
function xui_session($sid, $force = false)
{
    static $mem = [];
    if (xui_is_offline($sid)) return ['ok'=>false,'msg'=>'offline','offline'=>true];
    if (!$force && isset($mem[$sid])) return $mem[$sid];
    $srv = xui_server($sid);
    if (!$srv) return ['ok' => false, 'msg' => 'server not found'];
    if (($srv['username']??'')==='smile-token')return ['ok'=>true,'cookie'=>'','csrf'=>'','v3'=>false,'smile'=>true];
    if (xui_is_offline($sid)) return ['ok' => false, 'msg' => 'offline', 'offline' => true];
    $st = xui_state($sid);
    $sig = md5($srv['panel_url'] . '|' . $srv['username'] . '|' . $srv['password']);
    if (!$force && !empty($st['cookie']) && ($st['sig'] ?? '') === $sig && ($st['at'] ?? 0) > time() - 1200) {
        return $mem[$sid] = ['ok' => true, 'cookie' => $st['cookie'], 'csrf' => $st['csrf'] ?? '', 'v3' => !empty($st['v3'])];
    }
    // 3x-ui v3 hands out a CSRF token before login; older panels answer 404
    [$code, $body, $ck, $errno] = xui_http($sid, 'GET', '/csrf-token');
    if ($errno) { xui_mark_offline($sid, $errno === 28 ? 'timeout' : 'connection error ' . $errno); return ['ok' => false, 'msg' => 'offline', 'offline' => true]; }
    $j = json_decode($body, true);
    $v3 = $code === 200 && !empty($j['success']) && is_string($j['obj'] ?? null);
    $csrf = $v3 ? $j['obj'] : '';
    $pre = $v3 ? $ck : [];
    $login = ['username' => $srv['username'], 'password' => $srv['password']];
    [$code, $body, $ck2, $errno] = xui_http($sid, 'POST', '/login', $login, $v3 ? ['X-CSRF-Token: ' . $csrf] : [], xui_cookie_str($pre));
    if ($errno) { xui_mark_offline($sid, 'login timeout'); return ['ok' => false, 'msg' => 'offline', 'offline' => true]; }
    $res = json_decode($body, true);
    if (empty($res['success'])) return $mem[$sid] = ['ok' => false, 'msg' => $res['msg'] ?? ('login failed (HTTP ' . $code . ')')];
    xui_mark_online($sid);
    $ckMap = array_merge($pre, $ck2);
    $cookie = xui_cookie_str($ckMap);
    if ($v3) {   // the token is tied to the session: ask again after login
        [, $b2, $ck3] = xui_http($sid, 'GET', '/csrf-token', null, [], $cookie);
        if (!empty($ck3)) $cookie = xui_cookie_str(array_merge($ckMap, $ck3));
        $j2 = json_decode($b2, true);
        if (!empty($j2['obj']) && is_string($j2['obj'])) $csrf = $j2['obj'];
    }
    $st = xui_state($sid);
    $st = array_merge($st, ['cookie' => $cookie, 'csrf' => $csrf, 'v3' => $v3, 'sig' => $sig, 'at' => time()]);
    xui_state_save($sid, $st);
    return $mem[$sid] = ['ok' => true, 'cookie' => $cookie, 'csrf' => $csrf, 'v3' => $v3];
}

/** What the old code expected from its own login: ['success' => bool, 'msg' => text]. */
function xui_login_result($sid)
{
    $s = xui_session($sid);
    if ($s['ok']) return ['success' => true, 'msg' => ''];
    return ['success' => false, 'msg' => !empty($s['offline']) ? 'سرور موقتاً در دسترس نیست' : $s['msg'], 'obj' => null];
}

/** Authenticated call with one automatic re-login. Returns [code, body]. */
function xui_call($sid, $method, $path, $body = null, $json = false)
{
    $payload = $json ? json_encode($body) : $body;
    for ($try = 0; $try < 2; $try++) {
        $s = xui_session($sid, $try > 0);
        if (!$s['ok']) return [0, json_encode(['success' => false, 'msg' => !empty($s['offline']) ? 'سرور موقتاً در دسترس نیست' : $s['msg'], 'obj' => null])];
        $h = [];
        if ($s['csrf'] !== '' && $method !== 'GET') $h[] = 'X-CSRF-Token: ' . $s['csrf'];
        if ($json) { $h[] = 'Content-Type: application/json'; }
        [$code, $resp, , $errno] = xui_http($sid, $method, $path, $payload, $h, $s['cookie']);
        if ($errno) { xui_mark_offline($sid, $errno === 28 ? 'timeout' : 'connection error'); return [0, json_encode(['success' => false, 'msg' => 'سرور موقتاً در دسترس نیست', 'obj' => null])]; }
        // expired session: 401/403, redirect, empty 404 (3x-ui 2.x & v3 Ajax checkLogin), or HTML login page
        $trimResp = trim((string)$resp);
        $isHtml = $trimResp !== '' && (bool)preg_match('/^\s*<(!doctype|html)\b/i', $trimResp);
        $relogin = in_array($code, [401, 403], true)
            || ($code >= 300 && $code < 400)
            || ($code === 404 && $trimResp === '')
            || ($code === 200 && $isHtml);
        if ($relogin && $try === 0) { $st = xui_state($sid); unset($st['cookie'], $st['csrf']); xui_state_save($sid, $st); continue; }
        if($code===200 && !empty(xui_state($sid)['offline_until']) && (json_decode($resp,true)['success']??false)===true)xui_mark_online($sid);
        return [$code, $resp];
    }
    return [0, json_encode(['success' => false, 'msg' => 'login failed', 'obj' => null])];
}

/** Inbound list as the old code expects it (settings, streamSettings and sniffing as JSON strings). */
function xui_normalize_inbound($row)
{
    foreach (['settings', 'streamSettings', 'sniffing', 'allocate'] as $k) {
        if (isset($row[$k]) && !is_string($row[$k])) $row[$k] = json_encode($row[$k], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    if (!isset($row['clientStats']) || $row['clientStats'] === null) $row['clientStats'] = [];
    return $row;
}

/** The v3 client of an inbound by uuid / password / email: [email, client array] */
function xui_find_client($sid, $inboundId, $key)
{
    [, $b] = xui_call($sid, 'GET', '/panel/api/inbounds/get/' . (int)$inboundId);
    $j = json_decode($b, true);
    $set = $j['obj']['settings'] ?? null;
    if (is_string($set)) $set = json_decode($set, true);
    foreach ($set['clients'] ?? [] as $c) {
        if (($c['id'] ?? null) === $key || ($c['password'] ?? null) === $key || ($c['email'] ?? null) === $key) return [$c['email'], $c];
    }
    return [null, null];
}

function xui_safe_email($email, $fallbackKey = '')
{
    $em = preg_replace('/[^A-Za-z0-9._@-]+/', '-', (string)$email);
    $em = trim((string)preg_replace('/-+/', '-', $em), '-._');
    if ($em === '' || strlen($em) < 3) {
        $suf = substr((string)preg_replace('/[^A-Za-z0-9]/', '', (string)$fallbackKey), 0, 10);
        $em = 'u_' . ($suf !== '' ? $suf : bin2hex(random_bytes(4)));
    }
    return $em;
}

/** Old client object (inbound settings) → body for /panel/api/clients/*. */
function xui_client_body(array $c)
{
    $keep = ['id', 'password', 'email', 'flow', 'limitIp', 'totalGB', 'expiryTime', 'enable', 'tgId', 'subId', 'comment', 'reset', 'security', 'auth', 'limitHwid'];
    $o = [];
    foreach ($keep as $k) if (array_key_exists($k, $c)) $o[$k] = $c[$k];
    if (isset($o['email'])) $o['email'] = xui_safe_email($o['email'], $o['id'] ?? ($o['password'] ?? ''));
    if (isset($o['enable'])) $o['enable'] = filter_var($o['enable'], FILTER_VALIDATE_BOOLEAN);
    foreach (['limitIp', 'totalGB', 'expiryTime', 'tgId', 'reset'] as $k) if (isset($o[$k])) $o[$k] = (int)$o[$k];
    if (isset($o['tgId']) && $o['tgId'] === 0) $o['tgId'] = 0;
    return $o;
}

/**
 * Legacy route → current panel. $path is what the old code used (e.g. /panel/inbound/updateClient/{uuid}),
 * $data its form fields. Returns a JSON string shaped like the old answers.
 */
function xui_legacy($sid, $path, $data, $method = 'POST')
{
    // the inbound list is read many times per click: keep it until something is written
    static $lists = [];
    $isList = (bool)preg_match('#/inbound/list/?$#', $path);
    if ($isList && isset($lists[$sid])) return $lists[$sid];
    if (!$isList) unset($lists[$sid]);
    $r = xui_legacy_do($sid, $path, $data, $method);
    $dec = json_decode((string)$r, true);
    if (!is_array($dec)) {
        $snip = trim(preg_replace('/\s+/', ' ', substr(strip_tags((string)$r), 0, 120)));
        $r = json_encode(['success' => false, 'msg' => 'پاسخ نامعتبر از پنل سرور' . ($snip !== '' ? ": $snip" : ''), 'obj' => null], JSON_UNESCAPED_UNICODE);
    } elseif ($isList && !empty($dec['success'])) {
        $lists[$sid] = $r;
    }
    return $r;
}
function xui_legacy_do($sid, $path, $data, $method)
{
    $path = '/' . ltrim((string)$path, '/');
    $s = xui_session($sid);
    if (!$s['ok']) return json_encode(['success' => false, 'msg' => !empty($s['offline']) ? 'سرور موقتاً در دسترس نیست' : $s['msg'], 'obj' => null], JSON_UNESCAPED_UNICODE);
    if (!$s['v3']) {                                     // 3x-ui 1.x/2.x, alireza, old x-ui: route unchanged
        $inb = (bool)preg_match('#^/(panel|xui)/inbound#', $path);
        $st = xui_state($sid);
        $useApi = $inb && (!empty($s['smile']) || !empty($st['api2']));
        $code = 0; $b = null;
        if (!$useApi) {
            [$code, $b] = xui_call($sid, $method, rtrim($path, '/'), $data);
            if (!$inb) {
                if (json_decode((string)$b) !== null) return $b;
                $snip = trim(preg_replace('/\s+/', ' ', substr(strip_tags((string)$b), 0, 120)));
                error_log("x-ui server $sid: $path answered $code without JSON: $snip");
                return json_encode(['success' => false, 'msg' => "پاسخ نامعتبر از پنل (HTTP $code)" . ($snip !== '' ? ": $snip" : ''), 'obj' => null], JSON_UNESCAPED_UNICODE);
            }
            if (json_decode((string)$b) !== null) return $b;
            error_log("x-ui server $sid: $path answered $code without JSON: " . substr(trim(strip_tags((string)$b)), 0, 150));
        }
        $isList = (bool)preg_match('#/inbound/list/?$#', $path);
        $p2 = rtrim(preg_replace('#^/(panel|xui)/inbound#', '/panel/api/inbounds', $path), '/');
        [$c2, $b2] = xui_call($sid, $isList ? 'GET' : $method, $p2, $data);
        $j2 = json_decode((string)$b2, true);
        if (is_array($j2)) {
            if (!$useApi) { $st = xui_state($sid); $st['api2'] = 1; xui_state_save($sid, $st); }
            if ($isList && !empty($j2['success']) && is_array($j2['obj'])) {
                $j2['obj'] = array_map('xui_normalize_inbound', $j2['obj']);
                return json_encode($j2, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            return $b2;
        }
        error_log("x-ui server $sid: $p2 answered $c2 without JSON: " . substr(trim(strip_tags((string)$b2)), 0, 150));
        if ($useApi) {
            $st = xui_state($sid); unset($st['api2']); xui_state_save($sid, $st);
            [$code, $b] = xui_call($sid, $method, rtrim($path, '/'), $data);
            if (json_decode((string)$b) !== null) return $b;
        }
        $lastCode = $code ?: $c2;
        $lastRaw = ($b !== null && $b !== '') ? $b : $b2;
        $snip = trim(preg_replace('/\s+/', ' ', substr(strip_tags((string)$lastRaw), 0, 120)));
        return json_encode(['success' => false, 'msg' => "پاسخ نامعتبر از پنل (HTTP $lastCode)" . ($snip !== '' ? ": $snip" : ''), 'obj' => null], JSON_UNESCAPED_UNICODE);
    }
    $p = rtrim(preg_replace('#^/(panel|xui)/inbound#', '/panel/api/inbounds', $path), '/');
    $data = is_array($data) ? $data : [];

    if (preg_match('#^/panel/api/inbounds/list$#', $p)) {
        [$cL, $b] = xui_call($sid, 'GET', $p);
        $j = json_decode((string)$b, true);
        if (!is_array($j)) {
            $snip = trim(preg_replace('/\s+/', ' ', substr(strip_tags((string)$b), 0, 120)));
            return json_encode(['success' => false, 'msg' => "پاسخ نامعتبر از پنل (HTTP $cL)" . ($snip !== '' ? ": $snip" : ''), 'obj' => null], JSON_UNESCAPED_UNICODE);
        }
        if (!empty($j['success']) && is_array($j['obj'])) $j['obj'] = array_map('xui_normalize_inbound', $j['obj']);
        return json_encode($j, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    if ($p === '/panel/api/inbounds/addClient') {
        $set = json_decode((string)($data['settings'] ?? ''), true);
        $last = json_encode(['success' => false, 'msg' => 'no client']);
        foreach ($set['clients'] ?? [] as $c) {
            [, $last] = xui_call($sid, 'POST', '/panel/api/clients/add', ['client' => xui_client_body($c), 'inboundIds' => [(int)$data['id']]], true);
            if (empty(json_decode($last, true)['success'])) break;
        }
        return $last;
    }
    if (preg_match('#^/panel/api/inbounds/updateClient/(.+)$#', $p, $m)) {
        $key = rawurldecode($m[1]);
        $set = json_decode((string)($data['settings'] ?? ''), true);
        $new = $set['clients'][0] ?? null;
        [$email] = xui_find_client($sid, $data['id'] ?? 0, $key);
        if (!$email || !$new) return json_encode(['success' => false, 'msg' => 'client not found', 'obj' => null]);
        [, $b] = xui_call($sid, 'POST', '/panel/api/clients/update/' . rawurlencode($email), xui_client_body($new), true);
        return $b;
    }
    if (preg_match('#^/panel/api/inbounds/(\d+)/delClient/(.+)$#', $p, $m)) {
        [$email] = xui_find_client($sid, $m[1], rawurldecode($m[2]));
        if (!$email) return json_encode(['success' => false, 'msg' => 'client not found', 'obj' => null]);
        [, $b] = xui_call($sid, 'POST', '/panel/api/clients/del/' . rawurlencode($email) . '?keepTraffic=0');
        return $b;
    }
    if (preg_match('#^/panel/api/inbounds/(\d+)/resetClientTraffic/(.+)$#', $p, $m)) {
        [, $b] = xui_call($sid, 'POST', '/panel/api/clients/resetTraffic/' . $m[2]);
        return $b;
    }
    if (preg_match('#^/panel/api/inbounds/clearClientIps/(.+)$#', $p, $m)) {
        [, $b] = xui_call($sid, 'POST', '/panel/api/clients/clearIps/' . $m[1]);
        return $b;
    }
    if (preg_match('#^/server/getNewX25519Cert#', $p)) {
        [, $b] = xui_call($sid, 'GET', '/panel/api/server/getNewX25519Cert');
        return $b;
    }
    if (preg_match('#^/panel/api/inbounds/update/(\d+)$#', $p, $m)) {
        // since 3x-ui 3.9 an inbound update no longer changes its clients or its enable flag
        $id = (int)$m[1];
        [, $cur] = xui_call($sid, 'GET', '/panel/api/inbounds/get/' . $id);
        $curJ = json_decode($cur, true)['obj'] ?? null;
        [, $b] = xui_call($sid, 'POST', $p, $data);
        if (empty(json_decode($b, true)['success'])) return $b;
        if (isset($data['enable']) && $curJ && (bool)$curJ['enable'] !== filter_var($data['enable'], FILTER_VALIDATE_BOOLEAN)) {
            xui_call($sid, 'POST', '/panel/api/inbounds/setEnable/' . $id, ['enable' => filter_var($data['enable'], FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false']);
        }
        $old = $curJ['settings'] ?? [];
        if (is_string($old)) $old = json_decode($old, true);
        $newSet = json_decode((string)($data['settings'] ?? ''), true);
        $oldClients = array_values($old['clients'] ?? []);
        foreach (array_values($newSet['clients'] ?? []) as $i => $nc) {
            $oc = null;
            foreach ($oldClients as $c) if (($c['email'] ?? '') === ($nc['email'] ?? null) || (($c['id'] ?? null) && ($c['id'] ?? null) === ($nc['id'] ?? null))) { $oc = $c; break; }
            if (!$oc && isset($oldClients[$i])) $oc = $oldClients[$i];
            if (!$oc) { xui_call($sid, 'POST', '/panel/api/clients/add', ['client' => xui_client_body($nc), 'inboundIds' => [$id]], true); continue; }
            $changed = false;
            foreach (xui_client_body($nc) as $k => $v) if (!array_key_exists($k, $oc) || $oc[$k] != $v) { $changed = true; break; }
            if ($changed) xui_call($sid, 'POST', '/panel/api/clients/update/' . rawurlencode($oc['email']), xui_client_body(array_merge($oc, $nc)), true);
        }
        return $b;
    }
    if ($p === '/panel/api/inbounds/add' && !empty($data['settings']) && is_string($data['settings'])) {
        $sArr = json_decode($data['settings'], true);
        if (is_array($sArr) && !empty($sArr['clients']) && is_array($sArr['clients'])) {
            foreach ($sArr['clients'] as &$cl) {
                if (isset($cl['email'])) $cl['email'] = xui_safe_email($cl['email'], $cl['id'] ?? ($cl['password'] ?? ''));
            }
            unset($cl);
            $data['settings'] = json_encode($sArr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
    }
    // add, del and other inbound routes kept their names under /panel/api/inbounds
    [, $b] = xui_call($sid, $method, $p, $data);
    return $b;
}

/** Replacement for curl_exec() in the old code: takes the option array the code had built. */
function xui_exec($sid, array $opts)
{
    $srv = xui_server($sid);
    $url = (string)($opts[CURLOPT_URL] ?? '');
    $base = rtrim((string)$srv['panel_url'], '/');
    $path = '/' . ltrim(strpos($url, $base) === 0 ? substr($url, strlen($base)) : (string)parse_url($url, PHP_URL_PATH), '/');
    $data = $opts[CURLOPT_POSTFIELDS] ?? [];
    if (is_string($data)) { parse_str($data, $arr); $data = $arr; }
    $method = $opts[CURLOPT_CUSTOMREQUEST] ?? (isset($opts[CURLOPT_POSTFIELDS]) ? 'POST' : 'GET');
    return xui_legacy($sid, $path, $data, $method);
}
