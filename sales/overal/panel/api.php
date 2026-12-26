<?php
/** JSON endpoints of the bot owner panel (POST + X-CSRF header). */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/includ/settings.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out($d, $code = 200) { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals($_SESSION['pcsrf'] ?? '', $_SERVER['HTTP_X_CSRF'] ?? '')) out(['ok' => false, 'error' => 'csrf'], 400);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
session_write_close();

switch ($_GET['a'] ?? '') {
    case 'sys':
        require_once __DIR__ . '/includ/sysstats.php';
        out(panel_sys_stats(250));

    case 'gw_status':
        require_once __DIR__ . '/../core/gateways.php';
        set_time_limit(90);
        $r = gw_status_all(OVERAL_TENANT_ID, setting_json('PAYMENT_KEYS'), setting_json('BOT_STATES'), !empty($in['force']), (string)($in['id'] ?? ''));
        unset($r['sig']);
        out(['ok' => true] + $r);

    case 'opay_test':
        // when the owner's phone last reached pay/sms.php, and the last bank SMS
        $c = (array)(setting_json('GW_CFG')['overal'] ?? []);
        $l = (array)json_decode((string)(qv("SELECT value FROM setting WHERE type='OPAY_SMS'") ?? '[]'), true);
        $ping = (int)($c['pingAt'] ?? 0); $sms = (int)($l[0]['at'] ?? 0);
        $ago = function ($ts) { $d = time() - $ts; return $d < 90 ? 'همین الان' : ($d < 3600 ? fa_num(floor($d / 60)) . ' دقیقه پیش' : ($d < 86400 ? fa_num(floor($d / 3600)) . ' ساعت پیش' : jd($ts, 'Y/m/d H:i'))); };
        if (!$ping && !$sms) out(['ok' => true, 'tone' => 'bad', 'html' => '<b>❌ هنوز چیزی از گوشی نرسیده.</b><br>مراحل اتصال گوشی را تا آخر انجام دهید و در برنامه گوشی یک بار دکمه اجرا / تست را بزنید، بعد دوباره «تست اتصال» را بزنید.']);
        $h = '<b>✅ گوشی به ربات وصل است.</b><br>📡 آخرین تماس گوشی: ' . $ago(max($ping, $sms));
        if ($sms) $h .= '<br>📩 آخرین پیامک: ' . $ago($sms) . ' — <span dir="ltr">' . h(mb_substr((string)($l[0]['res'] ?? ''), 0, 40)) . '</span>';
        if (empty($c['sms'])) $h .= '<br>🟡 «تأیید خودکار با پیامک» خاموش است؛ برای تأیید خودکار روشنش کنید.';
        out(['ok' => true, 'tone' => empty($c['sms']) ? 'warn' : 'ok', 'html' => $h]);

    /* OV_INB_PICKER_API_START */
    case 'inbounds_list':
        $sid = (int)($in['server_id'] ?? 0);
        $cfg = $sid > 0 ? (q1("SELECT * FROM server_config WHERE id=?", 'i', $sid) ?: q1("SELECT * FROM server_info WHERE id=?", 'i', $sid)) : null;
        if (!$cfg) out(['ok' => true, 'error' => 'سرور معتبری انتخاب نشده است.']);
        if (in_array(strtolower((string)($cfg['type'] ?? '')), ['marzban', 'pasarguard'], true)) {
            out(['ok' => true, 'error' => 'این سرور مرزبان/پاسارگاد است و اینباند عددی X-UI ندارد.']);
        }
        try {
            $GLOBALS['connection'] = $GLOBALS['conn'];
            require_once __DIR__ . '/../settings/xui_compat.php';
            $raw = xui_legacy($sid, '/panel/inbound/list', []);
            $j = is_array($raw) ? $raw : json_decode((string)$raw, true);
            if (!is_array($j) || empty($j['success'])) {
                out(['ok' => true, 'error' => 'اتصال به پنل ناموفق بود' . (!empty($j['msg']) ? ': ' . (string)$j['msg'] : '.')]);
            }
            $items = [];
            foreach ((array)($j['obj'] ?? []) as $row) {
                if (!is_array($row)) continue;
                $ss = is_string($row['streamSettings'] ?? null) ? (json_decode($row['streamSettings'], true) ?: []) : (array)($row['streamSettings'] ?? []);
                $st = is_string($row['settings'] ?? null) ? (json_decode($row['settings'], true) ?: []) : (array)($row['settings'] ?? []);
                $clCnt = isset($st['clients']) && is_array($st['clients'])
                    ? count($st['clients'])
                    : (isset($row['clientStats']) && is_array($row['clientStats']) ? count($row['clientStats']) : 0);
                $items[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'remark' => (string)($row['remark'] ?? ('Inbound #' . (int)($row['id'] ?? 0))),
                    'protocol' => strtolower((string)($row['protocol'] ?? 'vless')),
                    'port' => (int)($row['port'] ?? 0),
                    'network' => strtolower((string)($ss['network'] ?? '')),
                    'security' => strtolower((string)($ss['security'] ?? 'none')),
                    'enable' => !isset($row['enable']) || !empty($row['enable']),
                    'clients' => $clCnt,
                ];
            }
            out(['ok' => true, 'inbounds' => $items]);
        } catch (\Throwable $e) {
            out(['ok' => true, 'error' => $e->getMessage()]);
        }
        break;
    /* OV_INB_PICKER_API_END */

    case 'reality_read':
        // Reality settings of the first Reality inbound on the server's panel
        $sid = (int)($in['server_id'] ?? 0);
        if (!q1("SELECT id FROM server_config WHERE id=?", 'i', $sid)) out(['ok' => false, 'msg' => 'سرور را انتخاب کنید.']);
        $GLOBALS['connection'] = $GLOBALS['conn'];
        require_once __DIR__ . '/../settings/xui_compat.php';
        $j = json_decode(xui_legacy($sid, '/panel/inbound/list', []), true);
        if (empty($j['success'])) out(['ok' => false, 'msg' => 'اتصال به پنل ناموفق بود: ' . ($j['msg'] ?? '')]);
        foreach ($j['obj'] ?? [] as $row) {
            $ss = json_decode((string)$row['streamSettings'], true);
            if (($ss['security'] ?? '') !== 'reality') continue;
            $rs = $ss['realitySettings'] ?? [];
            $set = json_decode((string)$row['settings'], true);
            $flow = $set['clients'][0]['flow'] ?? '';
            out(['ok' => true, 'remark' => $row['remark'], 'dest' => $rs['dest'] ?? ($rs['target'] ?? ''), 'serverNames' => $rs['serverNames'] ?? [],
                 'spiderX' => $rs['settings']['spiderX'] ?? '', 'flow' => $flow !== '' ? $flow : 'None']);
        }
        out(['ok' => false, 'msg' => 'روی این پنل اینباند Reality پیدا نشد.']);

    case 'emoji':
        // check a custom emoji id with Telegram and return its fallback emoji + preview
        require_once __DIR__ . '/../core/buttons.php';
        $id = preg_replace('/\D/', '', (string)($in['id'] ?? ''));
        if (strlen($id) < 15) out(['ok' => false, 'msg' => 'آیدی ایموجی باید یک عدد طولانی باشد (مثل 5368324170671202286).']);
        $info = btn_emoji_info(OVERAL_TENANT, $id);
        if (!$info) out(['ok' => false, 'msg' => 'تلگرام این ایموجی را نشناخت. آیدی را دوباره از ربات بگیرید (/emoji).']);
        out(['ok' => true, 'id' => $id, 'char' => $info['emoji'], 'preview' => 'emoji.php?id=' . $id]);
}
out(['ok' => false, 'error' => 'unknown'], 404);
