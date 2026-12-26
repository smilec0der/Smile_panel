<?php
/** v50: two-step login (TOTP, RFC 6238) for the main panel — works with Google Authenticator, Authy, Microsoft Authenticator… */

function totp_b32_encode($bin)
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $chunk) $out .= $a[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}
function totp_b32_decode($s)
{
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) $bits .= str_pad(decbin(strpos($a, $c)), 5, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $out .= chr(bindec($b));
    return $out;
}
function totp_new_secret() { return totp_b32_encode(random_bytes(20)); }
function totp_code($secret, $step = null)
{
    $step = $step ?? (int)floor(time() / 30);
    $h = hash_hmac('sha1', pack('N2', 0, $step), totp_b32_decode($secret), true);
    $o = ord($h[19]) & 0xf;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Accepts the code of the previous, current and next 30 seconds (phone clocks drift). */
function totp_verify($secret, $code)
{
    $code = preg_replace('/\D/', '', strtr((string)$code, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']));
    if (strlen($code) !== 6 || !$secret) return false;
    $now = (int)floor(time() / 30);
    for ($i = -1; $i <= 1; $i++) if (hash_equals(totp_code($secret, $now + $i), $code)) return true;
    return false;
}
function totp_uri($secret, $user, $issuer = 'Overal')
{
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $user) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&digits=6&period=30';
}
/** QR of the setup link as a data: URI (png). */
function totp_qr($uri)
{
    if (!class_exists('QRcode')) require_once __DIR__ . '/../phpqrcode/qrlib.php';
    $f = tempnam(sys_get_temp_dir(), 'tq');
    QRcode::png($uri, $f, QR_ECLEVEL_M, 6, 2);
    $d = 'data:image/png;base64,' . base64_encode((string)file_get_contents($f));
    @unlink($f);
    return $d;
}
