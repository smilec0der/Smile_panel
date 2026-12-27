<?php
require_once __DIR__ . '/ov_happ.php';
/**
 * SmileXray v28: how a new config reaches the customer —
 * the message (service box + connection links box, like the reference bot)
 * and the QR card picture.
 */

/** Message sent with a new config. */
function ov_config_caption($protocol, $remark, $volume, $days, $link, $subLink = '', $serverType = '', $orderToken = '')
{
    global $botState;
    if(is_string($link) && isset($GLOBALS['smile_names'][$link])){
        $protocol=$GLOBALS['smile_names'][$link];$subLink=$link;$link='';
    }
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $vol = ((float)$volume <= 0) ? 'نامحدود' : (((float)$volume + 0) . ' گیگ');
    $day = ((float)$days <= 0) ? 'نامحدود' : (((float)$days + 0) . ' روز');

    $t = "<b>" . $e(ov_mv('config_delivery_title', '😍 سفارش جدید شما')) . "</b>\n\n"
       . "<blockquote><b>اطلاعات سرویس</b>\n"
       . "📡 پروتکل: " . $e($protocol) . "\n"
       . "🔮 نام سرویس: " . $e($remark) . "\n"
       . "🔋 حجم سرویس: $vol\n"
       . "⏰ مدت سرویس: $day</blockquote>";

    $isWg = (strtolower((string)$protocol) === 'wireguard' || strpos((string)$link, '[Interface]') !== false);
    if ($isWg && trim((string)$link) !== '') {
        $GLOBALS['__ovPendingWgConf'] = ['remark' => (string)$remark, 'conf' => (string)$link];
        $t .= "\n\n📥 <b>فایل کانفیگ WireGuard (.conf) در پیام بعدی ارسال می‌شود.</b>\n"
            . "کافیست فایل را داخل اپلیکیشن رسمی <b>WireGuard</b> ایمپورت کنید یا همین کد QR را با دوربین برنامه اسکن نمایید.";
    } else {
        $cfg = (($botState['configLinkState'] ?? 'on') != 'off' && $serverType != 'marzban' && trim((string)$link) !== '') ? [(string)$link] : [];
        $sub = ((isset($GLOBALS['smile_names'][$subLink]) || ($botState['subLinkState'] ?? 'on') == 'on') && trim((string)$subLink) !== '') ? (string)$subLink : '';
        if ($cfg || $sub !== '') $t .= "\n\n" . ov_links_block($remark, $cfg, $sub, $orderToken);
    }
    if (function_exists('app_buy_login_block')) $t .= app_buy_login_block($remark);   // v59: app login in the purchase message
    $GLOBALS['__ovLastRemark'] = (string)$remark;   // v75: for the «ورود مستقیم به اپلیکیشن» button
    return $t;
}

/**
 * Links part shared by every message that hands out configs:
 * «همهٔ کانفیگ‌های X (N عدد)» + the links in a collapsible quote + the subscription link.
 */
function ov_links_block($remark, array $links, $sub = '', $orderToken = '')
{
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $links = array_values(array_filter(array_map('strval', $links), function ($l) { return trim($l) !== ''; }));
    $t = '';
    if ($links) {
        $t .= "<b>همهٔ کانفیگ‌های «" . $e($remark) . "» (" . count($links) . " عدد)</b>\n"
            . "<blockquote expandable>" . implode("\n\n", array_map(function ($l) use ($e) { return "<code>" . $e($l) . "</code>"; }, $links)) . "</blockquote>";
    }
    if ($sub !== '') $t .= ($t !== '' ? "\n\n" : '') . "🖇 لینک سابسکریپشن Smile Panel\n<code>" . $e($sub) . "</code>";
    if($sub!=='' && preg_match('~^https://~',$sub)){
        global $botUrl;
        $row=isset($GLOBALS['smile_names'][$sub]) && $orderToken!=='' ? [['token'=>$orderToken]] : ov_q("SELECT o.token FROM orders_list o JOIN smile_sales s ON s.sid=o.server_id AND s.order_key=SHA2(o.uuid,256) WHERE s.ready=1 AND BINARY s.url=? LIMIT 1",'s',$sub);
        if(!empty($row[0]['token']))$t.="\n\n🤖 ساب ربات\n<code>".$e($botUrl.'settings/subLink.php?token='.rawurlencode($row[0]['token']))."</code>";
    }
    return $t . "\n\n" . $e(ov_mv('config_delivery_copy', 'با لمس کردن هر یک از لینک ها، خودکار کپی میشود'));
}

/** Page that hands a link to the user's VPN app (Hiddify, v2rayNG, Streisand, …). */
function ov_import_url($target)
{
    global $botUrl;
    return $botUrl . 'settings/import.php?u=' . rawurlencode((string)$target);
}

/**
 * Buttons under a config message: copy all configs (Telegram copies up to 256 characters;
 * longer → the subscription link is copied), add to app, back.
 */
