<?php
/**
 * Telegram mini app ("📱 پنل من"): the user's services, wallet and subscription links inside Telegram.
 * The page itself is static; data comes from POST ?api=1 with Telegram's signed initData.
 */
include "../baseInfo.php";
include "../config.php";
require_once __DIR__ . '/miniapp_auth.php';
require_once __DIR__ . '/ov_miniui.php';
require_once __DIR__ . '/ov_happ.php';

/* v49: pictures the owner uploaded in «ظاهر مینی‌اپ» (logo, banners, icons) */
if (isset($_GET['img'])) {
    $n = (string)$_GET['img'];
    $f = tenant_data_dir(OVERAL_TENANT_ID) . '/mini/' . $n;
    if (!ov_mini_file_ok($n) || !is_file($f)) { http_response_code(404); exit; }
    $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'];
    header('Content-Type: ' . $types[strtolower(pathinfo($n, PATHINFO_EXTENSION))]);
    header('Cache-Control: public, max-age=604800, immutable');
    header('X-Content-Type-Options: nosniff');
    readfile($f);
    exit;
}
/* v50: the bot's subscription plan may not include the mini app */
if (!tenant_feature('mini')) {
    if (isset($_GET['api'])) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'مینی‌اپ برای این ربات فعال نیست.'], JSON_UNESCAPED_UNICODE); exit; }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><body style="margin:0;display:grid;place-items:center;min-height:100vh;background:#0f1420;color:#cbd5e1;font:15px Tahoma,sans-serif;text-align:center;direction:rtl"><div>📱<p>مینی‌اپ برای این ربات فعال نیست.<br>از منوی ربات استفاده کنید.</p></div>';
    exit;
}
$MINI_UI = ov_mini_ui(ov_json_setting('MINI_UI'));
/** The web panel's preview (an iframe in «ظاهر مینی‌اپ») opens the page with a key of the day instead of Telegram's login. */
function ov_mini_preview_ok($k)
{
    $sec = (string)($GLOBALS['__overalTenant']['webhook_secret'] ?? '');
    if ($sec === '' || !is_string($k) || $k === '') return false;
    $d = floor(time() / 86400);
    return hash_equals(hash_hmac('sha256', 'mini-preview|' . $d, $sec), $k) || hash_equals(hash_hmac('sha256', 'mini-preview|' . ($d - 1), $sec), $k);
}
/** Settings for the page: colours, picture urls, icons. */
function ov_mini_ui_public(array $c)
{
    [$bg, $c1, $c2] = ov_mini_colors($c);
    $img = function ($n) { return $n ? 'miniapp.php?img=' . rawurlencode($n) : ''; };
    $icons = [];
    foreach ($c['icons'] as $k => $v) $icons[$k] = strpos($v, 'img:') === 0 ? ['img' => $img(substr($v, 4))] : ['e' => $v];
    $ch = $c['channel']; if ($ch !== '' && $ch[0] === '@') $ch = 'https://t.me/' . substr($ch, 1);
    $sp = $c['support']; if ($sp !== '' && $sp[0] === '@') $sp = 'https://t.me/' . substr($sp, 1);
    return ['name' => $c['name'], 'tagline' => $c['tagline'], 'logo' => $img($c['logo']), 'bg' => $bg, 'c1' => $c1, 'c2' => $c2, 'mode' => $c['mode'],
        'notice' => $c['notice'], 'welcome' => $c['welcome'], 'texts' => (object)$c['texts'], 'icons' => $icons, 'show' => $c['show'], 'faq' => $c['faq'],
        'channel' => preg_match('~^https?://~', $ch) ? $ch : '', 'support' => preg_match('~^https?://~', $sp) ? $sp : '',
        'banners' => array_map(function ($b) use ($img) { return ['img' => $img($b['img']), 'title' => $b['title'], 'sub' => $b['sub'], 'act' => $b['act'], 'val' => $b['val']]; }, $c['banners'])];
}
// v75: the panel's theme editor shows changes before they are saved
if (!isset($_GET['api']) && isset($_GET['pt']) && ov_mini_preview_ok($_GET['preview'] ?? '')) {
    $pt = json_decode((string)$_GET['pt'], true);
    if (is_array($pt)) $MINI_UI = ov_mini_ui(array_merge($MINI_UI, array_intersect_key($pt, array_flip(['theme', 'c1', 'c2', 'mode', 'bgfx', 'cards', 'radius', 'fx']))));
}
/** The plan for «پیشنهاد ویژه»: the one the owner chose, or the best seller of the last 30 days. */
function ov_mini_featured($id)
{
    $ids = $id ? [(int)$id] : array_map(fn($r) => (int)$r['fileid'], ov_q("SELECT fileid, COUNT(*) c FROM orders_list WHERE date > ? AND amount > 0 GROUP BY fileid ORDER BY c DESC LIMIT 6", 'i', time() - 30 * 86400));
    foreach ($ids as $pid) {
        $p = ov_q("SELECT p.*, s.title st, s.flag sf, s.state ss, s.active sa, s.ucount su FROM server_plans p JOIN server_info s ON s.id=p.server_id WHERE p.id=? AND p.active=1 AND p.price>0", 'i', $pid);
        if (!$p || (int)$p[0]['ss'] !== 1 || (int)$p[0]['sa'] !== 1) continue;
        $p = $p[0];
        $final = (int)ov_auto_discount((int)$p['price'], (int)$p['server_id'], (int)$p['id']);
        return ['id' => (int)$p['id'], 'srv' => (int)$p['server_id'], 'cat' => (int)$p['catid'], 'title' => $p['title'], 'server' => trim($p['sf'] . ' ' . $p['st']),
            'vol' => (float)$p['volume'], 'days' => (float)$p['days'], 'price' => $final, 'old' => $final < (int)$p['price'] ? (int)$p['price'] : 0];
    }
    return null;
}

/** v75: the invite card — link, friends invited and the reward per friend */
function ov_mini_invite($uid)
{
    $txt = ov_setting('INVITE_BANNER_TEXT', null);
    return ['on' => $txt !== null && $txt !== '', 'link' => 'https://t.me/' . ov_bot_username() . '?start=' . $uid,
        'count' => (int)(ov_q("SELECT COUNT(*) c FROM users WHERE refered_by=?", 's', (string)$uid)[0]['c'] ?? 0), 'reward' => (int)ov_setting('INVITE_BANNER_AMOUNT', 0)];
}

