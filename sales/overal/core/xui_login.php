<?php
/**
 * Stand-alone x-ui / 3x-ui / Marzban login (used when adding a server and for x-ui backups).
 * 3x-ui v3 needs a CSRF token before login; older panels do not have /csrf-token.
 * Returns ['ok' => bool, 'msg' => text, 'v3' => bool, 'jar' => cookie file (caller deletes)].
 */
function xui_test_login($url, $user, $pass, $type = 'sanaei')
{
    $url = rtrim((string)$url, '/');
    $base = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6,
             CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_FOLLOWLOCATION => false];
    if ($user==='smile-token'){
        $ok=false;
        if(str_starts_with($url,'https://') && preg_match('/^[a-f0-9]{64}$/D',$pass)){
            $ch=curl_init($url.'/panel/smile/v1/manage/inbounds/list');
            curl_setopt_array($ch,$base+[CURLOPT_HTTPHEADER=>['Accept: application/json','Authorization: Bearer '.$pass]]);
            $j=json_decode((string)curl_exec($ch),true);
            $ok=curl_getinfo($ch,CURLINFO_HTTP_CODE)===200 && !empty($j['success']) && is_array($j['obj']??null);
            curl_close($ch);
        }
        return ['ok'=>$ok,'msg'=>$ok?'اتصال به Smile_Panel برقرار است.':'آدرس HTTPS و توکن مدیریت را بررسی کنید.','v3'=>false,'jar'=>null];
    }
    if ($type === 'marzban') {
        $ch = curl_init($url . '/api/admin/token');
        curl_setopt_array($ch, $base + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['username' => $user, 'password' => $pass]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json']]);
        $raw = curl_exec($ch); $err = curl_error($ch); curl_close($ch);
        if ($raw === false) return ['ok' => false, 'msg' => 'سرور ربات به پنل وصل نشد: ' . $err, 'v3' => false, 'jar' => null];
        $j = json_decode((string)$raw, true);
        return ['ok' => !empty($j['access_token']), 'msg' => !empty($j['access_token']) ? 'اتصال به پنل برقرار است.' : 'نام کاربری یا رمز عبور پنل اشتباه است.', 'v3' => false, 'jar' => null, 'token' => $j['access_token'] ?? null];
    }
    $jar = tempnam(sys_get_temp_dir(), 'ovx');
    $opts = $base + [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar];
    $ch = curl_init($url . '/csrf-token');
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch); $err = curl_error($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($raw === false) { @unlink($jar); return ['ok' => false, 'msg' => 'سرور ربات به پنل وصل نشد: ' . $err, 'v3' => false, 'jar' => null]; }
    $j = json_decode((string)$raw, true);
    $v3 = $code === 200 && !empty($j['success']) && is_string($j['obj'] ?? null);
    $ch = curl_init($url . '/login');
    curl_setopt_array($ch, $opts + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['username' => $user, 'password' => $pass]),
        CURLOPT_HTTPHEADER => $v3 ? ['X-CSRF-Token: ' . $j['obj'], 'X-Requested-With: XMLHttpRequest'] : ['X-Requested-With: XMLHttpRequest']]);
    $raw = curl_exec($ch); curl_close($ch);
    $l = json_decode((string)$raw, true);
    if (empty($l['success'])) { @unlink($jar); return ['ok' => false, 'msg' => 'نام کاربری یا رمز عبور پنل اشتباه است' . (!empty($l['msg']) ? ' (' . $l['msg'] . ')' : '') . '.', 'v3' => $v3, 'jar' => null]; }
    return ['ok' => true, 'msg' => 'اتصال به پنل برقرار است' . ($v3 ? ' (3x-ui نسخه ۳)' : '') . '.', 'v3' => $v3, 'jar' => $jar];
}