function ov_config_keys($links, $sub = '', $back = true)
{
    global $buttonValues;
    if(is_string($links) && isset($GLOBALS['smile_names'][$links])){$sub=$links;$links=[];}
    $links = array_values(array_filter(array_map('strval', (array)$links), function ($l) { return trim($l) !== ''; }));
    $all = implode("\n", $links);
    $rows = [];
    if (strpos($all, '[Interface]') !== false) {
        $rows[] = [
            ['text' => '📱 WireGuard اندروید', 'url' => 'https://play.google.com/store/apps/details?id=com.wireguard.android'],
            ['text' => '🍎 WireGuard آیفون', 'url' => 'https://apps.apple.com/app/wireguard/id1441195209'],
        ];
        $rows[] = [['text' => '💻 WireGuard ویندوز و مک', 'url' => 'https://www.wireguard.com/install/']];
        if ($back) $rows[] = [['text' => $buttonValues['back_to_main'] ?? '🏠 منوی اصلی', 'callback_data' => 'mainMenu']];
        return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    if ($all !== '' && mb_strlen($all) <= 256) $rows[] = [['text' => '📋 کپی همهٔ کانفیگ‌ها', 'copy_text' => ['text' => $all]]];
    elseif ($sub !== '' && mb_strlen($sub) <= 256) $rows[] = [['text' => '📋 کپی لینک ساب', 'copy_text' => ['text' => $sub]]];
    $target = $sub !== '' ? $sub : ($links[0] ?? '');
    if ($target !== '' && preg_match('#^https?://#', (string)($GLOBALS['botUrl'] ?? ''))) {
        $rows[] = [['text' => '↗️ افزودن به برنامه (Hiddify، v2rayNG، …)', 'url' => ov_import_url($target)]];
        // v84: iPhone users: straight into Happ
        if (ov_happ_on()) $rows[] = [['text' => '🍏 افزودن به Happ (آیفون)', 'url' => ov_import_url($target) . '&app=happ']];
    }
    // v75: straight into the bot's own app, already logged in
    if (function_exists('app_direct_button') && !empty($GLOBALS['__ovLastRemark']) && ($b = app_direct_button($GLOBALS['__ovLastRemark']))) array_unshift($rows, [$b]);
    if ($back) $rows[] = [['text' => $buttonValues['back_to_main'] ?? '🏠 منوی اصلی', 'callback_data' => 'mainMenu']];
    return json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/* ------------------------------------------------------------------ QR card */

function ov_qr_font()
{
    $f = __DIR__ . '/../assets/smile/space.ttf';
    return is_file($f) ? $f : null;
}
/** Only what GD can draw correctly (Latin text, digits, symbols): Persian letters and emoji are left out. */
function ov_qr_latin($s)
{
    $s = preg_replace('/[^\x20-\x7E]/u', '', (string)$s);
    return trim(preg_replace('/\s+/', ' ', preg_replace('/^[-_\s]+|[-_\s]+$/', '', $s)));
}
function ov_gd_rrect($im, $x1, $y1, $x2, $y2, $r, $col)
{
    $r = (int)min($r, ($x2 - $x1) / 2, ($y2 - $y1) / 2);
    imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $col);
    imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $col);
    foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy])
        imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $col);
}
/** Pill with half-circle ends that do not overlap the middle (keeps a see-through colour even). */
function ov_gd_pill($im, $x1, $y1, $x2, $y2, $col)
{
    $h = $y2 - $y1; $r = (int)($h / 2);
    imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r - 1, $y2, $col);
    imagefilledarc($im, $x1 + $r, $y1 + $r, $h, $h, 90, 270, $col, IMG_ARC_PIE);
    imagefilledarc($im, $x2 - $r, $y1 + $r, $h, $h, 270, 90, $col, IMG_ARC_PIE);
}
function ov_gd_text_center($im, $size, $y, $col, $text, $spacing = 0, $font = null)
{
    $font = $font ?: ov_qr_font();
    if (!$font || $text === '') return;
    if ($spacing > 0) $text = implode(str_repeat(' ', 1), preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY));
    $b = imagettfbbox($size, 0, $font, $text);
    $w = $b[2] - $b[0];
    imagettftext($im, $size, 0, (int)((imagesx($im) - $w) / 2 - $b[0]), $y, $col, $font, $text);
}

/**
 * Turns the QR in $file into the finished picture.
 * A background the owner uploaded («آپلود بک گراند QRCODE») is used as before; otherwise the built-in neon card
 * (no text on it): aurora background, glowing gradient frame, QR drawn as rounded dots with gradient eyes.
 */
function ov_qr_compose($file, $remark = '', $text = null)
{
    $own = defined('OVERAL_DATA') ? OVERAL_DATA . '/qr_bg.jpg' : '';
    if ($own !== '' && is_file($own) && ($bg = @imagecreatefromjpeg($own)) && ($qr = @imagecreatefrompng($file))) {
        imagecopy($bg, $qr, 300, 300, 0, 0, imagesx($qr), imagesy($qr));
        imagepng($bg, $file);
        imagedestroy($bg); imagedestroy($qr);
        return;
    }
    $rows = null;
    if ($text !== null && $text !== '' && class_exists('QRcode')) $rows = @QRcode::text((string)$text, false, QR_ECLEVEL_M, 1, 0);
    if (!$rows) {   // no text to encode: read the modules back from the plain QR picture
        $qr = is_file($file) ? @imagecreatefrompng($file) : false;
        if (!$qr) return;
        $rows = ov_qr_rows_from_image($qr);
        imagedestroy($qr);
        if (!$rows) return;
    }
    $im = ov_qr_neon($rows);
    imagepng($im, $file, 6);
    imagedestroy($im);
}

/** Module matrix read from a black-on-white QR picture (30px white border, square modules). */
function ov_qr_rows_from_image($qr)
{
    $w = imagesx($qr); $h = imagesy($qr);
    $dark = function ($x, $y) use ($qr) { $c = imagecolorat($qr, $x, $y); return ((($c >> 16) & 255) + (($c >> 8) & 255) + ($c & 255)) < 384; };
    $x0 = null; $y0 = null;
    for ($y = 0; $y < $h && $x0 === null; $y++) for ($x = 0; $x < $w; $x++) if ($dark($x, $y)) { $x0 = $x; $y0 = $y; break; }
    if ($x0 === null) return null;
    $m = 0; while ($x0 + $m < $w && $dark($x0 + $m, $y0)) $m++;      // finder pattern top edge = 7 modules
    $mod = $m / 7; if ($mod < 1) return null;
    $n = (int)round(($w - 2 * $x0) / $mod);
    $rows = [];
    for ($r = 0; $r < $n; $r++) { $line = ''; for ($c = 0; $c < $n; $c++) $line .= $dark((int)($x0 + ($c + .5) * $mod), (int)($y0 + ($r + .5) * $mod)) ? '1' : '0'; $rows[] = $line; }
    return $rows;
}