if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $out = function ($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    if (!ov_flag('miniAppState') && !ov_mini_preview_ok($_POST['preview'] ?? '')) $out(['error' => 'مینی اپ این ربات خاموش است.'], 403);
    $init = (string)($_POST['initData'] ?? '');
    $preview = ov_mini_preview_ok($_POST['preview'] ?? '');
    $act0 = (string)($_POST['a'] ?? 'home');
    if ($preview) {
        // sample user for the panel preview; nothing can be bought
        if (in_array($act0,['catalog','trials'],true)) $user = ['id' => 0];
        elseif ($act0 === 'history') $out(['list' => [['title' => 'خرید سرویس', 'price' => 190000, 'date' => time() - 3600, 'in' => false, 'state' => 'ok', 'wallet' => true],
            ['title' => 'شارژ کیف پول', 'price' => 300000, 'date' => time() - 86400 * 2, 'in' => true, 'state' => 'ok', 'wallet' => false], ['title' => 'تمدید سرویس', 'price' => 120000, 'date' => time() - 86400 * 9, 'in' => false, 'state' => 'wait', 'wallet' => false]]]);
        elseif ($act0 !== 'home') $out(['error' => 'این فقط پیش‌نمایش است؛ خرید و پرداخت در آن انجام نمی‌شود.'], 400);
        else {
            $now = time(); $G = 1073741824;
            $out(['name' => 'کاربر نمونه', 'wallet' => 250000, 'pending' => 0, 'bot' => ov_bot_username(), 'brand' => ov_bot_me()['title'], 'now' => $now, 'joined' => $now - 86400 * 40,
                'sell' => true, 'walletOn' => true, 'test' => true, 'minCharge' => 10000, 'maxCharge' => 0, 'preview' => 1, 'buys' => 7,
                'invite' => ['on' => true, 'link' => 'https://t.me/' . ov_bot_username() . '?start=0', 'count' => 12, 'reward' => 20000],
                'amazing' => ov_amazing_list(8) ?: [['offer' => 0, 'id' => 0, 'srv' => 0, 'cat' => 0, 'title' => 'یک ماهه ۵۰ گیگ', 'server' => '🇩🇪 آلمان', 'vol' => 50, 'days' => 30, 'old' => 250000, 'price' => 175000, 'pct' => 30, 'ends' => $now + 5 * 3600 + 1234, 'left' => 14, 'qty' => 50, 'label' => 'ویژه آخر هفته']],
                'ui' => ov_mini_ui_public($GLOBALS['MINI_UI']), 'featured' => ov_mini_featured($GLOBALS['MINI_UI']['featured']), 'guide' => ov_mini_guide(),
                'orders' => [
                    ['id' => 1, 'remark' => 'Shop-DE-1024', 'plan' => 'یک ماهه ۵۰ گیگ', 'server' => '🇩🇪 آلمان', 'expire' => $now + 86400 * 21, 'left' => 86400 * 21, 'total' => 86400 * 30, 'used' => 18.4 * $G, 'vol' => 50 * $G, 'on' => true, 'sub' => 'https://example.com/sub/demo', 'page' => '', 'qr' => '', 'links' => [], 'test' => false, 'date' => $now - 86400 * 9],
                    ['id' => 2, 'remark' => 'Shop-NL-2048', 'plan' => 'یک ماهه ۲۰ گیگ', 'server' => '🇳🇱 هلند', 'expire' => $now + 86400 * 2, 'left' => 86400 * 2, 'total' => 86400 * 30, 'used' => 17.2 * $G, 'vol' => 20 * $G, 'on' => true, 'sub' => 'https://example.com/sub/demo2', 'page' => '', 'qr' => '', 'links' => [], 'test' => false, 'date' => $now - 86400 * 28],
                ]]);
        }
    } else $user = ov_webapp_user($init, $botToken);
    if (!$user) $out(['error' => 'ورود تأیید نشد. مینی اپ را از داخل ربات باز کنید.'], 401);
    $uid = (string)$user['id'];
    if(!$preview && ($join=sxChannel($uid)))$out(['error'=>'برای استفاده از SmileXray ابتدا عضو کانال شوید.','join'=>$join],403);
    $u = $preview ? [['userid' => '0', 'step' => 'none', 'wallet' => 0]] : ov_q("SELECT * FROM users WHERE userid=?", 's', $uid);
    if (!$u) $out(['error' => 'اول ربات را استارت کنید.', 'start' => 1], 404);
    $u = $u[0];
    if (($u['step'] ?? '') === 'banned') $out(['error' => 'حساب شما مسدود است.'], 403);
    $act = (string)($_POST['a'] ?? 'home');
    if(!$preview && in_array($act,['sxCard','sxReceipt'],true))sxCard($uid,$act,$out);
    $now = time();

    if($act==='wireDoc'&&!$preview){
        try{
            $sent=sxWireSend($botToken,(string)($_POST['sub']??''),$uid,(string)($_POST['key']??''));
            $out(['sent'=>$sent]);
        }catch(Throwable $e){$out(['sent'=>false]);}
    }
    if($act==='trials')$out(['trials'=>sxTrials($uid),'trialLinks'=>sxTrialLinks($uid)]);
    if($act==='trial' && !$preview){
        try{$out(['url'=>sxClaim($uid,(string)($_POST['proto']??''))]);}
        catch(DomainException $e){$out(['error'=>$e->getMessage()],409);}
        catch(Throwable $e){$out(['error'=>'خطای ثبت تست، دوباره تلاش کنید.'],503);}
    }
    if ($act === 'home') {
        $rows = ov_q("SELECT o.*, p.active pactive,p.price pprice,p.days pdays, p.volume pvol, p.title ptitle,p.smile_protocols ptypes,p.protocol pproto, s.title stitle, s.flag sflag FROM orders_list o LEFT JOIN server_plans p ON p.id=o.fileid LEFT JOIN server_info s ON s.id=o.server_id WHERE o.userid=? AND o.status=1 ORDER BY o.id DESC LIMIT 50", 's', $uid);
        $use = ov_mini_usage($rows);
        $orders = [];
        foreach ($rows as $o) {
            $exp = (int)$o['expire_date'];
            $us = $use[(string)$o['id']] ?? null;
            $sub = $o['token'] ? (smile_link_by_token($o['token'])?:'') : '';
            $orders[] = ['id' => (int)$o['id'], 'remark' => $o['remark'], 'plan' => (string)($o['ptitle'] ?? ''), 'server' => (string)($o['stitle']??''),'icons'=>array_values(sxProtocols($o['ptypes']?:($o['pproto']??''))),
                'expire' => $exp, 'left' => max(0, $exp - $now), 'total' => max(1, (int)($o['pdays'] ?? 30)) * 86400,
                'used' => $us ? $us['used'] : null, 'vol' => $us ? $us['total'] : ((float)($o['pvol'] ?? 0) * 1073741824),
                'on' => $us ? $us['on'] : ($exp === 0 || $exp > $now),
                'sub' => $sub, 'page' => $sub,
                'qr' => $o['token'] ? 'subLink.php?token=' . rawurlencode($o['token']) . '&view=1&qr=sub' : '',
                // v84: «افزودن به Happ» (iPhone)
                'happ' => $sub && ov_happ_on() ? $botUrl . 'settings/import.php?u=' . rawurlencode($sub) . '&app=happ' : '',
                'links' => array_values(array_filter((array)(json_decode((string)$o['link'], true) ?: []), 'is_string')),
                'renewable'=>!empty($o['pactive']) && $o['pprice']>0 && $o['amount']>0,'test' => (int)$o['amount'] === 0, 'date' => (int)$o['date']];
        }
        $trialCfg=ov_json_setting('sx_trials');
        $giftOn=ov_setting('sx_gifts_enabled','')||!empty($trialCfg['direct']);
        $extras=$trialCfg?ov_q('SELECT uuid,proto,gb,created,expires,url FROM sx_trials WHERE uid=? AND expires>? AND url IS NOT NULL','si',$uid,$now):[];
        if($giftOn)$extras=array_merge($extras,ov_q('SELECT uuid,rule,expires,url FROM sx_gifts WHERE uid=? AND expires>? AND url IS NOT NULL','si',$uid,$now));
        foreach($extras as $extra){
            $gift=isset($extra['rule']);
            $r=$gift?json_decode($extra['rule'],true):($trialCfg['rules'][$extra['proto']]??[]);
            $end=(int)$extra['expires'];$start=(int)($extra['created']??($end-3600*$r['hours']));
            $link=sxDisplaySub($extra['url']);
            $orders[]=['id'=>'sx'.substr(hash('sha256',$extra['uuid']),0,16),'remark'=>$gift?'هدیه':'تست رایگان','plan'=>$r['title']??'تست','server'=>implode(' + ',array_column(sxProtocols($r['type']??$extra['proto']??''),0)),
                'icons'=>array_values(sxProtocols($r['type']??$extra['proto']??'')),'expire'=>$end,'left'=>$end-$now,'total'=>max(1,$end-$start),'used'=>null,'vol'=>(float)($extra['gb']??$r['gb'])*1073741824,
                'on'=>true,'sub'=>$link,'page'=>$link,'qr'=>'','happ'=>'','links'=>[],'test'=>true,'grant'=>true,'date'=>$start];
        }
        $st = $botState;
        $out(['name' => $u['name'] ?: ($user['first_name'] ?? ''), 'wallet' => (int)$u['wallet'], 'pending' => ov_pending_wallet($uid),
              'orders' => $orders, 'bot' => ov_bot_username(), 'brand' => ov_bot_me()['title'], 'now' => $now, 'joined' => (int)($u['date'] ?? 0),
              'sell' => ($st['sellState'] ?? 'on') === 'on', 'walletOn' => ($st['walletState'] ?? 'on') === 'on',
              'test' => ov_json_setting('sx_trials') ? (bool)sxTrials($uid) : (int)(ov_q("SELECT COUNT(*) c FROM server_plans WHERE price=0 AND active=1")[0]['c'] ?? 0) > 0 && !ov_test_denied(),
              'minCharge' => (int)ov_flag_num('walletMin'), 'maxCharge' => (int)ov_flag_num('walletMax'),
              'ui' => ov_mini_ui_public($MINI_UI), 'featured' => ov_mini_featured($MINI_UI['featured']), 'guide' => ov_mini_guide(),
              'amazing' => ov_amazing_list(8), 'invite' => ov_mini_invite($uid), 'buys' => (int)(ov_q("SELECT COUNT(*) c FROM orders_list WHERE userid=? AND amount>0", 's', $uid)[0]['c'] ?? 0)]);   // v75
    }

    if ($act === 'catalog') {
        require_once __DIR__.'/catalog.php';
        $servers = [];
        $categories=ov_q("SELECT * FROM server_categories WHERE parent=0 AND active=1 ORDER BY id");
        $meta=[];
        foreach($categories as $cat)$meta[$cat['id']]=ov_json_setting('sxcat_'.$cat['id'])?:[];
        foreach (ov_q("SELECT * FROM server_info WHERE active=1 AND state=1 ORDER BY id") as $s) {
            $cats = [];
            foreach ($categories as $c) {
                $plans = [];
                foreach (ov_q("SELECT * FROM server_plans WHERE server_id=? AND catid=? AND active=1 AND price > 0 ORDER BY price", 'ii', (int)$s['id'], (int)$c['id']) as $p) {
                    $price = (int)$p['price'];
                    $final = (int)ov_auto_discount($price, (int)$s['id'], (int)$p['id']);
                    $of = ov_offer_for((int)$p['id']);
                    if(isset($p['smile_mini']) && !$p['smile_mini'])continue;
                    $plans[] = ['group'=>sxGroup($c,$meta[$c['id']],$p),'smile'=>explode(',',(string)($p['smile_protocols']??'')),'id' => (int)$p['id'], 'title' => $p['title'], 'vol' => (float)$p['volume'], 'days' => (float)$p['days'], 'ip' => (int)$p['limitip'],
                        'price' => $final, 'old' => $final < $price ? $price : 0, 'desc' => mb_substr(trim(strip_tags((string)$p['descr'])), 0, 160),
                        'full' => (int)$p['inbound_id'] > 0 && (int)$p['acount'] <= 0,
                        // v75: offer badge, «شگفت‌انگیز» timer and stock
                        'pct' => $final < $price ? (int)round(($price - $final) / $price * 100) : 0, 'amazing' => $of && $of['kind'] === 'amazing',
                        'ends' => $of ? (int)$of['ends'] : 0, 'left' => $of && (int)$of['qty'] > 0 ? (int)$of['qty'] - (int)$of['sold'] : -1];
                }
                if ($plans) $cats[] = ['id' => (int)$c['id'], 'title' => $c['title'], 'plans' => $plans];
            }
            if ($cats) $servers[] = ['id' => (int)$s['id'], 'title' => $s['title'], 'flag' => $s['flag'], 'full' => (int)$s['ucount'] <= 0,
                'count' => array_sum(array_map(fn($c) => count($c['plans']), $cats)), 'cats' => $cats];
        }
        $out(['servers' => $servers, 'sell' => ($botState['sellState'] ?? 'on') === 'on' || (int)$uid === (int)$admin, 'manualName' => ($botState['remark'] ?? '') === 'manual']);
    }

    if ($act === 'bot') {
        $cb = isset($_POST['cb']) ? (string)$_POST['cb'] : null;
        $tx = isset($_POST['text']) ? mb_substr(trim((string)$_POST['text']), 0, 64) : null;
        $mode = ($_POST['mode'] ?? '') === 'live' ? 'live' : 'capture';
        $meta = ov_meta($uid);
        $offered = (array)($meta['miniCb'] ?? []);
        $entry = '/^(selectPlan\d+_\d+_none|renewAccount\d+|increaseADay\d+|increaseAVolume\d+|increaseMyWallet|getTestAccount|supportSection)$/';
        if ($cb !== null) {
            if (!preg_match($entry, $cb) && !in_array($cb, $offered, true)) $out(['error' => 'این گزینه دیگر معتبر نیست؛ دوباره شروع کنید.'], 400);
            if (preg_match($entry, $cb)) ov_q("UPDATE users SET step='none' WHERE userid=?", 's', $uid);   // a new flow starts clean
        } elseif ($tx !== null) {
            if ($tx === '' || !preg_match('/^(discount|enterAccountName|increaseMyWallet)/', (string)$u['step'])) $out(['error' => 'این مرحله دیگر معتبر نیست؛ دوباره شروع کنید.'], 400);
        } else $out(['error' => 'درخواست نامعتبر'], 400);
        $t0 = time();
        $log = ov_mini_dispatch($user, $mode, $cb, $tx);
        if ($log === null) $out(['error' => 'ربات پاسخ نداد؛ چند لحظه بعد دوباره امتحان کنید.'], 502);
        $msgs = []; $alerts = []; $cbs = [];
        foreach ($log as $r) {
            if (isset($r['alert'])) { $alerts[] = trim(strip_tags($r['alert'])); continue; }
            $btn = [];
            $km = is_string($r['kb'] ?? null) ? json_decode($r['kb'], true) : null;
            foreach ((array)($km['inline_keyboard'] ?? []) as $row) foreach ((array)$row as $b) {
                $t = trim((string)($b['text'] ?? ''));
                if (isset($b['callback_data'])) {
                    $d = (string)$b['callback_data'];
                    if (preg_match('/^(mainMenu|overalch|dontsendanymore|selectCategory|selectServer|buySubscription|agentOneBuy|agentMuchBuy|myInfo|mySubscriptions|backplan)/', $d)) continue;
                    $btn[] = ['t' => $t, 'cb' => $d]; $cbs[] = $d;
                } elseif (isset($b['url'])) $btn[] = ['t' => $t, 'url' => (string)$b['url']];
            }
            $txt = trim(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>~i', "\n", (string)$r['text'])), ENT_QUOTES, 'UTF-8'));
            if ($txt === '' && !$btn) continue;
            $msgs[] = ['text' => $txt, 'buttons' => $btn, 'photo' => $r['m'] === 'sendphoto'];
        }
        $meta = ov_meta($uid);
        $meta['miniCb'] = array_slice(array_values(array_unique($cbs)), 0, 40);
        ov_meta_put($uid, $meta);
        $p = ov_q("SELECT hash_id, price, type, state FROM pays WHERE user_id=? AND request_date >= ? ORDER BY id DESC LIMIT 1", 'si', $uid, $t0 - 3);
        $nu = ov_q("SELECT step, wallet FROM users WHERE userid=?", 's', $uid)[0] ?? [];
        $out(['messages' => $msgs, 'alerts' => $alerts, 'step' => (string)($nu['step'] ?? ''), 'wallet' => (int)($nu['wallet'] ?? 0),
              'pay' => $p ? ['hash' => $p[0]['hash_id'], 'price' => (int)$p[0]['price'], 'type' => $p[0]['type'], 'state' => $p[0]['state']] : null]);
    }

    if ($act === 'pay') {
        $p = ov_q("SELECT id,hash_id, price, type, state,plan_id FROM pays WHERE user_id=? AND BINARY hash_id=?", 'ss', $uid, (string)($_POST['hash'] ?? ''));
        if (!$p) $out(['error' => 'پرداخت پیدا نشد.'], 404);
        $last = ov_q("SELECT id FROM orders_list WHERE userid=? ORDER BY id DESC LIMIT 1", 's', $uid);
        $delivery=null;
        if($p[0]['type']==='BUY_SUB'&&$p[0]['state']==='approved'){
            $o=ov_q("SELECT id,token,remark FROM orders_list WHERE userid=? AND transid=? AND status=1 LIMIT 1",'ss',$uid,'sxpay:'.$p[0]['id'])[0]??null;
            if($o)$delivery=['id'=>(int)$o['id'],'remark'=>$o['remark'],'sub'=>smile_link_by_token($o['token']),'server'=>'SmileXray'];
        }
        if($p[0]['type']==='RENEW_ACCOUNT'&&in_array($p[0]['state'],['paid','paid_with_wallet','approved'],true)){
            $o=ov_q('SELECT id,token,remark FROM orders_list WHERE userid=? AND id=? AND status=1','si',$uid,$p[0]['plan_id'])[0]??null;
            if($o)$delivery=['id'=>(int)$o['id'],'remark'=>$o['remark'],'sub'=>smile_link_by_token($o['token']),'server'=>'SmileXray'];
        }
        $out(['delivery'=>$delivery,'hash' => $p[0]['hash_id'], 'price' => (int)$p[0]['price'], 'type' => $p[0]['type'], 'state' => $p[0]['state'],
              'paid' => in_array($p[0]['state'], ['paid', 'paid_with_wallet', 'approved'], true), 'lastOrder' => (int)($last[0]['id'] ?? 0),
              'wallet' => (int)(ov_q("SELECT wallet FROM users WHERE userid=?", 's', $uid)[0]['wallet'] ?? 0)]);
    }

    if ($act === 'history') {
        $names = ['BUY_SUB' => 'خرید سرویس', 'RENEW_ACCOUNT' => 'تمدید سرویس', 'INCREASE_WALLET' => 'شارژ کیف پول', 'READY_CONFIG' => 'کانفیگ آماده', 'RENEW_SCONFIG' => 'تمدید سرویس'];
        $list = [];
        foreach (ov_q("SELECT * FROM pays WHERE user_id=? AND state NOT IN ('pending') ORDER BY id DESC LIMIT 40", 's', $uid) as $p) {
            $t = (string)$p['type'];
            $title = $names[$t] ?? (strpos($t, 'INCREASE_DAY') === 0 ? 'افزایش زمان' : (strpos($t, 'INCREASE_VOLUME') === 0 ? 'افزایش حجم' : 'پرداخت'));
            $st = (string)$p['state'];
            $list[] = ['title' => $title, 'price' => (int)$p['price'], 'date' => (int)$p['request_date'], 'in' => $t === 'INCREASE_WALLET',
                'state' => in_array($st, ['paid', 'paid_with_wallet', 'approved'], true) ? 'ok' : ($st === 'declined' ? 'no' : 'wait'),
                'wallet' => $st === 'paid_with_wallet',
                'track'=>(in_array($t,['BUY_SUB','RENEW_ACCOUNT'],true)&&in_array($st,['have_sent','declined','approved'],true)&&!empty($p['message_id']))?$p['hash_id']:null];
        }
        $out(['list' => $list]);
    }
    $out(['error' => 'unknown'], 400);
}

/** Runs one bot action for this user through bot.php (see ov_mini_mode in config.php). Returns the recorded replies or null. */
function ov_mini_dispatch(array $user, $mode, $cb = null, $text = null)
{
    global $botUrl;
    $from = ['id' => (int)$user['id'], 'is_bot' => false, 'first_name' => (string)($user['first_name'] ?? ''), 'username' => (string)($user['username'] ?? '')];
    $chat = ['id' => (int)$user['id'], 'type' => 'private', 'first_name' => $from['first_name']];
    $upd = ['update_id' => random_int(1, 2000000000)];
    if ($cb !== null) $upd['callback_query'] = ['id' => 'ovmini' . random_int(1, 1e9), 'from' => $from, 'chat_instance' => '0', 'data' => $cb,
        'message' => ['message_id' => 0, 'chat' => $chat, 'date' => time(), 'text' => '.']];
    else $upd['message'] = ['message_id' => 0, 'from' => $from, 'chat' => $chat, 'date' => time(), 'text' => (string)$text];
    $url = $botUrl . 'bot.php';
    $send = function ($resolve) use ($url, $upd, $mode) {
        $ch = curl_init($url);
        $o = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($upd, JSON_UNESCAPED_UNICODE), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Telegram-Bot-Api-Secret-Token: ' . $GLOBALS['__overalTenant']['webhook_secret'], 'X-Overal-Mini: ' . $mode]];
        if ($resolve) {      // talk to this same server, not out to the internet and back
            $h = parse_url($url, PHP_URL_HOST); $port = parse_url($url, PHP_URL_PORT) ?: (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80);
            if ($h && !filter_var($h, FILTER_VALIDATE_IP)) $o[CURLOPT_RESOLVE] = ["$h:$port:127.0.0.1"];
        }
        curl_setopt_array($ch, $o);
        $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ($r !== false && $code === 200) ? $r : null;
    };
    $r = $send(true);
    if ($r === null) $r = $send(false);
    if ($r === null || ($i = strrpos($r, "<<OVMINI>>")) === false) return null;
    $j = json_decode(substr($r, $i + 10), true);
    return is_array($j) ? $j : null;
}

/** Real use of each config from its x-ui panel: [order id => [used, total, on]] (cached 2 minutes). */
function ov_mini_usage(array $orders)
{
    $cache = ov_json_setting('MINI_USE');
    $now = time(); $out = []; $panels = []; $types = []; $dirty = false;
    foreach ($orders as $o) {
        $id = (string)$o['id'];
        if (isset($cache[$id]) && (int)$cache[$id][3] > $now - 120) { $out[$id] = ['used' => $cache[$id][0], 'total' => $cache[$id][1], 'on' => (bool)$cache[$id][2]]; continue; }
        $sid = (int)$o['server_id'];
        if (!array_key_exists($sid, $types)) { $r = ov_q("SELECT type FROM server_config WHERE id=?", 'i', $sid); $types[$sid] = (string)($r[0]['type'] ?? ''); }
        if ($types[$sid] === '' || $types[$sid] === 'marzban') continue;
        if (!array_key_exists($sid, $panels)) { $j = @getJson($sid); $panels[$sid] = !empty($j->success) && is_array($j->obj) ? $j->obj : null; }
        if (!$panels[$sid] || !($c = ov_client_usage($panels[$sid], $o))) continue;
        $out[$id] = $c;
        $cache[$id] = [$c['used'], $c['total'], $c['on'] ? 1 : 0, $now]; $dirty = true;
    }
    if ($dirty) { foreach ($cache as $k => $v) if ((int)$v[3] < $now - 3600) unset($cache[$k]); ov_setting_put('MINI_USE', json_encode($cache)); }
    return $out;
}

/** Devices of «آموزش اتصال» (web panel → آموزش اتصال). */
function ov_mini_guide()
{
    return array_values(array_map(function ($g) { return ['name' => (string)($g['name'] ?? ''), 'text' => html_entity_decode((string)($g['text'] ?? ''), ENT_QUOTES, 'UTF-8'), 'link' => (string)($g['link'] ?? ''), 'lt' => (string)($g['link_title'] ?? 'دانلود برنامه')]; },
        array_filter((array)(json_decode((string)ov_setting('CONNECT_GUIDE', '[]'), true) ?: []), 'is_array')));
}
function ov_bot_me()
{
    $f = OVERAL_DATA . '/botme.json';
    $c = is_readable($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!empty($c['username']) && isset($c['title']) && ($c['at'] ?? 0) > time() - 86400) return $c;
    $r = bot('getMe');
    $c = ['username' => !empty($r->ok) ? (string)$r->result->username : (string)($c['username'] ?? ''), 'title' => !empty($r->ok) ? (string)$r->result->first_name : (string)($c['title'] ?? ''), 'at' => time()];
    @file_put_contents($f, json_encode($c, JSON_UNESCAPED_UNICODE));
    return $c;
}
function ov_bot_username() { return ov_bot_me()['username']; }
if(preg_match('/^(smile\s?vpn|overal{1,2})$/i',trim($MINI_UI['name'])))$MINI_UI['name']='SmileXray';
[$UIbg, $UIc1, $UIc2] = ov_mini_colors($MINI_UI); $UIname = $MINI_UI['name'] !== '' ? $MINI_UI['name'] : 'SmileXray'; ?><!doctype html>
<html lang="fa" dir="rtl" data-mode="<?= htmlspecialchars($MINI_UI['mode']) ?>" data-bgfx="<?= htmlspecialchars($MINI_UI['bgfx']) ?>" data-cards="<?= htmlspecialchars($MINI_UI['cards']) ?>" data-radius="<?= htmlspecialchars($MINI_UI['radius']) ?>" data-fx="<?= htmlspecialchars(implode(' ', array_keys(array_filter($MINI_UI['fx'])))) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= htmlspecialchars($UIname ?: 'پنل من') ?></title>
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<style>:root{--bgd:<?= $UIbg ?>;--c1:<?= $UIc1 ?>;--c2:<?= $UIc2 ?>}
</style>
<style>
@font-face{font-family:SmileDot;src:url(../assets/smile/space.ttf);unicode-range:U+002E;font-display:swap}
/* v49: the owner picks the colours (web panel → ظاهر مینی‌اپ); everything else is derived from --bgd, --c1, --c2. */
:root{
  --bg:var(--bgd);--bg2:color-mix(in srgb,var(--bgd) 82%,#fff 6%);--card:rgba(255,255,255,.055);--card2:rgba(255,255,255,.085);--solid:color-mix(in srgb,var(--bgd) 85%,#fff 9%);
  --ink:#F4F5FF;--mut:color-mix(in srgb,#fff 58%,var(--c1) 8%);--line:rgba(255,255,255,.09);--line2:rgba(255,255,255,.16);
  --grad:linear-gradient(120deg,var(--c1) 0%,color-mix(in srgb,var(--c1) 50%,var(--c2)) 50%,var(--c2) 100%);--glow:color-mix(in srgb,var(--c1) 48%,transparent);
  --ok:#3BE38A;--warn:#FFB547;--bad:#FF5C7A;--on-acc:#fff;--r1:26px;--r2:20px;--r3:15px;--nav:color-mix(in srgb,var(--bgd) 70%,#fff 8%);
}
:root.light{
  --bg:color-mix(in srgb,var(--c1) 5%,#F4F5FA);--bg2:#EBEDF6;--card:#FFFFFF;--card2:color-mix(in srgb,var(--c1) 5%,#F6F7FC);--solid:#FFFFFF;
  --ink:#141832;--mut:#666C8F;--line:rgba(20,24,50,.08);--line2:rgba(20,24,50,.14);--glow:color-mix(in srgb,var(--c1) 30%,transparent);--nav:rgba(255,255,255,.9);
}
*{box-sizing:border-box;margin:0;padding:0}
html{-webkit-text-size-adjust:100%;background:var(--bg)}
body{font-family:VazSmile,Tahoma,system-ui,sans-serif;background:var(--bg);color:var(--ink);line-height:1.65;min-height:100vh;padding:12px 16px 124px;-webkit-tap-highlight-color:transparent;overflow-x:hidden;-webkit-user-select:none;user-select:none}
body:before{content:"";position:fixed;inset:-35% -45% auto;height:75vh;background:radial-gradient(closest-side,color-mix(in srgb,var(--c1) 30%,transparent),transparent 70%),radial-gradient(closest-side at 80% 60%,color-mix(in srgb,var(--c2) 18%,transparent),transparent 70%);pointer-events:none;z-index:-1;filter:blur(10px)}
:root.light body:before{opacity:.55}
button,input,textarea{font:inherit;color:inherit}
button{background:none;border:0;cursor:pointer}
input{-webkit-user-select:text;user-select:text}
button:focus-visible,input:focus-visible,summary:focus-visible{outline:2px solid var(--c2);outline-offset:2px}
.num{font-variant-numeric:tabular-nums}.ltr{direction:ltr;unicode-bidi:plaintext}
.gt{background:var(--grad);-webkit-background-clip:text;background-clip:text;color:transparent}
.glass{background:var(--card);border:1px solid var(--line);border-radius:var(--r2);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px)}
:root.light .glass{box-shadow:0 6px 22px rgba(20,24,50,.06)}
#v.enter{animation:enter .32s cubic-bezier(.2,.8,.2,1)}
@keyframes enter{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
.stag>*{animation:enter .42s cubic-bezier(.2,.8,.2,1) both}
.stag>*:nth-child(2){animation-delay:.04s}.stag>*:nth-child(3){animation-delay:.08s}.stag>*:nth-child(4){animation-delay:.12s}.stag>*:nth-child(5){animation-delay:.16s}.stag>*:nth-child(6){animation-delay:.2s}.stag>*:nth-child(n+7){animation-delay:.24s}
.ico{display:inline-grid;place-items:center;line-height:1}.ico img{width:62%;height:62%;object-fit:contain}

/* splash */
#splash{position:fixed;inset:0;background:var(--bg);display:grid;place-items:center;z-index:50;transition:opacity .45s,visibility .45s}
#splash.out{opacity:0;visibility:hidden}
.orb{position:relative;width:140px;height:140px;display:grid;place-items:center;margin:0 auto}
.orb i{position:absolute;inset:0;border-radius:50%;border:1.5px solid color-mix(in srgb,var(--c1) 60%,transparent);animation:ping 2.4s cubic-bezier(.2,.6,.3,1) infinite}
.orb i:nth-child(2){animation-delay:.8s;border-color:color-mix(in srgb,var(--c2) 55%,transparent)}.orb i:nth-child(3){animation-delay:1.6s}
.orb b{width:82px;height:82px;border-radius:26px;background:var(--grad);display:grid;place-items:center;box-shadow:0 0 60px var(--glow);color:#fff;overflow:hidden;animation:bob 2.4s ease-in-out infinite}
.orb b img{width:100%;height:100%;object-fit:cover}
@keyframes bob{50%{transform:translateY(-5px)}}
@keyframes ping{0%{transform:scale(.55);opacity:1}100%{transform:scale(1.5);opacity:0}}
#splash p{text-align:center;margin-top:20px;font-weight:900;font-size:17px}
#splash small{display:block;color:var(--mut);font-weight:500;font-size:12px;margin-top:2px}

/* header */
.hdr{display:flex;align-items:center;gap:12px;margin:4px 2px 14px}
.logo{width:48px;height:48px;border-radius:16px;background:var(--grad);color:#fff;display:grid;place-items:center;font-weight:900;font-size:20px;flex:none;overflow:hidden;box-shadow:0 8px 22px -6px var(--glow)}
.logo img{width:100%;height:100%;object-fit:cover}
.hdr .t{min-width:0;flex:1}.hdr .t b{display:block;font-size:17px;font-weight:900;line-height:1.35;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.hdr .t small{display:block;color:var(--mut);font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ib{width:42px;height:42px;border-radius:14px;display:grid;place-items:center;flex:none}
.ib.spin svg{animation:spin .8s linear infinite}
.notice{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:16px;margin-bottom:14px;font-size:13px;font-weight:700;background:linear-gradient(90deg,color-mix(in srgb,var(--c1) 22%,transparent),color-mix(in srgb,var(--c2) 12%,transparent));border:1px solid color-mix(in srgb,var(--c1) 30%,transparent);overflow:hidden}
.notice .mq{flex:1;overflow:hidden;white-space:nowrap;mask-image:linear-gradient(90deg,transparent,#000 8%,#000 92%,transparent)}
.notice .mq span{display:inline-block;padding-inline-start:100%;animation:mq 16s linear infinite}
.notice .mq.fit span{padding:0;animation:none}
@keyframes mq{to{transform:translateX(100%)}}
.hi{margin:0 4px 12px}.hi b{font-size:21px;font-weight:900;display:block;line-height:1.4}.hi small{color:var(--mut);font-size:13px}

/* status hero */
.status{position:relative;border-radius:var(--r1);padding:18px;overflow:hidden;color:#fff;background:var(--grad);box-shadow:0 20px 44px -18px var(--glow)}
.status:before{content:"";position:absolute;inset:-60% -30% auto auto;width:280px;height:280px;border-radius:50%;background:radial-gradient(circle,rgba(255,255,255,.3),transparent 65%)}
.status:after{content:"";position:absolute;inset:auto auto -80px -60px;width:210px;height:210px;border-radius:50%;border:28px solid rgba(255,255,255,.1)}
.status>*{position:relative;z-index:1}
.status .top{display:flex;justify-content:space-between;align-items:center;gap:8px}
.status .lbl{font-size:12px;opacity:.9;display:flex;align-items:center;gap:6px;background:rgba(255,255,255,.16);padding:3px 10px;border-radius:99px}
.status .lbl i{width:7px;height:7px;border-radius:50%;background:#fff;animation:pulse 2s infinite}
.status .nm{font-size:13px;opacity:.9;max-width:55%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;unicode-bidi:plaintext}
.status .big{display:flex;align-items:flex-end;gap:18px;margin:14px 0 10px}
.status .big div b{display:block;font-size:40px;font-weight:900;line-height:1}.status .big div small{font-size:12px;opacity:.85}
.status .big .sep{width:1px;height:42px;background:rgba(255,255,255,.25)}
.status .bar{height:7px;border-radius:9px;background:rgba(255,255,255,.22);overflow:hidden}.status .bar i{display:block;height:100%;border-radius:9px;background:#fff}
.status .acts{display:flex;gap:8px;margin-top:14px}
.status .acts button{flex:1;white-space:nowrap;padding:10px 6px;border-radius:14px;font-size:13px;font-weight:900;background:rgba(255,255,255,.18);color:#fff;display:flex;align-items:center;justify-content:center;gap:6px}
.status .acts button.w{background:#fff;color:color-mix(in srgb,var(--c1) 80%,#000)}
.status.none{text-align:right}.status.none h3{font-size:20px;font-weight:900;margin:8px 0 4px}.status.none p{font-size:13px;opacity:.9;margin-bottom:14px}
.wchip{display:flex;align-items:center;gap:12px;margin-top:12px;padding:12px 14px}
.wchip .ico{width:40px;height:40px;border-radius:13px;background:var(--card2);font-size:20px;flex:none}
.wchip div{flex:1;min-width:0}.wchip small{display:block;color:var(--mut);font-size:11.5px}.wchip b{font-size:17px;font-weight:900}.wchip b small{display:inline;font-size:11px;margin-inline-start:4px}
.wchip button{padding:9px 14px;border-radius:13px;background:var(--grad);color:#fff;font-weight:900;font-size:12.5px;white-space:nowrap}

/* banners */
.bnr{position:relative;margin:14px -16px 0;overflow:hidden}
.bnr .tr{display:flex;transition:transform .55s cubic-bezier(.2,.8,.2,1)}
.bnr .sl{flex:0 0 100%;padding:0 16px}
.bnr .im{position:relative;display:block;width:100%;aspect-ratio:12/5;border-radius:var(--r2);overflow:hidden;background:var(--card2);text-align:right}
.bnr img{width:100%;height:100%;object-fit:cover;display:block}
.bnr .cap{position:absolute;inset:auto 0 0 0;padding:28px 16px 12px;background:linear-gradient(transparent,rgba(0,0,0,.72));color:#fff}
.bnr .cap b{display:block;font-size:15px;font-weight:900}.bnr .cap small{font-size:12px;opacity:.9}
.dots{display:flex;justify-content:center;gap:6px;margin-top:9px}
.dots i{width:6px;height:6px;border-radius:9px;background:var(--line2);transition:.3s}.dots i.on{width:18px;background:var(--c2)}

/* quick */
.quick{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-top:14px}
.quick button{display:flex;flex-direction:column;align-items:center;gap:7px;padding:12px 2px 10px;font-size:11.5px;font-weight:800;border-radius:18px;transition:transform .12s}
.quick .ico{width:44px;height:44px;border-radius:15px;font-size:21px;background:var(--card2)}
.quick button:active{transform:scale(.94)}

/* featured */
.feat{position:relative;display:flex;align-items:center;gap:14px;margin-top:14px;padding:16px;width:100%;text-align:right;overflow:hidden}
.feat:before{content:"";position:absolute;inset:0;background:radial-gradient(120% 90% at 0% 0%,color-mix(in srgb,var(--c2) 18%,transparent),transparent 55%);pointer-events:none}
.feat .gb{width:74px;height:74px;border-radius:22px;background:var(--grad);color:#fff;display:grid;place-items:center;flex:none;text-align:center;line-height:1.05;box-shadow:0 12px 26px -10px var(--glow)}
.feat .gb b{font-size:24px;font-weight:900}.feat .gb small{display:block;font-size:10.5px;opacity:.9}
.feat .tx{flex:1;min-width:0;position:relative}.feat .tg{font-size:11px;font-weight:900;color:var(--warn)}
.feat .tx b{display:block;font-size:15px;font-weight:900;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.feat .tx small{color:var(--mut);font-size:12px}
.feat .pr{text-align:left;position:relative;flex:none}.feat .pr s{display:block;font-size:11px;color:var(--mut)}.feat .pr b{font-size:16px;font-weight:900;display:block}
.feat .pr span{display:inline-block;margin-top:6px;padding:6px 12px;border-radius:12px;background:var(--grad);color:#fff;font-size:12px;font-weight:900}

h2{font-size:15px;font-weight:900;margin:24px 4px 12px;display:flex;justify-content:space-between;align-items:center}
h2 button{font-size:12.5px;color:var(--c2);font-weight:800}
:root.light h2 button{color:color-mix(in srgb,var(--c1) 85%,#000)}

/* service cards */
.rail{display:flex;gap:12px;overflow-x:auto;scroll-snap-type:x mandatory;margin:0 -16px;padding:2px 16px 6px;scrollbar-width:none}
.rail::-webkit-scrollbar{display:none}
.rail .svc{flex:0 0 86%;scroll-snap-align:center}
.svc{position:relative;border-radius:var(--r1);padding:18px;width:100%;text-align:right;overflow:hidden;display:block}
.svc:before{content:"";position:absolute;inset:0;border-radius:inherit;padding:1px;background:linear-gradient(140deg,var(--sc,var(--c1)),transparent 45%,transparent 70%,var(--sc2,var(--c2)));-webkit-mask:linear-gradient(#000 0 0) content-box,linear-gradient(#000 0 0);-webkit-mask-composite:xor;mask-composite:exclude;pointer-events:none;opacity:.85}
.svc.live{--sc:var(--ok);--sc2:var(--c2)}.svc.warn{--sc:var(--warn);--sc2:var(--warn)}.svc.dead{--sc:var(--bad);--sc2:var(--bad)}
.svc .hd{display:flex;align-items:center;gap:14px}
.ring{position:relative;width:96px;height:96px;flex:none}
.ring svg{width:100%;height:100%;transform:rotate(-90deg);overflow:visible}
.ring .ar{transition:stroke-dasharray 1s cubic-bezier(.2,.8,.2,1)}
.ring .c{position:absolute;inset:0;display:grid;place-items:center;text-align:center;line-height:1.1}
.ring .c b{font-size:24px;font-weight:900}.ring .c small{font-size:10px;color:var(--mut)}
.nm{font-weight:900;font-size:15.5px;unicode-bidi:plaintext;text-align:right;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;margin-top:7px}
.sb{font-size:12px;color:var(--mut);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pill{display:inline-flex;align-items:center;gap:6px;font-size:11.5px;font-weight:800;padding:3px 10px;border-radius:99px}
.pill i{width:7px;height:7px;border-radius:50%;background:currentColor;animation:pulse 2s infinite}
.pill.live{color:var(--ok);background:rgba(59,227,138,.12)}.pill.warn{color:var(--warn);background:rgba(255,181,71,.13)}.pill.dead{color:var(--bad);background:rgba(255,92,122,.12)}.pill.dead i{animation:none}
:root.light .pill.live{color:#0F9F58}:root.light .pill.warn{color:#C77700}
@keyframes pulse{0%{box-shadow:0 0 0 0 currentColor}70%{box-shadow:0 0 0 7px transparent}100%{box-shadow:0 0 0 0 transparent}}
.bars{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:14px}
.bars>div{background:var(--card2);border-radius:14px;padding:9px 11px;font-size:11px;color:var(--mut)}
.bars b{display:block;color:var(--ink);font-size:14.5px;font-weight:900}.bars b small{font-size:11px;font-weight:600;color:var(--mut)}
.meter{height:5px;border-radius:9px;background:var(--line);overflow:hidden;margin-top:6px}.meter i{display:block;height:100%;border-radius:9px;background:var(--grad)}
.svc .acts{display:flex;gap:8px;margin-top:14px}
.b2{flex:1;padding:11px 4px;border-radius:14px;background:var(--card2);font-size:12.5px;font-weight:800;display:flex;align-items:center;justify-content:center;gap:6px;border:1px solid var(--line);transition:transform .12s}
.b2.pri{background:var(--grad);color:#fff;border:0;box-shadow:0 8px 18px -8px var(--glow)}
.b2 svg{width:16px;height:16px}
.b2:active{transform:scale(.97)}
.empty{padding:30px 18px;text-align:center;color:var(--mut)}
.empty .ico{width:78px;height:78px;margin:0 auto 12px;border-radius:24px;background:var(--card2);font-size:36px}
.empty p{margin-bottom:16px}.empty .b2{display:inline-flex;padding:12px 26px;flex:none}
.fbar{display:flex;gap:8px;margin-bottom:12px;overflow-x:auto;scrollbar-width:none}
.fbar button{flex:none;padding:8px 14px;border-radius:12px;font-size:12.5px;font-weight:800;color:var(--mut)}
.fbar button.on{background:var(--grad);color:#fff;border-color:transparent}
.fbar button em{font-style:normal;opacity:.75;margin-inline-start:4px}
.search{position:relative;margin-bottom:12px}.search input{padding-inline-start:40px}.search svg{position:absolute;top:50%;inset-inline-start:13px;transform:translateY(-50%);color:var(--mut)}

/* nav */
.tabs{position:fixed;inset:auto 14px calc(14px + env(safe-area-inset-bottom)) 14px;border-radius:24px;display:flex;padding:7px;z-index:5;background:var(--nav);border:1px solid var(--line2);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);box-shadow:0 16px 40px rgba(0,0,0,.35)}
:root.light .tabs{box-shadow:0 12px 30px rgba(20,24,50,.12)}
.tabs button{flex:1;display:flex;flex-direction:column;align-items:center;gap:2px;font-size:10.5px;color:var(--mut);padding:6px 0;border-radius:17px;transition:color .2s,background .2s}
.tabs button.on{color:var(--ink);background:var(--card2);font-weight:800}
.tabs button.on svg{stroke:url(#gr)}
.tabs svg{width:22px;height:22px}
.tabs .buy .dot{width:54px;height:54px;margin-top:-32px;border-radius:19px;background:var(--grad);color:#fff;display:grid;place-items:center;box-shadow:0 10px 24px var(--glow);transform:rotate(45deg);border:4px solid var(--bg)}
.tabs .buy .dot svg{transform:rotate(-45deg);stroke:#fff!important}
.tabs .buy.on{background:none}

/* flow chrome */
.bar{display:flex;align-items:center;gap:12px;margin:0 0 16px}
.back{width:42px;height:42px;border-radius:14px;display:grid;place-items:center;flex:none}
.steps{display:flex;gap:6px;flex:1}
.steps div{flex:1;text-align:center;font-size:11px;color:var(--mut)}
.steps div:before{content:"";display:block;height:4px;border-radius:4px;background:var(--line2);margin-bottom:5px}
.steps .on{color:var(--ink);font-weight:800}.steps .on:before,.steps .ok:before{background:var(--grad)}
.h1{font-size:22px;font-weight:900;margin:0 2px 2px;line-height:1.45}.lead{color:var(--mut);font-size:13px;margin:0 2px 16px}

/* locations + plans */
.loc{display:flex;align-items:center;gap:14px;margin-bottom:10px;width:100%;text-align:right;padding:14px 16px;transition:transform .12s}
.loc:active{transform:scale(.985)}
.loc .fl{width:52px;height:52px;border-radius:17px;display:grid;place-items:center;font-size:29px;background:var(--card2);flex:none;position:relative}
.loc .fl:after{content:"";position:absolute;inset-inline-end:-2px;bottom:-2px;width:12px;height:12px;border-radius:50%;background:var(--ok);border:2.5px solid var(--solid)}
.loc.off .fl:after{background:var(--bad)}
.loc b{display:block;font-size:15.5px;font-weight:900}.loc small{color:var(--mut);font-size:12px}
.loc .from{margin-inline-start:auto;text-align:left;font-size:11px;color:var(--mut);line-height:1.35;flex:none}.loc .from b{font-size:14px;color:var(--ink)}
.loc .go{margin-inline-start:auto;color:var(--mut)}
.loc.off{opacity:.45;pointer-events:none}
.seg{display:flex;border-radius:16px;padding:4px;margin-bottom:14px;overflow-x:auto;gap:2px;scrollbar-width:none}
.seg button{flex:1 0 auto;padding:9px 14px;border-radius:12px;font-size:13px;color:var(--mut);white-space:nowrap;font-weight:800}.seg button.on{background:var(--grad);color:#fff}
.vt{display:flex;justify-content:flex-end;gap:6px;margin:-4px 0 10px}
.vt button{padding:6px 12px;border-radius:10px;font-size:12px;font-weight:800;color:var(--mut)}.vt button.on{color:var(--ink);background:var(--card2)}
.plans{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.plan{position:relative;text-align:right;padding:16px 14px 14px;border-radius:var(--r2);display:flex;flex-direction:column;transition:transform .12s,box-shadow .2s}
.plan:active{transform:scale(.98)}
.plan .gb{font-size:32px;font-weight:900;line-height:1.05}.plan .gb small{font-size:13px;font-weight:600;color:var(--mut)}
.plan .d{font-size:12px;color:var(--mut);margin:6px 0 12px;flex:1}
.plan .pr{font-weight:900;font-size:15.5px}.plan .pr small{font-size:11px;color:var(--mut);font-weight:500}
.plan .old{font-size:11.5px;color:var(--mut);text-decoration:line-through;min-height:18px}
.plan .tag{position:absolute;top:-9px;inset-inline-start:12px;background:var(--grad);color:#fff;font-size:10.5px;font-weight:900;padding:2px 10px;border-radius:99px;box-shadow:0 6px 14px -4px var(--glow)}
.plan .tag.hot{background:linear-gradient(120deg,#FF8A3D,#FF5C7A)}
.plan .chk,.pay .r{position:absolute;top:14px;inset-inline-end:14px;width:20px;height:20px;border-radius:50%;border:2px solid var(--line2);transition:.2s}
:root .plan.glass.on,:root .pay.glass.on{box-shadow:0 0 0 2px var(--c2),0 14px 30px -12px var(--glow)}
.plan.on .chk,.pay.on .r{border-color:var(--c2);background:var(--c2);box-shadow:inset 0 0 0 3.5px var(--solid)}
.plan.off{opacity:.4;pointer-events:none}
.per{font-size:10.5px;color:var(--mut);margin-top:2px}
.ctab{width:100%;border-collapse:separate;border-spacing:0;font-size:12.5px;overflow:hidden;border-radius:var(--r2)}
.ctab th{font-size:11px;color:var(--mut);font-weight:700;padding:10px 8px;text-align:center;background:var(--card2)}
.ctab td{padding:12px 8px;text-align:center;border-top:1px solid var(--line);font-weight:800}
.ctab tr.on td{background:color-mix(in srgb,var(--c2) 12%,transparent)}
.ctab td:first-child{font-size:15px}
.pdesc{margin-top:12px;font-size:12.5px;color:var(--mut);white-space:pre-line;padding:12px 14px}
.in{width:100%;border:1px solid var(--line2);background:var(--card2);color:var(--ink);border-radius:var(--r3);padding:12px 14px;outline:0}
.in:focus{border-color:var(--c2)}

/* receipt */
.rc{position:relative;padding:18px 18px 16px;border-radius:var(--r1);margin-bottom:12px;background:var(--solid);border:1px solid var(--line)}
.rc .cut{position:relative;height:1px;margin:14px -18px;border-top:1.5px dashed var(--line2)}
.rc .cut:before,.rc .cut:after{content:"";position:absolute;top:-11px;width:20px;height:20px;border-radius:50%;background:var(--bg)}
.rc .cut:before{right:-11px}.rc .cut:after{left:-11px}
.row{display:flex;justify-content:space-between;gap:12px;font-size:13.5px;padding:5px 0}.row span{color:var(--mut);flex:none}.row b{text-align:left;font-weight:800}
.row.off b{color:var(--ok)}
.tot{display:flex;justify-content:space-between;align-items:baseline}.tot span{color:var(--mut);font-size:13px}.tot b{font-size:26px;font-weight:900}.tot b small{font-size:12px;font-weight:600;color:var(--mut);margin-inline-start:4px}
.inv{white-space:pre-line;font-size:13px;color:var(--mut);max-height:8em;overflow:hidden}
.code{display:flex;gap:8px;margin-top:14px}
.code .in{flex:1;direction:ltr;text-align:left;padding:11px 13px}
.code button{border-radius:var(--r3);padding:0 18px;font-weight:900;font-size:13px;white-space:nowrap;background:var(--card2);border:1px solid var(--line2)}
.pay{position:relative;display:flex;align-items:center;gap:12px;margin-bottom:9px;width:100%;text-align:right;padding:12px 14px;padding-inline-end:46px}
.pay .ico{width:46px;height:46px;border-radius:15px;font-size:22px;background:var(--card2);flex:none}
.pay b{font-size:14px;display:block;font-weight:800}.pay small{font-size:11.5px;color:var(--mut)}
.pay .r{top:50%;transform:translateY(-50%)}
.pay.low small{color:var(--bad)}
.pay .bdg{font-size:10px;font-weight:900;padding:1px 8px;border-radius:99px;background:rgba(59,227,138,.14);color:var(--ok);margin-inline-start:6px;vertical-align:2px}
.secure{display:flex;align-items:center;justify-content:center;gap:6px;color:var(--mut);font-size:11.5px;margin:12px 0 0}
.opt{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.opt button{padding:16px 14px;text-align:right;font-weight:900;font-size:14.5px;line-height:1.5}
.opt button small{display:block;color:var(--mut);font-weight:600;font-size:12px;margin-top:2px}
.chips{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin:2px 0 12px}
.chips button{padding:13px 8px;font-weight:900;font-size:14.5px}
.chips button small{font-size:11px;font-weight:500;color:var(--mut)}
:root .chips button.glass.on{box-shadow:0 0 0 2px var(--c2)}

/* main cta */
.main{position:fixed;inset:auto 14px calc(14px + env(safe-area-inset-bottom)) 14px;background:var(--grad);background-size:160% 100%;color:#fff;border-radius:19px;padding:16px 20px;font-weight:900;font-size:15.5px;display:flex;justify-content:space-between;align-items:center;gap:10px;z-index:6;box-shadow:0 14px 30px -10px var(--glow);overflow:hidden;animation:flow 6s ease infinite}
.main:after{content:"";position:absolute;inset:0;background:linear-gradient(100deg,transparent 30%,rgba(255,255,255,.28) 50%,transparent 70%);transform:translateX(120%);animation:shine 3.2s ease-in-out infinite}
@keyframes shine{0%,55%{transform:translateX(120%)}100%{transform:translateX(-120%)}}
@keyframes flow{0%,100%{background-position:0 0}50%{background-position:100% 0}}
.main span{opacity:.9;font-weight:700;font-size:13.5px}
.main:disabled{filter:grayscale(.7);opacity:.55;animation:none}.main:disabled:after{display:none}
.busy{pointer-events:none;opacity:.85}
.main.busy b:after,.b2.busy:after{content:"";display:inline-block;width:14px;height:14px;margin-inline-start:8px;border:2px solid currentColor;border-inline-end-color:transparent;border-radius:50%;animation:spin .7s linear infinite;vertical-align:-2px}
@keyframes spin{to{transform:rotate(360deg)}}

/* service detail */
.hero{position:relative;text-align:center;padding:22px 16px 18px;border-radius:var(--r1);overflow:hidden}
.hero .ring{width:190px;height:190px;margin:6px auto 8px}
.hero .ring .c b{font-size:46px}.hero .ring .c small{font-size:12px}
.hero .glowb{position:absolute;inset:10% 25% auto;height:180px;border-radius:50%;background:radial-gradient(circle,var(--glow),transparent 70%);filter:blur(20px);z-index:-1}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:14px 0 4px}
.stats div{background:var(--card2);border-radius:14px;padding:10px 4px;font-size:11px;color:var(--mut)}
.stats b{display:block;color:var(--ink);font-size:15px;font-weight:900}
.dtabs{display:flex;gap:4px;padding:4px;border-radius:16px;margin:14px 0 12px}
.dtabs button{flex:1;padding:9px;border-radius:12px;font-size:13px;font-weight:800;color:var(--mut)}.dtabs button.on{background:var(--grad);color:#fff}
.qrb{position:relative;margin:4px auto 4px;width:224px;max-width:100%;border-radius:22px;background:#fff;padding:12px;box-shadow:0 14px 30px -10px var(--glow)}
.qrb img.q{width:100%;display:block}
.qrb .lg{position:absolute;top:50%;left:50%;width:22%;aspect-ratio:1;transform:translate(-50%,-50%);border-radius:24%;background:#fff;padding:4px;box-shadow:0 0 0 3px #fff}
.qrb .lg img{width:100%;height:100%;border-radius:20%;object-fit:cover;display:block}
.link{font-size:12px;background:var(--card2);border:1px dashed var(--line2);border-radius:14px;padding:11px;color:var(--mut);overflow:hidden;white-space:nowrap;text-overflow:ellipsis;margin-top:12px;text-align:left;direction:ltr;width:100%}
.cfgl{display:flex;flex-direction:column;gap:8px}
.cfg{display:flex;align-items:center;gap:10px;padding:10px 12px}
.cfg .p{font-size:10.5px;font-weight:900;padding:2px 8px;border-radius:8px;background:var(--card2);text-transform:uppercase;direction:ltr;flex:none}
.cfg code{flex:1;min-width:0;font-size:11.5px;color:var(--mut);overflow:hidden;white-space:nowrap;text-overflow:ellipsis;direction:ltr;text-align:left}
.cfg button{width:36px;height:36px;border-radius:11px;background:var(--card2);display:grid;place-items:center;flex:none}
.devs{display:flex;gap:8px;overflow-x:auto;scrollbar-width:none;margin-bottom:12px}
.devs button{flex:none;padding:9px 14px;border-radius:13px;font-size:13px;font-weight:800}
.devs button.on{background:var(--grad);color:#fff}
.gtext{padding:14px 16px;font-size:13.5px;white-space:pre-line;line-height:2;-webkit-user-select:text;user-select:text}
.grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:9px;margin-top:12px}
.grid3 button{padding:14px 4px;font-size:12px;font-weight:800;display:flex;flex-direction:column;align-items:center;gap:6px;border-radius:var(--r2)}
.grid3 .ico{width:42px;height:42px;border-radius:13px;font-size:20px;background:var(--card2)}

/* result */
.res{text-align:center;padding-top:30px}
.tick{width:112px;height:112px;border-radius:50%;background:radial-gradient(circle,rgba(59,227,138,.25),rgba(59,227,138,.05));color:var(--ok);display:grid;place-items:center;margin:0 auto 18px;position:relative}
.tick svg path{stroke-dasharray:30;stroke-dashoffset:30;animation:draw .5s .2s ease forwards}
.tick:before,.tick:after{content:"";position:absolute;inset:-10px;border-radius:50%;border:2px solid var(--ok);opacity:0;animation:burst 1.1s ease-out}
.tick:after{animation-delay:.25s}
.tick.wait{background:radial-gradient(circle,color-mix(in srgb,var(--c1) 25%,transparent),transparent);color:var(--c1)}.tick.wait:before,.tick.wait:after{animation:ping 2.2s infinite;border-color:var(--c1)}
.tick.bad{background:rgba(255,92,122,.12);color:var(--bad)}.tick.bad:before,.tick.bad:after{display:none}
@keyframes draw{to{stroke-dashoffset:0}}
@keyframes burst{0%{opacity:.9;transform:scale(.8)}100%{opacity:0;transform:scale(1.6)}}
.spin{width:44px;height:44px;border:4px solid currentColor;border-inline-end-color:transparent;border-radius:50%;animation:spin .8s linear infinite}
.timer{display:inline-flex;gap:8px;align-items:center;font-size:12px;color:var(--mut);margin-top:-8px;margin-bottom:16px}.timer i{width:8px;height:8px;border-radius:50%;background:var(--c2);animation:pulse 1.6s infinite}
#confetti{position:fixed;inset:0;pointer-events:none;z-index:20;width:100%;height:100%}

/* wallet */
.wallet{position:relative;border-radius:var(--r1);padding:20px 20px 18px;overflow:hidden;color:#fff;background:var(--grad);box-shadow:0 18px 40px -14px var(--glow);aspect-ratio:1.75;display:flex;flex-direction:column}
.wallet:before{content:"";position:absolute;inset:-60% -30% auto auto;width:260px;height:260px;border-radius:50%;background:radial-gradient(circle,rgba(255,255,255,.28),transparent 65%)}
.wallet:after{content:"";position:absolute;inset:auto auto -70px -50px;width:190px;height:190px;border-radius:50%;border:26px solid rgba(255,255,255,.1)}
.wallet>*{position:relative;z-index:1}
.wallet .lbl{font-size:12.5px;opacity:.88;display:flex;align-items:center;gap:6px}
.wallet .amt{font-size:34px;font-weight:900;line-height:1.25;margin:auto 0 2px}
.wallet .amt small{font-size:13px;font-weight:600;opacity:.85;margin-inline-start:6px}
.wallet .pend{font-size:12px;background:rgba(255,255,255,.18);border-radius:99px;padding:2px 10px;align-self:flex-start;margin-top:4px}
.wallet .row2{display:flex;justify-content:space-between;align-items:center;margin-top:12px;font-size:11px;letter-spacing:2px;opacity:.9}
.wallet .chipc{width:40px;height:30px;border-radius:7px;background:linear-gradient(135deg,#ffe8a3,#e0b54a);opacity:.92}
.wallet .wl{position:absolute;top:18px;left:18px;width:40px;height:40px;border-radius:13px;overflow:hidden;background:rgba(255,255,255,.18);display:grid;place-items:center;font-weight:900}
.wallet .wl img{width:100%;height:100%;object-fit:cover}
.hgrp{font-size:12px;color:var(--mut);font-weight:800;margin:14px 6px 6px}
.hist{padding:4px 14px}
.hrow{display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--line)}.hrow:last-child{border:0}
.hrow .ico{width:40px;height:40px;border-radius:13px;background:var(--card2);font-size:17px;flex:none}
.hrow b{font-size:13.5px;display:block;font-weight:800}.hrow small{color:var(--mut);font-size:11.5px}
.hrow .amt{margin-inline-start:auto;text-align:left;font-weight:900;font-size:14px;white-space:nowrap;direction:ltr}
.hrow .amt.in{color:var(--ok)}.hrow .amt small{display:block;font-weight:600;font-size:11px}
.sk{background:linear-gradient(90deg,var(--card) 0,var(--card2) 50%,var(--card) 100%);background-size:200% 100%;animation:sk 1.2s infinite;border-radius:var(--r1)}
@keyframes sk{to{background-position:-200% 0}}

/* support */
.sup{display:flex;align-items:center;gap:14px;margin-bottom:10px;width:100%;text-align:right;padding:16px}
.sup .ico{width:50px;height:50px;border-radius:16px;font-size:24px;background:var(--card2);flex:none}
.sup b{display:block;font-size:15px;font-weight:900}.sup small{color:var(--mut);font-size:12px}
.sup .go{margin-inline-start:auto;color:var(--mut)}
.faq{padding:0;overflow:hidden;margin-bottom:8px}
.faq summary{list-style:none;padding:14px 16px;font-weight:800;font-size:14px;display:flex;justify-content:space-between;gap:10px;cursor:pointer}
.faq summary::-webkit-details-marker{display:none}
.faq summary:after{content:"+";font-size:20px;line-height:1;color:var(--c2);transition:transform .2s}
.faq[open] summary:after{transform:rotate(45deg)}
.faq p{padding:0 16px 14px;color:var(--mut);font-size:13px;white-space:pre-line;-webkit-user-select:text;user-select:text}
.toast{position:fixed;left:50%;bottom:120px;transform:translate(-50%,12px);background:var(--solid);color:var(--ink);border:1px solid var(--line2);padding:10px 18px;border-radius:99px;font-size:13px;font-weight:700;opacity:0;transition:.25s;pointer-events:none;z-index:30;max-width:88vw;text-align:center;box-shadow:0 12px 30px rgba(0,0,0,.3)}
.toast.on{opacity:1;transform:translate(-50%,0)}
.note{background:rgba(255,181,71,.12);border:1px solid rgba(255,181,71,.25);border-radius:var(--r3);padding:11px 14px;font-size:12.5px;margin-bottom:12px;white-space:pre-line}
.pvbar{position:sticky;top:0;z-index:9;margin:-12px -16px 12px;padding:6px;text-align:center;font-size:11px;font-weight:800;background:var(--grad);color:#fff}

/* ---------- v75: themes (background, cards, corners) ---------- */
:root[data-radius=soft]{--r1:20px;--r2:16px;--r3:12px}
:root[data-radius=sharp]{--r1:13px;--r2:10px;--r3:8px}
:root[data-cards=solid] .glass{background:var(--solid);backdrop-filter:none;-webkit-backdrop-filter:none;border-color:transparent;box-shadow:0 10px 28px -16px rgba(0,0,0,.55)}
:root[data-cards=outline] .glass{background:transparent;border:1.5px solid var(--line2);backdrop-filter:none;-webkit-backdrop-filter:none}
:root[data-bgfx=plain] body:before{display:none}
:root[data-bgfx=mesh] body:before{inset:0;height:auto;filter:blur(40px);background:radial-gradient(40% 35% at 15% 10%,color-mix(in srgb,var(--c1) 38%,transparent),transparent),radial-gradient(45% 40% at 90% 30%,color-mix(in srgb,var(--c2) 26%,transparent),transparent),radial-gradient(50% 40% at 40% 95%,color-mix(in srgb,var(--c1) 22%,transparent),transparent)}
:root[data-bgfx=aurora] body:before{inset:-20% -40% auto;height:70vh;filter:blur(30px);background:conic-gradient(from 180deg at 50% 50%,transparent,color-mix(in srgb,var(--c1) 35%,transparent),color-mix(in srgb,var(--c2) 30%,transparent),transparent 70%);animation:aur 14s ease-in-out infinite alternate}
@keyframes aur{to{transform:translateX(18%) rotate(12deg)}}
:root[data-bgfx=grid] body:before{inset:0;height:auto;filter:none;background:linear-gradient(var(--line) 1px,transparent 1px) 0 0/28px 28px,linear-gradient(90deg,var(--line) 1px,transparent 1px) 0 0/28px 28px;-webkit-mask:radial-gradient(90% 60% at 50% 0,#000,transparent);mask:radial-gradient(90% 60% at 50% 0,#000,transparent)}
:root[data-bgfx=stars] body:before{inset:0;height:auto;filter:none;background:radial-gradient(1.4px 1.4px at 20px 30px,#fff,transparent),radial-gradient(1px 1px at 90px 120px,color-mix(in srgb,var(--c2) 80%,#fff),transparent),radial-gradient(1.2px 1.2px at 160px 60px,#fff,transparent),radial-gradient(1px 1px at 60px 180px,color-mix(in srgb,var(--c1) 70%,#fff),transparent) 0 0/200px 220px;opacity:.55}
:root.light[data-bgfx=stars] body:before{opacity:.25}

/* greeting */
.hi2{display:flex;align-items:center;gap:12px;margin:0 2px 14px}
.hi2 .av{width:44px;height:44px;border-radius:50%;display:grid;place-items:center;font-weight:900;font-size:18px;color:#fff;background:var(--grad);flex:none;box-shadow:0 0 0 3px color-mix(in srgb,var(--c1) 25%,transparent)}
.hi2 small{display:block;color:var(--mut);font-size:12px}.hi2 b{display:block;font-size:18px;font-weight:900;line-height:1.35;max-width:46vw;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.hi2 .hi-m{margin-inline-start:auto;font-size:11.5px;font-weight:800;padding:6px 11px;border-radius:99px;background:var(--card2);border:1px solid var(--line);color:var(--mut);max-width:40vw;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

/* stat tiles */
.tiles{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}
.tile{position:relative;text-align:right;padding:13px 14px 12px;border-radius:var(--r2);display:flex;flex-direction:column;gap:1px;overflow:hidden;transition:transform .12s}
.tile:active{transform:scale(.97)}
.tile .ti{position:absolute;top:12px;inset-inline-end:12px;width:34px;height:34px;border-radius:11px;display:grid;place-items:center;font-size:17px;background:var(--card2)}
.tile .ti img{width:62%;height:62%;object-fit:contain}
.tile small{font-size:11.5px;color:var(--mut);font-weight:700}
.tile b{font-size:20px;font-weight:900;line-height:1.5;margin-top:10px}.tile b i{font-style:normal;font-size:12px;color:var(--mut);font-weight:700}
.tile em{font-style:normal;font-size:10.5px;color:var(--mut)}.tile em u{text-decoration:none;color:var(--c2);font-weight:900}
.tile.wal{background:linear-gradient(150deg,color-mix(in srgb,var(--c1) 26%,transparent),color-mix(in srgb,var(--c2) 10%,transparent))}
:root.light .tile em u{color:color-mix(in srgb,var(--c1) 85%,#000)}

/* «شگفت‌انگیز» */
.amz{margin:16px -16px 0;padding:14px 0 14px;background:linear-gradient(120deg,#E8304E,#FF6A3D);position:relative;overflow:hidden}
.amz:before{content:"";position:absolute;inset:-40% auto auto -10%;width:240px;height:240px;border-radius:50%;background:radial-gradient(circle,rgba(255,255,255,.22),transparent 65%)}
.amz-h{position:relative;display:flex;align-items:center;justify-content:space-between;padding:0 16px 10px;color:#fff}
.amz-h b{display:block;font-size:16px;font-weight:900}.amz-h small{font-size:11.5px;opacity:.9}
.tmr{display:flex;gap:4px;direction:ltr}.tmr i{font-style:normal;min-width:30px;padding:4px 5px;border-radius:9px;background:#fff;color:#E8304E;font-weight:900;font-size:13px;text-align:center;font-variant-numeric:tabular-nums}
.amz-r{position:relative;display:flex;gap:10px;overflow-x:auto;padding:0 16px 2px;scrollbar-width:none;scroll-snap-type:x mandatory}.amz-r::-webkit-scrollbar{display:none}
.amz-c{position:relative;flex:0 0 152px;scroll-snap-align:start;background:var(--solid);color:var(--ink);border-radius:var(--r2);padding:12px;text-align:right;display:flex;flex-direction:column;gap:2px;transition:transform .12s}
.amz-c:active{transform:scale(.97)}
.amz-c .pc{position:absolute;top:10px;left:10px;background:#E8304E;color:#fff;font-weight:900;font-size:12px;padding:2px 8px;border-radius:99px}
.amz-c small{font-size:11px;color:var(--mut)}.amz-c b{font-size:14px;font-weight:900;line-height:1.5;margin-top:2px}
.amz-c .vd{font-size:11px;color:var(--mut)}
.amz-c s{font-size:11.5px;color:var(--mut);margin-top:6px}.amz-c .np{font-size:16px;font-weight:900}.amz-c .np small{font-size:10.5px}
.amz-c .stk{height:5px;border-radius:9px;background:var(--line);overflow:hidden;margin-top:6px}.amz-c .stk i{display:block;height:100%;background:linear-gradient(90deg,#E8304E,#FFB020)}
.amz-c .stl{font-size:10.5px;margin-top:2px}

/* service cards */
.sv{position:relative;display:block;width:100%;padding:14px;border-radius:var(--r1);text-align:right;overflow:hidden}
.sv:before{content:"";position:absolute;inset:0 0 auto;height:3px;background:linear-gradient(90deg,var(--sc,var(--c1)),var(--sc2,var(--c2)));opacity:.9}
.sv.live{--sc:var(--ok);--sc2:var(--c2)}.sv.warn{--sc:var(--warn);--sc2:#FF8A3D}.sv.dead{--sc:var(--bad);--sc2:#FF8A3D}
.sv-h{display:flex;align-items:center;gap:10px}
.sv-av{width:40px;height:40px;border-radius:13px;display:grid;place-items:center;font-size:22px;background:var(--card2);flex:none}
.sv-t{min-width:0;flex:1}.sv-t b{display:block;font-size:14.5px;font-weight:900;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-align:right}
.sv-t small{display:block;font-size:11.5px;color:var(--mut);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sv-g{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}
.gg{position:relative;background:var(--card2);border-radius:var(--r2);padding:10px 10px 6px;text-align:center}
.gg .arc{width:100%;max-width:130px;display:block;margin:0 auto}
.gg .ar{transition:stroke-dasharray 1s cubic-bezier(.2,.8,.2,1)}
.gg .gc{position:absolute;inset:auto 0 8px;line-height:1.15}.gg .gc b{display:block;font-size:20px;font-weight:900}.gg .gc small{font-size:10.5px;color:var(--mut)}
.gg.big{padding:14px 12px 8px}.gg.big .arc{max-width:160px}.gg.big .gc b{font-size:28px}.gg.big .gc{bottom:10px}
.sv-f{display:flex;justify-content:space-between;gap:8px;font-size:11.5px;color:var(--mut);margin-top:10px;padding:0 2px}.sv-f b{color:var(--ink)}
.sv-a{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}.sv-a .sx-renew{flex:1 0 84px;color:#fff;background:linear-gradient(115deg,#762bb8,#c34b25);box-shadow:0 3px 14px #9a39df33}.sv-a .sq{flex:0 0 46px}
.svl{display:flex;flex-direction:column;gap:12px}
.rail .sv{flex:0 0 86%;scroll-snap-align:center}
.ph{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.sum{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:12px}
.sum div{background:var(--card);border:1px solid var(--line);border-radius:var(--r3);padding:9px 10px;text-align:center}
.sum b{display:block;font-size:19px;font-weight:900;line-height:1.3}.sum small{font-size:11px;color:var(--mut);display:inline-flex;align-items:center;gap:5px}
.dt{width:7px;height:7px;border-radius:50%;display:inline-block}.dt.live{background:var(--ok)}.dt.warn{background:var(--warn)}.dt.dead{background:var(--bad)}

/* service page */
.hero2{position:relative;padding:16px;border-radius:var(--r1);overflow:hidden}
.hg{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.ub{margin-top:12px;font-size:12px;color:var(--mut)}.ub b{color:var(--ink)}
.info{margin-top:12px;padding:4px 14px;border-radius:var(--r2)}
.ir{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:11px 0;border-bottom:1px solid var(--line);font-size:13px}.ir:last-child{border:0}
.ir span{color:var(--mut)}.ir b{font-weight:800;text-align:left}
.acts6{display:grid;grid-template-columns:repeat(3,1fr);gap:9px;margin-top:12px}
.acts6 button{padding:13px 4px;font-size:11.5px;font-weight:800;display:flex;flex-direction:column;align-items:center;gap:6px;border-radius:var(--r2);transition:transform .12s}
.acts6 button:active{transform:scale(.95)}
.acts6 .ico{width:42px;height:42px;border-radius:13px;font-size:20px;background:var(--card2)}

/* plans with offers */
.plan .tag.amz{background:linear-gradient(120deg,#E8304E,#FF6A3D)}
.ptm{margin-top:6px;font-size:11px;font-weight:800;color:#FF5C7A;font-variant-numeric:tabular-nums}
.pst{font-size:11px;color:var(--warn);font-weight:800;margin-top:2px}

/* invite */
.inv2{position:relative;text-align:center;padding:22px 18px 18px;border-radius:var(--r1);color:#fff;background:var(--grad);overflow:hidden;box-shadow:0 18px 40px -16px var(--glow)}
.inv2:before{content:"";position:absolute;inset:-50% -20% auto auto;width:240px;height:240px;border-radius:50%;background:radial-gradient(circle,rgba(255,255,255,.28),transparent 65%)}
.inv2>*{position:relative}.inv2 .gift{font-size:52px;display:block;line-height:1.2}.inv2 b{display:block;font-size:18px;font-weight:900;margin-top:6px}.inv2 p{font-size:12.5px;opacity:.92;margin:6px 0 14px}
.ivs{display:grid;grid-template-columns:1fr 1fr;gap:8px}.ivs div{background:rgba(255,255,255,.16);border-radius:var(--r3);padding:10px}.ivs b{font-size:20px;margin:0}.ivs small{font-size:11px;opacity:.9}

/* ---------- v75: live backgrounds ---------- */
:root[data-bgfx=blobs] body:before{inset:0;height:auto;filter:blur(46px);opacity:.9;background:radial-gradient(30% 25% at 20% 20%,color-mix(in srgb,var(--c1) 55%,transparent),transparent 70%),radial-gradient(28% 24% at 80% 35%,color-mix(in srgb,var(--c2) 45%,transparent),transparent 70%),radial-gradient(32% 26% at 45% 85%,color-mix(in srgb,var(--c1) 40%,transparent),transparent 70%);background-size:140% 140%;animation:blobs 18s ease-in-out infinite alternate}
@keyframes blobs{0%{background-position:0 0,100% 0,50% 100%}50%{background-position:60% 40%,20% 70%,90% 10%}100%{background-position:100% 100%,0 100%,0 0}}
:root[data-bgfx=nebula] body:before{inset:-50%;height:auto;filter:blur(50px);opacity:.75;background:conic-gradient(from 0deg at 50% 50%,color-mix(in srgb,var(--c1) 45%,transparent),transparent 25%,color-mix(in srgb,var(--c2) 40%,transparent) 50%,transparent 75%,color-mix(in srgb,var(--c1) 45%,transparent));animation:neb 40s linear infinite}
@keyframes neb{to{transform:rotate(360deg)}}
:root[data-bgfx=waves] body:before{inset:0;height:auto;filter:blur(2px);opacity:.5;background:repeating-linear-gradient(115deg,transparent 0 40px,color-mix(in srgb,var(--c1) 22%,transparent) 40px 42px,transparent 42px 90px,color-mix(in srgb,var(--c2) 18%,transparent) 90px 91px);background-size:400% 400%;animation:waves 22s linear infinite;-webkit-mask:linear-gradient(#000,transparent 75%);mask:linear-gradient(#000,transparent 75%)}
@keyframes waves{to{background-position:400% 0}}
:root.light[data-bgfx=nebula] body:before,:root.light[data-bgfx=blobs] body:before{opacity:.45}

/* ---------- v75: light effects ---------- */
@property --ova{syntax:'<angle>';inherits:false;initial-value:0deg}
:root[data-fx~=border] :is(.sv,.tile,.feat,.hero2,.loc,.plan,.pay,.info,.wchip,.gg.big,.inv2,.amz-c){position:relative;isolation:isolate}
:root[data-fx~=border] :is(.sv,.tile,.feat,.hero2,.loc,.plan,.pay,.info,.wchip,.inv2,.amz-c):after{content:"";position:absolute;inset:0;border-radius:inherit;padding:1.5px;pointer-events:none;z-index:2;
  background:conic-gradient(from var(--ova),transparent 0 62%,color-mix(in srgb,var(--c2) 90%,#fff) 74%,var(--c1) 82%,transparent 92%);
  -webkit-mask:linear-gradient(#000 0 0) content-box,linear-gradient(#000 0 0);-webkit-mask-composite:xor;mask-composite:exclude;animation:ova 4.5s linear infinite}
:root[data-fx~=border] .tile:nth-child(2):after,:root[data-fx~=border] .sv:nth-child(2n):after,:root[data-fx~=border] .plan:nth-child(2n):after{animation-delay:-1.5s}
:root[data-fx~=border] .tile:nth-child(3):after,:root[data-fx~=border] .plan:nth-child(3n):after{animation-delay:-3s}
:root[data-fx~=border] .tile:nth-child(4):after{animation-delay:-2.2s}
@keyframes ova{to{--ova:360deg}}
:root[data-fx~=shine] :is(.tile,.plan,.loc,.pay,.quick button,.acts6 button,.sum div):before{content:"";position:absolute;inset:0;border-radius:inherit;pointer-events:none;z-index:1;
  background:linear-gradient(105deg,transparent 35%,rgba(255,255,255,.16) 48%,rgba(255,255,255,.04) 54%,transparent 64%);background-size:250% 100%;background-position:130% 0;animation:shn 5.5s ease-in-out infinite}
:root[data-fx~=shine] :is(.tile,.plan,.loc,.pay,.quick button,.acts6 button,.sum div){position:relative}
:root[data-fx~=shine] :is(.tile:nth-child(2n),.plan:nth-child(2n),.quick button:nth-child(2n),.acts6 button:nth-child(2n)):before{animation-delay:-1.4s}
:root[data-fx~=shine] :is(.tile:nth-child(3),.quick button:nth-child(3n),.acts6 button:nth-child(3n)):before{animation-delay:-2.6s}
@keyframes shn{0%,55%{background-position:130% 0}100%{background-position:-130% 0}}
:root.light[data-fx~=shine] :is(.tile,.plan,.loc,.pay,.quick button,.acts6 button,.sum div):before{background-image:linear-gradient(105deg,transparent 35%,rgba(255,255,255,.75) 48%,transparent 62%)}
:root[data-fx~=neon] .glass{box-shadow:0 0 0 1px color-mix(in srgb,var(--c1) 30%,transparent),0 0 26px -8px var(--glow),inset 0 1px 0 rgba(255,255,255,.06)}
:root[data-fx~=neon] :is(.status,.wallet,.inv2){box-shadow:0 0 40px -6px var(--glow),0 20px 44px -18px var(--glow)}
:root[data-fx~=neon] .tabs{box-shadow:0 0 0 1px color-mix(in srgb,var(--c1) 30%,transparent),0 0 30px -10px var(--glow),0 16px 40px rgba(0,0,0,.35)}
:root[data-fx~=pulse] :is(.b2.pri,.status .acts button.w,.wchip button){animation:brt 2.6s ease-in-out infinite}
:root[data-fx~=pulse] .tabs .buy .dot{animation:brt2 2.6s ease-in-out infinite}
@keyframes brt{50%{box-shadow:0 0 0 4px color-mix(in srgb,var(--c2) 22%,transparent),0 10px 26px -6px var(--glow)}}
@keyframes brt2{50%{box-shadow:0 0 0 7px color-mix(in srgb,var(--c2) 20%,transparent),0 10px 30px var(--glow)}}
:root[data-fx~=float] body:after{content:"";position:fixed;inset:0;pointer-events:none;z-index:-1;opacity:.7;
  background-image:radial-gradient(2px 2px at 10% 20%,color-mix(in srgb,var(--c2) 85%,#fff),transparent),radial-gradient(1.6px 1.6px at 70% 30%,#fff,transparent),radial-gradient(2.4px 2.4px at 40% 70%,color-mix(in srgb,var(--c1) 80%,#fff),transparent),radial-gradient(1.4px 1.4px at 85% 80%,#fff,transparent),radial-gradient(2px 2px at 25% 90%,color-mix(in srgb,var(--c2) 80%,#fff),transparent);
  background-size:260px 320px;animation:flt 26s linear infinite}
@keyframes flt{to{background-position:0 -640px}}
:root.light[data-fx~=float] body:after{opacity:.35}
:root[data-fx~=glint] :is(.h1,.hi2 b,.tile b,.gg .gc b,.status .big b,.wallet .amt,.tot b){background:linear-gradient(100deg,currentColor 40%,color-mix(in srgb,var(--c2) 70%,#fff) 50%,currentColor 60%);background-size:300% 100%;-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;animation:gln 6s ease-in-out infinite}
@keyframes gln{0%,60%{background-position:100% 0}100%{background-position:-100% 0}}
@media (prefers-reduced-motion:reduce){*,*:before,*:after{animation:none!important;transition:none!important}}
</style>
<style>
@font-face{font-family:Orbit;src:url(../assets/smile/space.ttf)}
@font-face{font-family:VazSmile;src:url(../assets/smile/smile.woff2)}
<?php if($MINI_UI['theme']==='smile' && $MINI_UI['mode']!=='light'): ?>
body,body button,body input,body .num{font-family:Orbit,VazSmile,sans-serif!important}
body{background:radial-gradient(ellipse at 95% 0%,#44157b,transparent 58%),radial-gradient(ellipse at 0% 85%,#572411,transparent 45%),#0c0819!important;background-attachment:fixed!important;color:#fff}
body .glass{background:linear-gradient(125deg,#25193df7,#140d22ed);border:1px solid #af79ff45;color:#fff}
body .plan.on{border-color:#ff922b;box-shadow:0 0 18px #ff832630}
<?php endif; ?>
.sm-brand,.sm-icons{display:flex;align-items:center;justify-content:center;gap:7px;flex-wrap:wrap;text-shadow:0 2px 9px #954fff}
.sm-brand{padding:16px;font-size:21px;font-weight:700;direction:ltr}
.sm-brand img{border-radius:14px;box-shadow:0 0 22px #8735ff88;animation:smFloat 4s ease-in-out infinite}
.sm-icons{font-size:11px;width:100%;margin:7px 0;direction:ltr}
.sm-icons span{display:inline-flex;align-items:center;gap:4px;background:#ffffff10;border-radius:12px;padding:4px 7px}
.sm-icons img{object-fit:contain;border-radius:4px}
body .plan:has(.sm-icons){flex-wrap:wrap;height:auto}
@keyframes smFloat{50%{transform:translateY(-4px)}}
@media(prefers-reduced-motion:reduce){.sm-brand img{animation:none}}
body,body button,body input,body .num{font-family:VazSmile,Orbit,sans-serif!important;font-variant-numeric:tabular-nums}
body :is(h1,h2,.amt,.gc b,.sm-brand,.sv b){text-shadow:0 1px 2px #10071c55}
body .gg,body .gg.big{container-type:inline-size;padding:9px 5px 8px;display:grid;align-content:center;justify-items:center}
body .gg .gc,body .gg.big .gc{position:static;display:grid;justify-items:center;gap:4px;line-height:1.35;margin-top:3px}
body .gg .gc b,body .gg.big .gc b{font-size:clamp(15px,17cqi,23px);direction:ltr;white-space:nowrap;line-height:1.4}
body .gg .arc{max-width:95px}
body .wallet{isolation:isolate;background:radial-gradient(ellipse at 2% 110%,#ff8324,transparent 52%),repeating-radial-gradient(circle at 110% -10%,transparent 0 10px,#ffffff12 11px 12px),linear-gradient(130deg,#381066,#773ada 63%,#361e68);color:white;box-shadow:0 12px 30px #673acd38,inset 0 1px #fff5;border:1px solid #ffc09566}
body .wallet .wl{width:48px;height:48px;border-radius:16px;box-shadow:0 4px 16px #25074855}
.sxnum{display:block;color:white;background:transparent;margin:27px auto 16px;font-weight:800;font-size:clamp(15px,4.7vw,22px)}
@media(prefers-reduced-motion:no-preference){body .sm-brand{animation:sxPulse 3s ease-in-out infinite alternate}@keyframes sxPulse{to{box-shadow:0 0 18px #ff832944,inset 0 0 28px #9537ff55}}}
body .sm-brand{border-radius:18px;background:linear-gradient(105deg,#822be040,#ff81251f);box-shadow:inset 0 0 22px #9128ed36,0 6px 20px #fe89201c}

.sx-list{display:grid;grid-template-columns:minmax(0,1fr);gap:13px}
.sx-group{display:grid;width:100%;grid-template-columns:52px minmax(0,1fr) max-content;gap:14px;align-items:center;text-align:start;padding:17px;border-radius:20px;line-height:1.55}
.sx-mark{display:grid;place-items:center;width:52px;height:52px;background:#fff;border-radius:16px;box-shadow:0 4px 20px #893af035;color:#7731ca}
.sx-mark img{width:37px;height:37px;object-fit:contain}
.sx-info,.sx-price{display:grid;gap:3px;overflow-wrap:anywhere;white-space:normal}
.sx-info b{font-size:16px;line-height:1.6}.sx-info small,.sx-price{font-size:12px;color:var(--mut)}
.sx-price{text-align:end}.sx-price b{font-size:16px;color:var(--ink);font-variant-numeric:tabular-nums}
.sx-group:disabled{opacity:.55}.sx-group:active{border-color:#ff8c35}
body .plans{grid-template-columns:repeat(auto-fit,minmax(min(100%,165px),1fr))}
body .plans .plan{min-width:0;height:auto;padding-top:36px;gap:5px;overflow-wrap:anywhere;white-space:normal}
body .sm-icons b{width:100%;display:block;text-align:center;line-height:1.7;overflow-wrap:anywhere}
body .h1{overflow-wrap:anywhere;line-height:1.6}
@media(max-width:390px){.sx-group{grid-template-columns:52px minmax(0,1fr);padding:14px;gap:10px}.sx-price{grid-column:2;display:flex;align-items:center;gap:6px;flex-wrap:wrap}}
</style>
<script>
function sxIcons(items){
 const list=items&&items.length?items:[['VPN','']];
 return '<span class="sx-stack" dir="ltr" data-count="'+Math.min(list.length,3)+'">'+list.map(([name,file])=>{
   const tag=name==='V2Ray'?'V2':name.slice(0,2).toUpperCase();
   if(file==='v2.png')return '<strong class="sx-v2" aria-label="V2Ray"></strong>';
   return file?'<img alt="'+name+'" src="../assets/smile/'+file+'">':'<strong aria-label="'+name+'">'+tag+'</strong>';
 }).join('')+'</span>';
}
function smileBadges(p){
 const icons={'wg-c':['WireGuard','wg.png'],awg:['Amnezia','awg.png'],openvpn:['OpenVPN','ov.ico'],openconnect:['Cisco','cisco.svg'],l2tp:['L2TP','l2tp.svg']};
 const title=document.createElement('b');title.textContent=[p.title,p.location].filter(Boolean).join(' · ');
 const labels=[...new Set((p.smile||[]).filter(Boolean).map(k=>['vmess','vless','trojan','shadowsocks'].includes(k)?'v2ray':k))];
 if(!labels.length)return '';
 icons.v2ray=['V2Ray','v2.png'];
 return '<div class="sm-icons">'+title.outerHTML+labels.map(k=>{
 const badge=document.createElement('span');badge.textContent=k.toUpperCase();
 if(k==='v2ray'){badge.innerHTML=sxIcons([icons.v2ray])+'V2Ray'}else if(Object.hasOwn(icons,k)){const [name,file]=icons[k];badge.textContent=name;const img=new Image(20,20);img.src='../assets/smile/'+file;img.alt='';badge.prepend(img)}
 return badge.outerHTML}).join('')+'</div>';
}
</script>
<style>
body .num,body .sxnum,body .wallet .row2,body .gc b,body .sx-price b,body .d,body .sm-trial b{
 font-family:SmileDot,VazSmile,sans-serif!important;font-variant-numeric:proportional-nums;
 font-feature-settings:"pnum" 1,"tnum" 0;letter-spacing:-.025em!important;word-spacing:normal;
 text-shadow:0 1px 1px #11092335,0 2px 6px #16082424}
body .num{unicode-bidi:isolate}
.sm-trial{display:flex;align-items:center;text-align:start;gap:12px;width:100%;margin:12px 0;padding:16px;border:1px solid color-mix(in srgb,var(--c1) 54%,transparent);background:linear-gradient(115deg,color-mix(in srgb,var(--c1) 21%,transparent),color-mix(in srgb,var(--c2) 12%,transparent));border-radius:20px}
.sm-trial small{display:block;line-height:1.9;margin-top:3px}.sm-trial img{width:36px;height:36px;object-fit:contain}
.haft{display:block;width:min(78%,285px);margin:-4px auto 4px;filter:drop-shadow(0 3px 8px #2eca9366)}
body[data-holiday=christmas] .sm-brand{margin-top:19px;background:linear-gradient(140deg,#194e83,#12304c);color:white;box-shadow:inset 0 3px 0 #dafaff,0 0 18px #98dcff44}
body[data-holiday] .sm-brand img{border-radius:50%;animation:none}
body[data-holiday=christmas] .sm-brand:after{content:"";position:absolute;left:4px;top:-20px;width:55px;height:39px;background:center/contain no-repeat url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 60 43'%3E%3Cpath fill='%23ec2746' d='M9 34Q14 -13 45 9L55 24 40 17 48 32Z'/%3E%3Cpath fill='%23b70f33' d='M42 13L36 27 48 31Z'/%3E%3Cpath stroke='white' stroke-width='11' stroke-linecap='round' d='M8 36Q29 27 47 33'/%3E%3Ccircle cx='53' cy='24' r='7' fill='white'/%3E%3C/svg%3E");transform:rotate(-12deg);pointer-events:none}
@media(max-width:370px){body[data-holiday=christmas] .sm-brand:after{width:44px;top:-16px}}
.snowfield{position:fixed;inset:0;pointer-events:none;overflow:hidden;z-index:4}
.snowfield i{position:absolute;top:-24px;color:#effaff;text-shadow:0 0 6px #9dd9ff;opacity:.68;font-style:normal;animation:sxSnow linear infinite}
@keyframes sxSnow{0%{transform:translate(-12px,0)}50%{transform:translate(15px,53vh)}100%{transform:translate(-8px,calc(100vh + 40px))}}
@media(prefers-reduced-motion:reduce){.snowfield{display:none}}
:root{
 --sx-top:calc(max(env(safe-area-inset-top,0px),var(--sx-system-top,0px)) + var(--sx-content-top,0px));
 --sx-bottom:calc(max(env(safe-area-inset-bottom,0px),var(--sx-system-bottom,0px)) + var(--sx-content-bottom,0px));
 --sx-left:calc(max(env(safe-area-inset-left,0px),var(--sx-system-left,0px)) + var(--sx-content-left,0px));
 --sx-right:calc(max(env(safe-area-inset-right,0px),var(--sx-system-right,0px)) + var(--sx-content-right,0px));
 scroll-padding-top:calc(12px + var(--sx-top));scroll-padding-bottom:calc(110px + var(--sx-bottom))
}
body{min-height:100vh;min-height:100dvh;min-height:var(--sx-height,100dvh);
 padding:calc(12px + var(--sx-top)) calc(16px + var(--sx-right)) calc(124px + var(--sx-bottom)) calc(16px + var(--sx-left))}
body .tabs,body .main{left:calc(14px + var(--sx-left));right:calc(14px + var(--sx-right));bottom:calc(14px + var(--sx-bottom))}
body .toast{bottom:calc(120px + var(--sx-bottom))}
body .pvbar{top:var(--sx-top)}
#sx-top-shade{position:fixed;inset:0 0 auto;height:var(--sx-top);background:var(--bg);z-index:21;pointer-events:none}
@media(max-height:460px) and (orientation:landscape){
 body .tabs{padding:2px 6px}body .tabs button{flex-direction:row;justify-content:center;gap:6px}
 body .tabs .buy .dot{width:32px;height:32px;margin:0;border-radius:11px;border-width:2px}
 body .main{padding:10px 16px}
}
.sm-season{position:relative;display:flex;justify-content:center;align-items:center;gap:9px;padding:7px 0 11px;font-size:13px;font-weight:700;overflow:hidden}
.sm-season i{font-style:normal;color:var(--c2);filter:drop-shadow(0 1px 5px var(--c1))}
.sm-season:before,.sm-season:after{content:'';width:22%;height:1px;background:linear-gradient(90deg,transparent,var(--c2))}
.sm-season:after{transform:rotate(180deg)}
@media(prefers-reduced-motion:no-preference){.sm-season i{animation:bloom 3s ease-in-out infinite alternate}.sm-season i:last-child{animation-delay:-2s}@keyframes bloom{to{transform:translateY(3px) rotate(16deg) scale(1.17)}}}
body.season .wallet{background:radial-gradient(ellipse at 2% 110%,var(--c2),transparent 55%),repeating-radial-gradient(circle at 110% -10%,transparent 0 10px,#ffffff14 11px 12px),linear-gradient(130deg,var(--bgd),color-mix(in srgb,var(--c1) 60%,var(--bgd)),var(--bgd))}
body.season .sm-brand{background:linear-gradient(125deg,color-mix(in srgb,var(--c1) 32%,transparent),color-mix(in srgb,var(--c2) 18%,transparent));animation:none;box-shadow:inset 0 1px 0 #ffffff21}
</style>
<style>
body .sx-mark,body .sv-av{background:none;box-shadow:none;width:48px;height:auto;min-height:44px}
body .sx-stack{display:flex;justify-content:center;align-items:center;gap:3px;flex-wrap:wrap;width:48px;flex:none}
body .sx-stack>*{display:grid;place-items:center;box-sizing:border-box;width:40px;height:40px;object-fit:contain;background:white;padding:3px;border-radius:12px;box-shadow:0 2px 6px #0d041d45}
body .sx-stack strong{font:900 23px/1 Arial,sans-serif;letter-spacing:-1.6px;color:white;background:linear-gradient(145deg,#359fff,#3534db);padding:0 1px 0 0}
body .sx-stack:not([data-count="1"])>*{width:22px;height:22px;padding:1px;border-radius:7px;font-size:13px;letter-spacing:-.7px}
body .sm-icons .sx-stack{padding:0;width:21px;background:none}
body .sm-icons .sx-stack>*{width:20px;height:20px;border-radius:6px;font-size:12px;letter-spacing:-.5px}
body .sv-h{gap:9px;align-items:center;flex-wrap:wrap}
body .sv-t{flex:1 1 112px;min-width:0}
body .sv-t b,body .sv-t small{white-space:normal;overflow-wrap:anywhere;line-height:1.55;text-align:right}
body .sv-t b{font:700 14px/1.5 Orbit,VazSmile,sans-serif;unicode-bidi:isolate}
body .sv-t small{font-size:12px;margin-top:3px}
body .gg .gc,body .gg.big .gc{margin-top:-6px;gap:2px}
body .gg .gc b,body .gg.big .gc b{font-weight:750;color:var(--ink);text-shadow:0 1px 2px #19092640;letter-spacing:-.035em!important}
</style>
<style>
body .sx-stack strong.sx-v2{background:#000 url(../assets/smile/v2mark.png) 47% 50%/176% auto no-repeat}
body .sm-brand>span{min-width:0;overflow-wrap:anywhere;flex:1}
.sm-brand .trial-entry{display:inline-flex;align-items:center;gap:4px;min-height:44px;padding:5px 11px;color:white;font:inherit;font-size:13px;border-radius:16px;background:linear-gradient(120deg,#6524bc,#a13ec9 55%,#db6026);border:1px solid #ffc08680;box-shadow:0 3px 14px #9132ed55;cursor:pointer}
.sm-brand .trial-entry:active{transform:scale(.96)}
@media(max-width:370px){body .sm-brand{font-size:16px}body .sm-brand img{width:32px;height:32px}.sm-brand .trial-entry{padding:4px 7px;font-size:12px}}
body .sm-brand{padding:9px 10px;margin:0 auto 17px;position:relative;top:-3px}
body .gg .gc,body .gg.big .gc{margin-top:-11px;gap:0}
body .tabs button{min-width:0;font-size:clamp(9px,2.7vw,12px);padding-inline:1px}
.sx-details{padding:16px;border-radius:var(--r1);margin:14px 0;overflow-wrap:anywhere;min-width:0}
.sx-details h3{margin:12px 0 6px;font-size:16px}
.sx-details .sx-field{padding:10px 0;border-top:1px solid #aa91d332}
.sx-field>div{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
.sx-field small{flex:1;color:var(--mut)}
.sx-details .b2{flex:none;padding:7px 12px;min-height:36px;font-size:13px}
.sx-details input,.sx-details textarea{display:block;direction:ltr;width:100%;margin-top:7px;box-sizing:border-box;font:14px/1.7 monospace;background:#25194333;border:1px solid #bca3ef44;border-radius:12px;color:inherit;padding:10px;resize:vertical}
.sx-usage{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}
.sx-usage div{background:#a787fc16;padding:10px;border-radius:12px;text-align:center}
.sx-usage small,.sx-usage b{display:block}
.plan .d{line-height:1.9;white-space:normal;height:auto}
</style></head>
<?php $season=['christmas'=>['❄','کریسمس مبارک','🎄'],'nowruz'=>['🌷','نوروزتان پیروز','🌱'],'valentine'=>['♥','ولنتاین مبارک','💌']][$MINI_UI['theme']]??null; ?>
<body data-holiday="<?= htmlspecialchars($MINI_UI['theme']) ?>" class="<?= $season?'season':'' ?>">
<div id="sx-top-shade" aria-hidden="true"></div>
<?php if($season): ?><div class="sm-season"><i><?= $season[0] ?></i><?= $season[1] ?><i><?= $season[2] ?></i></div><?php endif ?>
<?php if($MINI_UI['theme']==='christmas'): ?>
<div class="snowfield" aria-hidden="true"><?php for($n=0;$n<40;$n++): ?><i style="left:<?=($n*37)%101?>%;animation-duration:<?=7+$n%11?>s;animation-delay:-<?=($n*7)%19?>s;font-size:<?=8+$n%9?>px"><?= $n%5?'•':'❄' ?></i><?php endfor ?></div>
<?php elseif($MINI_UI['theme']==='nowruz'): ?>
<svg class="haft" role="img" aria-label="هفت سین نوروز، سیب، سنجد، سیر، سبزه، سرکه، سمنو و سماق" viewBox="0 0 300 78">
<defs><linearGradient id="tray"><stop stop-color="#118985"/><stop offset=".5" stop-color="#5aedd0"/><stop offset="1" stop-color="#12818a"/></linearGradient>
<g id="bowl"><path d="M-17 0Q-15 17 0 16T17 0Z" fill="url(#tray)" stroke="#ffd895"/><path d="M-11 6Q0 15 11 6" fill="none" stroke="#fff9cd" stroke-dasharray="2 2" stroke-width="2"/></g></defs>
<ellipse cx="150" cy="68" rx="146" ry="8" fill="#08897c" stroke="#ffc370"/>
<ellipse cx="150" cy="28" rx="24" ry="26" fill="#a3e6ee" stroke="#f9cb75" stroke-width="4"/><path d="M135 27l16-18m-15 29 23-26" stroke="#fff9" stroke-width="4"/>
<?php foreach([105,195] as $x): ?><g transform="translate(<?=$x?> 24)"><rect width="8" height="28" x="-4" fill="#fff3cd"/><path d="M0 -16Q-11 0 0 0Q9 0 0 -16" fill="#ffb641"/></g><?php endforeach ?>
<g transform="translate(27 50)"><path d="M0 0C-22 0-17-25-1-19C17-26 20 0 0 0" fill="#ff405a"/><path d="M0-19q-13-1-10-10Q1-29 0-19" fill="#91eb70"/><use href="#bowl"/></g>
<g transform="translate(68 51)" fill="#b54826"><circle cy="-12" r="7"/><circle cx="-8" cy="-5" r="7"/><circle cx="7" cy="-5" r="7"/><use href="#bowl"/></g>
<g transform="translate(109 53)"><path d="M0-25C-1-12-19-13-10 0H10C18-14 3-10 0-25" fill="#fff4dd"/><use href="#bowl"/></g>
<g transform="translate(150 56)"><path d="M-15 0l-7-28 11 10-3-17 11 16 3-21 6 22 9-16-2 18 10-11-8 27" fill="#68d744"/><path d="M-17-7h34" stroke="#ff4f63" stroke-width="5"/><use href="#bowl"/></g>
<g transform="translate(191 54)"><path d="M-6-29H6V-18Q19-12 11 0H-11Q-19-12-6-18Z" fill="#cb7236" stroke="#ffefc2" stroke-width="2"/><use href="#bowl"/></g>
<g transform="translate(232 51)"><ellipse cy="-2" rx="16" ry="5" fill="#934420"/><use href="#bowl"/></g>
<g transform="translate(273 50)"><path d="M-16 0Q0-25 16 0" fill="#df3857"/><use href="#bowl"/></g></svg>
<?php endif ?>
<div class="sm-brand"><img width="44" height="44" src="<?= '../assets/smile/smilexray.png' ?>" alt=""><span><?= htmlspecialchars($UIname ?: 'SmileXray') ?></span>
<button class="trial-entry" data-tab="trial" dir="rtl"><svg aria-hidden="true" width="27" height="27" viewBox="0 0 32 32" fill="none" stroke="white" stroke-width="1.8" stroke-linejoin="round"><path d="M4 13h24v6H4zM6 19v9h20v-9M16 13v15M16 13C3 13 6 1 12 7zM16 13c13 0 10-12 4-6z"/><path fill="#ffe27a" stroke="none" d="M27 1l1.5 4L32 6.5 28.5 8 27 12l-1.5-4L22 6.5 25.5 5z"/><path d="M10 21q6 6 12 0" stroke-linecap="round"/></svg>تست رایگان</button></div>
<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs><linearGradient id="gr" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="var(--c1)" style="stop-color:var(--c1)"/><stop offset="1" style="stop-color:var(--c2)"/></linearGradient>
<linearGradient id="gOk" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3BE38A"/><stop offset="1" stop-color="#2FE0D0"/></linearGradient>
<linearGradient id="gWarn" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFB547"/><stop offset="1" stop-color="#FF8A3D"/></linearGradient>
<linearGradient id="gBad" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF5C7A"/><stop offset="1" stop-color="#FF8A3D"/></linearGradient></defs></svg>
<div id="splash"><div><div class="orb"><i></i><i></i><i></i><b><?= $MINI_UI['logo'] ? '<img src="miniapp.php?img=' . rawurlencode($MINI_UI['logo']) . '" alt="">' : '<svg viewBox="0 0 24 24" width="36" height="36" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 6v6c0 4.5 3.4 8.2 8 9 4.6-.8 8-4.5 8-9V6l-8-3z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>' ?></b></div>
<p id="sp"><?= htmlspecialchars($UIname ?: 'در حال اتصال') ?><small><?= htmlspecialchars($MINI_UI['tagline'] ?: 'چند لحظه صبر کن…') ?></small></p></div></div>
<div id="v"></div>
<div id="nav"></div>
<canvas id="confetti"></canvas>
<div class="toast" id="toast" role="status"></div>
<script>
(function(){
var tg=window.Telegram&&Telegram.WebApp, Q=new URLSearchParams(location.search), PV=Q.get('preview')||'';
var MODE=document.documentElement.dataset.mode||'auto';
function theme(){var light=MODE==='light'||(MODE==='auto'&&tg&&tg.colorScheme==='light');document.documentElement.classList.toggle('light',!!light);
  try{var c=getComputedStyle(document.documentElement).getPropertyValue('--bg').trim();if(/^#/.test(c)){tg.setHeaderColor&&tg.setHeaderColor(c);tg.setBackgroundColor&&tg.setBackgroundColor(c);tg.setBottomBarColor&&tg.setBottomBarColor(c);}}catch(e){}}
function sxViewport(app){
 const root=document.documentElement;
 const invoke=(method,...args)=>{try{return app[method]?.(...args)}catch(e){return undefined}};
 const supported=v=>!app.isVersionAtLeast||invoke('isVersionAtLeast',v);
 function sync(){
  const system=app.safeAreaInset||{},content=app.contentSafeAreaInset||{};
  for(const side of ['top','bottom','left','right']){
   const px=n=>Math.max(0,Number(n)||0)+'px';
   root.style.setProperty('--sx-system-'+side,px(system[side]));
   root.style.setProperty('--sx-content-'+side,px(content[side]??(side==='top'&&app.isFullscreen?48:0)));
  }
  if(app.viewportHeight>0)root.style.setProperty('--sx-height',app.viewportHeight+'px');
  else root.style.removeProperty('--sx-height');
 }
 const fallback=()=>{invoke('expand');sync()};
 for(const event of ['viewportChanged','safeAreaChanged','contentSafeAreaChanged','fullscreenChanged','activated'])invoke('onEvent',event,sync);
 invoke('onEvent','fullscreenFailed',e=>{if(e?.error==='ALREADY_FULLSCREEN')sync();else fallback()});
 invoke('onEvent','themeChanged',theme);
 window.addEventListener('resize',sync);
 window.addEventListener('orientationchange',sync);
 invoke('ready');
 const mobile=/^(android|android_x|ios)$/.test(app.platform);
 if(mobile&&supported('7.7'))invoke('disableVerticalSwipes');
 if(!app.isFullscreen)invoke('expand');
 if(mobile&&!PV&&!app.isFullscreen&&supported('8.0')&&typeof app.requestFullscreen==='function'){
  try{app.requestFullscreen()}catch(e){fallback()}
 }
 sync();
}
if(tg)sxViewport(tg);
theme();
var $=function(s){return document.querySelector(s);};
var fa=function(n){return String(n).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d];});};
var money=function(n){return fa(Math.round(Number(n)||0).toLocaleString('en-US')).replace(/,/g,'٬');};
var esc=function(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});};
var gb=function(b){var g=b/1073741824;return g>=100?fa(Math.round(g)):fa(String(Math.round(g*(g<1?1000:10))/(g<1?1000:10)));};
var hap=function(k){try{if(!tg||!tg.HapticFeedback)return;if(k==='sel')tg.HapticFeedback.selectionChanged();else if(k)tg.HapticFeedback.notificationOccurred(k);else tg.HapticFeedback.impactOccurred('medium');}catch(e){}};
function toast(t){var e=$('#toast');e.textContent=t;e.classList.add('on');clearTimeout(toast.t);toast.t=setTimeout(function(){e.classList.remove('on');},2400);}
var I={home:'<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',svc:'<path d="M12 3 4 6v6c0 4.5 3.4 8.2 8 9 4.6-.8 8-4.5 8-9V6l-8-3z"/>',buy:'<path d="M12 5v14M5 12h14"/>',
 wal:'<path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H18a1 1 0 0 1 1 1v2"/><path d="M3 7.5V18a2 2 0 0 0 2 2h14a1 1 0 0 0 1-1v-9a1 1 0 0 0-1-1H5.5A2.5 2.5 0 0 1 3 7.5z"/><circle cx="16" cy="14.5" r="1.2"/>',sup:'<path d="M21 12a8.5 8.5 0 0 1-12.4 7.5L3 21l1.5-5.6A8.5 8.5 0 1 1 21 12z"/><path d="M8.5 11h.01M12 11h.01M15.5 11h.01"/>',
 back:'<path d="m9 6 6 6-6 6"/>',go:'<path d="m15 6-6 6 6 6"/>',x:'<path d="M6 6l12 12M18 6 6 18"/>',ref:'<path d="M20 11a8 8 0 0 0-14.6-4.5L4 8M4 4v4h4M4 13a8 8 0 0 0 14.6 4.5L20 16M20 20v-4h-4"/>',
 copy:'<rect x="8" y="8" width="12" height="12" rx="2.5"/><path d="M16 8V5.5A1.5 1.5 0 0 0 14.5 4h-9A1.5 1.5 0 0 0 4 5.5v9A1.5 1.5 0 0 0 5.5 16H8"/>',qr:'<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/>',
 lock:'<rect x="5" y="11" width="14" height="10" rx="2.5"/><path d="M8 11V8a4 4 0 1 1 8 0v3"/>',srch:'<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',bolt:'<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',info:'<circle cx="12" cy="12" r="9"/><path d="M12 8h.01M11 12h1v5h1"/>'};
var ic=function(k,s,w){return '<svg viewBox="0 0 24 24" width="'+(s||22)+'" height="'+(s||22)+'" fill="none" stroke="currentColor" stroke-width="'+(w||1.9)+'" stroke-linecap="round" stroke-linejoin="round">'+I[k]+'</svg>';};

/* ---------- api + settings ---------- */
var D=null,U={icons:{},show:{},banners:[],faq:[]},CAT=null,tab='home',stack=[];
function IC(k,fb){var x=U.icons[k];if(x&&x.img)return '<img src="'+esc(x.img)+'" alt="">';return esc((x&&x.e)||fb||'');}
function S(k){return !U.show||U.show[k]!==0;}
function T(k,d){var v=U.texts&&U.texts[k];return esc(v||d);}   // v76: texts set in the web panel
function api(a,p){var fd=new FormData();fd.append('initData',tg?tg.initData:'');fd.append('a',a);if(PV)fd.append('preview',PV);Object.keys(p||{}).forEach(function(k){fd.append(k,p[k]);});
  return fetch('miniapp.php?api=1',{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){if(d&&d.join){document.body.innerHTML='<main dir="rtl" style="padding:40px 20px;text-align:center"><h2>عضویت در کانال SmileXray</h2><p>برای ادامه عضو کانال شوید و دوباره بررسی کنید.</p><a class="main" target="_blank" rel="noopener" href="'+esc(d.join)+'">عضویت در کانال</a><button class="main" onclick="location.reload()">بررسی عضویت</button></main>';return new Promise(function(){});}if(d&&d.error)throw d;return d;});}
function fail(e){hap('error');toast((e&&e.error)||'اتصال برقرار نشد؛ دوباره امتحان کن.');document.querySelectorAll('.busy').forEach(function(x){x.classList.remove('busy');});}
function load(){return api('home').then(function(d){D=d;U=d.ui||U;return d;});}
function cat(){return CAT?Promise.resolve(CAT):api('catalog').then(function(c){CAT=c;return c;});}
function openBot(){var u='https://t.me/'+D.bot;if(tg&&tg.openTelegramLink)tg.openTelegramLink(u);else location.href=u;}
function closeToBot(){if(tg&&tg.close)setTimeout(function(){tg.close();},400);else openBot();}
function openUrl(u){if(/^https:\/\/t\.me\//.test(u)&&tg&&tg.openTelegramLink)tg.openTelegramLink(u);else if(tg&&tg.openLink)tg.openLink(u);else window.open(u);}
function brand(){return /^(smile\s?vpn|overal{1,2})$/i.test(U.name||'')?'SmileXray':U.name||'SmileXray';}

/* ---------- navigation ---------- */
function show(fn){stack.push(fn);paint();}
function back(){stack.pop();if(!stack.length)stack=[V[tab]];paint();}
function home(t){tab=t||tab;stack=[V[tab]];paint();}
function paint(keep){var fn=stack[stack.length-1],v=$('#v'),y=window.scrollY;stopBanner();v.innerHTML=(D&&D.preview?'<div class="pvbar">پیش‌نمایش · اطلاعات نمونه</div>':'')+fn();if(!keep){v.classList.remove('enter');void v.offsetWidth;v.classList.add('enter');}
  $('#nav').innerHTML=stack.length>1?'':tabs();bind();window.scrollTo(0,keep?y:0);
  if(tg&&tg.BackButton){if(stack.length>1)tg.BackButton.show();else tg.BackButton.hide();}}
function repaint(){paint(true);}
if(tg&&tg.BackButton)tg.BackButton.onClick(function(){hap('sel');back();});
function tabs(){return '<nav class="tabs">'+[['home',T('tab_home','خانه')],['svc',T('tab_svc','سرویس‌ها')],['buy',T('tab_buy','خرید')],['wal',T('tab_wal','کیف پول')],['sup',T('tab_sup','پشتیبانی')]].map(function(t){
  return t[0]==='buy'?'<button class="buy'+(tab==='buy'?' on':'')+'" data-tab="buy" aria-label="خرید"><span class="dot">'+ic('buy',26,2.4)+'</span>'+T('tab_buy','خرید')+'</button>'
  :'<button class="'+(tab===t[0]?'on':'')+'" data-tab="'+t[0]+'">'+ic(t[0])+t[1]+'</button>';}).join('')+'</nav>';}

/* ---------- service helpers ---------- */
function svcState(o){var days=Math.floor(o.left/86400), volLeft=o.vol>0&&o.used!=null?Math.max(0,o.vol-o.used):null;
  var st=!o.on||(o.expire&&o.left<=0)?'dead':o.grant?'live':(o.expire&&o.left<=o.total*.1)||(o.vol>0&&volLeft!=null&&volLeft<=o.vol*.1)?'warn':'live';
  return {days:days,volLeft:volLeft,st:st,tf:o.expire?Math.max(0,Math.min(1,o.left/o.total)):1,vf:volLeft!=null?Math.max(0,Math.min(1,volLeft/o.vol)):1};}
var GR={live:'url(#gOk)',warn:'url(#gWarn)',dead:'url(#gBad)'},STL={live:'فعال و متصل',warn:'رو به اتمام',dead:'تمام شده'};
function ring(t,v,st){var c=2*Math.PI*50,c2=2*Math.PI*37;
  return '<svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="50" fill="none" stroke="var(--line)" stroke-width="8"/><circle class="ar" cx="60" cy="60" r="50" fill="none" stroke="'+GR[st]+'" stroke-width="8" stroke-linecap="round" stroke-dasharray="'+(c*t)+' '+c+'"/>'
  +'<circle cx="60" cy="60" r="37" fill="none" stroke="var(--line)" stroke-width="5"/><circle class="ar" cx="60" cy="60" r="37" fill="none" stroke="url(#gr)" stroke-width="5" stroke-linecap="round" stroke-dasharray="'+(c2*v)+' '+c2+'"/></svg>';}
function center(o,s){if(!o.expire)return '<b>∞</b><br><small>بدون محدودیت</small>';
  if(o.left>0&&o.left<3600)return [fa(Math.ceil(o.left/60)),'دقیقه مانده'];if(o.left>0&&s.days<1)return '<b class="num">'+fa(Math.max(1,Math.ceil(o.left/3600)))+'</b><br><small>ساعت مانده</small>';
  return '<b class="num">'+fa(Math.max(0,s.days))+'</b><br><small>روز مانده</small>';}
/* v75: semicircle gauge (days / volume), used by the service cards and the service page */
function arc(f,st,cls){f=Math.max(0,Math.min(1,f));
  return '<svg class="arc '+(cls||'')+'" viewBox="0 0 120 68" aria-hidden="true"><path d="M10 62a50 50 0 0 1 100 0" fill="none" stroke="var(--line)" stroke-width="9" stroke-linecap="round"/>'
  +(f>.004?'<path class="ar" d="M10 62a50 50 0 0 1 100 0" fill="none" stroke="'+(GR[st]||'url(#gr)')+'" stroke-width="9" stroke-linecap="round" pathLength="100" stroke-dasharray="'+(f*100).toFixed(1)+' 101"/>':'')+'</svg>';}
function gDays(o,s){if(!o.expire)return ['∞','بدون محدودیت زمان'];if(o.left>0&&o.left<3600)return [fa(Math.ceil(o.left/60)),'دقیقه مانده'];if(o.left>0&&s.days<1)return [fa(Math.max(1,Math.ceil(o.left/3600))),'ساعت مانده'];return [fa(Math.max(0,s.days)),'روز مانده'];}
function gVol(o,s){if(s.volLeft!=null)return [gb(s.volLeft),'گیگ مانده'];if(o.vol>0)return [gb(o.vol),'گیگ حجم'];return ['∞','حجم نامحدود'];}
function fdate(ts){return new Date(ts*1000).toLocaleDateString('fa-IR',{day:'numeric',month:'long'});}
function card(o){var s=svcState(o),gd=gDays(o,s),gv=gVol(o,s);
  return '<div class="sv glass '+s.st+'" data-svc="'+o.id+'" role="button">'
  +'<div class="sv-h"><span class="sv-av">'+sxIcons(o.icons)+'</span><div class="sv-t"><b class="ltr">'+esc(o.remark)+'</b><small>'+esc([o.server,o.plan].filter(Boolean).join(' · '))+'</small></div>'
  +'<span class="pill '+s.st+'"><i></i>'+(o.test&&s.st!=='dead'?'تست':(o.grant?'فعال':STL[s.st]))+'</span></div>'
  +'<div class="sv-g"><div class="gg">'+arc(s.tf,s.st)+'<div class="gc"><b class="num">'+gd[0]+'</b><small>'+gd[1]+'</small></div></div>'
  +'<div class="gg">'+arc(s.vf,s.volLeft!=null&&s.vf<.1?'warn':'vol')+'<div class="gc"><b class="num">'+gv[0]+'</b><small>'+gv[1]+'</small></div></div></div>'
  +'<div class="sv-f"><span>'+(o.used!=null?'مصرف <b class="num">'+gb(o.used)+'</b>'+(o.vol>0?' از <b class="num">'+gb(o.vol)+'</b>':'')+' گیگ':'مصرف نامشخص')+'</span><span>'+(o.expire?(s.st==='dead'&&o.left<=0?'تمام شد ':'تا ')+fdate(o.expire):'همیشگی')+'</span></div>'
  +'<div class="sv-a"><button class="b2 pri" data-copy="'+esc(o.sub)+'">'+ic('copy',16)+T('b_copy','کپی لینک')+'</button><button class="b2 sq" data-svc="'+o.id+'" data-qr="1" aria-label="QR">'+ic('qr',18)+'</button>'
  +(!o.grant&&o.renewable!==false?'<button class="b2 sx-renew" data-renew="'+o.id+'">'+ic('ref',16)+' تمدید</button>':'')
  +(s.st==='dead'&&!o.grant?'<button class="b2" data-vol="'+o.id+'">افزایش حجم</button>':'')+'</div></div>';}
function qrBox(src){return '<div class="qrb" id="qrb"><img class="q" alt="QR" src="'+esc(src+(U.logo?'&ecc=h':''))+'">'+(U.logo?'<span class="lg"><img src="'+esc(U.logo)+'" alt=""></span>':'')+'</div>';}

/* ---------- home ---------- */
var V={},BI=0,BT=null;
function stopBanner(){clearInterval(BT);BT=null;}
V.home=function(){var d=D,n=(d.name||'').trim(),act=d.orders.filter(function(o){return svcState(o).st!=='dead';});
  var h='<div class="stag"><div class="hdr"><div class="logo">'+'<img src="../assets/smile/smilexray.png" alt="SmileXray">'+'</div><div class="t"><b>'+esc(brand())+'</b><small>'+esc(U.tagline||'')+'</small></div>'
   +'<button class="ib glass" data-refresh aria-label="به‌روزرسانی">'+ic('ref',20)+'</button></div>';
  if(U.notice&&S('notice'))h+='<div class="notice">'+ic('bolt',18)+'<div class="mq'+(U.notice.length<38?' fit':'')+'"><span>'+esc(U.notice)+'</span></div></div>';
  var hr=new Date().getHours(),greet=hr<5?'شب بخیر':hr<12?'صبح بخیر':hr<17?'روز بخیر':hr<20?'عصر بخیر':'شب بخیر';
  h+='<div class="hi2"><span class="av">'+esc((n||'؟').charAt(0))+'</span><div><small>'+greet+' 👋</small><b>'+esc(n||'کاربر عزیز')+'</b></div>'
   +'<span class="hi-m">'+esc(U.welcome||(d.orders.length?fa(act.length)+' سرویس فعال':'به '+brand()+' خوش اومدی'))+'</span></div>';
  if(S('status')){var o=act.slice().sort(function(a,b){return (a.expire||9e12)-(b.expire||9e12);})[0];
    if(o){var s=svcState(o),gd=gDays(o,s),gv=gVol(o,s);h+='<div class="status"><div class="top"><span class="lbl"><i></i>'+(o.grant?'فعال':STL[s.st])+'</span><span class="nm">'+esc(o.remark)+'</span></div>'
      +'<div class="big"><div><b class="num">'+gd[0]+'</b><small>'+gd[1]+'</small></div><span class="sep"></span><div><b class="num">'+gv[0]+'</b><small>'+gv[1]+'</small></div></div>'
      +'<div class="bar"><i style="width:'+Math.round((s.volLeft!=null?s.vf:s.tf)*100)+'%"></i></div>'
      +'<div class="acts"><button class="w" data-copy="'+esc(o.sub)+'">'+ic('copy',16)+T('b_copy','کپی لینک')+'</button><button data-svc="'+o.id+'">'+T('b_details','جزئیات')+'</button><button data-renew="'+o.id+'">'+T('b_renew','تمدید')+'</button></div></div>';}
    else h+='<div class="status none"><span class="lbl"><i></i>'+(d.orders.length?'سرویس فعالی نداری':'شروع کن')+'</span><h3>'+(d.orders.length?'وقت تمدیده!':'اولین سرویست رو بخر')+'</h3><p>چند ثانیه بعد از پرداخت، سرویست آماده‌ست.</p><div class="acts"><button class="w" data-tab="buy">'+IC('buy','🛒')+' '+T('b_buy_svc','خرید سرویس')+'</button>'+(d.test&&S('test')?'<button data-test>'+IC('test','🎁')+' '+T('b_test','تست رایگان')+'</button>':'')+'</div></div>';}
  // stat tiles
  var gbLeft=0,inf=false;act.forEach(function(o){var s=svcState(o);if(s.volLeft!=null)gbLeft+=s.volLeft;else if(!(o.vol>0))inf=true;else gbLeft+=o.vol;});
  var iv=d.invite||{};
  h+='<div class="tiles">'
   +'<button class="tile glass wal" '+(d.walletOn?'data-tab="wal"':'')+'><span class="ti">'+IC('charge','💰')+'</span><small>کیف پول'+(d.pending>0?' · ⏳':'')+'</small><b class="num">'+money(d.wallet)+'</b><em>تومان'+(d.walletOn?' · <u>شارژ</u>':'')+'</em></button>'
   +'<button class="tile glass" data-tab="svc"><span class="ti">'+IC('services','📡')+'</span><small>سرویس فعال</small><b class="num">'+fa(act.length)+'<i> / '+fa(d.orders.length)+'</i></b><em>'+fa(d.buys||0)+' خرید تا امروز</em></button>'
   +'<button class="tile glass" data-tab="svc"><span class="ti">'+IC('volume','🔋')+'</span><small>حجم باقی‌مانده</small><b class="num">'+(inf?'∞':gb(gbLeft))+'</b><em>گیگابایت در همه سرویس‌ها</em></button>'
   +(iv.on?'<button class="tile glass" data-invite><span class="ti">'+IC('invite','🎁')+'</span><small>دوستان دعوت‌شده</small><b class="num">'+fa(iv.count||0)+'</b><em>'+(iv.reward?money(iv.reward)+' تومان هدیه هر دعوت':'لینک دعوت بگیر')+'</em></button>'
     :'<button class="tile glass" data-tab="sup"><span class="ti">'+IC('support','💬')+'</span><small>پشتیبانی</small><b style="font-size:15px">در خدمتیم</b><em>سؤال یا مشکل داری؟</em></button>')+'</div>';
  // «شگفت‌انگیز»
  var A=d.amazing||[];
  if(A.length){var minEnd=A.reduce(function(m,x){return x.ends&&(!m||x.ends<m)?x.ends:m;},0);
    h+='<div class="amz"><div class="amz-h"><div><b>'+T('h_amazing','⚡️ پیشنهاد شگفت‌انگیز')+'</b><small>فقط برای مدت محدود</small></div>'+(minEnd?'<span class="tmr" data-end="'+minEnd+'"><i>--</i><i>--</i><i>--</i></span>':'')+'</div>'
     +'<div class="amz-r">'+A.map(function(x,i){return '<button class="amz-c" data-amz="'+i+'"><span class="pc num">'+fa(x.pct)+'٪</span><small>'+esc(x.server)+'</small><b>'+esc(x.title)+'</b>'
       +'<span class="vd">'+(x.vol>0?fa(x.vol)+' گیگ':'نامحدود')+' · '+(x.days>0?fa(x.days)+' روز':'بدون محدودیت')+'</span><s class="num">'+money(x.old)+'</s><span class="np num">'+money(x.price)+' <small>تومان</small></span>'
       +(x.left>=0&&x.qty>0?'<span class="stk"><i style="width:'+Math.max(6,Math.round(x.left/x.qty*100))+'%"></i></span><small class="stl">'+fa(x.left)+' عدد مانده</small>':x.label?'<small class="stl">🎯 '+esc(x.label)+'</small>':'')+'</button>';}).join('')+'</div></div>';}
  if(S('banner')&&U.banners.length){BI=Math.min(BI,U.banners.length-1);h+='<div class="bnr"><div class="tr" id="btr" style="transform:translateX('+(BI*100)+'%)">'+U.banners.map(function(b,i){return '<div class="sl"><button class="im" data-bn="'+i+'"><img src="'+esc(b.img)+'" alt="'+esc(b.title)+'" loading="lazy">'+(b.title||b.sub?'<span class="cap"><b>'+esc(b.title)+'</b><small>'+esc(b.sub)+'</small></span>':'')+'</button></div>';}).join('')+'</div>'
    +(U.banners.length>1?'<div class="dots" id="bdots">'+U.banners.map(function(_,i){return '<i class="'+(i===BI?'on':'')+'"></i>';}).join('')+'</div>':'')+'</div>';}
  if(S('quick')){var q=[['buy',T('q_buy','خرید'),'data-tab="buy"','🛒']];if(d.walletOn)q.push(['charge',T('q_charge','شارژ'),'data-tab="wal"','💰']);if(d.test&&S('test'))q.push(['test',T('q_test','تست رایگان'),'data-test','🎁']);
    if(iv.on)q.push(['invite',T('q_invite','دعوت دوستان'),'data-invite','🤝']);
    if(D.guide&&D.guide.length)q.push(['guide',T('q_guide','آموزش'),'data-guide','📱']);q.push(['support',T('q_support','پشتیبانی'),'data-tab="sup"','💬']);if(U.channel)q.push(['channel',T('q_channel','کانال'),'data-open="'+esc(U.channel)+'"','📢']);
    if(q.length<4)q.splice(1,0,['services',T('q_services','سرویس‌ها'),'data-tab="svc"','📡']);var cols=q.length<=4?q.length:q.length<=6?3:4;
    h+='<h2>'+T('h_quick','دسترسی سریع')+'</h2><div class="quick" style="grid-template-columns:repeat('+cols+',1fr)">'+q.slice(0,8).map(function(x){return '<button class="glass" '+x[2]+'><span class="ico">'+IC(x[0],x[3])+'</span>'+x[1]+'</button>';}).join('')+'</div>';}
  var f=d.featured;if(f&&S('featured'))h+='<button class="feat glass" data-feat><span class="gb"><b class="num">'+(f.vol>0?fa(f.vol):'∞')+'</b><small>'+(f.vol>0?'گیگ':'نامحدود')+'</small></span><span class="tx"><span class="tg">⭐️ پرطرفدار</span><b>'+esc(f.title)+'</b><small>'+esc(f.server)+' · '+(f.days>0?fa(f.days)+' روز':'بدون محدودیت')+'</small></span>'
    +'<span class="pr">'+(f.old?'<s class="num">'+money(f.old)+'</s>':'')+'<b class="num">'+money(f.price)+'</b><span>'+T('b_fast','خرید سریع')+'</span></span></button>';
  h+='<h2>'+T('h_mysvc','سرویس‌های من')+(d.orders.length>1?'<button data-tab="svc">همه ('+fa(d.orders.length)+')</button>':'')+'</h2>';
  if(!d.orders.length)h+='<div class="empty glass"><span class="ico">'+IC('empty','🛰')+'</span><p>هنوز سرویسی نداری. اولین سرویست رو همین‌جا بخر و چند ثانیه بعد وصل شو.</p><button class="b2 pri" data-tab="buy">خرید سرویس</button></div>';
  else{var l=d.orders.slice(0,6);h+='<div class="rail" id="rail">'+l.map(card).join('')+'</div>'+(l.length>1?'<div class="dots" id="dots">'+l.map(function(_,i){return '<i class="'+(i?'':'on')+'"></i>';}).join('')+'</div>':'');}
  return h+'</div>';};
function runBanner(){var tr=$('#btr');if(!tr||U.banners.length<2)return;stopBanner();BT=setInterval(function(){BI=(BI+1)%U.banners.length;tr.style.transform='translateX('+(BI*100)+'%)';
  document.querySelectorAll('#bdots i').forEach(function(x,k){x.classList.toggle('on',k===BI);});},4500);}
function bannerGo(b){hap('sel');if(b.act==='url'&&b.val)openUrl(b.val);else if(b.act==='buy')goTab('buy');else if(b.act==='wallet')goTab('wal');else if(b.act==='test')startCheckout('getTestAccount',{title:'اکانت تست رایگان',list:true});
  else if(b.act==='srv')cat().then(function(){if(CAT.servers.some(function(s){return s.id==b.val;})){tab='buy';stack=[V.buy];B={srv:+b.val};show(planView);}else goTab('buy');}).catch(fail);}

/* ---------- services ---------- */
var SF={f:'all',q:''};
V.svc=function(){var all=D.orders.map(function(o){return [o,svcState(o).st];}),cnt={all:all.length,live:0,warn:0,dead:0};all.forEach(function(x){cnt[x[1]]++;});
  var h='<div class="ph"><div><div class="h1">'+T('h_configs','کانفیگ‌های من')+'</div><p class="lead" style="margin-bottom:0">روی هر سرویس بزن تا لینک، QR و جزئیاتش باز بشه.</p></div><button class="ib glass" data-tab="buy" aria-label="خرید">'+ic('buy',22,2.2)+'</button></div>';
  if(!D.orders.length)return h+'<div class="empty glass" style="margin-top:14px"><span class="ico">'+IC('empty','🛰')+'</span><p>هنوز سرویسی نداری.</p><button class="b2 pri" data-tab="buy">خرید سرویس</button></div>';
  h+='<div class="sum"><div><b class="num">'+fa(cnt.live)+'</b><small><i class="dt live"></i>فعال</small></div><div><b class="num">'+fa(cnt.warn)+'</b><small><i class="dt warn"></i>رو به اتمام</small></div><div><b class="num">'+fa(cnt.dead)+'</b><small><i class="dt dead"></i>تمام‌شده</small></div></div>';
  h+='<div class="fbar">'+[['all','همه'],['live','فعال'],['warn','رو به اتمام'],['dead','تمام‌شده']].map(function(x){return cnt[x[0]]||x[0]==='all'?'<button class="glass'+(SF.f===x[0]?' on':'')+'" data-sf="'+x[0]+'">'+x[1]+'<em class="num">'+fa(cnt[x[0]])+'</em></button>':'';}).join('')+'</div>';
  if(D.orders.length>3)h+='<div class="search">'+ic('srch',18)+'<input class="in" id="sq" placeholder="جستجوی اسم سرویس" value="'+esc(SF.q)+'"></div>';
  var list=all.filter(function(x){return (SF.f==='all'||x[1]===SF.f)&&(!SF.q||String(x[0].remark).toLowerCase().indexOf(SF.q.toLowerCase())>=0);});
  h+='<div class="stag svl" id="slist">'+(list.length?list.map(function(x){return card(x[0]);}).join(''):'<p class="lead" style="text-align:center;padding:30px">چیزی پیدا نشد.</p>')+'</div>';
  return h;};
var DT={t:'con',dev:0};
function svcView(id,qr){return function(){DT.id=id;var o=D.orders.filter(function(x){return x.id==id;})[0];if(!o)return '<p class="lead" style="text-align:center;padding:80px 0">این سرویس پیدا نشد.</p>';var s=svcState(o),gd=gDays(o,s),gv=gVol(o,s);
  if(qr)DT.t='con';
  var h='<div class="bar"><button class="back glass" data-back aria-label="برگشت">'+ic('back')+'</button><div style="min-width:0;flex:1"><div class="nm ltr" style="margin:0">'+esc(o.remark)+'</div><div class="sb">'+esc(o.server)+'</div></div><span class="pill '+s.st+'"><i></i>'+(o.grant?'فعال':STL[s.st])+'</span></div>';
  h+='<div class="hero2 glass"><span class="glowb"></span><div class="hg"><div class="gg big">'+arc(s.tf,s.st)+'<div class="gc"><b class="num">'+gd[0]+'</b><small>'+gd[1]+'</small></div></div>'
   +'<div class="gg big">'+arc(s.vf,s.volLeft!=null&&s.vf<.1?'warn':'vol')+'<div class="gc"><b class="num">'+gv[0]+'</b><small>'+gv[1]+'</small></div></div></div>'
   +(o.vol>0&&o.used!=null?'<div class="ub"><span>مصرف شده <b class="num">'+gb(o.used)+'</b> از <b class="num">'+gb(o.vol)+'</b> گیگ</span><div class="meter"><i style="width:'+Math.min(100,Math.round(o.used/o.vol*100))+'%"></i></div></div>':'')+'</div>';
  var rows=[['وضعیت','<span class="pill '+s.st+'"><i></i>'+(o.test?'تست · ':'')+(o.grant?'فعال':STL[s.st])+'</span>'],['لوکیشن',esc(o.server||'—')],['پلن',esc(o.plan||'—')],
    [o.grant?'تاریخ فعال‌سازی':'تاریخ خرید',o.date?new Date(o.date*1000).toLocaleDateString('fa-IR',{day:'numeric',month:'long',year:'numeric'}):'—'],
    ['تاریخ پایان',o.expire?new Date(o.expire*1000).toLocaleDateString('fa-IR',{day:'numeric',month:'long',year:'numeric'}):'بدون محدودیت'],
    ['حجم کل',o.vol>0?'<span class="num">'+gb(o.vol)+'</span> گیگ':'نامحدود']];
  if(o.links&&o.links.length)rows.push(['کانفیگ‌ها','<span class="num">'+fa(o.links.length)+'</span> کانفیگ']);
  h+='<div class="info glass">'+rows.map(function(r){return '<div class="ir"><span>'+r[0]+'</span><b>'+r[1]+'</b></div>';}).join('')+'</div>';
  h+=sxDetailsSlot(o.sub);
  h+='<div class="acts6">'
   +(o.grant||o.renewable===false?'':'<button class="glass" data-renew="'+o.id+'"><span class="ico">'+IC('renew','♻️')+'</span>'+T('b_renew','تمدید')+'</button>'
   +'<button class="glass" data-vol="'+o.id+'"><span class="ico">'+IC('volume','🔋')+'</span>'+T('b_vol','افزایش حجم')+'</button>'
   +'<button class="glass" data-day="'+o.id+'"><span class="ico">'+IC('day','⏰')+'</span>'+T('b_day','افزایش زمان')+'</button>')
    +(o.sub?'<button class="glass" data-copy="'+esc(o.sub)+'"><span class="ico">🔗</span>'+T('b_sub','کپی لینک ساب')+'</button>':'')
   +(o.qr?'<button class="glass" data-dt="con" data-jump><span class="ico">'+ic('qr',20)+'</span>'+T('b_qr','QR کد')+'</button>':'')
   +(o.happ?'<button class="glass" data-open="'+esc(o.happ)+'"><span class="ico">🍏</span>افزودن به Happ</button>':'')
   +((D.guide&&D.guide.length)||o.page?'<button class="glass" data-dt="gd" data-jump><span class="ico">'+IC('guide','📱')+'</span>'+T('b_guide','آموزش اتصال')+'</button>':'')+'</div>';
  var g=D.guide||[];
  h+='<div class="dtabs glass" id="dtabs"><button class="'+(DT.t==='con'?'on':'')+'" data-dt="con">اتصال</button>'+(o.links&&o.links.length?'<button class="'+(DT.t==='cfg'?'on':'')+'" data-dt="cfg">کانفیگ‌ها</button>':'')+(g.length||o.page?'<button class="'+(DT.t==='gd'?'on':'')+'" data-dt="gd">آموزش اتصال</button>':'')+'</div>';
  if(DT.t==='cfg'&&o.links&&o.links.length){h+='<div class="cfgl stag">'+o.links.map(function(l,i){var p=(l.match(/^([a-z0-9+]+):\/\//i)||['',''])[1],nm=decodeURIComponent((l.split('#')[1]||'').replace(/\+/g,' '));
      return '<div class="cfg glass"><span class="p">'+esc(p)+'</span><code>'+esc(nm||l)+'</code><button data-copy="'+esc(l)+'" aria-label="کپی">'+ic('copy',17)+'</button>'+(o.qr?'<button data-cq="'+i+'" aria-label="QR">'+ic('qr',17)+'</button>':'')+'</div>';}).join('')+'</div><div id="cqv"></div>';}
  else if(DT.t==='gd'){if(g.length){var dv=g[DT.dev]||g[0];h+='<div class="devs">'+g.map(function(x,i){return '<button class="glass'+(i===DT.dev?' on':'')+'" data-dev="'+i+'">'+esc(x.name)+'</button>';}).join('')+'</div>'
      +'<div class="gtext glass">'+esc(dv.text||'')+'</div>'+(dv.link?'<button class="b2 pri" style="width:100%;margin-top:10px;padding:13px" data-open="'+esc(dv.link)+'">⬇️ '+esc(dv.lt)+'</button>':'');}
    if(o.page)h+='<button class="b2" style="width:100%;margin-top:10px;padding:13px" data-open="'+esc(o.page)+'">'+IC('guide','📱')+' صفحه کامل سرویس</button>';}
  else if(o.sub){h+='<div class="glass" style="padding:16px;border-radius:var(--r1)">'+(o.qr?qrBox(o.qr):'')+'<button class="link" data-copy="'+esc(o.sub)+'">'+esc(o.sub)+'</button>'
      +'<div style="display:flex;gap:8px;margin-top:10px"><button class="b2 pri" data-copy="'+esc(o.sub)+'">'+ic('copy',16)+'کپی لینک ساب</button>'+(o.page?'<button class="b2" data-open="'+esc(o.page)+'">صفحه سرویس</button>':'')+'</div>'
      +(o.happ?'<button class="b2" style="width:100%;margin-top:8px" data-open="'+esc(o.happ)+'">🍏 افزودن به Happ (آیفون)</button>':'')
      +'<p class="secure">'+ic('info',14)+'لینک ساب رو توی برنامه اضافه کن تا همیشه به‌روز بمونه.</p></div>';}
  return h;};}

/* ---------- invite (v75) ---------- */
function inviteView(){var iv=D.invite||{},share='https://t.me/share/url?url='+encodeURIComponent(iv.link||'')+'&text='+encodeURIComponent('با این لینک عضو '+brand()+' شو 👇');
  return '<div class="bar"><button class="back glass" data-back aria-label="برگشت">'+ic('back')+'</button><div class="h1" style="margin:0">دعوت دوستان</div></div>'
  +'<div class="inv2"><span class="gift">🎁</span><b>'+(iv.reward?'برای هر دوست '+money(iv.reward)+' تومان هدیه':'دوستانت رو دعوت کن')+'</b><p>لینک اختصاصیت رو بفرست؛ هر کس با این لینک عضو بشه و خرید کنه، هدیه‌اش به کیف پولت اضافه می‌شه.</p>'
  +'<div class="ivs"><div><b class="num">'+fa(iv.count||0)+'</b><small>دعوت موفق</small></div><div><b class="num">'+(iv.reward?money(iv.reward):'—')+'</b><small>تومان هدیه هر دعوت</small></div></div></div>'
  +'<button class="link" data-copy="'+esc(iv.link||'')+'">'+esc(iv.link||'')+'</button>'
  +'<div style="display:flex;gap:8px;margin-top:10px"><button class="b2 pri" data-open="'+esc(share)+'">'+T('b_invite_send','📨 فرستادن برای دوستان')+'</button><button class="b2" data-copy="'+esc(iv.link||'')+'">'+ic('copy',16)+'کپی لینک</button></div>';}

/* ---------- buy ---------- */
var B={},PV2='card';
function minPrice(s){var m=0;s.cats.forEach(function(c){c.plans.forEach(function(p){if(!m||p.price<m)m=p.price;});});return m;}
V.buy=function(){if(!CAT)return '<div class="sk" style="height:46px;margin-bottom:16px"></div><div class="sk" style="height:80px;margin-bottom:10px"></div><div class="sk" style="height:80px;margin-bottom:10px"></div><div class="sk" style="height:80px"></div>';
  if(!CAT.sell)return  '<div class="empty glass" style="margin-top:40px"><span class="ico">⏸</span><p>فروش فعلاً متوقف است. کمی بعد دوباره سر بزن.</p></div>';
  if(!CAT.servers.length)return '<div class="empty glass" style="margin-top:40px"><span class="ico">'+IC('empty','🛰')+'</span><p>فعلاً سروری برای فروش نیست.</p></div>';
  const groups=new Map();
  CAT.servers.forEach(s=>s.cats.forEach(c=>c.plans.forEach(p=>{
    const a=p.group||{key:c.id,name:'VPN',period:''};
    if(!groups.has(a.key))groups.set(a.key,{...a,id:c.id,title:c.title,plans:[]});
    groups.get(a.key).plans.push({...p,srv:s.id,location:s.title,full:s.full||p.full});
  })));
  CAT.groups=Array.from(groups.values());
  return '<div class="steps"><div class="on">دسته‌بندی</div><div>پلن</div><div>پرداخت</div></div><h1 class="h1">انتخاب سرویس</h1><p class="lead">پروتکل و مدت اشتراک را انتخاب کنید.</p><div class="sx-list">'+CAT.groups.map((g,i)=>{
    const avail=g.plans.filter(p=>!p.full);
    return '<button class="sx-group glass" data-group="'+i+'" '+(avail.length?'':'disabled')+'><span class="sx-mark">'+sxIcons(g.icons||[[g.name,g.icon]])+'</span><span class="sx-info"><b dir="auto">'+esc(g.title)+'</b><small><bdi>'+esc(g.name)+'</bdi> · '+fa(esc(g.period))+'</small><small>'+fa(g.plans.length)+' پلن</small></span><span class="sx-price">'+(avail.length?'از <b>'+money(Math.min(...avail.map(p=>p.price)))+'</b> تومان':'تکمیل ظرفیت')+'</span></button>';
  }).join('')+'</div>';};
var TR=null;
V.trial=function(){if(!TR)return '<div class="sk" style="height:100px"></div>';return trialView()+(!Object.keys(TR.trials).length?'<p class="lead">فعلاً تست جدیدی فعال نیست.</p>':'')};
function trialView(){
 let h='<div class="bar"><h1 class="h1">تست رایگان</h1></div>';
 h+='<p class="lead">سهمیهٔ هر پلن جداست. با دریافت یک تست، پلن‌های دیگر همچنان در دسترس‌اند.</p>';
 (TR.trialLinks||[]).forEach(l=>{h+='<button class="sm-trial" data-copy="'+esc(l.url)+'">کپی لینک تست '+esc((TR.trials[l.proto]||{}).name||l.proto)+'</button>'});
 return h+Object.entries(TR.trials||{}).map(([k,r])=>'<button class="sm-trial" data-claim="'+esc(k)+'">'+sxIcons([[r.name,r.icon]])+'<span><b>'+esc(r.name)+'</b><small><bdi class="num">'+fa(r.gb)+'</bdi> گیگ · '+fa(r.hours)+' ساعت · تک‌کاربره</small><small>'+fa(r.limit)+' بار در '+fa(r.days)+' روز</small></span></button>').join('');
}
function planView(){
  const s=CAT.servers.find(x=>x.id===B.srv),c=B.group!=null?CAT.groups[B.group]:s&&s.cats.find(x=>x.id===B.cat)||s&&s.cats[0];
  if(!c)return V.buy();B.cat=c.id;
  var h='<div class="bar"><button class="back glass" data-back>'+ic('back')+'</button><div class="steps"><div class="ok">دسته‌بندی</div><div class="on">پلن</div><div>پرداخت</div></div></div><h1 class="h1">'+esc(c.title)+(c.name?' - <bdi>'+esc(c.name)+'</bdi>':'')+'</h1><p class="lead">حجم و تعداد کاربر را انتخاب کنید.</p>';
  if(c.plans.length>1)h+='<div class="vt"><button class="'+(PV2==='card'?'on':'')+'" data-pv="card">کارتی</button><button class="'+(PV2==='tab'?'on':'')+'" data-pv="tab">مقایسه</button></div>';
  var best=0,bv=1e18;if(c.plans.length>2)c.plans.forEach(function(p){if(p.vol>0&&p.price/p.vol<bv){bv=p.price/p.vol;best=p.id;}});
  if(PV2==='tab'&&c.plans.length>1)h+='<div class="glass" style="padding:0;overflow:hidden"><table class="ctab"><tr><th>حجم</th><th>زمان</th><th>کاربر</th><th>قیمت</th><th>هر گیگ</th></tr>'+c.plans.map(function(p){return '<tr class="'+(p.id==B.plan?'on':'')+'" data-plan="'+p.id+'"'+(p.full?' style="opacity:.4"':'')+'><td class="num">'+smileBadges(p)+(p.vol>0?fa(p.vol):'∞')+'</td><td class="num">'+(p.days>0?fa(p.days):'∞')+'</td><td class="num">'+(p.ip>0?fa(p.ip):'∞')+'</td><td class="num">'+money(p.price)+'</td><td class="num">'+(p.vol>0?money(p.price/p.vol):'—')+'</td></tr>';}).join('')+'</table></div>';
  else h+='<div class="plans stag">'+c.plans.map(function(p){return '<button class="plan glass'+(p.id==B.plan?' on':'')+(p.full?' off':'')+'" '+(p.full?'disabled':'')+' data-plan="'+p.id+'">'+(p.amazing?'<span class="tag amz">⚡️ '+fa(p.pct||Math.round((1-p.price/p.old)*100))+'٪ شگفت‌انگیز</span>':p.old?'<span class="tag hot">'+fa(p.pct||Math.round((1-p.price/p.old)*100))+'٪ تخفیف</span>':p.id===best?'<span class="tag">به‌صرفه‌ترین</span>':'')+smileBadges(p)+'<span class="chk"></span>'
   +'<div class="gb num">'+(p.vol>0?fa(p.vol):'∞')+' <small>'+(p.vol>0?'گیگ':'نامحدود')+'</small></div><div class="d">'+(p.days>0?fa(p.days)+' روز':'بدون محدودیت زمان')+(p.ip>0?'<br>'+fa(p.ip)+' کاربر':'')+(p.full?'<br>تکمیل':'')+'</div>'
   +'<div class="old num">'+(p.old?money(p.old):'')+'</div><div class="pr num">'+money(p.price)+' <small>تومان</small></div>'+(p.vol>0?'<div class="per num">هر گیگ '+money(p.price/p.vol)+'</div>':'')
   +(p.ends&&p.old?'<div class="ptm" data-end="'+p.ends+'" data-short="1">⏳ <span>--</span></div>':'')+(p.left>=0&&p.old?'<div class="pst">📦 فقط '+fa(p.left)+' عدد</div>':'')+'</button>';}).join('')+'</div>';
  var sel=c.plans.filter(function(p){return p.id==B.plan;})[0];
  if(sel&&sel.desc)h+='<div class="pdesc glass">📝 '+esc(sel.desc)+'</div>';
  if(sel&&CAT.manualName)h+='<label class="lead" style="display:block;margin:16px 2px 6px">اسم سرویس (حروف انگلیسی کوچک و بعد عدد، مثل ali123)</label><input class="in ltr" id="rname" autocomplete="off" placeholder="ali123" value="'+esc(B.name||'')+'">';
  h+='<button class="main" data-checkout'+(sel?'':' disabled')+'><b>'+T('b_continue','ادامه خرید')+'</b><span>'+(sel?(sel.vol>0?fa(sel.vol)+' گیگ':'نامحدود')+' · '+money(sel.price)+' تومان':'یک پلن انتخاب کن')+'</span></button>';
  return h;}

/* ---------- checkout ---------- */
var C=null;
function methodsOf(r){var m=[],disc=null;
  (r.messages||[]).forEach(function(msg){(msg.buttons||[]).forEach(function(b){
    if(b.cb&&/^haveDiscount/.test(b.cb)){disc=b.cb;return;}
    var t=b.t, e=(t.match(/^[^؀-ۿA-Za-z0-9]+/)||[''])[0].trim(), label=t.slice(e.length).trim()||t;
    var kind=/^(?:increaseWallet|pay|payRenew)WithCartToCart/.test(b.cb||'')?'transfer':b.url?'url':/^freeTrial/.test(b.cb)?'free':/Wallet/.test(b.cb)&&!/Tron/.test(b.cb)?'wallet':'chat';
    if(b.url&&/overal\.php|opay/.test(b.url))kind='card';
    var ik=kind==='wallet'?'pay_wallet':kind==='card'||kind==='transfer'?'pay_card':kind==='url'?(/nowpay|plisio|bitpay|crypto/i.test(b.url)?'pay_crypto':'pay_online'):/Stars/i.test(b.cb||'')?'pay_stars':/Tron|Ton|WeSwap|Pm|crypto/i.test(b.cb||'')?'pay_crypto':'pay_card';
    label=label.replace(/\s*(مبلغ\s*)?([\d,٬]+\s*تومان|رایگان)\s*$/,'').replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d];});
    m.push({t:label,e:e,ik:ik,kind:kind,cb:b.cb,url:b.url});});});
  var rank={transfer:1,wallet:0,free:0,card:1,url:2,chat:3};m.sort(function(a,b){return rank[a.kind]-rank[b.kind];});
  return {methods:m,discount:disc};}
function mIcon(x){var u=U.icons[x.ik];if(u&&u.img)return '<img src="'+esc(u.img)+'" alt="">';var def={pay_wallet:'👛',pay_card:'💳',pay_online:'🏦',pay_crypto:'💎',pay_stars:'⭐️'}[x.ik];
  return esc(u&&u.e&&u.e!==def?u.e:(x.e||def||'💳'));}
function invText(r){var t=((r.messages||[]).filter(function(m){return (m.buttons||[]).length;}).pop()||{}).text||'';
  return t.replace(/\(≈ \$[\d.,]+\)/g,'').split('\n').filter(function(l){return l.trim()&&!/^[━─┄]+$/.test(l.trim())&&!/انتخاب کنید|👇/.test(l);}).join('\n');}
function startCheckout(cb,ctx){hap();return api('bot',{cb:cb}).then(function(r){return afterBot(r,ctx);}).catch(fail);}
function afterBot(r,ctx){
  if(/^enterAccountName/.test(r.step)&&ctx&&ctx.name)return api('bot',{text:ctx.name}).then(function(r2){return afterBot(r2,Object.assign({},ctx,{name:null}));});
  var mm=methodsOf(r);
  if(r.pay&&r.pay.state==='pending'&&mm.methods.length){
    C={title:(ctx&&ctx.title)||'پرداخت',rows:(ctx&&ctx.rows)||[],inv:ctx&&ctx.rows?'':invText(r),pay:r.pay,methods:mm.methods,discount:mm.discount,sel:0,note:(r.alerts||[]).filter(function(a){return !/⏳/.test(a);}).join('\n')};
    var w=C.methods.filter(function(x){return x.kind==='wallet';})[0];C.sel=w&&D.wallet>=C.pay.price?C.methods.indexOf(w):(C.methods[0].kind==='wallet'&&C.methods.length>1?1:0);
    show(checkout);return;}
  if(mm.methods.some(function(x){return x.kind==='free';})&&!(r.pay&&r.pay.state==='pending')){
    var f=mm.methods.filter(function(x){return x.kind==='free';});
    if(f.length===1&&!(ctx&&ctx.list))return live(f[0],{free:true});
    show(optView((ctx&&ctx.title)||'اکانت تست رایگان','یکی رو انتخاب کن.',r));return;}
  var opts=(r.messages||[]).reduce(function(a,m){return a.concat(m.buttons||[]);},[]);
  if(opts.length){show(optView((ctx&&ctx.title)||'انتخاب کن',invText(r)||'',r));return;}
  var say=(r.alerts||[]).concat((r.messages||[]).map(function(m){return m.text;})).filter(function(a){return a&&!/⏳/.test(a);});
  hap('warning');toast(say[0]||'انجام نشد؛ از داخل ربات امتحان کن.');}
function optView(title,lead,r){return function(){var b=(r.messages||[]).reduce(function(a,m){return a.concat(m.buttons||[]);},[]);
  var h='<div class="bar"><button class="back glass" data-back aria-label="برگشت">'+ic('back')+'</button></div><div class="h1">'+esc(title)+'</div>'+(lead?'<p class="lead" style="white-space:pre-line">'+esc(lead)+'</p>':'');
  h+='<div class="opt stag">'+b.map(function(x,i){var t=x.t.replace(/\s+/g,' ').trim(),m=t.match(/^(.*?)(\d[\d,٬]*\s*تومان|رایگان)\s*$/);
    return '<button class="glass" data-opt="'+i+'">'+esc(fa(m?m[1]:t))+(m?'<small class="num">'+esc(fa(m[2]).replace(/,/g,'٬'))+'</small>':'')+'</button>';}).join('')+'</div>';
  setTimeout(function(){document.querySelectorAll('[data-opt]').forEach(function(el){el.onclick=function(){var x=b[+el.dataset.opt];hap('sel');
    if(x.url){openUrl(x.url);return;}
    if(/^freeTrial/.test(x.cb))return live({cb:x.cb,kind:'free',t:x.t},{free:true});
    el.classList.add('busy');startCheckout(x.cb,{title:title,rows:[['انتخاب شما',fa(x.t.replace(/\s+/g,' ').trim()).replace(/,/g,'٬')]]});};});},0);
  return h;};}
function checkout(){var c=C,m=c.methods[c.sel]||c.methods[0];
  var h='<div class="bar"><button class="back glass" data-back aria-label="برگشت">'+ic('back')+'</button><div class="steps"><div class="ok">انتخاب</div><div class="ok">جزئیات</div><div class="on">پرداخت</div></div></div>'
  +'<div class="h1">'+esc(c.title)+'</div><p class="lead">در پرداخت کارت به کارت، رسید را همین‌جا ارسال و نتیجه را پیگیری کنید.</p>';
  if(c.note)h+='<div class="note">'+esc(c.note)+'</div>';
  h+='<div class="rc">'+c.rows.map(function(r){return '<div class="row"><span>'+esc(r[0])+'</span><b>'+esc(r[1])+'</b></div>';}).join('')+(c.inv?'<div class="inv">'+esc(c.inv)+'</div>':'')
   +(c.base&&c.base>c.pay.price?'<div class="row off"><span>🎉 تخفیف</span><b class="num">− '+money(c.base-c.pay.price)+' تومان</b></div>':'')
   +'<div class="cut"></div><div class="tot"><span>مبلغ قابل پرداخت</span><b class="num'+(c.pay.price>0?'':' gt')+'">'+(c.pay.price>0?money(c.pay.price)+'<small>تومان</small>':'رایگان')+'</b></div>'
   +(c.discount?'<div class="code"><input class="in" id="dcode" placeholder="کد تخفیف داری؟" autocomplete="off"><button data-disc>اعمال</button></div>':'')+'</div>';
  h+='<h2>روش پرداخت</h2><div class="stag">'+c.methods.map(function(x,i){var low=x.kind==='wallet'&&D.wallet<c.pay.price;
    var sub=x.kind==='wallet'?(low?'موجودی کافی نیست ('+money(D.wallet)+' تومان)':'موجودی: '+money(D.wallet)+' تومان'):x.kind==='transfer'?'ارسال رسید و تأیید مدیر':x.kind==='card'?'کارت به کارت با تأیید خودکار':x.kind==='url'?'پرداخت آنلاین؛ خودکار تأیید می‌شه':x.kind==='free'?'تحویل فوری':'ادامه پرداخت داخل ربات';
    return '<button class="pay glass'+(i===c.sel?' on':'')+(low?' low':'')+'" data-m="'+i+'"><span class="ico">'+mIcon(x)+'</span><div><b>'+esc(x.t)+(x.kind==='wallet'&&!low?'<span class="bdg">فوری</span>':'')+'</b><small>'+sub+'</small></div><span class="r"></span></button>';}).join('')+'</div>'
   +'<p class="secure">'+ic('lock',14)+'پرداخت امن · تحویل خودکار سرویس</p>';
  h+='<button class="main" data-paynow><b>'+(m.kind==='transfer'?'مشاهده شماره کارت':m.kind==='wallet'?'پرداخت و دریافت سرویس':m.kind==='url'||m.kind==='card'?'رفتن به صفحه پرداخت':m.kind==='free'?'دریافت رایگان':'ادامه در ربات')+'</b><span class="num">'+(c.pay.price>0?money(c.pay.price)+' تومان':'')+'</span></button>';
  return h;}

/* ---------- paying ---------- */
function live(m,o){o=o||{};if(o.free)C=null;hap();var btn=$('[data-paynow]');if(btn)btn.classList.add('busy');
  var before=D.orders.length?D.orders[0].id:0;
  return api('bot',{cb:m.cb,mode:'live'}).then(function(r){
    var say=(r.alerts||[]).concat((r.messages||[]).map(function(x){return x.text;})).filter(function(a){return a&&!/⏳/.test(a);});
    if(m.kind==='chat'){show(result('wait','ادامه پرداخت در ربات','اطلاعات پرداخت توی چت ربات برات فرستاده شد. همون‌جا پرداخت رو تموم کن.',true));closeToBot();return;}
    return load().then(function(){var nu=D.orders.length?D.orders[0].id:0,fresh=nu!==before;
      var check=(!o.free&&C&&C.pay)?api('pay',{hash:C.pay.hash}).then(function(p){return p.paid?(p.delivery||true):false;}):Promise.resolve(fresh);
      return check.then(function(paid){if(paid){hap('success');confetti();show(result('ok',o.free?'سرویس تستت آماده‌ست!':'پرداخت انجام شد!',o.free?'کانفیگ توی ربات هم برات فرستاده شد.':'انجام شد و توی ربات هم برات فرستاده شد.',false,paid.sub?paid:(fresh?D.orders[0]:null)));}
        else{if(btn)btn.classList.remove('busy');hap('error');toast(say[0]||'انجام نشد.');}});});
  }).catch(function(e){if(btn)btn.classList.remove('busy');fail(e);});}
var transfer=null;
function trackPurchase(hash){
 W.hist=null;
 let status='رسید شما برای مدیر ارسال شد. نتیجه به‌صورت خودکار اینجا نمایش داده می‌شود.',timer,busy=false;
 const visible=()=>stack[stack.length-1]===view;
 function view(){return '<div class="res"><div class="tick wait">'+ic('wal',38)+'</div><h2>پیگیری خرید سرویس</h2><p class="lead">'+esc(status)+'</p><bdi>'+esc(hash)+'</bdi></div><button class="main" id="checkReceipt">بررسی وضعیت</button><button class="b2" data-tab="svc">سرویس‌های من</button>'}
 function render(){if(!visible())return;paint();$('#checkReceipt').onclick=check;}
 async function check(){
  if(!visible()||busy)return;
  busy=true;clearTimeout(timer);
  try{
   const p=await api('pay',{hash});
   if(!visible())return;
   if(p.state==='declined'){stack.pop();show(result('bad','رسید تأیید نشد','برای پیگیری، کد '+hash+' را به پشتیبانی بدهید.',false));return}
   if(p.delivery&&p.delivery.sub){
    await load();if(!visible())return;
    stack.pop();hap('success');confetti();show(result('ok','سرویس شما آماده است','اطلاعات اتصال و لینک اشتراک شما آماده است.',false,p.delivery));return;
   }
   status=p.paid?'پرداخت تأیید شد. در انتظار تحویل سرویس هستید. اگر تحویل طول کشید با پشتیبانی تماس بگیرید.':'رسید در انتظار بررسی مدیر است. نیازی به واریز مجدد نیست.';
  }catch(e){status='وضعیت دریافت نشد. دوباره بررسی کنید و مبلغ را مجدد واریز نکنید.'}
  finally{busy=false;if(visible()){render();timer=setTimeout(check,7000)}}
 }
 show(view);render();check();
}
function openTransfer(){
 const invoice=C.pay,hash=invoice.hash;
 if(!hash||C.methods[C.sel].cb!==(invoice.type==='RENEW_ACCOUNT'?'payRenewWithCartToCart':invoice.type==='BUY_SUB'?'payWithCartToCart':'increaseWalletWithCartToCart')+hash)return toast('فاکتور تغییر کرد. خرید را دوباره انتخاب کنید.');
 api('sxCard',{hash:hash}).then(function(data){
  if(!C||C.pay!==invoice||stack[stack.length-1]!==checkout)return;
  if(+invoice.price!==+data.amount)return toast('مبلغ فاکتور عوض شده است. دوباره انتخاب کنید.');
  transfer=Object.assign({hash:hash},data);
  show(function(){return '<div class="bar"><button class="back glass" data-back>'+ic('back')+'</button><h2>واریز کارت به کارت</h2></div>'+(data.purchase?'<h3>'+esc(data.title)+'</h3>':'')+
  '<div class="wallet"><span class="wl"><img src="../assets/smile/smilexray.png"></span><div class="lbl">SmileXray</div><button dir="ltr" class="sxnum" data-copy="'+esc(data.num.replace(/\s|-/g,''))+'">'+esc(data.num)+' '+ic('copy',16)+'</button><div>'+esc(data.holder)+'</div></div>'+
  '<div class="rc"><div class="tot"><span>مبلغ واریز</span><b>'+money(data.amount)+' تومان</b></div><p>'+money(data.amount*10)+' ریال</p></div>'+
  '<p class="lead">مبلغ را واریز و تصویر رسید (JPG یا PNG تا ۵ مگابایت) را همین‌جا ارسال کنید. پس از تأیید مدیر، '+(data.purchase?'سرویس در همین صفحه و بخش سرویس‌ها نمایش داده می‌شود.':'کیف پول شارژ می‌شود.')+'</p><input type="file" id="sxFile" accept="image/jpeg,image/png" class="in"><button class="main" data-receipt>ارسال رسید به مدیر</button>';});
 }).catch(fail);
}
function payNow(){var m=C.methods[C.sel];if(!m)return;
  if(m.kind==='transfer')return openTransfer();
  if(m.kind==='wallet'&&D.wallet<C.pay.price){hap('warning');toast('موجودی کیف پول کافی نیست؛ اول کیف پولت رو شارژ کن.');return;}
  if(m.kind==='url'||m.kind==='card'){hap();openUrl(m.url);C.t0=Date.now();show(waitPay);poll();return;}
  live(m);}
function waitPay(){return '<div class="res"><div class="tick wait"><div class="spin"></div></div><div class="h1">منتظر پرداخت…</div><p class="lead">صفحه پرداخت باز شد. بعد از پرداخت، همین‌جا خودکار تأیید می‌شه.</p><div class="timer"><i></i>در حال بررسی · <span id="tm" class="num">۰۰:۰۰</span></div></div>'
  +'<div class="rc"><div class="row"><span>مبلغ</span><b class="num">'+money(C.pay.price)+' تومان</b></div><div class="row"><span>به ریال</span><b class="num">'+money(C.pay.price*10)+' ریال</b></div><div class="row"><span>کد پرداخت</span><b class="ltr">'+esc(C.pay.hash)+'</b></div></div>'
  +'<button class="b2" style="width:100%;padding:13px" data-back>انتخاب روش دیگر</button>';}
function poll(){clearTimeout(poll.t);clearInterval(poll.c);var hash=C.pay.hash,n=0;
  poll.c=setInterval(function(){var e=$('#tm');if(!e){clearInterval(poll.c);return;}var s=Math.floor((Date.now()-C.t0)/1000);e.textContent=fa(('0'+Math.floor(s/60)).slice(-2)+':'+('0'+s%60).slice(-2));},1000);
  (function tick(){if(!C||C.pay.hash!==hash||stack[stack.length-1]!==waitPay)return;
  api('pay',{hash:hash}).then(function(p){if(p.paid){hap('success');confetti();return load().then(function(){show(result('ok','پرداخت انجام شد!','توی ربات هم برات فرستاده شد.',false,C.pay.type!=='INCREASE_WALLET'&&(p.delivery||(C.pay.type==='BUY_SUB'?D.orders[0]:null))));});}
    if(p.state==='declined'){hap('error');show(result('bad','پرداخت رد شد','اگه مبلغ از حسابت کم شده، به پشتیبانی پیام بده.',true));return;}
    if(++n<150)poll.t=setTimeout(tick,4000);}).catch(function(){poll.t=setTimeout(tick,6000);});})();}
function result(kind,title,lead,toBot,o){return function(){var h='<div class="res"><div class="tick'+(kind==='ok'?'':' '+kind)+'">'+(kind==='ok'?'<svg viewBox="0 0 24 24" width="52" height="52" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>':kind==='wait'?'<span style="font-size:40px">💬</span>':ic('x',44))+'</div>'
  +'<div class="h1">'+esc(title)+'</div><p class="lead">'+esc(lead)+'</p></div>';
  if(o&&o.sub)h+='<div class="hero glass"><span class="glowb"></span><div class="nm" style="text-align:center">'+esc(o.remark)+'</div><div class="sb" style="text-align:center;margin-bottom:12px">'+esc(o.server)+'</div>'+(o.qr?qrBox(o.qr):'')+'<button class="link" data-copy="'+esc(o.sub)+'">'+esc(o.sub)+'</button>'
   +'<div style="display:flex;gap:8px;margin-top:10px"><button class="b2 pri" data-copy="'+esc(o.sub)+'">'+ic('copy',16)+'کپی لینک ساب</button>'+((D.guide&&D.guide.length)||o.page?'<button class="b2" data-svcg="'+o.id+'">'+IC('guide','📱')+' آموزش اتصال</button>':'')+'</div></div>';
  if(o&&o.sub)h+=sxDetailsSlot(o.sub);
  h+='<button class="main" data-'+(toBot?'tobot':'done')+'><b>'+(toBot?'رفتن به ربات':'برگشت به خانه')+'</b><span></span></button>';return h;};}
function confetti(){if(!S('confetti'))return;var c=$('#confetti');if(!c.getContext||matchMedia('(prefers-reduced-motion: reduce)').matches)return;var x=c.getContext('2d'),W=c.width=innerWidth*2,H=c.height=innerHeight*2;
  var cs=getComputedStyle(document.documentElement),cols=[cs.getPropertyValue('--c1').trim()||'#8B6CFF',cs.getPropertyValue('--c2').trim()||'#2FE0D0','#3BE38A','#FFB547','#FF5C7A','#FFFFFF'],P=[];
  for(var i=0;i<150;i++)P.push({x:W/2,y:H*.3,vx:(Math.random()-.5)*36,vy:-Math.random()*38-8,s:Math.random()*10+6,r:Math.random()*6,vr:(Math.random()-.5)*.4,c:cols[i%cols.length]});
  var t=0;(function f(){x.clearRect(0,0,W,H);P.forEach(function(p){p.vy+=1.1;p.vx*=.985;p.x+=p.vx;p.y+=p.vy;p.r+=p.vr;x.save();x.translate(p.x,p.y);x.rotate(p.r);x.fillStyle=p.c;x.fillRect(-p.s/2,-p.s/4,p.s,p.s/2);x.restore();});
    if(++t<140)requestAnimationFrame(f);else x.clearRect(0,0,W,H);})();}

/* ---------- wallet ---------- */
var W={amt:0,hist:null,f:'all'};
function dayLabel(ts){var d=new Date(ts*1000),n=new Date(),y=new Date(Date.now()-864e5);if(d.toDateString()===n.toDateString())return 'امروز';if(d.toDateString()===y.toDateString())return 'دیروز';return d.toLocaleDateString('fa-IR',{day:'numeric',month:'long',year:'numeric'});}
V.wal=function(){var d=D,mn=d.minCharge||0,mx=d.maxCharge||0;
  var pre=[50000,100000,200000,500000].filter(function(a){return a>=mn&&(!mx||a<=mx);});
  var h='<div class="h1">کیف پول</div><p class="lead">با موجودی کیف پول، خرید و تمدید فوری و بدون معطلی انجام می‌شه.</p>'
   +'<div class="wallet"><span class="wl">'+'<img src="../assets/smile/smilexray.png" alt="SmileXray">'+'</span><div class="lbl">'+ic('wal',15)+'موجودی فعلی</div><div class="amt num">'+money(d.wallet)+'<small>تومان</small></div>'+(d.pending>0?'<span class="pend">⏳ در انتظار تأیید: '+money(d.pending)+'</span>':'')
   +'<div class="row2"><span class="chipc"></span><span>'+esc(brand())+'</span></div></div>';
  if(d.walletOn){h+='<h2>افزایش موجودی</h2><div class="chips">'+pre.map(function(a){return '<button class="glass num'+(W.amt==a?' on':'')+'" data-amt="'+a+'">'+money(a)+' <small>تومان</small></button>';}).join('')+'</div>'
   +'<input class="in num" id="amt" inputmode="numeric" placeholder="مبلغ دلخواه به تومان'+(mn?' (حداقل '+money(mn)+')':'')+'" value="'+(W.amt&&pre.indexOf(W.amt)<0?W.amt:'')+'">'
   +'<button class="b2 pri" style="width:100%;padding:14px;margin-top:10px;font-size:14.5px" data-charge>'+T('b_charge','ادامه شارژ')+''+(W.amt?' · '+money(W.amt)+' تومان':'')+'</button>';}
  h+='<h2>تراکنش‌ها</h2>';
  if(W.hist===null){h+='<div class="sk" style="height:150px"></div>';api('history').then(function(r){W.hist=r.list;if(tab==='wal'&&stack.length===1)repaint();}).catch(function(){W.hist=[];});}
  else if(!W.hist.length)h+='<div class="empty glass"><span class="ico">🧾</span><p>هنوز تراکنشی نداری.</p></div>';
  else{h+='<div class="fbar">'+[['all','همه'],['in','واریز'],['out','خرید']].map(function(x){return '<button class="glass'+(W.f===x[0]?' on':'')+'" data-wf="'+x[0]+'">'+x[1]+'</button>';}).join('')+'</div>';
    var L=W.hist.filter(function(x){return W.f==='all'||(W.f==='in'?x.in:!x.in);}),g='',cur='';
    L.forEach(function(x){var dl=dayLabel(x.date);if(dl!==cur){if(cur)g+='</div>';g+='<div class="hgrp">'+dl+'</div><div class="hist glass">';cur=dl;}
      g+='<div class="hrow"><span class="ico">'+(x.in?IC('charge','💰'):x.title.indexOf('تمدید')>=0?IC('renew','♻️'):x.title.indexOf('حجم')>=0?IC('volume','🔋'):x.title.indexOf('زمان')>=0?IC('day','⏰'):IC('buy','🛍'))+'</span><div><b>'+esc(x.title)+'</b><small>'+new Date(x.date*1000).toLocaleTimeString('fa-IR',{hour:'2-digit',minute:'2-digit'})+(x.wallet?' · از کیف پول':'')+'</small>'+(x.track?'<button class="b2" data-track="'+esc(x.track)+'">پیگیری خرید</button>':'')+'</div>'
      +'<div class="amt num'+(x.in&&x.state==='ok'?' in':'')+'">'+(x.in?'+':'−')+money(x.price)+'<small style="color:'+(x.state==='ok'?'var(--ok)':x.state==='no'?'var(--bad)':'var(--warn)')+'">'+(x.state==='ok'?'موفق':x.state==='no'?'رد شد':'در انتظار')+'</small></div></div>';});
    h+=(g?g+'</div>':'<p class="lead" style="text-align:center;padding:20px">چیزی نیست.</p>');}
  return h;};
function charge(){var a=parseInt(String(($('#amt')||{}).value||W.amt||'').replace(/[۰-۹]/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);}).replace(/\D/g,''),10)||0;
  if(!a){toast('مبلغ رو انتخاب یا وارد کن.');return;}
  if(D.minCharge&&a<D.minCharge){toast('حداقل شارژ '+money(D.minCharge)+' تومان است.');return;}
  if(D.maxCharge&&a>D.maxCharge){toast('حداکثر شارژ '+money(D.maxCharge)+' تومان است.');return;}
  var b=$('[data-charge]');b.classList.add('busy');hap();
  api('bot',{cb:'increaseMyWallet'}).then(function(){return api('bot',{text:String(a)});}).then(function(r){b.classList.remove('busy');afterBot(r,{title:'شارژ کیف پول',rows:[['مبلغ شارژ',money(a)+' تومان'],['به ریال',money(a*10)+' ریال']]});}).catch(function(e){b.classList.remove('busy');fail(e);});}

/* ---------- support ---------- */
V.sup=function(){var h='<div class="h1">پشتیبانی</div><p class="lead">سؤال یا مشکلی داری؟ از این‌جا شروع کن.</p><div class="stag">'
  +'<button class="sup glass" data-support><span class="ico">'+IC('support','💬')+'</span><div><b>'+T('b_support_msg','پیام به پشتیبانی')+'</b><small>'+(U.support?'گفتگو مستقیم با پشتیبانی':'تیکت یا گفتگو با پشتیبانی داخل ربات')+'</small></div><span class="go">'+ic('go',20)+'</span></button>'
  +(D.guide&&D.guide.length?'<button class="sup glass" data-guide><span class="ico">'+IC('guide','📱')+'</span><div><b>آموزش اتصال</b><small>'+fa(D.guide.length)+' دستگاه · برنامه و آموزش قدم‌به‌قدم</small></div><span class="go">'+ic('go',20)+'</span></button>':'')
  +(U.channel?'<button class="sup glass" data-open="'+esc(U.channel)+'"><span class="ico">'+IC('channel','📢')+'</span><div><b>کانال ما</b><small>اطلاعیه‌ها، تخفیف‌ها و خبرها</small></div><span class="go">'+ic('go',20)+'</span></button>':'')
  +'<button class="sup glass" data-bot><span class="ico">🤖</span><div><b>باز کردن ربات</b><small>همه امکانات '+esc(brand()||'ربات')+'</small></div><span class="go">'+ic('go',20)+'</span></button></div>';
  if(S('faq')&&U.faq&&U.faq.length)h+='<h2>سؤال‌های متداول</h2>'+U.faq.map(function(f){return '<details class="faq glass"><summary>'+esc(f.q)+'</summary><p>'+esc(f.a)+'</p></details>';}).join('');
  return h;};
function guideView(){var g=D.guide||[],dv=g[DT.dev]||g[0];if(!dv)return '<p class="lead" style="text-align:center;padding:80px 0">آموزشی ثبت نشده.</p>';
  return '<div class="bar"><button class="back glass" data-back aria-label="برگشت">'+ic('back')+'</button><div class="h1" style="margin:0">آموزش اتصال</div></div><p class="lead">دستگاهت رو انتخاب کن.</p>'
  +'<div class="devs">'+g.map(function(x,i){return '<button class="glass'+(i===DT.dev?' on':'')+'" data-dev="'+i+'">'+esc(x.name)+'</button>';}).join('')+'</div>'
  +'<div class="gtext glass">'+esc(dv.text||'')+'</div>'+(dv.link?'<button class="b2 pri" style="width:100%;margin-top:10px;padding:13px" data-open="'+esc(dv.link)+'">⬇️ '+esc(dv.lt)+'</button>':'');}

/* ---------- events ---------- */
function goTab(t){hap('sel');if(t==='trial'){home(t);api('trials').then(r=>{TR=r;if(tab==='trial'&&stack.length===1)paint()}).catch(fail);return;}if(t==='buy'&&!CAT)cat().then(function(){if(tab==='buy'&&stack.length===1)paint();}).catch(fail);if(t==='wal')W.hist=null;home(t);}
function copy(v){(navigator.clipboard?navigator.clipboard.writeText(v):Promise.reject()).then(function(){hap('success');toast('کپی شد ✅');},function(){prompt('کپی کن:',v);});}
function on(sel,fn){document.querySelectorAll(sel).forEach(function(el){el.onclick=function(e){e.stopPropagation();fn(el,e);};});}
function sxDetailsSlot(url){
 const match=String(url||'').match(/\/([a-f0-9]{32})$/);
 return match&&!PV?'<div class="glass sx-details" data-details="'+match[1]+'" aria-live="polite">در حال دریافت اطلاعات اشتراک…</div>':'';
}
async function sxLoadDetails(box){
 const id=box.dataset.details;
 if(!/^[a-f0-9]{32}$/.test(id))return;
 box.textContent='در حال دریافت اطلاعات اشتراک…';
 try{
  const res=await fetch('../s/'+id+'?details=1',{cache:'no-store',credentials:'omit',referrerPolicy:'no-referrer'});
  if(!res.ok)throw Error();
  const data=await res.json();
  if(!box.isConnected)return;
  if(!data.groups.length&&!data.remaining)throw Error();
  const end=data.expire,seconds=end<0?-end:end-data.now;
  const period=seconds>=86400?fa(Math.ceil(seconds/86400))+' روز':seconds>=3600?fa(Math.ceil(seconds/3600))+' ساعت':fa(Math.max(0,Math.ceil(seconds/60)))+' دقیقه';
  const stats=[['حجم باقی‌مانده',data.remaining],['حجم کل',data.total],['دانلود',data.usage[1]],['آپلود',data.usage[2]],['مصرف کل',data.usage[0]],['اعتبار',end==null?'':end===0?'نامحدود':end<0?period+' از اولین اتصال':seconds<=0?'پایان یافته':period]];
  box.innerHTML='<div class="sx-usage">'+stats.filter(x=>x[1]).map(x=>'<div><small>'+x[0]+'</small><b><bdi>'+esc(x[1])+'</bdi></b></div>').join('')+'</div>';
  let wireStarted=false;
  for(const g of data.groups){
   const title=document.createElement('h3');
   title.textContent=g.name;box.append(title);
   for(const f of g.fields){
    const row=document.createElement('div');row.className='sx-field';
    const bar=document.createElement('div');row.append(bar);
    const label=document.createElement('small');label.textContent=f.label;bar.append(label);
    const button=(text,action)=>{
     const btn=document.createElement('button');btn.type='button';btn.className='b2';btn.textContent=text;btn.onclick=action;bar.append(btn);return btn;
    };
    if(f.url){
     const u=new URL(f.url);
     if(u.protocol!=='https:'||!u.pathname.endsWith('/'+id+'/configs/'+u.pathname.split('/').pop()))continue;
     const wg=u.pathname.match(/\/configs\/(wgc-([0-9]+)-([0-9]+))$/);
     if(wg){
      if(!wireStarted){
       wireStarted=true;
       api('wireDoc',{sub:id}).then(r=>{if(r.sent)toast('فایل وایرگارد به چت ربات ارسال شد');}).catch(()=>{});
      }
      const toChat=async()=>{
       if(bar.dataset.sending)return;
       bar.dataset.sending='1';
       try{
        const r=await api('wireDoc',{sub:id,key:wg[1]});
        toast(r.sent?'فایل در چت ربات آماده است':'ارسال انجام نشد، چند لحظه بعد دوباره تلاش کن');
       }catch(e){fail(e);}finally{delete bar.dataset.sending;}
      };
      button('دانلود در تلگرام',()=>{
       try{
        if(tg&&tg.downloadFile&&tg.isVersionAtLeast('8.0')){
         tg.downloadFile({url:u.href,file_name:'wg-'+wg[2]+'-'+wg[3]+'.conf'});
         return;
        }
       }catch(e){}
       toChat();
      }).classList.add('pri');
      button('ارسال به چت',toChat);
     }else button('دانلود فایل',()=>openUrl(f.url)).classList.add('pri');
    }else{
     const input=document.createElement(!f.secret&&f.value.length>48?'textarea':'input');
     input.readOnly=true;input.value=f.value;input.setAttribute('aria-label',f.label);
     if(f.secret){
      input.type='password';
      const toggle=button('نمایش',()=>{input.type=input.type==='password'?'text':'password';toggle.textContent=input.type==='text'?'پنهان':'نمایش'});
     }
     if(input.tagName==='TEXTAREA')input.rows=4;
     button('کپی',()=>copy(f.value)).classList.add('pri');row.append(input);
    }
    box.append(row);
   }
  }
 }catch(e){
  box.innerHTML='دریافت اطلاعات از پنل ممکن نشد. <button class="b2">تلاش دوباره</button>';
  box.querySelector('button').onclick=()=>sxLoadDetails(box);
 }
}
function bind(){
  document.querySelectorAll('[data-details]').forEach(sxLoadDetails);
  on('[data-track]',el=>trackPurchase(el.dataset.track));
  on('[data-receipt]',function(el){
    const file=$('#sxFile').files[0];
    if(!file||file.size>5000000)return toast('تصویر رسید تا ۵ مگابایت انتخاب کنید');
    if(el.disabled)return;el.disabled=true;
    const sent=transfer;
    api('sxReceipt',{receipt:file,hash:sent.hash,num:sent.num,amount:sent.amount}).then(function(){
      if(sent.purchase){hap('success');if(transfer!==sent||!el.isConnected)return;C=null;W.hist=null;stack=[V[tab]];trackPurchase(sent.hash);return;}
      hap('success');C=null;stack=[];show(result('wait','رسید ارسال شد','پس از تأیید مدیر، مبلغ به کیف پول اضافه می‌شود.',false));
      load().catch(fail);
    }).catch(function(e){el.disabled=false;fail(e)});
  });
  on('[data-tab]',function(el){goTab(el.dataset.tab);});
  on('[data-back]',function(){hap('sel');back();});
  on('[data-refresh]',function(el){el.classList.add('spin');load().then(function(){CAT=null;repaint();toast('به‌روز شد');}).catch(fail);});
  on('[data-copy]',function(el){copy(el.dataset.copy);});
  on('[data-open]',function(el){openUrl(el.dataset.open);});
  on('[data-svc]',function(el){hap('sel');DT.t='con';show(svcView(el.dataset.svc,!!el.dataset.qr));});
  on('[data-svcg]',function(el){DT.t='gd';stack=[V.svc];tab='svc';show(svcView(el.dataset.svcg));});
  on('[data-dt]',function(el){hap('sel');DT.t=el.dataset.dt;repaint();if(el.dataset.jump){var t=$('#dtabs');if(t)t.scrollIntoView({behavior:'smooth',block:'start'});}});
  on('[data-dev]',function(el){hap('sel');DT.dev=+el.dataset.dev;repaint();});
  on('[data-guide]',function(){hap('sel');show(guideView);});
  on('[data-cq]',function(el){var o=D.orders.filter(function(x){return x.id==DT.id;})[0];if(!o)return;hap('sel');
    $('#cqv').innerHTML='<div style="margin-top:12px">'+qrBox(o.qr.replace('qr=sub','qr='+el.dataset.cq))+'</div>';$('#cqv').scrollIntoView({behavior:'smooth',block:'center'});});
  on('[data-renew]',function(el){var o=D.orders.filter(function(x){return x.id==el.dataset.renew;})[0];el.classList.add('busy');startCheckout('renewAccount'+el.dataset.renew,{title:'تمدید سرویس',rows:[['سرویس',o?o.remark:''],['پلن',o?o.plan:'']]});});
  on('[data-vol]',function(el){el.classList.add('busy');startCheckout('increaseAVolume'+el.dataset.vol,{title:'افزایش حجم'});});
  on('[data-day]',function(el){el.classList.add('busy');startCheckout('increaseADay'+el.dataset.day,{title:'افزایش زمان'});});
  on('[data-test]',()=>goTab('trial'));
  on('[data-claim]',function(el){
    const proto=el.dataset.claim;
    if(el.disabled||!confirm('تست '+TR.trials[proto].name+' از سهمیه شما صادر شود؟'))return;
    el.disabled=true;el.classList.add('busy');
    api('trial',{proto}).then(function(r){
        TR.trialLinks.unshift({proto,url:r.url});load().catch(fail);hap('success');
        show(()=>'<div class="bar"><button data-back class="back glass">'+ic('back')+'</button></div><h1 class="h1">تست شما آماده است</h1><button class="main" data-copy="'+esc(r.url)+'">کپی لینک سابسکریپشن</button><button class="link" data-copy="'+esc(r.url)+'">'+esc(r.url)+'</button>'+sxDetailsSlot(r.url));
    }).catch(fail).finally(()=>{el.disabled=false;el.classList.remove('busy')});
  });
  on('[data-bn]',function(el){bannerGo(U.banners[+el.dataset.bn]);});
  on('[data-feat]',function(el){var f=D.featured;el.classList.add('busy');cat().then(function(){el.classList.remove('busy');tab='buy';stack=[V.buy];B={srv:f.srv,cat:f.cat,plan:f.id};show(planView);}).catch(fail);});
  on('[data-sf]',function(el){hap('sel');SF.f=el.dataset.sf;repaint();});
  on('[data-invite]',function(){hap('sel');show(inviteView);});
  on('[data-amz]',function(el){var x=(D.amazing||[])[+el.dataset.amz];if(!x)return;hap();if(D.preview&&!x.id){toast('این فقط پیش‌نمایش است.');return;}el.classList.add('busy');
    cat().then(function(){el.classList.remove('busy');tab='buy';stack=[V.buy];B={srv:x.srv,cat:x.cat,plan:x.id};show(planView);}).catch(fail);});
  on('[data-group]',function(el){hap('sel');B={group:+el.dataset.group};PV2='card';show(planView);});
  on('[data-srv]',function(el){hap('sel');B={srv:+el.dataset.srv};show(planView);});
  on('[data-cat]',function(el){hap('sel');B.cat=+el.dataset.cat;B.plan=0;stack[stack.length-1]=planView;repaint();});
  on('[data-pv]',function(el){hap('sel');PV2=el.dataset.pv;repaint();});
  on('[data-plan]',function(el){hap('sel');var n=$('#rname');if(n)B.name=n.value;B.plan=+el.dataset.plan;if(B.group!=null)B.srv=CAT.groups[B.group].plans.find(p=>p.id===B.plan).srv;stack[stack.length-1]=planView;repaint();});
  on('[data-checkout]',function(el){var s=CAT.servers.filter(function(x){return x.id==B.srv;})[0],c=s.cats.filter(function(x){return x.id==B.cat;})[0],p=c.plans.filter(function(x){return x.id==B.plan;})[0];if(!p||p.full||s.full)return;
    if(D.preview){toast('این فقط پیش‌نمایش است؛ خرید انجام نمی‌شود.');return;}
    var n=$('#rname');if(n){B.name=n.value.trim();if(!/^[a-z]+[0-9]+$/.test(B.name)){hap('error');toast('اسم سرویس: حروف انگلیسی کوچک و بعد عدد، مثل ali123');n.focus();return;}}
    el.classList.add('busy');
    startCheckout('selectPlan'+p.id+'_'+c.id+'_none',{name:B.name,title:'تکمیل خرید',rows:[['لوکیشن',s.title],['پلن',c.title+' · '+p.title],['حجم و زمان',(p.vol>0?fa(p.vol)+' گیگ':'نامحدود')+' · '+(p.days>0?fa(p.days)+' روز':'نامحدود')]]})
      .then(function(){el.classList.remove('busy');});});
  on('[data-m]',function(el){hap('sel');C.sel=+el.dataset.m;if(C.methods[C.sel].kind==='transfer')return openTransfer();repaint();});
  on('[data-disc]',function(el){var v=($('#dcode').value||'').trim();if(!v){toast('کد تخفیف رو وارد کن.');return;}el.classList.add('busy');var base=C.base||C.pay.price;
    api('bot',{cb:C.discount}).then(function(){return api('bot',{text:v});}).then(function(r){
      return api('pay',{hash:C.pay.hash}).then(function(p){if(p.price<base){hap('success');C.base=base;C.pay.price=p.price;C.discount=null;var mm=methodsOf(r);if(mm.methods.length)C.methods=mm.methods;toast('کد تخفیف اعمال شد 🎉');}
        else{hap('error');toast('کد تخفیف معتبر نیست.');}repaint();});
    }).catch(function(e){el.classList.remove('busy');fail(e);});});
  on('[data-paynow]',function(){payNow();});
  on('[data-done]',function(){CAT=null;home('home');});
  on('[data-tobot]',function(){openBot();});
  on('[data-bot]',function(){openBot();});
  on('[data-support]',function(el){if(U.support){openUrl(U.support);return;}el.classList.add('busy');api('bot',{cb:'supportSection',mode:'live'}).then(function(){toast('بخش پشتیبانی توی ربات باز شد');closeToBot();}).catch(fail);});
  on('[data-amt]',function(el){hap('sel');W.amt=+el.dataset.amt;repaint();});
  on('[data-wf]',function(el){hap('sel');W.f=el.dataset.wf;repaint();});
  on('[data-charge]',function(){if(D.preview){toast('این فقط پیش‌نمایش است.');return;}charge();});
  var a=$('#amt');if(a)a.oninput=function(){W.amt=0;document.querySelectorAll('[data-amt]').forEach(function(x){x.classList.remove('on');});};
  var sq=$('#sq');if(sq)sq.oninput=function(){SF.q=sq.value;var p=sq.selectionStart;repaint();var n=$('#sq');n.focus();n.setSelectionRange(p,p);};
  var r=$('#rail'),dt=$('#dots');if(r&&dt)r.onscroll=function(){var w=r.firstChild.offsetWidth+12,i=Math.round(Math.abs(r.scrollLeft)/w);dt.querySelectorAll('i').forEach(function(x,k){x.classList.toggle('on',k===i);});};
  runBanner();
}
/* v75: every [data-end] shows the time left (offers) */
setInterval(function(){var now=Date.now()/1000;document.querySelectorAll('[data-end]').forEach(function(t){var x=Math.max(0,+t.dataset.end-now),d=Math.floor(x/86400),h=Math.floor(x%86400/3600),m=Math.floor(x%3600/60),sc=Math.floor(x%60),p=function(n){return fa(('0'+n).slice(-2));};
  if(t.dataset.short){t.querySelector('span').textContent=x<=0?'تمام شد':d>0?fa(d)+' روز و '+fa(h)+' ساعت':p(h)+':'+p(m)+':'+p(sc);return;}
  var i=t.querySelectorAll('i');if(i.length===3){i[0].textContent=p(d>0?d*24+h:h);i[1].textContent=p(m);i[2].textContent=p(sc);}});},1000);
var start=Q.get('tab');
load().then(function(){var sp=$('#splash');setTimeout(function(){sp.classList.add('out');},350);if(start==='trial'){goTab('trial');return;}if(start==='buy')cat().then(function(){if(tab==='buy')paint();});home(V[start]?start:'home');})
 .catch(function(e){$('#sp').innerHTML=esc((e&&e.error)||'اتصال برقرار نشد؛ دوباره باز کن.')+'<small>اگه ادامه داشت، از داخل ربات دوباره باز کن.</small>';$('.orb').style.opacity=.4;});
})();
</script>
<!-- OP_BOT_UI_V38_START --><?php @include_once '/var/www/html/overal-bot/panel/_op_ui_pro_v38.php'; ?><!-- OP_BOT_UI_V38_END -->
</body>
</html>