function ov_qr_neon(array $rows)
{
    $n = count($rows);
    $SIZE = 1080; $S = 2; $W = $SIZE * $S;

    // aurora sky: painted small, blurred, scaled up
    $sm = imagecreatetruecolor(135, 135);
    $top = [4, 5, 20]; $bot = [26, 6, 52];
    for ($y = 0; $y < 135; $y++) { $t = $y / 135; imageline($sm, 0, $y, 135, $y, imagecolorallocate($sm, (int)($top[0] + ($bot[0] - $top[0]) * $t), (int)($top[1] + ($bot[1] - $top[1]) * $t), (int)($top[2] + ($bot[2] - $top[2]) * $t))); }
    imagealphablending($sm, true);
    foreach ([[16, 18, 96, [0, 230, 255], 60], [124, 30, 84, [124, 77, 255], 70], [70, 120, 120, [255, 40, 160], 66], [6, 110, 50, [0, 255, 170], 96]] as [$cx, $cy, $d, $rgb, $a0])
        for ($k = $d; $k > 0; $k -= 4) imagefilledellipse($sm, $cx, $cy, $k, $k, imagecolorallocatealpha($sm, $rgb[0], $rgb[1], $rgb[2], (int)(127 - (127 - $a0) * (1 - $k / $d) * .55)));
    for ($k = 0; $k < 12; $k++) imagefilter($sm, IMG_FILTER_GAUSSIAN_BLUR);
    $mid = imagecreatetruecolor(540, 540);
    imagecopyresampled($mid, $sm, 0, 0, 0, 0, 540, 540, 135, 135);
    for ($k = 0; $k < 6; $k++) imagefilter($mid, IMG_FILTER_GAUSSIAN_BLUR);
    $im = imagecreatetruecolor($W, $W);
    imagecopyresampled($im, $mid, 0, 0, 0, 0, $W, $W, 540, 540);
    imagedestroy($sm); imagedestroy($mid);
    imagealphablending($im, true);

    // synthwave floor: perspective grid fading towards the horizon
    $hz = (int)(700 * $S); $vx = (int)($W / 2);
    for ($k = 0; $k < 20; $k++) {               // horizontal lines, closer together near the horizon
        $t = $k / 19; $y = (int)($hz + ($W - $hz) * pow($t, 2.2));
        imagesetthickness($im, max(1, (int)(1 + 2 * $t)) * $S);
        imageline($im, 0, $y, $W, $y, imagecolorallocatealpha($im, 255, 60, 200, (int)(118 - 70 * $t)));
    }
    for ($k = -14; $k <= 14; $k++) {            // lines running to the vanishing point
        imagesetthickness($im, 2 * $S);
        imageline($im, $vx + $k * 12 * $S, $hz, $vx + $k * 150 * $S, $W, imagecolorallocatealpha($im, 0, 220, 255, 96));
    }
    imagesetthickness($im, 1);
    for ($g = 60; $g > 0; $g -= 4) imagefilledrectangle($im, 0, $hz - $g * $S, $W, $hz + $g * $S / 4, imagecolorallocatealpha($im, 255, 70, 200, 124));

    // stars
    mt_srand(7);
    for ($k = 0; $k < 90; $k++) {
        $sx = mt_rand(0, $SIZE) * $S; $sy = mt_rand(0, 660) * $S; $r = mt_rand(2, 5) * $S;
        imagefilledellipse($im, $sx, $sy, $r, $r, imagecolorallocatealpha($im, 255, 255, 255, mt_rand(20, 90)));
    }
    foreach ([[110, 120, 7], [960, 200, 6], [80, 560, 5], [1000, 600, 5]] as [$sx, $sy, $sr]) {
        for ($k = $sr * 6; $k > 0; $k -= 2) imagefilledellipse($im, $sx * $S, $sy * $S, $k * $S, $k * $S, imagecolorallocatealpha($im, 255, 255, 255, (int)(127 - 60 * (1 - $k / ($sr * 6)))));
        imageline($im, ($sx - $sr * 4) * $S, $sy * $S, ($sx + $sr * 4) * $S, $sy * $S, imagecolorallocatealpha($im, 255, 255, 255, 40));
        imageline($im, $sx * $S, ($sy - $sr * 4) * $S, $sx * $S, ($sy + $sr * 4) * $S, imagecolorallocatealpha($im, 255, 255, 255, 40));
    }
    mt_srand();

    // glowing card with a cyan → violet → pink ring
    $pad = 170; $x1 = $pad * $S; $x2 = ($SIZE - $pad) * $S; $R = 56 * $S;
    for ($g = 50; $g >= 6; $g -= 2) {
        $a = (int)(127 - 34 * (1 - $g / 50));
        ov_gd_rrect($im, $x1 - $g * $S, $x1 - $g * $S, $x2 + $g * $S, $x2 + $g * $S, $R + $g * $S, imagecolorallocatealpha($im, 140, 90, 255, $a));
    }
    $grad = function ($t) { $a = [0, 229, 255]; $b = [124, 77, 255]; $c = [255, 45, 149];
        if ($t < .5) { $u = $t * 2; return [(int)($a[0] + ($b[0] - $a[0]) * $u), (int)($a[1] + ($b[1] - $a[1]) * $u), (int)($a[2] + ($b[2] - $a[2]) * $u)]; }
        $u = ($t - .5) * 2; return [(int)($b[0] + ($c[0] - $b[0]) * $u), (int)($b[1] + ($c[1] - $b[1]) * $u), (int)($b[2] + ($c[2] - $b[2]) * $u)]; };
    $rb = 9 * $S; $rw = $x2 - $x1 + 2 * $rb;
    $ring = imagecreatetruecolor($rw, $rw);
    for ($i = 0; $i < $rw * 2; $i++) { $c = $grad($i / ($rw * 2)); imageline($ring, $i, 0, $i - $rw, $rw, imagecolorallocate($ring, $c[0], $c[1], $c[2])); }
    $mask = imagecreatetruecolor($rw, $rw);
    ov_gd_rrect($mask, 0, 0, $rw - 1, $rw - 1, $R + $rb, imagecolorallocate($mask, 255, 255, 255));
    for ($y = 0; $y < $rw; $y++) for ($x = 0; $x < $rw; $x++) if ((imagecolorat($mask, $x, $y) & 255) > 0) imagesetpixel($im, $x1 - $rb + $x, $x1 - $rb + $y, imagecolorat($ring, $x, $y));
    imagedestroy($ring); imagedestroy($mask);
    ov_gd_rrect($im, $x1, $x1, $x2, $x2, $R, imagecolorallocate($im, 255, 255, 255));

    // classic QR: square black modules
    $inner = ($x2 - $x1) - 2 * 46 * $S;
    $mod = $inner / $n; $o = $x1 + 46 * $S;
    $black = imagecolorallocate($im, 10, 10, 18);
    for ($r = 0; $r < $n; $r++) for ($c = 0; $c < $n; $c++) {
        if (($rows[$r][$c] ?? '0') !== '1') continue;
        imagefilledrectangle($im, (int)round($o + $c * $mod), (int)round($o + $r * $mod), (int)round($o + ($c + 1) * $mod) - 1, (int)round($o + ($r + 1) * $mod) - 1, $black);
    }

    // scanner corners
    imagesetthickness($im, 10 * $S);
    $off = 40; $L = 96;
    foreach ([[$pad - $off, $pad - $off, 1, 1, [0, 229, 255]], [$SIZE - $pad + $off, $pad - $off, -1, 1, [124, 77, 255]], [$pad - $off, $SIZE - $pad + $off, 1, -1, [124, 77, 255]], [$SIZE - $pad + $off, $SIZE - $pad + $off, -1, -1, [255, 45, 149]]] as [$x, $y, $dx, $dy, $rgb]) {
        $cc = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
        imageline($im, $x * $S, $y * $S, ($x + $dx * $L) * $S, $y * $S, $cc);
        imageline($im, $x * $S, $y * $S, $x * $S, ($y + $dy * $L) * $S, $cc);
        imagefilledellipse($im, $x * $S, $y * $S, 10 * $S, 10 * $S, $cc);
    }
    imagesetthickness($im, 1);

    $out = imagecreatetruecolor($SIZE, $SIZE);
    imagecopyresampled($out, $im, 0, 0, 0, 0, $SIZE, $SIZE, $W, $W);
    imagedestroy($im);
    return $out;
}

/* ------------------------------------------------------------------ «کانفیگ های من»: one service (reference layout) */

function ov_bytes_text($b)
{
    $b = max(0, (float)$b);
    if ($b >= 1073741824) return round($b / 1073741824, 2) . ' GB';
    return round($b / 1048576, 2) . ' MB';
}
/** When a config's link was last renewed / updated (kept per order). */
function ov_order_touched($id) { $m = ov_json_setting('ORDER_UPD'); return (int)($m[(string)$id] ?? 0); }
function ov_order_touch($id) { $m = ov_json_setting('ORDER_UPD'); $m[(string)$id] = time(); ov_setting_put('ORDER_UPD', json_encode($m)); }

/**
 * Message + keyboard of one service, like the reference bot:
 * info rows (label on the right, value on the left), protocol, renew, extend, link tools, delete / disable / transfer, back.
 * $kb is the keyboard the old code built: its buttons are picked up by what they do and put in this order.
 */
function ov_order_detail_layout(array $c, array $kb)
{
    global $buttonValues, $mainValues;
    $id = (int)$c['id'];
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $exp = (int)$c['expire'];
    $total = (float)$c['total']; $used = (float)$c['up'] + (float)$c['down'];
    if (empty($c['found'])) $state = '⚠️ روی سرور پیدا نشد';
    elseif (empty($c['active'])) $state = 'غیرفعال 🔴';
    elseif ($exp && $exp < time()) $state = 'منقضی شده 🔴';
    else $state = 'فعال 🟢';

    $lo = !empty($c['last_online']) ? (int)($c['last_online'] / 1000) : 0;
    $lastOn = $lo > 0 ? jdate('Y-m-d H:i', $lo) : '';
    $touched = ov_order_touched($id);
    $lastUpd = $touched ? jdate('Y-m-d H:i', $touched) : '';

    $msg = "<blockquote><b>اطلاعات سرویس</b>\n"
         . "وضعیت سرویس : $state\n"
         . "🦠 نام سرویس : " . $e($c['remark']) . "\n"
         . "🐢 آخرین زمان اتصال شما: $lastOn\n"
         . "☘️ آخرین زمان آپدیت کانفیگ شما: $lastUpd</blockquote>";
    $links = trim((string)$c['links']); $sub = trim((string)$c['sub']);
    if ($links !== '' || $sub !== '') {
        $msg .= "\n\n<blockquote><b>اطلاعات اتصال</b>\n";
        if ($links !== '') $msg .= "🔗 لینک اتصال:\n$links\n";
        if ($sub !== '') $msg .= ($links !== '' ? "\n" : '') . "🖇 لینک سابسکریپشن Smile Panel\n$sub";
        $msg = rtrim($msg) . "</blockquote>\n" . $e(ov_mv('config_delivery_copy', 'با لمس کردن هر یک از لینک ها، خودکار کپی میشود'));
    }

    // what the old keyboard had
    $pick = ['pg' => [], 'proto' => [], 'renew' => null, 'switch' => null, 'day' => null, 'vol' => null, 'upd' => null, 'cut' => null,
             'qr' => [], 'ren' => null, 'xfer' => null, 'tgl' => null, 'ar' => null, 'del' => null, 'back' => null, 'other' => []];
    foreach ($kb as $row) foreach ((array)$row as $b) {
        $cb = (string)($b['callback_data'] ?? '');
        if ($cb === '' ) { if (!empty($b)) $pick['other'][] = $b; continue; }
        if (preg_match('/^orderDetails\d+_/', $cb)) $pick['pg'][] = $b;
        elseif (($b['text'] ?? '') === ($buttonValues['selected_protocol'] ?? null)) continue;
        elseif (preg_match('/^(changeAccProtocol|changeProtocolIsDisable)/', $cb) || ($cb === 'overalch' && strpos($b['text'] ?? '', '☑️') !== false)) $pick['proto'][] = $b;
        elseif (strpos($cb, 'renewAccount') === 0) $pick['renew'] = $b;
        elseif (strpos($cb, 'switchLocation') === 0) $pick['switch'] = $b;
        elseif (strpos($cb, 'increaseADay') === 0) $pick['day'] = $b;
        elseif (strpos($cb, 'increaseAVolume') === 0) $pick['vol'] = $b;
        elseif (strpos($cb, 'updateConfigConnectionLink') === 0) $pick['upd'] = $b;
        elseif (strpos($cb, 'changAccountConnectionLink') === 0) $pick['cut'] = $b;
        elseif (preg_match('/^showQr/', $cb)) $pick['qr'][] = $b;
        elseif (strpos($cb, 'ovRen') === 0) $pick['ren'] = $b;
        elseif (strpos($cb, 'ovXfer') === 0) $pick['xfer'] = $b;
        elseif (strpos($cb, 'ovTgl') === 0) $pick['tgl'] = $b;
        elseif (strpos($cb, 'ovAr') === 0) $pick['ar'] = $b;
        elseif (strpos($cb, 'deleteMyConfig') === 0) $pick['del'] = $b;
        elseif ($cb === 'mySubscriptions' || $cb === 'agentConfigsList') $pick['back'] = $b;
        else $pick['other'][] = $b;
    }

    $info = function ($label, $value) { return [['text' => (string)$value, 'callback_data' => 'overalch'], ['text' => $label, 'callback_data' => 'overalch']]; };
    $rows = [];
    $rows[] = $info('🚀 نام پلن:', $c['plan'] ?: '—');
    $rows[] = $info('⏰ تاریخ خرید:', $c['buy'] ? jdate('Y-m-d H:i', (int)$c['buy']) : '—');
    $rows[] = $info('⏰ تاریخ انقضاء:', $exp ? jdate('Y-m-d H:i', $exp) : 'نامحدود');
    if (!empty($c['found'])) {
        $rows[] = $info('⏳ حجم باقیمانده:', $total > 0 ? ov_bytes_text($total - $used) : 'نامحدود');
        $rows[] = $info('📤 آپلود:', ov_bytes_text($c['up']));
        $rows[] = $info('📥 دانلود:', ov_bytes_text($c['down']));
    }
    $rows[] = $info('⚙️ وضعیت:', $state);
    if ($pick['pg']) $rows[] = $pick['pg'];
    if ($pick['proto']) {
        $rows[] = [['text' => '🚦 پروتکل انتخابی', 'callback_data' => 'overalch']];
        foreach ($pick['proto'] as $i => $b) if (preg_match('/☑️/u', $b['text'])) $pick['proto'][$i]['text'] = '☑️ ' . trim(str_replace('☑️', '', $b['text']));
        $rows[] = $pick['proto'];
    }
    if ($pick['renew']) $rows[] = [$pick['renew']];
    if ($pick['vol'] || $pick['day']) $rows[] = array_values(array_filter([$pick['vol'], $pick['day']]));
    if ($pick['cut'] || $pick['upd']) $rows[] = array_values(array_filter([$pick['cut'], $pick['upd']]));
    if ($pick['switch']) $rows[] = [$pick['switch']];
    if (!empty($c['found']) && empty($c['marzban']) && $sub !== '' && ov_flag('subChangeState')) $rows[] = [['text' => 'تغییر لینک ساب', 'callback_data' => 'ovSubNew' . $id]];
    if (!empty($c['found']) && (int)$c['all_links'] > 0) $rows[] = [['text' => 'نمایش همهٔ کانفیگ‌ها', 'callback_data' => 'ovAllLinks' . $id]];
    if ($pick['qr']) $rows[] = $pick['qr'];
    if ($pick['del']) $rows[] = [array_merge($pick['del'], ['text' => '❌ حذف کانفیگ'])];
    if ($pick['tgl']) $rows[] = [array_merge($pick['tgl'], ['text' => !empty($c['active']) ? '🔴 غیرفعال سازی کانفیگ' : '🟢 فعال سازی کانفیگ'])];
    if ($pick['xfer']) $rows[] = [array_merge($pick['xfer'], ['text' => 'انتقال کانفیگ'])];
    if ($pick['ren'] || $pick['ar']) $rows[] = array_values(array_filter([$pick['ren'], $pick['ar']]));
    foreach (array_chunk($pick['other'], 2) as $r) $rows[] = $r;
    $rows[] = [$pick['back'] ?: ['text' => $buttonValues['back_button'] ?? '🔙 برگشت', 'callback_data' => 'mySubscriptions']];
    return [$msg, $rows];
}

/** The user's own order (admins: any). */
function ov_my_order($id)
{
    global $from_id;
    $o = ov_q("SELECT * FROM orders_list WHERE id=?", 'i', (int)$id);
    if (!$o) return null;
    if (!ov_is_admin() && (string)$o[0]['userid'] !== (string)$from_id) return null;
    return $o[0];
}

/** Buttons of the service screen that are new in v30. */
function ov_order_tools_handle()
{
    global $botUrl, $message_id, $from_id;
    $data = (string)($GLOBALS['data'] ?? '');
    if ($data === '') return;

    // nobody may touch someone else's config through these buttons
    if (preg_match('/^(updateConfigConnectionLink|changAccountConnectionLink|renewAccount|increaseADay|increaseAVolume|showQr(?:Sub|Config)|deleteMyConfig|switchLocation|ovRen|ovXfer|ovTgl|ovAr)(\d+)/', $data, $m)) {
        if (!ov_my_order($m[2])) { alert(ov_mv('no_order_found', 'سفارشی یافت نشد'), true); exit; }
        if ($m[1] === 'updateConfigConnectionLink' || $m[1] === 'changAccountConnectionLink') ov_order_touch($m[2]);
    }

    // «افزودن به کانفیگ های من» under a config found by its link
    if (preg_match('/^ovAddMine(\d+)$/', $data, $m)) {
        global $userInfo, $connection;
        $loc = json_decode((string)($userInfo['temp'] ?? ''), true);
        if (empty($loc['uuid'])) { alert('اول لینک کانفیگ را دوباره بفرستید', true); exit; }
        $sid = (int)$m[1]; $uuid = (string)$loc['uuid']; $iid = (int)($loc['id'] ?? 0);
        $o = ov_q("SELECT id, userid FROM orders_list WHERE uuid=? AND status=1 ORDER BY id DESC LIMIT 1", 's', $uuid);
        if (!$o && !empty($loc['marzban'])) $o = ov_q("SELECT id, userid FROM orders_list WHERE remark=? AND server_id=? AND status=1 ORDER BY id DESC LIMIT 1", 'si', (string)($loc['remark'] ?? ''), $sid);
        if ($o) {
            if ((string)$o[0]['userid'] === (string)$from_id) { alert('✅ این کانفیگ از قبل در کانفیگ‌های شماست.', true); exit; }
            alert('⛔️ این کانفیگ متعلق به کاربر دیگری است و نمی‌توان آن را اضافه کرد.', true); exit;
        }
        if (!empty($loc['marzban'])) { alert('افزودن این نوع کانفیگ از اینجا ممکن نیست؛ به پشتیبانی پیام دهید.', true); exit; }
        $j = getJson($sid);
        if (!is_object($j) || empty($j->success)) { alert('اتصال به سرور برقرار نشد، کمی بعد دوباره امتحان کنید', true); exit; }
        $hit = null; $expiry = 0; $remark = (string)($loc['remark'] ?? '');
        foreach ((array)$j->obj as $row) {
            $set = json_decode((string)$row->settings);
            foreach ((array)($set->clients ?? []) as $c) {
                if (($c->id ?? $c->password ?? '') !== $uuid) continue;
                if ($iid && (int)$row->id !== $iid) continue;
                $hit = $row; $expiry = $iid ? (int)($c->expiryTime ?? 0) : (int)$row->expiryTime;
                if ($iid) $remark = (string)($c->email ?? $remark); else $remark = (string)($row->remark ?: $remark);
                break 2;
            }
        }
        if (!$hit) { alert('این کانفیگ روی سرور پیدا نشد', true); exit; }
        $iid = $iid ?: 0;
        $proto = (string)$hit->protocol; $port = (int)$hit->port;
        $net = json_decode((string)$hit->streamSettings)->network ?? 'tcp';
        $plan = ov_q("SELECT id FROM server_plans WHERE server_id=? AND inbound_id=? ORDER BY active DESC, id ASC LIMIT 1", 'ii', $sid, $iid);
        $links = getConnectionLink($sid, $uuid, $proto, $remark, $port, $net, $iid);
        $exp = $expiry > 0 ? (int)floor($expiry / 1000) : ($expiry < 0 ? time() + (int)floor(-$expiry / 1000) : 0);   // negative = starts on first use
        $token = RandomString(30);
        ov_q("INSERT INTO orders_list (userid, token, transid, fileid, server_id, inbound_id, remark, uuid, protocol, expire_date, link, amount, status, date, notif, rahgozar)
              VALUES (?, ?, '', ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?, 0, 0)", 'ssiiisssisi',
            (string)$from_id, $token, (int)($plan[0]['id'] ?? 0), $sid, $iid, $remark, $uuid, $proto, $exp, json_encode(is_array($links) ? $links : [$links]), time());
        setUser('', 'temp');
        alert('✅ کانفیگ به «کانفیگ‌های من» اضافه شد.', true);
        $new = ov_q("SELECT id FROM orders_list WHERE token=?", 's', $token);
        if ($new && ($keys = getOrderDetailKeys($from_id, $new[0]['id']))) sendMessage($keys['msg'], $keys['keyboard'], 'HTML');
        exit;
    }
    if (preg_match('/^ovAllLinks(\d+)$/', $data, $m)) {
        global $botState;
        $o = ov_my_order($m[1]);
        if (!$o) { alert(ov_mv('no_order_found', 'سفارشی یافت نشد'), true); exit; }
        $links = array_values(array_filter((array)(json_decode((string)$o['link'], true) ?: []), 'is_string'));
        if (($botState['configLinkState'] ?? 'on') == 'off') $links = [];
        $sub = (($botState['subLinkState'] ?? 'on') == 'on') ? ov_short($botUrl . 'settings/subLink.php?token=' . $o['token']) : '';
        $t = ov_links_block($o['remark'], $links, $sub);
        alert('ارسال شد');
        $parts = ov_split_html($t);
        foreach ($parts as $k => $chunk) sendMessage($chunk, $k === count($parts) - 1 ? ov_config_keys($links, $sub, false) : null, 'HTML');
        exit;
    }
    if (preg_match('/^ovSubNew(\d+)$/', $data, $m)) {
        if (!ov_my_order($m[1])) { alert(ov_mv('no_order_found', 'سفارشی یافت نشد'), true); exit; }
        alert('');
        sendMessage('آیا از تغییر لینک سابسکریپشن مطمئن هستی ؟', json_encode(['inline_keyboard' => [[
            ['text' => 'آره ✅', 'callback_data' => 'ovSubNewY' . $m[1]], ['text' => 'نخیر ❌', 'callback_data' => 'ovSubNewN' . $m[1]],
        ]]]));
        exit;
    }
    if (preg_match('/^ovSubNewN(\d+)$/', $data)) { alert('لغو شد'); delMessage(); exit; }
    if (preg_match('/^ovSubNewY(\d+)$/', $data, $m)) {
        $o = ov_my_order($m[1]);
        if (!$o) { alert(ov_mv('no_order_found', 'سفارشی یافت نشد'), true); exit; }
        $srv = ov_q("SELECT type FROM server_config WHERE id=?", 'i', (int)$o['server_id']);
        if (($srv[0]['type'] ?? '') === 'marzban') { alert('برای این سرور امکان تغییر لینک ساب نیست', true); exit; }
        $tok = RandomString(30);
        ov_q("UPDATE orders_list SET token=? WHERE id=?", 'si', $tok, (int)$o['id']);
        ov_order_touch($o['id']);
        alert('✅ لینک ساب جدید ساخته شد؛ لینک قبلی دیگر کار نمی‌کند.', true);
        $keys = getOrderDetailKeys($o['userid'], $o['id']);
        if ($keys) editText($message_id, $keys['msg'], $keys['keyboard'], 'HTML');
        exit;
    }
}
/** Telegram allows 4096 characters per message: cut at blank lines. */
function ov_split_html($t, $max = 3800)
{
    if (mb_strlen($t) <= $max) return [$t];
    $out = []; $cur = '';
    foreach (explode("\n\n", $t) as $p) {
        if ($cur !== '' && mb_strlen($cur) + mb_strlen($p) + 2 > $max) { $out[] = $cur; $cur = ''; }
        $cur .= ($cur === '' ? '' : "\n\n") . $p;
    }
    if ($cur !== '') $out[] = $cur;
    return $out;
}

/* ------------------------------------------------------------------ «حساب کاربری» */

function ov_account_view()
{
    global $from_id, $userInfo, $first_name, $username, $buttonValues, $botState;
    $e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $uid = (string)$from_id;
    $one = function ($sql, $types = '', ...$args) { $r = ov_q($sql, $types, ...$args); return $r ? array_values($r[0])[0] : 0; };

    $orders  = (int)$one("SELECT COUNT(*) FROM orders_list WHERE userid=?", 's', $uid);
    $active  = (int)$one("SELECT COUNT(*) FROM orders_list WHERE userid=? AND status=1 AND (expire_date=0 OR expire_date>?)", 'si', $uid, time());
    $invited = (int)$one("SELECT COUNT(*) FROM users WHERE refered_by=?", 's', $uid);
    $paySum  = (int)$one("SELECT COALESCE(SUM(price),0) FROM pays WHERE user_id=? AND state IN ('approved','paid','paid_with_wallet')", 's', $uid);
    $payCnt  = (int)$one("SELECT COUNT(*) FROM pays WHERE user_id=? AND state IN ('approved','paid','paid_with_wallet')", 's', $uid);
    $pending = (int)$one("SELECT COALESCE(SUM(price),0) FROM pays WHERE user_id=? AND type='INCREASE_WALLET' AND state='have_sent'", 's', $uid);

    $uname = trim((string)$username);
    $uname = ($uname !== '' && $uname !== 'ندارد') ? '@' . ltrim($uname, '@') : '—';
    $phone = trim((string)($userInfo['phone'] ?? ''));
    $verified = $phone !== '' ? 'اکانت تایید شده 🟢' : 'اکانت تایید شده نیست 🔴';
    $kind = !empty($userInfo['is_agent']) ? '🤝 نماینده' : '🙋 کاربر عادی';
    $joined = is_numeric($userInfo['date'] ?? null) ? jdate('Y/m/d', (int)$userInfo['date']) : '—';
    $ref = trim((string)($userInfo['refcode'] ?? ''));
    if ($ref === '0') $ref = '';

    $t = "<blockquote><b>👤 مشخصات شما</b>\n"
       . "🛡 شناسه : <code>" . $e($uid) . "</code>\n"
       . "🏝 نام کاربری : " . $e($uname) . "\n"
       . "🤵 نام : " . $e($first_name) . "\n"
       . "☑️ وضعیت اکانت : $verified\n"
       . "📱 شماره تماس : " . ($phone !== '' ? '<code>' . $e($phone) . '</code>' : '') . "\n"
       . "🏷 نوع حساب : $kind\n"
       . "📅 تاریخ عضویت : $joined"
       . ($ref !== '' ? "\n🎟 کد معرف شما: <code>" . $e($ref) . "</code>" : '')
       . "</blockquote>\n\n"
       . "<blockquote><b>💳 تراکنش ها</b>\n"
       . "📑 تعداد سفارشات : $orders\n"
       . "👥 تعداد زیرمجموعه : $invited\n"
       . "🟢 سرویس های فعال : $active\n"
       . "💵 تراکنش کل : " . number_format($paySum) . " تومان\n"
       . "🗒 تعداد تراکنشها : $payCnt\n\n"
       . "💰 موجودی : <b>" . number_format((int)($userInfo['wallet'] ?? 0)) . " تومان</b>\n"
       . "⏳ موجودی معلق : " . number_format($pending) . " تومان";
    if (function_exists('ov_debt_text') && ($d = ov_debt_text($from_id)) !== '') $t .= "\n" . $d;
    $t .= "</blockquote>\n\n"
       . "📆 تاریخ لحظه ای: <i>" . jdate('Y/m/d') . "</i>\n"
       . "🕰 ساعت لحظه ای: <i>" . jdate('H:i:s') . "</i>";

    $rows = [[['text' => '💳 شارژ کیف پول', 'callback_data' => 'increaseMyWallet']]];
    if ((int)($userInfo['wallet'] ?? 0) > 0) $rows[] = [['text' => '🔁 انتقال موجودی', 'callback_data' => 'transferMyWallet']];
    if (($botState['inviteState'] ?? 'on') === 'on') $rows[] = [['text' => '🎁 لینک دعوت من', 'callback_data' => 'inviteFriends']];
    // v75: into the bot's own app (switch: appAccountBtn)
    if (function_exists('app_enabled') && app_enabled() && ov_flag('appAccountBtn')) $rows[] = [['text' => '📱 ورود به اپلیکیشن ' . app_brand_name(), 'callback_data' => 'ovAppMe']];
    $rows[] = [['text' => $buttonValues['back_button'] ?? '🔙 برگشت', 'callback_data' => 'mainMenu']];
    return [$t, json_encode(['inline_keyboard' => $rows], JSON_UNESCAPED_UNICODE)];
}

/* ------------------------------------------------------------------ v44: live state of the services in «سرویس‌های من» */

/**
 * id => true (working) / false (finished: expired, volume used up or switched off) for a list of orders_list rows.
 * x-ui panels are read once per server and the result is kept 3 minutes; marzban and unreachable servers fall back to the expiry date.
 */
function ov_orders_alive(array $orders)
{
    $now = time();
    $cache = ov_json_setting('ORDER_ALIVE');
    $out = []; $need = [];
    foreach ($orders as $o) {
        $id = (string)$o['id'];
        $exp = (int)$o['expire_date'];
        if ($exp && $exp < $now) { $out[$id] = false; continue; }
        if (isset($cache[$id]) && (int)$cache[$id][1] > $now - 180) { $out[$id] = (bool)$cache[$id][0]; continue; }
        $need[] = $o;
    }
    if ($need) {
        $types = [];
        $panels = [];
        foreach ($need as $o) {
            $sid = (int)$o['server_id'];
            if (!array_key_exists($sid, $types)) { $r = ov_q("SELECT type FROM server_config WHERE id=?", 'i', $sid); $types[$sid] = (string)($r[0]['type'] ?? ''); }
            $alive = true;
            if ($types[$sid] !== '' && $types[$sid] !== 'marzban') {
                if (!array_key_exists($sid, $panels)) { $j = @getJson($sid); $panels[$sid] = !empty($j->success) && is_array($j->obj) ? $j->obj : null; }
                if ($panels[$sid]) { $st = ov_client_state($panels[$sid], $o); if ($st !== null) $alive = $st; }
            }
            $out[(string)$o['id']] = $alive;
            $cache[(string)$o['id']] = [$alive ? 1 : 0, $now];
        }
        foreach ($cache as $k => $v) if ((int)$v[1] < $now - 3600) unset($cache[$k]);
        ov_setting_put('ORDER_ALIVE', json_encode($cache));
    }
    return $out;
}
/** true / false from the inbound list of an x-ui panel, null when the config is not there. */
function ov_client_state(array $inbounds, array $o)
{
    $ms = time() * 1000;
    $dead = function ($enable, $total, $used, $expiry) use ($ms) {
        if ($enable === false) return true;
        if ((float)$total > 0 && (float)$used >= (float)$total) return true;
        if ((float)$expiry > 0 && (float)$expiry < $ms) return true;
        return false;
    };
    foreach ($inbounds as $row) {
        $clients = json_decode((string)($row->settings ?? ''))->clients ?? [];
        if ((int)$o['inbound_id'] === 0) {
            $c = $clients[0] ?? null;
            if ($c && (($c->id ?? null) == $o['uuid'] || ($c->password ?? null) == $o['uuid']))
                return !$dead(isset($row->enable) ? (bool)$row->enable : null, $row->total ?? 0, (float)($row->up ?? 0) + (float)($row->down ?? 0), $row->expiryTime ?? 0);
        } elseif ($row->id == $o['inbound_id']) {
            foreach ($clients as $c) {
                if (($c->id ?? null) != $o['uuid'] && ($c->password ?? null) != $o['uuid']) continue;
                foreach ($row->clientStats ?? [] as $cs) if (($cs->email ?? '') === ($c->email ?? ''))
                    return !$dead(isset($cs->enable) ? (bool)$cs->enable : (isset($c->enable) ? (bool)$c->enable : null), $cs->total ?? ($c->totalGB ?? 0), (float)($cs->up ?? 0) + (float)($cs->down ?? 0), $cs->expiryTime ?? ($c->expiryTime ?? 0));
                return isset($c->enable) ? (bool)$c->enable : null;
            }
        }
    }
    return null;
}
/** v47: used / total bytes and on-off of one config from an x-ui inbound list, null when it is not there. */
function ov_client_usage(array $inbounds, array $o)
{
    $ms = time() * 1000;
    $mk = function ($enable, $total, $used, $expiry) use ($ms) {
        $on = $enable !== false && !((float)$total > 0 && (float)$used >= (float)$total) && !((float)$expiry > 0 && (float)$expiry < $ms);
        return ['used' => (float)$used, 'total' => (float)$total, 'on' => $on];
    };
    foreach ($inbounds as $row) {
        $clients = json_decode((string)($row->settings ?? ''))->clients ?? [];
        if ((int)$o['inbound_id'] === 0) {
            $c = $clients[0] ?? null;
            if ($c && (($c->id ?? null) == $o['uuid'] || ($c->password ?? null) == $o['uuid']))
                return $mk(isset($row->enable) ? (bool)$row->enable : null, $row->total ?? 0, (float)($row->up ?? 0) + (float)($row->down ?? 0), $row->expiryTime ?? 0);
        } elseif ($row->id == $o['inbound_id']) {
            foreach ($clients as $c) {
                if (($c->id ?? null) != $o['uuid'] && ($c->password ?? null) != $o['uuid']) continue;
                foreach ($row->clientStats ?? [] as $cs) if (($cs->email ?? '') === ($c->email ?? ''))
                    return $mk(isset($cs->enable) ? (bool)$cs->enable : (isset($c->enable) ? (bool)$c->enable : null), $cs->total ?? ($c->totalGB ?? 0), (float)($cs->up ?? 0) + (float)($cs->down ?? 0), $cs->expiryTime ?? ($c->expiryTime ?? 0));
                return null;
            }
        }
    }
    return null;
}
